<?php

declare(strict_types=1);

namespace app\command;

use app\platform\exception\module\ModuleLifecycleException;
use app\common\services\authorization\GeneratedApiCatalog;
use app\platform\exception\module\ModulePackageException;
use app\platform\composition\module\ModuleDefinitionRegistryFactory;
use app\platform\infrastructure\module\ModuleCatalogApplier;
use app\platform\infrastructure\module\ModuleLockResolver;
use app\platform\value\module\ModuleDescriptor;
use app\common\module\PackageCheck;
use app\common\execution\ModuleContextualCommand;
use PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Config;
use think\facade\Db;

/** Reconciles the official, release, or explicitly selected installed lock scope. */
final class ModuleReconcile extends ModuleContextualCommand
{
    use ModuleCommandSupport;

    /** Declares mutually exclusive locked scopes; selected preparation accepts installed packages only. */
    protected function configure()
    {
        $this->setName('module:reconcile')
            ->setDescription('Reconcile immutable locked Plugin installations')
            ->addOption('official-locked', null, Option::VALUE_NONE, 'Reconcile the default initial Module packages in modules.lock')
            ->addOption('release-locked', null, Option::VALUE_NONE, 'Reconcile installed active Modules to modules.lock, retaining disabled installations')
            ->addOption('prepared-release', null, Option::VALUE_NONE, 'Verify already prepared dependencies without builds for the release or selected installed scope')
            ->addOption('selected-installed', null, Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'Prepare and reconcile only these already installed locked package keys')
            ->addOption('replace-ai-key', null, Option::VALUE_REQUIRED, 'Reconcile the supported old AI installation into this already prepared target key')
            ->addOption('plan-only', null, Option::VALUE_NONE, 'Read the locked Plugin plans without lifecycle changes')
            ->addOption('maintenance-backup', null, Option::VALUE_REQUIRED, 'Local paired backup receipt for this maintenance window')
            ->addOption('release-maintenance', null, Option::VALUE_NONE, 'Review or apply prepared release module migrations on a registered local development database')
            ->addOption('development-prepared', null, Option::VALUE_NONE, 'Adopt prepared active development Modules without pending migrations')
            ->addOption('confirm-development-plan', null, Option::VALUE_REQUIRED, 'Exact digest of the reviewed development adoption plan');
    }

