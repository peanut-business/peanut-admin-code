<?php

declare(strict_types=1);

namespace tests\Unit;

use DateTimeImmutable;
use PDO;
use PeanutAdmin\DataPermission\Catalog\OperationTargetType;
use PeanutAdmin\DataPermission\Catalog\ResourceOperation;
use PeanutAdmin\DataPermission\Catalog\ResourceOperationCatalog;
use PeanutAdmin\DataPermission\Constraint\ColumnReference;
use PeanutAdmin\DataPermission\Constraint\QueryConstraint;
use PeanutAdmin\DataPermission\Constraint\ThinkPhpQueryConstraintApplier;
use PeanutAdmin\DataPermission\Context\AuthorizationContext;
use PeanutAdmin\DataPermission\Decision\AuthorizationDecision;
use PeanutAdmin\DataPermission\Engine\DataPermissionEngine;
use PeanutAdmin\DataPermission\Exception\DataAuthorizationException;
use PeanutAdmin\DataPermission\Policy\EffectiveCondition;
use PeanutAdmin\DataPermission\Policy\EffectiveConditionGroup;
use PeanutAdmin\DataPermission\Policy\EffectivePolicySet;
use PeanutAdmin\DataPermission\Policy\PolicyRepository;
use PeanutAdmin\DataPermission\Provider\DepartmentHierarchyProvider;
use PeanutAdmin\DataPermission\Provider\ProviderColumnMap;
use PeanutAdmin\DataPermission\Provider\ResourcePolicyProvider;
use PeanutAdmin\DataPermission\Provider\StandardResourcePolicyProvider;
use PeanutAdmin\DataPermission\Provider\TargetSetMembershipProvider;
use PeanutAdmin\DataPermission\Runtime\DataPermissionRuntimeRegistry;
use PeanutAdmin\DataPermission\Target\ResolvedResourceTargets;
use PeanutAdmin\DataPermission\Target\ResourceTargetResolver;
use PeanutAdmin\DataPermission\Target\TypedResourceTargetCollection;
use PeanutAdmin\DataPermission\Target\TypedResourceTargetSet;
use PeanutAdmin\Kernel\Auth\TenantContext;
use PeanutAdmin\Kernel\Auth\ValidatedTenantSession;
use PeanutAdmin\Kernel\Authorization\EffectivePermissionSet;
use PeanutAdmin\Kernel\Authorization\TenantAuthorizationEvaluator;
use PeanutAdmin\Kernel\Authorization\TenantAuthorizationRepository;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use think\App;
use think\db\Query;

final class ResourcePolicyProviderIsolationTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testIndependentProviderKeysAuthorizeAndFilterTwoResources(): void
    {
        $root = getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3);
        require_once $root . '/server/vendor/topthink/framework/src/helper.php';
        require_once dirname(__DIR__) . '/Support/ThinkPhpTestConnection.php';
        new App($root . '/.local/tmp/resource-provider-isolation');
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE warehouse_records (id INTEGER PRIMARY KEY, tenant_id INTEGER, warehouse_id INTEGER);
            CREATE TABLE store_records (id INTEGER PRIMARY KEY, tenant_id INTEGER, store_id INTEGER);
            INSERT INTO warehouse_records VALUES (1,1,101),(2,1,102),(3,2,101),(4,2,103);
            INSERT INTO store_records VALUES (11,1,201),(12,1,202),(13,2,202),(14,2,203)');
        $connection = \ThinkPhpTestConnection::fromPdo($pdo);
        $registry = new DataPermissionRuntimeRegistry();
        $departments = $this->createStub(DepartmentHierarchyProvider::class);
        $membership = $this->createStub(TargetSetMembershipProvider::class);
        $registry->registerResourceProvider(WarehouseFixturePolicyProvider::class, new WarehouseFixturePolicyProvider(
            new StandardResourcePolicyProvider(new ProviderColumnMap(new ColumnReference('w.tenant_id'),
                targetColumns: ['fixture.warehouse' => new ColumnReference('w.warehouse_id')]), $departments, $membership),
        ));
        $registry->registerResourceProvider(StoreFixturePolicyProvider::class, new StoreFixturePolicyProvider(
            new StandardResourcePolicyProvider(new ProviderColumnMap(new ColumnReference('s.tenant_id'),
                targetColumns: ['fixture.store' => new ColumnReference('s.store_id')]), $departments, $membership),
        ));
        $operations = [];
        $modes = [1 => 'partial', 2 => 'partial'];
        $allowed = ['fixture.warehouse.read', 'fixture.store.read'];
        foreach ([
            [1, 'warehouse', 'warehouse_records', WarehouseFixturePolicyProvider::class, '101'],
            [2, 'store', 'store_records', StoreFixturePolicyProvider::class, '202'],
        ] as [$id, $name, $table, $provider, $target]) {
            $key = 'fixture.' . $name;
            $resolver = new class($pdo, $table, $name . '_id') implements ResourceTargetResolver {
                public function __construct(private PDO $pdo, private string $table, private string $column) {}
                public function resolveAndValidate(TenantContext $context, TypedResourceTargetSet $targets): ResolvedResourceTargets
                {
                    $query = $this->pdo->prepare("SELECT DISTINCT {$this->column} FROM {$this->table} WHERE tenant_id = ?");
                    $query->execute([$context->tenantId]);
                    if (array_diff($targets->targetIds, $query->fetchAll(PDO::FETCH_COLUMN)) !== []) {
                        throw new DataAuthorizationException('AUTHZ_TARGET_TENANT_MISMATCH', 'Invalid fixture target');
                    }
                    return new ResolvedResourceTargets(new TypedResourceTargetCollection([$targets]));
                }
            };
            $registry->registerTargetResolver($key, $resolver);
            $operations[$key] = new ResourceOperation(
                $id, $id, $key, 'fixture', $provider, 'tenant_owned', 'list',
                'rule_filtered', 'many_readable', 'all', [$key . '.read'],
                [new OperationTargetType('primary', $key, $key, $key, 'explicit', $key . '.read')],
            );
        }
        $catalog = $this->createStub(ResourceOperationCatalog::class);
        $catalog->method('find')->willReturnCallback(static fn(string $resource, string $operation) => $operations[$resource] ?? null);
        $catalog->method('moduleAvailable')->willReturn(true);
        $grants = $this->createStub(TenantAuthorizationRepository::class);
        $grants->method('permissionsForKeys')->willReturnCallback(static function () use (&$allowed) {
            return new EffectivePermissionSet($allowed);
        });
        $policies = $this->createStub(PolicyRepository::class);
        $policies->method('load')->willReturnCallback(static function (int $tenant, int $member, int $operation) use (&$modes) {
            $condition = match ($modes[$operation]) {
                'all' => new EffectiveCondition($operation, 'core.tenant_all', null, null, [], 0),
                'partial' => new EffectiveCondition($operation, 'core.specified_objects', $operation,
                    $operation === 1 ? 'fixture.warehouse' : 'fixture.store',
                    [$operation === 1 ? '101' : '202'], 1),
                default => null,
            };
            return new EffectivePolicySet($condition === null ? [] : [
                new EffectiveConditionGroup($operation, 1, 1, [$condition]),
            ], null);
        });
        $engine = new DataPermissionEngine($catalog, $policies, new TenantAuthorizationEvaluator($grants),
            $registry->resourceProviders, $registry->targetResolvers, $registry->targetCatalogProviders,
            $registry->sharedMasterProviders);
        $context = TenantContext::fromValidatedSession(
            new ValidatedTenantSession(1, 's', 1, 2, 3, 'web', new DateTimeImmutable(), 1, 1), 'fixture',
        );
        $read = static function (string $name, ?string $requested = null) use ($engine, $connection, $context): array {
            $key = 'fixture.' . $name;
            $targets = new TypedResourceTargetCollection($requested === null ? [] : [new TypedResourceTargetSet($key, [$requested])]);
            $query = (new Query($connection))->table($name . '_records')->alias($name === 'warehouse' ? 'w' : 's')->pk('id');
            (new ThinkPhpQueryConstraintApplier())->apply($query, $engine->queryConstraint($context, $key, 'list', $targets));
            $ids = array_map('intval', (clone $query)->order('id')->column('id'));
            self::assertSame(count($ids), (int) (clone $query)->count());
            return $ids;
        };
        self::assertSame([1], $read('warehouse'));
        self::assertSame([12], $read('store'));
        self::assertSame([1], $read('warehouse', '101'));
        self::assertSame([], $read('warehouse', '102'));
        self::assertSame([12], $read('store', '202'));
        self::assertSame([], $read('store', '201'));
        foreach (['warehouse' => '103', 'store' => '203'] as $name => $foreignId) {
            try {
                $read($name, $foreignId);
                self::fail('Foreign tenant target accepted');
            } catch (DataAuthorizationException $error) {
                self::assertSame('AUTHZ_TARGET_TENANT_MISMATCH', $error->errorCode);
            }
        }
        $modes[1] = 'none';
        self::assertSame([], $read('warehouse'));
        self::assertSame([12], $read('store'));
        $modes = [1 => 'all', 2 => 'all'];
        self::assertSame([1, 2], $read('warehouse'));
        self::assertSame([11, 12], $read('store'));
        $allowed = ['fixture.store.read'];
        try {
            $read('warehouse');
            self::fail('Missing functional grant accepted');
        } catch (DataAuthorizationException $error) {
            self::assertSame('AUTHZ_PERMISSION_DENIED', $error->errorCode);
        }
        self::assertSame([11, 12], $read('store'));
    }
}

/** Fixture-only delegation; each declared resource has its own class and columns. */
abstract readonly class FixturePolicyProvider implements ResourcePolicyProvider
{
    public function __construct(private StandardResourcePolicyProvider $native) {}
    public function tenantConstraint(AuthorizationContext $context, ResourceOperation $operation): QueryConstraint
    {
        return $this->native->tenantConstraint($context, $operation);
    }
    public function requestedTargetConstraint(AuthorizationContext $context, ResourceOperation $operation, TypedResourceTargetCollection $targets): QueryConstraint
    {
        return $this->native->requestedTargetConstraint($context, $operation, $targets);
    }
    public function compilePredicate(AuthorizationContext $context, ResourceOperation $operation, EffectivePolicySet $policies): QueryConstraint
    {
        return $this->native->compilePredicate($context, $operation, $policies);
    }
    public function assertTargetsAllowed(AuthorizationContext $context, ResourceOperation $operation, TypedResourceTargetCollection $targets, EffectivePolicySet $policies): AuthorizationDecision
    {
        return $this->native->assertTargetsAllowed($context, $operation, $targets, $policies);
    }
    public function assertCreateAllowed(AuthorizationContext $context, ResourceOperation $operation, TypedResourceTargetCollection $targets, EffectivePolicySet $policies): AuthorizationDecision
    {
        return $this->native->assertCreateAllowed($context, $operation, $targets, $policies);
    }
}
final readonly class WarehouseFixturePolicyProvider extends FixturePolicyProvider {}
final readonly class StoreFixturePolicyProvider extends FixturePolicyProvider {}
