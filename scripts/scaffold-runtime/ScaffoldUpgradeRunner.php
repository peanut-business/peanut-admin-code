<?php

declare(strict_types=1);

namespace app\common\infrastructure\scaffold;

if (!class_exists(\app\common\infrastructure\scaffold\ReleaseDependencyIdentity::class, false)) {
    require_once dirname(__DIR__, 2) . '/server/app/common/infrastructure/scaffold/ReleaseDependencyIdentity.php';
}

use app\common\validation\scaffold\ScaffoldPathGuard;
use app\common\value\scaffold\ScaffoldManifest;
use app\common\value\scaffold\ScaffoldSourceIdentity;
use app\platform\value\module\ModuleDescriptor;
use app\platform\exception\module\ModuleLifecycleException;
use app\platform\exception\module\ModulePackageException;
use app\platform\infrastructure\module\ModuleLockResolver;
use app\platform\infrastructure\module\ModuleArtifactWriter;
use PeanutAdmin\Kernel\Module\StrictVersionConstraintMatcher;
use app\platform\validation\module\OpisManifestSchemaValidator;
use app\common\module\PackageCheck;
use RuntimeException;
use Throwable;

/** Plan, apply, verify, and recover scaffold-owned changes with frozen application identities. */
final class ScaffoldUpgradeRunner
{
    private const CONFIG_LOADER = 'server/app/common/PeanutConfig.php';
    private const CONFIG_WIRING = [self::CONFIG_LOADER, 'server/app/provider.php', 'server/config/peanut.php', 'server/module'];
    private const OLD_CONFIG = 'server/config/local/peanut.php';
    private const LOCAL_CONFIG = 'server/config/peanut.local.php';

    /** Real process-local open file descriptions, never a caller-supplied "locked" flag. */
    private static array $sourceLocks = [];
    public static function sourceProductLock(string $root, callable $operation): mixed
    {
        return self::sourceLock(ScaffoldPathGuard::projectRoot($root) . '/.peanut/upgrades/product.lock', $operation);
    }

    private static function sourceLock(string $path, callable $operation): mixed
    {
        ScaffoldPathGuard::ensureDirectory(dirname($path));
        if (isset(self::$sourceLocks[$path])) {
            $held = self::$sourceLocks[$path];
            $stat = @lstat($path);
            $open = fstat($held['handle']);
            if ($held['pid'] !== getmypid() || !is_array($stat) || is_link($path)
                || $open['dev'] !== $stat['dev'] || $open['ino'] !== $stat['ino']) {
                throw new RuntimeException('SCAFFOLD_SOURCE_LOCK_CHANGED');
            }
            return $operation();
        }
        if (is_link($path) || (file_exists($path) && (!is_file($path) || lstat($path)['nlink'] !== 1))) {
            throw new RuntimeException('SCAFFOLD_SOURCE_LOCK_UNSAFE');
        }
        $handle = fopen($path, 'c+b');
        if ($handle === false || !chmod($path, 0600) || !flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('SCAFFOLD_SOURCE_LOCK_BUSY');
        }
        self::$sourceLocks[$path] = ['handle' => $handle, 'pid' => getmypid()];
        try { return $operation(); }
        finally { unset(self::$sourceLocks[$path]); flock($handle, LOCK_UN); fclose($handle); }
    }
    private function changesNotificationExecution(array $plan): bool
    {
        $prefix = 'server/app/modules/peanut/notification/';
        foreach ($plan['actions'] ?? [] as $action) {
            if (!in_array($action['action'] ?? '', ['create', 'replace', 'regenerate', 'delete', 'rename', 'rename-preserve'], true)) {
                continue;
            }
            $path = $action['path'] ?? '';
            if (is_string($path) && str_starts_with($path, $prefix)
                && ($path === $prefix . 'module.json'
                    || str_starts_with($path, $prefix . 'src/')
                    || str_starts_with($path, $prefix . 'database/'))) {
                return true;
            }
        }
        return false;
    }

    /** The operator still owns the exclusive runtime-safe window; this never stops services. */
    private function notificationExecutionPreflight(string $root): array
    {
        $unknown = ['status' => 'unknown', 'may_apply' => false, 'code' => 'NOTIFICATION_UPGRADE_STATE_UNKNOWN'];
        $entry = $root . '/server/module';
        if (!is_file($entry) || is_link($entry)) { return $unknown; }
        $process = proc_open(
            [PHP_BINARY, $entry],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root . '/server',
        );
        if (!is_resource($process)) { return $unknown; }
        fwrite($pipes[0], json_encode(['operation' => 'check', 'arguments' => ['peanut.notification', '--runtime-data']], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $exit = -1;
        $deadline = microtime(true) + 15;
        do {
            $stdout .= (string) stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]); // Never expose arbitrary APP errors or environment values.
            $status = proc_get_status($process);
            if (!$status['running']) { $exit = $status['exitcode']; break; }
            if (strlen($stdout) > 8192 || microtime(true) >= $deadline) {
                proc_terminate($process);
                break;
            }
            usleep(50000);
        } while (true);
        $stdout .= (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        if (strlen($stdout) > 8192) { return $unknown; }
        foreach (array_reverse(explode("\n", trim($stdout))) as $line) {
            $report = json_decode($line, true);
            if (!is_array($report) || ($report['schema_version'] ?? null) !== 1
                || ($report['module_key'] ?? null) !== 'peanut.notification') { continue; }
            if ($exit === 0 && ($report['may_apply'] ?? false) === true
                && ($report['status'] ?? '') === 'ready' && ($report['pending_count'] ?? null) === 0) {
                return ['status' => 'ready', 'pending_count' => 0, 'may_apply' => true, 'code' => null,
                    'runtime_safe_window_required' => true];
            }
            if (($report['status'] ?? '') === 'blocked' && is_int($report['pending_count'] ?? null)
                && $report['pending_count'] > 0) {
                return ['status' => 'blocked', 'pending_count' => $report['pending_count'], 'may_apply' => false,
                    'code' => 'NOTIFICATION_LEGACY_DELIVERY_PENDING'];
            }
        }
        return $unknown;
    }

    public function __construct(
        private readonly ?int $failAfterReplacements = null,
    ) {
        if ($failAfterReplacements !== null && $failAfterReplacements < 1) {
            throw new RuntimeException('SCAFFOLD_FAULT_INJECTION_INVALID');
        }
    }

    private const STRICT_SEMVER = '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-(?:0|[1-9][0-9]*|[0-9]*[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9][0-9]*|[0-9]*[A-Za-z-][0-9A-Za-z-]*))*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D';
    private const VERSION_CONTRACT_V1_KEYS = [
        'schema_version',
        'protocol',
        'product_release',
        'scaffold_template',
        'generated_application_default',
        'core_php',
        'core_web',
    ];
    private const VERSION_CONTRACT_V2_KEYS = [
        'schema_version',
        'protocol',
        'source_product_version',
        'instance_version',
        'scaffold_template',
        'generated_instance_default',
        'core_php',
        'core_web',
    ];
    private const VERSION_CONTRACT_V3_KEYS = self::VERSION_CONTRACT_V2_KEYS;
    private const CORE_WEB_PACKAGES = [
        '@peanut-admin/client',
        '@peanut-admin/vue',
        '@peanut-admin/ui-vue',
        '@peanut-admin/nuxt',
        '@peanut-admin/uniapp',
        '@peanut-admin/testing',
    ];

    /**
     * Build the immutable scaffold plan without writing a plan file or ledger event.
     *
     * The Platform upgrade-readiness projection uses this method so a read request
     * can evaluate exactly the same ownership/conflict rules as the CLI preflight.
     */
    public function preview(string $projectRoot, string $fromManifestPath, string $toManifestPath, ?array $sourceSelection = null): array
    {
        return $this->previewSource($projectRoot, $fromManifestPath, $toManifestPath, $sourceSelection);
    }

    private function previewSource(string $projectRoot, string $fromManifestPath, string $toManifestPath, ?array $sourceSelection, ?ScaffoldManifest &$verifiedTarget = null, ?string $installationAdopter = null): array
    {
        $root = ScaffoldPathGuard::projectRoot($projectRoot);
        [$application, $applicationDigest] = $this->applicationManifest($root, false);
        $from = ScaffoldManifest::load($fromManifestPath, true);
        $from->assertRecordedApplication($root, $application, $applicationDigest);
        if ($installationAdopter !== null) {
            if ($installationAdopter === '' || ($application['application']['package_identity'] ?? null) !== $installationAdopter
                || !$from->isRecordedBaseline() || !isset($sourceSelection['template_package_path'])) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_ADOPTION_IDENTITY_INVALID');
            }
            $this->assertInstallationIdle($root);
        }
        $application = $this->mergeProtectedInstallationSources($root, $application, $installationAdopter === null);
        $this->installationSnapshot($application);
        $applicationPaths = [];
        foreach ($application['files'] as $file) {
            $path = $file['path'] ?? null;
            if (!is_string($path) || $path === '') {
                throw new RuntimeException('SCAFFOLD_APPLICATION_MANIFEST_INVALID');
            }
            if (isset($applicationPaths[$path])) {
                throw new RuntimeException('SCAFFOLD_APPLICATION_PATH_DUPLICATE: ' . $path);
            }
            $applicationPaths[$path] = true;
        }
        $to = ScaffoldManifest::load($toManifestPath);
        if ($to->isRecordedBaseline()) { throw new RuntimeException('SCAFFOLD_TARGET_REQUIRES_RELEASE_MANIFEST'); }
        $sourceSelection = $this->validateUpgradeSourceSelection($root, $sourceSelection, $to);
        $development = null;
        if (isset($sourceSelection['source_checkout']) || ($to->sourceIdentity()['kind'] === 'local' && isset($sourceSelection['template_package_path']))) {
            if (!$from->isRecordedBaseline()
                || ScaffoldSourceIdentity::from($application['generation_source'] ?? [], true) !== $from->sourceIdentity()
                || ($application['generation_source']['inventory_sha256'] ?? null) !== $from->release()['inventory_sha256']
                || ($application['edition']['source_sha256'] ?? null) !== ($application['generation_source']['edition_profile_sha256'] ?? null)) {
                throw new RuntimeException('SCAFFOLD_DEVELOPMENT_BASE_INVALID');
            }
            $workflow = $this->developmentWorkflow($application['application'], $from, $to);
            $development = $this->developmentSource($application['generation_source'], $to, $sourceSelection,
                $application['application']['profile'] ?? '', $workflow['selection'], $from->version(), $workflow['paths']);
            $to = $to->withoutPaths($development['excluded_paths']);
        }
        $sameReleaseRefresh = $from->isRecordedBaseline() && $from->version() === $to->version()
            && isset($sourceSelection['template_package_path'])
            && ($sourceSelection['channel'] ?? null) !== 'development'
            && $this->matchesPublishedGeneration($application, $sourceSelection['repository'], $sourceSelection['channel'],
                $to->version(), $to->sourceIdentity()['commit'], $to->sourceIdentity()['tree'], $to->release()['inventory_sha256']);
        $publishedAdoption = $from->isRecordedBaseline() && $from->version() === $to->version()
            && isset($sourceSelection['template_package_path'])
            && ($sourceSelection['channel'] ?? null) !== 'development'
            && ($application['generation_source']['channel'] ?? null) === 'development';
        $this->assertReleaseChain($application, $from, $to, $publishedAdoption || $sameReleaseRefresh || $development !== null);
        [$versionContract, $versionContractDigest] = $this->versionContract($root, $application);
        $fromParameters = $this->parameters($application, (string) $application['application']['version']);
        $instanceVersion = $this->instanceVersion($versionContract);
        $targetParameters = $this->parameters($application, $instanceVersion);
        if ($publishedAdoption) {
            if (array_keys($from->files()) !== array_keys($to->files())) { throw new RuntimeException('SCAFFOLD_RELEASE_ADOPTION_BASELINE_SET_DIFFERS'); }
            foreach ($to->files() as $path => $file) {
                $old = $from->files()[$path];
                if ($old['mode'] !== $file['mode'] || $old['classification'] !== $file['classification']
                    || $old['template_sha256'] !== hash('sha256', $this->renderArtifact($to, $file, $targetParameters))) {
                    throw new RuntimeException('SCAFFOLD_RELEASE_ADOPTION_CONTENT_DIFFERS: ' . $path);
                }
            }
        }
        $packageIdentity = [];
        $targetInstallation = null;
        if (isset($sourceSelection['template_package_path'])) {
            $metadata = json_decode((string) file_get_contents($sourceSelection['template_package_path']), true, 512, JSON_THROW_ON_ERROR);
            $packageIdentity['target_template_package'] = ['protocol' => $metadata['protocol'], 'version' => $metadata['version'],
                'archive_sha256' => $metadata['archive']['sha256'],
                'source' => $sourceSelection['channel'] === 'development' ? 'local' : 'official'];
            if ($installationAdopter !== null || !$this->hasRuntimeState($root)) {
                $createPath = ScaffoldPathGuard::existingFileWithin(dirname($sourceSelection['template_package_path']),
                    dirname($sourceSelection['template_package_path']) . '/template-create.json', 'SCAFFOLD_TEMPLATE_CREATE_REQUIRED');
                $createBytes = (string) file_get_contents($createPath);
                if (hash('sha256', $createBytes) !== $metadata['create_manifest_sha256']) {
                    throw new RuntimeException('SCAFFOLD_TEMPLATE_CREATE_CHANGED');
                }
                $create = json_decode($createBytes, true, 512, JSON_THROW_ON_ERROR);
                if (array_key_exists('installation_migrations', $create['application_manifest'])) {
                    $targetInstallation = $this->installationSnapshot($create['application_manifest']);
                    ksort($targetInstallation, SORT_STRING);
                    $packageIdentity['target_installation_migrations'] = $installationAdopter !== null ? $targetInstallation
                        : $this->mergeInstallationSnapshot($targetInstallation, $application);
                } elseif ($installationAdopter !== null) {
                    throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
                }
            }
        }
        if (!isset($packageIdentity['target_installation_migrations']) && array_key_exists('installation_migrations', $application)) {
            $packageIdentity['target_installation_migrations'] = $application['installation_migrations'];
        }
        if ($installationAdopter !== null) {
            $packageIdentity['installation_adopter'] = $installationAdopter;
        }
        $actions = $this->classify($root, $application, $from, $to, $fromParameters, $targetParameters, $versionContract,
            $installationAdopter === null ? null : $targetInstallation);
        $pluginProjection = null;
        $pluginTarget = null;
        if (Semver::greaterThanOrEqualTo($from->version(), '3.0.0')) {
            $pluginProjection = $this->pluginProjection($root, sourceApplication: true);
            $targetPlugins = $this->targetModuleIndex($to, $targetParameters, $versionContract);
            $managedUpstreamProofs = $this->managedBundledUpstreamProofs(
                $root,
                $application,
                $pluginProjection,
                $this->targetModuleIndex($from, $fromParameters, $versionContract),
                $from->files(),
                $targetPlugins,
                $to->files(),
                $actions,
            );
            $pluginTarget = $this->upstreamModuleProjection(
                $root,
                $pluginProjection,
                $from->files(),
                $managedUpstreamProofs,
                $targetPlugins,
                $to,
                $targetParameters,
                $versionContract,
                $development,
            );
            $actions = $this->projectModuleBoundary($actions, $pluginProjection, $targetPlugins, $pluginTarget);
            $this->projectModuleHostCompatibility($pluginTarget, $root, $to, $actions, $targetParameters);
        }
        if (isset($to->files()[self::CONFIG_LOADER]) && !isset($from->files()[self::CONFIG_LOADER])) {
            foreach ($actions as &$action) {
                if (!in_array($action['path'], self::CONFIG_WIRING, true)) {
                    continue;
                }
                // Keeping any old loader entry would silently discard the application overrides.
                if ($action['conflict'] || ($action['action'] === 'preserve' && $action['current']['sha256'] !== $action['target_sha256'])) {
                    $action['action'] = 'conflict';
                    $action['conflict'] = true;
                    $action['resolution_options'] = ['replace'];
                }
            }
            unset($action);
        }
        $actions = $this->projectApiVersion($root, $actions, $to->version());
        $summary = $this->summary($actions);
        $appOwnedState = $this->ownershipState($root, $application, 'app-owned');
        $managedState = $this->actionState($root, $actions);
        $identity = [
            'from' => $this->releaseIdentity($from) + ['generation_source' => $application['generation_source'] ?? null],
            'to' => $this->releaseIdentity($to),
            'source_selection' => $sourceSelection,
            'target_generation_source' => $this->targetGenerationSource($application, $to, $sourceSelection),
            'edition' => $to->data['edition'] ?? null,
            'application_version' => $instanceVersion,
            'adoption_application_version' => $application['application']['version'],
            'version_contract' => $versionContract,
            'version_contract_sha256' => $versionContractDigest,
            'from_parameters' => $fromParameters,
            'target_parameters' => $targetParameters,
            'application_manifest_sha256' => $applicationDigest,
            'managed_pre_sha256' => $managedState['digest'],
            'app_owned_pre_sha256' => $appOwnedState['digest'],
            'module_projection' => $pluginProjection,
            'plugin_target' => $pluginTarget,
        ] + $packageIdentity;
        if ($development !== null) {
            $identity['source_relation'] = $development['relation'];
            $identity['development_source'] = ['profile' => $application['application']['profile'],
                'workflow' => $workflow['selection'], 'workflow_present' => $workflow['present'],
                'workflow_paths_sha256' => $workflow['paths'] === null ? null : hash('sha256', self::canonicalJson($workflow['paths'])),
                'excluded_paths_sha256' => hash('sha256', self::canonicalJson($development['excluded_paths']))];
        }
        if (isset($to->files()[self::CONFIG_LOADER])) {
            $identity['application_config'] = $this->configPlan($root, $application, $to);
        }
        $impact = $this->withModuleCompatibilityImpact($this->impact($actions, $identity), $pluginTarget);
        $verifiedTarget = $to;
        $planDigest = hash('sha256', self::canonicalJson([$identity, $actions]));
        $candidate = 'scaffold-' . substr($planDigest, 0, 24);
        $status = $summary['conflicts'] === 0 && !$this->moduleCompatibilityBlocked($pluginTarget)
            ? 'ready'
            : 'blocked';
        return [
            'schema_version' => 2,
            'protocol' => 'peanut.scaffold-upgrade-plan.v2',
            'candidate' => $candidate,
            'plan_sha256' => 'sha256:' . $planDigest,
            'status' => $status,
            'identity' => $identity,
            'manifest_paths' => ['from' => $from->path, 'to' => $to->path],
            'summary' => $summary,
            'impact' => $impact,
            'managed_pre_state' => $managedState['files'],
            'app_owned_pre_state' => $appOwnedState['files'],
            'actions' => $actions,
        ];
    }

    public function templatePreflight(string $projectRoot, string $toManifestPath, ?string $modeManifestPath = null, ?array $sourceSelection = null, ?string $installationAdopter = null): array
    {
        $root = ScaffoldPathGuard::projectRoot($projectRoot);
        return $this->locked($root, function (string $root) use ($toManifestPath, $modeManifestPath, $sourceSelection, $installationAdopter): array {
            if (isset($sourceSelection['template_package_path'])) {
                (new EditionUpgradePackage())->authenticateTemplate($root, dirname($sourceSelection['template_package_path']));
            }
            $from = ScaffoldManifest::writeRecordedBaseline($root, $modeManifestPath);
            return $this->preflight($root, $from, $toManifestPath, $sourceSelection, $installationAdopter);
        });
    }

    private function withInstallationPlan(string $projectRoot, string $planPath, bool $validateTarget, callable $operation): array
    {
        return $this->locked($projectRoot, function (string $root) use ($planPath, $validateTarget, $operation): array {
            $plan = $this->loadPlan($root, $planPath, $validateTarget);
            if (!isset($plan['identity']['installation_adopter'])) { return $operation($root, $plan); }
            $path = ScaffoldPathGuard::projectPath($root, 'server/private/installation/execution.lock');
            ScaffoldPathGuard::ensureDirectory(dirname($path));
            if (file_exists($path)) { ScaffoldPathGuard::existingFileWithin($root, $path, 'SCAFFOLD_INSTALLATION_LOCK_INVALID'); }
            $lock = fopen($path, 'c+b');
            if ($lock === false) { throw new RuntimeException('SCAFFOLD_INSTALLATION_LOCK_INVALID'); }
            try {
                if (!flock($lock, LOCK_EX | LOCK_NB)) { throw new RuntimeException('SCAFFOLD_INSTALLATION_IN_PROGRESS'); }
                $this->assertInstallationIdle($root);
                return $operation($root, $plan);
            } finally {
                fclose($lock);
            }
        });
    }

    private function assertInstallationIdle(string $root): void
    {
        $marker = ScaffoldPathGuard::projectPath($root, 'server/private/installation/executing.json');
        if (file_exists($marker)) { throw new RuntimeException('SCAFFOLD_INSTALLATION_IN_PROGRESS'); }
    }

    private function hasRuntimeState(string $root): bool
    {
        foreach (['server/private/installation/installed.json', 'server/private/installation/executing.json'] as $relative) {
            if (file_exists($root . '/' . $relative) || is_link($root . '/' . $relative)) { return true; }
        }
        return false;
    }

    public function preflight(string $projectRoot, string $fromManifestPath, string $toManifestPath, ?array $sourceSelection = null, ?string $installationAdopter = null): array
    {
        return $this->locked($projectRoot, fn(string $root): array => $this->preflightLocked($root, $fromManifestPath, $toManifestPath, $sourceSelection, $installationAdopter));
    }

    private function preflightLocked(string $projectRoot, string $fromManifestPath, string $toManifestPath, ?array $sourceSelection, ?string $installationAdopter): array
    {
        $root = ScaffoldPathGuard::projectRoot($projectRoot);
        $plan = $this->previewSource($root, $fromManifestPath, $toManifestPath, $sourceSelection, installationAdopter: $installationAdopter);
        if ($this->changesNotificationExecution($plan)) {
            $plan['notification_preflight'] = $this->hasRuntimeState($root)
                ? $this->notificationExecutionPreflight($root)
                : ['status' => 'deferred_until_installation',
                'may_apply_source' => true, 'runtime_accepted' => false,
                'required_before_runtime' => 'peanut module check peanut.notification --runtime-data under the actual stopped/maintenance window'];
            if ($this->hasRuntimeState($root)
                && ($plan['notification_preflight']['may_apply'] ?? false) !== true) {
                $plan['status'] = 'blocked';
            }
        }
        $stateRoot = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades');
        $path = $stateRoot . '/plans/' . $plan['candidate'] . '.json';
        $this->persistPlan($path, $plan);
        $ledger = new ScaffoldUpgradeLedger($stateRoot . '/ledger.ndjson');
        if (!$this->hasEvent($ledger, $plan['candidate'], 'preflight', $plan['status'])) {
            $ledger->append($this->event(
                $plan,
                'preflight',
                $plan['status'],
                $plan['identity']['managed_pre_sha256'],
                null,
            ));
        }
        return $plan + ['plan_path' => ScaffoldUpgradeFileStore::relative($root, $path)];
    }

    /** Resolve every blocked managed-file conflict through an explicit preserve/replace decision. */
    public function resolve(
        string $projectRoot,
        string $planPath,
        string $confirmedPlanSha256,
        array $preservePaths,
        array $replacePaths,
    ): array {
        return $this->locked($projectRoot, function (string $root) use ($planPath, $confirmedPlanSha256, $preservePaths, $replacePaths): array {
            $plan = $this->loadPlan($root, $planPath);
            if (($plan['status'] ?? null) !== 'blocked') {
                throw new RuntimeException('SCAFFOLD_RESOLUTION_PLAN_NOT_BLOCKED');
            }
            $this->assertPlanFresh($root, $plan);
            $resolved = $this->resolveConflicts($root, null, $plan, $confirmedPlanSha256, $preservePaths, $replacePaths);
            if (($resolved['status'] ?? null) !== 'ready') {
                throw new RuntimeException('SCAFFOLD_MODULE_COMPATIBILITY_BLOCKED');
            }
            $stateRoot = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades');
            $path = $stateRoot . '/plans/' . $resolved['candidate'] . '.json';
            $this->persistPlan($path, $resolved);
            $ledger = new ScaffoldUpgradeLedger($stateRoot . '/ledger.ndjson');
            if (!$this->hasEvent($ledger, $resolved['candidate'], 'resolve', 'ready')) {
                $ledger->append($this->event(
                    $resolved,
                    'resolve',
                    'ready',
                    $resolved['identity']['managed_pre_sha256'],
                    null,
                    ['resolution' => $resolved['resolution']],
                ));
            }
            return $resolved + ['plan_path' => ScaffoldUpgradeFileStore::relative($root, $path)];
        });
    }

    /** Use the same ledger decision before stopping services and again under the write lock. */
    public function inspectAdmission(string $projectRoot, string $planPath): array
    {
        return $this->locked($projectRoot, function (string $root) use ($planPath): array {
            $plan = $this->loadPlan($root, $planPath);
            if (isset($plan['execution_id']) || $plan['status'] !== 'ready') {
                throw new RuntimeException('SCAFFOLD_EXECUTION_PLAN_MISMATCH');
            }
            try {
                $this->admissionHistory($this->ledger($root), $plan, null);
            } catch (RuntimeException $error) {
                if ($error->getMessage() !== 'SCAFFOLD_EXECUTION_UNSETTLED') {
                    throw $error;
                }
                return ['status' => 'unsettled', 'candidate' => $plan['candidate']];
            }
            return ['status' => 'settled', 'candidate' => $plan['candidate']];
        });
    }