    /** Resolves the fixed lock scope and applies each eligible lifecycle operation. */
    protected function handle(Input $input, Output $output): int
    {
        require_once dirname(__DIR__, 2) . '/database/InitialInstallationSource.php';
        $officialLocked = (bool) $input->getOption('official-locked');
        $releaseLocked = (bool) $input->getOption('release-locked');
        $selected = array_values(array_unique((array) $input->getOption('selected-installed')));
        $preparedRelease = (bool) $input->getOption('prepared-release');
        $replaceAiKey = $input->getOption('replace-ai-key');
        $developmentPrepared = (bool) $input->getOption('development-prepared');
        $maintenance = (bool) $input->getOption('release-maintenance');
        $confirmation = $input->getOption('confirm-development-plan');
        $backup = $input->getOption('maintenance-backup');
        if (($maintenance && $developmentPrepared)
            || ($backup !== null && (!$maintenance || (bool) $input->getOption('plan-only')))) {
            $output->writeln('{"error":"PLUGIN_RECONCILE_SCOPE_CONFLICT"}');
            return 1;
        }
        if (is_string($confirmation) && ((!$developmentPrepared && !$maintenance) || (bool) $input->getOption('plan-only'))) {
            $output->writeln('{"error":"PLUGIN_RECONCILE_SCOPE_CONFLICT"}');
            return 1;
        }
        if ($developmentPrepared || $maintenance) {
            if (!$releaseLocked || !$preparedRelease || $officialLocked || $selected !== [] || is_string($replaceAiKey)) {
                $output->writeln('{"error":"PLUGIN_RECONCILE_SCOPE_CONFLICT"}');
                return 1;
            }
            return $this->runModuleOperation($output, function ($service) use ($input, $confirmation, $maintenance, $backup): array {
                // A paired backup proves recoverability, not permission to mutate this instance.
                $this->assertDevelopmentInstanceMaintenanceAccess();
                $database = $this->assertDevelopmentDatabase();
                $plan = $this->lockedPlan($service, true);
                $changes = self::preparedDevelopmentChanges($plan, $maintenance, $pendingMigrations);
                if ($maintenance) {
                    $plan['release_maintenance'] = true;
                }
                $activeKeys = array_column(array_filter($plan['packages'], static fn(array $p): bool => $p['action'] !== 'preserve_disabled'), 'key');
                $service->verifyPreparedDevelopment($activeKeys);
                self::assertSourceApiCatalogReady(dirname(__DIR__, 2));
                $inputs = $this->developmentInputs();
                $digest = self::developmentPlanDigest($plan, $database, $inputs);
                if ((bool) $input->getOption('plan-only')) {
                    return $plan + [
                        'development_prepared' => true,
                        'change_count' => count($changes),
                        'development_plan_sha256' => $digest,
                        'pending_migrations' => $pendingMigrations,
                    ];
                }
                // The existing lifecycle verifies installed dependencies, locks
                // each package and revalidates its native migration plan.
                self::assertDevelopmentConfirmation($digest, $confirmation, $changes !== []);
                if ($maintenance && $changes !== []) {
                    self::assertMaintenanceBackup($backup, $database);
                }
                $assertInputs = function () use ($database, $inputs): void {
                    if ($this->assertDevelopmentDatabase() !== $database || $this->developmentInputs() !== $inputs) {
                        throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_PLAN_CHANGED', 'Development source or database identity changed.');
                    }
                };
                $verifiedDigest = null;
                $results = $service->reconcilePreparedDevelopment($plan['packages'],
                    function () use ($service, $database, $inputs, $digest, $assertInputs, $changes, $maintenance): void {
                        $assertInputs();
                        $current = $this->lockedPlan($service, true);
                        if ($maintenance) {
                            $current['release_maintenance'] = true;
                        }
                        if (!hash_equals($digest, self::developmentPlanDigest($current, $database, $inputs))) {
                            throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_PLAN_CHANGED', 'Reviewed development adoption plan changed.');
                        }
                        if ($changes !== [] && (int) (Db::connect()->query(
                            "SELECT COUNT(*) AS non_transactional FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND (ENGINE IS NULL OR ENGINE<>'InnoDB')", [], true
                        )[0]['non_transactional'] ?? 1) !== 0) {
                            throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_MAINTENANCE_REQUIRED', 'Nontransactional tables require native local maintenance.');
                        }
                    },
                    function () use ($service, $assertInputs, $plan, $maintenance, $database, $inputs, &$verifiedDigest): void {
                        $assertInputs();
                        $after = $this->lockedPlan($service, true);
                        self::assertPreparedResult($plan, $after);
                        if ($maintenance) {
                            $after['release_maintenance'] = true;
                        }
                        $verifiedDigest = self::developmentPlanDigest($after, $database, $inputs);
                    },
                    $maintenance,
                );
                return ['development_prepared' => true, 'status' => $changes === [] ? 'unchanged' : 'adopted',
                    'change_count' => count($changes), 'development_plan_sha256' => $digest,
                    'verified_plan_sha256' => $verifiedDigest, 'packages' => $results];
            });
        }
        if (is_string($replaceAiKey)) {
            if ($officialLocked || $releaseLocked || $selected !== [] || $preparedRelease) {
                $output->writeln('{"error":"PLUGIN_RECONCILE_SCOPE_CONFLICT"}');
                return 1;
            }
            return $this->reconcileWithFreshCatalog($output, function ($service) use ($input, $replaceAiKey): array {
                $this->assertDevelopmentInstanceMaintenanceAccess();
                return $service->replaceAiKey($replaceAiKey, (bool) $input->getOption('plan-only'));
            });
        }
        if ($preparedRelease && ($officialLocked || (!$releaseLocked && $selected === []))) {
            $output->writeln('{"error":"PLUGIN_RECONCILE_SCOPE_CONFLICT"}');
            return 1;
        }
        if ((bool) $input->getOption('plan-only')) {
            return $this->releasePlan($input, $output, $releaseLocked && !$officialLocked && $selected === [], $preparedRelease);
        }
        if (!$officialLocked && !$releaseLocked && $selected === []) {
            $output->writeln('{"error":"OFFICIAL_LOCKED_REQUIRED"}');
            return 1;
        }
        if (count(array_filter([$officialLocked, $releaseLocked, $selected !== []])) !== 1) {
            $output->writeln('{"error":"PLUGIN_RECONCILE_SCOPE_CONFLICT"}');
            return 1;
        }

        if ($selected !== []) {
            return $this->reconcileWithFreshCatalog($output, function ($service) use ($selected, $preparedRelease): array {
                $config = Config::get('modules', []);
                $lock = is_array($config) ? trim((string) ($config['module_lock'] ?? '')) : '';
                if ($lock === '') {
                    throw new ModuleLifecycleException('PLUGIN_LOCK_INVALID', 'Plugin lock path is not configured.');
                }
                $resolver = ModuleLockResolver::forRuntime(dirname(__DIR__, 2), $lock);
                $ordered = $this->dependencyOrderedPlugins($resolver, $selected, $config, $preparedRelease);
                if (!$preparedRelease) {
                    return $service->reconcileInstalled($ordered);
                }
                // Prepared adoption must not turn an absent/disabled selection into an installation.
                $states = array_column(Db::name('module_installation')->whereIn('module_key', $ordered)
                    ->field('module_key,status,activated_at,last_error_code')->select()->toArray(), null, 'module_key');
                foreach ($ordered as $key) {
                    $state = $states[$key] ?? [];
                    if (($state['status'] ?? null) !== 'active' && !$this->isPreparedUpgradeRecovery($state, includeInterrupted: true)) {
                        throw new ModuleLifecycleException('PLUGIN_STATE_INVALID', 'Prepared selected adoption requires an active installation or a previously activated failed upgrade.');
                    }
                }
                $results = [];
                foreach ($ordered as $key) {
                    $results[] = $service->reconcile($key, true);
                }
                return ['scope' => 'selected-installed', 'packages' => $results];
            });
        }

        return $this->reconcileWithFreshCatalog(
            $output,
            function ($service) use ($releaseLocked, $preparedRelease): array {
                $config = Config::get('modules', []);
                $lockPath = is_array($config) ? trim((string) ($config['module_lock'] ?? '')) : '';
                if ($lockPath === '') {
                    throw new ModuleLifecycleException('PLUGIN_LOCK_INVALID', 'Plugin lock path is not configured.');
                }
                $resolver = ModuleLockResolver::forRuntime(dirname(__DIR__, 2), $lockPath);
                if ($releaseLocked) {
                    $selection = $this->releaseModuleSelection($resolver->all(), $preparedRelease);
                } else {
                    $defaults = \InitialInstallationSource::modules(dirname(__DIR__, 2));
                    $officialKeys = array_keys(array_filter(
                        $resolver->all(),
                        static fn(ModuleDescriptor $plugin): bool => array_intersect(
                            array_keys($plugin->moduleRoots), $defaults,
                        ) !== [],
                    ));
                    $selection = ['reconcile' => $officialKeys, 'preserved_disabled' => [], 'preserved_uninstalled' => []];
                }
                $keys = $this->dependencyOrderedPlugins($resolver, $selection['reconcile'], $config);
                if ($keys === [] && !$releaseLocked) {
                    throw new ModuleLifecycleException(
                        'OFFICIAL_PLUGIN_SET_EMPTY',
                        'modules.lock contains no Plugin selected for reconciliation.',
                    );
                }

                $results = [
                    'installed' => [],
                    'upgraded' => [],
                    'unchanged' => [],
                    'preserved_disabled' => array_map(
                        static fn(string $key): array => ['key' => $key, 'operation' => 'preserve-disabled'],
                        $selection['preserved_disabled'],
                    ),
                    'preserved_uninstalled' => array_map(
                        static fn(string $key): array => ['key' => $key, 'operation' => 'preserve-uninstalled'],
                        $selection['preserved_uninstalled'],
                    ),
                ];
                foreach ($keys as $key) {
                    $result = $service->reconcile($key, $preparedRelease);
                    $operation = (string) ($result['operation'] ?? '');
                    if (!array_key_exists($operation, $results)) {
                        throw new ModuleLifecycleException(
                            'PLUGIN_RECONCILE_RESULT_INVALID',
                            "Plugin reconciliation returned an unsupported operation: {$operation}",
                        );
                    }
                    $results[$operation][] = $result;
                }

                return $results;
            },
        );
    }

