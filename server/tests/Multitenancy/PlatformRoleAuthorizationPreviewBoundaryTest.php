<?php

declare(strict_types=1);

namespace tests\Multitenancy;

use app\common\contract\module\ModuleQualificationQuery;
use app\common\execution\AdminExecutionContext;
use app\common\execution\CurrentExecutionContext;
use app\common\execution\ExecutionContextStore;
use app\common\execution\PlatformExecutionContext;
use app\common\http\ApiProblem;
use app\common\services\authorization\EndpointPermissionGrant;
use app\common\services\authorization\GeneratedApiCatalog;
use app\platform\context\PlatformOperatorContext;
use app\platform\controller\PlatformControlPlaneQueryController;
use app\platform\http\middleware\PlatformPermissionMiddleware;
use app\platform\query\PlatformControlPlaneQueryService;
use app\platform\services\PlatformApiAuthorization;
use app\platform\services\PlatformOperatorSessionService;
use DateTimeImmutable;
use PDO;
use PeanutAdmin\Kernel\Auth\TenantContext;
use PeanutAdmin\Kernel\Auth\ValidatedPlatformSession;
use PeanutAdmin\Kernel\Auth\ValidatedTenantSession;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Kernel\Authorization\AuthorizationException;
use PeanutAdmin\Kernel\Authorization\RevisionPermissionCache;
use PeanutAdmin\Kernel\Context\PlatformContext;
use PeanutAdmin\Kernel\Menu\MenuRegistry;
use PeanutAdmin\Kernel\Module\ModuleAvailability;
use PeanutAdmin\Kernel\Tenancy\TenantScope;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationEvaluator;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthService;
use PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog;
use PeanutAdmin\Modules\Identity\Contract\PlatformDirectoryQueries;
use PeanutAdmin\Modules\Identity\Contract\PlatformRoleAuthorizationPreview;
use PeanutAdmin\Modules\Identity\Menu\CoreMenuCatalog;
use PeanutAdmin\Modules\Identity\Platform\Authorization\ThinkPhpPlatformAuthorizationRepository;
use PeanutAdmin\Modules\Identity\Policy\DemoAccountPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use think\App;
use think\Request;
use think\Route;

