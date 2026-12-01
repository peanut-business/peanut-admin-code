<?php

declare(strict_types=1);

namespace PeanutAdmin\DataPermission\Tests\Unit\Constraint;

use InvalidArgumentException;
use PDO;
use ThinkPhpTestConnection;
use PeanutAdmin\DataPermission\Constraint\AndConstraint;
use PeanutAdmin\DataPermission\Constraint\ColumnEquals;
use PeanutAdmin\DataPermission\Constraint\ColumnIn;
use PeanutAdmin\DataPermission\Constraint\ColumnReference;
use PeanutAdmin\DataPermission\Constraint\ExistsByContract;
use PeanutAdmin\DataPermission\Constraint\QueryConstraint;
use PeanutAdmin\DataPermission\Constraint\TenantEquals;
use PeanutAdmin\DataPermission\Constraint\ThinkPhpQueryConstraintApplier;
use PeanutAdmin\DataPermission\Exception\DataAuthorizationException;
use PeanutAdmin\Modules\Identity\access\Infrastructure\ThinkPhpTargetSetConstraintApplier;
use PeanutAdmin\Modules\Identity\DataPermission\Provider\ThinkPhpTargetSetMembershipProvider;
use PHPUnit\Framework\TestCase;
use think\db\Query;
use think\facade\Db;

final class QueryConstraintTest extends TestCase
{
    private ThinkPhpTargetSetMembershipProvider $targets;

    protected function setUp(): void
    {
        parent::setUp();
        $this->targets = new ThinkPhpTargetSetMembershipProvider();
        ThinkPhpTestConnection::fromPdo(new PDO('sqlite::memory:'));
    }

    public function testApplierProducesOnlyBoundStructuredQueryConditions(): void
    {
        $constraint = new AndConstraint([
            new TenantEquals(new ColumnReference('item.tenant_id'), 42),
            new ColumnEquals(new ColumnReference('item.owner_id'), 7),
            new ColumnIn(new ColumnReference('item.project_id'), ['A', 'B']),
        ]);
        $query = $this->applied($constraint);
        [$sql, $binds] = $this->compile($query);

        self::assertStringContainsString('`item`.`tenant_id`', $sql);
        self::assertStringContainsString('`item`.`project_id`', $sql);
        self::assertCount(4, $binds);
    }

    public function testTargetSetContractBindsOnlyTargetsRecordedForTheTenantAndSet(): void
    {
        $projects = array_map(static fn(int $id): string => 'project-' . $id, range(1, 501));
        $this->targets->recordTargets(42, 99, $projects);
        $this->targets->recordTargets(43, 99, ['other-tenant']);
        $this->targets->recordTargets(42, 100, ['other-set']);
        $column = new ColumnReference('item.project_id');
        [$sql, $binds] = $this->compile($this->applied(new ExistsByContract('data_permission.target-set', $column, 42, 99)));
        self::assertStringContainsString('`item`.`project_id` IN', $sql);
        self::assertStringContainsString(' OR ', $sql);
        self::assertStringNotContainsString('project-1', $sql);
        self::assertSame($projects, array_column(array_values($binds), 0));

        [$sql, $binds] = $this->compile($this->applied(new ExistsByContract('data_permission.target-set', $column, 43, 100)));
        self::assertStringContainsString('1 = 0', $sql);
        self::assertSame([], $binds);
    }

    public function testLargeRequestedTargetSetChunksColumnInAtFiveHundredItems(): void
    {
        $query = $this->applied(new ColumnIn(
            new ColumnReference('item.project_id'),
            array_map('strval', range(1, 1200)),
        ));

        [$sql, $binds] = $this->compile($query);
        self::assertStringContainsString('`item`.`project_id` IN', $sql);
        self::assertStringContainsString(' OR ', $sql);
        self::assertCount(1200, $binds);
    }

    public function testEmptyColumnInProducesAlwaysFalseCondition(): void
    {
        $query = $this->applied(new ColumnIn(new ColumnReference('item.id'), []));
        [$sql, $binds] = $this->compile($query);
        self::assertStringContainsString('1 = 0', $sql);
        self::assertSame([], $binds);
    }

    public function testColumnReferenceRejectsTenantControlledSqlFragments(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ColumnReference('item.id OR 1=1');
    }

    public function testUnknownConstraintTypesFailClosed(): void
    {
        $this->expectException(DataAuthorizationException::class);
        (new ThinkPhpQueryConstraintApplier(new ThinkPhpTargetSetConstraintApplier($this->targets)))->apply(
            Db::table('item')->alias('item'),
            new class implements QueryConstraint {},
        );
    }

    private function applied(QueryConstraint $constraint): Query
    {
        $query = new Query(Db::connect());
        $query->table('item');
        $query->alias('item');
        (new ThinkPhpQueryConstraintApplier(new ThinkPhpTargetSetConstraintApplier($this->targets)))->apply($query, $constraint);

        return $query;
    }

    /** @return array{string, array<string, array{mixed, int}>} */
    private function compile(Query $query): array
    {
        $query->parseOptions();
        $sql = $query->getConnection()->getBuilder()->select($query);

        return [$sql, $query->getBind(false)];
    }
}