    /**
     * Ensure all generated API consumers belong to the exact Module lock before any
     * lifecycle/permission writes. Prepared deployments may not run Node generators;
     * refusing a stale artifact here preserves the original active installation.
     *
     * @param callable(\app\common\contract\module\ModuleLifecycleCommands):array<string,mixed> $operation
     */
    private function reconcileWithFreshCatalog(Output $output, callable $operation): int
    {
        return $this->writeModuleResult($output, function () use ($operation): array {
            self::assertSourceApiCatalogReady(dirname(__DIR__, 2));
            return $operation($this->moduleLifecycle());
        });
    }

    private static function assertSourceApiCatalogReady(string $serverRoot): void
    {
        try {
            GeneratedApiCatalog::load($serverRoot);
        } catch (\DomainException|\JsonException $exception) {
            throw new ModuleLifecycleException(
                'MODULE_API_CATALOG_STALE',
                'The generated API catalog does not match the Module source lock. '
                . 'Run the native scripts/generate-api-contracts.php generator and its --check '
                . 'after module lock --write and before module reconcile; lifecycle data is unchanged.',
                $exception,
            );
        }
    }

    /** The plan branch observes the current locked selection without mutation. */
    private function releasePlan(Input $input, Output $output, bool $validScope, bool $preparedRelease): int
    {
        return $this->runModuleOperation($output, function ($service) use ($validScope, $preparedRelease): array {
            if (!$validScope) {
                throw new ModuleLifecycleException('PLUGIN_RECONCILE_SCOPE_CONFLICT', 'Plans require release-locked scope.');
            }
            return $this->lockedPlan($service, $preparedRelease);
        });
    }


