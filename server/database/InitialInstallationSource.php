<?php

declare(strict_types=1);

/** First-install inputs; execution and migration history remain owned by ThinkPHP. */
final class InitialInstallationSource
{
    /** Initial sources belong to the instance snapshot, not a later template's baseline. */
    public static function migrationFiles(string $serverRoot): array
    {
        $serverRoot = rtrim($serverRoot, DIRECTORY_SEPARATOR);
        $projectRoot = dirname($serverRoot);
        if (\app\common\value\installation\ApplicationSourceIdentity::hasRuntime($serverRoot)) {
            \app\common\value\installation\ApplicationSourceIdentity::load($serverRoot);
            $manifestPath = $serverRoot . '/.peanut/application-manifest.json';
        } elseif (file_exists($serverRoot . '/.peanut/release-identity.json') || is_link($serverRoot . '/.peanut/release-identity.json')) {
            $identity = \app\common\value\installation\ServerReleaseIdentity::resolve($serverRoot);
            return array_map(
                static fn(array $file): string => $serverRoot . '/' . substr($file['path'], 7),
                array_values(array_filter($identity->document()['files'], static fn(array $file): bool =>
                    preg_match('#^server/database/installation/[^/]+\.php$#D', $file['path']) === 1)),
            );
        } elseif (file_exists($projectRoot . '/.peanut/application-manifest.json') || is_link($projectRoot . '/.peanut/application-manifest.json')) {
            \app\common\value\installation\ApplicationSourceIdentity::loadGeneratedApp($serverRoot);
            $manifestPath = $projectRoot . '/.peanut/application-manifest.json';
        } elseif (self::sourceDevelopmentMode($serverRoot)) {
            $files = glob($serverRoot . '/database/installation/*.php') ?: [];
            if ($files === []) { throw new RuntimeException('INSTALL_INITIAL_SOURCE_MISSING'); }
            return $files;
        } else {
            throw new RuntimeException('INSTALL_INITIAL_SOURCE_IDENTITY_REQUIRED');
        }

        $manifest = json_decode(self::read($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $snapshot = array_key_exists('installation_migrations', $manifest) ? $manifest['installation_migrations'] : [];
        if (!is_array($snapshot) || !is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('INSTALL_INITIAL_SNAPSHOT_INVALID');
        }
        $files = array_column($manifest['files'], null, 'path');
        $migrations = [];
        foreach ($snapshot as $path => $digest) {
            $file = $files[$path] ?? null;
            if (!is_string($path) || preg_match('#^server/database/(?:installation|migrations|schema|seeds)/[^/]+$#D', $path) !== 1
                || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1 || !is_array($file)
                || (in_array($file['classification'] ?? null, ['managed', 'generated-managed'], true)
                    ? ($file['baseline_sha256'] ?? null) !== $digest
                    : (($file['classification'] ?? null) !== 'app-owned' || ($file['sha256'] ?? null) !== $digest
                        || ($file['owner'] ?? null) !== 'application' || ($file['source'] ?? null) !== $path))) {
                throw new RuntimeException('INSTALL_INITIAL_SNAPSHOT_INVALID');
            }
            $absolute = $serverRoot . '/' . substr($path, 7);
            if (!is_file($absolute) || realpath($absolute) !== $absolute || hash_file('sha256', $absolute) !== $digest) {
                throw new RuntimeException('INSTALL_INITIAL_SOURCE_CHANGED: ' . $path);
            }
            if (str_starts_with($path, 'server/database/installation/') && str_ends_with($path, '.php')) {
                $migrations[] = $absolute;
            }
        }
        return $migrations;
    }

    public static function sourceDevelopmentMode(string $serverRoot): bool
    {
        $root = dirname($serverRoot);
        return env('PEANUT_INSTALLATION_SOURCE_MODE', false) === 'development'
            && file_exists($root . '/.git') && !is_link($root . '/.git')
            && (is_file($root . '/.peanut/application-manifest.json')
                || (is_file($root . '/scaffold/application-template-inventory.json')
                    && is_file($root . '/scaffold/edition-profiles.json')))
            && is_file($root . '/release-versions.json');
    }

    /** Product selection owns roots only; Module manifests own their dependency edges. */
    public static function composition(string $serverRoot): array
    {
        $composition = json_decode(self::read($serverRoot . '/config/module_composition.json'), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($composition) || ($composition['schema_version'] ?? null) !== 1
            || ($composition['protocol'] ?? null) !== 'peanut.application-module-composition.v1'
            || !is_string($composition['version'] ?? null)
            || preg_match('/^\d+\.\d+\.\d+$/D', $composition['version']) !== 1) {
            throw new RuntimeException('INSTALL_MODULE_COMPOSITION_INVALID');
        }
        $seen = [];
        foreach (['mandatory', 'default', 'optional'] as $selection) {
            $keys = $composition[$selection] ?? null;
            if (!is_array($keys) || !array_is_list($keys) || ($selection === 'mandatory' && $keys === [])) {
                throw new RuntimeException('INSTALL_MODULE_COMPOSITION_INVALID');
            }
            foreach ($keys as $key) {
                if (!is_string($key) || preg_match('/^peanut\.[a-z][a-z0-9-]*$/D', $key) !== 1 || isset($seen[$key])) {
                    throw new RuntimeException('INSTALL_MODULE_COMPOSITION_INVALID');
                }
                $seen[$key] = true;
            }
        }
        return $composition;
    }

    /** @return list<string> Dependency-first selection; this does not install or enable Modules. */
    public static function modules(string $serverRoot, bool $includeDefaults = true): array
    {
        $composition = self::composition($serverRoot);
        $pending = [...$composition['mandatory'], ...($includeDefaults ? $composition['default'] : [])];
        $layout = \app\common\infrastructure\module\ModuleHostLayoutFactory::pathLayout();
        $loader = new \PeanutAdmin\Kernel\Module\ManifestLoader();
        $definitions = self::dependencyDefinitions($pending, static function (string $key) use ($layout, $loader, $serverRoot): array {
            $relative = $layout->backendRelativePath(\PeanutAdmin\Kernel\Module\ModuleKey::fromString($key));
            $root = $serverRoot . '/' . substr($relative, strlen('server/'));
            if (!is_file($root . '/module.json')) {
                throw new RuntimeException('INSTALL_MODULE_SOURCE_MISSING: ' . $key);
            }
            return $loader->load($root)->data;
        });
        return (new \app\common\module\PackageCheck(dirname($serverRoot)))->dependencyOrder($definitions, []);
    }

    /** @param list<string> $pending @param callable(string):array $load */
    public static function dependencyDefinitions(array $pending, callable $load): array
    {
        $definitions = [];
        while ($pending !== []) {
            $key = array_pop($pending);
            if (isset($definitions[$key])) {
                continue;
            }
            $manifest = $load($key);
            if ($manifest['key'] !== $key) {
                throw new RuntimeException('INSTALL_MODULE_COMPOSITION_IDENTITY_MISMATCH: ' . $key);
            }
            $definitions[$key] = [
                'version' => $manifest['version'],
                'dependencies' => $manifest['dependencies'] ?? [],
            ];
            foreach ($definitions[$key]['dependencies'] as $dependency) {
                $pending[] = $dependency['module_key'];
            }
        }
        return $definitions;
    }

    // Module tables are declared by their respective manifests.
    private const HOST_TABLES = [
        'pa_config', 'pa_decorate_page', 'pa_decorate_tabbar',
        'pa_decorate_tabbar_setting', 'pa_generator_column', 'pa_generator_download',
        'pa_generator_table', 'pa_hot_search', 'pa_operation_log',
        'pa_tenant_idempotency_record',
    ];

    /** @param list<string> $modules @return list<string> */
    public static function tables(string $serverRoot, array $modules): array
    {
        $tables = array_fill_keys(self::HOST_TABLES, true);
        foreach ($modules as $key) {
            $relative = \app\common\infrastructure\module\ModuleHostLayoutFactory::pathLayout()
                ->backendRelativePath(\PeanutAdmin\Kernel\Module\ModuleKey::fromString($key));
            $path = $serverRoot . '/' . rtrim(substr($relative, strlen('server/')), '/') . '/module.json';
            $manifest = json_decode(self::read($path), true, 128, JSON_THROW_ON_ERROR);
            if (($manifest['key'] ?? null) !== $key) {
                throw new RuntimeException('INSTALL_MODULE_COMPOSITION_IDENTITY_MISMATCH: ' . $key);
            }
            foreach ($manifest['database']['owned_tables'] ?? [] as $table) {
                $tables[$table] = true;
            }
        }
        return array_keys($tables);
    }

    /** @return list<string> */
    public static function installedModules(string $serverRoot): array
    {
        $directory = $serverRoot . '/private/installation/';
        if (is_file($directory . 'installed.json')) {
            // The original receipt is immutable. Later installs and retirements live in Identity.
            $states = app(\PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries::class);
            $keys = $states->installedModuleKeys();
            $required = self::modules($serverRoot, false);
            if (array_diff($required, $keys) !== [] || $states->activeInstallationCount($required) !== count($required)) {
                throw new RuntimeException('INSTALL_REQUIRED_MODULE_UNAVAILABLE');
            }
            return $keys;
        }
        if (is_file($directory . 'executing.json')) {
            $marker = json_decode(self::read($directory . 'executing.json'), true, 128, JSON_THROW_ON_ERROR);
            if (!is_array($marker['official_modules'] ?? null) || !array_is_list($marker['official_modules'])
                || $marker['official_modules'] === []) {
                throw new RuntimeException('INSTALL_PROGRESS_INVALID');
            }
            return $marker['official_modules'];
        }
        return self::modules($serverRoot);
    }

    /** @return array<string, string> */
    public static function brandWebsiteDefaults(string $serverDir): array
    {
        $path = $serverDir . '/config/brand.json';
        $json = file_get_contents($path);
        $manifest = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($manifest)
            || ($manifest['schema_version'] ?? null) !== 1
            || !is_array($manifest['website'] ?? null)) {
            throw new RuntimeException('品牌默认配置格式错误');
        }
        $website = [];
        foreach ($manifest['website'] as $field => $value) {
            if (!is_string($field) || !is_string($value)) {
                throw new RuntimeException('品牌默认字段必须是字符串');
            }
            $website[$field] = $value;
        }
        return $website;
    }

    private static function read(string $path): string
    {
        $content = file_get_contents($path);
        if (!is_string($content) || $content === '') {
            throw new RuntimeException('INSTALL_INITIAL_SOURCE_MISSING: ' . $path);
        }
        return $content;
    }
}
