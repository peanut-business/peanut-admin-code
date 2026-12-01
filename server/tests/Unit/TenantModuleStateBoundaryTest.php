<?php

declare(strict_types=1);

namespace tests\Unit;

use app\platform\infrastructure\module\DeployedTenantModuleRegistry;
use app\platform\services\module\ModuleQualificationQueryService;
use PDO;
use PDOStatement;
use PeanutAdmin\Kernel\Module\CompiledModuleRegistry;
use PeanutAdmin\Kernel\Module\ManifestDocument;
use PeanutAdmin\Kernel\Module\ModuleException;
use PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries;
use PeanutAdmin\Modules\Identity\Module\TenantEntitlementService;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use think\App;
use think\DbManager;
use think\db\exception\PDOException;

/** Native Identity and deployment queries on synthetic SQLite. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TenantModuleStateBoundaryTest extends TestCase
{
    private PDO $database;
    private TenantModuleStateQueries $queries;
    private ModuleQualificationQueryService $qualification;
    private TenantModuleStateFixtureConnection $connection;
    private TenantEntitlementService $entitlements;

    protected function setUp(): void
    {
        if (!class_exists(\PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries::class)) {
            self::markTestSkipped('Requires official module Identity.');
        }
        $root = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3));
        $temporary = $root . '/.local/tmp/tenant-module-state-tests';
        if (!is_dir($temporary) && !mkdir($temporary, 0700, true) && !is_dir($temporary)) {
            throw new \RuntimeException('TENANT_MODULE_TEST_DIRECTORY_UNAVAILABLE');
        }
        self::assertStringStartsWith($root . '/.local/tmp/', (string) realpath($temporary));
        require_once $root . '/server/vendor/topthink/framework/src/helper.php';
        $app = new App($temporary . '/case-' . bin2hex(random_bytes(5)));
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->connection = new TenantModuleStateFixtureConnection($this->database);
        $manager = new \SharedPdoDbManager($this->connection);
        $this->connection->setDb($manager);
        $app->instance(DbManager::class, $manager);
        $this->database->exec(<<<'SQL'
            CREATE TABLE pa_tenant (id INTEGER PRIMARY KEY, status TEXT);
            CREATE TABLE pa_module_installation (module_key TEXT PRIMARY KEY, installed_version TEXT, manifest_schema_version INTEGER, manifest_digest TEXT, status TEXT, revision INTEGER, activated_at TEXT, created_at TEXT, updated_at TEXT, last_error_code TEXT DEFAULT NULL);
            CREATE TABLE pa_plan (id INTEGER PRIMARY KEY, code TEXT, name TEXT, revision INTEGER, menu_selection_configured INTEGER NOT NULL);
            CREATE TABLE pa_tenant_license (id INTEGER PRIMARY KEY, tenant_id INTEGER, plan_id INTEGER, status TEXT, effective_at TEXT, expires_at TEXT, revision INTEGER);
            CREATE TABLE pa_permission (id INTEGER PRIMARY KEY, "key" TEXT, module_key TEXT, status TEXT);
            CREATE TABLE pa_plan_permission (plan_id INTEGER, permission_key TEXT);
            CREATE TABLE pa_permission_api (permission_id INTEGER, api_id TEXT);
            CREATE TABLE pa_plan_menu (plan_id INTEGER, menu_id INTEGER);
            CREATE TABLE pa_system_menu (id INTEGER PRIMARY KEY, module_key TEXT);
            CREATE TABLE pa_menu_api_binding (menu_id INTEGER, tenant_id INTEGER, api_id TEXT);
            CREATE TABLE pa_system_api (id TEXT PRIMARY KEY, module_key TEXT);
            CREATE TABLE pa_tenant_node_capability (menu_id INTEGER, module_key TEXT);
            CREATE TABLE pa_plan_api_entitlement (plan_id INTEGER, api_id TEXT);
            CREATE TABLE pa_tenant_standalone_api (api_id TEXT, required_module_key TEXT);
            CREATE TABLE pa_plan_node_capability (plan_id INTEGER, capability_key TEXT);
            CREATE TABLE pa_tenant_direct_operation (capability_key TEXT, module_key TEXT);
            INSERT INTO pa_plan VALUES (1,'active','Active',1,0),(2,'foreign','Foreign',1,0),(3,'unassigned','Unassigned',1,1);
            INSERT INTO pa_tenant_license VALUES (1,1,1,'active','2000-01-01',NULL,7),(2,4,2,'active','2000-01-01',NULL,8);
            INSERT INTO pa_permission VALUES (1,'fixture.current.read','fixture.current','active'),(2,'fixture.foreign.read','fixture.foreign','active');
            INSERT INTO pa_plan_permission VALUES (1,'fixture.current.read'),(2,'fixture.foreign.read');
            INSERT INTO pa_tenant VALUES (1,'active'),(2,'closed'),(3,'provisioning'),(4,'active');
            SQL);
        $manifests = [];
        foreach (['fixture.foundation' => true, 'fixture.current' => false, 'fixture.always' => false, 'fixture.foreign' => false] as $key => $foundation) {
            $manifest = ManifestDocument::fromObject($temporary, json_decode(json_encode([
                'schema_version' => 1, 'key' => $key, 'name' => $key, 'version' => '1.0.0',
                'tenant' => ['enableable' => !$foundation], 'lifecycle' => ['protected' => $foundation],
            ], JSON_THROW_ON_ERROR), false, 64, JSON_THROW_ON_ERROR));
            $manifests[] = $manifest;
            $this->database->prepare('INSERT INTO pa_module_installation VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([
                $key, '1.0.0', 1, $manifest->digest, 'active', 9, '2031-01-01 00:00:00.000', '2030-01-01 00:00:00.000', '2031-01-01 00:00:00.000', null,
            ]);
        }
        $compiled = new CompiledModuleRegistry($manifests, [], [], [], hash('sha256', implode('|', array_map(static fn(ManifestDocument $manifest): string => $manifest->digest, $manifests))));
        $app->instance(CompiledModuleRegistry::class, $compiled);
        $this->queries = new TenantModuleStateQueries();
        $this->qualification = new ModuleQualificationQueryService(new DeployedTenantModuleRegistry($compiled), $this->queries);
        $this->entitlements = new TenantEntitlementService($compiled, $this->queries);
    }

    public function testPublicOwnerBoundaryDoesNotExposeConfigurationOrQueries(): void
    {
        $manifest = json_decode(file_get_contents(((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/app/modules/peanut/identity/module.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains(TenantModuleStateQueries::class, $manifest['contracts']['exports']);
        $source = file_get_contents((new \ReflectionClass(ModuleQualificationQueryService::class))->getFileName());
        self::assertStringContainsString('TenantModuleStateQueries $tenantStates', $source);
        self::assertStringNotContainsString("Db::name('tenant')", $source);
        self::assertStringNotContainsString("Db::name('tenant_module')", $source);
        foreach ($this->qualification->tenantModuleStates(1) as $state) {
            self::assertArrayNotHasKey('config_json', $state->toArray());
            self::assertSame(1, $state->tenantId);
        }
    }

    public function testLicenseWindowAndTenantIsolationRemainEnforced(): void
    {
        $deployed = ['fixture.always', 'fixture.current', 'fixture.foreign', 'fixture.foundation'];
        self::assertSame($deployed, $this->qualification->activeTenantModuleKeys(1));
        self::assertSame($deployed, $this->qualification->activeTenantModuleKeys(4));
        self::assertContains('fixture.current.read', $this->entitlements->permissionKeys(1));
        self::assertNotContains('fixture.foreign.read', $this->entitlements->permissionKeys(1));
        self::assertContains('fixture.foreign.read', $this->entitlements->permissionKeys(4));
        self::assertNotContains('fixture.current.read', $this->entitlements->permissionKeys(4));

        $this->database->exec("UPDATE pa_tenant_license SET expires_at='2000-01-02' WHERE tenant_id=1");
        self::assertSame('expired', $this->entitlements->licenses(1)[0]['state']);
        self::assertNotContains('fixture.current.read', $this->entitlements->permissionKeys(1));
        self::assertContains('fixture.foreign.read', $this->entitlements->permissionKeys(4));

        $this->database->exec("UPDATE pa_tenant_license SET expires_at=NULL,effective_at='2099-01-01' WHERE tenant_id=1");
        self::assertSame('upcoming', $this->entitlements->licenses(1)[0]['state']);
        self::assertNotContains('fixture.current.read', $this->entitlements->permissionKeys(1));
        self::assertSame($deployed, $this->qualification->activeTenantModuleKeys(1));
    }

    public function testRequiredFoundationIsProjectedOnceAndOnlyAfterInstallationValidation(): void
    {
        $this->database->exec("UPDATE pa_module_installation SET status='maintenance' WHERE module_key='fixture.foreign'");
        $expected = ['fixture.always', 'fixture.current', 'fixture.foundation'];
        self::assertSame($expected, $this->qualification->activeTenantModuleKeys(1));
        $states = $this->qualification->tenantModuleStates(1);
        self::assertSame($expected, array_column($states, 'moduleKey'));
        $foundation = array_values(array_filter($states, static fn($state): bool => $state->moduleKey === 'fixture.foundation'));
        self::assertCount(1, $foundation);
        self::assertSame('deployment', $foundation[0]->source);
        self::assertSame('enabled', $foundation[0]->status);
        self::assertSame(0, $foundation[0]->id);
        self::assertSame(9, $foundation[0]->configRevision);
    }

    public function testInstallationStateProjectionIsBoundedAndPreservesMissingRows(): void
    {
        $this->database->exec("UPDATE pa_module_installation SET status='maintenance',last_error_code='RECOVERY_REQUIRED' WHERE module_key='fixture.current'");
        $this->connection->observedSql = [];
        self::assertSame([
            'fixture.current' => ['status' => 'maintenance', 'last_error_code' => 'RECOVERY_REQUIRED'],
            'fixture.foundation' => ['status' => 'active', 'last_error_code' => null],
        ], $this->queries->installationStates(['fixture.foundation', 'fixture.missing', 'fixture.current']));
        $reads = array_filter($this->connection->observedSql, static fn(string $sql): bool => str_starts_with($sql, 'SELECT '));
        self::assertCount(1, $reads, 'The selected installation states must be read in one query; native schema discovery is separate.');
        $this->connection->observedSql = [];
        self::assertSame([], $this->queries->installationStates([]));
        self::assertSame([], $this->connection->observedSql, 'An empty selection must not read the installation ledger.');
    }

    public function testInactiveOrMissingTenantCannotReceiveEvenFoundationState(): void
    {
        foreach ([0, 2, 3, 999] as $tenantId) {
            self::assertFalse($this->queries->tenantIsActive($tenantId));
            self::assertSame([], $this->qualification->tenantModuleStates($tenantId));
            self::assertSame([], $this->qualification->activeTenantModuleKeys($tenantId));
        }
    }

    public function testFoundationManifestMismatchStillFailsInsteadOfGrantingItsAvailability(): void
    {
        $this->database->exec("UPDATE pa_module_installation SET manifest_digest='wrong' WHERE module_key='fixture.foundation'");
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('Installed Module manifest does not match the deployment registry: fixture.foundation');
        $this->qualification->activeTenantModuleKeys(1);
    }

    public function testLifecycleUsageIsNotReducedToCurrentlyUsableTenantModules(): void
    {
        $this->database->exec(<<<'SQL'
            INSERT INTO pa_permission VALUES (3,'fixture.obsolete.read','fixture.obsolete','active');
            INSERT INTO pa_plan_permission VALUES (3,'fixture.obsolete.read');
            INSERT INTO pa_system_menu VALUES (10,'fixture.current'),(11,'fixture.undeployed');
            INSERT INTO pa_plan_menu VALUES (1,10),(3,10),(3,11);
            INSERT INTO pa_system_api VALUES ('fixture-api','fixture.current');
            INSERT INTO pa_plan_api_entitlement VALUES (3,'fixture-api');
            SQL);
        $counts = $this->queries->planReferenceCounts();
        self::assertSame(2, $counts['fixture.current']);
        self::assertSame(1, $counts['fixture.foreign']);
        self::assertSame(1, $counts['fixture.undeployed']);
        self::assertArrayNotHasKey('fixture.obsolete', $counts);
        self::assertTrue($this->queries->hasPlanReferences(['fixture.undeployed']));
        self::assertTrue($this->queries->hasPlanReferences(['fixture.foreign']));
        self::assertFalse($this->queries->hasPlanReferences(['fixture.obsolete', 'fixture.missing']));
        self::assertFalse($this->queries->hasPlanReferences([]));
        $selection = ['fixture.undeployed', 'fixture.current'];
        $expected = ['fixture.current', 'fixture.undeployed'];
        self::assertSame($expected, $this->queries->referencedModuleKeys($selection));
        self::assertSame($expected, \think\facade\Db::transaction(fn() => $this->queries->referencedModuleKeys($selection, lock: true)));
        self::assertSame([], $this->queries->referencedModuleKeys([]));
    }

    public function testLifecycleConsumersKeepTheGuardButDoNotReadThePrivateStateTable(): void
    {
        $root = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/app/platform/services/module/';
        foreach (['PlatformModuleRuntimeService.php', 'ModuleRuntimeGovernanceService.php', 'ModuleLifecycleService.php'] as $file) {
            $source = file_get_contents($root . $file);
            self::assertStringContainsString('TenantModuleStateQueries $tenantStates', $source);
            self::assertStringNotContainsString("Db::name('tenant_module')", $source);
            self::assertStringContainsString('PLUGIN_TENANT_MODULE_ACTIVE', $source);
        }
    }

    public function testAllFormerHostHitsUseIdentityOwnerCapabilitiesInsteadOfThePrivateInstallationTable(): void
    {
        $root = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/app/';
        foreach ([
            'command/ModuleReconcile.php',
            'modules/peanut/ops/src/Infrastructure/ThinkPhpModuleOperationTaskExecutionService.php',
            'platform/services/module/PlatformModuleRuntimeService.php',
            'platform/services/module/ModuleLifecycleService.php',
            'platform/services/module/ModuleRuntimeGovernanceService.php',
            'platform/validation/module/ModuleReleaseCompositionGuard.php',
        ] as $file) {
            $source = file_get_contents($root . $file);
            if (basename($file) !== 'ThinkPhpModuleOperationTaskExecutionService.php') {
                self::assertStringContainsString('TenantModuleStateQueries', $source, $file);
            }
            self::assertStringNotContainsString("Db::name('tenant_module')", $source, $file);
            if ($file === 'platform/services/module/ModuleLifecycleService.php') {
                self::assertStringContainsString('$this->tenantStates->installationStates(', $source);
                self::assertStringContainsString('$this->tenantStates->activeInstallationCount(', $source);
            }
        }
    }

    public function testAffectedNativeFactoriesAndRetainedFixturesSupplyTheRequiredOwnerQuery(): void
    {
        $root = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3));
        $minimum = [
            \app\platform\services\module\PlatformModuleRuntimeService::class => 7,
            \app\platform\services\module\ModuleRuntimeGovernanceService::class => 4,
            \app\platform\services\module\ModuleLifecycleService::class => 5,
        ];
        $sites = 0;
        foreach ([
            'server/app/AppService.php', 'server/app/command/ModuleSync.php',
            'server/app/platform/infrastructure/module/ThinkPhpModuleGovernanceProvider.php',
            'server/app/platform/infrastructure/module/ModulePackageInstaller.php',
            'server/tests/Productization/ModuleCommandContractTest.php',
            'server/tests/Productization/ModuleRuntimeGovernanceTest.php',
        ] as $path) {
            $traverser = new \PhpParser\NodeTraverser();
            $traverser->addVisitor(new \PhpParser\NodeVisitor\NameResolver());
            $sourceRoot = str_starts_with($path, 'server/app/') ? $root : dirname(__DIR__, 3);
            $nodes = $traverser->traverse((new \PhpParser\ParserFactory())->createForHostVersion()->parse(file_get_contents($sourceRoot . '/' . $path)));
            foreach ((new \PhpParser\NodeFinder())->findInstanceOf($nodes, \PhpParser\Node\Expr\New_::class) as $call) {
                if ($call->class instanceof \PhpParser\Node\Name && isset($minimum[$call->class->toString()])) {
                    ++$sites;
                    self::assertGreaterThanOrEqual($minimum[$call->class->toString()], count($call->args), $path . ':' . $call->getStartLine());
                }
            }
        }
        // Eight construction sites belonged to the retired physical multi-Module Bundle fixtures.
        self::assertSame(12, $sites);
    }

    public function testMissingPlanLedgerCannotRemoveLifecycleProtection(): void
    {
        $this->database->exec('DROP TABLE pa_plan_menu');
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('no such table: pa_plan_menu');
        $this->queries->hasPlanReferences(['fixture.current']);
    }

    public function testMissingInstallationLedgerDoesNotReportEmptyAvailability(): void
    {
        $this->database->exec('DROP TABLE pa_module_installation');
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('no such table: pa_module_installation');
        $this->qualification->activeTenantModuleKeys(1);
    }
}

/** Records statement count for bounded installation reads. */
final class TenantModuleStateFixtureConnection extends \think\db\connector\Sqlite
{
    public array $observedSql = [];

    public function __construct(private readonly PDO $fixture)
    {
        parent::__construct(['type' => 'sqlite', 'builder' => \think\db\builder\Sqlite::class, 'prefix' => 'pa_']);
    }

    protected function createPdo($dsn, $username, $password, $params): PDO
    {
        return $this->fixture;
    }

    public function getPDOStatement(string $sql, array $bind = [], bool $master = false, bool $procedure = false): PDOStatement
    {
        $this->observedSql[] = $sql;
        return parent::getPDOStatement(\ThinkPhpTestConnection::sqliteBinaryModuleKey($sql), $bind, $master, $procedure);
    }
}