    /** The native plan is shared by ordinary release and development adoption. */
    private function lockedPlan(\app\common\contract\module\ModuleLifecycleCommands $service, bool $preparedRelease): array
    {
        $config = Config::get('modules', []);
        $lock = is_array($config) ? trim((string) ($config['module_lock'] ?? '')) : '';
        if ($lock === '') {
            throw new ModuleLifecycleException('PLUGIN_LOCK_INVALID', 'Plugin lock path is not configured.');
        }
        $resolver = ModuleLockResolver::forRuntime(dirname(__DIR__, 2), $lock);
        $selection = $this->releaseModuleSelection($resolver->all(), $preparedRelease);
        $ordered = $this->dependencyOrderedPlugins($resolver, $selection['reconcile'], $config);
        $packages = [];
        $catalogOwnerScheduled = false;
        foreach ([...$ordered, ...$selection['preserved_disabled']] as $key) {
            $preserveDisabled = in_array($key, $selection['preserved_disabled'], true);
            $plan = $service->reconcilePlan($key, $preserveDisabled, null, $preparedRelease, $catalogOwnerScheduled);
            $packages[] = $plan;
            if (!$preserveDisabled && ($plan['may_apply'] ?? false)
                && in_array(ModuleCatalogApplier::AUTHORIZATION_CATALOG_OWNER, array_column($plan['modules'], 'module_key'), true)) {
                $catalogOwnerScheduled = true;
            }
        }
        return ['readonly' => true, 'packages' => $packages,
            'preserved_uninstalled' => $selection['preserved_uninstalled'],
            'may_apply' => !in_array(false, array_column($packages, 'may_apply'), true)];
    }