    private function admissionHistory(ScaffoldUpgradeLedger $ledger, array $plan, ?string $executionId): array
    {
        $latest = [];
        $events = [];
        foreach ($ledger->all() as $row) {
            if ($executionId !== null && ($row['execution_id'] ?? null) === $executionId) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
            }
            if (in_array($row['operation'] ?? null, ['authorize', 'apply', 'verify', 'recover', 'cancel'], true)) {
                $events[] = $row;
                $latest[$row['candidate'] . ':' . ($row['execution_id'] ?? 'legacy')] = $row;
            }
        }
        foreach ($latest as $row) {
            if (!in_array($row['status'] ?? null, ['verified', 'recovered', 'cancelled'], true)
                && !$this->supersededLegacyApply($row, $events, $plan)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_UNSETTLED');
            }
        }
        return $latest;
    }

    // Old clients could move on after apply without recording verify. Only a
    // subsequently verified installation matching the live plan can supersede it.
    // Never give the old operation a verified receipt or permit its replay.
    private function supersededLegacyApply(array $row, array $events, array $plan): bool
    {
        if (array_key_exists('execution_id', $row) || $row['operation'] !== 'apply'
            || ($row['status'] ?? null) !== 'applied' || $row['candidate'] === $plan['candidate']
            || !preg_match('/^sha256:[a-f0-9]{64}$/D', $row['post_sha256'] ?? '')) {
            return false;
        }
        $last = end($events);
        while (in_array($last['status'] ?? null, ['recovered', 'cancelled'], true)) {
            $id = $last['execution_id'] ?? null;
            if (!$id || ($last['post_sha256'] ?? null) !== $plan['identity']['managed_pre_sha256']) {
                return false;
            }
            do {
                $last = prev($events);
            } while (($last['execution_id'] ?? null) === $id);
        }
        $from = $plan['identity']['from'];
        if (($last['operation'] ?? null) !== 'verify' || $last['status'] !== 'verified'
            || ($last['post_sha256'] ?? null) !== $plan['identity']['managed_pre_sha256']
            || ($last['to']['version'] ?? null) === ($row['to']['version'] ?? null)) {
            return false;
        }
        foreach (['version', 'inventory_sha256', 'source_identity'] as $key) {
            if (!isset($from[$key]) || ($last['to'][$key] ?? null) !== $from[$key]) {
                return false;
            }
        }
        $index = array_search($row, $events, true);
        if ($index === false) { return false; }
        $started = $events[$index + 1] ?? [];
        $applied = $events[$index + 2] ?? [];
        $verified = $events[$index + 3] ?? [];
        return ($started['operation'] ?? null) === 'apply' && $started['status'] === 'started'
            && isset($row['to']['version']) && ($started['from']['version'] ?? null) === $row['to']['version']
            && $started['candidate'] !== $row['candidate']
            && ($applied['operation'] ?? null) === 'apply' && $applied['status'] === 'applied'
            && ($verified['operation'] ?? null) === 'verify' && $verified['status'] === 'verified'
            && $started['candidate'] === $applied['candidate'] && $applied['candidate'] === $verified['candidate']
            && isset($started['plan_sha256'], $applied['post_sha256'])
            && $started['plan_sha256'] === $applied['plan_sha256'] && $applied['plan_sha256'] === $verified['plan_sha256']
            && $applied['post_sha256'] === $verified['post_sha256'];
    }

    /** Explicit new authorization, separate from the deterministic content plan.
     * Rebuild the native preview under the same physical source lock before admission. */
    public function authorizeExecution(string $projectRoot, string $planPath, string $executionId, string $confirmedPlanSha256): array
    {
        self::validateExecutionId($executionId);
        return $this->withInstallationPlan($projectRoot, $planPath, true, function (string $root, array $plan) use ($executionId, $confirmedPlanSha256): array {
            if (isset($plan['execution_id']) || $plan['status'] !== 'ready' || !hash_equals($plan['plan_sha256'], $confirmedPlanSha256)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_PLAN_MISMATCH');
            }
            $ledger = $this->ledger($root);
            $latest = $this->admissionHistory($ledger, $plan, $executionId);
            $history = array_values(array_filter($latest, static fn(array $row): bool => $row['candidate'] === $plan['candidate']));
            $prior = $history === [] ? null : $history[array_key_last($history)];
            if (!$this->hasEvent($ledger, $plan['candidate'], 'preflight', 'ready')
                && !$this->hasEvent($ledger, $plan['candidate'], 'resolve', 'ready')) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_PREFLIGHT_REQUIRED');
            }
            $sourceHead = $this->developmentHead($root, true);
            $this->assertPlanFresh($root, $plan);
            $this->assertPlanRebound($root, $plan);
            if ($prior !== null) {
                if (($prior['status'] ?? null) !== 'recovered' || ($prior['plan_sha256'] ?? null) !== $plan['plan_sha256']
                    || ($prior['post_sha256'] ?? null) !== $plan['identity']['managed_pre_sha256']) {
                    throw new RuntimeException('SCAFFOLD_EXECUTION_PREDECESSOR_NOT_RECOVERED');
                }
                $previous = $plan;
                if (isset($prior['execution_id'])) {
                    $previous['execution_id'] = $prior['execution_id'];
                }
                $this->assertRecoveredPreimage($root, $previous);
            }
            $plan['execution_id'] = $executionId;
            $plan['execution_source_head'] = $sourceHead;
            if (isset($prior['execution_id'])) {
                $plan['supersedes_execution_id'] = $prior['execution_id'];
            } elseif ($prior !== null) {
                $plan['supersedes_legacy'] = true;
            }
            $path = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/plans/' . $plan['candidate'] . '-' . $executionId . '.json');
            if (file_exists($path) || is_link($path) || file_exists($this->recoveryDirectory($root, $plan))) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
            }
            $this->persistPlan($path, $plan);
            $ledger->append($this->event($plan, 'authorize', 'ready', $plan['identity']['managed_pre_sha256'], null,
                ['execution_plan_sha256' => $this->executionPlanDigest($plan), 'preflight_rechecked' => true]));
            return $plan + ['plan_path' => ScaffoldUpgradeFileStore::relative($root, $path)];
        });
    }

    /** Apply only the bytes and identities frozen by a fresh, ready plan. */
    public function apply(string $projectRoot, string $planPath): array
    {
        return $this->withInstallationPlan($projectRoot, $planPath, false, function (string $root, array $plan): array {
            $ledger = $this->ledger($root);
            if ($plan['status'] !== 'ready') {
                throw new RuntimeException('SCAFFOLD_PLAN_BLOCKED');
            }
            $state = $this->executionState($ledger, $plan);
            $this->assertNoOtherPendingExecution($ledger, $plan);
            if (isset($plan['execution_id']) && $state !== 'ready') {
                throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
            }
            if (in_array($state, ['recovered', 'failed', 'started', 'cancelled'], true)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
            }
            if (in_array($state, ['applied', 'verified'], true)) {
                $this->assertAppliedState($root, $plan);
                return ['status' => 'applied', 'candidate' => $plan['candidate'], 'idempotent' => true];
            }
            if (isset($plan['execution_id'])) {
                $this->assertExecutionHead($root, $plan, true);
                if (isset($plan['supersedes_execution_id']) || !empty($plan['supersedes_legacy'])) {
                    $priorPlan = $plan;
                    unset($priorPlan['execution_id']);
                    if (isset($plan['supersedes_execution_id'])) {
                        $priorPlan['execution_id'] = $plan['supersedes_execution_id'];
                    }
                    $this->assertRecoveredPreimage($root, $priorPlan);
                }
            }
            $this->assertPlanFresh($root, $plan);
            $to = $this->assertPlanRebound($root, $plan);
            $this->assertManifestDigest($to, $plan['identity']['to']['manifest_sha256']);
            // Installed notification delivery must be drained in the operator's maintenance window.
            if ($this->changesNotificationExecution($plan) && $this->hasRuntimeState($root)) {
                $notification = $this->notificationExecutionPreflight($root);
                if (($notification['may_apply'] ?? false) !== true) {
                    throw new RuntimeException($notification['code']);
                }
            }
            $recovery = $this->createRecovery($root, $plan);
            $pre = $plan['identity']['managed_pre_sha256'];
            $ledger->append($this->event($plan, 'apply', 'started', $pre, null,
                isset($plan['execution_id']) ? ['recovery_manifest_sha256' => 'sha256:' . hash_file('sha256', ScaffoldPathGuard::projectPath($root, $recovery))] : []));
            try {
                $this->applyFileActions($root, $plan, $to);
                $this->assertModuleProjection($root, $plan, true);
                $this->migrateConfig($root, $plan);
                $manifest = $this->nextApplicationManifest($root, $plan, $to);
                ScaffoldUpgradeFileStore::writeJsonAtomic(ScaffoldPathGuard::projectPath($root, '.peanut/application-manifest.json'), $manifest, 0644);
                $post = $this->managedDigestFromManifest($root, $manifest);
                $ledger->append($this->event($plan, 'apply', 'applied', $pre, $post, ['recovery' => $recovery]
                    + (isset($plan['execution_id']) ? ['application_manifest_sha256' => 'sha256:' . hash_file('sha256', $root . '/.peanut/application-manifest.json')] : [])));
                return ['status' => 'applied', 'candidate' => $plan['candidate'], 'managed_post_sha256' => $post, 'recovery' => $recovery, 'idempotent' => false]
                    + (isset($plan['execution_id']) ? ['execution_id' => $plan['execution_id']] : []);
            } catch (Throwable $exception) {
                $ledger->append($this->event($plan, 'apply', 'failed', $pre, null, ['error' => $exception->getMessage(), 'recovery' => $recovery]));
                throw $exception;
            }
        });
    }

    /** Write managed paths and their baseline snapshots in deployment order. */
    private function applyFileActions(string $root, array $plan, ScaffoldManifest $to): void
    {
        $writes = 0;
        foreach ($plan['actions'] as $action) {
            if (!in_array($action['action'], ['rename', 'rename-preserve'], true)) {
                continue;
            }
            $this->assertActionFresh($root, $action);
            $artifact = $this->targetContent($to, $action, $plan);
            $targetPath = ScaffoldPathGuard::projectPath($root, $action['path']);
            if ($action['action'] === 'rename-preserve') {
                if (($action['rename_preserve'] ?? null) === 'source') {
                    $sourcePath = ScaffoldPathGuard::projectPath($root, (string) $action['rename_from']);
                    $sourceContent = file_get_contents($sourcePath);
                    if (!is_string($sourceContent)) {
                        throw new RuntimeException('SCAFFOLD_RENAME_SOURCE_READ_FAILED: ' . $action['rename_from']);
                    }
                    ScaffoldUpgradeFileStore::writeAtomic($targetPath, $sourceContent, (int) $action['rename_from_current']['mode']);
                } elseif (($action['rename_preserve'] ?? null) !== 'target') {
                    throw new RuntimeException('SCAFFOLD_RENAME_PRESERVE_INVALID: ' . $action['path']);
                }
            } else {
                ScaffoldUpgradeFileStore::writeAtomic($targetPath, $artifact, (int) $action['mode']);
            }
            $baseline = '.peanut/scaffold-baseline/' . $to->version() . '/files/' . $action['path'];
            ScaffoldUpgradeFileStore::writeAtomic(ScaffoldPathGuard::projectPath($root, $baseline), $artifact, 0644);
            $sourcePath = ScaffoldPathGuard::projectPath($root, (string) $action['rename_from']);
            if (file_exists($sourcePath)) {
                if (!is_file($sourcePath) || is_link($sourcePath) || !unlink($sourcePath)) {
                    throw new RuntimeException('SCAFFOLD_ATOMIC_RENAME_SOURCE_DELETE_FAILED: ' . $action['rename_from']);
                }
                ScaffoldUpgradeFileStore::pruneEmptyParents(dirname($sourcePath), $root);
            }
            $writes++;
            if ($this->failAfterReplacements !== null && $writes >= $this->failAfterReplacements) {
                throw new RuntimeException('SCAFFOLD_FAULT_INJECTED');
            }
        }
        foreach ($plan['actions'] as $action) {
            if ($action['action'] !== 'delete') {
                continue;
            }
            $this->assertActionFresh($root, $action);
            $target = ScaffoldPathGuard::projectPath($root, $action['path']);
            if (!unlink($target)) {
                throw new RuntimeException('SCAFFOLD_ATOMIC_DELETE_FAILED: ' . $action['path']);
            }
            ScaffoldUpgradeFileStore::pruneEmptyParents(dirname($target), $root);
            $writes++;
            if ($this->failAfterReplacements !== null && $writes >= $this->failAfterReplacements) {
                throw new RuntimeException('SCAFFOLD_FAULT_INJECTED');
            }
        }
        foreach ($plan['actions'] as $action) {
            if (!in_array($action['action'], ['create', 'replace', 'regenerate'], true)) {
                continue;
            }
            $this->assertActionFresh($root, $action);
            $artifact = $this->targetContent($to, $action, $plan);
            $destination = ScaffoldPathGuard::projectPath($root, $action['path']);
            $live = $artifact;
            if (isset($action['composer_updates'])) {
                $live = $this->projectComposerPackages((string) file_get_contents($destination), $artifact, $action['composer_updates']);
                if ($live === null || !hash_equals($action['application_sha256'], hash('sha256', $live))) {
                    throw new RuntimeException('SCAFFOLD_COMPOSER_PROJECTION_CHANGED');
                }
            }
            if (isset($action['workspace_importers'])) {
                $live = $this->projectWorkspaceImporters($artifact, $action['workspace_importers']);
                if (!hash_equals($action['application_sha256'], hash('sha256', $live))) {
                    throw new RuntimeException('SCAFFOLD_LOCK_PROJECTION_CHANGED: ' . $action['path']);
                }
            }
            if (isset($action['api_version'])) {
                $live = $this->apiVersionBytes((string) file_get_contents($destination), $action['path'], $action['api_version']);
                if (!hash_equals($action['application_sha256'], hash('sha256', $live))) {
                    throw new RuntimeException('SCAFFOLD_API_PROJECTION_CHANGED: ' . $action['path']);
                }
            }
            ScaffoldUpgradeFileStore::writeAtomic($destination, $live, (int) $action['mode']);
            $baseline = '.peanut/scaffold-baseline/' . $to->version() . '/files/' . $action['path'];
            ScaffoldUpgradeFileStore::writeAtomic(ScaffoldPathGuard::projectPath($root, $baseline), $artifact, 0644);
            $writes++;
            if ($this->failAfterReplacements !== null && $writes >= $this->failAfterReplacements) {
                throw new RuntimeException('SCAFFOLD_FAULT_INJECTED');
            }
        }
        foreach ($plan['actions'] as $action) {
            if ($action['action'] !== 'preserve') {
                continue;
            }
            $this->assertActionFresh($root, $action);
            $artifact = $this->baselineContent($root, $to, $action, $plan);
            $baseline = '.peanut/scaffold-baseline/' . $to->version() . '/files/' . $action['path'];
            ScaffoldUpgradeFileStore::writeAtomic(ScaffoldPathGuard::projectPath($root, $baseline), $artifact, 0644);
        }
    }

    /** Verify the target scaffold and its newly adopted current-version snapshot. */
    public function verify(string $projectRoot, string $planPath): array
    {
        return $this->locked($projectRoot, function (string $root) use ($planPath): array {
            $plan = $this->loadPlan($root, $planPath);
            $ledger = $this->ledger($root);
            $state = $this->executionState($ledger, $plan);
            if ($state === 'verified') {
                $this->assertNoOtherPendingExecution($ledger, $plan);
                if (isset($plan['execution_id'])) {
                    $this->assertExecutionHead($root, $plan, false);
                }
                [$application] = $this->assertAppliedState($root, $plan);
                return ['status' => 'verified', 'candidate' => $plan['candidate'], 'idempotent' => true,
                    'baseline_cleanup' => $this->retirePreviousBaseline($root, $plan, $application)];
            }
            if (!in_array($state, ['applied','verified'], true)) {
                throw new RuntimeException('SCAFFOLD_APPLY_NOT_COMMITTED');
            }
            $this->assertNoOtherPendingExecution($ledger, $plan);
            if (isset($plan['execution_id'])) {
                $this->assertExecutionHead($root, $plan, false);
            }
            [$application, $actualAppOwned] = $this->assertAppliedState($root, $plan);
            $post = $this->managedDigestFromManifest($root, $application);
            $ledger->append($this->event($plan, 'verify', 'verified', $plan['identity']['managed_pre_sha256'], $post));
            return ['status' => 'verified', 'candidate' => $plan['candidate'], 'managed_post_sha256' => $post, 'app_owned_sha256' => $actualAppOwned['digest'], 'idempotent' => false,
                'baseline_cleanup' => $this->retirePreviousBaseline($root, $plan, $application)];
        });
    }

    public function recover(string $projectRoot, string $planPath, bool $checkOnly = false): array
    {
        return $this->withInstallationPlan($projectRoot, $planPath, true, function (string $root, array $plan) use ($checkOnly): array {
            $this->retainedUpstreamDeletions($root, $plan);
            $ledger = $this->ledger($root);
            $state = $this->executionState($ledger, $plan);
            $this->assertNoOtherPendingExecution($ledger, $plan);
            if ($state === 'recovered') {
                $proof = $this->assertRecoveredPreimage($root, $plan);
                return ['status' => 'recovered', 'candidate' => $plan['candidate'], 'tree_sha256' => $proof['pre_tree_sha256'], 'idempotent' => true];
            }
            if (!in_array($state, ['started', 'applied', 'verified', 'failed'], true)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_RECOVERY_DENIED');
            }
            // An old-format recovery cannot overwrite a later explicit execution.
            if (!isset($plan['execution_id'])) {
                $seen = false;
                foreach ($ledger->all() as $row) {
                    if ($row['candidate'] === $plan['candidate'] && ($row['operation'] ?? null) === 'apply' && ($row['status'] ?? null) === 'started') {
                        $seen = true;
                    } elseif ($seen && isset($row['execution_id']) && ($row['operation'] ?? null) === 'apply') {
                        throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
                    }
                }
            }
            $manifestPath = $this->recoveryDirectory($root, $plan) . '/recovery.json';
            if (!is_file($manifestPath)) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_NOT_FOUND');
            }
            $this->assertRecoveryDigest($root, $plan, $manifestPath);
            $recovery = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($recovery) || ($recovery['candidate'] ?? null) !== $plan['candidate'] || ($recovery['execution_id'] ?? null) !== ($plan['execution_id'] ?? null) || !is_array($recovery['files'] ?? null)
                || !hash_equals((string) ($recovery['pre_tree_sha256'] ?? ''), 'sha256:' . hash('sha256', self::canonicalJson($recovery['files'])))) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_INVALID');
            }
            $this->assertConfigRecovery($root, $plan);
            if (isset($plan['execution_id'])) {
                $this->assertExecutionHead($root, $plan, false, array_keys($recovery['files']));
                $this->assertExecutionRecoveryFiles($root, $plan, $recovery, $state);
                // Even an already restored tree needs intact original recovery bytes.
                foreach ($recovery['files'] as $relative => $before) {
                    if ($before['present']) {
                        ScaffoldUpgradeFileStore::baselineRecoveryBytes(dirname($manifestPath), $relative, $before);
                    }
                }
            }
            if ($checkOnly) {
                if (!isset($plan['execution_id']) || $state !== 'failed') {
                    throw new RuntimeException('SCAFFOLD_EXECUTION_RECOVERY_DENIED');
                }
                return ['status' => 'recoverable', 'candidate' => $plan['candidate'], 'execution_id' => $plan['execution_id']];
            }
            $already = ScaffoldUpgradeFileStore::restore($root, $manifestPath, $recovery);
            $this->assertModuleProjection($root, $plan);
            if (isset($plan['execution_id'])) {
                $this->assertPlanFresh($root, $plan);
                $this->assertExecutionHead($root, $plan, true);
            }
            $ledger->append($this->event($plan, 'recover', 'recovered', $plan['identity']['managed_pre_sha256'], $plan['identity']['managed_pre_sha256']));
            return ['status' => 'recovered', 'candidate' => $plan['candidate'], 'tree_sha256' => $recovery['pre_tree_sha256'], 'idempotent' => $already];
        });
    }

    /** Verify an already recovered tree without rewriting any application file. */
    public function verifyRecovery(string $projectRoot, string $planPath): array
    {
        return $this->locked($projectRoot, function (string $root) use ($planPath): array {
            $plan = $this->loadPlan($root, $planPath);
            if (isset($plan['execution_id']) && $this->executionState($this->ledger($root), $plan, true) !== 'recovered') {
                throw new RuntimeException('SCAFFOLD_EXECUTION_RECOVERY_DENIED');
            }
            $this->retainedUpstreamDeletions($root, $plan);
            $manifestPath = $this->recoveryDirectory($root, $plan) . '/recovery.json';
            if (!is_file($manifestPath) || is_link($manifestPath)) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_NOT_FOUND');
            }
            $this->assertRecoveryDigest($root, $plan, $manifestPath);
            $recovery = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($recovery) || ($recovery['candidate'] ?? null) !== $plan['candidate'] || ($recovery['execution_id'] ?? null) !== ($plan['execution_id'] ?? null)
                || !is_array($recovery['files'] ?? null)
                || !hash_equals(
                    (string) ($recovery['pre_tree_sha256'] ?? ''),
                    'sha256:' . hash('sha256', self::canonicalJson($recovery['files'])),
                )
                || !ScaffoldUpgradeFileStore::matches($root, $recovery)) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_VERIFY_FAILED');
            }
            $this->assertModuleProjection($root, $plan);
            return [
                'status' => 'recovered',
                'candidate' => $plan['candidate'],
                'tree_sha256' => $recovery['pre_tree_sha256'],
                'read_only' => true,
            ];
        });
    }

    private function validatePublishedReleaseLock(
        string $root,
        string $releaseLockPath,
        string $releaseLockSha256,
        string $releaseVersion,
        string $sourceCommit,
        string $sourceTree,
        string $inventorySha256,
        ?string $manifestSha256,
    ): string {
        $lockPath = ScaffoldPathGuard::existingFileWithin($root, $releaseLockPath, 'SCAFFOLD_RELEASE_ADOPTION_LOCK_INVALID');
        if (!str_starts_with($lockPath, $root . '/.peanut/upgrades/release-proofs/')) {
            throw new RuntimeException('SCAFFOLD_RELEASE_ADOPTION_LOCK_INVALID');
        }
        $lockRaw = file_get_contents($lockPath);
        if (!is_string($lockRaw) || !hash_equals($releaseLockSha256, 'sha256:' . hash('sha256', $lockRaw))) {
            throw new RuntimeException('SCAFFOLD_RELEASE_ADOPTION_LOCK_CHANGED');
        }
        try {
            $lock = json_decode($lockRaw, true, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('SCAFFOLD_RELEASE_ADOPTION_LOCK_INVALID', 0, $exception);
        }
        if (!is_array($lock) || ($lock['schema_version'] ?? null) !== 1
            || ($lock['protocol'] ?? null) !== 'peanut.release-candidate-lock.v1'
            || ($lock['version'] ?? null) !== $releaseVersion
            || ($lock['tag'] ?? null) !== 'v' . $releaseVersion
            || ($lock['candidate']['commit'] ?? null) !== $sourceCommit
            || ($lock['candidate']['tree'] ?? null) !== $sourceTree
            || ($lock['inputs']['application_template_inventory_sha256'] ?? null) !== $inventorySha256
            || ($manifestSha256 !== null
                && ($lock['inputs']['scaffold_manifest_sha256'] ?? null) !== substr($manifestSha256, 7))) {
            throw new RuntimeException('SCAFFOLD_RELEASE_ADOPTION_LOCK_INVALID');
        }
        return $lockPath;
    }

    private function validateUpgradeSourceSelection(string $root, ?array $selection, ScaffoldManifest $to): ?array
    {
        if ($selection === null) {
            if ($to->sourceIdentity()['kind'] === 'local') { throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_PACKAGE_REQUIRED'); }
            return null;
        }
        if ($to->sourceIdentity()['kind'] === 'local' && !isset($selection['template_package_path'])) {
            throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_PACKAGE_REQUIRED');
        }
        if (isset($selection['template_package_path'])) {
            $sourceIdentity = ScaffoldSourceIdentity::from($selection, true);
            $local = $sourceIdentity['kind'] === 'local';
            $expectedKeys = array_merge(['repository', 'requested_ref', 'channel'],
                $local ? ['source_identity'] : ['commit', 'tree'], ['template_package_path', 'template_package_sha256']);
            if (!$local && isset($selection['source_identity'])) { $expectedKeys[] = 'source_identity'; }
            $actualKeys = array_keys(array_diff_key($selection, ['source_checkout' => true]));
            sort($expectedKeys, SORT_STRING); sort($actualKeys, SORT_STRING);
            if ($actualKeys !== $expectedKeys
                || (isset($selection['source_checkout']) && $selection['channel'] !== 'development')
                || (!$local && $selection['repository'] !== 'peanut-business/peanut-admin-code')
                || ($local && ($selection['channel'] !== 'development'
                    || ($selection['repository'] !== null && !is_string($selection['repository']))))
                || !in_array($selection['channel'], ['development', 'stable', 'prerelease'], true)
                || ($selection['channel'] !== 'development' && ($selection['requested_ref'] !== 'v' . $to->version()
                    || ($selection['channel'] === 'stable') === str_contains($to->version(), '-')))
                || preg_match('/^sha256:[a-f0-9]{64}$/D', (string) $selection['template_package_sha256']) !== 1) {
                throw new RuntimeException('SCAFFOLD_TEMPLATE_SOURCE_SELECTION_INVALID');
            }
            $file = ScaffoldPathGuard::existingFileWithin($root, $selection['template_package_path'], 'SCAFFOLD_TEMPLATE_SOURCE_METADATA_INVALID');
            if ('sha256:' . hash_file('sha256', $file) !== $selection['template_package_sha256']) { throw new RuntimeException('SCAFFOLD_TEMPLATE_SOURCE_METADATA_CHANGED'); }
            $metadata = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if (($metadata['protocol'] ?? null) !== 'peanut.template-package.v1'
                || preg_match('/^[a-f0-9]{64}$/D', (string) ($metadata['archive']['sha256'] ?? '')) !== 1
                || $file !== $root . '/.peanut/upgrades/template-packages/' . $metadata['archive']['sha256'] . '/template-package.json'
                || $to->path !== dirname($file) . '/scaffold-manifest.json'
                || $to->digest() !== 'sha256:' . ($metadata['scaffold_manifest_sha256'] ?? '')
                || ($metadata['version'] ?? null) !== $to->version() || ($metadata['edition'] ?? null) !== ($to->data['edition']['name'] ?? null)
                || ($metadata['source']['repository'] ?? null) !== $selection['repository']
                || ScaffoldSourceIdentity::from($metadata['source'] ?? [], true) !== $sourceIdentity || $sourceIdentity !== $to->sourceIdentity()
                || ($metadata['source']['inventory_sha256'] ?? null) !== $to->release()['inventory_sha256']) {
                throw new RuntimeException('SCAFFOLD_TEMPLATE_SOURCE_IDENTITY_MISMATCH');
            }
            if ($selection['channel'] === 'development' && $selection['requested_ref'] !== 'local:' . ($local ? $sourceIdentity['snapshot_sha256'] : $metadata['archive']['sha256'])) {
                throw new RuntimeException('SCAFFOLD_TEMPLATE_LOCAL_SOURCE_INVALID');
            }
            return $selection;
        }
        if (array_keys($selection) !== ['repository', 'requested_ref', 'channel', 'commit', 'tree', 'release_lock_path', 'release_lock_sha256']
            || $selection['repository'] !== 'peanut-business/peanut-admin-code'
            || !is_string($selection['requested_ref']) || $selection['requested_ref'] === ''
            || strlen($selection['requested_ref']) > 255
            || preg_match('/[\x00-\x20\x7f]/', $selection['requested_ref']) === 1
            || !in_array($selection['channel'], ['prerelease', 'stable'], true)
            || ($selection['channel'] === 'stable' && str_contains($to->version(), '-'))
            || ($selection['channel'] === 'prerelease' && !str_contains($to->version(), '-'))
            || preg_match('/^[a-f0-9]{40}$/D', (string) $selection['commit']) !== 1
            || preg_match('/^[a-f0-9]{40}$/D', (string) $selection['tree']) !== 1
            || !is_string($selection['release_lock_path'])
            || preg_match('/^sha256:[a-f0-9]{64}$/D', (string) $selection['release_lock_sha256']) !== 1) {
            throw new RuntimeException('SCAFFOLD_UPGRADE_SOURCE_SELECTION_INVALID');
        }
        $selection['release_lock_path'] = $this->validatePublishedReleaseLock(
            $root,
            $selection['release_lock_path'],
            $selection['release_lock_sha256'],
            $to->version(),
            $selection['commit'],
            $selection['tree'],
            $to->release()['inventory_sha256'],
            null,
        );
        return $selection;
    }

    /** Read-only presence rule matching EditionProjector::workflow's registered file projection. */
    private function localDevelopmentSource(array $base, ScaffoldManifest $to, array $selection, string $profile, string $workflow, string $fromVersion, ?array $workflowPaths): array
    {
        $baseIdentity = ScaffoldSourceIdentity::from($base, true);
        $targetIdentity = $to->sourceIdentity();
        $developmentBase = ($base['channel'] ?? null) === 'development'
            && array_key_exists('release_version', $base) && $base['release_version'] === null;
        $releaseBase = $baseIdentity['kind'] === 'git'
            && ($base['repository'] ?? null) === 'peanut-business/peanut-admin-code'
            && in_array($base['channel'] ?? null, ['stable', 'prerelease'], true)
            && ($base['release_version'] ?? null) === $fromVersion
            && ($base['requested_ref'] ?? null) === 'v' . $fromVersion
            && (($base['channel'] === 'stable') === !str_contains($fromVersion, '-'));
        if ((!$developmentBase && !$releaseBase)
            || ($selection['channel'] ?? null) !== 'development' || !isset($selection['template_package_path'])
            || !in_array($profile, ['minimal', 'standard', 'full'], true) || !in_array($workflow, ['none', 'runtime', 'full'], true)
            || Semver::compare($fromVersion, $to->version()) > 0) { throw new RuntimeException('SCAFFOLD_LOCAL_DEVELOPMENT_SOURCE_INVALID'); }
        $metadata = json_decode((string) file_get_contents($selection['template_package_path']), true, 512, JSON_THROW_ON_ERROR);
        $directory = dirname($selection['template_package_path']);
        $proofPath = ScaffoldPathGuard::existingFileWithin($directory, $directory . '/source-snapshot.json', 'SCAFFOLD_LOCAL_SOURCE_PROOF_REQUIRED');
        if (filesize($proofPath) > 33554432 || hash_file('sha256', $proofPath) !== ($metadata['source_snapshot_sha256'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_PROOF_CHANGED');
        }
        $proof = json_decode((string) file_get_contents($proofPath), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($proof)) { throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_PROOF_INVALID'); }
        $inputs = ScaffoldSourceIdentity::validateProof($proof, $targetIdentity);
        $inventory = $inputs['inventory'];
        $target = $metadata['source'] ?? [];
        if (isset($selection['source_checkout']) && ScaffoldSourceIdentity::local($selection['source_checkout']) !== $targetIdentity) {
            throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_CHECKOUT_CHANGED');
        }
        foreach (['inventory' => ['inventory_base64', $to->release()['inventory_sha256']],
            'edition_profile' => ['edition_profile_base64', $to->data['edition']['source_sha256'] ?? null]] as [$key, $expected]) {
            if (hash('sha256', base64_decode($proof[$key], true)) !== $expected) { throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_INPUT_CHANGED'); }
        }
        if (($inventory['template_version'] ?? null) !== $to->version()
            || ScaffoldSourceIdentity::from($target, true) !== $targetIdentity
            || ($target['channel'] ?? null) !== 'development' || !array_key_exists('release_version', $target) || $target['release_version'] !== null
            || ($target['inventory_sha256'] ?? null) !== $to->release()['inventory_sha256']
            || ($target['edition_profile_sha256'] ?? null) !== ($to->data['edition']['source_sha256'] ?? null)
            || ($metadata['workflow'] ?? null) !== $workflow || ($to->release()['workflow'] ?? null) !== $workflow
            || preg_match('/^[a-f0-9]{64}$/D', (string) ($base['inventory_sha256'] ?? '')) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', (string) ($base['edition_profile_sha256'] ?? '')) !== 1
            || !in_array($metadata['profile'] ?? null, ['minimal', 'standard', 'full'], true)) {
            throw new RuntimeException('SCAFFOLD_LOCAL_DEVELOPMENT_SOURCE_INVALID');
        }
        $createPath = ScaffoldPathGuard::existingFileWithin($directory, $directory . '/template-create.json', 'SCAFFOLD_LOCAL_PAYLOAD_REQUIRED');
        if (filesize($createPath) > 33554432 || hash_file('sha256', $createPath) !== ($metadata['create_manifest_sha256'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_LOCAL_PAYLOAD_CHANGED');
        }
        $create = json_decode((string) file_get_contents($createPath), true, 512, JSON_THROW_ON_ERROR);
        if (($create['protocol'] ?? null) !== 'peanut.template-create.v1' || !is_array($create['files'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_LOCAL_PAYLOAD_INVALID');
        }
        $payload = []; $seen = []; $managed = $to->files();
        foreach ($create['files'] as $file) {
            $path = ScaffoldManifest::path((string) ($file['path'] ?? ''));
            $source = (($file['classification'] ?? null) === 'app-owned' ? 'defaults/' : 'files/') . $path;
            if (isset($seen[$path]) || ($file['source'] ?? null) !== $source || !in_array($file['mode'] ?? null, [0644, 0755], true)
                || !in_array($file['classification'] ?? null, ['managed', 'generated-managed', 'app-owned'], true)) {
                throw new RuntimeException('SCAFFOLD_LOCAL_PAYLOAD_INVALID');
            }
            $seen[$path] = true;
            $actual = ScaffoldPathGuard::existingFileWithin($directory, ScaffoldPathGuard::projectPath($directory, $source), 'SCAFFOLD_LOCAL_PAYLOAD_REQUIRED');
            if (hash_file('sha256', $actual) !== ($file['sha256'] ?? null) || (fileperms($actual) & 0777) !== $file['mode']) {
                throw new RuntimeException('SCAFFOLD_LOCAL_PAYLOAD_CHANGED');
            }
            if ($file['classification'] !== 'app-owned') {
                $entry = $managed[$path] ?? [];
                if (($entry['template_sha256'] ?? null) !== $file['sha256'] || ($entry['mode'] ?? null) !== $file['mode']
                    || ($entry['classification'] ?? null) !== $file['classification']) { throw new RuntimeException('SCAFFOLD_LOCAL_PAYLOAD_MANIFEST_MISMATCH'); }
                unset($managed[$path]);
            }
            $payload[] = array_intersect_key($file, array_flip(['path', 'mode', 'sha256', 'classification']));
        }
        if ($managed !== [] || self::canonicalJson($payload) !== self::canonicalJson($proof['payload_files'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_LOCAL_PAYLOAD_MANIFEST_MISMATCH');
        }
        $excluded = [];
        foreach ($inventory['files'] as $row) {
            if (!is_array($row['profiles'] ?? null) || !is_string($row['target'] ?? null)
                || array_diff($row['profiles'], ['minimal', 'standard', 'full']) !== []) { throw new RuntimeException('SCAFFOLD_LOCAL_SOURCE_INVENTORY_INVALID'); }
            if (($row['classification'] ?? null) !== 'excluded' && in_array($profile, $row['profiles'], true)
                && !in_array($metadata['profile'], $row['profiles'], true)) { throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PROFILE_NOT_CONTAINED'); }
            if (!in_array($profile, $row['profiles'], true)) { $excluded[] = $row['target']; }
        }
        if ($workflowPaths !== null) {
            // Legacy APPs do not declare a workflow selection. Its real baseline
            // remains the authority; do not infer a different workflow from source.
            foreach ($workflowPaths as $path) {
                if ($this->workflowPathSelected($path, $workflow) !== true) { throw new RuntimeException('SCAFFOLD_DEVELOPMENT_WORKFLOW_BASELINE_MISMATCH'); }
            }
        }
        sort($excluded, SORT_STRING);
        return ['relation' => ['kind' => 'local_snapshot', 'base' => $baseIdentity, 'target' => $targetIdentity,
            'base_inventory_sha256' => $base['inventory_sha256'], 'target_inventory_sha256' => $target['inventory_sha256']],
            'excluded_paths' => $excluded];
    }

    /** Read-only presence rule matching EditionProjector::workflow's registered file projection. */
    private function workflowPathSelected(string $path, string $workflow): ?bool
    {
        $belongs = str_starts_with($path, 'server/app/modules/peanut/workflow/')
            || str_starts_with($path, 'web/src/modules/peanut-workflow/') || str_starts_with($path, 'plugins/peanut.workflow/')
            || str_starts_with($path, 'server/app/modules/peanut/article/src/Integration/Workflow/')
            || str_starts_with($path, 'server/app/modules/peanut/article/resources/workflows/')
            || str_starts_with($path, 'web/src/modules/peanut-article/workflow/')
            || str_starts_with($path, 'web/src/modules/peanut-article/views/review/')
            || $path === 'server/app/command/WorkflowInstallManaged.php';
        if (!$belongs) { return null; }
        $design = str_starts_with($path, 'web/src/modules/peanut-workflow/designer/')
            || in_array($path, ['server/app/modules/peanut/workflow/route/design.php',
                'server/app/modules/peanut/workflow/src/Controller/WorkflowDefinitionController.php',
                'server/app/modules/peanut/workflow/src/Application/WorkflowDefinitionService.php',
                'server/app/modules/peanut/workflow/src/Http/WorkflowJsonProjection.php'], true);
        return $workflow !== 'none' && ($workflow !== 'runtime' || !$design);
    }

    private function recordedWorkflowPaths(ScaffoldManifest $from): array
    {
        $paths = array_values(array_filter(array_keys($from->files()),
            fn(string $path): bool => $this->workflowPathSelected($path, 'full') !== null));
        sort($paths, SORT_STRING);
        return $paths;
    }

    /** Absence stays absent in APP identity; the target selection still needs baseline/Git proof. */
    private function developmentWorkflow(array $application, ScaffoldManifest $from, ScaffoldManifest $to): array
    {
        $present = array_key_exists('workflow', $application);
        $workflow = $present ? $application['workflow'] : ($to->release()['workflow'] ?? null);
        if (!is_string($workflow) || !in_array($workflow, ['none', 'runtime', 'full'], true)
            || !$from->isRecordedBaseline()) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_WORKFLOW_INVALID');
        }
        return ['present' => $present, 'selection' => $workflow,
            'paths' => $present ? null : $this->recordedWorkflowPaths($from)];
    }

    /** Validate the immutable development target and ancestry when the base is Git. */
    private function developmentSource(array $base, ScaffoldManifest $to, array $selection, string $profile, string $workflow, string $fromVersion, ?array $workflowPaths = null): array
    {
        if ($to->sourceIdentity()['kind'] === 'local') {
            return $this->localDevelopmentSource($base, $to, $selection, $profile, $workflow, $fromVersion, $workflowPaths);
        }
        $repository = 'peanut-business/peanut-admin-code';
        $baseIdentity = ScaffoldSourceIdentity::from($base, true);
        $localBase = $baseIdentity['kind'] === 'local';
        $checkout = $selection['source_checkout'] ?? null;
        if (!is_string($checkout) || !str_starts_with($checkout, '/') || realpath($checkout) !== $checkout
            || !is_dir($checkout) || is_link($checkout) || ($selection['channel'] ?? null) !== 'development'
            || !isset($selection['template_package_path']) || (!$localBase && ($base['repository'] ?? null) !== $repository)
            || ($base['channel'] ?? null) !== 'development' || !array_key_exists('release_version', $base)
            || $base['release_version'] !== null || Semver::compare($fromVersion, $to->version()) > 0
            || !in_array($profile, ['minimal', 'standard', 'full'], true)
            || !in_array($workflow, ['none', 'runtime', 'full'], true)) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_SOURCE_INVALID');
        }
        $git = function (array $args, bool $ancestry = false) use ($checkout): string {
            // Explicit environment prevents inherited Git object/config overrides.
            $environment = ['PATH' => (string) getenv('PATH'), 'TMPDIR' => sys_get_temp_dir(), 'LC_ALL' => 'C',
                'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_NO_REPLACE_OBJECTS' => '1', 'GIT_NO_LAZY_FETCH' => '1'];
            $pipes = [];
            $process = proc_open(array_merge(['git', '--no-replace-objects', '-C', $checkout], $args),
                [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
            if (!is_resource($process)) { throw new RuntimeException('SCAFFOLD_DEVELOPMENT_GIT_UNAVAILABLE'); }
            $output = stream_get_contents($pipes[1], 8388609); $error = stream_get_contents($pipes[2], 65537);
            fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($process);
            if ($code !== 0 || $error !== '' || strlen($output) > 8388608) {
                throw new RuntimeException($ancestry ? 'SCAFFOLD_DEVELOPMENT_NOT_SUCCESSOR' : 'SCAFFOLD_DEVELOPMENT_GIT_REJECTED');
            }
            return $output;
        };
        if (trim($git(['rev-parse', '--show-toplevel'])) !== $checkout) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_REPOSITORY_INVALID');
        }
        $metadata = json_decode((string) file_get_contents($selection['template_package_path']), true, 512, JSON_THROW_ON_ERROR);
        $packageProfile = $metadata['profile'] ?? null;
        if (!in_array($packageProfile, ['minimal', 'standard', 'full'], true)
            || ($metadata['workflow'] ?? null) !== $workflow
            || ($to->release()['workflow'] ?? null) !== $workflow) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PROFILE_INVALID');
        }
        $target = $metadata['source'] ?? [];
        $identities = [];
        $excluded = [];
        foreach ($localBase ? ['target' => $target] : ['base' => $base, 'target' => $target] as $side => $source) {
            foreach (['commit', 'tree'] as $key) {
                if (preg_match('/^[a-f0-9]{40}$/D', (string) ($source[$key] ?? '')) !== 1) {
                    throw new RuntimeException('SCAFFOLD_DEVELOPMENT_IDENTITY_INVALID');
                }
            }
            if (preg_match('/^[a-f0-9]{64}$/D', (string) ($source['inventory_sha256'] ?? '')) !== 1
                || preg_match('/^[a-f0-9]{64}$/D', (string) ($source['edition_profile_sha256'] ?? '')) !== 1
                || trim($git(['rev-parse', '--verify', $source['commit'] . '^{commit}'])) !== $source['commit']
                || trim($git(['rev-parse', '--verify', $source['commit'] . '^{tree}'])) !== $source['tree']) {
                throw new RuntimeException('SCAFFOLD_DEVELOPMENT_IDENTITY_INVALID');
            }
            $inventoryBytes = $git(['show', $source['commit'] . ':scaffold/application-template-inventory.json']);
            $editionBytes = $git(['show', $source['commit'] . ':scaffold/edition-profiles.json']);
            if (hash('sha256', $inventoryBytes) !== $source['inventory_sha256']
                || hash('sha256', $editionBytes) !== $source['edition_profile_sha256']) {
                throw new RuntimeException('SCAFFOLD_DEVELOPMENT_SOURCE_DIGEST_CHANGED');
            }
            $inventory = json_decode($inventoryBytes, true, 512, JSON_THROW_ON_ERROR);
            if (($inventory['protocol'] ?? null) !== 'peanut.create-app-inventory.v2'
                || ($inventory['template_version'] ?? null) !== ($side === 'base' ? $fromVersion : $to->version())) {
                throw new RuntimeException('SCAFFOLD_DEVELOPMENT_INVENTORY_INVALID');
            }
            if ($side === 'base' && $workflowPaths !== null) {
                $expectedPaths = [];
                $available = 0;
                foreach ($inventory['files'] ?? [] as $row) {
                    if (($row['classification'] ?? null) === 'excluded'
                        || !in_array($profile, $row['profiles'] ?? [], true)) { continue; }
                    $included = $this->workflowPathSelected((string) ($row['target'] ?? ''), $workflow);
                    if ($included !== null) { $available++; }
                    if ($included === true) { $expectedPaths[] = $row['target']; }
                }
                sort($expectedPaths, SORT_STRING);
                if ($available === 0 || $workflowPaths !== $expectedPaths) {
                    throw new RuntimeException('SCAFFOLD_DEVELOPMENT_WORKFLOW_BASELINE_MISMATCH');
                }
            }
            if ($side === 'target') {
                if (($target['repository'] ?? null) !== $repository || ($target['channel'] ?? null) !== 'development'
                    || !array_key_exists('release_version', $target) || $target['release_version'] !== null
                    || $target['commit'] !== $selection['commit'] || $target['tree'] !== $selection['tree']
                    || $target['inventory_sha256'] !== $to->release()['inventory_sha256']
                    || $target['edition_profile_sha256'] !== ($to->data['edition']['source_sha256'] ?? null)) {
                    throw new RuntimeException('SCAFFOLD_DEVELOPMENT_TARGET_INVALID');
                }
                foreach ($inventory['files'] ?? [] as $row) {
                    if (!is_array($row['profiles'] ?? null) || !is_string($row['target'] ?? null)
                        || array_diff($row['profiles'], ['minimal', 'standard', 'full']) !== []) {
                        throw new RuntimeException('SCAFFOLD_DEVELOPMENT_INVENTORY_INVALID');
                    }
                    // Same registered selection as ApplicationCreator, never a profile rank guess.
                    if (in_array($profile, $row['profiles'], true) && !in_array($packageProfile, $row['profiles'], true)
                        && ($row['classification'] ?? null) !== 'excluded') {
                        throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PROFILE_NOT_CONTAINED');
                    }
                    if (!in_array($profile, $row['profiles'], true)) { $excluded[] = $row['target']; }
                }
            }
            $identities[$side] = array_intersect_key($source, array_flip(['commit', 'tree', 'inventory_sha256']));
        }
        if ($localBase) {
            if ($workflowPaths !== null) {
                foreach ($workflowPaths as $path) {
                    if ($this->workflowPathSelected($path, $workflow) !== true) {
                        throw new RuntimeException('SCAFFOLD_DEVELOPMENT_WORKFLOW_BASELINE_MISMATCH');
                    }
                }
            }
            sort($excluded, SORT_STRING);
            return ['relation' => ['kind' => 'local_snapshot', 'base' => $baseIdentity, 'target' => $to->sourceIdentity(),
                'base_inventory_sha256' => $base['inventory_sha256'], 'target_inventory_sha256' => $target['inventory_sha256']],
                'excluded_paths' => $excluded];
        }
        $git(['merge-base', '--is-ancestor', $base['commit'], $target['commit']], true);
        sort($excluded, SORT_STRING);
        return ['relation' => ['kind' => 'development_successor', 'repository' => $repository,
            'base' => $identities['base'], 'target' => $identities['target']], 'excluded_paths' => $excluded];
    }

    /** Reload the same authenticated archive with the plan-bound registered application selection. */
    private function planTarget(string $root, array $plan): ScaffoldManifest
    {
        $to = ScaffoldManifest::load($plan['manifest_paths']['to']);
        if (!isset($plan['identity']['development_source'])) { return $to; }
        $selection = $this->validateUpgradeSourceSelection($root, $plan['identity']['source_selection'], $to);
        $context = $plan['identity']['development_source'];
        [$application] = $this->applicationManifest($root, checkProtectedBytes: !isset($plan['identity']['installation_adopter']));
        $base = $plan['identity']['from']['generation_source'] ?? [];
        if (($application['application']['profile'] ?? null) !== ($context['profile'] ?? null)
            || !is_bool($context['workflow_present'] ?? null)
            || array_key_exists('workflow', $application['application']) !== $context['workflow_present']
            || ($context['workflow_present'] && $application['application']['workflow'] !== ($context['workflow'] ?? null))
            || $this->releaseIdentity($to) !== $plan['identity']['to']) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED');
        }
        if (ScaffoldSourceIdentity::from($base, true) !== ScaffoldSourceIdentity::from($plan['identity']['from'])) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED');
        }
        foreach (['inventory_sha256' => 'inventory_sha256'] as $source => $release) {
            if (($base[$source] ?? null) !== ($plan['identity']['from'][$release] ?? null)) {
                throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED');
            }
        }
        $workflowPaths = null;
        if (!$context['workflow_present']) {
            $from = ScaffoldManifest::load($plan['manifest_paths']['from'], true);
            if (!$from->isRecordedBaseline() || $from->digest() !== $plan['identity']['from']['manifest_sha256']
                || 'sha256:' . $from->data['recorded_from']['application_manifest_sha256'] !== $plan['identity']['application_manifest_sha256']) {
                throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED');
            }
            $workflowPaths = $this->recordedWorkflowPaths($from);
        }
        if (($context['workflow_paths_sha256'] ?? null) !== ($workflowPaths === null ? null : hash('sha256', self::canonicalJson($workflowPaths)))) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED');
        }
        $proof = $this->developmentSource($plan['identity']['from']['generation_source'], $to, $selection,
            $context['profile'], $context['workflow'], $plan['identity']['from']['version'], $workflowPaths);
        if (self::canonicalJson($proof['relation']) !== self::canonicalJson($plan['identity']['source_relation'] ?? null)
            || $context['excluded_paths_sha256'] !== hash('sha256', self::canonicalJson($proof['excluded_paths']))) {
            throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED');
        }
        return $to->withoutPaths($proof['excluded_paths']);
    }

    private function targetGenerationSource(array $application, ScaffoldManifest $to, ?array $selection): array
    {
        $old = is_array($application['generation_source'] ?? null) ? $application['generation_source'] : [];
        return [
            'repository' => $selection['repository'] ?? $old['repository'] ?? null,
            'requested_ref' => $selection['requested_ref'] ?? ($to->sourceIdentity()['kind'] === 'local'
                ? 'local:' . $to->sourceIdentity()['snapshot_sha256'] : $to->sourceIdentity()['commit']),
            'channel' => $selection['channel'] ?? 'development',
            'release_version' => $selection === null || $selection['channel'] === 'development' ? null : $to->version(),
            ...ScaffoldSourceIdentity::fields($to->sourceIdentity(), true),
            'inventory_sha256' => $to->release()['inventory_sha256'],
            'edition_profile_sha256' => $to->data['edition']['source_sha256']
                ?? $old['edition_profile_sha256'] ?? null,
        ];
    }

    private function matchesPublishedGeneration(
        array $application,
        string $repository,
        string $channel,
        string $version,
        string $commit,
        string $tree,
        string $inventoryDigest,
    ): bool {
        $generation = $application['generation_source'] ?? null;
        return is_array($generation)
            && ($generation['repository'] ?? null) === $repository
            && ($generation['channel'] ?? null) === $channel
            && ($generation['release_version'] ?? null) === $version
            && ($generation['inventory_sha256'] ?? null) === $inventoryDigest
            && ($application['template']['version'] ?? null) === $version
            && ($application['template']['inventory_sha256'] ?? null) === $inventoryDigest
            && ScaffoldSourceIdentity::from($generation, true) === ['kind' => 'git', 'commit' => $commit, 'tree' => $tree]
            && ScaffoldSourceIdentity::from($application['template'] ?? []) === ['kind' => 'git', 'commit' => $commit, 'tree' => $tree];
    }

    private function assertReleaseChain(array $application, ScaffoldManifest $from, ScaffoldManifest $to, bool $allowSameVersion = false): void
    {
        if ((!$allowSameVersion && Semver::greaterThanOrEqualTo($from->version(), $to->version())) || ($application['template']['version'] ?? null) !== $from->version()
            || ScaffoldSourceIdentity::from($application['template'] ?? []) !== $from->sourceIdentity()) {
            throw new RuntimeException('SCAFFOLD_RELEASE_CHAIN_INVALID');
        }
        $applicationEdition = $application['edition'] ?? null;
        $fromEdition = $from->data['edition'] ?? null;
        $toEdition = $to->data['edition'] ?? null;
        $name = $application['application']['edition'] ?? null;
        if ($name === null && $applicationEdition === null && $fromEdition === null && $toEdition === null) {
            // Immutable pre-Edition releases have no Edition identity. Their
            // generic upgrade chain remains valid, but it cannot convert an
            // instance into either current Edition implicitly.
            return;
        }
        if (!in_array($name, ['standalone', 'multi-tenant'], true)
            || !is_array($applicationEdition) || ($applicationEdition['name'] ?? null) !== $name
            || !is_array($fromEdition) || ($fromEdition['name'] ?? null) !== $name
            || !is_array($toEdition) || ($toEdition['name'] ?? null) !== $name
            || ($toEdition['deployment_mode'] ?? null) !== $name
            || !is_string($toEdition['module_profile'] ?? null) || ($toEdition['module_profile'] ?? '') === ''
            || !is_array($toEdition['tenant_bootstrap'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_EDITION_CHAIN_INVALID');
        }
    }

    /**
     * Compare the recorded baseline rendering with the live tree and render the target
     * from the current application release frozen by preflight.
     */
    private function classify(
        string $root,
        array $application,
        ScaffoldManifest $from,
        ScaffoldManifest $to,
        array $fromParameters,
        array $targetParameters,
        array $versionContract,
        ?array $targetInstallation = null,
    ): array {
        $old = $from->files();
        $new = $to->files();
        $actions = [];
        $applicationFiles = [];
        foreach ($application['files'] as $file) {
            if (is_array($file) && is_string($file['path'] ?? null)) {
                $applicationFiles[$file['path']] = $file;
            }
        }
        $protectedSources = $targetInstallation === null ? ($application['installation_migrations'] ?? []) : [];
        $installationSources = $this->hasRuntimeState($root) ? $protectedSources : [];
        $retainedInstallationSources = [];
        foreach ($protectedSources as $path => $digest) {
            if (($applicationFiles[$path]['classification'] ?? null) !== 'app-owned') { continue; }
            $current = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $path), $path);
            if (!$current['present'] || $current['sha256'] !== $digest) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_SOURCE_CHANGED: ' . $path);
            }
            $retainedInstallationSources[$path] = true;
            unset($old[$path], $new[$path]);
        }
        foreach ($installationSources as $path => $digest) {
            if (isset($retainedInstallationSources[$path])) { continue; }
            $current = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $path), $path);
            if (!$current['present'] || $current['sha256'] !== $digest) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_SOURCE_CHANGED: ' . $path);
            }
        }
        // Only the two validated snapshots define this opt-in file set; never scan customer directories.
        if ($targetInstallation !== null) {
            foreach (($application['installation_migrations'] ?? []) + $targetInstallation as $path => $_) {
                $after = $new[$path] ?? null;
                $target = $targetInstallation[$path] ?? null;
                if (preg_match('#^server/database/(?:(?:installation|migrations|seeds)/[^/]+\.php|schema/[^/]+\.sql)$#D', $path) !== 1
                    || ($after === null) !== ($target === null)
                    || ($after !== null && hash('sha256', $this->renderCurrentVersionArtifact($to, $after, $targetParameters, $versionContract)) !== $target)) {
                    throw new RuntimeException('SCAFFOLD_INSTALLATION_TARGET_MISMATCH: ' . $path);
                }
                $current = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $path), $path);
                if ($target === null && !$current['present']) {
                    $action = $this->action($path, [], 'omit', 'installation_source_already_removed', false, $current, null);
                } elseif ($target !== null && $current['sha256'] === $target && $current['mode'] === $after['mode']) {
                    $action = $this->action($path, $after, 'preserve', 'already_at_target', false, $current, $target);
                } elseif ($target !== null && !$current['present'] && !isset($applicationFiles[$path])) {
                    $action = $this->action($path, $after, 'create', 'upstream_added', false, $current, $target);
                } else {
                    $action = $this->action($path, $after ?? [], 'conflict', 'installation_source_decision_required', true, $current, $target);
                }
                $action['installation_source_adoption'] = true;
                $actions[] = $action;
                unset($old[$path], $new[$path]);
            }
        }
        $renamedFrom = [];
        $renamedTo = [];
        foreach ($to->renames() as $rename) {
            $fromPath = (string) $rename['from'];
            $toPath = (string) $rename['to'];
            if (isset($installationSources[$fromPath])) { continue; }
            $before = $old[$fromPath] ?? null;
            $after = $new[$toPath] ?? null;
            if ($before === null || $after === null || isset($old[$toPath]) || isset($new[$fromPath])
                || ($before['owner'] ?? null) !== ($rename['owner'] ?? null)
                || ($after['owner'] ?? null) !== ($rename['owner'] ?? null)) {
                throw new RuntimeException("SCAFFOLD_RENAME_CONTRACT_INVALID: {$fromPath} -> {$toPath}");
            }
            $sourceInstance = $applicationFiles[$fromPath] ?? null;
            if (!is_array($sourceInstance)
                || !in_array($sourceInstance['classification'] ?? null, ['managed', 'generated-managed'], true)) {
                throw new RuntimeException("SCAFFOLD_RENAME_SOURCE_OWNERSHIP_INVALID: {$fromPath}");
            }
            if (isset($applicationFiles[$toPath])) {
                throw new RuntimeException("SCAFFOLD_RENAME_TARGET_OWNERSHIP_CONFLICT: {$toPath}");
            }
            $sourceCurrent = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $fromPath), $fromPath);
            $targetCurrent = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $toPath), $toPath);
            $oldContent = $this->renderArtifact($from, $before, $fromParameters);
            $currentVersionContent = $this->renderCurrentVersionArtifact($from, $before, $targetParameters, $versionContract);
            $targetContent = $this->renderCurrentVersionArtifact($to, $after, $targetParameters, $versionContract);
            $targetDigest = hash('sha256', $targetContent);
            $sourceChanged = !$sourceCurrent['present']
                || (!$this->renderedContentMatches($root, $fromPath, $sourceCurrent, $oldContent)
                    && !$this->renderedContentMatches($root, $fromPath, $sourceCurrent, $currentVersionContent))
                || ($sourceCurrent['mode'] ?? null) !== ($before['mode'] ?? null);
            $action = 'rename';
            $reason = 'upstream_renamed';
            $conflict = false;
            $resolutionOptions = null;
            $preserveKind = null;
            if (!$sourceCurrent['present']) {
                $action = 'conflict';
                $reason = 'rename_source_missing';
                $conflict = true;
                $resolutionOptions = ['replace'];
            } elseif ($sourceChanged && $targetCurrent['present']) {
                $action = 'conflict';
                $reason = 'rename_source_and_target_modified';
                $conflict = true;
                $resolutionOptions = ['replace'];
            } elseif ($sourceChanged) {
                $action = 'conflict';
                $reason = 'project_modified_upstream_renamed';
                $conflict = true;
                $resolutionOptions = ['preserve', 'replace'];
                $preserveKind = 'source';
            } elseif ($targetCurrent['present']) {
                $action = 'conflict';
                $reason = 'rename_target_already_exists';
                $conflict = true;
                $resolutionOptions = ['preserve', 'replace'];
                $preserveKind = 'target';
            }
            $renameAction = $this->action($toPath, $after, $action, $reason, $conflict, $targetCurrent, $targetDigest);
            $renameAction['rename_from'] = $fromPath;
            $renameAction['rename_from_current'] = $sourceCurrent;
            if ($resolutionOptions !== null) {
                $renameAction['resolution_options'] = $resolutionOptions;
            }
            if ($preserveKind !== null) {
                $renameAction['rename_preserve'] = $preserveKind;
            }
            $actions[] = $renameAction;
            $renamedFrom[$fromPath] = true;
            $renamedTo[$toPath] = true;
        }
        $paths = array_unique(array_merge(array_keys($old), array_keys($new)));
        sort($paths, SORT_STRING);
        foreach ($paths as $path) {
            if (isset($renamedFrom[$path]) || isset($renamedTo[$path])) {
                continue;
            }
            $before = $old[$path] ?? null;
            $after = $new[$path] ?? null;
            $projectPath = ScaffoldPathGuard::projectPath($root, $path);
            $current = ScaffoldUpgradeFileStore::state($projectPath, $path);
            $instanceFile = $applicationFiles[$path] ?? null;
            if (isset($installationSources[$path]) || isset($retainedInstallationSources[$path])) {
                $actions[] = $this->action($path, $after ?? $before ?? [], 'omit', 'installation_source_retained', false, $current, null);
                continue;
            }
            if (($instanceFile['classification'] ?? null) === 'app-owned') {
                $file = $after ?? $before ?? [];
                $target = $after === null ? null : hash('sha256', $this->renderCurrentVersionArtifact($to, $after, $targetParameters, $versionContract));
                $actions[] = $this->action($path, $file, 'conflict', 'app_owned_adoption_required', true, $current, $target);
                continue;
            }
            if ($before !== null && (!$instanceFile
                || !in_array($instanceFile['classification'] ?? null, ['managed', 'generated-managed'], true))) {
                $file = $after ?? $before;
                $target = $after === null ? null : hash('sha256', $this->renderCurrentVersionArtifact($to, $after, $targetParameters, $versionContract));
                $actions[] = $this->action($path, $file, 'conflict', 'managed_adoption_required', true, $current, $target);
                continue;
            }
            if ($after === null) {
                // Module sources belong to their module packages/applications rather than the neutral scaffold template.
                // A template removal must never silently delete module source directories.
                if (str_starts_with($path, 'server/app/modules/')
                    || preg_match('#^(?:(?:web|platform|uniapp)/src/modules|pc/modules)/#D', $path) === 1
                    || $path === 'server/app/common/infrastructure/export/OperationLogExportProvider.php') {
                    $actions[] = $this->action($path, $before ?? [], 'conflict', 'module_source_ownership_transition_required', true, $current, null);
                    continue;
                }
                // Platform files from older baselines need an explicit ownership
                // transition; removing them from the neutral template is not deletion consent.
                if (str_starts_with($path, '.github/')) {
                    $actions[] = $this->action($path, $before ?? [], 'conflict', 'recipe_ownership_transition_required', true, $current, null);
                    continue;
                }
                if (!$current['present']) {
                    $actions[] = $this->action($path, $before ?? [], 'conflict', 'managed_file_missing', true, $current, null);
                    continue;
                }
                $oldContent = $this->renderArtifact($from, $before, $fromParameters);
                $currentVersionContent = $this->renderCurrentVersionArtifact($from, $before, $targetParameters, $versionContract);
                $actions[] = (($this->renderedContentMatches($root, $path, $current, $oldContent)
                        || $this->renderedContentMatches($root, $path, $current, $currentVersionContent))
                    && ($current['mode'] ?? null) === ($before['mode'] ?? null))
                    ? $this->action($path, $before, 'delete', 'upstream_removed_only', false, $current, null)
                    : $this->action($path, $before, 'conflict', 'project_modified_upstream_removed', true, $current, null);
                continue;
            }
            $targetContent = $this->renderCurrentVersionArtifact($to, $after, $targetParameters, $versionContract);
            $targetDigest = hash('sha256', $targetContent);
            if ($before === null) {
                $decision = ScaffoldManifest::additionDecision(
                    $current['present'],
                    $this->renderedContentMatches($root, $path, $current, $targetContent)
                        && ($current['mode'] ?? null) === ($after['mode'] ?? null),
                );
                $actions[] = $this->action($path, $after, $decision['action'], $decision['reason'], $decision['conflict'], $current, $targetDigest);
                continue;
            }
            $oldContent = $this->renderArtifact($from, $before, $fromParameters);
            $currentVersionContent = $this->renderCurrentVersionArtifact($from, $before, $targetParameters, $versionContract);
            $currentVersionDigest = hash('sha256', $currentVersionContent);
            if (!$current['present']) {
                $actions[] = $this->action($path, $after, 'conflict', 'managed_file_missing', true, $current, $targetDigest);
                continue;
            }
            if ($this->renderedContentMatches($root, $path, $current, $targetContent)
                && ($current['mode'] ?? null) === ($after['mode'] ?? null)) {
                $actions[] = $this->action($path, $after, 'preserve', 'already_at_target', false, $current, $targetDigest);
                continue;
            }
            $projectChanged = (!$this->renderedContentMatches($root, $path, $current, $oldContent)
                    && !$this->renderedContentMatches($root, $path, $current, $currentVersionContent))
                || ($current['mode'] ?? null) !== ($before['mode'] ?? null);
            $upstreamChanged = !hash_equals($currentVersionDigest, $targetDigest)
                || ($before['mode'] ?? null) !== ($after['mode'] ?? null);
            if ($projectChanged && $upstreamChanged
                && ($before['mode'] ?? null) === ($after['mode'] ?? null)
                && $this->compositionInputsUnchanged($path, $currentVersionContent, $targetContent, $from, $to, $targetParameters, $versionContract)) {
                $upstreamChanged = false;
            }
            if ($projectChanged && $upstreamChanged && $current['mode'] === $before['mode']) {
                $importers = $this->lockWriterDelta($root, $path, $currentVersionContent, $targetContent);
                if ($importers !== null) {
                    $action = $this->action($path, $after, 'regenerate', 'lock_writer_projection', false, $current, $targetDigest);
                    if ($importers !== '') {
                        $action['workspace_importers'] = $importers;
                        $live = $this->projectWorkspaceImporters($targetContent, $importers);
                        $action['application_sha256'] = hash('sha256', $live);
                    }
                    $actions[] = $action;
                    continue;
                }
            }
            if ($projectChanged && $upstreamChanged) {
                if ($path === 'server/composer.lock' && $current['mode'] === $before['mode']
                    && $before['mode'] === $after['mode']
                    && isset($from->files()['server/composer.json'], $to->files()['server/composer.json'], $to->files()['scripts/project-composer'])
                    && $this->renderCurrentVersionArtifact($from, $from->files()['server/composer.json'], $targetParameters, $versionContract)
                        === $this->renderCurrentVersionArtifact($to, $to->files()['server/composer.json'], $targetParameters, $versionContract)) {
                    $wrapper = $this->renderArtifact($to, $to->files()['scripts/project-composer'], $targetParameters);
                    $projection = $this->composerProjection($root, $currentVersionContent, $targetContent, $wrapper);
                    if ($projection !== null) {
                        $actions[] = $this->action($path, $after, 'regenerate', 'composer_package_projection', false, $current, $targetDigest) + $projection;
                        continue;
                    }
                }
                $actions[] = $this->action($path, $after, 'conflict', 'both_project_and_upstream_modified', true, $current, $targetDigest);
            } elseif ($projectChanged) {
                $actions[] = $this->action($path, $after, 'preserve', 'project_modified_only', false, $current, $targetDigest);
            } else {
                $actions[] = $this->action($path, $after, $after['classification'] === 'generated-managed' ? 'regenerate' : 'replace', $upstreamChanged ? 'upstream_modified_only' : 'application_version_projection', false, $current, $targetDigest);
            }
        }
        return $actions;
    }

    /** Preserve composed routes and the upstream baseline separately on a version-only upgrade. */
    private function projectApiVersion(string $root, array $actions, string $version): array
    {
        $release = array_column($actions, null, 'path')['release-versions.json'] ?? null;
        if (($release['action'] ?? null) !== 'replace') {
            return $actions;
        }
        foreach ($actions as &$action) {
            if ($action['action'] !== 'preserve' || $action['reason'] !== 'project_modified_only'
                || !in_array($action['path'], ['server/generated/api-catalog.json', 'server/generated/openapi.json'], true)
                || !$action['current']['present'] || $action['current']['mode'] !== $action['mode']) {
                continue;
            }
            $path = ScaffoldPathGuard::projectPath($root, $action['path']);
            $bytes = (string) file_get_contents($path);
            $binding = ['previous' => $release['current']['sha256'], 'next' => $release['target_sha256'], 'version' => $version];
            $updated = $this->apiVersionBytes($bytes, $action['path'], $binding);
            if ($updated !== $bytes) {
                $action['action'] = 'regenerate';
                $action['reason'] = 'application_api_version_projection';
                $action['api_version'] = $binding;
                $action['application_sha256'] = hash('sha256', $updated);
            }
        }
        return $actions;
    }

    private function apiVersionBytes(string $bytes, string $path, array $binding): string
    {
        $doc = json_decode($bytes, false, 512, JSON_THROW_ON_ERROR);
        $encode = static fn(object $value): string => json_encode($value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        // Only native generator output can be projected losslessly. Never bless a stale input.
        if (!is_object($doc) || $encode($doc) !== $bytes) {
            return $bytes;
        }
        if ($path === 'server/generated/api-catalog.json') {
            if (($doc->schema_version ?? null) !== 1 || !is_array($doc->inputs ?? null)) {
                return $bytes;
            }
            $entries = array_values(array_filter($doc->inputs, static fn($v) => ($v->path ?? null) === 'release-versions.json'));
            if (count($entries) !== 1 || ($entries[0]->sha256 ?? null) !== $binding['previous']) {
                return $bytes;
            }
            $entries[0]->sha256 = $binding['next'];
        } elseif (($doc->info->{'x-peanut-contract-generator'}->release_source ?? null) === 'release-versions.json#source_product_version') {
            $doc->info->version = $binding['version'];
        }
        return $encode($doc);
    }

    /** Only replace complete upstream records still identical to the installed baseline.
     * Composer must accept the resulting graph with the application's own requirements. */
    private function composerProjection(string $root, string $baseline, string $target, string $wrapper): ?array
    {
        $local = (string) file_get_contents(ScaffoldPathGuard::projectPath($root, 'server/composer.lock'));
        $manifest = (string) file_get_contents(ScaffoldPathGuard::projectPath($root, 'server/composer.json'));
        $old = json_decode($baseline);
        $new = json_decode($target);
        $app = json_decode($local);
        foreach ([$old, $new, $app] as $lock) {
            if (!is_array($lock->packages ?? null) || !array_is_list($lock->packages)
                || !preg_match('/^2\.\d+\.\d+$/D', (string) ($lock->{'plugin-api-version'} ?? ''))) {
                return null;
            }
            foreach ($lock->packages as $package) {
                if (!is_string($package->name ?? null) || !is_string($package->version ?? null)) {
                    return null;
                }
            }
            $packages = array_column($lock->packages, null, 'name');
            if (count($packages) !== count($lock->packages)) {
                return null;
            }
            $lock->packages = $packages;
        }
        $before = $old->packages;
        $after = $new->packages;
        unset($old->packages, $new->packages, $old->{'plugin-api-version'}, $new->{'plugin-api-version'});
        if (json_encode($old) !== json_encode($new) || array_keys($before) !== array_keys($after)) {
            return null;
        }
        $updates = [];
        foreach ($before as $name => $record) {
            if (json_encode($record) === json_encode($after[$name])) {
                continue;
            }
            if (json_encode($app->packages[$name] ?? null) !== json_encode($record)) {
                return null;
            }
            $updates[] = $name;
        }
        if (!$updates || ScaffoldManifest::renderComposerLock($local, $manifest) !== $local) {
            return null;
        }
        $live = $this->projectComposerPackages($local, $target, $updates);
        if ($live === null || !$this->composerAcceptsLock($root, $manifest, $live, $wrapper)) {
            return null;
        }
        return ['composer_updates' => $updates, 'application_sha256' => hash('sha256', $live)];
    }

    private function projectComposerPackages(string $local, string $target, array $updates): ?string
    {
        $app = json_decode($local, false, 512, JSON_THROW_ON_ERROR);
        $packages = array_column(json_decode($target, false, 512, JSON_THROW_ON_ERROR)->packages, null, 'name');
        $encode = static fn(object $value): string => json_encode($value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        // A noncanonical file could contain duplicate keys or custom encoding.
        if ($encode($app) !== $local) {
            return null;
        }
        foreach ($app->packages as $index => $record) {
            if (in_array($record->name, $updates, true)) {
                $app->packages[$index] = $packages[$record->name];
            }
        }
        return $encode($app);
    }

    private function composerAcceptsLock(string $root, string $manifest, string $lock, string $wrapper): bool
    {
        // Use the tool pin shipped with this engine. Never run an application wrapper.
        if (!preg_match("/^VERSION='([0-9]+\.[0-9]+\.[0-9]+)'\nSHA256='([a-f0-9]{64})'$/m", $wrapper, $pin)) {
            return false;
        }
        $phar = ScaffoldPathGuard::projectPath($root, ".local/toolchain/composer-{$pin[1]}.phar");
        if (!is_file($phar) || !hash_equals($pin[2], hash_file('sha256', $phar))) {
            return false;
        }
        $stage = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/composer-projection-' . bin2hex(random_bytes(16)));
        if (!mkdir($stage, 0700, true)) {
            return false;
        }
        try {
            ScaffoldUpgradeFileStore::writeAtomic($stage . '/composer.json', $manifest, 0600);
            ScaffoldUpgradeFileStore::writeAtomic($stage . '/composer.lock', $lock, 0600);
            $process = proc_open([PHP_BINARY, $phar, 'install', '--dry-run', '--no-interaction',
                '--no-scripts', '--no-plugins', '--no-autoloader', '--quiet'],
                [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
                $pipes, $stage, ['COMPOSER_HOME' => $stage . '/home', 'COMPOSER_DISABLE_NETWORK' => '1',
                    'HOME' => $stage, 'PATH' => '/usr/bin:/bin']);
            return is_resource($process) && proc_close($process) === 0;
        } finally {
            $this->removeModuleProjectionStage($stage);
        }
    }

    /** Permit a signed upstream replacement only for known package-manager metadata. */
    private function lockWriterDelta(string $root, string $path, string $baseline, string $target): ?string
    {
        $composer = $path === 'server/composer.lock';
        if (!$composer && !in_array($path, ['web/pnpm-lock.yaml', 'platform/pnpm-lock.yaml',
            'pc/pnpm-lock.yaml', 'uniapp/pnpm-lock.yaml'], true)) {
            return null;
        }
        $local = file_get_contents(ScaffoldPathGuard::projectPath($root, $path));
        if (!is_string($local)) {
            return null;
        }
        if ($composer) {
            // Keep content-hash, package records and platform constraints byte-exact.
            $writer = '/^    "plugin-api-version": "2\.\d+\.\d+"$/m';
            $left = preg_replace($writer, '', $local, -1, $localCount);
            $right = preg_replace($writer, '', $baseline, -1, $baselineCount);
            return $localCount === 1 && $baselineCount === 1 && $left === $right ? '' : null;
        }
        // pnpm 9 may insert an empty workspace importer even during frozen installs.
        // Match only additional empty entries at the end of importers, never package data.
        $boundary = "\npackages:\n";
        $offset = strpos($baseline, $boundary);
        if ($offset === false || !str_starts_with($baseline, "lockfileVersion: '9.0'\n")
            || !str_contains(substr($baseline, 0, $offset), "\nimporters:\n")
            || !str_starts_with($local, substr($baseline, 0, $offset))
            || !str_ends_with($local, substr($baseline, $offset))) {
            return null;
        }
        $extra = substr($local, $offset, strlen($local) - strlen($baseline));
        if (!preg_match('~\A(?:\n  src/modules/[a-z0-9][a-z0-9-]*: \{\}\n)+\z~D', $extra)
            || !str_starts_with($target, "lockfileVersion: '9.0'\n")
            || !str_contains($target, "\nimporters:\n") || substr_count($target, $boundary) !== 1) {
            return null;
        }
        $lines = explode("\n\n", trim($extra));
        if (count($lines) !== count(array_unique($lines))) {
            return null;
        }
        foreach ($lines as $line) {
            $key = explode(':', trim($line), 2)[0];
            if (str_contains($target, $key . ':') || str_contains($baseline, $key . ':')) {
                return null;
            }
        }
        return $extra;
    }

    private function projectWorkspaceImporters(string $target, string $extra): string
    {
        return str_replace("\npackages:\n", $extra . "\npackages:\n", $target);
    }

    /** Ignore only non-functional upstream differences; keep the application's composed bytes. */
    private function compositionInputsUnchanged(
        string $path, string $before, string $after, ScaffoldManifest $from, ScaffoldManifest $to,
        array $parameters, array $versionContract,
    ): bool {
        if (!in_array($path, ['server/composer.json', 'server/composer.lock',
            'server/generated/api-catalog.json', 'server/generated/openapi.json'], true)) {
            return false;
        }
        $old = json_decode($before, true, 512, JSON_THROW_ON_ERROR);
        $new = json_decode($after, true, 512, JSON_THROW_ON_ERROR);
        if ($path === 'server/composer.json') {
            if (($old['repositories'] ?? null) === []) { unset($old['repositories']); }
            if (($new['repositories'] ?? null) === []) { unset($new['repositories']); }
        } elseif ($path === 'server/composer.lock') {
            // content-hash may differ only when the companion Composer inputs are equivalent.
            $oldComposer = $from->files()['server/composer.json'] ?? null;
            $newComposer = $to->files()['server/composer.json'] ?? null;
            if ($oldComposer === null || $newComposer === null
                || !$this->compositionInputsUnchanged('server/composer.json',
                    $this->renderCurrentVersionArtifact($from, $oldComposer, $parameters, $versionContract),
                    $this->renderCurrentVersionArtifact($to, $newComposer, $parameters, $versionContract),
                    $from, $to, $parameters, $versionContract)) {
                return false;
            }
            // Composer records the writer's plugin API here. Actual plugin requirements
            // remain in package records and platform constraints and must compare equal.
            foreach ([$old, $new] as $lock) {
                if (!is_string($lock['plugin-api-version'] ?? null)
                    || !preg_match('/^2\.\d+\.\d+$/D', $lock['plugin-api-version'])
                    || !is_array($lock['packages'] ?? null) || !array_is_list($lock['packages'])) {
                    return false;
                }
            }
            unset($old['content-hash'], $new['content-hash'], $old['plugin-api-version'], $new['plugin-api-version']);
        } else {
            // API examples distinguish JSON objects from arrays, including empty values.
            $old = json_decode($before, false, 512, JSON_THROW_ON_ERROR);
            $new = json_decode($after, false, 512, JSON_THROW_ON_ERROR);
            foreach ([$old, $new] as $document) {
                if ($path === 'server/generated/openapi.json') {
                    unset($document->info->version);
                    continue;
                }
                foreach ($document->inputs ?? [] as $input) {
                    if (in_array($input->path, ['release-versions.json', 'server/app/api/metadata/contracts/openapi.json'], true)) {
                        unset($input->sha256);
                    }
                }
            }
            return json_encode($old, JSON_THROW_ON_ERROR) === json_encode($new, JSON_THROW_ON_ERROR);
        }
        return $old === $new;
    }

    private function action(string $path, array $file, string $action, string $reason, bool $conflict, ?array $current, ?string $target): array
    {
        return ['path' => $path, 'classification' => $file['classification'] ?? 'managed', 'owner' => $file['owner'] ?? 'host',
            'policy' => $file['policy'] ?? 'managed', 'transform' => $file['transform'] ?? 'copy', 'mode' => $file['mode'] ?? 0644,
            'source' => $file['source'] ?? null, 'template_sha256' => $file['template_sha256'] ?? null, 'action' => $action,
            'reason' => $reason, 'conflict' => $conflict, 'current' => $current, 'target_sha256' => $target];
    }

    private function renderArtifact(ScaffoldManifest $manifest, array $file, array $parameters): string
    {
        $path = $manifest->artifactPath($file);
        $raw = file_get_contents($path);
        if (!is_string($raw) || !hash_equals($file['template_sha256'], hash('sha256', $raw))) {
            throw new RuntimeException('SCAFFOLD_ARTIFACT_DIGEST_MISMATCH: ' . $file['path']);
        }
        if ($manifest->isRecordedBaseline()) { return $raw; }
        $tokens = $manifest->release()['tokens'];
        $expectedKeys = $manifest->supportsApplicationVersion()
            ? ['product_name','slug','package_identity','application_version']
            : ['product_name','slug','package_identity'];
        if (array_keys($tokens) !== $expectedKeys) {
            throw new RuntimeException('SCAFFOLD_RELEASE_TOKENS_INVALID');
        }
        $values = [
            'product_name' => $parameters['PRODUCT_NAME'],
            'slug' => $parameters['SLUG'],
            'package_identity' => $parameters['PACKAGE_IDENTITY'],
            'application_version' => $parameters['APPLICATION_VERSION'],
        ];
        $rendered = $raw;
        foreach ($tokens as $key => $token) {
            $rendered = str_replace($token, $values[$key], $rendered);
        }
        if (($file['transform'] ?? null) === 'composer-lock') {
            $composer = $manifest->files()['server/composer.json'] ?? null;
            if (!is_array($composer)) {
                throw new RuntimeException('SCAFFOLD_COMPOSER_COMPANION_MISSING');
            }
            $composerPath = $manifest->artifactPath($composer);
            $composerRaw = file_get_contents($composerPath);
            if (!is_string($composerRaw)
                || !hash_equals((string) ($composer['template_sha256'] ?? ''), hash('sha256', $composerRaw))) {
                throw new RuntimeException('SCAFFOLD_COMPOSER_COMPANION_INVALID');
            }
            foreach ($tokens as $key => $token) {
                $composerRaw = str_replace($token, $values[$key], $composerRaw);
            }
            return ScaffoldManifest::renderComposerLock($rendered, $composerRaw);
        }
        return $rendered;
    }

    /**
     * Keep the application's current release and original generated default while
     * accepting the target scaffold/Core fields from the immutable target artifact.
     */
    private function renderCurrentVersionArtifact(
        ScaffoldManifest $manifest,
        array $file,
        array $parameters,
        array $versionContract,
    ): string {
        $rendered = $this->renderArtifact($manifest, $file, $parameters);
        if (($file['path'] ?? null) !== 'release-versions.json') {
            return $rendered;
        }
        $document = $this->normalizeVersionContractDocument(
            $rendered,
            'SCAFFOLD_VERSION_CONTRACT_TARGET_INVALID',
        );
        if ($document['schema_version'] >= 2) {
            $document['instance_version'] = $this->instanceVersion($versionContract);
        } else {
            $instanceVersion = $this->instanceVersion($versionContract);
            $document['product_release'] = $instanceVersion;
        }
        return json_encode(
            $document,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    /** Render apply bytes only from the immutable parameters and version contract in the plan. */
    private function targetContent(ScaffoldManifest $manifest, array $action, array $plan): string
    {
        $derived = $plan['identity']['plugin_target']['manifest_contents'][$action['path']] ?? null;
        if (is_string($derived)) {
            return $derived;
        }
        if ($action['path'] === 'modules.lock' && is_array($plan['identity']['plugin_target'] ?? null)) {
            return $plan['identity']['plugin_target']['lock_contents'];
        }
        return $this->renderCurrentVersionArtifact(
            $manifest,
            $action,
            $plan['identity']['target_parameters'],
            $plan['identity']['version_contract'],
        );
    }

    /** Use the validated live Plugin bytes as the next baseline without rewriting the installed Plugin. */
    private function baselineContent(string $root, ScaffoldManifest $manifest, array $action, array $plan): string
    {
        if (($action['baseline_source'] ?? null) !== 'validated-plugin-projection') {
            return $this->targetContent($manifest, $action, $plan);
        }
        $path = ScaffoldPathGuard::projectPath($root, $action['path']);
        $state = ScaffoldUpgradeFileStore::state($path, $action['path']);
        $content = $state['present'] ? file_get_contents($path) : false;
        if (!is_string($content)
            || $state !== $action['current']
            || !hash_equals((string) $action['target_sha256'], hash('sha256', $content))) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_CHANGED: ' . $action['path']);
        }
        return $content;
    }

    /**
     * Resolve the installed Plugin graph with the production verifier and freeze only
     * its normalized identities. Root bytes are covered by each canonical source digest.
     *
     * @return array<string,mixed>
     */
    private function pluginProjection(string $root, bool $sourceApplication): array
    {
        $lockRelative = 'modules.lock';
        $lockPath = ScaffoldPathGuard::projectPath($root, $lockRelative);
        $lockState = ScaffoldUpgradeFileStore::state($lockPath, $lockRelative);
        if (!$lockState['present']) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_LOCK_MISSING');
        }
        try {
            $resolved = $sourceApplication
                ? ModuleLockResolver::forSourceUpgrade($root)
                : (new ModuleLockResolver(
                    ScaffoldPathGuard::projectPath($root, 'server'),
                    '../modules.lock',
                ))->all();
            $lockBytes = file_get_contents($lockPath);
            $lockEndState = ScaffoldUpgradeFileStore::state($lockPath, $lockRelative);
            if (!is_string($lockBytes)
                || $lockEndState !== $lockState
                || !hash_equals((string) $lockState['sha256'], hash('sha256', $lockBytes))) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_CHANGED');
            }
            $lock = json_decode($lockBytes, true, 64, JSON_THROW_ON_ERROR);
        } catch (ModuleLifecycleException $exception) {
            throw new RuntimeException(
                'SCAFFOLD_PLUGIN_PROJECTION_INVALID: ' . $exception->errorCode . ': ' . $exception->getMessage(),
                0,
                $exception,
            );
        } catch (\JsonException $exception) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_LOCK_INVALID', 0, $exception);
        }
        if (!is_array($lock) || !is_array($lock['modules'] ?? null) || !array_is_list($lock['modules'])) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_LOCK_INVALID');
        }

        $plugins = [];
        $artifactPaths = ['modules.lock'];
        $rootPaths = [];
        foreach ($lock['modules'] as $entry) {
            $key = is_array($entry) ? ($entry['key'] ?? null) : null;
            $manifest = is_array($entry) ? ($entry['manifest'] ?? null) : null;
            if (!is_string($key) || !isset($resolved[$key]) || !is_string($manifest)) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_LOCK_INVALID');
            }
            $manifest = ScaffoldManifest::path($manifest);
            $manifestState = ScaffoldUpgradeFileStore::state(
                ScaffoldPathGuard::projectPath($root, $manifest),
                $manifest,
            );
            /** @var ModuleDescriptor $descriptor */
            $descriptor = $resolved[$key];
            if (!$manifestState['present']
                || !hash_equals($descriptor->manifestDigest, (string) $manifestState['sha256'])) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_MANIFEST_INVALID');
            }
            $moduleRoots = [];
            $frontendRoots = [];
            foreach ($descriptor->moduleRoots as $moduleKey => $absoluteRoot) {
                $moduleRoots[] = $this->relativeDirectory($root, $absoluteRoot);
            }
            foreach ($descriptor->frontend as $frontend) {
                $entry = is_array($frontend) ? ($frontend['entry'] ?? null) : null;
                if (!is_string($entry)) {
                    throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_MANIFEST_INVALID');
                }
                $frontendRoot = dirname(ScaffoldManifest::path($entry));
                $frontendPath = ScaffoldPathGuard::projectPath($root, $frontendRoot);
                if (!is_dir($frontendPath)) {
                    throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_PATH_UNAVAILABLE');
                }
                $frontendRoots[] = $frontendRoot;
            }
            sort($moduleRoots, SORT_STRING);
            sort($frontendRoots, SORT_STRING);
            $plugins[$key] = [
                'version' => $descriptor->version,
                'manifest' => $manifest,
                'manifest_sha256' => $descriptor->manifestDigest,
                'source_sha256' => $descriptor->source['sha256'],
                'source_contract' => ['type' => $descriptor->source['type'], 'channel' => $descriptor->trust['channel'], 'origin' => $descriptor->trust['origin']],
                'module_roots' => $moduleRoots,
                'module_keys' => array_keys($descriptor->moduleRoots),
                'frontend_roots' => $frontendRoots,
                'manifest_state' => $manifestState,
            ];
            $artifactPaths[] = $manifest;
            array_push($rootPaths, ...$moduleRoots, ...$frontendRoots);
        }
        if (array_diff(array_keys($resolved), array_keys($plugins)) !== []) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_LOCK_INVALID');
        }
        ksort($plugins, SORT_STRING);
        $artifactPaths = array_values(array_unique($artifactPaths));
        $rootPaths = array_values(array_unique($rootPaths));
        sort($artifactPaths, SORT_STRING);
        sort($rootPaths, SORT_STRING);
        $projection = [
            'schema_version' => 1,
            'lock_state' => $lockState,
            'modules' => $plugins,
            'artifact_paths' => $artifactPaths,
            'root_paths' => $rootPaths,
        ];
        $projection['sha256'] = 'sha256:' . hash('sha256', self::canonicalJson($projection));
        return $projection;
    }

    /** @return array<string,array{manifest:string,module_roots:list<string>,frontend_roots:list<string>}> */
    private function targetModuleIndex(
        ScaffoldManifest $manifest,
        array $parameters,
        array $versionContract,
    ): array {
        $files = $manifest->files();
        $lockFile = $files['modules.lock'] ?? null;
        if (!is_array($lockFile)) {
            throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_MISSING');
        }
        try {
            $lock = json_decode(
                $this->renderCurrentVersionArtifact($manifest, $lockFile, $parameters, $versionContract),
                true,
                64,
                JSON_THROW_ON_ERROR,
            );
        } catch (\JsonException $exception) {
            throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID', 0, $exception);
        }
        if (!is_array($lock)
            || ($lock['schema_version'] ?? null) !== 1
            || !is_array($lock['modules'] ?? null)
            || !array_is_list($lock['modules'])) {
            throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
        }
        $plugins = [];
        foreach ($lock['modules'] as $entry) {
            if (!is_array($entry)
                || preg_match('/^[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*$/D', (string) ($entry['key'] ?? '')) !== 1
                || !is_string($entry['manifest'] ?? null)
                || !is_array($entry['frontend'] ?? null)
                || !array_is_list($entry['frontend'])
                || !is_array($entry['modules'] ?? null)
                || $entry['modules'] === []
                || !array_is_list($entry['modules'])) {
                throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
            }
            $key = (string) $entry['key'];
            $manifestPath = ScaffoldManifest::path($entry['manifest']);
            if (isset($plugins[$key])) {
                throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
            }
            if (!isset($files[$manifestPath])) {
                // Recorded locks include the APP's complete graph; only managed
                // manifests belong to its upstream baseline. The live customer
                // graph is validated separately by pluginProjection().
                if ($manifest->isRecordedBaseline()) { continue; }
                throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
            }
            $moduleRoots = [];
            $moduleKeys = [];
            $frontendRoots = [];
            $protectedPaths = [];
            foreach ($entry['modules'] as $module) {
                if (!is_array($module)
                    || preg_match('/^[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*$/D', (string) ($module['key'] ?? '')) !== 1
                    || !is_string($module['root'] ?? null)) {
                    throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
                }
                $moduleRoot = ScaffoldManifest::path($module['root']);
                if (isset($moduleRoots[$moduleRoot])) {
                    throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
                }
                $moduleRoots[$moduleRoot] = true;
                $moduleKeys[] = $module['key'];
                $declarationFile = $files[$moduleRoot . '/module.json'] ?? null;
                if (!is_array($declarationFile)) {
                    // Legacy declarations cannot establish the narrow ordinary-source exception.
                    $protectedPaths[$moduleRoot] = true;
                    continue;
                }
                $declaration = json_decode($this->renderCurrentVersionArtifact(
                    $manifest, $declarationFile, $parameters, $versionContract,
                ), true, 128, JSON_THROW_ON_ERROR);
                foreach (['migrations', 'seeds', 'menus', 'permissions', 'protected_resources', 'target_types',
                    'data_conditions', 'config_schema', 'setting_definitions', 'reference_code_sets', 'system_actors'] as $field) {
                    $relative = $declaration['backend'][$field] ?? null;
                    if (is_string($relative) && $relative !== '') {
                        $protectedPaths[ScaffoldManifest::path($moduleRoot . '/' . $relative)] = true;
                    }
                }
            }
            foreach ($entry['frontend'] ?? [] as $frontend) {
                if (!is_array($frontend) || !is_string($frontend['entry'] ?? null)) {
                    throw new RuntimeException('SCAFFOLD_TARGET_PLUGIN_LOCK_INVALID');
                }
                $frontendRoots[dirname(ScaffoldManifest::path($frontend['entry']))] = true;
                $protectedPaths[ScaffoldManifest::path($frontend['entry'])] = true;
            }
            ksort($protectedPaths, SORT_STRING);
            $plugins[$key] = [
                'manifest' => $manifestPath,
                'version' => $entry['version'] ?? null,
                'source_sha256' => $entry['source']['sha256'] ?? null,
                'source_contract' => ['type' => $entry['source']['type'] ?? null, 'channel' => $entry['trust']['channel'] ?? null, 'origin' => $entry['trust']['origin'] ?? null],
                'manifest_sha256' => $entry['manifest_sha256'] ?? null,
                'module_keys' => $moduleKeys,
                'module_roots' => array_keys($moduleRoots),
                'frontend_roots' => array_keys($frontendRoots),
                'protected_paths' => array_keys($protectedPaths),
            ];
            sort($plugins[$key]['module_roots'], SORT_STRING);
            sort($plugins[$key]['frontend_roots'], SORT_STRING);
        }
        ksort($plugins, SORT_STRING);
        return $plugins;
    }

    /** A namespace or bundled label alone never grants upstream ownership of a private/customer package. */
    private function managedBundledUpstreamProofs(
        string $root,
        array $application,
        array $current,
        array $from,
        array $fromFiles,
        array $target,
        array $targetFiles,
        array $actions,
    ): array {
        $baselineRoot = '.peanut/scaffold-baseline/' . $application['template']['version'] . '/files';
        if (($application['ownership']['baseline_root'] ?? null) !== $baselineRoot) {
            return [];
        }
        $applicationFiles = array_column($application['files'], null, 'path');
        $classified = array_column($actions, null, 'path');
        $contract = ['type' => 'canonical-contents', 'channel' => 'bundled',
            'origin' => ['type' => 'repository-contents', 'reference' => 'canonical-plugin-contents-v1']];
        $proofs = [];
        foreach ($target as $key => $plugin) {
            if (str_starts_with($key, 'official.') || !isset($current['modules'][$key], $from[$key])
                || $plugin['manifest'] !== ($plugin['module_roots'][0] ?? '') . '/module.json') {
                continue;
            }
            $installed = $current['modules'][$key];
            $baseline = $from[$key];
            $sameOwner = $installed['frontend_roots'] === $baseline['frontend_roots']
                && array_diff($baseline['frontend_roots'], $plugin['frontend_roots']) === [];
            foreach (['manifest', 'module_keys', 'module_roots'] as $field) {
                $sameOwner = $sameOwner && $installed[$field] === $plugin[$field] && $baseline[$field] === $plugin[$field];
            }
            // Only an unoccupied target frontend addition may extend proven upstream membership.
            // Namespaces and bundled labels never transfer existing application ownership.
            $additions = [];
            foreach (array_diff($plugin['frontend_roots'], $baseline['frontend_roots']) as $addition) {
                $path = ScaffoldPathGuard::projectPath($root, $addition);
                if (file_exists($path) || is_link($path)) { $sameOwner = false; }
                foreach (array_keys($applicationFiles) as $ownedPath) {
                    if ($ownedPath === $addition || $this->withinAnyRoot($ownedPath, [$addition])
                        || $this->withinAnyRoot($addition, [$ownedPath])) { $sameOwner = false; }
                }
                foreach ($current['modules'] as $existing) {
                    foreach ([...$existing['module_roots'], ...$existing['frontend_roots']] as $ownedRoot) {
                        if ($ownedRoot === $addition || $this->withinAnyRoot($addition, [$ownedRoot])
                            || $this->withinAnyRoot($ownedRoot, [$addition])) { $sameOwner = false; }
                    }
                }
                $members = [];
                foreach ($targetFiles as $targetPath => $targetFile) {
                    if (!$this->withinAnyRoot($targetPath, [$addition])) { continue; }
                    if (!in_array($targetFile['classification'] ?? null, ['managed', 'generated-managed'], true)
                        || isset($fromFiles[$targetPath])) { $sameOwner = false; }
                    $members[$targetPath] = ['template_sha256' => $targetFile['template_sha256'], 'mode' => $targetFile['mode']];
                }
                if ($members === []) { $sameOwner = false; }
                ksort($members, SORT_STRING);
                $additions[$addition] = $members;
            }
            foreach ([$installed, $baseline, $plugin] as $identity) {
                $sameOwner = $sameOwner && ($identity['source_contract'] ?? null) === $contract;
            }
            if (!$sameOwner) {
                continue;
            }
            $roots = [...$installed['module_roots'], ...$installed['frontend_roots']];
            $paths = $this->pluginSourceFiles($root, $roots);
            $paths[$installed['manifest']] = $installed['manifest_sha256'];
            ksort($paths, SORT_STRING);
            // Enumerating live files alone cannot prove that an old managed source was not deleted.
            foreach ($roots as $ownedRoot) {
                foreach ($fromFiles as $oldPath => $oldFile) {
                    if (!$this->withinAnyRoot($oldPath, [$ownedRoot])) { continue; }
                    $directories = array_map('strtolower', explode('/', dirname(substr($oldPath, strlen($ownedRoot) + 1))));
                    if (array_intersect($directories, ModuleArtifactWriter::EXCLUDED_SOURCE_DIRECTORIES) !== []) { continue; }
                    if (!isset($paths[$oldPath])) { $sameOwner = false; break 2; }
                }
            }
            if (!$sameOwner) { continue; }
            $evidence = [];
            $preservedOverrides = [];
            foreach ($paths as $path => $digest) {
                $file = $applicationFiles[$path] ?? null;
                $old = $fromFiles[$path] ?? null;
                $next = $targetFiles[$path] ?? null;
                if (!is_array($file) || !is_array($old)
                    || !in_array($file['classification'] ?? null, ['managed', 'generated-managed'], true)
                    || ($file['owner'] ?? null) !== 'scaffold'
                    || ($file['source'] ?? null) !== $path
                    || !in_array($old['classification'] ?? null, ['managed', 'generated-managed'], true)
                    || ($next !== null && !in_array($next['classification'] ?? null, ['managed', 'generated-managed'], true))
                    || ($file['baseline_path'] ?? null) !== $baselineRoot . '/' . $path) {
                    $sameOwner = false;
                    break;
                }
                $actual = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $path), $path);
                $saved = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $file['baseline_path']), $file['baseline_path']);
                $baselineMode = $file['baseline_mode'] ?? $old['mode'];
                if (!$saved['present'] || $saved['sha256'] !== ($file['baseline_sha256'] ?? null) || $saved['mode'] !== 0644
                    || !$actual['present'] || $actual['sha256'] !== $digest || $actual['mode'] !== ($file['mode'] ?? null)) {
                    $sameOwner = false;
                    break;
                }
                $unchanged = ($file['sha256'] ?? null) === $digest && $saved['sha256'] === $digest;
                $action = $classified[$path] ?? [];
                $preserveOverride = $file['classification'] === 'managed' && $old['classification'] === 'managed'
                    && ($next['classification'] ?? null) === 'managed'
                    && ($old['policy'] ?? null) === 'managed' && ($next['policy'] ?? null) === 'managed'
                    && ($old['owner'] ?? null) === ($next['owner'] ?? null)
                    && ($action['action'] ?? null) === 'preserve' && ($action['reason'] ?? null) === 'project_modified_only'
                    && ($action['conflict'] ?? true) === false && ($action['current'] ?? null) === $actual
                    && !isset($action['rename_from']) && $digest !== $saved['sha256']
                    && ($action['target_sha256'] ?? null) === $saved['sha256']
                    && $baselineMode === $old['mode'] && $actual['mode'] === $baselineMode
                    && ($next['mode'] ?? null) === $baselineMode && ($action['mode'] ?? null) === $baselineMode
                    && $this->ordinaryModuleOverrideSource($path)
                    && !$this->withinAnyRoot($path, [...$baseline['protected_paths'], ...$plugin['protected_paths']]);
                if (!$unchanged && !$preserveOverride) {
                    $sameOwner = false;
                    break;
                }
                $evidence[$path] = ['sha256' => $digest, 'mode' => $actual['mode'], 'baseline_path' => $file['baseline_path'],
                    'baseline_sha256' => $saved['sha256'], 'baseline_mode' => $baselineMode, 'baseline_file_mode' => $saved['mode']];
                if ($preserveOverride) {
                    $preservedOverrides[$path] = ['current' => $actual, 'baseline_path' => $file['baseline_path'],
                        'baseline_sha256' => $saved['sha256'], 'baseline_mode' => $baselineMode, 'baseline_file_mode' => $saved['mode'],
                        'target_sha256' => $action['target_sha256'], 'target_mode' => $action['mode']];
                }
            }
            if ($sameOwner) {
                ksort($additions, SORT_STRING);
                ksort($preservedOverrides, SORT_STRING);
                $proofs[$key] = ['baseline_root' => $baselineRoot, 'files' => count($evidence),
                    'frontend_roots' => $plugin['frontend_roots'], 'preserved_overrides' => $preservedOverrides,
                    'ownership_sha256' => 'sha256:' . hash('sha256', self::canonicalJson([
                        'existing' => $evidence, 'frontend_additions' => $additions, 'preserved_overrides' => $preservedOverrides,
                    ]))];
            }
        }
        return $proofs;
    }

    /** The narrow local-source exception never preserves declarations, assembly inputs or derived identities. */
    private function ordinaryModuleOverrideSource(string $path): bool
    {
        if (in_array(strtolower(basename($path)), [
            'module.json', 'plugin.json', 'modules.lock', 'plugins.lock',
            'composer.json', 'composer.lock', 'package.json',
            'pnpm-lock.yaml', 'pnpm-workspace.yaml', 'yarn.lock', 'bun.lock', 'bun.lockb', 'contribution.ts',
        ], true)) {
            return false;
        }
        return array_intersect(array_map('strtolower', explode('/', dirname($path))),
            ['generated', 'metadata', 'meta-inf']) === [];
    }

    /** Materialize the selected upstream graph and validated customer graph through the native canonical writer. */
    private function upstreamModuleProjection(
        string $root,
        array $current,
        array $fromFiles,
        array $managedUpstreamProofs,
        array $target,
        ScaffoldManifest $release,
        array $parameters,
        array $versionContract,
        ?array $development,
    ): array {
        $keys = [];
        foreach ($target as $key => $plugin) {
            $official = str_starts_with($key, 'official.');
            if (!$official && !isset($managedUpstreamProofs[$key])) {
                continue;
            }
            if ($plugin['manifest'] !== ($plugin['module_roots'][0] ?? '') . '/module.json'
                || ($official && array_filter($plugin['module_keys'], static fn(string $module): bool => !str_starts_with($module, 'official.')) !== [])
                || (!$official && array_filter($plugin['module_keys'], static fn(string $module): bool => str_starts_with($module, 'official.')) !== [])) {
                throw new RuntimeException('SCAFFOLD_UPSTREAM_OWNERSHIP_INVALID');
            }
            $installed = $current['modules'][$key] ?? null;
            if (is_array($installed)) {
                foreach (['manifest', 'module_keys', 'module_roots', 'frontend_roots'] as $field) {
                    if ($installed[$field] !== $plugin[$field]
                        && !(!$official && $field === 'frontend_roots'
                            && ($managedUpstreamProofs[$key]['frontend_roots'] ?? null) === $plugin[$field])) {
                        throw new RuntimeException('SCAFFOLD_OFFICIAL_MEMBERSHIP_CHANGED: ' . $key);
                    }
                }
                $comparison = version_compare((string) $plugin['version'], (string) $installed['version']);
                if ($comparison < 0) {
                    // A scaffold carries defaults, not the authoritative version
                    // of a module independently advanced by this application.
                    // Its contents have passed native source/lock verification.
                    // Retain the newer module and validate the resulting graph
                    // and target host compatibility below.
                    continue;
                }
            }
            foreach ($current['modules'] as $owner => $existing) {
                if ($owner !== $key
                    && (array_intersect($plugin['module_keys'], $existing['module_keys']) !== []
                        || array_intersect($plugin['module_roots'], $existing['module_roots']) !== []
                        || array_intersect($plugin['frontend_roots'], $existing['frontend_roots']) !== [])) {
                    throw new RuntimeException('SCAFFOLD_OFFICIAL_OWNERSHIP_CONFLICT: ' . $key);
                }
            }
            $keys[] = $key;
        }
        if ($keys === []) {
            // No upstream Module source needs replacement, but keeping every
            // installed Module must not skip graph or target compatibility.
            $modules = [];
            foreach ($current['modules'] as $plugin) {
                foreach ($plugin['module_keys'] as $index => $moduleKey) {
                    $manifest = (new \PeanutAdmin\Kernel\Module\ManifestLoader())->load(
                        ScaffoldPathGuard::projectPath($root, $plugin['module_roots'][$index]),
                    );
                    $modules[$moduleKey] = ['version' => $manifest->data['version'],
                        'dependencies' => $manifest->data['dependencies'] ?? []];
                }
            }
            (new PackageCheck($root))->dependencyOrder($modules, []);
            return ['keys' => [], 'lock_contents' => (string) file_get_contents($root . '/modules.lock'),
                'projection' => $current,
                'compatibility' => $this->customerModuleCompatibility(
                    $root, $current, [], $release, $parameters, $versionContract,
                ),
                'host_requirements' => $this->moduleHostRequirements($root, $current)];
        }

        $stage = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/plugin-projection-' . bin2hex(random_bytes(16)));
        if (!mkdir($stage, 0700, true)) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_STAGE_FAILED');
        }
        try {
            $sourceProjection = $this->validateRawModuleProjection($root, $stage, $release, $target);
            // Customer sources are copied, never reinterpreted as upstream files.
            foreach ($current['modules'] as $key => $plugin) {
                if (in_array($key, $keys, true)) {
                    continue;
                }
                foreach ([$plugin['manifest'], ...$plugin['module_roots'], ...$plugin['frontend_roots']] as $path) {
                    $this->copyModuleProjectionPath($root, $stage, $path);
                }
            }
            $files = $release->files();
            foreach ($keys as $key) {
                $plugin = $target[$key];
                $roots = [...$plugin['module_roots'], ...$plugin['frontend_roots']];
                if (isset($current['modules'][$key])) {
                    $existing = $current['modules'][$key];
                    foreach (array_keys($this->pluginSourceFiles($root, [...$existing['module_roots'], ...$existing['frontend_roots']])) as $path) {
                        if (!isset($files[$path]) && !isset($fromFiles[$path])) {
                            throw new RuntimeException('SCAFFOLD_OFFICIAL_UNTRACKED_SOURCE: ' . $path);
                        }
                    }
                }
                foreach ($files as $path => $file) {
                    if ($path !== $plugin['manifest'] && !$this->withinAnyRoot($path, $roots)) {
                        continue;
                    }
                    ScaffoldUpgradeFileStore::writeAtomic(
                        ScaffoldPathGuard::projectPath($stage, $path),
                        $this->renderCurrentVersionArtifact($release, $file, $parameters, $versionContract),
                        (int) $file['mode'],
                    );
                }
                // Render the complete upstream module first; only then overlay proven, unchanged-upstream local source.
                foreach ($managedUpstreamProofs[$key]['preserved_overrides'] ?? [] as $path => $override) {
                    $source = ScaffoldPathGuard::projectPath($root, $path);
                    $destination = ScaffoldPathGuard::projectPath($stage, $path);
                    $baselinePath = ScaffoldPathGuard::projectPath($root, $override['baseline_path']);
                    $baselineState = ['present' => true, 'sha256' => $override['baseline_sha256'], 'mode' => $override['baseline_file_mode']];
                    $targetState = ['present' => true, 'sha256' => $override['target_sha256'], 'mode' => $override['target_mode']];
                    clearstatcache();
                    if (!$this->withinAnyRoot($path, $roots)
                        || ScaffoldUpgradeFileStore::state($source, $path) !== $override['current']
                        || ScaffoldUpgradeFileStore::state($baselinePath, $override['baseline_path']) !== $baselineState
                        || ScaffoldUpgradeFileStore::state($destination, $path) !== $targetState) {
                        throw new RuntimeException('SCAFFOLD_MANAGED_MODULE_OVERRIDE_CHANGED: ' . $path);
                    }
                    $this->copyModuleProjectionPath($root, $stage, $path);
                    clearstatcache();
                    if (ScaffoldUpgradeFileStore::state($source, $path) !== $override['current']
                        || ScaffoldUpgradeFileStore::state($destination, $path) !== $override['current']
                        || ScaffoldUpgradeFileStore::state($baselinePath, $override['baseline_path']) !== $baselineState) {
                        throw new RuntimeException('SCAFFOLD_MANAGED_MODULE_OVERRIDE_CHANGED: ' . $path);
                    }
                }
            }
            $schema = 'server/resources/schemas/module-artifact.schema.json';
            if (isset($files[$schema])) {
                ScaffoldUpgradeFileStore::writeAtomic(
                    ScaffoldPathGuard::projectPath($stage, $schema),
                    $this->renderCurrentVersionArtifact($release, $files[$schema], $parameters, $versionContract),
                    0644,
                );
            } else {
                $this->copyModuleProjectionPath($root, $stage, $schema);
            }
            $writer = new ModuleArtifactWriter($stage . '/server');
            $manifestContents = [];
            foreach ($keys as $key) {
                $plugin = $target[$key];
                $manifest = json_decode((string) file_get_contents($stage . '/' . $plugin['manifest']), true, 128, JSON_THROW_ON_ERROR);
                $specs = [];
                $specs[] = $key . '=' . dirname($plugin['manifest']);
                // Rendering changes source bytes; derive the APP manifest exactly as create-app does.
                $writer->make($key, $plugin['version'], $specs);
                $manifestContents[$plugin['manifest']] = (string) file_get_contents($stage . '/' . $plugin['manifest']);
                // Canonical public artifacts retain the release-declared mode regardless
                // of the caller's private-state umask, which is part of the plan identity.
                ScaffoldUpgradeFileStore::writeAtomic(
                    $stage . '/' . $plugin['manifest'],
                    $manifestContents[$plugin['manifest']],
                    (int) $files[$plugin['manifest']]['mode'],
                );
            }
            $built = $writer->lock();
            ScaffoldUpgradeFileStore::writeAtomic($stage . '/modules.lock', $built['contents'], 0644);
            $projection = $this->pluginProjection($stage, sourceApplication: false);
            $preflight = new PackageCheck($stage, $this->targetModuleSchemaValidator($release, $stage));
            $modules = [];
            foreach ($projection['modules'] as $key => $plugin) {
                // A verified whole-template development source and unchanged
                // managed baseline already fix these bytes independently of
                // an immutable, independently issued Module package version.
                $managedDevelopment = $development !== null && isset($managedUpstreamProofs[$key]);
                foreach ($plugin['module_keys'] as $moduleKey) {
                    if (isset($modules[$moduleKey])) {
                        throw new RuntimeException('SCAFFOLD_PLUGIN_MODULE_OWNERSHIP_CONFLICT');
                    }
                    $inspection = $preflight->inspect($moduleKey);
                    $modules[$moduleKey] = ['version' => $inspection['version'], 'dependencies' => $inspection['dependencies']];
                    if (in_array($key, $keys, true) && isset($current['modules'][$key])) {
                        $oldManifest = json_decode((string) file_get_contents($root . '/' . $inspection['backend_relative'] . '/module.json'), true, 64, JSON_THROW_ON_ERROR);
                        $oldVersion = (string) ($oldManifest['version'] ?? '');
                        $comparison = version_compare($inspection['version'], $oldVersion);
                        if ($comparison < 0) {
                            throw new RuntimeException('SCAFFOLD_OFFICIAL_MODULE_VERSION_IDENTITY_CONFLICT: ' . $moduleKey);
                        }
                        if (!$managedDevelopment && $comparison === 0) {
                            $oldDigest = hash_file('sha256', $root . '/' . $inspection['backend_relative'] . '/module.json');
                            $oldFrontend = \app\platform\value\module\ModuleFrontendLayout::contributions($oldManifest['frontend'] ?? [], $moduleKey);
                            $oldRoots = [$inspection['backend_relative'], ...array_column($oldFrontend, 'root')];
                            $targetRoots = [$inspection['backend_relative'], ...array_column($inspection['frontend_contributions'], 'root')];
                            if ($this->pluginSourceFiles($root, $oldRoots) !== $this->pluginSourceFiles($stage, $targetRoots)
                                || $oldDigest !== hash_file('sha256', $stage . '/' . $inspection['backend_relative'] . '/module.json')) {
                                throw new RuntimeException('SCAFFOLD_OFFICIAL_MODULE_VERSION_IDENTITY_CONFLICT: ' . $moduleKey);
                            }
                        }
                    }
                }
                if (in_array($key, $keys, true)) {
                    foreach (['version', 'manifest', 'module_keys', 'module_roots', 'frontend_roots'] as $field) {
                        if ($plugin[$field] !== $target[$key][$field]) {
                            throw new RuntimeException('SCAFFOLD_OFFICIAL_TARGET_IDENTITY_MISMATCH: ' . $key);
                        }
                    }
                    $installed = $current['modules'][$key] ?? null;
                    if (!$managedDevelopment && is_array($installed) && version_compare($plugin['version'], $installed['version']) === 0
                        && $plugin['manifest_sha256'] !== $installed['manifest_sha256']) {
                        throw new RuntimeException('SCAFFOLD_OFFICIAL_VERSION_IDENTITY_CONFLICT: ' . $key);
                    }
                } elseif ($plugin !== ($current['modules'][$key] ?? null)) {
                    throw new RuntimeException('SCAFFOLD_CUSTOMER_PLUGIN_PROJECTION_CHANGED: ' . $key);
                }
            }
            $preflight->dependencyOrder($modules, []);
            $compatibility = $this->customerModuleCompatibility(
                $stage,
                $projection,
                $keys,
                $release,
                $parameters,
                $versionContract,
            );
            return ['keys' => $keys, 'source_projection' => $sourceProjection,
                'managed_upstream_proofs' => $managedUpstreamProofs,
                'manifest_contents' => $manifestContents, 'lock_contents' => $built['contents'],
                'projection' => $projection, 'compatibility' => $compatibility,
                'host_requirements' => $this->moduleHostRequirements($stage, $projection)];
        } finally {
            $this->removeModuleProjectionStage($stage);
        }
    }

    /**
     * Bootstrap target validation from authenticated data, without loading target PHP.
     * The whole projected graph (including retained customer Modules) uses this schema.
     */
    private function targetModuleSchemaValidator(ScaffoldManifest $release, string $stage): OpisManifestSchemaValidator
    {
        $files = $release->files();
        $read = static function (string $path) use ($release, $files): string {
            $file = $files[$path] ?? null;
            if (!is_array($file) || ($file['policy'] ?? null) !== 'managed') {
                throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_INPUT_MISSING: ' . $path);
            }
            $raw = file_get_contents($release->artifactPath($file));
            if (!is_string($raw) || !hash_equals($file['template_sha256'], hash('sha256', $raw))) {
                throw new RuntimeException('SCAFFOLD_ARTIFACT_DIGEST_MISMATCH: ' . $path);
            }
            return $raw;
        };
        $versions = $this->normalizeVersionContractDocument($read('release-versions.json'), 'SCAFFOLD_TARGET_MODULE_SCHEMA_VERSION_INVALID');
        $lock = json_decode($read('server/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
        $cores = array_values(array_filter($lock['packages'] ?? [], static fn(array $package): bool => ($package['name'] ?? null) === 'peanut-admin/core'));
        $identity = $versions['core_php'];
        $version = is_array($identity) ? $identity['resolved_version'] : $identity;
        $core = count($cores) === 1 ? $cores[0] : null;
        $reference = $core['source']['reference'] ?? null;
        if ($versions['source_product_version'] !== $release->version()
            || !is_array($core) || ($core['version'] ?? null) !== $version) {
            throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_CORE_IDENTITY_INVALID');
        }
        if (is_array($identity)) {
            $reference = ReleaseDependencyIdentity::phpComposerReference($core, $identity, 'SCAFFOLD_TARGET_MODULE_SCHEMA_CORE_IDENTITY_INVALID');
        } elseif (!is_string($reference) || preg_match('/^[a-f0-9]{40}$/D', $reference) !== 1
            || ($core['source']['type'] ?? null) !== 'git') {
            throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_CORE_IDENTITY_INVALID');
        }

        $url = $core['dist']['url'] ?? '';
        if (is_string($url) && str_starts_with($url, '../packages/core-php/')) {
            $archivePath = substr($url, 3);
            if ($archivePath !== 'packages/core-php/peanut-admin-core-' . $version . '.zip'
                || ($core['dist']['type'] ?? null) !== 'zip'
                || ($core['dist']['reference'] ?? null) !== $reference
                || !is_string($core['dist']['shasum'] ?? null)
                || preg_match('/^[a-f0-9]{40}$/D', $core['dist']['shasum']) !== 1) {
                throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_ARCHIVE_IDENTITY_INVALID');
            }
            // Read and hash before opening the archive; never extract or autoload it.
            $archiveBytes = $read($archivePath);
            ReleaseDependencyIdentity::verifyPhpArchiveBytes($core, $archiveBytes, 'SCAFFOLD_TARGET_MODULE_SCHEMA_ARCHIVE_DIGEST_MISMATCH');
            $archive = new \PharData($release->artifactPath($files[$archivePath]));
            $entry = static function (string $path) use ($archive): string {
                if (!isset($archive[$path]) || !$archive[$path]->isFile() || $archive[$path]->isLink()
                    || $archive[$path]->getSize() > 1048576) {
                    throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_ARCHIVE_ENTRY_INVALID: ' . $path);
                }
                return $archive[$path]->getContent();
            };
            $composer = json_decode($entry('core/composer.json'), true, 512, JSON_THROW_ON_ERROR);
            if (($composer['name'] ?? null) !== 'peanut-admin/core'
                || ($composer['autoload']['psr-4']['PeanutAdmin\\Kernel\\'] ?? null) !== 'kernel/src/'
                || (isset($composer['version']) && $composer['version'] !== $version)) {
                throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_ARCHIVE_PACKAGE_INVALID');
            }
            $schema = $entry('core/kernel/resources/schemas/module-manifest.schema.json');
            if (!hash_equals(hash('sha256', $archiveBytes), hash_file('sha256', $release->artifactPath($files[$archivePath])))) {
                throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_ARCHIVE_CHANGED');
            }
        } else {
            // Registry releases can use the running validator only for that exact Core.
            if (!\Composer\InstalledVersions::isInstalled('peanut-admin/core')
                || ltrim((string) \Composer\InstalledVersions::getPrettyVersion('peanut-admin/core'), 'v') !== ltrim($version, 'v')
                || \Composer\InstalledVersions::getReference('peanut-admin/core') !== $reference) {
                throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_UNAVAILABLE: target Core archive or exact installed Core required');
            }
            $kernelRoot = dirname((new \ReflectionClass(\PeanutAdmin\Kernel\Module\ModuleProvider::class))->getFileName(), 3);
            $installedRoot = realpath((string) \Composer\InstalledVersions::getInstallPath('peanut-admin/core'));
            if ($installedRoot === false || realpath(dirname($kernelRoot)) !== $installedRoot) {
                throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_INSTALLED_IDENTITY_INVALID');
            }
            $schema = file_get_contents($kernelRoot . '/resources/schemas/module-manifest.schema.json');
        }
        if (!is_string($schema) || !is_object(json_decode($schema, false, 512, JSON_THROW_ON_ERROR))) {
            throw new RuntimeException('SCAFFOLD_TARGET_MODULE_SCHEMA_INVALID');
        }
        $schemaPath = $stage . '/target-module-manifest.schema.json';
        ScaffoldUpgradeFileStore::writeAtomic($schemaPath, $schema, 0600);
        return new OpisManifestSchemaValidator($schemaPath);
    }

    /**
     * Check only customer Modules preserved into the target graph. This is intentionally
     * narrow: Kernel version constraints, explicit Kernel imports, and direct static calls.
     * It reports upgrade work; it never rewrites downstream source.
     *
     * @param array<string,mixed> $projection
     * @param list<string> $upstreamModuleKeys
     * @param array<string,string> $parameters
     * @param array<string,mixed> $versionContract
     * @return array<string,mixed>
     */
    private function customerModuleCompatibility(
        string $stage,
        array $projection,
        array $upstreamModuleKeys,
        ScaffoldManifest $release,
        array $parameters,
        array $versionContract,
    ): array {
        $kernelVersion = $this->targetModuleKernelVersion($release, $parameters, $versionContract);
        $matcher = new StrictVersionConstraintMatcher();
        $upstream = array_fill_keys($upstreamModuleKeys, true);
        $modules = [];
        $sources = [];
        foreach ($projection['modules'] ?? [] as $key => $plugin) {
            $sources[$key] = array_fill_keys($plugin['frontend_roots'], $stage);
        }
        $blockers = PackageCheck::workspacePinConflicts($sources);
        $blockedOwners = array_column($blockers, 'module_key');
        foreach (($projection['modules'] ?? []) as $pluginKey => $plugin) {
            if (!is_string($pluginKey) || !is_array($plugin)) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID');
            }
            if (isset($upstream[$pluginKey])) {
                continue;
            }
            $moduleKeys = $plugin['module_keys'] ?? null;
            $moduleRoots = $plugin['module_roots'] ?? null;
            if (!is_array($moduleKeys) || !array_is_list($moduleKeys)
                || !is_array($moduleRoots) || !array_is_list($moduleRoots)
                || count($moduleKeys) !== count($moduleRoots)) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID');
            }
            foreach ($moduleKeys as $index => $moduleKey) {
                $moduleRoot = $moduleRoots[$index] ?? null;
                if (!is_string($moduleKey) || !is_string($moduleRoot)) {
                    throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID');
                }
                $manifestPath = ScaffoldPathGuard::projectPath($stage, $moduleRoot . '/module.json');
                $manifest = json_decode((string) file_get_contents($manifestPath), true, 128, JSON_THROW_ON_ERROR);
                $constraint = is_array($manifest) ? ($manifest['kernel_constraint'] ?? null) : null;
                if (($manifest['key'] ?? null) !== $moduleKey || !is_string($constraint)) {
                    throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID');
                }
                $moduleBlockers = [];
                if (!$matcher->matches($kernelVersion, $constraint)) {
                    $moduleBlockers[] = [
                        'code' => 'MODULE_KERNEL_INCOMPATIBLE',
                        'module_key' => $moduleKey,
                        'path' => $moduleRoot . '/module.json',
                        'line' => null,
                        'symbol' => null,
                        'method' => null,
                        'detail' => "Target Module Kernel {$kernelVersion} does not satisfy {$constraint}.",
                    ];
                }
                array_push($blockers, ...$moduleBlockers);
                $modules[] = [
                    'key' => $moduleKey,
                    'kernel_constraint' => $constraint,
                    'status' => $moduleBlockers === [] && !in_array($pluginKey, $blockedOwners, true) ? 'ready' : 'blocked',
                ];
            }
        }
        usort($modules, static fn(array $left, array $right): int => strcmp($left['key'], $right['key']));
        usort($blockers, static fn(array $left, array $right): int => strcmp(
            implode('|', array_map('strval', [
                $left['module_key'] ?? '', $left['path'] ?? '', $left['line'] ?? 0,
                $left['code'] ?? '', $left['symbol'] ?? '', $left['method'] ?? '',
            ])),
            implode('|', array_map('strval', [
                $right['module_key'] ?? '', $right['path'] ?? '', $right['line'] ?? 0,
                $right['code'] ?? '', $right['symbol'] ?? '', $right['method'] ?? '',
            ])),
        ));
        return [
            'status' => $blockers === [] ? 'ready' : 'blocked',
            'kernel_version' => $kernelVersion,
            'customer_module_count' => count($modules),
            'modules' => $modules,
            'blockers' => $blockers,
            'scope' => 'kernel_constraint and exact Module workspace pins; no automatic rewrite',
        ];
    }

    /** @param array<string,string> $parameters @param array<string,mixed> $versionContract */
    private function targetModuleKernelVersion(
        ScaffoldManifest $release,
        array $parameters,
        array $versionContract,
    ): string {
        $file = $release->files()['server/config/modules.php'] ?? null;
        if (!is_array($file)) {
            throw new RuntimeException('SCAFFOLD_MODULE_KERNEL_VERSION_UNAVAILABLE');
        }
        $contents = $this->renderCurrentVersionArtifact($release, $file, $parameters, $versionContract);
        if (preg_match(
            '/env\(\s*[\'"]PEANUT_MODULE_KERNEL_VERSION[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/',
            $contents,
            $match,
        ) !== 1 || !(new StrictVersionConstraintMatcher())->matches($match[1], $match[1])) {
            throw new RuntimeException('SCAFFOLD_MODULE_KERNEL_VERSION_UNAVAILABLE');
        }
        return $match[1];
    }

    /** @param array<string,mixed>|null $pluginTarget */
    /** Read the Composer requirements of the exact projected Modules, including preserved and upstream sources. */
    private function moduleHostRequirements(string $root, array $projection): array
    {
        $requirements = [];
        foreach ($projection['modules'] as $module) {
            foreach ($module['module_keys'] as $index => $key) {
                $path = $module['module_roots'][$index];
                $requirement = PackageCheck::compositionHostRequirement(ScaffoldPathGuard::projectPath($root, $path));
                if ($requirement !== null) {
                    $requirements[$key] = ['constraint' => $requirement, 'path' => $path . '/composer.json'];
                }
            }
        }
        ksort($requirements, SORT_STRING);
        return $requirements;
    }

    /** Use the host Composer document actually chosen by the plan, including an explicit preserve. */
    private function projectModuleHostCompatibility(
        array &$pluginTarget, string $root, ScaffoldManifest $to, array $actions, array $parameters,
    ): void {
        $requirements = $pluginTarget['host_requirements'] ?? [];
        unset($pluginTarget['host_compatibility']);
        if ($requirements === []) {
            unset($pluginTarget['host_requirements']);
            return;
        }
        $path = 'server/composer.json';
        $action = array_column($actions, 'action', 'path')[$path] ?? null;
        $file = $to->files()[$path] ?? null;
        $current = ScaffoldPathGuard::projectPath($root, $path);
        $bytes = match (true) {
            $action === 'delete' => null,
            is_array($file) && in_array($action, ['create', 'replace', 'regenerate', 'rename', 'conflict'], true)
                => $this->renderArtifact($to, $file, $parameters),
            is_file($current) => (string) file_get_contents($current),
            default => null,
        };
        $version = $bytes === null ? null : PackageCheck::compositionHostVersion($bytes);
        $blockers = [];
        foreach ($requirements as $key => $requirement) {
            try {
                PackageCheck::assertCompositionHost($key, $requirement['constraint'], $version);
            } catch (ModulePackageException $error) {
                $blockers[] = ['code' => $error->errorCode, 'module_key' => $key,
                    'path' => $requirement['path'], 'detail' => $error->getMessage()];
            }
        }
        $pluginTarget['host_compatibility'] = ['status' => $blockers === [] ? 'ready' : 'blocked',
            'provided_version' => $version, 'requirements' => $requirements, 'blockers' => $blockers];
    }

    private function moduleCompatibilityBlocked(?array $pluginTarget): bool
    {
        return is_array($pluginTarget)
            && (($pluginTarget['compatibility']['status'] ?? null) === 'blocked'
                || ($pluginTarget['host_compatibility']['status'] ?? null) === 'blocked');
    }

    /** @param array<string,mixed>|null $pluginTarget */
    private function withModuleCompatibilityImpact(array $impact, ?array $pluginTarget): array
    {
        $compatibility = is_array($pluginTarget) ? ($pluginTarget['compatibility'] ?? null) : null;
        if (is_array($compatibility)) {
            $impact['module_compatibility'] = $compatibility;
        }
        if (isset($pluginTarget['host_compatibility'])) {
            $impact['module_host_compatibility'] = $pluginTarget['host_compatibility'];
        }
        if ($this->moduleCompatibilityBlocked($pluginTarget)) {
            $hostBlockers = count($pluginTarget['host_compatibility']['blockers'] ?? []);
            $impact['message'] = sprintf(
                $hostBlockers === 0
                    ? 'No files will be changed until %d managed-file conflicts and %d customer Module compatibility blockers are resolved.'
                    : 'No files will be changed until %d managed-file conflicts and %d Module compatibility blockers are resolved.',
                count($impact['must_resolve'] ?? []),
                count($compatibility['blockers'] ?? []) + $hostBlockers,
            );
        }
        return $impact;
    }

    /** Verify the fixed raw template graph before deriving any APP-specific canonical identities. */
    private function validateRawModuleProjection(string $root, string $stage, ScaffoldManifest $release, array $target): array
    {
        $raw = $stage . '/raw-source';
        if (!mkdir($raw, 0700)) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_STAGE_FAILED');
        }
        $artifacts = ['modules.lock' => true, 'server/resources/schemas/module-artifact.schema.json' => true];
        $roots = [];
        foreach ($target as $plugin) {
            $artifacts[$plugin['manifest']] = true;
            array_push($roots, ...$plugin['module_roots'], ...$plugin['frontend_roots']);
        }
        foreach ($release->files() as $path => $file) {
            if (!isset($artifacts[$path]) && !$this->withinAnyRoot($path, $roots)) {
                continue;
            }
            $bytes = file_get_contents($release->artifactPath($file));
            if (!is_string($bytes) || !hash_equals($file['template_sha256'], hash('sha256', $bytes))) {
                throw new RuntimeException('SCAFFOLD_ARTIFACT_DIGEST_MISMATCH: ' . $path);
            }
            ScaffoldUpgradeFileStore::writeAtomic(ScaffoldPathGuard::projectPath($raw, $path), $bytes, (int) $file['mode']);
        }
        if (!is_file($raw . '/server/resources/schemas/module-artifact.schema.json')) {
            $this->copyModuleProjectionPath($root, $raw, 'server/resources/schemas/module-artifact.schema.json');
        }
        // checkLock regenerates the expected raw manifests and lock without replacing them.
        (new ModuleArtifactWriter($raw . '/server'))->checkLock();
        $projection = $this->pluginProjection($raw, sourceApplication: false);
        if (array_keys($projection['modules']) !== array_keys($target)) {
            throw new RuntimeException('SCAFFOLD_RAW_PLUGIN_TARGET_IDENTITY_MISMATCH');
        }
        foreach ($target as $key => $plugin) {
            foreach (['version', 'manifest', 'manifest_sha256', 'source_sha256', 'source_contract', 'module_keys', 'module_roots', 'frontend_roots'] as $field) {
                if ($projection['modules'][$key][$field] !== $plugin[$field]) {
                    throw new RuntimeException('SCAFFOLD_RAW_PLUGIN_TARGET_IDENTITY_MISMATCH: ' . $key);
                }
            }
        }
        return $projection;
    }

    /** Compare complete Module contents without trusting a rewritten per-file digest or following a link. */
    private function pluginSourceFiles(string $root, array $roots): array
    {
        $files = [];
        foreach ($roots as $relative) {
            $source = ScaffoldPathGuard::projectPath($root, $relative);
            if (!is_dir($source) || is_link($source)) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_PATH_INVALID');
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $entry): bool {
                    if ($entry->isLink()) {
                        throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_PATH_INVALID');
                    }
                    return !$entry->isDir() || !in_array(strtolower($entry->getFilename()), ModuleArtifactWriter::EXCLUDED_SOURCE_DIRECTORIES, true);
                },
            ), \RecursiveIteratorIterator::SELF_FIRST);
            foreach ($iterator as $entry) {
                if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) {
                    throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_PATH_INVALID');
                }
                if ($entry->isFile()) {
                    $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($root) + 1));
                    $files[$path] = hash_file('sha256', $entry->getPathname());
                }
            }
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** Copy canonical customer source bytes/modes, excluding the existing dependency/cache directories. */
    private function copyModuleProjectionPath(string $root, string $stage, string $relative): void
    {
        $source = ScaffoldPathGuard::projectPath($root, $relative);
        if (is_file($source) && !is_link($source)) {
            $state = ScaffoldUpgradeFileStore::state($source, $relative);
            $bytes = file_get_contents($source);
            if (!is_string($bytes) || !hash_equals($state['sha256'], hash('sha256', $bytes))) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_CHANGED');
            }
            ScaffoldUpgradeFileStore::writeAtomic(ScaffoldPathGuard::projectPath($stage, $relative), $bytes, (int) $state['mode']);
            return;
        }
        if (!is_dir($source) || is_link($source)) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_PATH_INVALID');
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $entry): bool {
                if ($entry->isLink()) {
                    throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_PATH_INVALID');
                }
                return !$entry->isDir() || !in_array(strtolower($entry->getFilename()), ModuleArtifactWriter::EXCLUDED_SOURCE_DIRECTORIES, true);
            },
        ), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) {
                throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_PATH_INVALID');
            }
            if ($entry->isFile()) {
                $this->copyModuleProjectionPath($root, $stage, str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($root) + 1)));
            }
        }
    }

    /** This directory is created by this preview and never holds recovery evidence. */
    private function removeModuleProjectionStage(string $stage): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($stage);
    }

    /** Keep the installed customer Plugin graph whole; scaffold upgrades cannot partially replace its derived metadata or roots. */
    private function projectModuleBoundary(array $actions, array $current, array $target, array $official): array
    {
        $currentArtifacts = array_fill_keys($current['artifact_paths'], true);
        $currentRoots = $current['root_paths'];
        $targetArtifacts = [];
        $adoptionRequired = [];
        $officialArtifacts = [];
        $officialRoots = [];
        $managedArtifacts = [];
        $managedRoots = [];
        $preservedOverrides = [];
        foreach ($official['keys'] as $key) {
            $officialArtifacts[$target[$key]['manifest']] = true;
            array_push($officialRoots, ...$target[$key]['module_roots'], ...$target[$key]['frontend_roots']);
            if (isset($official['managed_upstream_proofs'][$key])) {
                $managedArtifacts[$target[$key]['manifest']] = true;
                array_push($managedRoots, ...$target[$key]['module_roots'], ...$target[$key]['frontend_roots']);
                foreach ($official['managed_upstream_proofs'][$key]['preserved_overrides'] ?? [] as $path => $override) {
                    $preservedOverrides[$path] = $override;
                }
            }
        }
        foreach ($target as $key => $plugin) {
            $targetArtifacts[$plugin['manifest']] = $key;
            $installed = $current['modules'][$key] ?? null;
            if (!in_array($key, $official['keys'], true) && (!is_array($installed)
                || $installed['manifest'] !== $plugin['manifest']
                || array_diff($plugin['module_roots'], $installed['module_roots']) !== []
                || array_diff($plugin['frontend_roots'], $installed['frontend_roots']) !== [])) {
                $adoptionRequired[$key] = true;
            }
        }

        foreach ($actions as &$action) {
            $path = (string) $action['path'];
            if ($action['reason'] === 'module_source_ownership_transition_required') {
                // Keep the explicit source handoff decision; the installed graph cannot reclaim it.
                continue;
            }
            if (isset($officialArtifacts[$path]) || $this->withinAnyRoot($path, $officialRoots)) {
                if (isset($preservedOverrides[$path])) {
                    $override = $preservedOverrides[$path];
                    if ($action['action'] !== 'preserve' || $action['reason'] !== 'project_modified_only' || $action['conflict']
                        || $action['current'] !== $override['current'] || $action['target_sha256'] !== $override['target_sha256']
                        || $action['mode'] !== $override['target_mode'] || isset($action['baseline_source'])) {
                        throw new RuntimeException('SCAFFOLD_MANAGED_MODULE_OVERRIDE_ACTION_CHANGED: ' . $path);
                    }
                    // Keep the initial three-way decision: actual bytes remain local, the baseline remains upstream.
                    continue;
                }
                if (isset($official['manifest_contents'][$path])) {
                    $action['target_sha256'] = hash('sha256', $official['manifest_contents'][$path]);
                }
                // The production-verified installed graph is the source authority for a complete
                // official replacement, including earlier scaffold omissions. App-owned overrides
                // remain conflicts; edits outside canonical integrity never reach this projection.
                if ($action['reason'] !== 'app_owned_adoption_required') {
                    $present = ($action['current']['present'] ?? false) === true;
                    $action['action'] = is_string($action['target_sha256'] ?? null)
                        ? ($present ? (($action['current']['sha256'] === $action['target_sha256']
                            && $action['current']['mode'] === $action['mode']) ? 'preserve' : 'replace') : 'create')
                        : ($present ? 'delete' : 'omit');
                    $action['reason'] = isset($managedArtifacts[$path]) || $this->withinAnyRoot($path, $managedRoots)
                        ? 'managed_bundled_module_complete_projection' : 'official_module_complete_projection';
                    $action['conflict'] = false;
                }
                continue;
            }
            if ($path === 'modules.lock' && $action['reason'] === 'app_owned_adoption_required') {
                continue;
            }
            if ($path === 'modules.lock' && $adoptionRequired === []) {
                $digest = hash('sha256', $official['lock_contents']);
                $action['action'] = ($action['current']['sha256'] ?? null) === $digest ? 'preserve'
                    : (($action['current']['present'] ?? false) ? 'replace' : 'create');
                $action['reason'] = 'official_module_lock_projection';
                $action['conflict'] = false;
                $action['target_sha256'] = $digest;
                continue;
            }
            if ($path === 'modules.lock' && $adoptionRequired !== []) {
                $action['action'] = 'conflict';
                $action['reason'] = 'plugin_adoption_required';
                $action['conflict'] = true;
                continue;
            }
            if (isset($targetArtifacts[$path]) && !isset($currentArtifacts[$path])) {
                $action['action'] = 'conflict';
                $action['reason'] = 'plugin_adoption_required';
                $action['conflict'] = true;
                continue;
            }
            if (in_array($action['reason'], ['app_owned_adoption_required', 'managed_adoption_required'], true)) {
                continue;
            }
            if (isset($currentArtifacts[$path]) || $this->withinAnyRoot($path, $currentRoots)) {
                $present = ($action['current']['present'] ?? false) === true;
                $action['action'] = $present ? 'preserve' : 'omit';
                $action['reason'] = $present ? 'installed_module_projection' : 'installed_plugin_target_only_omitted';
                $action['conflict'] = false;
                $action['target_sha256'] = $present ? $action['current']['sha256'] : null;
                $action['baseline_source'] = $present ? 'validated-plugin-projection' : 'absent-plugin-projection';
            }
        }
        unset($action);
        usort($actions, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $actions;
    }

    private function assertModuleProjection(string $root, array $plan, bool $applied = false): void
    {
        $expected = $applied
            ? ($plan['identity']['plugin_target']['projection'] ?? $plan['identity']['module_projection'] ?? null)
            : ($plan['identity']['module_projection'] ?? null);
        if ($expected === null) {
            return;
        }
        if (!is_array($expected) || $this->pluginProjection($root, sourceApplication: true) !== $expected) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_CHANGED');
        }
    }

    private function relativeDirectory(string $root, string $directory): string
    {
        $resolved = realpath($directory);
        if ($resolved === false
            || ($resolved !== $root && !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('SCAFFOLD_PLUGIN_PROJECTION_INVALID: PLUGIN_PATH_UNAVAILABLE');
        }
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($resolved, strlen($root) + 1));
        ScaffoldPathGuard::projectPath($root, ScaffoldManifest::path($relative));
        return $relative;
    }

    /** @param list<string> $roots */
    private function withinAnyRoot(string $path, array $roots): bool
    {
        foreach ($roots as $root) {
            if ($path === $root || str_starts_with($path, $root . '/')) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $preservePaths @param list<string> $replacePaths */
    private function resolveConflicts(string $root, ?ScaffoldManifest $to, array $plan, string $confirmedPlanSha256, array $preservePaths, array $replacePaths): array
    {
        $actualPlanSha256 = 'sha256:' . hash('sha256', self::canonicalJson([$plan['identity'] ?? null, $plan['actions'] ?? null]));
        if (!hash_equals($actualPlanSha256, $confirmedPlanSha256)
            || (isset($plan['plan_sha256']) && !hash_equals((string) $plan['plan_sha256'], $actualPlanSha256))) {
            throw new RuntimeException('SCAFFOLD_RESOLUTION_CONFIRMATION_MISMATCH');
        }
        foreach ([$preservePaths, $replacePaths] as $paths) {
            if (array_filter($paths, static fn(mixed $path): bool => !is_string($path) || $path === '') !== []
                || count(array_unique($paths)) !== count($paths)) {
                throw new RuntimeException('SCAFFOLD_RESOLUTION_PATHS_INVALID');
            }
        }
        $preservePaths = array_values($preservePaths);
        $replacePaths = array_values($replacePaths);
        sort($preservePaths, SORT_STRING);
        sort($replacePaths, SORT_STRING);
        if (array_intersect($preservePaths, $replacePaths) !== []) {
            throw new RuntimeException('SCAFFOLD_RESOLUTION_PATHS_INVALID');
        }
        $conflictPaths = [];
        foreach ($plan['actions'] as $action) {
            if (($action['conflict'] ?? null) === true) {
                $conflictPaths[] = (string) $action['path'];
            }
        }
        sort($conflictPaths, SORT_STRING);
        $confirmedPaths = [...$preservePaths, ...$replacePaths];
        sort($confirmedPaths, SORT_STRING);
        if ($confirmedPaths !== $conflictPaths) {
            throw new RuntimeException('SCAFFOLD_RESOLUTION_PATHS_MISMATCH');
        }
        $preserve = array_fill_keys($preservePaths, true);
        $replace = array_fill_keys($replacePaths, true);
        $actions = $plan['actions'];
        $resolved = $plan;
        foreach ($actions as &$action) {
            if (($action['conflict'] ?? null) !== true) {
                continue;
            }
            $path = (string) $action['path'];
            if (in_array(basename($path), ['composer.lock', 'pnpm-lock.yaml', 'package-lock.json', 'yarn.lock', 'modules.lock'], true)) {
                throw new RuntimeException('SCAFFOLD_DEPENDENCY_RECONCILIATION_REQUIRED: ' . $path);
            }
            $selectedResolution = isset($preserve[$path]) ? 'preserve' : 'replace';
            if (!empty($action['installation_source_adoption']) && $selectedResolution === 'preserve') {
                if ($action['target_sha256'] !== null && $action['current']['present']) {
                    $resolved['identity']['target_installation_migrations'][$path] = $action['current']['sha256'];
                } else {
                    unset($resolved['identity']['target_installation_migrations'][$path]);
                }
                $action['action'] = 'omit';
                $action['reason'] = 'installation_preserve_confirmed';
                $action['conflict'] = false;
                continue;
            }
            $missingUpstreamRemoved = ($action['reason'] ?? null) === 'managed_file_missing'
                && ($action['current']['present'] ?? null) === false
                && ($action['target_sha256'] ?? null) === null;
            $upstreamRemoved = $missingUpstreamRemoved
                || (in_array($action['reason'] ?? null, ['project_modified_upstream_removed', 'module_source_ownership_transition_required', 'installation_source_decision_required'], true)
                    && ($action['target_sha256'] ?? null) === null);
            if (isset($action['resolution_options'])
                && (!is_array($action['resolution_options'])
                    || !in_array($selectedResolution, $action['resolution_options'], true))) {
                throw new RuntimeException('SCAFFOLD_RESOLUTION_OPTION_UNSUPPORTED: ' . $path);
            }
            if (isset($preserve[$path])) {
                if (isset($action['rename_from'])) {
                    if (!in_array($action['rename_preserve'] ?? null, ['source', 'target'], true)) {
                        throw new RuntimeException('SCAFFOLD_RENAME_PRESERVE_INVALID: ' . $path);
                    }
                    $action['action'] = 'rename-preserve';
                    $action['reason'] = 'conflict_preserve_confirmed';
                    $action['conflict'] = false;
                    continue;
                }
                $ownershipTransition = ($action['reason'] ?? null) === 'recipe_ownership_transition_required'
                    && ($action['target_sha256'] ?? null) === null;
                $missingPreserved = ($action['current']['present'] ?? null) === false;
                $action['action'] = $ownershipTransition || $upstreamRemoved || $missingPreserved ? 'omit' : 'preserve';
                $action['reason'] = $ownershipTransition
                    ? 'recipe_ownership_transition_confirmed'
                    : ($upstreamRemoved ? 'upstream_removed_preserve_confirmed'
                        : ($missingPreserved ? 'missing_file_preserve_confirmed' : 'conflict_preserve_confirmed'));
                $action['conflict'] = false;
                continue;
            }
            if (isset($replace[$path]) && $upstreamRemoved) {
                $action['action'] = $missingUpstreamRemoved ? 'omit' : 'delete';
                $action['reason'] = 'conflict_upstream_delete_confirmed';
                $action['conflict'] = false;
                continue;
            }
            if (!isset($replace[$path]) || !is_string($action['target_sha256'] ?? null)) {
                throw new RuntimeException('SCAFFOLD_RESOLUTION_PATHS_MISMATCH');
            }
            $action['action'] = isset($action['rename_from'])
                ? 'rename'
                : (($action['classification'] ?? null) === 'generated-managed' ? 'regenerate' : 'replace');
            $action['reason'] = 'conflict_replace_confirmed';
            $action['conflict'] = false;
        }
        unset($action);
        $resolved['actions'] = $actions;
        if (isset($resolved['identity']['plugin_target']['host_requirements'])) {
            $this->projectModuleHostCompatibility($resolved['identity']['plugin_target'], $root, $to ?? $this->planTarget($root, $plan),
                $actions, $resolved['identity']['target_parameters']);
        }
        $resolved['status'] = $this->moduleCompatibilityBlocked($resolved['identity']['plugin_target'] ?? null)
            ? 'blocked'
            : 'ready';
        $resolved['summary'] = $this->summary($actions);
        $resolved['impact'] = $this->withModuleCompatibilityImpact(
            $this->impact($actions, $resolved['identity']),
            $resolved['identity']['plugin_target'] ?? null,
        );
        $resolved['resolution'] = [
            'from_candidate' => $plan['candidate'],
            'from_plan_sha256' => $actualPlanSha256,
            'preserve_paths' => $preservePaths,
            'replace_paths' => $replacePaths,
        ];
        $digest = hash('sha256', self::canonicalJson([$resolved['identity'], $resolved['actions']]));
        $resolved['candidate'] = 'scaffold-' . substr($digest, 0, 24);
        $resolved['plan_sha256'] = 'sha256:' . $digest;
        return $resolved;
    }

    private function summary(array $actions): array
    {
        $summary = ['total' => count($actions), 'automatic' => 0, 'preserved' => 0, 'conflicts' => 0];
        foreach ($actions as $action) {
            $action['conflict'] ? $summary['conflicts']++ : (in_array($action['action'], ['create','delete','replace','regenerate','rename'], true) ? $summary['automatic']++ : $summary['preserved']++);
        }
        return $summary;
    }

    private function impact(array $actions, array $identity): array
    {
        $changes = [];
        $preserved = [];
        $conflicts = [];
        foreach ($actions as $action) {
            $item = ['path' => $action['path'], 'action' => $action['action'], 'reason' => $action['reason']];
            if (isset($action['rename_from'])) {
                $item['from'] = $action['rename_from'];
            }
            if (isset($action['resolution_options'])) {
                $item['resolution_options'] = $action['resolution_options'];
            }
            if ($action['conflict']) {
                $conflicts[] = $item;
            } elseif (in_array($action['action'], ['create', 'delete', 'replace', 'regenerate', 'rename', 'rename-preserve'], true)) {
                $changes[] = $item;
            } else {
                $preserved[] = $item;
            }
        }
        $impact = [
            'message' => $conflicts === []
                ? sprintf('%d managed files will change; %d files will be preserved. Review the plan before apply.', count($changes), count($preserved))
                : sprintf('No files will be changed until %d conflicts are resolved.', count($conflicts)),
            'will_change' => $changes,
            'will_preserve' => $preserved,
            'must_resolve' => $conflicts,
            'ownership_notice' => 'App-owned files, third-party Modules and secrets are outside the automatic write set.',
        ];
        // Older frozen plans keep their original impact contract.
        $config = $identity['application_config'] ?? null;
        if ($config === null) {
            return $impact;
        }
        if ($config[self::OLD_CONFIG]['present']) {
            $impact['application_config'] = [
                'from' => self::OLD_CONFIG, 'to' => self::LOCAL_CONFIG,
                'action' => $config[self::LOCAL_CONFIG]['present'] ? 'deduplicate' : 'move',
            ];
            $impact['ownership_notice'] = 'The application PHP override moves with recovery. Other app-owned files, third-party Modules and secrets are preserved.';
        }
        $reviewed = array_filter($preserved, static fn(array $item): bool => $item['reason'] === 'conflict_preserve_confirmed');
        $affected = array_column([...$conflicts, ...$changes, ...$reviewed], 'path');
        $apiOutputs = array_intersect([
            'server/generated/api-catalog.json', 'server/generated/openapi.json', 'web/src/generated/openapi.d.ts',
        ], $affected);
        if (in_array('release-versions.json', $affected, true) && !in_array('server/generated/api-catalog.json', $apiOutputs, true)) {
            $apiOutputs[] = 'server/generated/api-catalog.json';
        }
        if ($apiOutputs !== []) {
            $impact['api_contracts'] = [
                'paths' => array_values($apiOutputs),
                'guidance' => 'Review application API contributions together. Preserve application outputs when resolving conflicts, then regenerate once after module adoption.',
                'generate' => 'php scripts/generate-api-contracts.php',
                'check' => 'php scripts/generate-api-contracts.php --check',
            ];
        }
        if (array_intersect(['server/docker/compose.yaml', 'server/docker/conf/nginx.conf',
            'server/docker/conf/nginx.trusted-https-proxies.conf'], $affected)) {
            $impact['nginx'] = 'For Docker deployments reconcile the registered Compose mounts, run nginx -t and verify container health and HTTPS redirects.';
        }
        return $impact;
    }

    /** @return array{APPLICATION_VERSION:string,PACKAGE_IDENTITY:string,PRODUCT_NAME:string,SLUG:string} */
    private function parameters(array $application, string $applicationVersion): array
    {
        return [
            'APPLICATION_VERSION' => $applicationVersion,
            'PACKAGE_IDENTITY' => (string) $application['application']['package_identity'],
            'PRODUCT_NAME' => (string) $application['application']['name'],
            'SLUG' => (string) $application['application']['slug'],
        ];
    }

    /**
     * Read the live application release authority without requiring installed
     * Composer dependencies and bind it to the currently adopted scaffold.
     *
     * @return array{0:array<string,int|string|null>,1:string}
     */
    private function versionContract(string $root, array $application): array
    {
        $path = ScaffoldPathGuard::projectPath($root, 'release-versions.json');
        if (!is_file($path) || is_link($path)) {
            throw new RuntimeException('SCAFFOLD_VERSION_CONTRACT_INVALID');
        }
        $raw = file_get_contents($path);
        $document = $this->normalizeVersionContractDocument(
            is_string($raw) ? $raw : '',
            'SCAFFOLD_VERSION_CONTRACT_INVALID',
        );
        if ($document['schema_version'] === 3) {
            $this->assertV3ArchiveDigests($root, $document['core_web']);
        }
        if ($document['scaffold_template'] !== ($application['template']['version'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_VERSION_CONTRACT_IDENTITY_MISMATCH');
        }
        return [$document, 'sha256:' . hash('sha256', (string) $raw)];
    }

    /** Compare the known version contract semantically while all other managed files remain byte-exact. */
    private function renderedContentMatches(
        string $root,
        string $path,
        array $current,
        string $expected,
    ): bool {
        if (($current['present'] ?? false) !== true) {
            return false;
        }
        if ($path !== 'release-versions.json') {
            return hash_equals(hash('sha256', $expected), (string) $current['sha256']);
        }
        $actual = file_get_contents(ScaffoldPathGuard::projectPath($root, $path));
        return is_string($actual)
            && hash_equals(hash('sha256', $actual), (string) $current['sha256'])
            && $this->normalizeVersionContractDocument($actual, 'SCAFFOLD_VERSION_CONTRACT_INVALID')
                === $this->normalizeVersionContractDocument($expected, 'SCAFFOLD_VERSION_CONTRACT_TARGET_INVALID');
    }

    /** Parse the supported historical/current fields and return their stable semantic order. */
    private function normalizeVersionContractDocument(string $raw, string $error): array
    {
        try {
            $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException($error, 0, $exception);
        }
        $keys = is_array($document) ? array_keys($document) : [];
        $v3 = is_array($document)
            && ($document['schema_version'] ?? null) === 3
            && ($document['protocol'] ?? null) === 'peanut.release-versions.v3';
        $v2 = is_array($document)
            && ($document['schema_version'] ?? null) === 2
            && ($document['protocol'] ?? null) === 'peanut.release-versions.v2';
        $expectedKeys = $v3
            ? self::VERSION_CONTRACT_V3_KEYS
            : ($v2 ? self::VERSION_CONTRACT_V2_KEYS : self::VERSION_CONTRACT_V1_KEYS);
        if (!is_array($document) || count($keys) !== count($expectedKeys)
            || array_diff($keys, $expectedKeys) !== [] || array_diff($expectedKeys, $keys) !== []
            || (!$v2 && !$v3 && (($document['schema_version'] ?? null) !== 1
                || ($document['protocol'] ?? null) !== 'peanut.release-versions.v1'))) {
            throw new RuntimeException($error);
        }
        $normalized = [];
        foreach ($expectedKeys as $key) {
            $value = $document[$key];
            if ($key === 'instance_version' && $value === null) {
                $normalized[$key] = null;
                continue;
            }
            if ($v3 && in_array($key, ['core_php', 'core_web'], true)) {
                $normalized[$key] = $value;
                continue;
            }
            if (!in_array($key, ['schema_version', 'protocol'], true)
                && (!is_string($value)
                    || !(($v2 || $v3) ? $this->isStrictSemanticVersion($value) : $this->isSemanticVersion($value)))) {
                throw new RuntimeException($error . ': ' . $key);
            }
            $normalized[$key] = $value;
        }
        if ($v2 && ($normalized['source_product_version'] !== $normalized['core_php']
                || $normalized['source_product_version'] !== $normalized['core_web']
                || $normalized['source_product_version'] !== $normalized['scaffold_template'])) {
            throw new RuntimeException($error . ': product-core-version-mismatch');
        }
        if ($v3) {
            if ($normalized['source_product_version'] !== $normalized['scaffold_template']) {
                throw new RuntimeException($error . ': product-template-version-mismatch');
            }
            $this->assertV3DependencyIdentity($normalized['core_php'], $normalized['core_web'], $error);
        }
        return $normalized;
    }

    /** Resolve only the customer instance sequence used by scaffold apply/verify plans. */
    private function instanceVersion(array $versionContract): string
    {
        $version = $versionContract['schema_version'] >= 2
            ? ($versionContract['instance_version'] ?? null)
            : ($versionContract['product_release'] ?? null);
        if (!is_string($version)
            || !($versionContract['schema_version'] >= 2
                ? $this->isStrictSemanticVersion($version)
                : $this->isSemanticVersion($version))) {
            throw new RuntimeException('SCAFFOLD_INSTANCE_VERSION_INVALID');
        }
        return $version;
    }

    /** Accept the SemVer surface already supported by scaffold application identities. */
    private function isSemanticVersion(string $version): bool
    {
        return preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:[-+][0-9A-Za-z.-]+)?$/D', $version) === 1;
    }

    private function isStrictSemanticVersion(string $version): bool
    {
        return preg_match(self::STRICT_SEMVER, $version) === 1;
    }

    private function assertV3DependencyIdentity(mixed $php, mixed $web, string $error): void
    {
        ReleaseDependencyIdentity::validate($php, $web, $error . ': core_php', $error . ': core_web');
    }

    private function assertV3ArchiveDigests(string $root, array $web): void
    {
        ReleaseDependencyIdentity::verifyArchives($root, $web, 'SCAFFOLD_VERSION_CONTRACT_CORE_WEB_ARCHIVE_INVALID');
    }

    private function releaseIdentity(ScaffoldManifest $manifest): array
    {
        return $manifest->release() + ['manifest_sha256' => $manifest->digest()];
    }
    private function assertManifestDigest(ScaffoldManifest $manifest, string $digest): void
    {
        if (!hash_equals($digest, $manifest->digest())) {
            throw new RuntimeException('SCAFFOLD_MANIFEST_CHECKSUM_DRIFT');
        }
    }

    private function applicationManifest(string $root, bool $mergeProtectedInstallationSources = true, bool $checkProtectedBytes = true): array
    {
        $path = ScaffoldPathGuard::projectPath($root, '.peanut/application-manifest.json');
        if (!is_file($path) || is_link($path)) {
            throw new RuntimeException('SCAFFOLD_APPLICATION_MANIFEST_MISSING');
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : null;
        if (!is_array($data) || !is_array($data['application'] ?? null) || !is_array($data['files'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_APPLICATION_MANIFEST_INVALID');
        }
        $protocol = $data['protocol'] ?? null;
        if (($data['schema_version'] ?? null) !== 2 || $protocol !== 'peanut.application-scaffold.v2') {
            throw new RuntimeException('SCAFFOLD_APPLICATION_MANIFEST_INVALID');
        }
        $version = $data['application']['version'] ?? null;
        if (preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:[-+][0-9A-Za-z.-]+)?$/D', (string) $version) !== 1) {
            throw new RuntimeException('SCAFFOLD_APPLICATION_VERSION_INVALID');
        }
        if ($mergeProtectedInstallationSources) {
            $data = $this->mergeProtectedInstallationSources($root, $data, $checkProtectedBytes);
            $this->installationSnapshot($data);
        }
        return [$data, 'sha256:' . hash('sha256', (string) $raw)];
    }

    /** Reconcile only the known retained-source duplicate produced by older native applies. */
    private function mergeProtectedInstallationSources(string $root, array $application, bool $checkProtectedBytes): array
    {
        $snapshot = $application['installation_migrations'] ?? [];
        if (!is_array($snapshot)) { throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID'); }
        $rowsByPath = [];
        foreach ($application['files'] as $index => $file) {
            if (is_array($file) && is_string($file['path'] ?? null)) {
                $rowsByPath[$file['path']][] = [$index, $file];
            }
        }
        $remove = [];
        foreach ($snapshot as $path => $digest) {
            $rows = $rowsByPath[$path] ?? [];
            $owned = array_values(array_filter($rows, static fn(array $row): bool =>
                ($row[1]['classification'] ?? null) === 'app-owned'));
            if ($owned === []) { continue; }
            if (count($owned) !== 1) { throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID'); }
            [$ownedIndex, $source] = $owned[0];
            if (($source['owner'] ?? null) !== 'application' || ($source['source'] ?? null) !== $path
                || !is_string($source['sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $source['sha256']) !== 1) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
            }
            if ($checkProtectedBytes) {
                $current = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $path), $path);
                if (!$current['present'] || $current['sha256'] !== $source['sha256'] || $current['mode'] !== ($source['mode'] ?? null)) {
                    throw new RuntimeException('SCAFFOLD_INSTALLATION_SOURCE_CHANGED: ' . $path);
                }
            }
            if (count($rows) > 1) {
                if (count($rows) !== 2) { throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID'); }
                $managed = $rows[0][0] === $ownedIndex ? $rows[1] : $rows[0];
                $record = $managed[1];
                if (!in_array($record['classification'] ?? null, ['managed', 'generated-managed'], true)
                    || ($record['owner'] ?? null) !== 'scaffold' || ($record['source'] ?? null) !== $path
                    || ($record['sha256'] ?? null) !== $source['sha256'] || ($record['mode'] ?? null) !== $source['mode']
                    || !in_array($digest, [$source['sha256'], $record['baseline_sha256'] ?? null], true)
                    || ($record['baseline_path'] ?? null) !== '.peanut/scaffold-baseline/'
                        . ($application['template']['version'] ?? '') . '/files/' . $path) {
                    throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
                }
                $remove[$managed[0]] = true;
                $snapshot[$path] = $source['sha256'];
            } elseif ($source['sha256'] !== $digest) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
            }
        }
        if ($remove !== []) {
            $application['files'] = array_values(array_filter($application['files'], static fn(array $file, int $index): bool => !isset($remove[$index]), ARRAY_FILTER_USE_BOTH));
            $managed = array_values(array_filter($application['files'], static fn(array $file): bool =>
                in_array($file['classification'] ?? null, ['managed', 'generated-managed'], true)));
            $application['digests']['managed_tree_sha256'] = $this->manifestTreeDigest($managed);
        }
        ksort($snapshot, SORT_STRING);
        $application['installation_migrations'] = $snapshot;
        return $application;
    }

    /** Retained app-owned sources keep their identity when the target template snapshot is merged. */
    private function mergeInstallationSnapshot(array $target, array $application): array
    {
        $files = array_column($application['files'], null, 'path');
        foreach ($application['installation_migrations'] ?? [] as $path => $digest) {
            if (($files[$path]['classification'] ?? null) === 'app-owned') {
                $target[$path] = $digest;
            }
        }
        ksort($target, SORT_STRING);
        return $target;
    }

    /** Installation source bytes, never evidence that a database migration ran. */
    private function installationSnapshot(array $application): array
    {
        $snapshot = array_key_exists('installation_migrations', $application) ? $application['installation_migrations'] : [];
        if (!is_array($snapshot)) { throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID'); }
        $files = array_column($application['files'], null, 'path');
        foreach ($snapshot as $path => $digest) {
            if (!is_string($path) || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1
                || preg_match('#^server/database/(?:installation|migrations|schema|seeds)/#D', ScaffoldManifest::path($path)) !== 1
                || !isset($files[$path])) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
            }
            $file = $files[$path];
            if (in_array($file['classification'] ?? null, ['managed', 'generated-managed'], true)) {
                if (($file['baseline_sha256'] ?? null) !== $digest) {
                    throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
                }
            } elseif (($file['classification'] ?? null) !== 'app-owned' || ($file['sha256'] ?? null) !== $digest
                || ($file['owner'] ?? null) !== 'application' || ($file['source'] ?? null) !== $path) {
                throw new RuntimeException('SCAFFOLD_INSTALLATION_SNAPSHOT_INVALID');
            }
        }
        return $snapshot;
    }

    /** Include unregistered overrides left by older templates in the frozen plan. */
    private function configState(string $root): array
    {
        $state = [];
        foreach ([self::OLD_CONFIG, self::LOCAL_CONFIG] as $path) {
            $state[$path] = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $path), $path);
        }
        return $state;
    }

    private function configPlan(string $root, array $application, ScaffoldManifest $to): array
    {
        $state = $this->configState($root);
        $entries = array_column($application['files'], null, 'path');
        foreach (array_keys($state) as $path) {
            if (isset($to->files()[$path]) || (isset($entries[$path]) && $entries[$path]['classification'] !== 'app-owned')) {
                throw new RuntimeException('SCAFFOLD_CONFIG_OWNERSHIP_CONFLICT: ' . $path);
            }
        }
        $old = $state[self::OLD_CONFIG];
        $new = $state[self::LOCAL_CONFIG];
        if ($old['present'] && $new['present'] && $new !== $old) {
            throw new RuntimeException('SCAFFOLD_CONFIG_CONFLICT: ' . self::OLD_CONFIG . ' / ' . self::LOCAL_CONFIG);
        }
        // Never execute application PHP during planning. Identical copies need only one parse.
        if ($old['present'] || $new['present']) {
            $path = $old['present'] ? self::OLD_CONFIG : self::LOCAL_CONFIG;
            $source = file_get_contents($root . '/' . $path);
            if ($source === false) {
                throw new RuntimeException('SCAFFOLD_CONFIG_UNREADABLE: ' . $path);
            }
            try {
                $tokens = token_get_all($source, TOKEN_PARSE);
            } catch (\ParseError $error) {
                throw new RuntimeException('SCAFFOLD_CONFIG_SYNTAX: ' . $path, 0, $error);
            }
            if (!$old['present']) {
                return $state;
            }
            foreach ($tokens as $token) {
                if (is_array($token) && in_array($token[0], [T_DIR, T_FILE, T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE], true)) {
                    throw new RuntimeException('SCAFFOLD_CONFIG_RELOCATION_REVIEW: ' . self::OLD_CONFIG);
                }
            }
        }
        return $state;
    }

    private function assertConfigFresh(string $root, array $plan): void
    {
        $before = $plan['identity']['application_config'] ?? null;
        if ($before !== null && $this->configState($root) !== $before) {
            throw new RuntimeException('SCAFFOLD_CONFIG_CHANGED');
        }
    }

    private function assertConfigRecovery(string $root, array $plan): void
    {
        $config = $plan['identity']['application_config'] ?? null;
        if (!empty($config[self::OLD_CONFIG]['present'])) {
            foreach ($this->configState($root) as $path => $state) {
                if ($state['present'] && $state !== $config[self::OLD_CONFIG]) {
                    throw new RuntimeException('SCAFFOLD_RECOVERY_CONFIG_EDITED: ' . $path);
                }
            }
        }
    }

    private function migrateConfig(string $root, array $plan): void
    {
        $this->assertConfigFresh($root, $plan);
        $before = $plan['identity']['application_config'] ?? null;
        if (empty($before[self::OLD_CONFIG]['present'])) {
            return;
        }
        $source = $root . '/' . self::OLD_CONFIG;
        if ($before[self::LOCAL_CONFIG]['present']) {
            if (!unlink($source)) {
                throw new RuntimeException('SCAFFOLD_CONFIG_REMOVE_FAILED');
            }
        } elseif (!rename($source, $root . '/' . self::LOCAL_CONFIG)) {
            throw new RuntimeException('SCAFFOLD_CONFIG_MOVE_FAILED');
        }
    }

    private function actionState(string $root, array $actions): array
    {
        $files = [];
        foreach ($actions as $action) {
            $files[$action['path']] = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $action['path']), $action['path']);
            if (isset($action['rename_from'])) {
                $source = (string) $action['rename_from'];
                $files[$source] = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $source), $source);
            }
        }
        ksort($files, SORT_STRING);
        return ['files' => $files, 'digest' => 'sha256:' . hash('sha256', self::canonicalJson($files))];
    }

    private function ownershipState(string $root, array $application, string $classification): array
    {
        $files = [];
        foreach ($application['files'] as $file) {
            if (($file['classification'] ?? null) === $classification) {
                $files[$file['path']] = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $file['path']), $file['path']);
            }
        }
        ksort($files, SORT_STRING);
        return ['files' => $files, 'digest' => 'sha256:' . hash('sha256', self::canonicalJson($files))];
    }

    private function loadPlan(string $root, string $path, bool $validateTarget = true): array
    {
        $resolved = ScaffoldPathGuard::existingFileWithin($root, $path, 'SCAFFOLD_PLAN_PATH_INVALID');
        $data = json_decode((string) file_get_contents($resolved), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['protocol'] ?? null) !== 'peanut.scaffold-upgrade-plan.v2' || preg_match('/^scaffold-[a-f0-9]{24}$/D', (string) ($data['candidate'] ?? '')) !== 1) {
            throw new RuntimeException('SCAFFOLD_PLAN_INVALID');
        }
        if (array_key_exists('execution_id', $data)) {
            self::validateExecutionId($data['execution_id']);
            if ($resolved !== ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/plans/' . $data['candidate'] . '-' . $data['execution_id'] . '.json')) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_PLAN_MISMATCH');
            }
        }
        $digest = hash('sha256', self::canonicalJson([$data['identity'] ?? null,$data['actions'] ?? null]));
        $expected = 'scaffold-' . substr($digest, 0, 24);
        if (!hash_equals($expected, $data['candidate'])
            || (isset($data['plan_sha256']) && !hash_equals('sha256:' . $digest, (string) $data['plan_sha256']))) {
            throw new RuntimeException('SCAFFOLD_PLAN_CHECKSUM_DRIFT');
        }
        if (!is_array($data['app_owned_pre_state'] ?? null)
            || !hash_equals($data['identity']['app_owned_pre_sha256'],
                'sha256:' . hash('sha256', self::canonicalJson($data['app_owned_pre_state'])))) {
            throw new RuntimeException('SCAFFOLD_PLAN_CHECKSUM_DRIFT');
        }
        $developmentKeys = [isset($data['identity']['source_selection']['source_checkout'])
            || (($data['identity']['source_selection']['source_identity']['kind'] ?? null) === 'local'),
            isset($data['identity']['development_source']), isset($data['identity']['source_relation'])];
        if (in_array(true, $developmentKeys, true)) {
            if (in_array(false, $developmentKeys, true)) { throw new RuntimeException('SCAFFOLD_DEVELOPMENT_PLAN_BINDING_CHANGED'); }
            if ($validateTarget) { $this->planTarget($root, $data); }
        }
        $expectedStatus = count(array_filter($data['actions'], static fn(array $action): bool => ($action['conflict'] ?? null) === true)) === 0
            && !$this->moduleCompatibilityBlocked($data['identity']['plugin_target'] ?? null)
            ? 'ready'
            : 'blocked';
        if (($data['status'] ?? null) !== $expectedStatus) {
            throw new RuntimeException('SCAFFOLD_PLAN_STATUS_DRIFT');
        }
        $expectedImpact = $this->withModuleCompatibilityImpact(
            $this->impact($data['actions'], $data['identity']),
            $data['identity']['plugin_target'] ?? null,
        );
        if (($data['impact'] ?? null) !== $expectedImpact) {
            throw new RuntimeException('SCAFFOLD_PLAN_IMPACT_DRIFT');
        }
        return $data;
    }

    private function assertActionFresh(string $root, array $action): void
    {
        $actual = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $action['path']), $action['path']);
        if ($actual !== $action['current']) {
            throw new RuntimeException('SCAFFOLD_PLAN_PROJECT_CHANGED: ' . $action['path']);
        }
        if (isset($action['rename_from'])) {
            $source = (string) $action['rename_from'];
            $actualSource = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $source), $source);
            if ($actualSource !== ($action['rename_from_current'] ?? null)) {
                throw new RuntimeException('SCAFFOLD_PLAN_PROJECT_CHANGED: ' . $source);
            }
        }
    }

    /** Reject any manifest, version authority, managed, app-owned, or release drift since preflight. */
    private function assertPlanFresh(string $root, array $plan): void
    {
        [$application, $manifestDigest] = $this->applicationManifest($root, checkProtectedBytes: !isset($plan['identity']['installation_adopter']));
        if (!hash_equals($plan['identity']['application_manifest_sha256'], $manifestDigest)) {
            throw new RuntimeException('SCAFFOLD_PLAN_APPLICATION_LOCK_CHANGED');
        }
        $this->assertModuleProjection($root, $plan);
        [$versionContract, $versionContractDigest] = $this->versionContract($root, $application);
        if ($versionContract !== ($plan['identity']['version_contract'] ?? null)
            || $versionContractDigest !== ($plan['identity']['version_contract_sha256'] ?? null)
        ) {
            throw new RuntimeException('SCAFFOLD_PLAN_VERSION_CONTRACT_CHANGED');
        }
        $managed = $this->actionState($root, $plan['actions']);
        if (!hash_equals($plan['identity']['managed_pre_sha256'], $managed['digest'])) {
            throw new RuntimeException('SCAFFOLD_PLAN_PROJECT_CHANGED');
        }
        $app = $this->ownershipState($root, $application, 'app-owned');
        if (!hash_equals($plan['identity']['app_owned_pre_sha256'], $app['digest'])) {
            throw new RuntimeException('SCAFFOLD_PLAN_PROJECT_CHANGED');
        }
        $this->assertConfigFresh($root, $plan);
        $this->assertManifestDigest(ScaffoldManifest::load($plan['manifest_paths']['from'], true), $plan['identity']['from']['manifest_sha256']);
        $this->assertManifestDigest(ScaffoldManifest::load($plan['manifest_paths']['to']), $plan['identity']['to']['manifest_sha256']);
    }

    /**
     * Revalidate the complete committed target before an idempotent apply/verify returns success.
     *
     * @return array{0:array<string,mixed>,1:array{digest:string,files:array<string,mixed>}}
     */
    private function assertAppliedState(string $root, array $plan): array
    {
        $result = $this->assertAppliedFiles($root, $plan);
        $this->assertModuleProjection($root, $plan, true);
        return $result;
    }

    /** Verify managed afterimages and application ownership against the applied plan. */
    private function assertAppliedFiles(string $root, array $plan): array
    {
        $retained = $this->retainedUpstreamDeletions($root, $plan);
        [$application] = $this->applicationManifest($root);
        $to = $this->planTarget($root, $plan);
        $this->assertManifestDigest($to, $plan['identity']['to']['manifest_sha256']);
        if (($application['template']['version'] ?? null) !== $to->version()
            || ScaffoldSourceIdentity::from($application['template'] ?? []) !== $to->sourceIdentity()
            || ($application['application']['version'] ?? null) !== $plan['identity']['application_version']
            || ($application['generation_source'] ?? null) !== ($plan['identity']['target_generation_source'] ?? null)
            || (isset($plan['identity']['target_template_package'])
                && ($application['template_package'] ?? null) !== $plan['identity']['target_template_package'])
            || (isset($plan['identity']['target_installation_migrations'])
                && ($application['installation_migrations'] ?? null) !== $plan['identity']['target_installation_migrations'])
            || ($application['edition'] ?? null) !== ($plan['identity']['edition'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_VERIFY_APPLICATION_IDENTITY_MISMATCH');
        }
        foreach ($plan['actions'] as $action) {
            if (!empty($action['installation_source_adoption']) && $action['target_sha256'] === null
                && $action['reason'] !== 'installation_preserve_confirmed'
                && ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $action['path']), $action['path'])['present']) {
                throw new RuntimeException('SCAFFOLD_VERIFY_REMOVED_SOURCE_PRESENT: ' . $action['path']);
            }
        }
        $actualAppOwned = $this->ownershipState(
            $root,
            ['files' => array_values(array_filter(
                $application['files'],
                static fn(array $file): bool => $file['classification'] === 'app-owned',
            ))],
            'app-owned',
        );
        $originalAppOwned = $actualAppOwned['files'];
        foreach ($retained as $path => $_) {
            $entry = array_values(array_filter($application['files'], static fn(array $file): bool => $file['path'] === $path));
            if (count($entry) !== 1 || ($entry[0]['classification'] ?? null) !== 'app-owned'
                || ($entry[0]['owner'] ?? null) !== 'application' || ($entry[0]['source'] ?? null) !== $path
                || ($entry[0]['sha256'] ?? null) !== ($actualAppOwned['files'][$path]['sha256'] ?? null)
                || ($entry[0]['mode'] ?? null) !== ($actualAppOwned['files'][$path]['mode'] ?? null)
                || array_intersect(['baseline_path', 'baseline_sha256', 'baseline_mode'], array_keys($entry[0])) !== []) {
                throw new RuntimeException('SCAFFOLD_VERIFY_RETAINED_OWNERSHIP_MISMATCH: ' . $path);
            }
            if (!array_key_exists($path, $plan['app_owned_pre_state'])) {
                unset($originalAppOwned[$path]);
            }
        }
        $expectedAppOwned = $plan['app_owned_pre_state'];
        foreach ($this->adoptedApplicationPaths($plan) as $path => $_) {
            unset($expectedAppOwned[$path]);
        }
        $config = $plan['identity']['application_config'] ?? null;
        if ($config !== null) {
            unset($expectedAppOwned[self::OLD_CONFIG], $expectedAppOwned[self::LOCAL_CONFIG]);
            $expected = $config[self::OLD_CONFIG]['present'] ? $config[self::OLD_CONFIG] : $config[self::LOCAL_CONFIG];
            $current = $this->configState($root);
            if ($current[self::OLD_CONFIG]['present'] || $current[self::LOCAL_CONFIG] !== $expected) {
                throw new RuntimeException('SCAFFOLD_VERIFY_CONFIG_CHANGED');
            }
            if ($expected['present']) {
                $expectedAppOwned[self::LOCAL_CONFIG] = $expected;
                ksort($expectedAppOwned, SORT_STRING);
            }
        }
        if ($originalAppOwned !== $expectedAppOwned) {
            throw new RuntimeException('SCAFFOLD_VERIFY_APP_OWNED_CHANGED');
        }
        $baselineRoot = '.peanut/scaffold-baseline/' . $to->version() . '/files';
        if (($application['ownership']['baseline_root'] ?? null) !== $baselineRoot) {
            throw new RuntimeException('SCAFFOLD_VERIFY_BASELINE_ROOT_MISMATCH');
        }
        $expectedBaselines = array_column($plan['actions'], 'target_sha256', 'path');
        foreach ($application['files'] as $file) {
            if (!in_array($file['classification'], ['managed', 'generated-managed'], true)) {
                continue;
            }
            $path = ScaffoldPathGuard::projectPath($root, $file['path']);
            if (!is_file($path) || is_link($path)
                || !hash_equals((string) $file['sha256'], (string) hash_file('sha256', $path))
                || ((fileperms($path) & 0777) !== ($file['mode'] ?? 0644))) {
                throw new RuntimeException('SCAFFOLD_VERIFY_MANAGED_MISMATCH: ' . $file['path']);
            }
            $baseline = $baselineRoot . '/' . $file['path'];
            $digest = $expectedBaselines[$file['path']] ?? null;
            if (($file['baseline_path'] ?? null) !== $baseline
                || !is_string($digest) || ($file['baseline_sha256'] ?? null) !== $digest
                || ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $baseline), $baseline)
                    !== ['present' => true, 'sha256' => $digest, 'mode' => 0644]) {
                throw new RuntimeException('SCAFFOLD_VERIFY_BASELINE_MISMATCH: ' . $file['path']);
            }
        }
        return [$application, $actualAppOwned];
    }

    /** Rebuild the plan from its immutable manifests so edited actions cannot claim another ownership class or path. */
    private function assertPlanRebound(string $root, array $plan): ScaffoldManifest
    {
        $to = null;
        $expected = $this->previewSource(
            $root,
            (string) $plan['manifest_paths']['from'],
            (string) $plan['manifest_paths']['to'],
            $plan['identity']['source_selection'] ?? null,
            $to,
            $plan['identity']['installation_adopter'] ?? null,
        );
        if (isset($plan['resolution'])) {
            $resolution = $plan['resolution'];
            if (!is_array($resolution)
                || !hash_equals((string) ($resolution['from_candidate'] ?? ''), (string) $expected['candidate'])
                || !hash_equals((string) ($resolution['from_plan_sha256'] ?? ''), (string) $expected['plan_sha256'])
                || !is_array($resolution['preserve_paths'] ?? null)
                || !is_array($resolution['replace_paths'] ?? null)) {
                throw new RuntimeException('SCAFFOLD_PLAN_MANIFEST_REBIND_FAILED');
            }
            $expected = $this->resolveConflicts(
                $root,
                $to,
                $expected,
                (string) $expected['plan_sha256'],
                $resolution['preserve_paths'],
                $resolution['replace_paths'],
            );
        }
        if (!hash_equals((string) $expected['candidate'], (string) $plan['candidate'])
            || !hash_equals((string) $expected['plan_sha256'], (string) ($plan['plan_sha256'] ?? ''))) {
            throw new RuntimeException('SCAFFOLD_PLAN_MANIFEST_REBIND_FAILED');
        }
        return $to;
    }

    private function ledger(string $root): ScaffoldUpgradeLedger
    {
        return new ScaffoldUpgradeLedger(ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/ledger.ndjson'));
    }
    private function hasEvent(ScaffoldUpgradeLedger $ledger, string $candidate, string $operation, string $status): bool
    {
        foreach ($ledger->entries($candidate) as $entry) {
            if (($entry['operation'] ?? null) === $operation && ($entry['status'] ?? null) === $status) {
                return true;
            }
        } return false;
    }
    private function candidateState(ScaffoldUpgradeLedger $ledger, string $candidate): ?string
    {
        $entries = $ledger->entries($candidate);
        return $entries === [] ? null : (string) ($entries[array_key_last($entries)]['status'] ?? '');
    }

    private static function validateExecutionId(mixed $id): void
    {
        if (!is_string($id) || preg_match('/^exec_[a-f0-9]{32}$/D', $id) !== 1) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_ID_INVALID');
        }
    }

    private function executionPlanDigest(array $plan): string
    {
        return 'sha256:' . hash('sha256', self::canonicalJson($plan));
    }

    /** This explicit batch protocol is for clean, independent development worktrees. */
    private function developmentHead(string $root, bool $clean, ?array $recoveryPaths = null): string
    {
        $gitDir = $root . '/.git';
        if (!is_dir($gitDir) || is_link($gitDir) || realpath($gitDir) !== $gitDir
            || !is_dir($gitDir . '/objects') || realpath($gitDir . '/objects') !== $gitDir . '/objects'
            || !is_file($gitDir . '/config') || is_link($gitDir . '/config')) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
        }
        foreach (['commondir', 'objects/info/alternates', 'objects/info/http-alternates', 'shallow',
            'MERGE_HEAD', 'CHERRY_PICK_HEAD', 'REVERT_HEAD', 'REBASE_HEAD', 'rebase-merge',
            'rebase-apply', 'sequencer', 'BISECT_LOG', 'index.lock'] as $relative) {
            if (file_exists($gitDir . '/' . $relative) || is_link($gitDir . '/' . $relative)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
        }
        $binary = null;
        foreach (['/usr/bin/git', '/usr/local/bin/git', '/opt/homebrew/bin/git'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                $binary = $candidate;
                break;
            }
        }
        if ($binary === null) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
        }
        $git = static function (array $args) use ($root, $gitDir, $binary): string {
            $pipes = [];
            $env = ['PATH' => '/usr/bin:/bin:/usr/sbin:/sbin', 'LC_ALL' => 'C', 'GIT_CONFIG_NOSYSTEM' => '1',
                'GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_SYSTEM' => '/dev/null',
                'GIT_NO_REPLACE_OBJECTS' => '1', 'GIT_OPTIONAL_LOCKS' => '0', 'GIT_ATTR_NOSYSTEM' => '1',
                'GIT_TERMINAL_PROMPT' => '0', 'GIT_NO_LAZY_FETCH' => '1', 'GIT_ALLOW_PROTOCOL' => ''];
            $process = proc_open(array_merge([$binary, '--no-optional-locks', '--git-dir=' . $gitDir, '--work-tree=' . $root,
                '-c', 'core.fsmonitor=false', '-c', 'core.hooksPath=/dev/null', '-c', 'core.untrackedCache=false',
                '-c', 'core.attributesFile=/dev/null', '-c', 'core.excludesFile=/dev/null'], $args),
                [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
            if (!is_resource($process)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
            // Managed baselines can make clean Git index listings exceed 1 MiB.
            // Match the Runner's bounded index probe; all other commands keep their existing limit.
            $limit = ($args[0] ?? null) === 'ls-files' ? 16 * 1024 * 1024 : 1048576;
            $output = stream_get_contents($pipes[1], $limit + 1);
            fclose($pipes[1]);
            if (proc_close($process) !== 0 || !is_string($output) || strlen($output) > $limit) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
            return $output;
        };
        // Match the Runner's conservative maintenance Git qualification.
        // Inspect names only before any command that can use a configured filter.
        $safeCore = ['repositoryformatversion', 'filemode', 'bare', 'logallrefupdates', 'ignorecase',
            'precomposeunicode', 'autocrlf', 'eol', 'safecrlf', 'symlinks'];
        $configNames = $git(['config', '--local', '--no-includes', '--name-only', '--null', '--list']);
        $worktreeConfig = $gitDir . '/config.worktree';
        if (file_exists($worktreeConfig) || is_link($worktreeConfig)) {
            if (!is_file($worktreeConfig) || is_link($worktreeConfig)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
            $configNames .= $git(['config', '--worktree', '--no-includes', '--name-only', '--null', '--list']);
        }
        foreach (explode("\0", $configNames) as $name) {
            if ($name !== '' && !(str_starts_with($name, 'core.') && in_array(substr($name, 5), $safeCore, true))
                && $name !== 'extensions.worktreeconfig'
                && preg_match('/^(?:branch\..+\.(?:remote|merge|pushremote|vscode-merge-base)|remote\..+\.(?:url|pushurl|fetch)|user\.(?:name|email))$/Di', $name) !== 1) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
        }
        if (trim($git(['rev-parse', '--show-toplevel'])) !== $root || trim($git(['symbolic-ref', '--short', 'HEAD'])) !== 'dev') {
            throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
        }
        $head = trim($git(['rev-parse', 'HEAD']));
        if (preg_match('/^[a-f0-9]{40}$/D', $head) !== 1) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
        }
        foreach (explode("\0", $git(['ls-files', '--stage', '-z'])) as $entry) {
            if ($entry !== '' && preg_match('/^100(?:644|755) [a-f0-9]{40} 0\t/', $entry) !== 1) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
        }
        foreach (explode("\0", $git(['ls-files', '-v', '-z'])) as $entry) {
            if ($entry !== '' && !str_starts_with($entry, 'H ')) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_GIT_REQUIRED');
            }
        }
        if ($clean && $git(['status', '--porcelain=v1', '--untracked-files=all', '--ignore-submodules=none']) !== '') {
            throw new RuntimeException('SCAFFOLD_EXECUTION_DIRTY');
        }
        if ($recoveryPaths !== null) {
            $changes = $git(['status', '--porcelain=v1', '-z', '--no-renames', '--untracked-files=all', '--ignore-submodules=none']);
            $allowed = array_fill_keys($recoveryPaths, true);
            foreach (explode("\0", $changes) as $change) {
                if ($change === '') {
                    continue;
                }
                // Native recovery never changes the index. Require all dirty paths
                // to belong to this execution's backup, with no staged changes.
                if (strlen($change) < 4 || !in_array(substr($change, 0, 3), [' M ', ' D ', '?? '], true)
                    || !isset($allowed[substr($change, 3)])) {
                    throw new RuntimeException('SCAFFOLD_EXECUTION_RECOVERY_GIT_CHANGED');
                }
            }
        }
        return $head;
    }

    private function assertExecutionHead(string $root, array $plan, bool $clean, ?array $recoveryPaths = null): void
    {
        if ($this->developmentHead($root, $clean, $recoveryPaths) !== ($plan['execution_source_head'] ?? null)) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_HEAD_CHANGED');
        }
    }

    /** No old consumer may write through a different candidate during an admitted batch. */
    private function assertNoOtherPendingExecution(ScaffoldUpgradeLedger $ledger, array $plan): void
    {
        $latest = [];
        foreach ($ledger->all() as $row) {
            if (isset($row['execution_id'])) {
                $latest[$row['execution_id']] = $row;
            }
        }
        foreach ($latest as $id => $row) {
            if ($id !== ($plan['execution_id'] ?? null)
                && !in_array($row['status'] ?? null, ['verified', 'recovered', 'cancelled'], true)) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_UNSETTLED');
            }
        }
    }

    private function persistPlan(string $path, array $plan): void
    {
        if (file_exists($path) || is_link($path)) {
            if (is_link($path) || !is_file($path) || lstat($path)['nlink'] !== 1
                || json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) !== $plan) {
                throw new RuntimeException('SCAFFOLD_PLAN_HISTORY_COLLISION');
            }
            return;
        }
        ScaffoldUpgradeFileStore::writeJsonAtomic($path, $plan, 0600);
    }

    private function executionState(ScaffoldUpgradeLedger $ledger, array $plan, bool $historical = false): ?string
    {
        $entries = $ledger->entries($plan['candidate']);
        $id = $plan['execution_id'] ?? null;
        $attempts = array_values(array_filter($entries, static fn(array $row): bool => isset($row['execution_id'])));
        if ($id === null) {
            if ($attempts !== []) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
            }
            // A repeated content preflight must not hide the legacy execution terminal state.
            $mutations = array_values(array_filter($entries, static fn(array $row): bool => in_array($row['operation'] ?? null, ['apply','verify','recover','cancel'], true)));
            return $mutations === [] ? $this->candidateState($ledger, $plan['candidate']) : $mutations[array_key_last($mutations)]['status'];
        }
        self::validateExecutionId($id);
        if ($attempts === [] || (!$historical && ($attempts[array_key_last($attempts)]['execution_id'] ?? null) !== $id)) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
        }
        $own = array_values(array_filter($attempts, static fn(array $row): bool => $row['execution_id'] === $id));
        $first = $own[0] ?? [];
        $identity = hash('sha256', self::canonicalJson($plan['identity']));
        foreach ($own as $row) {
            if (($row['schema_version'] ?? null) !== 2 || ($row['plan_sha256'] ?? null) !== $plan['plan_sha256']
                || ($row['identity_sha256'] ?? null) !== $identity) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_HISTORY_INVALID');
            }
        }
        if (($first['operation'] ?? null) !== 'authorize' || ($first['status'] ?? null) !== 'ready'
            || ($first['execution_plan_sha256'] ?? null) !== $this->executionPlanDigest($plan)) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_PLAN_MISMATCH');
        }
        $state = 'ready';
        foreach (array_slice($own, 1) as $row) {
            $next = match (($row['operation'] ?? '') . ':' . ($row['status'] ?? '')) {
                'apply:started' => $state === 'ready' ? 'started' : null,
                'apply:applied' => $state === 'started' ? 'applied' : null,
                'apply:failed' => $state === 'started' ? 'failed' : null,
                'verify:verified' => $state === 'applied' ? 'verified' : null,
                'recover:recovered' => in_array($state, ['started','applied','failed','verified'], true) ? 'recovered' : null,
                'cancel:cancelled' => $state === 'ready' ? 'cancelled' : null,
                default => null,
            };
            if ($next === null || ($row['plan_sha256'] ?? null) !== $plan['plan_sha256']) {
                throw new RuntimeException('SCAFFOLD_EXECUTION_HISTORY_INVALID');
            }
            $state = $next;
        }
        return $state;
    }

    private function recoveryDirectory(string $root, array $plan): string
    {
        $relative = '.peanut/upgrades/backups/' . $plan['candidate'];
        if (isset($plan['execution_id'])) {
            self::validateExecutionId($plan['execution_id']);
            $relative .= '/' . $plan['execution_id'];
        }
        return ScaffoldPathGuard::projectPath($root, $relative);
    }

    private function assertRecoveredPreimage(string $root, array $plan): array
    {
        $directory = $this->recoveryDirectory($root, $plan);
        $path = ScaffoldPathGuard::existingFileWithin($directory, $directory . '/recovery.json', 'SCAFFOLD_RECOVERY_NOT_FOUND');
        $this->assertRecoveryDigest($root, $plan, $path);
        $recovery = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($recovery) || ($recovery['candidate'] ?? null) !== $plan['candidate']
            || ($recovery['execution_id'] ?? null) !== ($plan['execution_id'] ?? null) || !is_array($recovery['files'] ?? null)
            || !hash_equals((string) ($recovery['pre_tree_sha256'] ?? ''), 'sha256:' . hash('sha256', self::canonicalJson($recovery['files'])))
            || !ScaffoldUpgradeFileStore::matches($root, $recovery)) {
            throw new RuntimeException('SCAFFOLD_RECOVERY_VERIFY_FAILED');
        }
        foreach ($recovery['files'] as $relative => $state) {
            if ($state['present']) {
                ScaffoldUpgradeFileStore::baselineRecoveryBytes($directory, $relative, $state);
            }
        }
        return $recovery;
    }

    private function assertRecoveryDigest(string $root, array $plan, string $path): void
    {
        if (!isset($plan['execution_id'])) {
            return;
        }
        $rows = array_values(array_filter($this->ledger($root)->entries($plan['candidate']), static fn(array $row): bool =>
            ($row['execution_id'] ?? null) === $plan['execution_id'] && ($row['operation'] ?? null) === 'apply' && ($row['status'] ?? null) === 'started'));
        if (count($rows) !== 1 || ($rows[0]['recovery_manifest_sha256'] ?? null) !== 'sha256:' . hash_file('sha256', $path)) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_RECOVERY_DIGEST_MISMATCH');
        }
    }

    /** A batch may recover only native preimages or deterministic afterimages, never later edits. */
    private function assertExecutionRecoveryFiles(string $root, array $plan, array $recovery, string $state): void
    {
        $missing = ['present' => false, 'sha256' => null, 'mode' => null];
        $image = static fn(string $sha, int $mode): array => ['present' => true, 'sha256' => $sha, 'mode' => $mode];
        $after = [];
        foreach ($plan['actions'] as $action) {
            $relative = $action['path'];
            if (in_array($action['action'], ['create', 'replace', 'regenerate', 'rename'], true)) {
                $after[$relative] = $image($action['application_sha256'] ?? $action['target_sha256'], $action['mode']);
            } elseif ($action['action'] === 'rename-preserve') {
                $after[$relative] = ($action['rename_preserve'] ?? null) === 'source' ? $action['rename_from_current'] : $action['current'];
            } elseif ($action['action'] === 'delete') {
                $after[$relative] = $missing;
            }
            if (in_array($action['action'], ['rename', 'rename-preserve'], true)) {
                $after[$action['rename_from']] = $missing;
            }
            if (in_array($action['action'], ['create', 'replace', 'regenerate', 'rename', 'rename-preserve', 'preserve'], true)) {
                $after['.peanut/scaffold-baseline/' . $plan['identity']['to']['version'] . '/files/' . $relative] = $image($action['target_sha256'], 0644);
            }
        }
        if (!empty($plan['identity']['application_config'][self::OLD_CONFIG]['present'])) {
            $after[self::OLD_CONFIG] = $missing;
            $after[self::LOCAL_CONFIG] = $plan['identity']['application_config'][self::OLD_CONFIG];
        }
        foreach ($this->ledger($root)->entries($plan['candidate']) as $row) {
            if (($row['execution_id'] ?? null) === $plan['execution_id'] && ($row['status'] ?? null) === 'applied'
                && preg_match('/^sha256:[a-f0-9]{64}$/D', (string) ($row['application_manifest_sha256'] ?? '')) === 1) {
                $after['.peanut/application-manifest.json'] = $image(substr($row['application_manifest_sha256'], 7), 0644);
            }
        }
        foreach ($recovery['files'] as $relative => $before) {
            unset($before['backup']);
            $actual = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $relative), $relative);
            if ($actual === $before || $actual === ($after[$relative] ?? null)) {
                continue;
            }
            if ($state === 'verified' && str_starts_with($relative, '.peanut/scaffold-baseline/' . $plan['identity']['from']['version'] . '/files/')
                && $plan['identity']['from']['version'] !== $plan['identity']['to']['version'] && $actual === $missing) {
                continue;
            }
            throw new RuntimeException('SCAFFOLD_EXECUTION_RECOVERY_EDITED: ' . $relative);
        }
    }

    /** A later preflight must never conceal an earlier mutation, failure or recovery. */
    private function onlyOwnReadyHistory(string $root, array $plan): bool
    {
        $identity = hash('sha256', self::canonicalJson($plan['identity']));
        foreach ($this->ledger($root)->entries($plan['candidate']) as $event) {
            if (($event['operation'] ?? null) !== 'preflight' || ($event['status'] ?? null) !== 'ready'
                || ($event['plan_sha256'] ?? null) !== $plan['plan_sha256']
                || ($event['identity_sha256'] ?? null) !== $identity) { return false; }
        }
        return $plan['status'] === 'ready';
    }
    private function event(array $plan, string $operation, string $status, ?string $pre, ?string $post, array $extra = []): array
    {
        return ['schema_version' => 2,'candidate' => $plan['candidate'],'operation' => $operation,'status' => $status,'from' => $plan['identity']['from'],'to' => $plan['identity']['to'],'pre_sha256' => $pre,'post_sha256' => $post,
            'plan_sha256' => $plan['plan_sha256'] ?? null, 'identity_sha256' => hash('sha256', self::canonicalJson($plan['identity']))]
            + (isset($plan['execution_id']) ? ['execution_id' => $plan['execution_id']] : [])
            + (isset($plan['supersedes_execution_id']) ? ['supersedes_execution_id' => $plan['supersedes_execution_id']] : [])
            + $extra;
    }

    private function locked(string $projectRoot, callable $operation): array
    {
        $root = ScaffoldPathGuard::projectRoot($projectRoot);
        return self::sourceProductLock($root, fn() => self::sourceLock(
            $root . '/.peanut/upgrades/project.lock', fn(): array => $operation($root)));
    }

    private function createRecovery(string $root, array $plan): string
    {
        $paths = ['.peanut/application-manifest.json'];
        if (!empty($plan['identity']['application_config'][self::OLD_CONFIG]['present'])) {
            $paths[] = self::OLD_CONFIG;
            $paths[] = self::LOCAL_CONFIG;
        }
        // A retired baseline is part of the same source preimage as its application manifest.
        if ($plan['identity']['from']['version'] !== $plan['identity']['to']['version']) {
            [$application] = $this->applicationManifest($root, mergeProtectedInstallationSources: false);
            $paths = array_merge($paths, array_keys($this->ownedBaselineFiles($application, $plan['identity']['from']['version'])));
        }
        foreach ($plan['actions'] as $action) {
            if (in_array($action['action'], ['create', 'replace', 'regenerate', 'delete', 'rename', 'rename-preserve'], true)) {
                $paths[] = $action['path'];
                if (isset($action['rename_from'])) { $paths[] = $action['rename_from']; }
            }
            if (in_array($action['action'], ['create', 'replace', 'regenerate', 'rename', 'rename-preserve', 'preserve'], true)) {
                $paths[] = '.peanut/scaffold-baseline/' . $plan['identity']['to']['version'] . '/files/' . $action['path'];
            }
        }
        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);
        return $this->createRecoveryForPaths($root, $plan, $paths);
    }

    /** Only manifest-owned snapshot files are eligible, never a recursive directory deletion. */
    private function ownedBaselineFiles(array $application, string $version): array
    {
        if (($application['template']['version'] ?? null) !== $version) { return []; }
        $prefix = '.peanut/scaffold-baseline/' . $version . '/files/';
        if (isset($application['ownership']['baseline_root']) && $application['ownership']['baseline_root'] !== rtrim($prefix, '/')) { return []; }
        $files = [];
        foreach ($application['files'] as $file) {
            if (!in_array($file['classification'] ?? null, ['managed', 'generated-managed'], true)
                || !is_string($file['path'] ?? null)) { continue; }
            $path = $prefix . ScaffoldManifest::path($file['path']);
            if (($file['baseline_path'] ?? null) === $path && preg_match('/^[a-f0-9]{64}$/D', (string) ($file['baseline_sha256'] ?? '')) === 1) {
                $files[$path] = $file['baseline_sha256'];
            }
        }
        return $files;
    }

    /** Cleanup is resumable after verification; original recovery also restores any retired files. */
    private function retirePreviousBaseline(string $root, array $plan, array $application): array
    {
        $from = $plan['identity']['from']['version'];
        $to = $plan['identity']['to']['version'];
        $removed = 0;
        $retained = 0;
        if ($from === $to || ($application['last_scaffold_upgrade']['candidate'] ?? null) !== $plan['candidate']) {
            return ['status' => 'not_applicable', 'removed_files' => 0];
        }
        try {
            $directory = $this->recoveryDirectory($root, $plan);
            $manifestPath = ScaffoldPathGuard::existingFileWithin($directory, $directory . '/recovery.json', 'SCAFFOLD_RECOVERY_NOT_FOUND');
            $this->assertRecoveryDigest($root, $plan, $manifestPath);
            $recovery = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($recovery) || ($recovery['candidate'] ?? null) !== $plan['candidate'] || ($recovery['execution_id'] ?? null) !== ($plan['execution_id'] ?? null) || !is_array($recovery['files'] ?? null)
                || !hash_equals((string) ($recovery['pre_tree_sha256'] ?? ''), 'sha256:' . hash('sha256', self::canonicalJson($recovery['files'])))) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_INVALID');
            }
            $oldManifest = ScaffoldUpgradeFileStore::baselineRecoveryBytes($directory, '.peanut/application-manifest.json', $recovery['files']['.peanut/application-manifest.json'] ?? []);
            if (!hash_equals($plan['identity']['application_manifest_sha256'], 'sha256:' . hash('sha256', $oldManifest))) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_PREIMAGE_CHANGED');
            }
            $previous = $this->ownedBaselineFiles(json_decode($oldManifest, true, 512, JSON_THROW_ON_ERROR), $from);
            if ($previous === []) { return ['status' => 'not_applicable', 'removed_files' => 0]; }
            $this->assertSharedBaselineRecovery($root, $plan, $previous);
            $eligible = [];
            foreach ($previous as $relative => $digest) {
                $state = $recovery['files'][$relative] ?? null;
                // Old-engine backups and modified or unrecorded snapshot files must be retained.
                if (!is_array($state) || !($state['present'] ?? false) || ($state['sha256'] ?? null) !== $digest || ($state['mode'] ?? null) !== 0644) {
                    $retained++;
                    continue;
                }
                ScaffoldUpgradeFileStore::baselineRecoveryBytes($directory, $relative, $state);
                $path = ScaffoldPathGuard::projectPath($root, $relative);
                $current = ScaffoldUpgradeFileStore::state($path, $relative);
                if (!$current['present']) { continue; }
                if ($current !== ['present' => true, 'sha256' => $digest, 'mode' => 0644]) { $retained++; continue; }
                $eligible[$relative] = $digest;
            }
            foreach ($eligible as $relative => $digest) {
                $path = ScaffoldPathGuard::projectPath($root, $relative);
                if (ScaffoldUpgradeFileStore::state($path, $relative) !== ['present' => true, 'sha256' => $digest, 'mode' => 0644]) { $retained++; continue; }
                if (!unlink($path)) { throw new RuntimeException('SCAFFOLD_BASELINE_RETIRE_FAILED: ' . $relative); }
                $removed++;
                ScaffoldUpgradeFileStore::pruneEmptyParents(dirname($path), $root);
            }
        } catch (Throwable $exception) {
            // Source verification is already committed. Do not invalidate it or discard the recovery handle.
            return ['status' => 'retained', 'removed_files' => $removed, 'retained_files' => $retained, 'reason' => $exception->getMessage()];
        }
        return ['status' => $retained === 0 ? 'complete' : 'retained', 'removed_files' => $removed, 'retained_files' => $retained];
    }

    /** A different, older native recovery may still restore the same source version. */
    private function assertSharedBaselineRecovery(string $root, array $plan, array $previous): void
    {
        $backups = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/backups');
        $entries = scandir($backups);
        if (!is_array($entries)) { throw new RuntimeException('SCAFFOLD_RECOVERY_DIRECTORY_UNAVAILABLE'); }
        foreach ($entries as $candidate) {
            if (preg_match('/^scaffold-[a-f0-9]{24}$/D', $candidate) !== 1) { continue; }
            $base = ScaffoldPathGuard::projectPath($root, '.peanut/upgrades/backups/' . $candidate);
            $children = scandir($base);
            if ($children === false) { throw new RuntimeException('SCAFFOLD_SHARED_RECOVERY_NOT_FOUND'); }
            $historical = [];
            if (file_exists($base . '/recovery.json') || is_link($base . '/recovery.json')) {
                $historical[] = ['candidate' => $candidate];
            }
            foreach ($children as $child) {
                if (preg_match('/^exec_[a-f0-9]{32}$/D', $child) === 1) {
                    $historical[] = ['candidate' => $candidate, 'execution_id' => $child];
                }
            }
            if ($historical === []) { throw new RuntimeException('SCAFFOLD_SHARED_RECOVERY_NOT_FOUND'); }
            foreach ($historical as $historicalPlan) {
                $directory = $this->recoveryDirectory($root, $historicalPlan);
                if ($directory === $this->recoveryDirectory($root, $plan)) { continue; }
                $manifestPath = ScaffoldPathGuard::existingFileWithin($directory, $directory . '/recovery.json', 'SCAFFOLD_SHARED_RECOVERY_NOT_FOUND');
                $this->assertRecoveryDigest($root, $historicalPlan, $manifestPath);
                $recovery = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($recovery) || ($recovery['candidate'] ?? null) !== $candidate || ($recovery['execution_id'] ?? null) !== ($historicalPlan['execution_id'] ?? null) || !is_array($recovery['files'] ?? null)
                    || !hash_equals((string) ($recovery['pre_tree_sha256'] ?? ''), 'sha256:' . hash('sha256', self::canonicalJson($recovery['files'])))) {
                    throw new RuntimeException('SCAFFOLD_SHARED_RECOVERY_INVALID: ' . $candidate);
                }
                $preimage = json_decode(ScaffoldUpgradeFileStore::baselineRecoveryBytes($directory, '.peanut/application-manifest.json',
                    $recovery['files']['.peanut/application-manifest.json'] ?? []), true, 512, JSON_THROW_ON_ERROR);
                if (($preimage['template']['version'] ?? null) !== $plan['identity']['from']['version']) { continue; }
                $required = $this->ownedBaselineFiles($preimage, $plan['identity']['from']['version']);
                if ($required === []) { throw new RuntimeException('SCAFFOLD_SHARED_RECOVERY_INVALID: ' . $candidate); }
                foreach (array_intersect_key($required, $previous) as $relative => $digest) {
                    $state = $recovery['files'][$relative] ?? null;
                    if (!is_array($state) || !($state['present'] ?? false) || ($state['sha256'] ?? null) !== $digest || ($state['mode'] ?? null) !== 0644) {
                        throw new RuntimeException('SCAFFOLD_BASELINE_SHARED_RECOVERY_REQUIRED: ' . $candidate);
                    }
                    ScaffoldUpgradeFileStore::baselineRecoveryBytes($directory, $relative, $state);
                }
            }
        }
    }

    private function createRecoveryForPaths(string $root, array $plan, array $paths): string
    {
        $directory = $this->recoveryDirectory($root, $plan);
        if (isset($plan['execution_id']) && (file_exists($directory) || is_link($directory))) {
            throw new RuntimeException('SCAFFOLD_EXECUTION_REPLAY');
        }
        $files = ScaffoldUpgradeFileStore::capture($root, $directory, $paths);
        $recovery = ['schema_version' => 2,'protocol' => 'peanut.scaffold-recovery.v2','candidate' => $plan['candidate'],
            'pre_tree_sha256' => 'sha256:' . hash('sha256', self::canonicalJson($files)),'files' => $files]
            + (isset($plan['execution_id']) ? ['execution_id' => $plan['execution_id']] : []);
        $path = $directory . '/recovery.json';
        if (is_file($path)) {
            $existing = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if ($existing !== $recovery) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_COLLISION');
            }
        } else {
            ScaffoldUpgradeFileStore::writeJsonAtomic($path, $recovery, 0600);
        }
        return ScaffoldUpgradeFileStore::relative($root, $path);
    }

    /** Advance the scaffold identity and snapshot the current version used for this target rendering. */
    private function nextApplicationManifest(string $root, array $plan, ScaffoldManifest $to): array
    {
        [$application] = $this->applicationManifest($root, checkProtectedBytes: !isset($plan['identity']['installation_adopter']));
        $retained = $this->retainedUpstreamDeletions($root, $plan);
        $adopted = $this->adoptedApplicationPaths($plan);
        $oldByPath = [];
        foreach ($application['files'] as $file) {
            $oldByPath[$file['path']] = $file;
        }
        $managedPaths = array_column($plan['actions'], 'path');
        $files = [];
        foreach ($application['files'] as $file) {
            if (isset($plan['identity']['application_config'][$file['path']])) {
                continue;
            }
            if (!in_array($file['classification'], ['managed','generated-managed'], true)
                && !isset($retained[$file['path']]) && !isset($adopted[$file['path']])) {
                $state = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $file['path']), $file['path']);
                $file['sha256'] = $state['sha256'];
                $file['mode'] = $state['mode'];
                $files[] = $file;
            }
        }
        if (isset($plan['identity']['application_config'])) {
            $state = $this->configState($root)[self::LOCAL_CONFIG];
            if ($state['present']) {
                $files[] = ['path' => self::LOCAL_CONFIG, 'sha256' => $state['sha256'], 'mode' => $state['mode'],
                    'classification' => 'app-owned', 'owner' => 'application', 'source' => self::LOCAL_CONFIG];
            }
        }
        foreach ($plan['actions'] as $action) {
            if (isset($retained[$action['path']])) {
                $files[] = ['path' => $action['path'], 'sha256' => $action['current']['sha256'],
                    'mode' => $action['current']['mode'], 'classification' => 'app-owned',
                    'owner' => 'application', 'source' => $action['path']];
                continue;
            }
            if (in_array($action['action'], ['delete', 'omit'], true)) {
                continue;
            }
            $state = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $action['path']), $action['path']);
            if (!$state['present']) {
                throw new RuntimeException('SCAFFOLD_APPLY_MANAGED_MISSING: ' . $action['path']);
            }
            $files[] = ['path' => $action['path'],'sha256' => $state['sha256'],'mode' => $state['mode'],'classification' => $action['classification'],
                'owner' => 'scaffold','source' => $action['path'],'baseline_path' => '.peanut/scaffold-baseline/' . $to->version() . '/files/' . $action['path'],
                'baseline_sha256' => $action['target_sha256'],
                'baseline_mode' => ($action['baseline_source'] ?? null) === 'validated-plugin-projection'
                    ? $action['current']['mode'] : $to->files()[$action['path']]['mode']];
        }
        usort($files, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        $managed = array_values(array_filter($files, static fn(array $f): bool => in_array($f['classification'], ['managed','generated-managed'], true)));
        $appOwned = array_values(array_filter($files, static fn(array $f): bool => $f['classification'] === 'app-owned'));
        $application['template'] = ['version' => $to->version(),'inventory_sha256' => $to->release()['inventory_sha256'],
            ...ScaffoldSourceIdentity::fields($to->sourceIdentity())];
        $application['generation_source'] = $plan['identity']['target_generation_source'];
        if (isset($plan['identity']['target_installation_migrations'])) {
            $application['installation_migrations'] = $plan['identity']['target_installation_migrations'];
        }
        if (isset($plan['identity']['target_template_package'])) {
            $application['template_package'] = $plan['identity']['target_template_package'];
            if (isset($to->data['internal_core_projection'])) {
                $application['scaffold_candidate'] = ['manifest_sha256' => substr($to->digest(), 7),
                    'core_inputs_sha256' => $to->data['internal_core_projection']['core_inputs_sha256'],
                    'formal_release_eligible' => false];
            } else {
                unset($application['scaffold_candidate']);
            }
        }
        $edition = $plan['identity']['edition'] ?? null;
        if (is_array($edition)) {
            $application['edition'] = $edition;
        }
        $application['schema_version'] = 2;
        $application['protocol'] = 'peanut.application-scaffold.v2';
        $application['application']['version'] = $plan['identity']['application_version'];
        $application['ownership']['baseline_root'] = '.peanut/scaffold-baseline/' . $to->version() . '/files';
        $application['digests'] = ['managed_tree_sha256' => $this->manifestTreeDigest($managed),'app_owned_tree_sha256' => $this->manifestTreeDigest($appOwned)];
        $application['files'] = $files;
        $application['last_scaffold_upgrade'] = [
            'candidate' => $plan['candidate'],
            'from' => $plan['identity']['from']['version'],
            'to' => $to->version(),
        ];
        if (is_array($edition)) {
            $application['last_scaffold_upgrade']['edition_profile_sha256'] = $edition['source_sha256'];
            $application['last_scaffold_upgrade']['tenant_bootstrap'] = $edition['tenant_bootstrap'];
        }
        return $application;
    }

    /** Only explicitly confirmed replacements may transfer an existing application path back to managed ownership. */
    private function adoptedApplicationPaths(array $plan): array
    {
        $paths = [];
        foreach ($plan['actions'] as $action) {
            if (array_key_exists($action['path'], $plan['app_owned_pre_state'])
                && ((!empty($action['installation_source_adoption']) && $action['reason'] !== 'installation_preserve_confirmed')
                    || (($action['reason'] ?? null) === 'conflict_replace_confirmed'
                        && in_array($action['action'], ['replace', 'regenerate', 'rename'], true)))) {
                $paths[$action['path']] = true;
            }
        }
        return $paths;
    }

    /** Retained application paths, including confirmed absences, have no incoming bytes or new upstream baseline. */
    private function retainedUpstreamDeletions(string $root, array $plan): array
    {
        $paths = [];
        foreach ($plan['actions'] as $action) {
            if (($action['action'] ?? null) === 'omit'
                && in_array($action['reason'] ?? null, ['upstream_removed_preserve_confirmed', 'conflict_upstream_delete_confirmed', 'installation_source_retained', 'missing_file_preserve_confirmed', 'installation_preserve_confirmed'], true)) {
                $this->assertActionFresh($root, $action);
                if ($action['current']['present']
                    || in_array($action['reason'], ['upstream_removed_preserve_confirmed', 'missing_file_preserve_confirmed', 'installation_preserve_confirmed'], true)) {
                    $paths[$action['path']] = true;
                }
            }
        }
        return $paths;
    }

    private function managedDigestFromManifest(string $root, array $manifest): string
    {
        $files = [];
        foreach ($manifest['files'] as $file) {
            if (in_array($file['classification'], ['managed','generated-managed'], true)) {
                $files[$file['path']] = ScaffoldUpgradeFileStore::state(ScaffoldPathGuard::projectPath($root, $file['path']), $file['path']);
            }
        }
        ksort($files, SORT_STRING);
        return 'sha256:' . hash('sha256', self::canonicalJson($files));
    }
    private function manifestTreeDigest(array $files): string
    {
        $rows = array_map(static fn(array $f): string => $f['path'] . "\0" . $f['sha256'], $files);
        sort($rows, SORT_STRING);
        return hash('sha256', implode("\n", $rows));
    }
    private static function canonicalJson(array $value): string
    {
        self::sortRecursive($value);
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    private static function sortRecursive(array &$value): void
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        } foreach ($value as &$item) {
            if (is_array($item)) {
                self::sortRecursive($item);
            }
        }
    }
}

