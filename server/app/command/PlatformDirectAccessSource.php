<?php

declare(strict_types=1);

namespace app\command;

use app\common\execution\ContextualCommand;
use app\common\execution\CurrentExecutionContext;
use app\common\execution\ExecutionContextStore;
use app\platform\query\PlatformRoleNodeSource;
use DateTimeImmutable;
use PeanutAdmin\Kernel\Context\PlatformContext;
use PeanutAdmin\Kernel\Module\ModuleAvailability;
use PeanutAdmin\Modules\Identity\Contract\PlatformRoleAuthorizationPreview;
use PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog;
use PeanutAdmin\Modules\Identity\Platform\Application\PlatformAccessAdminService;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformRoleDirectGrantStore;
use PeanutAdmin\Modules\Identity\Policy\DemoAccountPolicy;
use PeanutAdmin\Modules\Identity\Platform\Authorization\ThinkPhpPlatformAuthorizationRepository;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/** Native console entry for the existing platform role writer and directory comparator. */
final class PlatformDirectAccessSource extends ContextualCommand
{
    public static function __make(\think\App $app): self
    {
        return new self($app->make(ExecutionContextStore::class), $app->make(CurrentExecutionContext::class));
    }

    protected function configure(): void
    {
        $this->setName('identity:platform-access-source')
            ->setDescription('Preview, select or roll back the Platform menu/API authorization source')
            ->addOption('operator', null, Option::VALUE_REQUIRED, 'Exact active Platform bootstrap owner operator ID')
            ->addOption('action', null, Option::VALUE_REQUIRED, 'preview, apply or rollback', 'preview')
            ->addOption('expected-plan', null, Option::VALUE_REQUIRED, 'Plan SHA-256 from a reviewed preview')
            ->addOption('reason', null, Option::VALUE_REQUIRED, 'Audit reason for apply or rollback');
    }