    /** Release maintenance may migrate only the reviewed active package. Host migrations keep their own entry. */
    public static function preparedDevelopmentChanges(array $plan, bool $maintenance = false, ?array &$pendingMigrations = null): array
    {
        $deny = static function (): never {
            throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_MAINTENANCE_REQUIRED', 'Use native local maintenance for pending migrations, missing schema or incomplete module plans.');
        };
        if (($plan['readonly'] ?? false) !== true || ($plan['may_apply'] ?? false) !== true || !is_array($plan['packages'] ?? null)) {
            $deny();
        }
        $changes = [];
        $pendingMigrations = [];
        foreach ($plan['packages'] as $package) {
            $scope = $package['migration_scope'] ?? [];
            if (($package['may_apply'] ?? false) !== true || ($package['planning_complete'] ?? false) !== true
                || !in_array($package['action'] ?? null, ['planned_unchanged', 'planned_upgrade', 'preserve_disabled'], true)
                || !is_string($package['key'] ?? null) || !is_array($package['missing_schema_tables'] ?? null)
                || ($scope['blockers'] ?? null) !== [] || !is_array($package['application_migrations'] ?? null)
                || !is_array($scope['host_migrations'] ?? null) || !is_array($scope['migrations'] ?? null)) {
                $deny();
            }
            if ($package['application_migrations'] !== $scope['migrations']) {
                $deny();
            }
            foreach ($scope['host_migrations'] as $migration) {
                if (($migration['disposition'] ?? null) !== 'already_applied') {
                    $deny();
                }
            }
            $pendingTables = [];
            foreach ($scope['migrations'] as $migration) {
                if (($migration['disposition'] ?? null) === 'already_applied') {
                    continue;
                }
                if (!$maintenance || $package['action'] !== 'planned_upgrade'
                    || ($migration['disposition'] ?? null) !== 'pending'
                    || !is_string($migration['module_key'] ?? null)
                    || !in_array($migration['module_key'], array_column($package['modules'] ?? [], 'module_key'), true)
                    || !preg_match('/^[0-9]{14}$/D', (string) ($migration['migration_key'] ?? ''))
                    || !preg_match('/^[a-f0-9]{64}$/D', (string) ($migration['sha256'] ?? ''))) {
                    $deny();
                }
                $pendingMigrations[] = $migration['module_key'] . '@' . $migration['migration_key'];
                foreach ($migration['declared_tables'] ?? [] as $table) {
                    if (!is_string($table) || $table === '') $deny();
                    $pendingTables[$table] = true;
                }
            }
            // Only the pending migration's own registered module may supply a missing table.
            // Activation rechecks the actual schema before marking that module active.
            foreach ($package['missing_schema_tables'] as $table) {
                if (!is_string($table) || !isset($pendingTables[$table])) $deny();
            }
            if ($package['action'] === 'planned_upgrade') {
                $changes[] = $package['key'];
            }
        }
        return $changes;
    }