/**
 * Physical file state and recovery preimages for the native scaffold engine.
 *
 * @internal
 */
final class ScaffoldUpgradeFileStore
{
    public static function capture(string $root, string $directory, array $paths): array
    {
        ScaffoldPathGuard::ensureDirectory($directory . '/files');
        chmod($directory, 0700);
        chmod($directory . '/files', 0700);
        $files = [];
        foreach ($paths as $relative) {
            $state = self::state(ScaffoldPathGuard::projectPath($root, $relative), $relative);
            if ($state['present']) {
                $content = file_get_contents(ScaffoldPathGuard::projectPath($root, $relative));
                if (!is_string($content)) {
                    throw new RuntimeException('SCAFFOLD_BACKUP_READ_FAILED: ' . $relative);
                }
                $backupRelative = 'files/' . $relative;
                $backup = ScaffoldPathGuard::projectPath($directory, $backupRelative);
                if (file_exists($backup) || is_link($backup)) {
                    ScaffoldPathGuard::existingFileWithin($directory, $backup, 'SCAFFOLD_RECOVERY_BACKUP_INVALID');
                    if (file_get_contents($backup) !== $content) { throw new RuntimeException('SCAFFOLD_RECOVERY_PREIMAGE_CHANGED'); }
                } else { self::writeAtomic($backup, $content, 0600); }
                $state['backup'] = $backupRelative;
            } else {
                $state['backup'] = null;
            }
            $files[$relative] = $state;
        }
        return $files;
    }

