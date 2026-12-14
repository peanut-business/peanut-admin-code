<?php

declare(strict_types=1);

use app\AppService;
use app\common\services\installation\InstallationExecutionHost;
use PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use think\App;
use think\facade\Db;

/** 实际 Identity 查询与原 SQL 在内存 SQLite 中对照；不运行安装、迁移或外部数据库。 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InstallationModuleHealthBoundaryTest extends TestCase
{
    private PDO $database;
    private TenantModuleStateQueries $states;

    protected function setUp(): void
    {
        if (!class_exists(\PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries::class)) {
            self::markTestSkipped('Requires official module Identity.');
        }
        $root = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3));
        require_once $root . '/server/vendor/topthink/framework/src/helper.php';
        new App($root . '/.local/tmp/installation-health-test-' . bin2hex(random_bytes(5)));
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        ThinkPhpTestConnection::fromPdo($this->database);
        $this->database->exec(<<<'SQL'
            CREATE TABLE pa_module_installation (module_key TEXT COLLATE NOCASE, status TEXT);
            INSERT INTO pa_module_installation VALUES ('fixture.active','active'),('fixture.failed','failed'),('fixture.other','active');
            SQL);
        $this->states = new TenantModuleStateQueries();
    }

    public static function installationSelections(): array
    {
        return [
            'one active' => [['fixture.active'], 1],
            'failed does not count' => [['fixture.active', 'fixture.failed'], 1],
            'missing does not count' => [['fixture.missing'], 0],
            'duplicate requested key remains one row' => [['fixture.active', 'fixture.active'], 1],
            'database equality is retained' => [['FIXTURE.ACTIVE'], 1],
            'bound values are not SQL' => [["fixture.active' OR 1=1 --"], 0],
        ];
    }

    #[DataProvider('installationSelections')]
    public function testActiveInstallationCountMatchesThePreviousBoundSql(array $keys, int $expected): void
    {
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $original = $this->database->prepare("SELECT COUNT(*) FROM pa_module_installation WHERE status='active' AND module_key IN ({$placeholders})");
        $original->execute($keys);
        self::assertSame($expected, (int) $original->fetchColumn());
        self::assertSame($expected, $this->states->activeInstallationCount($keys));
    }

    public function testEmptySelectionAvoidsReadingTheInstallationLedger(): void
    {
        $this->database->exec('DROP TABLE pa_module_installation');
        self::assertSame(0, $this->states->activeInstallationCount([]));
    }

    public function testDuplicateStoredRowsAreNotHiddenByDistinctOrDeduplication(): void
    {
        $this->database->exec("INSERT INTO pa_module_installation VALUES ('fixture.active','active');");
        self::assertSame(2, $this->states->activeInstallationCount(['fixture.active']));
    }

    public function testOwnerReadsUseTheCurrentConnectionAndDoNotCommitTheCallerTransaction(): void
    {
        // ThinkORM opens its PDO lazily; verify identity after the real owner query initializes it.
        self::assertSame(1, $this->states->activeInstallationCount(['fixture.active']));
        self::assertSame($this->database, Db::connect()->getPdo());
        try {
            Db::transaction(function (): void {
                Db::name('module_installation')->where('module_key', 'fixture.active')->delete();
                self::assertSame(0, $this->states->activeInstallationCount(['fixture.active']));
                throw new RuntimeException('HEALTH_FIXTURE_ROLLBACK');
            });
            self::fail('The caller failure must propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame('HEALTH_FIXTURE_ROLLBACK', $exception->getMessage());
        }
        self::assertSame(1, $this->states->activeInstallationCount(['fixture.active']));
    }

    public function testMissingStorageDoesNotTurnIntoAnEmptySuccessfulCheck(): void
    {
        $this->database->exec('DROP TABLE pa_module_installation');
        $this->expectException(\think\db\exception\PDOException::class);
        $this->states->activeInstallationCount(['fixture.active']);
    }

    public function testHostUsesThePublicCountsAndRetainsItsExistingRejections(): void
    {
        $source = file_get_contents((new ReflectionClass(InstallationExecutionHost::class))->getFileName());
        self::assertStringContainsString('TenantModuleStateQueries $moduleStates', $source);
        self::assertStringContainsString('$this->moduleStates->activeInstallationCount($moduleKeys)', $source);
        self::assertStringNotContainsString('FROM pa_module_installation', $source);
        self::assertStringNotContainsString('FROM pa_tenant_module', $source);
        self::assertStringContainsString('Official Module installation is incomplete.', $source);
        self::assertStringNotContainsString('SELECT TABLE_NAME FROM information_schema.TABLES', $source);
        $initial = file_get_contents(dirname(__DIR__, 2) . '/database/InitialInstallationSource.php');
        self::assertStringContainsString("['database']['owned_tables']", $initial);
        self::assertStringContainsString('->installedModuleKeys()', $initial);
        self::assertStringContainsString('\\assertCurrentDatabase($pdo)', $source);
        $composition = file_get_contents((new ReflectionClass(AppService::class))->getFileName());
        self::assertStringContainsString('$this->app->make(\\PeanutAdmin\\Modules\\Identity\\Contract\\TenantModuleStateQueries::class)', $composition);
        $module = dirname((new ReflectionClass(TenantModuleStateQueries::class))->getFileName(), 3);
        $manifest = json_decode(file_get_contents($module . '/module.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains(TenantModuleStateQueries::class, $manifest['contracts']['exports']);
        $parameter = (new ReflectionMethod(InstallationExecutionHost::class, '__construct'))->getParameters()[2];
        self::assertSame('moduleStates', $parameter->getName());
        self::assertSame(TenantModuleStateQueries::class, (string) $parameter->getType());
        self::assertFalse($parameter->isOptional());
        self::assertFalse($parameter->allowsNull());
        self::assertSame('int', (string) (new ReflectionMethod($this->states, 'activeInstallationCount'))->getReturnType());
    }
}