    public static function assertPreparedResult(array $reviewed, array $after): void
    {
        if (self::preparedDevelopmentChanges($after) !== []) {
            throw new ModuleLifecycleException('PLUGIN_RECONCILE_RESULT_INVALID', 'Locked development installation has not converged.');
        }
        // A missing package or migration can also produce an empty change list.
        if (($reviewed['preserved_uninstalled'] ?? []) !== ($after['preserved_uninstalled'] ?? [])) {
            throw new ModuleLifecycleException('PLUGIN_RECONCILE_RESULT_INVALID', 'Retired module selection changed during adoption.');
        }
        $expected = [];
        foreach ($reviewed['packages'] as $package) {
            $rows = $package['application_migrations'];
            foreach ($rows as $index => $row) {
                $rows[$index]['disposition'] = 'already_applied';
            }
            $action = $package['action'] === 'planned_upgrade' ? 'planned_unchanged' : $package['action'];
            $package['action'] = $action;
            $package['application_migrations'] = $rows;
            $expected[$package['key']] = $package;
        }
        foreach ($after['packages'] as $package) {
            $key = $package['key'];
            $original = $expected[$key] ?? null;
            if ($original === null || $original['action'] !== $package['action']
                || $original['application_migrations'] !== $package['application_migrations']
                || $original['migration_scope']['host_migrations'] !== $package['migration_scope']['host_migrations']) {
                throw new ModuleLifecycleException('PLUGIN_RECONCILE_RESULT_INVALID', 'Migration evidence differs from the reviewed plan.');
            }
            foreach (['version', 'lock_digest', 'artifact_sha256', 'manifest_sha256', 'modules'] as $field) {
                if (($original[$field] ?? null) !== ($package[$field] ?? null)) {
                    throw new ModuleLifecycleException('PLUGIN_RECONCILE_RESULT_INVALID', 'Module identity differs from the reviewed plan.');
                }
            }
            unset($expected[$key]);
        }
        if ($expected !== []) {
            throw new ModuleLifecycleException('PLUGIN_RECONCILE_RESULT_INVALID', 'Reviewed package missing after adoption.');
        }
    }

