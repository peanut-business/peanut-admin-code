<?php

declare(strict_types=1);

require_once ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/route/registry_source.php';

require_once __DIR__ . '/../Support/CiBootstrap.php';

use app\platform\controller\PlatformModuleLifecycleController;
use app\platform\http\middleware\PlatformInstanceToolMiddleware;
use app\platform\http\middleware\PlatformLoginMiddleware;
use app\platform\http\middleware\PlatformPermissionMiddleware;
use PeanutAdmin\Kernel\Auth\ValidatedPlatformSession;
use PeanutAdmin\Kernel\Authorization\AuthorizationException;
use PeanutAdmin\Modules\Identity\Authorization\CorePermissionCatalog;
use PeanutAdmin\Modules\Identity\Authorization\CorePermissionCatalogSynchronizer;
use PeanutAdmin\Modules\Identity\Authorization\Persistence\ThinkPhpAuthorizationCatalogRepository;
use PeanutAdmin\Kernel\Authorization\RevisionPermissionCache;
use PeanutAdmin\Kernel\Context\PlatformContext;
use PeanutAdmin\Modules\Identity\Platform\Authorization\ThinkPhpPlatformAuthorizationRepository;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationEvaluator;

require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/vendor/autoload.php';
require_once __DIR__ . '/../Support/IdentityMysqlFixture.php';
require_once __DIR__ . '/../Support/ThinkPhpTestConnection.php';
require_once __DIR__ . '/../Support/RegisteredMysqlTestResource.php';

$cache = require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/config/cache.php';
$cache['stores']['file']['path'] = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/.local/tmp/058-PlatformModuleRuntimeHttpWiringTest-cache-' . bin2hex(random_bytes(6)) . '/';
think\Container::getInstance()->config->set($cache, 'cache');
require_once dirname(__DIR__) . '/Support/IsolatedBackendEnvironment.php';

