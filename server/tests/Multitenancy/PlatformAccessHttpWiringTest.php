<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/CiBootstrap.php';

require_once ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/route/registry_source.php';

use app\platform\services\PlatformOperatorSessionService;
use app\platform\controller\PlatformAccessController;
use app\platform\http\middleware\PlatformLoginMiddleware;
use app\platform\http\middleware\PlatformPermissionMiddleware;
use PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog;
use app\platform\services\PlatformApiAuthorization;
use app\common\services\authorization\EndpointPermissionGrant;
use PeanutAdmin\Modules\Identity\Audit\AuditService;
use PeanutAdmin\Modules\Identity\Auth\Persistence\ThinkPhpPlatformAuthRepository;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthService;
use PeanutAdmin\Kernel\Auth\SystemClock;
use PeanutAdmin\Kernel\Auth\TokenIssuer;
use PeanutAdmin\Kernel\Auth\ValidatedPlatformSession;
use PeanutAdmin\Modules\Identity\Authorization\CorePermissionCatalogSynchronizer;
use PeanutAdmin\Modules\Identity\Authorization\Persistence\ThinkPhpAuthorizationCatalogRepository;
use PeanutAdmin\Kernel\Authorization\RevisionPermissionCache;
use PeanutAdmin\Kernel\Identity\PasswordHasher;
use PeanutAdmin\Kernel\Identity\PasswordPolicy;
use PeanutAdmin\Kernel\Context\PlatformContext;
use PeanutAdmin\Modules\Identity\Platform\Application\PlatformAccessAdminService;
use PeanutAdmin\Modules\Identity\Platform\Authorization\ThinkPhpPlatformAuthorizationRepository;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationEvaluator;
use PeanutAdmin\Modules\Identity\Platform\Bootstrap\BootstrapService;

require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/vendor/autoload.php';
require __DIR__ . '/../Support/IsolatedBackendEnvironment.php';
require_once __DIR__ . '/../Support/ThinkPhpTestConnection.php';
require __DIR__ . '/../Support/IdentityMysqlFixture.php';
require_once __DIR__ . '/../Support/RegisteredMysqlTestResource.php';

$cache = require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/config/cache.php';
$cache['stores']['file']['path'] = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/.local/tmp/058-PlatformAccessHttpWiringTest-cache-' . bin2hex(random_bytes(6)) . '/';
think\Container::getInstance()->config->set($cache, 'cache');

