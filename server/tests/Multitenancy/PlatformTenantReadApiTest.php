<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/CiBootstrap.php';

require_once ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/route/registry_source.php';

use app\platform\services\PlatformOperatorSessionService;
use app\platform\services\PlatformTenantQueryService;
use app\platform\services\PlatformApiAuthorization;
use app\platform\controller\PlatformControlPlaneQueryController;
use app\platform\controller\PlatformTenantController;
use app\platform\http\middleware\PlatformLoginMiddleware;
use app\platform\http\middleware\PlatformPermissionMiddleware;
use app\common\services\authorization\EndpointPermissionGrant;
use PeanutAdmin\Kernel\Auth\AuthException;
use PeanutAdmin\Modules\Identity\Auth\Persistence\ThinkPhpPlatformAuthRepository;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthService;
use PeanutAdmin\Kernel\Auth\SystemClock;
use PeanutAdmin\Kernel\Auth\TokenIssuer;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Kernel\Authorization\Application\PageRequest;
use PeanutAdmin\Modules\Identity\Authorization\CorePermissionCatalogSynchronizer;
use PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog;
use PeanutAdmin\Modules\Identity\Authorization\Persistence\ThinkPhpAuthorizationCatalogRepository;
use PeanutAdmin\Modules\Identity\Audit\AuditService;
use PeanutAdmin\Kernel\Authorization\RevisionPermissionCache;
use PeanutAdmin\Kernel\Identity\PasswordHasher;
use PeanutAdmin\Kernel\Identity\PasswordPolicy;
use PeanutAdmin\Modules\Identity\Platform\Application\PlatformWorkspaceQueryService;
use PeanutAdmin\Modules\Identity\Platform\Authorization\ThinkPhpPlatformAuthorizationRepository;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationEvaluator;
use PeanutAdmin\Modules\Identity\Platform\Bootstrap\BootstrapService;

require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/vendor/autoload.php';
require __DIR__ . '/../Support/IsolatedBackendEnvironment.php';
require_once __DIR__ . '/../Support/ThinkPhpTestConnection.php';
require __DIR__ . '/../Support/IdentityMysqlFixture.php';
require_once __DIR__ . '/../Support/RegisteredMysqlTestResource.php';

$cache = require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/config/cache.php';
$cache['stores']['file']['path'] = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/.local/tmp/058-PlatformTenantReadApiTest-cache-' . bin2hex(random_bytes(6)) . '/';
think\Container::getInstance()->config->set($cache, 'cache');