    /** Local digest binds the native plan to the exact source inputs and registered database.
     * Only the digest and aggregate counts need cross the Runner boundary.
     */
    public static function developmentPlanDigest(array $plan, array $database, array $inputs): string
    {
        return hash('sha256', json_encode(['schema' => 'development-prepared-v1', 'plan' => $plan,
            'database' => $database, 'inputs' => $inputs], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public static function assertDevelopmentConfirmation(string $digest, mixed $confirmation, bool $changes): void
    {
        if (($changes || $confirmation !== null) && (!is_string($confirmation) || !hash_equals($digest, $confirmation))) {
            throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_PLAN_CHANGED', 'Review and confirm the exact current development adoption plan.');
        }
    }

    private function developmentInputs(): array
    {
        $root = dirname(__DIR__, 3);
        $inputs = [];
        foreach (['.peanut/application-manifest.json', 'modules.lock', 'release-versions.json',
            'server/composer.json', 'server/composer.lock', 'server/generated/api-catalog.json'] as $relative) {
            $file = $root . '/' . $relative;
            if (!is_file($file) || is_link($file) || !is_string($sha = hash_file('sha256', $file))) {
                throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_PLAN_CHANGED', 'Required development input is unavailable.');
            }
            $inputs[$relative] = $sha;
        }
        foreach (['web', 'platform', 'pc', 'uniapp'] as $client) {
            foreach (['package.json', 'pnpm-lock.yaml', 'package-lock.json'] as $name) {
                $relative = $client . '/' . $name;
                $file = $root . '/' . $relative;
                if (!file_exists($file) && !is_link($file)) continue;
                if (!is_file($file) || is_link($file) || !is_string($sha = hash_file('sha256', $file))) {
                    throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_PLAN_CHANGED', 'Required development input is unavailable.');
                }
                $inputs[$relative] = $sha;
            }
        }
        return $inputs;
    }

    /** Reuse the application's existing native resource/connection admission. */
    private static function assertMaintenanceBackup(mixed $path, array $database): void
    {
        $deny = static function (): never {
            throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_MAINTENANCE_REQUIRED', 'Verified local paired backup required.');
        };
        if (!is_string($path) || basename($path) !== 'receipt.json' || realpath($path) !== $path
            || !is_file($path) || filesize($path) > 2097152 || (fileperms($path) & 0777) !== 0600
            || (fileperms(dirname($path)) & 0777) !== 0700 || !function_exists('posix_geteuid')
            || fileowner($path) !== posix_geteuid() || fileowner(dirname($path)) !== posix_geteuid()) {
            $deny();
        }
        $receipt = json_decode((string) file_get_contents($path), true);
        $snapshot = $receipt['database'] ?? [];
        if (($receipt['status'] ?? null) !== 'snapshot_verified' || ($snapshot['status'] ?? null) !== 'verified'
            || ($snapshot['tables'] ?? 0) < 1 || !is_string($snapshot['sha256'] ?? null)
            || ($receipt['artifacts']['database.sql']['sha256'] ?? null) !== $snapshot['sha256']) {
            $deny();
        }
        foreach (['database', 'resource_id', 'server_uuid', 'registry_sha256'] as $key) {
            if (($snapshot[$key] ?? null) !== $database[$key]) {
                $deny();
            }
        }
        foreach (['database.sql', 'source.tar.gz', 'instance-files.tar.gz'] as $file) {
            $artifact = dirname($path) . '/' . $file;
            if (!is_file($artifact) || is_link($artifact) || fileowner($artifact) !== posix_geteuid()
                || (fileperms($artifact) & 0777) !== 0600 || filesize($artifact) < 1
                || ($receipt['artifacts'][$file]['bytes'] ?? null) !== filesize($artifact)
                || ($receipt['artifacts'][$file]['sha256'] ?? null) !== hash_file('sha256', $artifact)) {
                $deny();
            }
        }
    }

    private function assertDevelopmentDatabase(): array
    {
        require_once dirname(__DIR__, 2) . '/database/environment-guard.php';
        $registered = \guardedDatabaseConfig();
        $registry = \projectResourceRegistry($registrySha256);
        $resource = \registeredDatabase($registry, $registered['resource_id']);
        $connection = Db::connect();
        $config = $connection->getConfig();
        $identity = $connection->query('SELECT DATABASE() AS database_name, @@server_uuid AS server_uuid', [], true)[0] ?? [];
        if ($registered['environment'] !== 'development' || $registered['deployment_target'] !== 'local-development'
            || $registered['consumer'] !== 'host' || ($config['type'] ?? null) !== 'mysql'
            || !empty($config['deploy']) || !empty($config['rw_separate']) || !empty($config['break_reconnect'])
            || (string) ($config['hostname'] ?? '') !== $registered['host']
            || (string) ($config['hostport'] ?? '') !== $registered['port']
            || ($identity['database_name'] ?? null) !== $registered['database']
            || !is_string($resource['server_uuid'] ?? null)
            || ($identity['server_uuid'] ?? null) !== $resource['server_uuid']) {
            throw new ModuleLifecycleException('PLUGIN_DEVELOPMENT_DATABASE_MISMATCH', 'Registered development database identity does not match.');
        }
        return ['resource_id' => $registered['resource_id'], 'endpoint_id' => $registered['endpoint_id'],
            'database' => $registered['database'], 'server_uuid' => $identity['server_uuid'], 'registry_sha256' => $registrySha256];
    }

    /**
     * Project the verified Module graph onto atomic Plugin lifecycle owners.
     * Do not activate an unselected/disabled required dependency implicitly.
     *
     * @param list<string> $keys
     * @param array<string,mixed> $config
     * @return list<string>
     */
    private function dependencyOrderedPlugins(ModuleLockResolver $resolver, array $keys, array $config, bool $useInstalledDependencies = false): array
    {
        $server = dirname(__DIR__, 2);
        $locked = $resolver->all();
        // The existing Kernel compiler validates Module dependency versions,
        // missing declarations and cycles against the fixed locked sources.
        $registry = (new ModuleDefinitionRegistryFactory($server))->fromModuleLock($resolver, $config, false);
        $owners = [];
        foreach ($locked as $pluginKey => $plugin) {
            foreach ($plugin->moduleRoots as $moduleKey => $_root) {
                if (isset($owners[$moduleKey])) {
                    throw new ModuleLifecycleException('PLUGIN_MODULE_CONFLICT', 'Module lifecycle owner is ambiguous.');
                }
                $owners[$moduleKey] = $pluginKey;
            }
        }
        $selected = array_fill_keys($keys, true);
        $packages = [];
        foreach ($keys as $key) {
            if (!isset($locked[$key])) {
                throw new ModuleLifecycleException('PLUGIN_LOCK_INVALID', 'Selected lifecycle package is not locked.');
            }
            $dependencies = [];
            foreach ($locked[$key]->moduleRoots as $moduleKey => $_root) {
                $manifest = $registry->requireManifest($moduleKey)->data;
                $required = $manifest['dependencies'] ?? [];
                $optional = array_filter($manifest['optional_dependencies'] ?? [],
                    static fn(array $edge): bool => isset($selected[$owners[$edge['module_key']] ?? '']));
                foreach ([...$required, ...$optional] as $edge) {
                    $owner = $owners[$edge['module_key']] ?? null;
                    if (!is_string($owner)) {
                        throw new ModuleLifecycleException('MODULE_PACKAGE_DEPENDENCY_MISSING', 'Module dependency has no locked lifecycle owner.');
                    }
                    if ($owner !== $key) {
                        // Module versions were checked above; the package graph
                        // only orders these exact immutable lifecycle owners.
                        $dependencies[$owner] = ['module_key' => $owner, 'version' => $locked[$owner]->version];
                    }
                }
            }
            $packages[$key] = ['version' => $locked[$key]->version, 'dependencies' => array_values($dependencies)];
        }
        try {
            $available = $useInstalledDependencies
                ? Db::name('module_installation')->where('status', 'active')->column('installed_version', 'module_key')
                : [];
            $catalogOwner = $owners[ModuleCatalogApplier::AUTHORIZATION_CATALOG_OWNER] ?? null;
            return (new PackageCheck($server))->dependencyOrder($packages, $available, $catalogOwner === null ? [] : [$catalogOwner]);
        } catch (ModulePackageException $exception) {
            throw new ModuleLifecycleException($exception->errorCode, $exception->getMessage());
        }
    }

    /**
     * A lock entry makes source available; only active installations select release adoption.
     * New Modules require explicit installation; disabled and retired Modules retain their state.
     * A source/lock deletion is not permission to discard a live installation or its data.
     *
     * @param array<string,ModuleDescriptor> $locked
     * @return array{reconcile:list<string>,preserved_disabled:list<string>,preserved_uninstalled:list<string>}
     */
    private function releaseModuleSelection(array $locked, bool $preparedRelease = false): array
    {
        $keys = [];
        $preserved = [];
        $retired = [];
        $rows = Db::name('module_installation')->field('module_key,status,last_error_code,activated_at')
            ->order('module_key')->select()->toArray();
        foreach ($rows as $row) {
            $key = (string) $row['module_key'];
            if ($row['status'] === 'uninstalled') {
                unset($keys[$key]);
                $retired[] = $key;
                continue;
            }
            if (!isset($locked[$key])) {
                throw new ModuleLifecycleException('PLUGIN_STATE_INVALID',
                    "Release reconciliation requires a locked, active, single-Module installation: {$key}");
            }
            $state = $row;
            // Prepared deployment can finish a failed upgrade without rebuilding assets.
            if ($preparedRelease && $this->isPreparedUpgradeRecovery($state)) {
                $keys[$key] = true;
                continue;
            }
            if (($state['status'] ?? null) === 'active' && ($state['last_error_code'] ?? null) === null) {
                $keys[$key] = true;
                continue;
            }
            if (($state['status'] ?? null) === 'maintenance' && ($state['last_error_code'] ?? null) === null) {
                unset($keys[$key]);
                $preserved[] = $key;
                continue;
            }
            throw new ModuleLifecycleException('PLUGIN_STATE_INVALID',
                "Release reconciliation found a transitional Module state: {$key}");
        }
        sort($preserved, SORT_STRING);
        sort($retired, SORT_STRING);
        return ['reconcile' => array_keys($keys), 'preserved_disabled' => $preserved, 'preserved_uninstalled' => $retired];
    }

    private function isPreparedUpgradeRecovery(array $state, bool $includeInterrupted = false): bool
    {
        return ($state['activated_at'] ?? null) !== null && (
            ($state['status'] ?? null) === 'failed'
            || ($includeInterrupted && ($state['status'] ?? null) === 'upgrading' && ($state['last_error_code'] ?? null) === null)
        );
    }
}
