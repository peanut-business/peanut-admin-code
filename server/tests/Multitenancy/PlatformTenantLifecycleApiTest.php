<?php

declare(strict_types=1);

require_once ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/route/registry_source.php';

require_once __DIR__ . '/../Support/CiBootstrap.php';

use app\platform\context\PlatformOperatorContext;
use PeanutAdmin\Modules\Task\Service\TaskBootstrapService;
use app\common\execution\ExecutionContextStore;
use app\common\execution\CurrentExecutionContext;
use PeanutAdmin\Modules\Settings\Service\TenantSettingService;
use PeanutAdmin\Modules\Settings\Infrastructure\ThinkPhpTenantSettingsProvider;
use PeanutAdmin\Modules\Identity\Contract\AdminDirectoryQuery;
use PeanutAdmin\Modules\Integration\Contract\ExternalIntegrationBootstrapCommands;
use PeanutAdmin\Modules\Integration\Infrastructure\ThinkPhpExternalTenantBindingRepository;
use app\common\tenancy\MultiTenantDataScopePolicy;
use app\platform\services\ApplicationTenantBootstrapService;
use app\platform\services\TenantGovernanceService;
use app\platform\services\CoreTenantOwnerAdminProvisioner;
use PeanutAdmin\Modules\Identity\Contract\TenantOwnerAdminProvisioner;
use PeanutAdmin\Modules\Identity\Audit\AuditService;
use PeanutAdmin\Kernel\Auth\ValidatedPlatformSession;
use PeanutAdmin\Kernel\Context\PlatformContext;
use PeanutAdmin\Kernel\Identity\PasswordHasher;
use PeanutAdmin\Kernel\Identity\PasswordPolicy;
use PeanutAdmin\Kernel\Module\CompiledModuleRegistry;
use PeanutAdmin\Modules\Identity\Module\TenantEntitlementService;
use PeanutAdmin\Modules\Identity\Platform\Application\PlatformTenantAdminService;
use PeanutAdmin\Modules\Identity\Platform\Application\TenantOwnerAdminService;
use PeanutAdmin\Modules\Identity\Platform\Bootstrap\BootstrapService;
use PeanutAdmin\Modules\Identity\Tenancy\TenantStatus;

require_once defined('PHPUNIT_COMPOSER_INSTALL')
    ? PHPUNIT_COMPOSER_INSTALL
    : ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/vendor/autoload.php';
require __DIR__ . '/../Support/IsolatedBackendEnvironment.php';
require_once __DIR__ . '/../Support/ThinkPhpTestConnection.php';
require_once __DIR__ . '/../Support/IdentityMysqlFixture.php';
require_once __DIR__ . '/../Support/RegisteredMysqlTestResource.php';

$cache = require ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/config/cache.php';
$cache['stores']['file']['path'] = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/.local/tmp/PlatformTenantLifecycleApiTest-cache-' . bin2hex(random_bytes(6)) . '/';
think\Container::getInstance()->config->set($cache, 'cache');

