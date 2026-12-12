<?php

declare(strict_types=1);

namespace app\common\module;

use app\common\infrastructure\module\ModuleHostLayoutFactory;
use app\platform\exception\module\ModulePackageException;
use app\platform\validation\module\OpisManifestSchemaValidator;
use PeanutAdmin\Kernel\Module\StrictVersionConstraintMatcher;
use app\platform\value\module\ModuleFrontendLayout;
use PeanutAdmin\Kernel\Module\ManifestDocument;
use PeanutAdmin\Kernel\Module\ManifestLoader;
use PeanutAdmin\Kernel\Module\ManifestSchemaValidator;
use PeanutAdmin\Kernel\Module\ModuleHostLayout;
use PeanutAdmin\Kernel\Module\ModuleKey;
use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;

/** Validates package Module identity and all values derived from module.json. */
final readonly class PackageCheck
{
    private const COMPOSITION_HOST = 'peanut-admin/module-composition-host';

    private ModuleHostLayout $layout;
    private ManifestSchemaValidator $manifestValidator;

    public function __construct(private string $projectRoot, ?ManifestSchemaValidator $manifestValidator = null)
    {
        $this->layout = ModuleHostLayoutFactory::pathLayout();
        $this->manifestValidator = $manifestValidator ?? new OpisManifestSchemaValidator($this->moduleSchema());
    }

    /**
     * @return array{
     *   key:string,version:string,editions:list<string>,backend_relative:string,frontend_relative:?string,
     *   frontend_contributions:list<array{client_key:string,entry:string,root:string}>,
     *   manifest:ManifestDocument,dependencies:list<array{module_key:string,version:string}>,owned_tables:list<string>
     * }
     */
    public function inspect(string $moduleKey): array
    {
        try {
            $key = ModuleKey::fromString($moduleKey);
        } catch (\InvalidArgumentException $exception) {
            throw new ModulePackageException('MODULE_PACKAGE_MANIFEST_INVALID', 'Module key is invalid.', 0, $exception);
        }
        $backendRelative = rtrim($this->layout->backendRelativePath($key), '/');
        $backendRoot = $this->projectRoot . '/' . $backendRelative;
        $editions = self::editions($backendRoot);
        try {
            $manifest = (new ManifestLoader())->load($backendRoot);
            $this->manifestValidator->assertValid($manifest->object);
        } catch (\Throwable $exception) {
            throw new ModulePackageException('MODULE_PACKAGE_MANIFEST_INVALID', 'Module manifest validation failed.', 0, $exception);
        }
        if (($manifest->data['key'] ?? null) !== $moduleKey) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module key does not match its derived backend path.');
        }
        $backend = is_array($manifest->data['backend'] ?? null) ? $manifest->data['backend'] : null;
        $canonicalBackend = [
            'migrations' => ['database/migrations', 'directory'],
            'seeds' => ['database/seeds', 'directory'],
            'menus' => ['resources/menus.json', 'file'],
            'permissions' => ['resources/permissions.json', 'file'],
            'protected_resources' => ['resources/protected-resources.json', 'file'],
            'target_types' => ['resources/target-types.json', 'file'],
            'data_conditions' => ['resources/data-conditions.json', 'file'],
            'setting_definitions' => ['resources/setting-definitions.json', 'file'],
            'system_actors' => ['resources/system-actors.json', 'file'],
        ];
        if ($backend === null || array_key_exists('routes', $backend)) {
            throw new ModulePackageException('MODULE_PACKAGE_MANIFEST_INVALID', 'Module backend.routes is prohibited.');
        }
        foreach ($canonicalBackend as $field => [$path, $kind]) {
            if (!array_key_exists($field, $backend)) {
                continue;
            }
            if ($backend[$field] !== $path) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', "Module backend.{$field} is not canonical.");
            }
            $absolute = $backendRoot . '/' . $path;
            if (($kind === 'directory' && !is_dir($absolute)) || ($kind === 'file' && !is_file($absolute))) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISSING', "Module backend.{$field} source is unavailable.");
            }
        }
        if (array_key_exists('config_schema', $backend)) {
            $configRelative = $backend['config_schema'];
            if (!is_string($configRelative) || $configRelative === '' || str_contains($configRelative, "\0")
                || str_contains($configRelative, '\\') || str_starts_with($configRelative, '/')
                || preg_match('/^[A-Za-z]:/', $configRelative) === 1) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module backend.config_schema path is invalid.');
            }
            $configSegments = explode('/', $configRelative);
            if (array_intersect($configSegments, ['', '.', '..']) !== []) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module backend.config_schema path is invalid.');
            }
            $configProjectRoot = realpath($this->projectRoot);
            if ($configProjectRoot === false) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module backend.config_schema root is unavailable.');
            }
            $configModuleRoot = rtrim($configProjectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $backendRelative);
            $configCursor = rtrim($configProjectRoot, DIRECTORY_SEPARATOR);
            foreach ([...explode('/', $backendRelative), ...$configSegments] as $segment) {
                $configCursor .= DIRECTORY_SEPARATOR . $segment;
                if (is_link($configCursor)) {
                    throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module backend.config_schema path contains a link.');
                }
            }
            $configReal = realpath($configCursor);
            if ($configReal === false || !is_file($configReal)) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISSING', 'Module backend.config_schema source is unavailable.');
            }
            $configStat = lstat($configReal);
            if (realpath($configModuleRoot) !== $configModuleRoot || $configReal !== $configCursor
                || !str_starts_with($configReal, $configModuleRoot . DIRECTORY_SEPARATOR)
                || !is_array($configStat) || $configStat['nlink'] !== 1) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module backend.config_schema is outside its ordinary Module files.');
            }
        }
        try {
            $moduleLayout = ModuleHostLayoutFactory::fromModuleRoots([$moduleKey => $backendRoot]);
            $phpNamespace = $moduleLayout->backendNamespace($key);
        } catch (\InvalidArgumentException $exception) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module PHP namespace declaration is not canonical.', 0, $exception);
        }
        $provider = $backend['provider'] ?? null;
        if (!is_string($provider) || $provider !== $phpNamespace . 'ModuleProvider') {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module provider namespace is not canonical.');
        }
        $route = $backendRoot . '/route/app.php';
        if ((file_exists($route) || is_link($route)) && (!is_file($route) || is_link($route))) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_MISMATCH', 'Module route contribution is invalid.');
        }

        $frontend = is_array($manifest->data['frontend'] ?? null) ? $manifest->data['frontend'] : [];
        try {
            $frontendContributions = ModuleFrontendLayout::contributions($frontend, $moduleKey);
        } catch (\InvalidArgumentException $exception) {
            throw new ModulePackageException('MODULE_PACKAGE_FRONTEND_ENTRY_MISMATCH', $exception->getMessage(), 0, $exception);
        }
        foreach ($frontendContributions as $contribution) {
            $absoluteRoot = $this->projectRoot . '/' . $contribution['root'];
            $absoluteEntry = $this->projectRoot . '/' . $contribution['entry'];
            $package = $absoluteRoot . '/package.json';
            if (!is_dir($absoluteRoot) || is_link($absoluteRoot)
                || !is_file($absoluteEntry) || is_link($absoluteEntry)
                || !is_file($package) || is_link($package)) {
                throw new ModulePackageException(
                    'MODULE_PACKAGE_FRONTEND_ENTRY_MISSING',
                    'Module frontend contribution is incomplete: ' . $contribution['client_key'],
                );
            }
        }
        $frontendRelative = null;
        foreach ($frontendContributions as $contribution) {
            if ($contribution['client_key'] === 'admin-web') {
                $frontendRelative = $contribution['root'];
            }
        }

        $catalog = is_array($manifest->data['catalog'] ?? null) ? $manifest->data['catalog'] : [];
        $permissions = [];
        foreach ($catalog['permissions'] ?? [] as $permission) {
            $permissionKey = is_array($permission) ? ($permission['key'] ?? null) : null;
            if (!is_string($permissionKey) || !str_starts_with($permissionKey, $moduleKey . '.')) {
                throw new ModulePackageException(
                    'MODULE_PACKAGE_PERMISSION_NOT_NAMESPACED',
                    'Every Module permission key must use its Module key namespace.',
                );
            }
            $permissions[$permissionKey] = true;
        }
        foreach ($catalog['menus'] ?? [] as $menu) {
            $required = is_array($menu) ? ($menu['required_permission'] ?? null) : null;
            if ($required !== null && (!is_string($required) || !isset($permissions[$required]))) {
                throw new ModulePackageException(
                    'MODULE_PACKAGE_PERMISSION_REFERENCE_INVALID',
                    'Module menu permission must reference a declared namespaced permission.',
                );
            }
        }

        $dependencies = [];
        foreach ($manifest->data['dependencies'] ?? [] as $dependency) {
            if (!is_array($dependency) || !is_string($dependency['module_key'] ?? null)
                || !is_string($dependency['version'] ?? null)) {
                throw new ModulePackageException('MODULE_PACKAGE_DEPENDENCY_INVALID', 'Module dependency is invalid.');
            }
            $dependencies[] = [
                'module_key' => $dependency['module_key'],
                'version' => $dependency['version'],
            ];
        }

        return [
            'key' => $moduleKey,
            'version' => (string) $manifest->data['version'],
            'editions' => $editions,
            'backend_relative' => $backendRelative,
            'frontend_relative' => $frontendRelative,
            'frontend_contributions' => $frontendContributions,
            'manifest' => $manifest,
            'dependencies' => $dependencies,
            'owned_tables' => array_values((array) ($manifest->data['database']['owned_tables'] ?? [])),
        ];
    }

    /** Product Edition is native Composer metadata; the generic Core manifest schema stays reusable. @return list<string> */
    public static function editions(string $moduleRoot): array
    {
        $composer = json_decode((string) file_get_contents($moduleRoot . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $editions = $composer['extra']['peanut']['editions'] ?? null;
        if (!is_array($editions) || !array_is_list($editions) || $editions === []
            || array_filter($editions, static fn(mixed $edition): bool => !in_array($edition, ['standalone', 'multi-tenant'], true)) !== []
            || count(array_unique($editions)) !== count($editions)) {
            throw new ModulePackageException('MODULE_EDITION_DECLARATION_REQUIRED', 'Declare supported Editions in composer.json extra.peanut.editions.');
        }
        return $editions;
    }

    public static function compositionHostRequirement(string $moduleRoot): ?string
    {
        $composer = json_decode((string) file_get_contents($moduleRoot . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        return $composer['require'][self::COMPOSITION_HOST] ?? null;
    }

    public static function compositionHostVersion(string $composerBytes): ?string
    {
        $composer = json_decode($composerBytes, true, 512, JSON_THROW_ON_ERROR);
        return $composer['provide'][self::COMPOSITION_HOST] ?? null;
    }

    public static function assertCompositionHost(string $moduleKey, string $requirement, ?string $version): void
    {
        if ($version === null) {
            throw new ModulePackageException('MODULE_HOST_CAPABILITY_MISSING',
                "{$moduleKey} requires " . self::COMPOSITION_HOST . " {$requirement}, but the host does not provide it.");
        }
        if (!(new StrictVersionConstraintMatcher())->matches($version, $requirement)) {
            throw new ModulePackageException('MODULE_HOST_CAPABILITY_INCOMPATIBLE',
                "{$moduleKey} requires " . self::COMPOSITION_HOST . " {$requirement}, but the host provides {$version}.");
        }
    }

    public static function assertEdition(string $moduleRoot, string $edition): void
    {
        if (!in_array($edition, self::editions($moduleRoot), true)) {
            throw new ModulePackageException('MODULE_EDITION_UNSUPPORTED', 'The Module does not support the selected application Edition.');
        }
    }

    /** Native Composer metadata owns runtime requirement matching. @param array<string,string> $requirements */
    public static function assertComposerRequirements(array $requirements): void
    {
        $parser = new VersionParser();
        foreach ($requirements as $name => $range) {
            $satisfied = match (true) {
                $name === 'php' => Semver::satisfies(PHP_VERSION, $range),
                str_starts_with($name, 'ext-') => extension_loaded(substr($name, 4)) && is_string(phpversion(substr($name, 4)))
                    && Semver::satisfies(phpversion(substr($name, 4)), $range),
                default => (InstalledVersions::isInstalled($name) && InstalledVersions::satisfies($parser, $name, $range))
                    || ($name === 'peanut-admin/core'
                        && function_exists('env')
                        && env('APP_ENV', false) === 'development'
                        && InstalledVersions::isInstalled($name)
                        && str_starts_with((string) InstalledVersions::getPrettyVersion($name), 'dev-')),
            };
            if (!$satisfied) {
                throw new ModulePackageException('MODULE_RELEASE_PREPARATION_REQUIRED', "{$name} {$range} requires native dependency preparation through the deployment CLI.");
            }
        }
    }

    /**
     * @param array<string,array{version:string,dependencies:list<array{module_key:string,version:string}>}> $modules
     * @param array<string,string> $availableVersions
     * @param list<string> $preferredRoots Selected roots to visit first, without changing dependency edges.
     * @return list<string>
     */
    public function dependencyOrder(array $modules, array $availableVersions, array $preferredRoots = []): array
    {
        $matcher = new StrictVersionConstraintMatcher();
        $visiting = [];
        $visited = [];
        $ordered = [];
        $visit = function (string $key) use (&$visit, &$visiting, &$visited, &$ordered, $modules, $availableVersions, $matcher): void {
            if (isset($visited[$key])) {
                return;
            }
            if (isset($visiting[$key])) {
                throw new ModulePackageException('MODULE_PACKAGE_DEPENDENCY_CYCLE', 'Module package dependency cycle detected.');
            }
            $visiting[$key] = true;
            foreach ($modules[$key]['dependencies'] as $dependency) {
                $dependencyKey = $dependency['module_key'];
                $version = $modules[$dependencyKey]['version'] ?? $availableVersions[$dependencyKey] ?? null;
                if (!is_string($version)) {
                    throw new ModulePackageException(
                        'MODULE_PACKAGE_DEPENDENCY_MISSING',
                        "{$key} requires {$dependencyKey} {$dependency['version']}, but no approved version is available.",
                    );
                }
                if (!$matcher->matches($version, $dependency['version'])) {
                    throw new ModulePackageException(
                        'MODULE_PACKAGE_DEPENDENCY_INCOMPATIBLE',
                        "{$key} requires {$dependencyKey} {$dependency['version']}, but the available version is {$version}.",
                    );
                }
                if (isset($modules[$dependencyKey])) {
                    $visit($dependencyKey);
                }
            }
            unset($visiting[$key]);
            $visited[$key] = true;
            $ordered[] = $key;
        };
        $keys = array_keys($modules);
        sort($keys, SORT_STRING);
        // Root priority never overrides the prerequisite edges visited inside the DFS.
        foreach (array_unique([...$preferredRoots, ...$keys]) as $key) {
            if (isset($modules[$key])) {
                $visit($key);
            }
        }
        return $ordered;
    }

    /** Collect edge failures together, then check the remaining graph for cycles using the same admission rules. */
    public function dependencyDiagnostics(array $modules): array
    {
        $versions = array_map(static fn(array $module): string => $module['version'], $modules);
        $valid = $modules;
        $diagnostics = [];
        foreach ($modules as $key => $module) {
            $valid[$key]['dependencies'] = [];
            foreach ($module['dependencies'] as $dependency) {
                try {
                    $this->dependencyOrder([$key => ['version' => $module['version'], 'dependencies' => [$dependency]]], $versions);
                    $valid[$key]['dependencies'][] = $dependency;
                } catch (ModulePackageException $exception) {
                    $diagnostics[] = ['code' => $exception->errorCode, 'module_key' => $key,
                        'dependency' => $dependency, 'message' => $exception->getMessage()];
                }
            }
        }
        try {
            $this->dependencyOrder($valid, []);
        } catch (ModulePackageException $exception) {
            $diagnostics[] = ['code' => $exception->errorCode, 'message' => $exception->getMessage()];
        }
        return $diagnostics;
    }

    /**
     * Check only exact workspace pins between declared Module packages in the same client.
     * pnpm remains authoritative for ranges, aliases and non-Module dependencies.
     * @param array<string,array<string,string>> $sources owner => relative frontend root => verified project/stage root
     */
    public static function workspacePinConflicts(array $sources): array
    {
        $versions = $pins = $conflicts = [];
        foreach ($sources as $owner => $roots) {
            foreach ($roots as $relative => $root) {
                $path = $relative . '/package.json';
                // macOS temp roots can legitimately be aliases (/var -> /private/var).
                $base = realpath($root);
                $file = $base . '/' . $path;
                if ($base === false || !is_file($file) || realpath($file) !== $file) {
                    throw new ModulePackageException('MODULE_PACKAGE_FRONTEND_ENTRY_MISSING', $path);
                }
                $package = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
                $client = explode('/', $relative, 2)[0];
                if (is_string($package['name'] ?? null) && is_string($package['version'] ?? null)) {
                    $versions[$client][$package['name']] = $package['version'];
                }
                foreach (['dependencies', 'devDependencies'] as $section) {
                    foreach ($package[$section] ?? [] as $name => $spec) {
                        if (is_string($spec) && preg_match('/^workspace:(\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?)$/D', $spec, $match)) {
                            $pins[] = [$owner, $client, $path, $name, $match[1]];
                        }
                    }
                }
            }
        }
        foreach ($pins as [$owner, $client, $path, $name, $required]) {
            $actual = $versions[$client][$name] ?? null;
            if ($actual !== null && explode('+', $actual, 2)[0] !== $required) {
                $conflicts[] = ['code' => 'MODULE_WORKSPACE_PIN_CONFLICT', 'module_key' => $owner,
                    'path' => $path, 'symbol' => $name,
                    'detail' => "{$path} requires {$name}@workspace:{$required}, selected {$actual}. Update the consuming Module first."];
            }
        }
        return $conflicts;
    }

    private function moduleSchema(): string
    {
        $kernelRoot = dirname((new \ReflectionClass(\PeanutAdmin\Kernel\Module\ModuleProvider::class))->getFileName(), 3);
        return $kernelRoot . '/resources/schemas/module-manifest.schema.json';
    }
}