/** In-process controller and middleware with installed Identity and SQLite memory data. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlatformRoleAuthorizationPreviewBoundaryTest extends TestCase
{
    private App $app;
    private PDO $pdo;
    private ExecutionContextStore $store;
    private CurrentExecutionContext $current;
    private ModuleAvailability $modules;
    private array $catalogEndpoints;
    private array $nodeDefinitions;
    private bool $hasFile;
    private array $endpoint;
    private array $auditEndpoint;
    private int $continuations = 0;
    private string $caseRoot;

    protected function setUp(): void
    {
        $root = getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3);
        require_once $root . '/server/vendor/topthink/framework/src/helper.php';
        require_once dirname(__DIR__) . '/Support/ThinkPhpTestConnection.php';
        $this->caseRoot = $root . '/.local/tmp/platform-role-preview-boundary/' . bin2hex(random_bytes(6)) . '/';
        $this->app = new App($this->caseRoot);
        $this->app->config->set(['default' => 'file', 'stores' => ['file' => ['type' => 'File', 'path' => $this->caseRoot . 'cache/']]], 'cache');
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        \ThinkPhpTestConnection::fromPdo($this->pdo);
        self::install($this->pdo);
        $this->catalogEndpoints = GeneratedApiCatalog::load($root . '/server')['endpoints'];
        $this->hasFile = (bool) array_filter($this->catalogEndpoints, static fn(array $endpoint): bool =>
            $endpoint['audience'] === 'platform' && $endpoint['owner']['key'] === 'peanut.file');
        $artifact = json_decode(file_get_contents($root . '/server/generated/platform-role-source.json'), true, 64, JSON_THROW_ON_ERROR);
        $this->nodeDefinitions = array_filter($artifact['nodes'], fn(array $node): bool =>
            $this->hasFile || ($node['key'] !== 'platform.storage' && !str_starts_with($node['key'], 'platform.storage.')));
        $this->endpoint = $this->installPlatformApi('POST', '/platformapi/v1/platform-control-plane-query/preview-role-permissions', 'platform.role.read');
        self::assertSame(['platform.permission.api.read', 'platform.operator.read'], $this->endpoint['prerequisite_permission_keys']);
        self::assertSame(PlatformControlPlaneQueryController::class, $this->endpoint['controller']);
        self::assertSame('previewRolePermissions', $this->endpoint['action']);
        $this->pdo->prepare('INSERT INTO pa_permission_api (permission_id,api_id) VALUES (?,?)')->execute([1, $this->endpoint['api_id']]);
        $this->auditEndpoint = $this->installPlatformApi('POST', '/platformapi/v1/platform-control-plane-query/audit-role-catalog', 'platform.role.read');
        self::assertSame(['platform.permission.api.read', 'platform.operator.read'], $this->auditEndpoint['prerequisite_permission_keys']);
        self::assertSame(PlatformControlPlaneQueryController::class, $this->auditEndpoint['controller']);
        self::assertSame('auditRoleCatalog', $this->auditEndpoint['action']);
        $this->pdo->prepare('INSERT INTO pa_permission_api (permission_id,api_id) VALUES (?,?)')->execute([1, $this->auditEndpoint['api_id']]);
        $this->store = new ExecutionContextStore();
        $this->current = new CurrentExecutionContext($this->store);
        $this->app->instance(CurrentExecutionContext::class, $this->current);
        $this->modules = new class implements ModuleAvailability {
            public function assertAvailable(TenantScope $scope, string $moduleKey, DateTimeImmutable $now, bool $lock = false): void {}
            public function assertDeployment(string $moduleKey, bool $lock = false): void {}
            public function assertTenant(TenantScope $scope, string $moduleKey, DateTimeImmutable $now, bool $lock = false): void {}
        };
    }

    protected function tearDown(): void
    {
        if (isset($this->caseRoot) && is_dir($this->caseRoot)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->caseRoot, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->caseRoot);
        }
    }

    public function testNativeControllerConsumesExactPreviewWithoutChangingAnyRow(): void
    {
        $before = $this->snapshot();
        $response = $this->call(self::exactCandidate());
        self::assertSame(200, $response->getCode());
        $body = $response->getData();
        self::assertSame(20000, $body['code']);
        self::assertTrue($body['data']['capability_equal']);
        self::assertTrue($body['data']['relation_coverage_complete']);
        self::assertSame([], $body['data']['added']);
        self::assertSame([], $body['data']['removed']);
        self::assertSame([], $body['data']['unresolved']);
        self::assertSame(1, $this->continuations);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    public function testCatalogAuditsMemberlessRoleAndReportsIncompleteWholeCatalogWithoutWrites(): void
    {
        $this->platformSourceCandidate(); // Register the existing Shell's real menu and API consumers.
        $this->pdo->exec("INSERT INTO pa_platform_role (id,\"key\",status,revision) VALUES (601,'platform.fixture.future','active',4)");
        $candidate = [
            'role_ids' => ['601'],
            'role_assignments' => [['role_id' => '601', 'expected_revision' => '4', 'node_keys' => []]],
        ];
        $before = $this->snapshot();
        $response = $this->call($candidate, catalogAudit: true);
        self::assertSame(200, $response->getCode());
        $data = $response->getData()['data'];
        self::assertSame(7, $data['catalog_total']);
        self::assertFalse($data['scope_covers_catalog']);
        self::assertTrue($data['equivalent']);
        self::assertSame('601', $data['roles'][0]['role_id']);
        self::assertSame(0, $data['roles'][0]['member_count']);
        self::assertSame(4, $data['roles'][0]['observed_revision']);
        self::assertTrue($data['roles'][0]['relation_equal']);
        self::assertSame([], $data['unresolved']);
        self::assertSame($before, $this->snapshot());

        $candidate['role_assignments'][0]['expected_revision'] = '3';
        $stale = $this->call($candidate, catalogAudit: true)->getData()['data'];
        self::assertFalse($stale['equivalent']);
        self::assertFalse($stale['roles'][0]['relation_equal']);
        self::assertContains(['code' => 'role_revision_mismatch', 'role_id' => '601'], $stale['unresolved']);
        self::assertSame($before, $this->snapshot());

        $candidate['role_ids'] = ['101', '201', '202', '301', '401', '501', '601'];
        $candidate['role_assignments'] = [];
        $all = $this->call($candidate, catalogAudit: true)->getData()['data'];
        self::assertTrue($all['scope_covers_catalog']);
        self::assertFalse($all['equivalent']);
        self::assertCount(7, $all['roles']);
        self::assertCount(7, array_filter($all['unresolved'], fn(array $row): bool => $row['code'] === 'role_assignment_missing'));
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }


    public function testCanonicalCatalogAuditUsesOnlyRegisteredPlatformNodesAndCurrentApiRows(): void
    {
        $source = $this->platformSourceCandidate();
        $candidate = [
            'role_ids' => ['501'],
            'role_assignments' => [
                ['role_id' => '501', 'expected_revision' => '1',
                    'node_keys' => $source['role_assignments'][0]['node_keys']],
            ],
        ];
        $before = $this->snapshot();
        $response = $this->call($candidate, catalogAudit: true);
        self::assertSame(200, $response->getCode());
        $data = $response->getData()['data'];
        self::assertSame(6, $data['catalog_total']);
        self::assertFalse($data['scope_covers_catalog']);
        self::assertTrue($data['equivalent']);
        self::assertSame([], $data['unresolved']);
        self::assertSame([['role_id' => '501', 'relation_equal' => true]],
            array_map(static fn(array $row): array => [
                'role_id' => $row['role_id'], 'relation_equal' => $row['relation_equal'],
            ], $data['roles']));
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    public function testCatalogAuditRejectsForgedNodesAndStaleRegisteredSourcesWithoutWrites(): void
    {
        $source = $this->platformSourceCandidate();
        $candidate = [
            'role_ids' => ['501'],
            'role_assignments' => [
                ['role_id' => '501', 'expected_revision' => '1',
                    'node_keys' => $source['role_assignments'][0]['node_keys']],
            ],
        ];
        $before = $this->snapshot();
        $forged = $candidate;
        $forged['nodes'] = $source['nodes'];
        $this->assertCatalogRejected('PLATFORM_ROLE_CANDIDATE_INVALID', $forged);
        $forged = $candidate;
        $forged['role_assignments'][0]['node_keys'][] = 'platform.fixture.forced-api';
        $this->assertCatalogRejected('PLATFORM_ROLE_NODE_NOT_REGISTERED', $forged);
        self::assertSame($before, $this->snapshot());

        // The role revision stays unchanged while a current API or registered
        // menu diverges from the generated native source.
        $id = $this->auditEndpoint['api_id'];
        $this->pdo->prepare("UPDATE pa_system_api SET module_key='tenant' WHERE id=?")->execute([$id]);
        $drift = $this->snapshot();
        $this->assertCatalogRejected('PLATFORM_ROLE_API_CATALOG_DRIFT', $candidate);
        self::assertSame($drift, $this->snapshot());
        $this->pdo->prepare("UPDATE pa_system_api SET module_key='platform' WHERE id=?")->execute([$id]);
        // Retire a genuine candidate API, not the catalog-audit endpoint itself:
        // endpoint retirement is correctly denied by middleware before source resolution.
        $roleCreateApi = $this->pdo->query("SELECT id FROM pa_system_api WHERE path='/platformapi/v1/platform-access/create-role'")->fetchColumn();
        self::assertIsString($roleCreateApi);
        $this->pdo->prepare("UPDATE pa_system_api SET status='retired' WHERE id=?")->execute([$roleCreateApi]);
        $retired = $this->snapshot();
        $this->assertCatalogRejected('PLATFORM_ROLE_API_CATALOG_DRIFT', $candidate);
        self::assertSame($retired, $this->snapshot());
        $this->pdo->prepare("UPDATE pa_system_api SET status='active' WHERE id=?")->execute([$roleCreateApi]);

        $this->pdo->exec("UPDATE pa_system_menu SET scope='tenant' WHERE \"key\"='platform.role.list'");
        $menuDrift = $this->snapshot();
        $this->assertCatalogRejected('PLATFORM_ROLE_MENU_CATALOG_DRIFT', $candidate);
        self::assertSame($menuDrift, $this->snapshot());
    }

    private function assertCatalogRejected(string $errorCode, array $candidate): void
    {
        try {
            $this->call($candidate, catalogAudit: true);
            self::fail('The native catalog audit accepted an unregistered source.');
        } catch (AdminAccessException $exception) {
            self::assertSame($errorCode, $exception->errorCode);
        }
        self::assertTrue($this->store->isEmpty());
    }

    public static function catalogReadGrants(): array
    {
        return ['role' => [1], 'api' => [2], 'operator' => [3]];
    }

    #[DataProvider('catalogReadGrants')]
    public function testCatalogAuditRequiresEachNativeReadPermission(int $permissionId): void
    {
        $this->pdo->exec('DELETE FROM pa_platform_role_permission WHERE platform_role_id=101 AND permission_id=' . $permissionId);
        $candidate = ['role_ids' => ['101'], 'role_assignments' => []];
        $this->assertDenied(403, candidate: $candidate, catalog: true);
    }

    public function testCatalogAuditRejectsTenantAndMissingIdentityBeforeController(): void
    {
        $candidate = ['role_ids' => ['101'], 'role_assignments' => []];
        $before = $this->snapshot();
        foreach (['none', 'tenant'] as $identity) {
            try {
                $this->call($candidate, $identity, catalogAudit: true);
                self::fail('A Platform session is required for the catalog audit.');
            } catch (ApiProblem $problem) {
                self::assertSame(401, $problem->httpStatus);
            }
        }
        self::assertSame($before, $this->snapshot());
    }

    public static function readGrants(): array
    {
        return ['role' => [1], 'api' => [2], 'operator' => [3]];
    }

    #[DataProvider('readGrants')]
    public function testEachMissingReadPermissionDeniesBeforeController(int $permissionId): void
    {
        $candidate = $this->platformSourceCandidate();
        $this->pdo->exec('DELETE FROM pa_platform_role_permission WHERE platform_role_id=101 AND permission_id=' . $permissionId);
        $this->assertDenied(403, candidate: $candidate);
    }

    public function testCustomEndpointBindingCannotReplaceStrictRoleReadPermission(): void
    {
        $this->pdo->exec('DELETE FROM pa_platform_role_permission WHERE platform_role_id=101 AND permission_id=1');
        $this->pdo->exec('INSERT INTO pa_platform_role_permission VALUES (101,13)');
        $this->pdo->prepare('UPDATE pa_permission_api SET permission_id=13 WHERE api_id=?')->execute([$this->endpoint['api_id']]);
        $before = $this->snapshot();
        try {
            $this->call(self::exactCandidate());
            self::fail('The strict Identity query authorization must deny the substituted grant.');
        } catch (AuthorizationException) {
            self::assertSame(1, $this->continuations, 'The native middleware admitted its configured primary binding before Identity refused.');
        }
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    public function testTenantAndMissingIdentityCannotReachController(): void
    {
        $candidate = $this->platformSourceCandidate();
        $before = $this->snapshot();
        foreach (['none', 'tenant'] as $identity) {
            try {
                $this->call($candidate, $identity);
                self::fail('A trusted Platform context is required.');
            } catch (ApiProblem $problem) {
                self::assertSame(401, $problem->httpStatus);
            }
            self::assertSame(0, $this->continuations);
            self::assertTrue($this->store->isEmpty());
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testRetiredPreviewEndpointIsDeniedBeforeController(): void
    {
        $this->pdo->prepare("UPDATE pa_system_api SET status='retired' WHERE id=?")->execute([$this->endpoint['api_id']]);
        $this->assertDenied(403);
    }

    public function testCallerDemoLockStillDeniesThePost(): void
    {
        $this->pdo->exec("INSERT INTO pa_credential VALUES (2,111,'email_password','email','demo-caller@example.test','active')");
        $this->assertDenied(403, new DemoAccountPolicy(true, ['demo-caller@example.test']));
    }

    public function testInjectedOwnerFieldIsRejectedWithoutWrites(): void
    {
        $candidate = self::exactCandidate();
        $candidate['is_owner'] = true;
        $before = $this->snapshot();
        try {
            $this->call($candidate);
            self::fail('Unknown candidate fields must not become authorization facts.');
        } catch (AdminAccessException) {
            self::assertSame(1, $this->continuations);
        }
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    public function testRegisteredPlatformBranchAndOperationMatchLegacyBindings(): void
    {
        $this->assertCanonicalPlatformMenuRegistration();
        $candidate = $this->platformSourceCandidate();
        self::assertCount(count($this->nodeDefinitions), $candidate['nodes']);
        $nodeApis = array_column($candidate['nodes'], 'api_ids', 'key');
        $apis = array_column($this->catalogEndpoints, null, 'api_id');
        foreach ([
            'platform.role.nodes.prepare' => ['platform.role.read', ['platform.permission.api.read', 'platform.operator.read']],
            'platform.role.nodes.save' => ['platform.role.permission.assign', ['platform.permission.api.read', 'platform.operator.read', 'platform.role.read']],
            'platform.tenant.menu.binding.update' => ['platform.permission.api.manage', ['platform.tenant.menu.manage']],
            'platform.menu.direct-api.update' => ['platform.permission.api.manage', ['platform.permission.menu.manage']],
            'platform.ops.logs.read' => ['platform.ops.logs.read', ['platform.ops.read']],
            'platform.ops.upgrade.execute' => ['platform.ops.upgrade.manage', ['platform.ops.read']],
        ] as $key => [$permission, $prerequisites]) {
            $api = $apis[$nodeApis[$key][0]];
            self::assertSame([$permission], $api['default_permission_keys']);
            self::assertSame($prerequisites, $api['prerequisite_permission_keys']);
        }
        $fullCandidate = $candidate;
        $before = $this->snapshot();
        $response = $this->call($candidate);
        self::assertSame(200, $response->getCode());
        self::assertSame(20000, $response->getData()['code']);
        $data = $response->getData()['data'];
        self::assertSame('55', $data['operator_id']);
        self::assertTrue($data['capability_equal']);
        self::assertTrue($data['relation_coverage_complete']);
        self::assertSame([], $data['added']);
        self::assertSame([], $data['removed']);
        self::assertSame([], $data['unresolved']);
        self::assertSame([[
            'role_id' => '501', 'relation_equal' => true, 'owner_dynamic' => false, 'added' => [], 'removed' => [],
        ]], $data['roles']);
        self::assertSame(1, $this->continuations);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());

        // Other registered operations still use the roles list after its page is unselected.
        $candidate['role_assignments'][0]['node_keys'] = array_values(array_diff(
            $candidate['role_assignments'][0]['node_keys'],
            ['platform.role.list'],
        ));
        $response = $this->call($candidate);
        self::assertSame(200, $response->getCode());
        self::assertSame($data, $response->getData()['data']);
        self::assertSame(2, $this->continuations);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());

        $candidate['role_assignments'][0]['node_keys'] = array_values(array_diff(
            $candidate['role_assignments'][0]['node_keys'],
            ['platform.operator.role.assign'],
        ));
        $operatorRoleApis = array_column($candidate['nodes'], 'api_ids', 'key')['platform.operator.role.assign'];
        $response = $this->call($candidate);
        self::assertSame(200, $response->getCode());
        $data = $response->getData()['data'];
        self::assertFalse($data['capability_equal']);
        self::assertSame([$operatorRoleApis[1]], $data['removed']);
        self::assertSame([$operatorRoleApis[1]], $data['roles'][0]['removed']);
        self::assertSame([], $data['unresolved']);
        self::assertSame(3, $this->continuations);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());

        $this->assertIndependentOpsReads($fullCandidate, $before);
        $this->assertPreviewApiIsAnIndependentOperation($fullCandidate, $before);
        if ($this->hasFile) {
            $this->assertIndependentFileReads($fullCandidate, $before);
        }
    }

    private function assertPreviewApiIsAnIndependentOperation(array $candidate, array $before): void
    {
        $candidate['role_assignments'][0]['node_keys'] = array_values(array_diff(
            $candidate['role_assignments'][0]['node_keys'],
            ['platform.role.authorization.preview'],
        ));
        $this->assertOnlyApisRemoved($candidate, [$this->endpoint['api_id']], $before);
    }

    private function assertCanonicalPlatformMenuRegistration(): void
    {
        $registry = new MenuRegistry(CoreMenuCatalog::definitions());
        $available = static fn(string $key): bool => $key === 'platform';
        $permissionGranted = static fn(string $key): bool => true;
        $platform = array_column($registry->visible('platform-web', $available, $available, $permissionGranted), 'requiredPermission', 'key');
        foreach ([
            'platform.tenant.owner-invitation.list' => 'platform.tenant.provision-owner',
            'platform.tenant.entry-binding.list' => 'platform.tenant.read',
            'platform.tenant.entitlements' => 'platform.tenant.read',
            'platform.plan.list' => 'platform.plan.read',
            'platform.developer.catalog' => 'platform.module.read',
        ] as $key => $permission) {
            self::assertSame($permission, $platform[$key] ?? null, $key);
        }
        $tenant = $registry->visible('admin-web', $available, $available, $permissionGranted);
        self::assertEqualsCanonicalizing([
            'core.workbench.index', 'core.organization', 'core.member.list',
            'core.department.list', 'core.role.list', 'core.job.list',
            'core.operations', 'core.audit.list',
        ], array_column($tenant, 'key'));
    }

    private function assertIndependentFileReads(array $candidate, array $before): void
    {
        $apiIdsByNode = array_column($candidate['nodes'], 'api_ids', 'key');
        self::assertSame([], $apiIdsByNode['platform.storage']);
        $storageApiIdsByNode = array_filter($apiIdsByNode, static fn(string $key): bool => str_starts_with($key, 'platform.storage.'), ARRAY_FILTER_USE_KEY);
        $storageApiIds = array_values(array_unique(array_merge(...array_values($storageApiIdsByNode))));
        self::assertCount(7, $storageApiIds);
        $hostSelections = array_values(array_diff($candidate['role_assignments'][0]['node_keys'], array_keys($storageApiIdsByNode)));

        $accountRead = $apiIdsByNode['platform.storage.account.list'][0];
        $spaceRead = $apiIdsByNode['platform.storage.space.list'][0];
        $legacyRead = $apiIdsByNode['platform.storage.legacy.read'][0];
        $spaceFine = 'platform.storage.space.create.fine';
        $spaceLegacy = 'platform.storage.space.create.legacy';
        $routeFine = 'platform.storage.route.update.fine';
        $routeLegacy = 'platform.storage.route.update.legacy';
        [$spaceWrite] = array_values(array_intersect($apiIdsByNode[$spaceFine], $apiIdsByNode[$spaceLegacy]));
        [$routeWrite] = array_values(array_intersect($apiIdsByNode[$routeFine], $apiIdsByNode[$routeLegacy]));
        $candidate['role_assignments'][0]['node_keys'] = [...$hostSelections, 'platform.storage'];
        $group = $this->call($candidate)->getData()['data'];
        self::assertSame([['code' => 'role_node_not_assignable', 'node_key' => 'platform.storage', 'role_id' => '501']], $group['unresolved']);
        self::assertSame($before, $this->snapshot());
        foreach ([
            [['platform.storage.account.list'], [$accountRead]],
            [[$spaceFine], [$spaceWrite, $accountRead]],
            [[$spaceLegacy], [$spaceWrite, $legacyRead]],
            [[$routeFine], [$routeWrite, $spaceRead]],
            [[$routeLegacy], [$routeWrite, $legacyRead]],
            [[$spaceFine, $spaceLegacy, $routeFine, $routeLegacy], [$spaceWrite, $routeWrite, $accountRead, $spaceRead, $legacyRead]],
        ] as [$selected, $retained]) {
            $candidate['role_assignments'][0]['node_keys'] = [...$hostSelections, ...$selected];
            $this->assertOnlyApisRemoved($candidate, array_diff($storageApiIds, $retained), $before);
        }
    }

    private function assertIndependentOpsReads(array $candidate, array $before): void
    {
        $alternatives = [
            'platform.upgrade.readiness.read', 'platform.upgrade.history.read',
            'platform.ops.logs.read', 'platform.ops.diagnostics.download',
        ];
        $apiIdsByNode = array_column($candidate['nodes'], 'api_ids', 'key');
        self::assertSame([], $apiIdsByNode['platform.upgrade.status']);
        self::assertSame([], $apiIdsByNode['platform.ops.diagnostics']);
        $upgrade = 'platform.ops.upgrade.execute';
        $otherSelections = array_values(array_diff($candidate['role_assignments'][0]['node_keys'], [...$alternatives, $upgrade]));
        $upgradeWrite = array_values(array_diff($apiIdsByNode[$upgrade], $apiIdsByNode[$alternatives[0]], $apiIdsByNode[$alternatives[1]]));
        self::assertCount(1, $upgradeWrite);
        $parents = ['platform.upgrade.status', 'platform.ops.diagnostics'];
        foreach ([[], ['platform.upgrade.readiness.read', 'platform.ops.logs.read']] as $selected) {
            $candidate['role_assignments'][0]['node_keys'] = [...$otherSelections, ...$parents, ...$selected];
            $removed = array_map(
                static fn(string $key): string => $apiIdsByNode[$key][0],
                array_diff($alternatives, $selected),
            );
            $this->assertOnlyApisRemoved($candidate, [...$removed, ...$upgradeWrite], $before);
        }
        $candidate['role_assignments'][0]['node_keys'] = [...$otherSelections, ...$parents, $upgrade, $alternatives[2], $alternatives[3]];
        $response = $this->call($candidate);
        self::assertSame(200, $response->getCode());
        $data = $response->getData()['data'];
        self::assertTrue($data['capability_equal']);
        self::assertTrue($data['relation_coverage_complete']);
        self::assertSame([], $data['unresolved']);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());

        $close = 'platform.ops.maintenance.close';
        $maintenance = 'platform.ops.maintenance';
        $candidate['role_assignments'][0]['node_keys'] = array_values(array_diff(
            $candidate['role_assignments'][0]['node_keys'],
            [$close, $maintenance],
        ));
        $this->assertOnlyApisRemoved($candidate, array_diff($apiIdsByNode[$close], $apiIdsByNode[$maintenance]), $before);
    }

    private function assertOnlyApisRemoved(array $candidate, array $removed, array $before): void
    {
        sort($removed, SORT_STRING);
        $response = $this->call($candidate);
        self::assertSame(200, $response->getCode());
        $data = $response->getData()['data'];
        self::assertFalse($data['capability_equal']);
        self::assertSame([], $data['added']);
        self::assertSame([], $data['unresolved']);
        self::assertSame($removed, $data['removed']);
        self::assertSame($removed, $data['roles'][0]['removed']);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    public function testExplicitEmptyPlatformSelectionReportsRemovedApisAndOmissionIsDiagnosed(): void
    {
        $candidate = $this->platformSourceCandidate();
        $removed = array_values(array_unique(array_merge(...array_column($candidate['nodes'], 'api_ids'))));
        sort($removed, SORT_STRING);
        self::assertContains($this->endpoint['api_id'], $removed);
        self::assertContains($this->auditEndpoint['api_id'], $removed);
        $before = $this->snapshot();

        $candidate['role_assignments'][0]['node_keys'] = [];
        $response = $this->call($candidate);
        self::assertSame(200, $response->getCode());
        $explicit = $response->getData()['data'];
        self::assertFalse($explicit['capability_equal']);
        self::assertFalse($explicit['relation_coverage_complete']);
        self::assertSame([], $explicit['added']);
        self::assertSame($removed, $explicit['removed']);
        self::assertSame([], $explicit['unresolved']);
        self::assertSame([[
            'role_id' => '501', 'relation_equal' => false, 'owner_dynamic' => false, 'added' => [], 'removed' => $removed,
        ]], $explicit['roles']);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());

        $candidate['role_assignments'] = [];
        $omitted = $this->call($candidate)->getData()['data'];
        self::assertSame($removed, $omitted['removed']);
        self::assertSame([['code' => 'role_assignment_missing', 'role_id' => '501']], $omitted['unresolved']);
        self::assertSame(2, $this->continuations);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    private function platformSourceCandidate(): array
    {
        // An existing instance bundle can cover APIs from different source defaults.
        $this->pdo->exec("INSERT INTO pa_platform_operator (id,account_id,status) VALUES (55,555,'active')");
        $this->pdo->exec("INSERT INTO pa_platform_role (id,\"key\",status) VALUES (501,'platform.fixture.production-reader','active')");
        $this->pdo->exec('INSERT INTO pa_platform_operator_role VALUES (55,501)');
        $this->pdo->exec("INSERT INTO pa_permission VALUES (15,'platform.custom.fixture-platform-apis','active',1)");
        $this->pdo->exec("DELETE FROM pa_permission_api WHERE api_id IN (SELECT id FROM pa_system_api WHERE path='/platformapi/v1/fixture/owner')");
        $this->pdo->exec("DELETE FROM pa_system_api WHERE path='/platformapi/v1/fixture/owner'");
        $this->pdo->exec('INSERT INTO pa_platform_role_permission VALUES (501,15)');

        $insertMenu = $this->pdo->prepare("INSERT INTO pa_system_menu (\"key\",scope,type,status,parent_key,route_path) VALUES (?,'platform',?,'active',?,?)");
        $grant = $this->pdo->prepare('INSERT OR IGNORE INTO pa_platform_role_permission VALUES (501,?)');
        $bind = $this->pdo->prepare('INSERT OR IGNORE INTO pa_permission_api (permission_id,api_id) VALUES (?,?)');
        $addPermission = $this->pdo->prepare("INSERT INTO pa_permission (\"key\",status,api_configured) VALUES (?,'active',1)");
        $permissions = $this->pdo->query('SELECT "key",id FROM pa_permission')->fetchAll(PDO::FETCH_KEY_PAIR);
        $routes = [];
        foreach ($this->catalogEndpoints as $endpoint) {
            $routes[$endpoint['method'] . ' ' . $endpoint['path']] = $endpoint;
        }
        $installed = [$this->endpoint['api_id'] => true, $this->auditEndpoint['api_id'] => true];
        $menus = array_column(CoreMenuCatalog::definitions(), null, 'key');
        $nodes = [];
        $selected = [];
        foreach ($this->nodeDefinitions as $node) {
            $key = $node['key'];
            if (in_array($node['type'], ['page', 'group'], true)) {
                self::assertArrayHasKey($key, $menus);
                $menu = $menus[$key];
                self::assertSame([$node['parent_key'], $node['type'], $node['route_path'], 'platform', ['platform-web']],
                    [$menu->parentKey, $menu->type, $menu->routePath, $menu->scope, $menu->clientKeys]);
                $insertMenu->execute([$key, $menu->type, $menu->parentKey, $menu->routePath]);
            }
            $ids = [];
            foreach ($node['api_endpoints'] as [$method, $path]) {
                $endpoint = $routes[$method . ' ' . $path];
                $id = $endpoint['api_id'];
                if (!isset($installed[$id])) {
                    $owner = $node['api_owner'];
                    $this->installPlatformApi($method, $path, $endpoint['default_permission_keys'][0],
                        ['type' => $owner === 'platform' ? 'application' : 'module', 'key' => $owner]);
                    $installed[$id] = true;
                }
                $ids[] = $id;
                $bind->execute([15, $id]);
                foreach ($endpoint['prerequisite_permission_keys'] as $permission) {
                    if (!isset($permissions[$permission])) {
                        $addPermission->execute([$permission]);
                        $permissions[$permission] = (int) $this->pdo->lastInsertId();
                    }
                    $grant->execute([$permissions[$permission]]);
                }
                foreach ($endpoint['default_permission_keys'] as $permission) {
                    if (isset($permissions[$permission])) {
                        $bind->execute([$permissions[$permission], $id]);
                    }
                }
            }
            $nodes[] = ['key' => $key, 'parent_key' => $node['parent_key'], 'type' => $node['type'], 'api_ids' => $ids];
            if ($ids !== []) {
                $selected[] = $key;
            }
        }
        return [
            'operator_id' => '55', 'nodes' => $nodes,
            'role_assignments' => [['role_id' => '501', 'node_keys' => $selected]],
        ];
    }

    private function installPlatformApi(
        string $method,
        string $path,
        string $permission,
        array $owner = ['type' => 'application', 'key' => 'platform'],
    ): array {
        $matches = array_values(array_filter($this->catalogEndpoints, static fn(array $endpoint): bool =>
            $endpoint['method'] === $method && $endpoint['path'] === $path));
        self::assertCount(1, $matches, $method . ' ' . $path);
        $endpoint = $matches[0];
        self::assertSame('platform', $endpoint['audience']);
        self::assertSame('platform_permission', $endpoint['auth']['mode']);
        self::assertSame($owner, $endpoint['owner']);
        self::assertSame('complete', $endpoint['contract_quality']);
        self::assertSame([$permission], $endpoint['default_permission_keys']);
        $this->pdo->prepare('INSERT INTO pa_system_api VALUES (?,?,?,?,?,?,?,?,?)')->execute([
            $endpoint['api_id'], $endpoint['method'], $endpoint['path'], $endpoint['audience'], $endpoint['auth']['mode'], 'active', $endpoint['owner']['key'],
            json_encode($endpoint['default_permission_keys'], JSON_THROW_ON_ERROR),
            json_encode($endpoint['prerequisite_permission_keys'], JSON_THROW_ON_ERROR),
        ]);
        return $endpoint;
    }

    private function assertDenied(int $status, ?DemoAccountPolicy $demo = null, ?array $candidate = null, bool $catalog = false): void
    {
        $before = $this->snapshot();
        try {
            $this->call($candidate ?? self::exactCandidate(), 'platform', $demo, $catalog);
            self::fail('The native request must be denied.');
        } catch (ApiProblem $problem) {
            self::assertSame($status, $problem->httpStatus);
        }
        self::assertSame(0, $this->continuations);
        self::assertSame($before, $this->snapshot());
        self::assertTrue($this->store->isEmpty());
    }

    private function call(array $candidate, string $identity = 'platform', ?DemoAccountPolicy $demo = null, bool $catalogAudit = false): \think\response\Json
    {
        $endpoint = $catalogAudit ? $this->auditEndpoint : $this->endpoint;
        $path = substr($endpoint['path'], strlen('/platformapi/'));
        $request = (new Request())->withServer(['REQUEST_METHOD' => 'POST'])->withPost($candidate);
        $request->setPathinfo($path);
        $request->setRule((new Route($this->app))->rule($path, static fn() => null, 'POST'));
        $this->app->instance('request', $request);
        $this->app->instance(Request::class, $request);
        $repository = new ThinkPhpPlatformAuthorizationRepository();
        $evaluator = new PlatformAuthorizationEvaluator($repository, new RevisionPermissionCache());
        $catalog = new ApiPermissionCatalog();
        $grant = new EndpointPermissionGrant($request);
        $authorization = new PlatformApiAuthorization($evaluator, $grant);
        $sessions = new PlatformOperatorSessionService(
            (new ReflectionClass(PlatformAuthService::class))->newInstanceWithoutConstructor(),
            $authorization,
            $repository,
            $catalog,
            $request,
        );
        $queries = new PlatformControlPlaneQueryService(
            $sessions,
            $this->createStub(ModuleQualificationQuery::class),
            new PlatformDirectoryQueries($authorization),
        );
        $demo ??= new DemoAccountPolicy(false, []);
        $preview = new PlatformRoleAuthorizationPreview($evaluator, $repository, $catalog, $demo);
        $this->app->instance(PlatformRoleAuthorizationPreview::class, $preview);
        $this->app->instance(ModuleAvailability::class, $this->modules);
        $middleware = new PlatformPermissionMiddleware($this->current, $sessions, $demo, $catalog, $grant, $this->modules);
        $next = function (Request $request) use ($queries, $catalogAudit): \think\response\Json {
            ++$this->continuations;
            $controller = new PlatformControlPlaneQueryController($this->app, $queries);
            return $this->app->invokeMethod([$controller, $catalogAudit ? 'auditRoleCatalog' : 'previewRolePermissions']);
        };
        foreach (array_reverse($endpoint['middleware']) as $entry) {
            if ($entry['class'] !== PlatformPermissionMiddleware::class) {
                continue; // Login is represented by a validated synthetic session, never bypassed in production.
            }
            $continuation = $next;
            $permission = $entry['arguments'][0];
            $next = fn(Request $request) => $middleware->handle($request, $continuation, $permission);
        }
        if ($identity === 'none') {
            return $next($request);
        }
        if ($identity === 'tenant') {
            $tenant = TenantContext::fromValidatedSession(new ValidatedTenantSession(
                7, 'fixture-tenant-session', 101, 7007, 7, 'admin-web', new DateTimeImmutable('2031-01-01'), 1, 1,
            ), 'fixture-preview-tenant');
            $context = new AdminExecutionContext($tenant, 'test.platform-preview', [
                'id' => 7, 'tenant_id' => 101, 'account_id' => 7007, 'authorization_revision' => 1, 'root' => 1,
            ]);
        } else {
            $platform = PlatformOperatorContext::fromValidatedPlatformSession(PlatformContext::fromValidatedSession(
                new ValidatedPlatformSession(1, 'fixture-platform-session', 111, 11, 'platform-web', new DateTimeImmutable('2031-01-01')),
                'fixture-preview-platform',
            ));
            $context = new PlatformExecutionContext($platform, 'test.platform-preview');
        }
        return $this->store->run($context, fn() => $next($request));
    }

    private function snapshot(): array
    {
        $result = [];
        foreach ($this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $result[$table] = $this->pdo->query('SELECT * FROM "' . $table . '" ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
        }
        return $result;
    }

    private static function install(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE pa_platform_operator (id INTEGER PRIMARY KEY, account_id INTEGER NOT NULL, status TEXT, security_revision INTEGER DEFAULT 1);
            CREATE TABLE pa_platform_role (id INTEGER PRIMARY KEY, "key" TEXT UNIQUE, status TEXT, is_builtin INTEGER DEFAULT 0, revision INTEGER DEFAULT 1);
            CREATE TABLE pa_platform_operator_role (platform_operator_id INTEGER, platform_role_id INTEGER, UNIQUE(platform_operator_id,platform_role_id));
            CREATE TABLE pa_platform_role_permission (platform_role_id INTEGER, permission_id INTEGER, UNIQUE(platform_role_id,permission_id));
            CREATE TABLE pa_platform_role_authorization_source (id INTEGER PRIMARY KEY, mode TEXT NOT NULL, changed_at TEXT);
            CREATE TABLE pa_platform_role_direct_state (
                platform_role_id INTEGER PRIMARY KEY, role_revision INTEGER NOT NULL, explicit_empty INTEGER NOT NULL,
                catalog_sha256 TEXT NOT NULL, approved_permission_keys_json TEXT NOT NULL,
                auxiliary_permission_keys_json TEXT NOT NULL, updated_at TEXT
            );
            CREATE TABLE pa_platform_role_node (platform_role_id INTEGER NOT NULL, node_key TEXT NOT NULL,
                PRIMARY KEY(platform_role_id,node_key));
            CREATE TABLE pa_platform_role_node_api (platform_role_id INTEGER NOT NULL, node_key TEXT NOT NULL,
                api_id TEXT NOT NULL, PRIMARY KEY(platform_role_id,node_key,api_id));
            CREATE TABLE pa_permission (id INTEGER PRIMARY KEY, "key" TEXT UNIQUE, status TEXT, api_configured INTEGER DEFAULT 0);
            CREATE TABLE pa_permission_api (id INTEGER PRIMARY KEY, permission_id INTEGER, api_id TEXT, UNIQUE(permission_id,api_id));
            CREATE TABLE pa_system_api (id TEXT PRIMARY KEY, method TEXT, path TEXT, audience TEXT, access_mode TEXT, status TEXT, module_key TEXT, default_permission_keys TEXT, prerequisite_permission_keys TEXT, UNIQUE(method,path,audience));
            CREATE TABLE pa_system_menu (id INTEGER PRIMARY KEY, "key" TEXT UNIQUE, scope TEXT, type TEXT, status TEXT, is_disable INTEGER DEFAULT 0,
                source TEXT DEFAULT 'module', module_key TEXT DEFAULT 'platform', parent_key TEXT, route_path TEXT,
                client_keys_json TEXT DEFAULT '["platform-web"]');
            CREATE TABLE pa_credential (id INTEGER PRIMARY KEY, account_id INTEGER, kind TEXT, identifier_type TEXT, identifier_normalized TEXT, status TEXT);
            INSERT INTO pa_platform_operator (id,account_id,status) VALUES (11,111,'active'),(22,222,'active'),(33,333,'active'),(44,444,'active');
            INSERT INTO pa_platform_role (id,"key",status,is_builtin) VALUES (101,'platform.fixture.reader','active',0),(201,'platform.fixture.role-a','active',0),(202,'platform.fixture.role-b','active',0),(301,'platform.bootstrap-owner','active',1),(401,'platform.fixture.fake-owner','active',0);
            INSERT INTO pa_platform_operator_role VALUES (11,101),(22,201),(22,202),(33,301),(44,401);
            INSERT INTO pa_permission VALUES
                (1,'platform.role.read','active',0),(2,'platform.permission.api.read','active',0),(3,'platform.operator.read','active',0),
                (11,'platform.fixture.read','active',0),(12,'platform.fixture.prerequisite','active',0),(13,'platform.fixture.shared','active',0),
                (14,'platform.fixture.empty','active',1),(21,'tenant.fixture.foreign','active',0);
            INSERT INTO pa_platform_role_permission VALUES (101,1),(101,2),(101,3),(201,11),(202,12),(202,13),(202,14);
            INSERT INTO pa_platform_role_authorization_source (id,mode) VALUES (1,'legacy');
            INSERT INTO pa_system_menu (id,"key",scope,type,status,is_disable) VALUES (1,'platform.fixture.retired','platform','page','retired',0),(2,'platform.fixture.foreign','tenant','page','active',0);
            INSERT INTO pa_credential VALUES (1,222,'email_password','email','demo-target@example.test','active');
            SQL);

        $api = $pdo->prepare(<<<'SQL'
            INSERT INTO pa_system_api (id,method,path,audience,access_mode,status,module_key,default_permission_keys,prerequisite_permission_keys)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            SQL);
        $rows = [
            ['a', 'GET', '/platformapi/v1/fixture/read', 'platform', 'platform_permission', 'active', 'platform', ['platform.fixture.read', 'platform.fixture.shared'], []],
            ['b', 'POST', '/platformapi/v1/fixture/write', 'platform', 'platform_permission', 'active', 'platform', ['platform.fixture.read'], ['platform.fixture.prerequisite']],
            ['c', 'GET', '/platformapi/v1/fixture/optional', 'platform', 'platform_permission', 'active', 'fixture.optional', ['platform.fixture.read'], []],
            ['d', 'GET', '/platformapi/v1/fixture/explicit-empty', 'platform', 'platform_permission', 'active', 'platform', ['platform.fixture.empty'], []],
            ['e', 'GET', '/adminapi/v1/fixture/foreign', 'tenant', 'tenant_permission', 'active', 'peanut.admin', ['tenant.fixture.foreign'], []],
            ['f', 'GET', '/platformapi/v1/fixture/retired', 'platform', 'platform_permission', 'retired', 'platform', [], []],
            ['1', 'GET', '/platformapi/v1/fixture/owner', 'platform', 'platform_permission', 'active', 'platform', ['platform.role.read'], []],
        ];
        foreach ($rows as [$id, $method, $path, $audience, $mode, $status, $owner, $defaults, $prerequisites]) {
            $api->execute([str_repeat($id, 64), $method, $path, $audience, $mode, $status, $owner,
                json_encode($defaults, JSON_THROW_ON_ERROR), json_encode($prerequisites, JSON_THROW_ON_ERROR)]);
        }
        $binding = $pdo->prepare('INSERT INTO pa_permission_api (permission_id,api_id) VALUES (?,?)');
        foreach ([[1, '1'], [11, 'a'], [11, 'b'], [11, 'c'], [13, 'a'], [21, 'e']] as [$permission, $id]) {
            $binding->execute([$permission, str_repeat($id, 64)]);
        }
    }

    /** @return array<string,mixed> */
    private static function exactCandidate(): array
    {
        $root = 'platform.fixture.group';
        $page = 'platform.fixture.page';
        $button = 'platform.fixture.write';
        $optional = 'platform.fixture.operation';
        return [
            'operator_id' => '22',
            'nodes' => [
                ['key' => $root, 'parent_key' => null, 'type' => 'group', 'api_ids' => []],
                ['key' => $page, 'parent_key' => $root, 'type' => 'page', 'api_ids' => [str_repeat('a', 64)]],
                ['key' => $button, 'parent_key' => $page, 'type' => 'action', 'api_ids' => [str_repeat('b', 64)]],
                ['key' => $optional, 'parent_key' => null, 'type' => 'operation', 'api_ids' => [str_repeat('c', 64)]],
            ],
            'role_assignments' => [
                ['role_id' => '201', 'node_keys' => [$page, $button, $optional]],
                ['role_id' => '202', 'node_keys' => [$page]],
            ],
        ];
    }
}