    protected function handle(Input $input, Output $output): int
    {
        $id = (string) $input->getOption('operator');
        $action = (string) $input->getOption('action');
        $reason = trim((string) $input->getOption('reason'));
        $expectedPlan = (string) $input->getOption('expected-plan');
        if (PHP_SAPI !== 'cli' || !$this->establishedInstanceContext()
            || preg_match('/^[1-9][0-9]{0,17}$/D', $id) !== 1
            || !in_array($action, ['preview', 'apply', 'rollback'], true)
            || ($action === 'apply' && preg_match('/^[a-f0-9]{64}$/D', $expectedPlan) !== 1)
            || ($action !== 'preview' && ($reason === '' || mb_strlen($reason) > 500))) {
            throw new \DomainException('PLATFORM_DIRECT_MIGRATION_INPUT_INVALID');
        }
        $context = $this->executionContext()->current();
        $store = app(PlatformRoleDirectGrantStore::class);
        $access = app(PlatformAccessAdminService::class);
        $source = app(PlatformRoleNodeSource::class);
        $preview = app(PlatformRoleAuthorizationPreview::class);
        $modules = app(ModuleAvailability::class);
        $result = Db::transaction(function () use ($id, $action, $reason, $expectedPlan, $context, $store, $access, $source, $preview, $modules): array {
            if ($action !== 'preview') {
                // Match the native Platform role/operator writer's lock order.
                Db::name('platform_operator')->where('status', 'active')->order('id')->lock(true)->column('id');
            }
            $accountId = Db::name('platform_operator')->alias('operator')
                ->join('account account', "account.id = operator.account_id AND account.status = 'active'")
                ->join('platform_operator_role membership', 'membership.platform_operator_id = operator.id')
                ->join('platform_role role', "role.id = membership.platform_role_id AND role.status = 'active'")
                ->where('operator.id', $id)->where('operator.status', 'active')
                ->where('role.key', 'platform.bootstrap-owner')->where('role.is_builtin', 1)->value('operator.account_id');
            if ($accountId === null || app(DemoAccountPolicy::class)->platformMutationLocked((int) $accountId)) {
                throw new \DomainException('PLATFORM_DIRECT_MIGRATION_OWNER_REQUIRED');
            }
            $actor = PlatformContext::fromTrustedAutomation(
                (int) $accountId, (int) $id, 'platform-web', $context->requestId(), new DateTimeImmutable(),
            );
            $store->assertReady();
            $mode = $store->source($action !== 'preview');
            if (($action === 'apply' && $mode !== 'legacy') || ($action === 'rollback' && $mode !== 'direct')) {
                throw new \DomainException('PLATFORM_ROLE_SOURCE_CONFLICT');
            }
            if (!$store->menuBindingReady()) {
                throw new \DomainException('PLATFORM_MENU_API_SCHEMA_NOT_READY');
            }
            if ($action === 'rollback') {
                $this->assertLiveProjection($this->assignments([]), $store, false);
                $access->rollbackDirectRoleSource($actor, $reason);
                return ['source' => 'legacy'];
            }
            $nodes = $source->authoritativeCandidate(['role_ids' => [], 'role_assignments' => []])['nodes'];
            $roles = $this->assignments($nodes);
            $assignments = array_column($roles, 'assignment');
            $audit = $preview->auditCatalog($actor, ['role_ids' => array_column($assignments, 'role_id'),
                'nodes' => $nodes, 'role_assignments' => $assignments], $modules);
            $digest = $store->catalogDigest($nodes, $action !== 'preview');
            $bootstrap = $this->bootstrapReport($roles, $modules);
            $plan = hash('sha256', json_encode([$mode, $digest, $roles, $audit, $bootstrap], JSON_THROW_ON_ERROR));
            if ($action === 'preview') {
                $liveDifferences = $mode === 'direct' ? $this->liveDifferences($roles, $store, false) : null;
                return ['source' => $mode, 'plan_sha256' => $plan, 'roles' => $roles,
                    'audit' => $audit, 'bootstrap' => $bootstrap,
                    'live_equivalence' => $liveDifferences === null ? null : [
                        'equivalent' => $liveDifferences === [], 'differences' => $liveDifferences,
                    ],
                ];
            }
            if (($audit['equivalent'] ?? false) !== true || $bootstrap['equivalent'] !== true) {
                throw new \DomainException('PLATFORM_DIRECT_MIGRATION_NOT_EQUIVALENT');
            }
            if (!hash_equals($expectedPlan, $plan)) {
                throw new \DomainException('PLATFORM_DIRECT_MIGRATION_PLAN_STALE');
            }
            foreach ($assignments as $role) {
                $access->replaceRoleNodes($actor, $role['role_id'], $role['node_keys'], $role['expected_revision'],
                    $digest, $reason, $source->authoritativeCandidate(...));
            }
            $this->assertLiveProjection($roles, $store, true);
            $access->activateDirectRoleSource($actor, $preview, $modules, $digest, $reason, $source->authoritativeCandidate(...));
            return ['source' => 'direct', 'roles' => $roles, 'audit' => $audit, 'bootstrap' => $bootstrap];
        });
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return 0;
    }

