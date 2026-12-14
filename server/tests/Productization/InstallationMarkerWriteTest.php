<?php

declare(strict_types=1);

namespace app\common\services\installation {
    function file_put_contents(string $path, string $contents, int $flags = 0): int|false
    {
        if (($GLOBALS['installationMarkerShortWrite'] ?? false) === true) {
            return \file_put_contents($path, substr($contents, 0, 1), $flags);
        }
        return \file_put_contents($path, $contents, $flags);
    }
}

namespace think\facade {
    final class Config
    {
        public static function get(string $name, mixed $default = null): mixed
        {
            return $name === 'deployment.mode' ? 'multi-tenant' : $default;
        }
    }
}

namespace {
    use app\common\services\installation\InstallationExecutionHost;

    use PeanutAdmin\Kernel\Module\CompiledModuleRegistry;
    use PeanutAdmin\Kernel\Module\ManifestDocument;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    require_once dirname(__DIR__, 2) . '/database/InitialInstallationSource.php';

    $root = dirname(__DIR__, 3) . '/.local/tmp';
    if (!is_dir($root) && !mkdir($root, 0700, true)) {
        throw new RuntimeException('Installation marker fixture root unavailable');
    }
    $directory = $root . '/peanut-install-marker-' . bin2hex(random_bytes(6));
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Installation marker fixture unavailable');
    }
    $path = $directory . '/private/installation/executing.json';
    $host = (new ReflectionClass(InstallationExecutionHost::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(InstallationExecutionHost::class, 'serverRoot'))->setValue($host, $directory);
    $manifest = ManifestDocument::fromObject($directory, (object) ['key' => 'peanut.identity', 'version' => '1.0.0']);
    $registry = new CompiledModuleRegistry([$manifest], [], [], [], 'fixture-registry');
    (new ReflectionProperty($host, 'definitions'))->setValue($host, $registry);
    $write = new ReflectionMethod($host, 'writeProgressMarker');
    $validate = new ReflectionMethod($host, 'validateProgress');
    $database = ['server_uuid' => 'fixture-server', 'database' => 'fixture-app'];
    $source = ['kind' => 'generated-application', 'application_manifest_sha256' => str_repeat('a', 64)];
    $identity = str_repeat('b', 64);
    $checkIdentity = new ReflectionMethod($host, 'assertInitialIdentity');
    $progress = [
        'initial_identity' => $identity,
        'schema_version' => 1, 'state' => 'executing', 'deployment_mode' => 'multi-tenant',
        'official_modules' => ['peanut.identity'], 'started_at' => '2031-01-01T00:00:00+00:00',
        'database' => $database, 'source' => $source, 'module_revision' => $registry->revision,
    ];
    try {
        $write->invokeArgs($host, [&$progress, 'install_modules']);
        $original = file_get_contents($path);
        $decoded = json_decode((string) $original, true, 512, JSON_THROW_ON_ERROR);
        if (($decoded['state'] ?? null) !== 'executing' || ($decoded['deployment_mode'] ?? null) !== 'multi-tenant'
            || ($decoded['official_modules'] ?? null) !== ['peanut.identity'] || ($decoded['stage'] ?? null) !== 'install_modules') {
            throw new RuntimeException('Installation marker normal write failed');
        }

        $validate->invoke($host, $decoded, $database, $source);
        $checkIdentity->invoke($host, $decoded, $identity);
        $legacy = $decoded;
        unset($legacy['initial_identity']);
        foreach ([$legacy, array_replace($decoded, ['initial_identity' => str_repeat('c', 64)])] as $invalid) {
            try {
                $checkIdentity->invoke($host, $invalid, $identity);
                throw new RuntimeException('Unconfirmed initial identity was accepted');
            } catch (RuntimeException $error) {
                if ($error->getMessage() !== 'INSTALL_RESUME_IDENTITY_MISMATCH') {
                    throw $error;
                }
            }
        }
        foreach ([
            [['stage' => 'unknown'], 'INSTALL_PROGRESS_INVALID'],
            [['stage' => 'fresh_database'], 'INSTALL_RESUME_INITIALIZATION_UNCONFIRMED'],
            [['database' => ['server_uuid' => 'different', 'database' => 'fixture-app']], 'INSTALL_RESUME_DATABASE_MISMATCH'],
            [['database' => ['server_uuid' => 'fixture-server', 'database' => 'other']], 'INSTALL_RESUME_DATABASE_MISMATCH'],
            [['source' => []], 'INSTALL_RESUME_SOURCE_MISMATCH'],
            [['module_revision' => 'other'], 'INSTALL_RESUME_SOURCE_MISMATCH'],
            [['official_modules' => ['peanut.identity', 'peanut.identity']], 'INSTALL_PROGRESS_INVALID'],
            [['official_modules' => ['peanut.unknown']], 'INSTALL_PROGRESS_INVALID'],
            [['stage' => 'health'], 'INSTALL_RESUME_OPERATIONS_MISMATCH'],
            [['stage' => 'health', 'operations' => [['key' => 'peanut.other']]], 'INSTALL_RESUME_OPERATIONS_MISMATCH'],
        ] as [$change, $expected]) {
            try {
                $validate->invoke($host, array_replace($decoded, $change), $database, $source);
                throw new RuntimeException('Inconsistent installation marker was accepted');
            } catch (RuntimeException $error) {
                if ($error->getMessage() !== $expected) {
                    throw $error;
                }
            }
        }
        $progress['operations'] = [['key' => 'peanut.identity', 'operation' => 'install']];
        foreach (['tenant_application_bootstrap', 'platform_authorization_bootstrap', 'health', 'completion_marker'] as $stage) {
            $write->invokeArgs($host, [&$progress, $stage]);
            $original = file_get_contents($path);
            $next = json_decode($original, true, 32, JSON_THROW_ON_ERROR);
            $validate->invoke($host, $next, $database, $source);
            if ($next !== $progress || $next['started_at'] !== $decoded['started_at'] || $next['stage'] !== $stage) {
                throw new RuntimeException('Checkpoint lost its original identity or native operation receipt');
            }
        }
        $GLOBALS['installationMarkerShortWrite'] = true;
        try {
            $write->invokeArgs($host, [&$progress, 'completion_marker']);
            throw new RuntimeException('Installation marker short write was accepted');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Installation state marker cannot be written.') {
                throw $exception;
            }
        }
        if (file_get_contents($path) !== $original || glob($path . '.tmp-*') !== []) {
            throw new RuntimeException('Installation marker short write changed existing identity');
        }
        echo "INSTALL-MARKER-WRITE-001 passed\n";
    } finally {
        unset($GLOBALS['installationMarkerShortWrite']);
        foreach (glob($path . '.tmp-*') ?: [] as $temporary) {
            unlink($temporary);
        }
        if (is_file($path)) {
            unlink($path);
        }
        rmdir($directory . '/private/installation');
        rmdir($directory . '/private');
        rmdir($directory);
    }
}