function platformAccessHttpExpect(bool $condition, string $message): void
{
    $GLOBALS['platformAccessHttpExpectAssertions'] = ($GLOBALS['platformAccessHttpExpectAssertions'] ?? 0) + 1;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function platformAccessHttpSessions(): PlatformOperatorSessionService
{
    $permissions = new ThinkPhpPlatformAuthorizationRepository();
    $request = new think\Request();
    return new PlatformOperatorSessionService(
        new PlatformAuthService(
            new ThinkPhpPlatformAuthRepository(),
            new PasswordHasher(),
            new SystemClock(),
            new TokenIssuer(),
            str_repeat('a', 32),
        ),
        new PlatformApiAuthorization(new PlatformAuthorizationEvaluator($permissions, new RevisionPermissionCache()), new EndpointPermissionGrant($request)),
        $permissions,
        new ApiPermissionCatalog(),
        $request,
    );
}

$serverRoot = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server');
$routes = array_column(peanut_route_endpoint_inventory($serverRoot)['endpoints'], null, 'path');
$composition = (string) file_get_contents($serverRoot . '/app/AppService.php');
$controller = (string) file_get_contents($serverRoot . '/app/platform/controller/PlatformAccessController.php');
$problemMapper = (string) file_get_contents($serverRoot . '/app/common/http/ApiProblemMapper.php');
$accessService = (string) file_get_contents($serverRoot . '/app/modules/peanut/identity/src/Platform/Application/PlatformAccessAdminService.php');

$expectedRoutes = [
    'create-operator' => ['createOperator', 'platform.operator.create'],
    'update-operator' => ['updateOperator', 'platform.operator.update'],
    'replace-operator-roles' => ['replaceOperatorRoles', 'platform.operator.role.assign'],
    'activate-operator' => ['activateOperator', 'platform.operator.lifecycle'],
    'suspend-operator' => ['suspendOperator', 'platform.operator.lifecycle'],
    'close-operator' => ['closeOperator', 'platform.operator.lifecycle'],
    'create-role' => ['createRole', 'platform.role.create'],
    'update-role' => ['updateRole', 'platform.role.update'],
    'archive-role' => ['archiveRole', 'platform.role.archive'],
    'replace-role-permissions' => ['replaceRolePermissions', 'platform.role.permission.assign'],
];
foreach ($expectedRoutes as $path => [$action, $permission]) {
    $route = $routes['/platformapi/v1/platform-access/' . $path] ?? [];
    platformAccessHttpExpect(
        ($route['method'] ?? null) === 'POST' && $route['controller'] === PlatformAccessController::class
            && $route['action'] === $action && $route['middleware'] === [
                ['class' => PlatformLoginMiddleware::class, 'arguments' => []],
                ['class' => PlatformPermissionMiddleware::class, 'arguments' => [$permission]],
            ],
        "{$path} lost its exact action or platform permission wiring",
    );
    platformAccessHttpExpect(
        str_contains($controller, "public function {$action}()"),
        "{$action} controller mutation is missing",
    );
}
platformAccessHttpExpect(
    !str_contains($composition, 'PlatformRuntimeFactory')
        && str_contains($composition, 'bind(PlatformAuthService::class')
        && !str_contains($composition, 'TransactionManager::class')
        && str_contains($composition, 'ThinkPhpPlatformAuthRepository')
        && str_contains($composition, '$this->app->make(PasswordHasher::class)')
        && str_contains($accessService, 'private PasswordPolicy $passwordPolicy'),
    'PlatformAccessAdminService is not using native constructor injection',
);
platformAccessHttpExpect(
    str_contains($controller, '$this->platformContext->core')
        && str_contains($accessService, '$actor->operatorId')
        && str_contains($accessService, '$actor->accountId')
        && str_contains($accessService, '$actor->requestId')
        && !str_contains($controller, 'catch (')
        && str_contains($problemMapper, '$exception instanceof AdminAccessException')
        && str_contains($problemMapper, '$exception->httpStatus'),
    'controller lost trusted actor context or stable AdminAccessException mapping',
);

$database = RegisteredMysqlTestResource::configuredDatabaseName();
[$pdo, $createdDatabase] = RegisteredMysqlTestResource::openEmptyDatabase($database);

try {
    IdentityMysqlFixture::install($pdo);
    ThinkPhpTestConnection::fromPdo($pdo);
    (new CorePermissionCatalogSynchronizer(new ThinkPhpAuthorizationCatalogRepository()))->synchronize();

    $bootstrap = new BootstrapService(new AuditService(), new PasswordHasher(), new PasswordPolicy());
    $owner = $bootstrap->bootstrapPlatformOwner(
        'access-owner@example.test',
        'AccessOwnerPassword2026',
        'Access Owner',
        'pm01-access-http-bootstrap',
    );
    $created = (new PlatformAccessAdminService(new AuditService(), new PasswordHasher(), new PasswordPolicy()))->createOperator(
        PlatformContext::fromValidatedSession(new ValidatedPlatformSession(
            $owner->operatorId,
            'pm01-access-http-owner-session',
            $owner->operatorId,
            $owner->accountId,
            'platform-web',
            new DateTimeImmutable('+1 hour'),
        ), 'pm01-access-http-create'),
        'access-scoped@example.test',
        'Access Scoped',
        'AccessScopedPassword2026',
    );
    platformAccessHttpExpect($created['status'] === 'active', 'real operator create did not produce an active operator');

    $sessions = platformAccessHttpSessions();
    $login = $sessions->login(
        'access-scoped@example.test',
        'AccessScopedPassword2026',
        '127.0.0.2',
        'PM01 access HTTP fixture',
        'pm01-access-http-login',
    );
    $context = $sessions->context($login->tokens->access->expose(), 'pm01-access-http-context');
    try {
        $sessions->assertAllowed($context, 'platform.operator.create');
        throw new RuntimeException('operator without platform.operator.create unexpectedly passed authorization');
    } catch (Throwable $exception) {
        platformAccessHttpExpect(
            str_contains($exception->getMessage(), 'AUTHZ_PERMISSION_DENIED'),
            'permission denial changed shape',
        );
    }

    echo "PM01-PLATFORM-ACCESS-HTTP-WIRING-001 passed; assertions={$GLOBALS['platformAccessHttpExpectAssertions']}\n";
} finally {
    RegisteredMysqlTestResource::cleanup($pdo, $database, $createdDatabase);
}