    private function assignments(array $nodes): array
    {
        $roles = Db::name('platform_role')->where('status', 'active')->order('id')
            ->field('id,key,is_builtin,revision')->select()->toArray();
        $grants = [];
        foreach (Db::name('platform_role_permission')->alias('binding')
            ->join('permission permission', 'permission.id = binding.permission_id')
            ->where('permission.status', 'active')->whereLike('permission.key', 'platform.%')
            ->whereIn('binding.platform_role_id', array_column($roles, 'id'))
            ->field('binding.platform_role_id,permission.key')->select()->toArray() as $row) {
            $grants[$row['platform_role_id']][$row['key']] = true;
        }
        $apiKeys = [];
        foreach (Db::name('permission_api')->alias('binding')
            ->join('permission permission', 'permission.id = binding.permission_id')
            ->join('system_api endpoint', 'endpoint.id = binding.api_id')
            ->where('permission.status', 'active')->whereLike('permission.key', 'platform.%')
            ->where('endpoint.audience', 'platform')->where('endpoint.status', 'active')
            ->where('endpoint.access_mode', 'platform_permission')
            ->field('binding.api_id,permission.key')->select()->toArray() as $row) {
            $apiKeys[$row['key']][$row['api_id']] = true;
        }
        $result = [];
        foreach ($roles as $role) {
            $keys = $grants[$role['id']] ?? [];
            $owner = (int) $role['is_builtin'] === 1 && $role['key'] === 'platform.bootstrap-owner';
            $primary = [];
            foreach (array_keys($keys) as $key) {
                $primary += $apiKeys[$key] ?? [];
            }
            $selected = [];
            foreach ($nodes as $node) {
                $apiIds = $node['api_ids'];
                if ($apiIds === []) {
                    if ($node['type'] === 'operation' && isset($keys[$node['key']])) {
                        $selected[] = $node['key'];
                    }
                    continue;
                }
                if (array_diff_key(array_fill_keys($apiIds, true), $primary) === []) {
                    $selected[] = $node['key'];
                }
            }
            sort($selected, SORT_STRING);
            $ownerPrimary = [];
            $ownerKeys = $owner ? ThinkPhpPlatformAuthorizationRepository::bootstrapOwnerPermissionKeys() : [];
            if ($owner) {
                foreach ($ownerKeys as $key) {
                    $ownerPrimary += $apiKeys[$key] ?? [];
                }
            }
            $expected = array_keys($primary + $ownerPrimary);
            sort($expected, SORT_STRING);
            $keys = array_keys($keys + array_fill_keys($ownerKeys, true));
            sort($keys, SORT_STRING);
            $result[] = [
                'role_key' => $role['key'], 'bootstrap_owner' => $owner,
                'legacy_primary_api_ids' => $expected, 'legacy_permission_keys' => $keys, 'assignment' => [
                'role_id' => (int) $role['id'], 'expected_revision' => (int) $role['revision'], 'node_keys' => $selected,
            ]];
        }
        return $result;
    }

    private function assertLiveProjection(array $roles, PlatformRoleDirectGrantStore $store, bool $staged): void
    {
        $differences = $this->liveDifferences($roles, $store, $staged);
        if ($differences !== []) {
            $code = $staged ? 'PLATFORM_DIRECT_MIGRATION_NOT_EQUIVALENT' : 'PLATFORM_ROLLBACK_NOT_EQUIVALENT';
            throw new \DomainException($code . ': ' . json_encode($differences, JSON_THROW_ON_ERROR));
        }
    }

    private function liveDifferences(array $roles, PlatformRoleDirectGrantStore $store, bool $staged): array
    {
        $revisions = [];
        foreach ($roles as $role) {
            if (!$role['bootstrap_owner']) {
                $selection = $role['assignment'];
                $revisions[$selection['role_id']] = $selection['expected_revision'] + (int) $staged;
            }
        }
        $projected = $store->liveRoleGrantsBatch($revisions);
        $bootstrapIds = $this->bootstrapApiIds();
        $requiredKeys = $this->registeredPrerequisiteKeys();
        $differences = [];
        foreach ($roles as $role) {
            $roleId = $role['assignment']['role_id'];
            $after = $role['bootstrap_owner'] ? [
                'api_ids' => $bootstrapIds,
                'permission_keys' => ThinkPhpPlatformAuthorizationRepository::bootstrapOwnerPermissionKeys(),
                'prerequisite_keys' => ThinkPhpPlatformAuthorizationRepository::bootstrapOwnerPermissionKeys(),
            ] : $projected[$roleId];
            $ids = array_keys($after['api_ids']);
            $keys = $after['permission_keys'];
            sort($ids, SORT_STRING);
            sort($keys, SORT_STRING);
            $beforePrerequisites = array_values(array_intersect($role['legacy_permission_keys'], $requiredKeys));
            $afterPrerequisites = array_values(array_intersect($after['prerequisite_keys'], $requiredKeys));
            sort($afterPrerequisites, SORT_STRING);
            if ($ids !== $role['legacy_primary_api_ids'] || $keys !== $role['legacy_permission_keys']
                || $afterPrerequisites !== $beforePrerequisites) {
                $differences[$roleId] = [
                    'direct_only_api_ids' => array_values(array_diff($ids, $role['legacy_primary_api_ids'])),
                    'legacy_only_api_ids' => array_values(array_diff($role['legacy_primary_api_ids'], $ids)),
                    'direct_only_keys' => array_values(array_diff($keys, $role['legacy_permission_keys'])),
                    'legacy_only_keys' => array_values(array_diff($role['legacy_permission_keys'], $keys)),
                    'direct_only_prerequisites' => array_values(array_diff($afterPrerequisites, $beforePrerequisites)),
                    'legacy_only_prerequisites' => array_values(array_diff($beforePrerequisites, $afterPrerequisites)),
                ];
            }
        }
        return $differences;
    }

