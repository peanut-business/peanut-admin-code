<?php

declare(strict_types=1);

namespace app\common\module;

use app\platform\exception\module\ModulePackageException;
use app\common\infrastructure\module\ModuleHostLayoutFactory;
use app\platform\infrastructure\module\ModuleLockResolver;
use app\platform\value\module\ModuleFrontendLayout;
use app\platform\value\module\ModuleDescriptor;
use Composer\Semver\Semver;
use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use PeanutAdmin\Kernel\Module\ManifestLoader;
use PeanutAdmin\Kernel\Module\ModuleKey;

/** Projects module requirements into the application's native manifests; native tools own resolution and locks. */
final readonly class Dependencies
{
    public function __construct(private string $serverRoot) {}

    /** @param array<string,array{version:string,status:string}> $installed @return array<string,mixed> */
    public function install(ModuleDescriptor $plugin, ModuleLockResolver $resolver, array $installed): array
    {
        if (PHP_SAPI !== 'cli') {
            return $this->prepare($plugin->moduleRoots, $resolver, $installed);
        }
        return $this->withLock(fn(): array => $this->prepare($plugin->moduleRoots, $resolver, $installed));
    }

    /** Run adopted catalog code in a fresh PHP process through the existing native bridge.
     * @return array<string,mixed>
     */
    public function synchronizeRuntimeCatalog(string $moduleKey): array
    {
        ModuleKey::fromString($moduleKey);
        return $this->run(
            ['php', '-d', 'zend.exception_ignore_args=1', $this->serverRoot . '/module'],
            dirname($this->serverRoot),
            json_encode(['operation' => 'sync', 'arguments' => ['--module=' . $moduleKey]], JSON_THROW_ON_ERROR),
        );
    }

    /** Verify release-machine output without changing native manifests or invoking build tools. */
    public function verifyInstalled(ModuleDescriptor $plugin, ModuleLockResolver $resolver, array $installed, bool $developmentOnly = false): array
    {
        return $this->prepare($plugin->moduleRoots, $resolver, $installed, verifyOnly: true, developmentOnly: $developmentOnly);
    }

    /** Verify the complete already prepared initial-install graph once without invoking package managers.
     * @param list<string> $packageKeys
     * @param array<string,array{version:string,status:string}> $installed
     * @return array<string,mixed>
     */
    public function verifyPreparedSelection(ModuleLockResolver $resolver, array $packageKeys, array $installed, bool $developmentOnly = false): array
    {
        $roots = [];
        foreach ($packageKeys as $key) {
            foreach ($resolver->require($key)->moduleRoots as $moduleKey => $root) {
                $roots[$moduleKey] = $root;
            }
        }
        return $this->prepare($roots, $resolver, $installed, verifyOnly: true, developmentOnly: $developmentOnly);
    }

    /** Prepare admitted real Module nodes once; a native consumer may reuse that result under the same lock.
     * @param null|list<string> $selectedModuleKeys
     * @param null|callable(array<string,mixed>):array<string,mixed> $consume
     */
    public function prepareRelease(ModuleLockResolver $resolver, array $clients, ?array $selectedModuleKeys = null,
        array $installed = [], ?callable $consume = null, bool $publicRelease = false, bool $developmentOnly = false, array $additionalPackages = []): array
    {
        if (PHP_SAPI !== 'cli') {
            throw new ModulePackageException('MODULE_RELEASE_PREPARATION_REQUIRED', 'Release preparation requires the deployment CLI.');
        }
        $roots = [];
        foreach ($resolver->all() as $plugin) {
            $roots += $plugin->moduleRoots;
        }
        if ($selectedModuleKeys !== null) {
            $selected = [];
            foreach ($selectedModuleKeys as $key) {
                $selected[$key] = $roots[$key] ?? throw new ModulePackageException('MODULE_APPROVED_SOURCE_REQUIRED', 'Selected Module has no admitted source.');
            }
            $roots = $selected;
        }
        return $this->withLock(function () use ($roots, $resolver, $installed, $clients, $consume, $publicRelease, $developmentOnly, $additionalPackages): array {
            if ($developmentOnly && ($publicRelease || env('APP_ENV') !== 'development' || env('APP_DEBUG') !== true)) {
                throw new ModulePackageException('MODULE_RUNTIME_MUTATION_DISABLED', 'Development dependencies require debug mode.');
            }
            $prepared = $this->prepare($roots, $resolver, $installed, $clients, publicRelease: $publicRelease, developmentOnly: $developmentOnly, additionalPackages: $additionalPackages);
            return $consume === null ? $prepared : $consume($prepared);
        });
    }

    /** Source has already entered the existing quarantine; shared workspace globs no longer select it.
     * @param array<string,string> $moduleRoots Module key => quarantined backend root.
     */
    public function remove(array $moduleRoots): array
    {
        if (PHP_SAPI !== 'cli') {
            throw new ModulePackageException('MODULE_RELEASE_PREPARATION_REQUIRED', 'Module dependency removal requires the existing CLI worker.');
        }
        return $this->withLock(function () use ($moduleRoots): array {
            $project = dirname($this->serverRoot);
            $composerPath = $this->serverRoot . '/composer.json';
            $composer = $this->json($composerPath);
            $originalComposer = $composer;
            $names = [];
            $devNames = [];
            $repositories = [];
            $clients = [];
            foreach ($moduleRoots as $key => $root) {
                $package = $this->json($root . '/composer.json');
                $manifest = (new ManifestLoader())->load($root)->data;
                $name = $package['name'];
                $devName = 'peanut-module-dev/' . $key;
                $names[] = $name;
                $names[] = $devName;
                $devNames[] = $devName;
                unset($composer['require'][$name], $composer['require-dev'][$devName]);
                $relative = rtrim(ModuleHostLayoutFactory::pathLayout()->backendRelativePath(ModuleKey::fromString($key)), '/');
                $repositories[] = substr($relative, strlen('server/'));
                foreach (ModuleFrontendLayout::contributions($manifest['frontend'] ?? [], $key) as $contribution) {
                    $client = explode('/', $contribution['root'])[0];
                    $clients[$client][] = substr($contribution['root'], strlen($client) + 1);
                }
            }
            $existing = $composer['repositories'] ?? [];
            $retained = array_filter($existing, static fn(mixed $repository): bool => !is_array($repository)
                || (!(($repository['type'] ?? null) === 'path' && in_array($repository['url'] ?? null, $repositories, true))
                    && !(($repository['type'] ?? null) === 'package' && in_array($repository['package']['name'] ?? null, $devNames, true))));
            $composer['repositories'] = array_is_list($existing) ? array_values($retained) : $retained;
            if (($composer['require-dev'] ?? null) === []
                && array_intersect($devNames, array_keys($originalComposer['require-dev'] ?? [])) !== []) {
                unset($composer['require-dev']);
            }
            $composerChanged = $composer !== $originalComposer;
            $lock = $this->json($this->serverRoot . '/composer.lock');
            $locked = array_column([...$lock['packages'], ...($lock['packages-dev'] ?? [])], 'name');
            $updates = array_values(array_intersect($names, $locked));
            $installedPath = $this->serverRoot . '/vendor/composer/installed.php';
            $needsInstall = !is_file($installedPath);
            if (!$needsInstall) {
                $native = require $installedPath;
                InstalledVersions::reload($native);
                foreach ($names as $name) {
                    if (InstalledVersions::isInstalled($name)) { $needsInstall = true; }
                }
                $expected = [...$lock['packages'], ...(($native['root']['dev'] ?? false) ? ($lock['packages-dev'] ?? []) : [])];
                foreach ($expected as $package) {
                    if (!InstalledVersions::isInstalled($package['name'])
                        || InstalledVersions::getPrettyVersion($package['name']) !== $package['version']) {
                        $needsInstall = true;
                        break;
                    }
                    $directory = InstalledVersions::getInstallPath($package['name']);
                    if ($directory !== null && !is_dir($directory)) { $needsInstall = true; break; }
                }
            }
            $operations = [];
            // Before changing any source manifest, diagnose exactly the native tools this removal needs.
            $this->assertNativeToolchainReady(array_keys($clients), $composerChanged || $updates !== [] || $needsInstall);
            if ($composerChanged) { $this->write($composerPath, $composer); }
            if ($composerChanged || $updates !== []) {
                $operations[] = $this->run(['composer', 'update', ...($updates === [] ? ['--lock'] : $updates),
                    '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--no-progress', '--no-scripts'], $this->serverRoot);
                $this->refreshAutoload();
            } elseif ($needsInstall) {
                $operations[] = $this->run(['composer', 'install', '--no-interaction', '--no-progress', '--no-scripts'], $this->serverRoot);
                $this->refreshAutoload();
            }
            foreach ($clients as $client => $modules) {
                $directory = $project . '/' . $client;
                $path = $directory . '/pnpm-workspace.yaml';
                $source = (string) file_get_contents($path);
                foreach ($modules as $module) {
                    $source = preg_replace('/^[ \t]*-[ \t]*[\'\"]?' . preg_quote($module, '/') . '[\'\"]?[ \t]*(?:#[^\n]*)?\r?\n/m', '', $source);
                }
                if (file_put_contents($path, $source) === false) {
                    throw new ModulePackageException('MODULE_DEPENDENCY_MANIFEST_WRITE_FAILED', 'Cannot update native pnpm workspace configuration.');
                }
                $operations[] = $this->run(['pnpm', 'install', '--prod=false', '--no-frozen-lockfile', '--strict-peer-dependencies', '--ignore-scripts'], $directory);
            }
            return ['status' => 'dependencies-removed', 'operations' => $operations,
                'frontend_adoption' => $this->adoptFrontend(array_keys($clients))];
        });
    }

    private function withLock(\Closure $operation): array
    {
        $project = dirname($this->serverRoot);
        $directory = $project . '/.local';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new ModulePackageException('MODULE_DEPENDENCIES_UNAVAILABLE', 'Application local directory is unavailable.');
        }
        $lock = fopen($directory . '/module-dependencies.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) { fclose($lock); }
            throw new ModulePackageException('MODULE_DEPENDENCIES_BUSY', 'Another operation is updating application dependency manifests or locks.');
        }
        try {
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function prepare(array $moduleRoots, ModuleLockResolver $resolver, array $installed, ?array $releaseClients = null, bool $verifyOnly = false, bool $publicRelease = false, bool $developmentOnly = false, array $additionalPackages = []): array
    {
        $project = dirname($this->serverRoot);
        $known = [];
        foreach ($resolver->all() as $descriptor) {
            foreach ($descriptor->moduleRoots as $key => $root) {
                $known[$key] = (new ManifestLoader())->load($root)->data['version'];
            }
        }
        $composerPath = $this->serverRoot . '/composer.json';
        $composer = $this->json($composerPath);
        $localCore = (PHP_SAPI !== 'cli' || $verifyOnly) ? $this->localCoreProjection() : null;
        $composerNames = [];
        foreach ($additionalPackages as $name) {
            if (!$developmentOnly || !is_string($name) || !preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $name)) {
                throw new ModulePackageException('MODULE_DEPENDENCY_INVALID', 'Invalid development Composer package.');
            }
            $composerNames[$name] = true;
        }
        $runtimeRequirements = [];
        $clients = [];
        $optional = [];
        $standalone = \think\facade\Config::get('deployment.mode') === 'standalone';
        foreach ($releaseClients ?? [] as $client) {
            if ($standalone && $client === 'platform') { continue; }
            $clients[$client] = ['manifest' => $this->json($project . '/' . $client . '/package.json'), 'modules' => [], 'optional' => []];
        }
        foreach ($moduleRoots as $key => $root) {
            $manifest = (new ManifestLoader())->load($root)->data;
            foreach (['dependencies', 'optional_dependencies'] as $field) {
                foreach ($manifest[$field] ?? [] as $dependency) {
                    $required = $dependency['module_key'];
                    $version = isset($moduleRoots[$required]) ? ($known[$required] ?? null) : ($installed[$required]['version'] ?? null);
                    $reason = match (true) {
                        !isset($known[$required]) => 'MODULE_APPROVED_SOURCE_REQUIRED',
                        $version === null => 'MODULE_NOT_INSTALLED',
                        !Semver::satisfies($version, $dependency['version']) => 'MODULE_VERSION_UNSATISFIED',
                        !isset($moduleRoots[$required]) && ($installed[$required]['status'] ?? null) !== 'active' => 'MODULE_NOT_ACTIVE',
                        default => null,
                    };
                    if ($field === 'dependencies' && $reason !== null) {
                        throw new ModulePackageException('MODULE_REQUIRED_DEPENDENCY_UNAVAILABLE', "{$key} requires {$required} {$dependency['version']}: {$reason}. Install a compatible package from an explicitly approved source first.");
                    }
                    if ($field === 'optional_dependencies') {
                        $optional[] = ['module_key' => $key, 'dependency' => $required, 'available' => $reason === null, 'unavailable_reason' => $reason];
                    }
                }
            }
            $package = $this->json($root . '/composer.json');
            $runtimeRequirements[] = [$package['name'] => $package['version']];
            $requirements = $package['require'] ?? [];
            if ($localCore !== null && isset($requirements['peanut-admin/core'])) {
                $range = $localCore[$package['name']] ?? null;
                if (!is_string($range)) {
                    throw new ModulePackageException('MODULE_RELEASE_PREPARATION_REQUIRED', 'Prepare the selected local Module Core projection through the native dependency CLI.');
                }
                $requirements['peanut-admin/core'] = $range;
            }
            $runtimeRequirements[] = $requirements;
            $name = $package['name'];
            $relative = substr($root, strlen($this->serverRoot) + 1);
            $repository = ['type' => 'path', 'url' => $relative, 'options' => ['symlink' => false]];
            $repositories = $composer['repositories'] ?? [];
            $registered = false;
            foreach ($repositories as $index => $existing) {
                if (is_array($existing) && ($existing['type'] ?? null) === 'path' && ($existing['url'] ?? null) === $relative) {
                    $composer['repositories'][$index]['options']['symlink'] = false;
                    $registered = true;
                }
            }
            if (!$registered) {
                // Composer checks explicit application repositories before its public default registry.
                $composer['repositories'] = array_is_list($repositories)
                    ? [$repository, ...$repositories]
                    : ['module-' . $key => $repository, ...$repositories];
            }
            // The module itself is a native package node, so upgrades replace that node's requirements.
            // Its own version is authoritative here; module.json has an independently versioned protocol.
            $composer['require'][$name] = $package['version'];
            $composerNames[$name] = true;
            // Composer does not inherit a dependency's require-dev. A native local-only metapackage
            // carries those requirements as a root development node without overwriting host dev ranges.
            $devName = 'peanut-module-dev/' . $key;
            $devRequirements = $package['require-dev'] ?? [];
            if ($devRequirements !== [] || isset($composer['require-dev'][$devName])) {
                $metadata = ['type' => 'package', 'canonical' => true, 'package' => [
                    'name' => $devName, 'version' => $package['version'], 'type' => 'metapackage',
                    'require' => $devRequirements === [] ? new \stdClass() : $devRequirements,
                ]];
                $found = false;
                foreach ($composer['repositories'] ?? [] as $index => $existing) {
                    if (is_array($existing) && ($existing['type'] ?? null) === 'package'
                        && ($existing['package']['name'] ?? null) === $devName) {
                        if (($existing['package']['type'] ?? null) !== 'metapackage') {
                            throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', "Reserved local development node {$devName} conflicts with an application package.");
                        }
                        $composer['repositories'][$index] = $metadata;
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    if (isset($composer['require'][$devName]) || isset($composer['require-dev'][$devName])) {
                        throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', "Reserved local development node {$devName} already has an application source.");
                    }
                    $repositories = $composer['repositories'] ?? [];
                    $composer['repositories'] = array_is_list($repositories)
                        ? [$metadata, ...$repositories] : ['module-dev-' . $key => $metadata, ...$repositories];
                }
                $composer['require-dev'][$devName] = $package['version'];
                $composerNames[$devName] = true;
            }
            foreach (ModuleFrontendLayout::contributions($manifest['frontend'] ?? [], $key) as $contribution) {
                $client = explode('/', $contribution['root'])[0];
                if ($standalone && $client === 'platform') { continue; }
                if ($releaseClients !== null && !in_array($client, $releaseClients, true)) { continue; }
                if (PHP_SAPI !== 'cli' || $verifyOnly) {
                    $clients[$client] = [];
                    continue;
                }
                $directory = $project . '/' . $client;
                $clientPackage = $this->json($project . '/' . $contribution['root'] . '/package.json');
                $local = substr($contribution['root'], strlen($client) + 1);
                $clients[$client] ??= ['manifest' => $this->json($directory . '/package.json'), 'modules' => [], 'optional' => []];
                $clients[$client]['modules'][] = $local;
                foreach ($clientPackage['optionalDependencies'] ?? [] as $optionalName => $range) {
                    $clients[$client]['optional'][] = ['module' => $local, 'package' => $optionalName, 'range' => $range];
                }
                // All dependency categories remain in the real workspace package, including dev/peer/optional.
                // Root dependencies are left intact for the native solver to evaluate alongside them.
            }
        }
        if (PHP_SAPI !== 'cli' || $verifyOnly) {
            foreach ($runtimeRequirements as $requirements) {
                PackageCheck::assertComposerRequirements($requirements);
            }
            if ($verifyOnly) {
                $developmentCli = PHP_SAPI === 'cli' && app()->isDebug()
                    && app()->config->get('peanut.environment') === 'development'
                    && !file_exists($this->serverRoot . '/.peanut/release-identity.json')
                    && !is_link($this->serverRoot . '/.peanut/release-identity.json');
                $this->assertPreparedPathMirrors($moduleRoots, $composer, $developmentCli ? ($localCore ?? []) : []);
            }
            $frontend = [];
            foreach (array_keys($clients) as $client) {
                if ($developmentOnly && ($developmentCli ?? false)) {
                    // Vite consumes the workspace directly during reviewed development reconciliation.
                    if (!is_file($project . '/' . $client . '/package.json') || !is_dir($project . '/' . $client . '/node_modules')) {
                        throw new ModulePackageException('MODULE_RELEASE_PREPARATION_REQUIRED', "Install development dependencies for {$client}.");
                    }
                    continue;
                }
                $publicEntry = $this->frontendEntry($client, true);
                $entry = is_file($project . '/' . $publicEntry) ? $publicEntry : $this->frontendEntry($client);
                if (!is_file($project . '/' . $entry)) {
                    throw new ModulePackageException('MODULE_RELEASE_PREPARATION_REQUIRED', 'Prepare the selected Module frontend through scripts/deploy-update.sh --prepare-release before HTTP installation.');
                }
                $this->verifyPublicBuild($entry);
                $frontend[$client] = ['entry' => $entry];
            }
            return ['status' => 'dependencies-already-installed', 'operations' => [], 'optional_modules' => $optional, 'optional_packages' => [], 'frontend_adoption' => $frontend];
        }
        $operations = [];
        $optionalPackages = [];
        // Native scoped doctor must reject missing tools before any Composer/client manifest writes.
        $this->assertNativeToolchainReady(array_keys($clients), $composerNames !== []);
        $this->write($composerPath, $composer);
        if ($composerNames !== []) {
            $operations[] = $this->run(['composer', 'update', ...array_keys($composerNames), '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--no-progress', '--no-scripts'], $this->serverRoot);
            if ($this->localCoreSelection() === null) {
                $stale = [];
                $this->assertPreparedPathMirrors($moduleRoots, $composer, [], $stale);
                if ($stale !== []) {
                    $operations[] = $this->run(['composer', 'reinstall', ...$stale, '--no-interaction', '--no-progress', '--no-scripts'], $this->serverRoot);
                }
            }
        }
        $this->refreshAutoload();
        foreach ($clients as $client => $plan) {
            $directory = $project . '/' . $client;
            $path = $directory . '/package.json';
            $this->pnpmWorkspaces($directory, $plan['modules']);
            $this->write($path, $plan['manifest']);
            $operations[] = $this->run(['pnpm', 'install', '--prod=false', '--no-frozen-lockfile', '--strict-peer-dependencies', '--ignore-scripts'], $directory);
            foreach ($plan['optional'] as $dependency) {
                $present = is_dir($directory . '/' . $dependency['module'] . '/node_modules/' . $dependency['package'])
                    || is_dir($directory . '/node_modules/' . $dependency['package']);
                $optionalPackages[] = $dependency + ['client' => $client, 'installed' => $present,
                    'unavailable_reason' => $present ? null : 'OPTIONAL_PACKAGE_NOT_INSTALLED'];
            }
        }
        $frontend = $this->adoptFrontend($developmentOnly ? [] : array_keys($clients), $publicRelease);
        return ['status' => 'dependencies-installed', 'operations' => $operations, 'optional_modules' => $optional, 'optional_packages' => $optionalPackages, 'frontend_adoption' => $frontend];
    }

    /**
     * Composer's installed version/lock cannot identify changes inside a mirrored path package.
     * The preflight is read-only and limited to explicit selected Module source roots; routine
     * HTTP admission must not hash the full Module tree for every request.
     *
     * @param array<string,string> $moduleRoots
     * @param array<string,mixed> $composer
     * @param array<string,?string> $localCore
     */
    private function assertPreparedPathMirrors(array $moduleRoots, array $composer, array $localCore, ?array &$stale = null): void
    {
        $repositories = $composer['repositories'] ?? [];
        if (!is_array($repositories)) {
            throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', 'Composer repositories are invalid.');
        }
        foreach ($moduleRoots as $key => $root) {
            $package = $this->json($root . '/composer.json');
            $name = $package['name'] ?? null;
            if (!is_string($name) || preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#D', $name) !== 1) {
                throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', 'Module Composer package name is invalid.');
            }
            $relative = substr($root, strlen($this->serverRoot) + 1);
            $mirroredPath = false;
            foreach ($repositories as $repository) {
                if (is_array($repository)
                    && ($repository['type'] ?? null) === 'path'
                    && ($repository['url'] ?? null) === $relative
                    && ($repository['options']['symlink'] ?? false) === false) {
                    $mirroredPath = true;
                    break;
                }
            }
            if (!$mirroredPath) {
                continue;
            }
            $source = $root . '/src';
            $target = $this->serverRoot . '/vendor/' . $name . '/src';
            // The native local Core installer links the exact locked module directory.
            $installed = dirname($target);
            if (isset($localCore[$name]) && is_link($installed) && realpath($installed) === $root
                && is_dir($source) && realpath($source) === $source && realpath($target) === $source) {
                continue;
            }
            if (is_link($root) || is_link(dirname($target)) || is_link(dirname($source))
                || is_link($target) || !is_dir($source) || !is_dir($target)
                || realpath($source) !== $source || realpath($target) !== $target
                || self::preparedMirrorDigests($source) !== self::preparedMirrorDigests($target)) {
                if ($stale !== null && !is_link($installed) && realpath($source) === $source && realpath($target) === $target) {
                    $stale[] = $name;
                    continue;
                }
                throw new ModulePackageException(
                    'MODULE_DEPENDENCY_SOURCE_MIRROR_CHANGED',
                    "Selected Module {$key} differs from its installed Composer path mirror. Reprepare the selected locked package dependencies.",
                );
            }
        }
    }

    /** @return array<string,string> */
    private static function preparedMirrorDigests(string $directory): array
    {
        $result = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            if ($file->isLink() || (!$file->isFile() && !$file->isDir())) {
                throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_MIRROR_CHANGED', 'Composer path mirror contains an unsafe entry.');
            }
            if ($file->isFile()) {
                $digest = hash_file('sha256', $file->getPathname());
                if (!is_string($digest)) {
                    throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_MIRROR_CHANGED', 'Composer path mirror cannot be hashed.');
                }
                $result[substr($file->getPathname(), strlen($directory) + 1)] = $digest;
            }
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    private function frontendEntry(string $client, bool $publicRelease = false): string
    {
        return match ($client) {
            'web' => 'server/public/admin/index.html',
            'platform' => 'server/public/platform/index.html',
            'pc' => $publicRelease ? 'server/public/pc/index.html' : 'pc/.output/server/index.mjs',
            'uniapp' => $publicRelease ? 'server/public/mobile/index.html' : 'uniapp/dist/build/h5/index.html',
            default => throw new ModulePackageException('MODULE_FRONTEND_ADOPTION_REQUIRED', 'The required client has no Module contribution reader.'),
        };
    }

    /** Build the clients whose native entries consume the selected Module contributions. */
    private function adoptFrontend(array $clients, bool $publicRelease = false): array
    {
        // Every package changes modules.lock, including backend-only packages.
        // Catalog activation reads its source hashes before any client is required.
        $project = dirname($this->serverRoot);
        $results = ['api-contracts' => $this->run(['php', '-d', 'zend.exception_ignore_args=1',
            $project . '/scripts/generate-api-contracts.php', '--application-root=' . $project], $project)];
        if ($clients === []) { return $results; }
        if (array_diff($clients, ['web', 'platform', 'pc', 'uniapp']) !== []) {
            throw new ModulePackageException('MODULE_FRONTEND_ADOPTION_REQUIRED', 'The required client has no Module contribution reader.',
                details: ['pending_actions' => ['frontend_module_assembly', 'frontend_build', 'frontend_adoption']]);
        }
        $edition = (string) app()->config->get('deployment.mode', '');
        if (!in_array($edition, ['standalone', 'multi-tenant'], true)) {
            throw new ModulePackageException('MODULE_FRONTEND_EDITION_REQUIRED', 'The application deployment Edition is required for the native admin build.');
        }
        $selection = $this->localCoreSelection();
        if ($selection !== null) {
            // Native dependency installs replace ignored links; restore the explicit source before building consumers.
            $results['local-web-core'] = $this->run([$project . '/scripts/local-core-web', 'link',
                '--core-dir', $selection['web_core_dir'], '--client', implode(',', $clients)], $project);
        }
        foreach ($clients as $client) {
            $entry = $this->frontendEntry($client, $publicRelease);
            $target = $project . '/' . dirname($entry);
            if (str_starts_with($entry, 'server/public/')) {
                if (is_link($this->serverRoot . '/public') || is_link($target) || (file_exists($target) && !is_dir($target))) {
                    throw new ModulePackageException('MODULE_FRONTEND_TARGET_INVALID', 'The application static destination must be an ordinary directory.');
                }
            }
            [$key, $command] = match ($client) {
                'web' => ['admin-web', ['pnpm', 'run', 'build', '--mode', $edition, '--outDir', $target, '--emptyOutDir']],
                'platform' => ['platform-web', ['pnpm', 'run', 'build', '--outDir', $target, '--emptyOutDir']],
                'pc' => ['pc-web', ['pnpm', 'run', $publicRelease ? 'generate:release' : 'build']],
                default => ['uniapp', $publicRelease
                    ? ['pnpm', 'run', 'build:h5', '--outDir', $target]
                    : ['pnpm', 'run', 'build:h5']],
            };
            // Vite/Nuxt copy public inputs verbatim, including dotfiles and linked file contents.
            $publicInput = $project . '/' . $client . ($client === 'uniapp' ? '/static' : '/public');
            if (file_exists($publicInput) || is_link($publicInput)) {
                $this->verifyPublicAssets($publicInput);
            }
            $result = $this->run($command, dirname($this->serverRoot) . '/' . $client);
            $this->verifyPublicBuild($entry);
            if (!is_file(dirname($this->serverRoot) . '/' . $entry)) {
                throw new ModulePackageException('MODULE_FRONTEND_ADOPTION_REQUIRED', "The native {$key} build did not produce its application entry.");
            }
            $results[$key] = $result + [($client === 'web' ? 'static_entry' : 'runtime_entry') => $entry];
        }
        return $results;
    }

    private function verifyPublicBuild(string $entry): void
    {
        $publicOutput = $entry === 'pc/.output/server/index.mjs' ? 'pc/.output/public' : dirname($entry);
        $this->verifyPublicAssets(dirname($this->serverRoot) . '/' . $publicOutput, built: true);
    }

    private function verifyPublicAssets(string $directory, bool $built = false): void
    {
        if (!is_dir($directory) || realpath($directory) !== $directory) {
            throw new ModulePackageException('MODULE_FRONTEND_PUBLIC_PATH_INVALID', 'Public asset directory must be an ordinary build path.');
        }
        $seen = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($directory) + 1);
            $key = mb_convert_case($path, MB_CASE_FOLD, 'UTF-8');
            $name = $file->getFilename();
            $viteManifest = $built && (($path === '.vite' && $file->isDir())
                || ($file->isFile() && in_array($path, ['.vite/manifest.json', '.vite/manifest.json.gz'], true)));
            if (isset($seen[$key]) || $file->isLink() || (!$file->isDir() && (!$file->isFile() || lstat($file->getPathname())['nlink'] !== 1))
                || strtolower($name) === 'node_modules' || (!$viteManifest && (str_starts_with($name, '.') || str_starts_with($path, '.vite/')))) {
                throw new ModulePackageException('MODULE_FRONTEND_PUBLIC_ASSET_INVALID', 'Build contains an unsafe public asset: ' . $path);
            }
            $seen[$key] = true;
        }
    }

    /** Composer ran in a child process; this invocation must see its newly installed package mappings. */
    private function refreshAutoload(): void
    {
        $vendor = realpath($this->serverRoot . '/vendor');
        foreach (ClassLoader::getRegisteredLoaders() as $path => $loader) {
            if (realpath($path) !== $vendor) { continue; }
            foreach (require $vendor . '/composer/autoload_psr4.php' as $prefix => $directories) {
                $loader->setPsr4($prefix, $directories);
            }
            foreach (require $vendor . '/composer/autoload_namespaces.php' as $prefix => $directories) {
                $loader->set($prefix, $directories);
            }
            $loader->addClassMap(require $vendor . '/composer/autoload_classmap.php');
            $files = $vendor . '/composer/autoload_files.php';
            if (is_file($files)) {
                foreach (require $files as $identifier => $file) {
                    if (!isset($GLOBALS['__composer_autoload_files'][$identifier])) {
                        $GLOBALS['__composer_autoload_files'][$identifier] = true;
                        (static function (string $path): void { require $path; })($file);
                    }
                }
            }
            InstalledVersions::reload(require $vendor . '/composer/installed.php');
            return;
        }
        throw new ModulePackageException('MODULE_DEPENDENCY_AUTOLOAD_UNAVAILABLE', 'The current application Composer loader is unavailable after dependency installation.');
    }

    /** Preserve existing pnpm settings and workspace entries; only append admitted module directories. */
    private function pnpmWorkspaces(string $directory, array $modules): void
    {
        $path = $directory . '/pnpm-workspace.yaml';
        $source = is_file($path) ? (string) file_get_contents($path) : '';
        if ($source !== '' && !str_ends_with($source, "\n")) { $source .= "\n"; }
        $entries = '';
        foreach (array_unique($modules) as $module) {
            if (preg_match('/^\s*-\s*[\'\"]?' . preg_quote($module, '/') . '[\'\"]?\s*$/m', $source) === 1) {
                continue;
            }
            $entries .= '  - ' . json_encode($module, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        }
        if ($entries === '') { return; }
        if (preg_match('/^packages:[ \t]*(?:#[^\n]*)?$/m', $source) === 1) {
            $next = preg_replace('/^(packages:[ \t]*(?:#[^\n]*)?\n)/m', '$1' . $entries, $source, 1);
        } elseif (preg_match('/^packages:/m', $source) === 1) {
            throw new ModulePackageException('MODULE_WORKSPACE_CONFIGURATION_REQUIRED', 'Existing pnpm packages configuration must use the native block-list form before adding Module workspaces.');
        } else {
            $next = "packages:\n" . $entries . $source;
        }
        if (file_put_contents($path, $next) === false) {
            throw new ModulePackageException('MODULE_DEPENDENCY_MANIFEST_WRITE_FAILED', 'Cannot update native pnpm workspace configuration.');
        }
    }

    private function write(string $path, array $manifest): void
    {
        $text = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (file_put_contents($path, $text) === false) {
            throw new ModulePackageException('MODULE_DEPENDENCY_MANIFEST_WRITE_FAILED', "Cannot update {$path}.");
        }
    }

    private function json(string $path): array
    {
        if (!is_file($path)) {
            throw new ModulePackageException('MODULE_DEPENDENCY_MANIFEST_MISSING', "Dependency manifest is unavailable: {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data)) {
            throw new ModulePackageException('MODULE_DEPENDENCY_INVALID', "Dependency manifest must be an object: {$path}");
        }
        return $data;
    }

    private function localCoreSelection(): ?array
    {
        $project = dirname($this->serverRoot);
        $selectionPath = $project . '/.local/core-dev.json';
        if (file_exists($selectionPath) || is_link($selectionPath)) {
            $selection = $this->json($selectionPath);
            if (is_link($selectionPath) || ($selection['schema_version'] ?? null) !== 1
                || ($selection['application_root'] ?? null) !== realpath($project)) {
                throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', 'The local Core selection must belong to this application.');
            }
            foreach (['php_core_dir', 'web_core_dir', 'backend_env'] as $field) {
                $value = $selection[$field] ?? null;
                if (!is_string($value) || !str_starts_with($value, '/') || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
                    throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', 'The local Core selection requires absolute source and environment paths.');
                }
            }
            return $selection;
        }
        return null;
    }

    /** Read the existing native development projection; never resolve or install dependencies here. */
    private function localCoreProjection(): ?array
    {
        $selection = $this->localCoreSelection();
        if ($selection === null) { return null; }
        $source = $selection['php_core_dir'];
        $core = realpath(is_file($source . '/composer.json') ? $source : $source . '/packages/php');
        if ($core === false || realpath(InstalledVersions::getInstallPath('peanut-admin/core') ?? '') !== $core) {
            throw new ModulePackageException('MODULE_DEPENDENCY_SOURCE_CONFLICT', 'Installed Core must use the explicitly selected local source.');
        }
        $projection = $this->json(dirname($this->serverRoot) . '/.local/composer-core/composer.json');
        $packages = [];
        foreach ($projection['repositories'] ?? [] as $repository) {
            if (($repository['type'] ?? null) === 'package') {
                $package = $repository['package'];
                $packages[$package['name']] = $package['require']['peanut-admin/core'] ?? null;
            }
        }
        return $packages;
    }

    /** Use the APP's actual project-env protocol, not a second host/tool selector. */
    private function usesAutomaticEnvironment(string $project): bool
    {
        $source = $project . '/tools/toolchain.json';
        return is_file($source)
            && ($this->json($source)['execution']['protocol'] ?? null) === 'peanut.project-env.v2';
    }

    private function automaticEnvironmentPython(): string
    {
        $explicit = getenv('PEANUT_TOOL_PYTHON3');
        return is_string($explicit) && $explicit !== '' ? $explicit : 'python3';
    }

    private function automaticEnvironmentScope(string $tool): string
    {
        return match ($tool) {
            'php' => 'php',
            'composer', 'local-core-composer' => 'php,composer',
            'pnpm', 'local-core-web' => 'node,pnpm',
            default => throw new ModulePackageException('MODULE_DEPENDENCY_TOOLCHAIN_REQUIRED',
                'No declared project-env scope for the selected native dependency tool.'),
        };
    }

    /** Read-only, once-per-graph diagnosis before the first native manifest mutation. */
    private function assertNativeToolchainReady(array $clients, bool $composer): void
    {
        $project = dirname($this->serverRoot);
        if (!$this->usesAutomaticEnvironment($project)) {
            return; // Existing pre-v2 applications retain their explicit host/prepare/exec contract.
        }
        $tools = ['php'];
        if ($composer || $this->localCoreSelection() !== null) {
            $tools[] = 'composer';
        }
        if ($clients !== []) {
            $tools[] = 'node';
            $tools[] = 'pnpm';
        }
        $report = $this->execute([$this->automaticEnvironmentPython(),
            $project . '/scripts/project-env', '--root', $project, '--state-root', $project,
            '--tools', implode(',', $tools), 'doctor'], $project, 'project-env');
        $observed = json_decode($report['output'], true);
        if (!is_array($observed) || ($observed['status'] ?? null) !== 'ok'
            || ($observed['writes'] ?? null) !== false || !is_array($observed['tools'] ?? null)) {
            throw new ModulePackageException('MODULE_DEPENDENCY_TOOLCHAIN_REQUIRED',
                'The native project-env doctor did not confirm a read-only selected tool scope.');
        }
    }

    private function run(array $command, string $directory, ?string $stdin = null): array
    {
        $project = dirname($this->serverRoot);
        $tool = $command[0];
        $selection = $tool === 'composer' ? $this->localCoreSelection() : null;
        if ($selection !== null) {
            $command = [$project . '/scripts/local-core-composer', 'install',
                '--core-dir', $selection['php_core_dir'], '--backend-env', $selection['backend_env']];
            $tool = 'local-core-composer';
        }
        if ($this->usesAutomaticEnvironment($project)) {
            // Only this APP's native helper path maps to the declared tool scope; keep argv unchanged.
            if ($tool === $project . '/scripts/local-core-web') {
                $tool = 'local-core-web';
            }
            // Same public invocation as CLI v2; prepare/reuse exactly once in this native run.
            return $this->execute([$this->automaticEnvironmentPython(),
                $project . '/scripts/project-env', '--root', $project, '--state-root', $project,
                '--tools', $this->automaticEnvironmentScope($tool), 'run', '--', ...$command],
                $directory, $tool, $stdin);
        }
        // Historical APPs still bind the original private host and explicit prepared state.
        $host = $this->json($project . '/.local/toolchain/host.json');
        $python = $host['commands']['python3'] ?? null;
        if (!is_array($python) || !is_string($python[0] ?? null) || !str_starts_with($python[0], '/')) {
            throw new ModulePackageException('MODULE_DEPENDENCY_TOOLCHAIN_REQUIRED', 'Register the application Python command with project-env before installing module dependencies.');
        }
        $runner = [...$python, $project . '/scripts/project-env', '--root', $project];
        $this->execute([...$runner, 'prepare'], $project, 'project-env');
        return $this->execute([...$runner, 'exec', '--', ...$command], $directory, $tool, $stdin);
    }

    private function execute(array $command, string $directory, string $tool, ?string $stdin = null): array
    {
        $output = tmpfile();
        if ($output === false) { throw new ModulePackageException('MODULE_DEPENDENCIES_UNAVAILABLE', 'Cannot capture native dependency output.'); }
        $input = null;
        try {
            if ($stdin !== null) {
                $input = tmpfile();
                if ($input === false || fwrite($input, $stdin) !== strlen($stdin) || !rewind($input)) {
                    throw new ModulePackageException('MODULE_DEPENDENCY_PROCESS_FAILED', 'Cannot prepare native operation input.');
                }
            }
            $process = proc_open($command,
                [0 => $input ?? ['file', '/dev/null', 'r'], 1 => $output, 2 => $output], $pipes, $directory);
            if (!is_resource($process)) {
                throw new ModulePackageException('MODULE_DEPENDENCY_PROCESS_FAILED', 'Cannot start the registered dependency tool.');
            }
            $exit = proc_close($process);
            rewind($output);
            $text = stream_get_contents($output);
            if ($exit !== 0) {
                throw new ModulePackageException('MODULE_DEPENDENCY_INSTALL_FAILED', "Native {$tool} dependency operation failed with exit {$exit}:\n{$text}", $exit,
                    details: ['tool' => $tool, 'exit_code' => $exit, 'directory' => $directory, 'output' => $text]);
            }
            return ['tool' => $tool, 'exit_code' => $exit, 'directory' => $directory, 'output' => $text];
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            fclose($output);
        }
    }
}