    public static function restore(string $root, string $manifestPath, array $recovery): bool
    {
        $already = self::matches($root, $recovery);
        if (!$already) {
            self::assertRecoveryBackupsReady($root, $manifestPath, $recovery);
            foreach ($recovery['files'] as $relative => $state) {
                $target = ScaffoldPathGuard::projectPath($root, (string) $relative);
                if ($state['present']) {
                    $backup = ScaffoldPathGuard::existingFileWithin(dirname($manifestPath), dirname($manifestPath) . '/' . $state['backup'], 'SCAFFOLD_RECOVERY_BACKUP_INVALID');
                    $content = file_get_contents($backup);
                    if (!is_string($content) || !hash_equals($state['sha256'], hash('sha256', $content))
                        || (fileperms($backup) & 0777) !== 0600) {
                        throw new RuntimeException('SCAFFOLD_RECOVERY_BACKUP_DRIFT');
                    }
                    self::writeAtomic($target, $content, (int) $state['mode']);
                } elseif (file_exists($target)) {
                    if (!is_file($target) || is_link($target)) {
                        throw new RuntimeException('SCAFFOLD_RECOVERY_PATH_COLLISION: ' . $relative);
                    }
                    unlink($target);
                    self::pruneEmptyParents(dirname($target), $root);
                }
            }
            if (!self::matches($root, $recovery)) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_VERIFY_FAILED');
            }
        }
        return $already;
    }

    public static function state(string $path, string $relative): array
    {
        if (!file_exists($path) && !is_link($path)) {
            return ['present' => false, 'sha256' => null, 'mode' => null];
        }
        if (!is_file($path) || is_link($path)) {
            throw new RuntimeException('SCAFFOLD_PATH_TYPE_REJECTED: ' . $relative);
        }
        $stat = lstat($path);
        if (!is_array($stat) || ($stat['nlink'] ?? 0) !== 1) {
            throw new RuntimeException('SCAFFOLD_PATH_HARDLINK_REJECTED: ' . $relative);
        }
        return ['present' => true, 'sha256' => hash_file('sha256', $path), 'mode' => fileperms($path) & 0777];
    }

    public static function baselineRecoveryBytes(string $directory, string $relative, array $state): string
    {
        if (!($state['present'] ?? false) || ($state['backup'] ?? null) !== 'files/' . $relative) { throw new RuntimeException('SCAFFOLD_RECOVERY_INVALID'); }
        $backup = ScaffoldPathGuard::existingFileWithin($directory, ScaffoldPathGuard::projectPath($directory, $state['backup']), 'SCAFFOLD_RECOVERY_BACKUP_INVALID');
        $content = file_get_contents($backup);
        if (!is_string($content) || !hash_equals((string) ($state['sha256'] ?? ''), hash('sha256', $content)) || (fileperms($backup) & 0777) !== 0600) {
            throw new RuntimeException('SCAFFOLD_RECOVERY_BACKUP_DRIFT');
        }
        return $content;
    }

    public static function matches(string $root, array $recovery): bool
    {
        foreach ($recovery['files'] as $relative => $state) {
            $actual = self::state(ScaffoldPathGuard::projectPath($root, (string) $relative), (string) $relative);
            if ($actual['present'] !== $state['present'] || $actual['sha256'] !== $state['sha256'] || $actual['mode'] !== $state['mode']) {
                return false;
            }
        } return true;
    }

    /** Reject known damaged pre-images and target collisions before the first recovery write. */
    private static function assertRecoveryBackupsReady(string $root, string $manifestPath, array $recovery): void
    {
        $directory = dirname($manifestPath);
        foreach ($recovery['files'] as $relative => $state) {
            $target = ScaffoldPathGuard::projectPath($root, (string) $relative);
            self::state($target, (string) $relative);
            if (!$state['present']) {
                continue;
            }
            // A missing child can have an existing non-directory ancestor.
            // Validate all ancestors before any recovery target is rewritten.
            for ($parent = dirname($target); $parent !== $root; $parent = dirname($parent)) {
                if (file_exists($parent) && !is_dir($parent)) {
                    throw new RuntimeException('SCAFFOLD_RECOVERY_PARENT_COLLISION: ' . self::relative($root, $parent));
                }
            }
            $backup = ScaffoldPathGuard::existingFileWithin(
                $directory, $directory . '/' . $state['backup'], 'SCAFFOLD_RECOVERY_BACKUP_INVALID',
            );
            $digest = hash_file('sha256', $backup);
            if (!is_string($digest) || !hash_equals($state['sha256'], $digest)
                || (fileperms($backup) & 0777) !== 0600) {
                throw new RuntimeException('SCAFFOLD_RECOVERY_BACKUP_DRIFT');
            }
        }
    }

    public static function writeAtomic(string $path, string $content, int $mode): void
    {
        ScaffoldPathGuard::ensureDirectory(dirname($path));
        $tmp = dirname($path) . '/.' . basename($path) . '.stage-' . bin2hex(random_bytes(6));
        $stream = fopen($tmp, 'x+b');
        if ($stream === false || !chmod($tmp, $mode) || fwrite($stream, $content) !== strlen($content)
            || !fflush($stream) || !fsync($stream)) {
            if (is_resource($stream)) { fclose($stream); }
            @unlink($tmp);
            throw new RuntimeException('SCAFFOLD_ATOMIC_WRITE_FAILED: ' . $path);
        }
        fclose($stream);
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('SCAFFOLD_ATOMIC_WRITE_FAILED: ' . $path);
        }
        $directory = fopen(dirname($path), 'r');
        if ($directory === false || !fsync($directory)) { throw new RuntimeException('SCAFFOLD_DIRECTORY_SYNC_FAILED'); }
        fclose($directory);
    }
    public static function pruneEmptyParents(string $directory, string $root): void
    {
        while ($directory !== $root && str_starts_with($directory, $root . DIRECTORY_SEPARATOR)) {
            if (!is_dir($directory) || is_link($directory) || (scandir($directory) ?: []) !== ['.','..'] || !rmdir($directory)) {
                return;
            }
            $directory = dirname($directory);
        }
    }
    public static function writeJsonAtomic(string $path, array $data, int $mode): void
    {
        self::writeAtomic($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n", $mode);
    }
    public static function relative(string $root, string $path): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
    }
}