function platformTenantReadExpect(bool $condition, string $message): void
{
    $GLOBALS['platformTenantReadExpectAssertions'] = ($GLOBALS['platformTenantReadExpectAssertions'] ?? 0) + 1;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function platformTenantReadBootstrap(): BootstrapService
{
    return new BootstrapService(new AuditService(), new PasswordHasher(), new PasswordPolicy());
}

function platformTenantReadSessions(): PlatformOperatorSessionService
{
    $repository = new ThinkPhpPlatformAuthorizationRepository();
    $request = new think\Request();
    return new PlatformOperatorSessionService(
        new PlatformAuthService(
            new ThinkPhpPlatformAuthRepository(),
            new PasswordHasher(),
            new SystemClock(),
            new TokenIssuer(),
            str_repeat('r', 32),
        ),
        new PlatformApiAuthorization(new PlatformAuthorizationEvaluator($repository, new RevisionPermissionCache()), new EndpointPermissionGrant($request)),
        $repository,
        new ApiPermissionCatalog(),
        $request,
    );
}

function platformTenantReadCreateOperator(PDO $pdo, string $email, string $password): void
{
    $now = '2026-08-13 09:00:00.000';
    $pdo->exec("INSERT INTO pa_account (display_name,status,created_at,updated_at) VALUES ('No Access','active','{$now}','{$now}')");
    $accountId = (int) $pdo->lastInsertId();
    $statement = $pdo->prepare(<<<'SQL'
INSERT INTO pa_credential (
  account_id,kind,identifier_type,identifier_normalized,secret_hash,status,
  verified_at,secret_changed_at,created_at,updated_at
) VALUES (
  :account_id,'email_password','email',:email,:secret_hash,'active',
  :verified_at,:secret_changed_at,:created_at,:updated_at
)
SQL);
    $statement->execute([
        'account_id' => $accountId,
        'email' => $email,
        'secret_hash' => password_hash($password, PASSWORD_ARGON2ID),
        'verified_at' => $now,
        'secret_changed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $pdo->exec("INSERT INTO pa_platform_operator (account_id,display_name,status,created_at,updated_at) VALUES ({$accountId},'No Access','active','{$now}','{$now}')");
}

$serverRoot = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server';
$routes = array_column(peanut_route_endpoint_inventory($serverRoot)['endpoints'], null, 'path');
foreach ([
    'platform-tenant/lists' => [PlatformTenantController::class, 'lists'],
    'platform-tenant/detail' => [PlatformTenantController::class, 'detail'],
    'platform-control-plane-query/module-states' => [PlatformControlPlaneQueryController::class, 'moduleStates'],
] as $path => [$controller, $action]) {
    $route = $routes['/platformapi/v1/' . $path] ?? [];
    platformTenantReadExpect(
        ($route['method'] ?? null) === 'GET' && $route['controller'] === $controller
            && $route['action'] === $action && $route['middleware'] === [
                ['class' => PlatformLoginMiddleware::class, 'arguments' => []],
                ['class' => PlatformPermissionMiddleware::class, 'arguments' => ['platform.tenant.read']],
            ],
        "{$path} is missing its dedicated platform tenant read guard",
    );
}

$database = RegisteredMysqlTestResource::configuredDatabaseName();
[$pdo, $createdDatabase] = RegisteredMysqlTestResource::openEmptyDatabase($database);

try {
    IdentityMysqlFixture::install($pdo);
    ThinkPhpTestConnection::fromPdo($pdo);
    (new CorePermissionCatalogSynchronizer(new ThinkPhpAuthorizationCatalogRepository()))->synchronize();

    $bootstrap = platformTenantReadBootstrap();
    $platform = $bootstrap->bootstrapPlatformOwner(
        'reader@example.test',
        'ReaderPassword2026',
        'Platform Reader',
        'pm01-tenant-read-bootstrap',
    );
    $now = '2026-08-13 09:00:00.000';
    $tenantInsert = $pdo->prepare(<<<'SQL'
INSERT INTO pa_tenant (
  code,name,display_name,status,locale,timezone,revision,suspended_at,closed_at,created_at,updated_at
) VALUES (
  :code,:name,:display_name,:status,'zh-CN','Asia/Shanghai',:revision,:suspended_at,:closed_at,:created_at,:updated_at
)
SQL);
    foreach ([
        ['alpha', 'Alpha', 'Alpha Tenant', 'provisioning', 1],
        ['beta', 'Beta', 'Beta Tenant', 'suspended', 3],
        ['gamma', 'Gamma', 'Gamma Tenant', 'closed', 7],
    ] as [$code, $name, $displayName, $status, $revision]) {
        $tenantInsert->execute(compact('code', 'name', 'status', 'revision') + [
            'display_name' => $displayName,
            'suspended_at' => $status === 'suspended' ? $now : null,
            'closed_at' => $status === 'closed' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    $sessions = platformTenantReadSessions();
    $queries = new PlatformTenantQueryService($sessions, new PlatformWorkspaceQueryService());
    $authentication = $sessions->login(
        'reader@example.test',
        'ReaderPassword2026',
        '127.0.0.1',
        'PM01 tenant read fixture',
        'pm01-tenant-read-login',
    );
    $context = $sessions->context(
        $authentication->tokens->access->expose(),
        'pm01-tenant-read-context',
    );

    $before = [];
    foreach (['pa_tenant', 'pa_tenant_member', 'pa_plan', 'pa_plan_menu', 'pa_tenant_license', 'pa_platform_audit_event', 'pa_tenant_audit_event'] as $table) {
        $before[$table] = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    $firstPage = $queries->tenants($context, new PageRequest(1, 2));
    platformTenantReadExpect($firstPage['total'] === 3, 'platform Tenant total is incorrect');
    platformTenantReadExpect(count($firstPage['items']) === 2, 'platform Tenant page size is incorrect');
    platformTenantReadExpect(
        array_column($firstPage['items'], 'status') === ['provisioning', 'suspended'],
        'platform Tenant list lost governance-visible lifecycle states',
    );
    $secondPage = $queries->tenants($context, new PageRequest(2, 2));
    platformTenantReadExpect(count($secondPage['items']) === 1, 'platform Tenant second page is incorrect');
    $closedId = (int) $secondPage['items'][0]['id'];
    $closed = $queries->tenant($context, $closedId);
    platformTenantReadExpect($closed['status'] === 'closed', 'closed Tenant detail was not governance-visible');
    platformTenantReadExpect($closed['revision'] === '7', 'Tenant detail revision changed shape');

    try {
        $queries->tenant($context, 999999);
        throw new RuntimeException('missing Tenant detail unexpectedly succeeded');
    } catch (AdminAccessException $exception) {
        platformTenantReadExpect(
            $exception->errorCode === 'RESOURCE_NOT_FOUND' && $exception->httpStatus === 404,
            'missing Tenant detail lost the stable not-found shape',
        );
    }
    try {
        new PageRequest(1, 101);
        throw new RuntimeException('oversized platform Tenant page unexpectedly succeeded');
    } catch (AdminAccessException $exception) {
        platformTenantReadExpect($exception->httpStatus === 422, 'page-size denial lost validation shape');
    }

    platformTenantReadCreateOperator($pdo, 'no-access@example.test', 'NoAccessPassword2026');
    $noAccess = $sessions->login(
        'no-access@example.test',
        'NoAccessPassword2026',
        '127.0.0.2',
        'PM01 tenant read fixture',
        'pm01-tenant-read-no-access-login',
    );
    $noAccessContext = $sessions->context(
        $noAccess->tokens->access->expose(),
        'pm01-tenant-read-no-access-context',
    );
    try {
        $queries->tenants($noAccessContext, new PageRequest());
        throw new RuntimeException('operator without platform.tenant.read unexpectedly queried Tenants');
    } catch (Throwable $exception) {
        platformTenantReadExpect(
            str_contains($exception->getMessage(), 'AUTHZ_PERMISSION_DENIED'),
            'permission denial changed shape',
        );
    }
    foreach (['pa_tat_' . str_repeat('a', 43) => 'AUTH_AUDIENCE_MISMATCH', 'admin-session-token' => 'AUTH_TOKEN_INVALID'] as $token => $expectedError) {
        try {
            $sessions->context($token, 'pm01-tenant-read-wrong-audience');
            throw new RuntimeException('non-platform audience unexpectedly established PlatformContext');
        } catch (AuthException $exception) {
            platformTenantReadExpect($exception->errorCode === $expectedError && $exception->httpStatus === 401, 'wrong-audience denial lost its shape');
        }
    }

    foreach ($before as $table => $count) {
        platformTenantReadExpect(
            (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn() === $count,
            "platform Tenant read changed {$table}",
        );
    }

    echo "PM01-PLATFORM-TENANT-READ-001 passed; assertions={$GLOBALS['platformTenantReadExpectAssertions']}\n";
} finally {
    RegisteredMysqlTestResource::cleanup($pdo, $database, $createdDatabase);
}
