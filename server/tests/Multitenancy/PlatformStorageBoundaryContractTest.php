<?php

declare(strict_types=1);

require_once ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/route/registry_source.php';

function expectPlatformStorageBoundary(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$serverRoot = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server');
$policy = (string) file_get_contents($serverRoot . '/app/modules/peanut/identity/src/Platform/InstanceControlPlanePolicy.php');
$permissions = (string) file_get_contents($serverRoot . '/app/common/services/authorization/AdminAuthorizationService.php');
$menus = (string) file_get_contents($serverRoot . '/app/adminapi/services/auth/MenuApplicationService.php');

$legacyPermissions = ['storage/lists', 'storage/detail', 'storage/setup', 'storage/change'];
$storageController = app\platform\controller\PlatformStorageController::class;
$routes = [];
foreach (peanut_route_endpoint_inventory($serverRoot)['endpoints'] as $endpoint) {
    if ($endpoint['application'] === 'adminapi') {
        expectPlatformStorageBoundary(
            $endpoint['controller'] !== $storageController
                && !str_contains($endpoint['path'], '/platform-storage/'),
            'Tenant Admin can reach Platform storage: ' . $endpoint['path'],
        );
        foreach ($legacyPermissions as $retired) {
            expectPlatformStorageBoundary(!str_ends_with($endpoint['path'], '/' . $retired), 'Tenant Admin storage route remains: ' . $endpoint['path']);
        }
    }
    $routes[$endpoint['method'] . ' ' . $endpoint['path']] = $endpoint;
}
$base = '/platformapi/v1/file/platform-storage/';
foreach ([
    'GET ' . $base . 'accounts' => ['accounts', 'platform.storage.account.read'],
    'GET ' . $base . 'spaces' => ['spaces', 'platform.storage.space.read'],
    'GET ' . $base . 'routes' => ['routes', 'platform.storage.route.read'],
    'GET ' . $base . 'snapshot' => ['snapshot', 'platform.storage.legacy.read'],
    'POST ' . $base . 'create-account' => ['createAccount', 'platform.ops.maintenance.manage'],
    'POST ' . $base . 'update-account' => ['updateAccount', 'platform.ops.maintenance.manage'],
    'POST ' . $base . 'create-space' => ['createSpace', 'platform.ops.maintenance.manage'],
    'POST ' . $base . 'update-space' => ['updateSpace', 'platform.ops.maintenance.manage'],
    'POST ' . $base . 'set-route' => ['setRoute', 'platform.ops.maintenance.manage'],
] as $key => [$action, $permission]) {
    $route = $routes[$key] ?? [];
    $middleware = array_column($route['middleware'] ?? [], 'arguments', 'class');
    expectPlatformStorageBoundary(
        ($route['controller'] ?? null) === $storageController
            && ($route['action'] ?? null) === $action
            && isset($middleware[app\platform\http\middleware\PlatformLoginMiddleware::class])
            && ($middleware[app\platform\http\middleware\PlatformPermissionMiddleware::class] ?? null) === [$permission],
        'Platform storage route must reach its permission-bound handler: ' . $key,
    );
}
foreach ($legacyPermissions as $permission) {
    expectPlatformStorageBoundary(str_contains($policy, "'{$permission}'"), 'instance permission not classified: ' . $permission);
}
expectPlatformStorageBoundary(
    str_contains($permissions, 'InstanceControlPlanePolicy::isTenantAdminRoute')
        && str_contains($menus, 'InstanceControlPlanePolicy::tenantAdminPaths()'),
    'Tenant Admin menu or root bypass can still reach instance storage control',
);

echo "PLATFORM-STORAGE-BOUNDARY-001 passed\n";