    /** @return list<string> */
    private function registeredPrerequisiteKeys(): array
    {
        $keys = [];
        $requirements = Db::name('system_api')->where('audience', 'platform')->where('status', 'active')
            ->where('access_mode', 'platform_permission')->column('prerequisite_permission_keys');
        foreach ($requirements as $json) {
            $keys += array_fill_keys(json_decode($json, true, 32, JSON_THROW_ON_ERROR), true);
        }
        return array_keys($keys);
    }

    private function bootstrapReport(array $roles, ModuleAvailability $modules): array
    {
        $keys = ThinkPhpPlatformAuthorizationRepository::bootstrapOwnerPermissionKeys();
        sort($keys, SORT_STRING);
        $ids = array_keys($this->bootstrapApiIds());
        sort($ids, SORT_STRING);
        $rows = $ids === [] ? [] : Db::name('system_api')->whereIn('id', $ids)
            ->field('id,method,path,module_key,prerequisite_permission_keys')->select()->toArray();
        $routes = [];
        foreach (app(ApiPermissionCatalog::class)->applyPlatformAccessConstraints($rows, $keys, $modules) as $row) {
            $routes[] = $row['method'] . ' ' . $row['path'];
        }
        $required = [
            'GET /platformapi/v1/platform-control-plane-query/operators', 'GET /platformapi/v1/platform-control-plane-query/roles', 'GET /platformapi/v1/platform-role-node-write/role-nodes',
            'POST /platformapi/v1/platform-access/create-operator', 'POST /platformapi/v1/platform-access/update-operator',
            'POST /platformapi/v1/platform-access/replace-operator-roles', 'POST /platformapi/v1/platform-access/activate-operator',
            'POST /platformapi/v1/platform-access/suspend-operator', 'POST /platformapi/v1/platform-access/close-operator',
            'POST /platformapi/v1/platform-access/create-role', 'POST /platformapi/v1/platform-access/update-role', 'POST /platformapi/v1/platform-access/archive-role',
            'POST /platformapi/v1/platform-role-node-write/prepare', 'POST /platformapi/v1/platform-role-node-write/save',
        ];
        $owners = [];
        foreach ($roles as $role) {
            if (!$role['bootstrap_owner']) {
                continue;
            }
            $owners[(string) $role['assignment']['role_id']] = [
                'direct_only_api_ids' => array_values(array_diff($ids, $role['legacy_primary_api_ids'])),
                'legacy_only_api_ids' => array_values(array_diff($role['legacy_primary_api_ids'], $ids)),
                'direct_only_keys' => array_values(array_diff($keys, $role['legacy_permission_keys'])),
                'legacy_only_keys' => array_values(array_diff($role['legacy_permission_keys'], $keys)),
            ];
        }
        $missing = array_values(array_diff($required, $routes));
        return [
            'equivalent' => $owners !== [] && $missing === []
                && !array_filter($owners, static fn(array $differences): bool => (bool) array_filter($differences)),
            'roles' => $owners,
            'missing_recovery_routes' => $missing,
        ];
    }

    /** @return array<string,true> */
    private function bootstrapApiIds(): array
    {
        $keys = ThinkPhpPlatformAuthorizationRepository::bootstrapOwnerPermissionKeys();
        $rows = Db::name('system_api')->where('audience', 'platform')->where('status', 'active')
            ->where('access_mode', 'platform_permission')->field('id,default_permission_keys')->select()->toArray();
        $ids = [];
        foreach ($rows as $endpoint) {
            $primary = json_decode($endpoint['default_permission_keys'], true, 32, JSON_THROW_ON_ERROR);
            if (array_intersect($keys, $primary) !== []) {
                $ids[$endpoint['id']] = true;
            }
        }
        return $ids;
    }
}