function lifecycleExpect(bool $condition, string $message): void
{
    $GLOBALS['lifecycleExpectAssertions'] = ($GLOBALS['lifecycleExpectAssertions'] ?? 0) + 1;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function lifecycleRejects(Closure $operation, ?string $expectedCode = null): void
{
    try {
        $operation();
    } catch (Throwable $exception) {
        if ($expectedCode !== null) {
            lifecycleExpect($exception instanceof \PeanutAdmin\Kernel\Authorization\Application\AdminAccessException
                && $exception->errorCode === $expectedCode, 'unexpected lifecycle authorization rejection');
        }
        return;
    }
    throw new RuntimeException('expected lifecycle rejection');
}

/** Context handoff only; production Identity verifies the operator row within its transaction. */
function lifecycleContext(int $operatorId, int $accountId, string $requestId): PlatformOperatorContext
{
    return PlatformOperatorContext::fromValidatedPlatformSession(PlatformContext::fromValidatedSession(
        new ValidatedPlatformSession(
            $operatorId,
            'lifecycle-platform-session',
            $operatorId,
            $accountId,
            'platform-web',
            new DateTimeImmutable('+1 hour'),
        ),
        $requestId,
    ));
}

function lifecycleApplicationBootstrap(): ApplicationTenantBootstrapService
{
    $contexts = \think\Container::getInstance()->make(ExecutionContextStore::class);
    $current = new CurrentExecutionContext($contexts);
    $policy = new MultiTenantDataScopePolicy($current);
    // The isolated fixture replaces AppService boot, so it must retain the same native maker injection.
    \think\Model::maker(static function (\think\Model $model) use ($policy): void {
        if ($model instanceof \app\common\model\TenantOwnedModel) {
            $model->setDataScopePolicy($policy);
        }
    });
    $directory = new AdminDirectoryQuery($current);
    $settings = new TenantSettingService(new ThinkPhpTenantSettingsProvider($policy));
    $registry = new CompiledModuleRegistry([], [], [], [], 'lifecycle-required');
    \think\Container::getInstance()->instance(TenantEntitlementService::class, new TenantEntitlementService($registry));
    return new ApplicationTenantBootstrapService(
        new TaskBootstrapService(),
        $contexts,
        $settings,
        $settings,
        new ExternalIntegrationBootstrapCommands(new ThinkPhpExternalTenantBindingRepository($directory), $current, $directory),
        \think\Container::getInstance()->make(\think\DbManager::class),
        new \app\common\services\decoration\DecorationPageDefaultsService(\think\Container::getInstance()->make(\think\DbManager::class)),
    );
}

$database = RegisteredMysqlTestResource::configuredDatabaseName();
[$pdo, $createdDatabase] = RegisteredMysqlTestResource::openEmptyDatabase($database);

try {
    $serverRoot = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server');
    IdentityMysqlFixture::install($pdo, [
        $serverRoot . '/app/modules/peanut/file/database/migrations',
        $serverRoot . '/app/modules/peanut/settings/database/migrations',
        $serverRoot . '/app/modules/peanut/task/database/migrations',
        $serverRoot . '/app/modules/peanut/integration/database/migrations',
        $serverRoot . '/database/installation',
    ]);
    $pdo->exec(<<<'SQL'
INSERT INTO pa_tenant
  (code,name,display_name,status,activated_at,created_at,updated_at)
VALUES
  ('default','Default','Default','active',UTC_TIMESTAMP(3),UTC_TIMESTAMP(3),UTC_TIMESTAMP(3))
SQL);
    ThinkPhpTestConnection::fromPdo($pdo);
    $bootstrap = new BootstrapService(new AuditService(), new PasswordHasher(), new PasswordPolicy());
    $platform = $bootstrap->bootstrapPlatformOwner(
        'lifecycle@example.test',
        'LifecyclePassword2026',
        'Lifecycle Operator',
        'pm01-lifecycle-bootstrap',
    );
    $administration = new PlatformTenantAdminService(new AuditService());
    $owners = new TenantOwnerAdminService(new AuditService(), new PasswordHasher(), new PasswordPolicy());
    $service = new TenantGovernanceService(
        $administration,
        $owners,
        new CoreTenantOwnerAdminProvisioner(lifecycleApplicationBootstrap(), new \PeanutAdmin\Modules\Identity\Contract\AdminDirectoryQuery(new CurrentExecutionContext(new ExecutionContextStore()))),
    );

    lifecycleRejects(static fn() => $service->provision(
        lifecycleContext($platform->operatorId + 1000000, $platform->accountId, 'pm01-forged'),
        'forged',
        'Forged',
        'forged@example.test',
        'ForgedPassword2026',
        'Forged Owner',
    ), 'PLATFORM_OPERATOR_INACTIVE');
    lifecycleExpect((int) $pdo->query('SELECT COUNT(*) FROM pa_tenant')->fetchColumn() === 1, 'unbound platform operator wrote a Tenant');

    $candidate = $service->provision(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-provision'),
        'alpha-http',
        'Alpha HTTP',
        'alpha-owner@example.test',
        'AlphaOwnerPassword2026',
        'Alpha Owner',
    );
    $tenantId = (int) $candidate['tenant_id'];
    lifecycleExpect($candidate['status'] === 'pending', 'provision did not return owner candidate state');
    lifecycleExpect(
        $pdo->query("SELECT status FROM pa_tenant WHERE id={$tenantId}")->fetchColumn() === 'provisioning',
        'provision skipped the provisioning Tenant state',
    );
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_tenant_member WHERE tenant_id={$tenantId} AND status='active'")->fetchColumn() === 1,
        'provision did not establish the single active first owner',
    );
    // Creation, candidate creation and activation are distinct audited actions in one request.
    foreach (['tenant.created', 'tenant.owner-candidate.created', 'tenant.owner-candidate.activated'] as $event) {
        $audit = $pdo->prepare("SELECT COUNT(*) FROM pa_platform_audit_event WHERE request_id='pm01-http-provision' AND event_type=?");
        $audit->execute([$event]);
        lifecycleExpect((int) $audit->fetchColumn() === 1, 'owner provisioning platform audit is missing or duplicated: ' . $event);
    }
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_tenant_audit_event WHERE tenant_id={$tenantId} AND request_id='pm01-http-provision' AND event_type='tenant.owner-candidate.activated'")->fetchColumn() === 1,
        'owner activation Tenant audit is missing',
    );
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_member_role WHERE tenant_id={$tenantId} AND tenant_member_id={$candidate['member_id']} AND role_id={$candidate['role_id']}")->fetchColumn() === 1,
        'owner membership does not point to the native Tenant role',
    );
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_decorate_page WHERE tenant_id={$tenantId}")->fetchColumn() === 5,
        'provision did not create the required application-owned Tenant page shells',
    );
    // Notification's four-scene bootstrap is verified by its module-owned NoticeTenantIsolationTest.
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='pa_notice_scene'")->fetchColumn() === 0,
        'required-only Tenant bootstrap installed the optional Notification schema',
    );

    $secondCandidate = $service->provision(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-second-tenant'),
        'beta-http',
        'Beta HTTP',
        'alpha-owner@example.test',
        null,
        'Alpha Owner',
    );
    $secondTenantId = (int) $secondCandidate['tenant_id'];
    lifecycleExpect(
        (int) $secondCandidate['account_id'] === (int) $candidate['account_id'],
        'same owner email must reuse the Account across Tenants',
    );
    lifecycleExpect(
        (int) $secondCandidate['member_id'] !== (int) $candidate['member_id'],
        'same Account must receive a distinct TenantMember in each Tenant',
    );
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_tenant_member WHERE tenant_id={$secondTenantId} AND account_id={$candidate['account_id']} AND id={$secondCandidate['member_id']}")->fetchColumn() === 1,
        'second Tenant owner membership is missing',
    );

    $tenantCount = (int) $pdo->query('SELECT COUNT(*) FROM pa_tenant')->fetchColumn();
    $memberCount = (int) $pdo->query('SELECT COUNT(*) FROM pa_tenant_member')->fetchColumn();
    $failingOwnerAdmins = new class implements TenantOwnerAdminProvisioner {
        private CoreTenantOwnerAdminProvisioner $delegate;
        public function __construct()
        {
            $this->delegate = new CoreTenantOwnerAdminProvisioner(lifecycleApplicationBootstrap(), new \PeanutAdmin\Modules\Identity\Contract\AdminDirectoryQuery(new CurrentExecutionContext(new ExecutionContextStore())));
        }
        public function provision(
            int $tenantId,
            int $accountId,
            int $memberId,
            int $coreRoleId,
            string $tenantCode,
            string $displayName,
        ): int {
            $this->delegate->provision($tenantId, $accountId, $memberId, $coreRoleId, $tenantCode, $displayName);
            throw new RuntimeException('injected owner Admin failure');
        }
    };
    $failingService = new TenantGovernanceService(
        $administration,
        $owners,
        $failingOwnerAdmins,
    );
    lifecycleRejects(static fn() => $failingService->provision(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-rollback'),
        'rollback-http',
        'Rollback HTTP',
        'rollback-owner@example.test',
        'RollbackOwnerPassword2026',
        'Rollback Owner',
    ));
    lifecycleExpect((int) $pdo->query('SELECT COUNT(*) FROM pa_tenant')->fetchColumn() === $tenantCount, 'owner provisioning failure left a partial Tenant');
    lifecycleExpect((int) $pdo->query('SELECT COUNT(*) FROM pa_tenant_member')->fetchColumn() === $memberCount, 'owner provisioning failure left a partial TenantMember');

    lifecycleRejects(static fn() => $service->transition(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-wrong-revision'),
        $tenantId,
        99,
        TenantStatus::Active,
        'wrong revision',
    ));
    lifecycleExpect(
        $pdo->query("SELECT status FROM pa_tenant WHERE id={$tenantId}")->fetchColumn() === 'provisioning',
        'revision mismatch changed Tenant state',
    );
    $active = $service->transition(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-activate'),
        $tenantId,
        1,
        TenantStatus::Active,
        'owner ready',
    );
    lifecycleExpect($active['status'] === 'active' && (int) $active['revision'] === 2, 'Tenant activation result is incorrect');
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_platform_audit_event WHERE request_id='pm01-http-activate' AND event_type='tenant.activated'")->fetchColumn() === 1,
        'Tenant activation platform audit is missing',
    );

    $closed = $service->transition(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-close'),
        $tenantId,
        (int) $active['revision'],
        TenantStatus::Closed,
        'customer instance retired',
    );
    lifecycleExpect($closed['status'] === 'closed' && (int) $closed['revision'] === 3, 'Tenant closure result is incorrect');
    lifecycleExpect(
        $pdo->query("SELECT status FROM pa_tenant WHERE id={$tenantId}")->fetchColumn() === 'closed',
        'Tenant closure was not persisted',
    );
    lifecycleExpect(
        (int) $pdo->query("SELECT COUNT(*) FROM pa_platform_audit_event WHERE request_id='pm01-http-close' AND event_type='tenant.closed'")->fetchColumn() === 1,
        'Tenant closure platform audit is missing',
    );
    lifecycleRejects(static fn() => $service->transition(
        lifecycleContext($platform->operatorId, $platform->accountId, 'pm01-http-closed-reactivation'),
        $tenantId,
        (int) $closed['revision'],
        TenantStatus::Active,
        'closed tenants are terminal',
    ));
    lifecycleExpect(
        $pdo->query("SELECT status FROM pa_tenant WHERE id={$tenantId}")->fetchColumn() === 'closed',
        'rejected closed Tenant transition changed persisted state',
    );

    $route = peanut_route_registry_source($serverRoot);
    foreach ([
        'platform-tenant-invitation/provision' => ['PlatformTenantInvitationController', 'provision', 'platform.tenant.create'],
        'platform-tenant-invitation/resend' => ['PlatformTenantInvitationController', 'resend', 'platform.tenant.provision-owner'],
        'platform-tenant-invitation/invite' => ['PlatformTenantInvitationController', 'invite', 'platform.tenant.provision-owner'],
        'platform-tenant/activate' => ['PlatformTenantController', 'activate', 'platform.tenant.lifecycle'],
        'platform-tenant/close' => ['PlatformTenantController', 'close', 'platform.tenant.lifecycle'],
    ] as $path => [$controller, $action, $permission]) {
        $declaration = "Route::post('v1/{$path}', [{$controller}::class, '{$action}'])";
        $start = strpos($route, $declaration);
        $end = $start === false ? false : strpos($route, ';', $start);
        lifecycleExpect(
            $end !== false && str_contains(
                substr($route, $start, $end - $start),
                "PlatformPermissionMiddleware::class, '{$permission}'",
            ),
            'platform lifecycle HTTP route lost its handler or permission: ' . $path,
        );
    }

    echo "PM01-PLATFORM-TENANT-LIFECYCLE-HTTP-001 passed; assertions={$GLOBALS['lifecycleExpectAssertions']}\n";
} finally {
    RegisteredMysqlTestResource::cleanup($pdo, $database, $createdDatabase);
}