function platformModuleHttpExpect(bool $condition, string $message): void
{
    $GLOBALS['platformModuleHttpExpectAssertions'] = ($GLOBALS['platformModuleHttpExpectAssertions'] ?? 0) + 1;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function platformModuleHttpDenied(
    PlatformAuthorizationEvaluator $evaluator,
    PlatformContext $context,
    string $permission,
): void {
    try {
        $evaluator->assertAllowed($context, $permission);
    } catch (AuthorizationException) {
        return;
    }
    throw new RuntimeException("permission unexpectedly allowed: {$permission}");
}

function platformModuleHttpContext(int $operatorId, int $accountId, string $sessionKey): PlatformContext
{
    return PlatformContext::fromValidatedSession(new ValidatedPlatformSession(
        $operatorId,
        $sessionKey,
        $operatorId,
        $accountId,
        'platform-web',
        new DateTimeImmutable('+1 hour'),
    ), "{$sessionKey}-request");
}

$serverRoot = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server');
$routeSource = peanut_route_registry_source($serverRoot);
$routeInventory = array_column(peanut_route_endpoint_inventory($serverRoot)['endpoints'], null, 'path');
$controllerSource = (string) file_get_contents($serverRoot . '/app/platform/controller/PlatformModuleLifecycleController.php');
$middlewareSource = (string) file_get_contents($serverRoot . '/app/platform/http/middleware/PlatformInstanceToolMiddleware.php');
$serviceSource = (string) file_get_contents($serverRoot . '/app/platform/services/module/PlatformModuleRuntimeService.php');
$commandSource = (string) file_get_contents($serverRoot . '/app/command/ModuleSync.php');
$moduleBridgeSource = (string) file_get_contents($serverRoot . '/module');
$moduleConfigSource = (string) file_get_contents($serverRoot . '/config/modules.php');
$platformShell = (string) file_get_contents(dirname($serverRoot) . '/platform/src/core/platform-shell-definitions.ts');
$platformApi = (string) file_get_contents(dirname($serverRoot) . '/platform/src/api/platform.ts');

$routes = [
    ['GET', 'lists', 'platform.module.read'],
    ['POST', 'create', 'platform.module.create'],
    ['POST', 'install', 'platform.module.install'],
    ['POST', 'uninstall', 'platform.module.uninstall'],
    ['POST', 'disable', 'platform.module.disable'],
    ['POST', 'sync', 'platform.module.sync'],
];
$permissionKeys = [];
foreach ($routes as [$method, $action, $permission]) {
    $permissionKeys[] = $permission;
    $path = '/platformapi/v1/platform-module-lifecycle/' . $action;
    $route = $routeInventory[$path] ?? [];
    $middleware = [
        ['class' => PlatformLoginMiddleware::class, 'arguments' => []],
        ['class' => PlatformPermissionMiddleware::class, 'arguments' => [$permission]],
    ];
    if ($action !== 'lists') {
        $middleware[] = ['class' => PlatformInstanceToolMiddleware::class, 'arguments' => []];
    }
    platformModuleHttpExpect(
        ($route['method'] ?? null) === $method && $route['controller'] === PlatformModuleLifecycleController::class
            && $route['action'] === $action && $route['middleware'] === $middleware,
        "{$path} lost its exact Platform middleware chain",
    );
    platformModuleHttpExpect(str_contains($controllerSource, "public function {$action}()"), "{$action} controller adapter is missing");
}
sort($permissionKeys, SORT_STRING);
platformModuleHttpExpect(
    !str_contains($routeSource, "core.module")
        && !str_contains($controllerSource . $serviceSource, 'AdminPermissionService')
        && !str_contains($controllerSource . $serviceSource, 'TenantAuthorizationEvaluator')
        && !str_contains($controllerSource . $serviceSource, 'TenantContext'),
    'instance package lifecycle crossed into Tenant Admin authorization',
);
platformModuleHttpExpect(
    str_contains($middlewareSource, "Config::get('peanut.environment', '')")
        && str_contains($middlewareSource, "!== 'development'")
        && str_contains($middlewareSource, '!app()->isDebug()')
        && str_contains($middlewareSource, 'InstanceToolAccessGuard::fromConfiguredValue')
        && str_contains($middlewareSource, 'MODULE_RUNTIME_MUTATION_DISABLED'),
    'instance-tool environment/deployment gate is incomplete',
);
platformModuleHttpExpect(
    str_contains($platformShell, "view: 'developer/installations'")
        && str_contains($platformShell, "['GET', '/platformapi/v1/platform-module-lifecycle/lists']")
        && str_contains($platformApi, 'const platformSession = createPlatformSession(')
        && str_contains($serviceSource, 'new ModuleScaffoldGenerator(dirname($this->serverRoot))')
        && !str_contains($platformApi, 'peanut-admin-token'),
    'Platform module governance lost its navigation, shared generator, or independent Platform session',
);
platformModuleHttpExpect(
    str_contains($moduleBridgeSource, "'sync' => ['module:sync'")
        && str_contains($commandSource, "setName('module:sync')")
        && str_contains($commandSource, "addOption('module'")
        && !str_contains($moduleConfigSource, 'frontend_components'),
    'module:sync command contract or module.json-derived frontend catalog regressed',
);

$database = RegisteredMysqlTestResource::configuredDatabaseName();
[$pdo, $createdDatabase] = RegisteredMysqlTestResource::openEmptyDatabase($database);

try {
    IdentityMysqlFixture::install($pdo);
    ThinkPhpTestConnection::fromPdo($pdo);
    $bootstrap = new \PeanutAdmin\Modules\Identity\Platform\Bootstrap\BootstrapService(
        new \PeanutAdmin\Modules\Identity\Audit\AuditService(),
        new \PeanutAdmin\Kernel\Identity\PasswordHasher(),
        new \PeanutAdmin\Kernel\Identity\PasswordPolicy(),
    );
    $identity = $bootstrap->bootstrapPlatformOwner(
        'module-http-owner@example.test',
        'ModuleHttpOwnerPassword2026',
        'Module HTTP Owner',
        'module-http-bootstrap',
    );
    (new CorePermissionCatalogSynchronizer(new ThinkPhpAuthorizationCatalogRepository()))->synchronize();

    $catalogKeys = CorePermissionCatalog::PLATFORM;
    sort($catalogKeys, SORT_STRING);
    platformModuleHttpExpect(
        array_values(array_intersect($catalogKeys, $permissionKeys)) === $permissionKeys,
        'CorePermissionCatalog::PLATFORM is missing a Platform Module route key',
    );
    $placeholders = implode(',', array_fill(0, count($permissionKeys), '?'));
    $registered = $pdo->prepare("SELECT `key` FROM pa_permission WHERE module_key='platform' AND status='active' AND `key` IN ({$placeholders}) ORDER BY `key`");
    $registered->execute($permissionKeys);
    platformModuleHttpExpect($registered->fetchAll(PDO::FETCH_COLUMN) === $permissionKeys, 'Platform Module route keys did not synchronize as active platform permissions');

    $now = '2026-08-26 00:00:00.000';
    $pdo->exec("INSERT INTO pa_account (display_name,status,created_at,updated_at) VALUES ('Module HTTP Scoped','active','{$now}','{$now}')");
    $scopedAccountId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO pa_platform_operator (account_id,display_name,status,created_at,updated_at) VALUES ({$scopedAccountId},'Module HTTP Scoped','active','{$now}','{$now}')");
    $scopedOperatorId = (int) $pdo->lastInsertId();
    $scopedContext = platformModuleHttpContext($scopedOperatorId, $scopedAccountId, 'module-http-scoped');
    $repository = new ThinkPhpPlatformAuthorizationRepository();
    $evaluator = new PlatformAuthorizationEvaluator($repository, new RevisionPermissionCache());
    foreach ($permissionKeys as $permission) {
        platformModuleHttpDenied($evaluator, $scopedContext, $permission);
    }

    $pdo->exec("INSERT INTO pa_platform_role (`key`,name,is_builtin,status,created_at,updated_at) VALUES ('platform.module-runtime-operator','Module Runtime Operator',0,'active','{$now}','{$now}')");
    $roleId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO pa_platform_operator_role (platform_operator_id,platform_role_id,assigned_at) VALUES ({$scopedOperatorId},{$roleId},'{$now}')");
    $permissionIds = $pdo->prepare("SELECT id FROM pa_permission WHERE `key` IN ({$placeholders}) ORDER BY `key`");
    $permissionIds->execute($permissionKeys);
    $bind = $pdo->prepare('INSERT INTO pa_platform_role_permission (platform_role_id,permission_id,granted_at) VALUES (?,?,?)');
    foreach ($permissionIds->fetchAll(PDO::FETCH_COLUMN) as $permissionId) {
        $bind->execute([$roleId, (int) $permissionId, $now]);
    }
    $evaluator = new PlatformAuthorizationEvaluator($repository, new RevisionPermissionCache());
    foreach ($permissionKeys as $permission) {
        $evaluator->assertAllowed($scopedContext, $permission);
    }

    $ownerAccountId = (int) $pdo->query('SELECT account_id FROM pa_platform_operator WHERE id=' . (int) $identity->operatorId)->fetchColumn();
    $ownerContext = platformModuleHttpContext((int) $identity->operatorId, $ownerAccountId, 'module-http-owner');
    platformModuleHttpDenied(
        new PlatformAuthorizationEvaluator($repository, new RevisionPermissionCache()),
        $ownerContext,
        'platform.module.unregistered-probe',
    );

    echo "PLATFORM-MODULE-RUNTIME-HTTP-D3-001 passed database={$database}; assertions={$GLOBALS['platformModuleHttpExpectAssertions']}\n";
} finally {
    RegisteredMysqlTestResource::cleanup($pdo, $database, $createdDatabase);
}
