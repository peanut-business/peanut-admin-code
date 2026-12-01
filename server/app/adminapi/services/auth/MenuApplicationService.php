<?php

declare(strict_types=1);

namespace app\adminapi\services\auth;

use app\common\services\authorization\AdminAuthorizationService;
use app\common\services\authorization\MenuPermissionUsageQuery;
use app\common\validation\instance\InstanceToolAccessGuard;
use app\common\exception\BusinessException;
use think\facade\Db;
use PeanutAdmin\Modules\Identity\Platform\InstanceControlPlanePolicy;
use PeanutAdmin\Modules\Identity\Authorization\TenantRoleNodeGrantStore;
use PeanutAdmin\Modules\Identity\Menu\MenuAdministrationService;
use PeanutAdmin\Modules\Identity\Menu\MenuNavigation;
use app\common\enum\instance\DeploymentMode;
use PeanutAdmin\Kernel\Auth\TenantContext;

class MenuApplicationService
{
    /** @var list<array<string,mixed>>|null */
    private ?array $recordsCache = null;

    public function __construct(
        private readonly AdminAuthorizationService $authorization,
        private readonly MenuPermissionUsageQuery $permissionUsage,
        private readonly MenuAdministrationService $catalog,
    ) {}

    public function getMenuByAdminId(TenantContext $context, int $adminId): array
    {
        return $this->authorization->menusForAdminId($context, $adminId);
    }

    /** @return list<array<string,mixed>> */
    public function records(): array
    {
        if ($this->recordsCache !== null) {
            return $this->recordsCache;
        }
        $rows = [];
        foreach ($this->catalog->records() as $menu) {
            $perm = (string) ($menu['instance_permission'] ?? $menu['required_permission'] ?? '');
            $path = (string) ($menu['route_path'] ?? '');
            if (in_array($perm, InstanceControlPlanePolicy::tenantAdminPermissions(), true)
                || in_array($path, InstanceControlPlanePolicy::tenantAdminPaths(), true)) {
                continue;
            }
            $source = (string) ($menu['source'] ?? 'module');
            $navigationMode = $menu['navigation_mode'] ?? 'route';
            $rows[] = [
                'id' => (int) $menu['id'],
                'menu_key' => $menu['key'],
                'parent_key' => $menu['parent_key'],
                'module_key' => $menu['module_key'],
                'source' => $source,
                'managed' => $source !== 'custom',
                'type' => match ($menu['type']) {
                    'group' => 'M',
                    'action', 'operation' => 'A',
                    default => 'C',
                },
                'node_type' => $menu['type'] === 'page' && $navigationMode !== 'route'
                    ? 'link' : $menu['type'],
                'name' => $menu['name'],
                'icon' => $menu['icon'] ?? '',
                'sort' => -(int) $menu['sort_order'],
                'perms' => $perm,
                'paths' => $path,
                'navigation_mode' => $menu['type'] === 'link' && $navigationMode === 'route'
                    ? 'external-new-window' : $navigationMode,
                'component' => $menu['component_key'] ?? '',
                'is_show' => (int) $menu['is_show'],
                'is_cache' => (int) $menu['is_cache'],
                'is_disable' => (int) $menu['is_disable'],
                'status' => $menu['status'],
                'conflict' => $menu['menu_conflict_json'] ?? null,
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [-$a['sort'], $a['menu_key']] <=> [-$b['sort'], $b['menu_key']]);
        return $this->recordsCache = $rows;
    }

    public function getAll(TenantContext $context): array
    {
        $rows = $this->records();
        $direct = $this->authorization->directRoleAuthorization($context);
        if ($direct !== null) {
            foreach ($rows as &$row) {
                unset($row['perms']);
            }
            unset($row);
        }
        return linear_to_tree($rows, 'children', 'menu_key', 'parent_key');
    }

    public function getAllSimple(TenantContext $context): array
    {
        $direct = $this->authorization->directRoleAuthorization($context);
        $standalone = InstanceToolAccessGuard::fromConfiguredValue(config('deployment.mode'))->allows();
        if ($direct === null) {
            $available = array_column($this->authorization->assignableMenuRecords($context), null, 'menu_key');
            $rows = array_values(array_filter($this->records(), static fn(array $row): bool =>
                (int) $row['is_disable'] === 0 && $row['status'] === 'active'
                && ($row['source'] !== 'custom' || $standalone)
                && ($row['source'] !== 'module' || isset($available[$row['menu_key']]))));
        } else {
            $nodes = $direct->assignableNodes($standalone ? $context : $context->tenantId);
            $rows = [];
            foreach ($this->records() as $row) {
                $node = $nodes[$row['menu_key']] ?? null;
                if ($node === null || ($row['source'] === 'custom' && !$standalone)) {
                    continue;
                }
                unset($row['perms']);
                $rows[] = $row;
            }
        }
        if (DeploymentMode::fromConfiguredValue(config('deployment.mode')) === DeploymentMode::MultiTenant) {
            $rows = $this->catalog->applyTenantPresentation($context->tenantId, $rows);
            usort($rows, static fn(array $a, array $b): int => [-$a['sort'], $a['menu_key']] <=> [-$b['sort'], $b['menu_key']]);
        }
        if ($direct !== null) {
            $keys = array_fill_keys(array_column($rows, 'menu_key'), true);
            foreach ($rows as &$row) {
                if ($row['parent_key'] !== null && !isset($keys[$row['parent_key']])) {
                    $row['parent_key'] = null;
                }
            }
            unset($row);
            return linear_to_tree($rows, 'children', 'menu_key', 'parent_key');
        }
        do {
            $keys = array_fill_keys(array_column($rows, 'menu_key'), true);
            $before = count($rows);
            $rows = array_values(array_filter($rows, static fn(array $row): bool =>
                $row['parent_key'] === null || isset($keys[$row['parent_key']])));
        } while (count($rows) !== $before);
        return linear_to_tree($rows, 'children', 'menu_key', 'parent_key');
    }

    public function detail(string $key, ?TenantContext $context = null): array
    {
        $record = array_column($this->records(), null, 'menu_key')[$key] ?? [];
        if ($context !== null && $this->authorization->directRoleAuthorization($context) !== null) {
            unset($record['perms']);
        }
        return $record;
    }

    public function add(TenantContext $actor, array $params): bool
    {
        return (bool) Db::transaction(function () use ($actor, $params): bool {
            $legacy = $this->legacyBindingWritable($actor, $params);
            $this->recordsCache = null;
            $this->assertParent($params['parent_key'] ?? null);
            $permissionId = $legacy ? $this->validateBinding($params) : null;
            if ($legacy) {
                $this->validateActionIdentities($params);
            }
            $navigation = $this->navigation($params);
            $this->catalog->createCustom([
                'parent_key' => $params['parent_key'] ?? null,
                ...$this->presentation($params),
                'type' => $params['type'],
                ...$navigation,
                'instance_permission_id' => $permissionId,
            ]);
            return true;
        });
    }

    public function edit(TenantContext $actor, array $params): bool
    {
        return (bool) Db::transaction(function () use ($actor, $params): bool {
            $legacy = $this->legacyBindingWritable($actor, $params);
            $key = $params['menu_key'];
            $record = $this->detail($key);
            if ($record === []) {
                throw BusinessException::notFound('ADMIN_MENU_NOT_FOUND', '菜单不存在');
            }
            if (($params['parent_key'] ?? null) !== $record['parent_key']) {
                $this->assertParent($params['parent_key'] ?? null, $key);
            }
            if (!$record['managed'] && ($params['type'] === 'A' || ($params['navigation_mode'] ?? $record['navigation_mode']) !== 'route')) {
                foreach ($this->records() as $child) {
                    if ($child['parent_key'] === $key) {
                        throw BusinessException::conflict('ADMIN_MENU_HAS_CHILDREN', '请先处理下级菜单');
                    }
                }
            }
            $presentation = [...$this->presentation($params), 'parent_key' => $params['parent_key'] ?? null];
            if ($legacy) {
                $permissionId = $this->validateBinding($params);
                $this->validateActionIdentities($record['managed'] ? [...$params, 'type' => $record['type'], 'paths' => $record['paths']] : $params, $key);
                $native = array_column($this->catalog->records('tenant', true), null, 'key')[$key] ?? null;
                $presentation['instance_permission_id'] = $native !== null && ($params['perms'] ?? '') === ($native['required_permission'] ?? null)
                    ? null : $permissionId;
            }
            if (!$record['managed']) {
                $presentation += ['type' => $params['type'], ...$this->navigation($params, $record['navigation_mode'])];
            }
            $this->catalog->updatePresentation($key, $presentation);
            $this->recordsCache = null;
            return true;
        });
    }

    /** @return array{paths: string, navigation_mode: string, component: string} */
    private function navigation(array $params, string $existingMode = 'route'): array
    {
        $mode = $params['navigation_mode'] ?? $existingMode;
        $path = $params['paths'] ?? '';
        if ($params['type'] !== 'C') {
            return ['paths' => $path, 'navigation_mode' => 'route', 'component' => ''];
        }
        if ($mode === 'route') {
            return ['paths' => $path, 'navigation_mode' => $mode, 'component' => $params['component'] ?? ''];
        }

        if (!is_string($path) || !MenuNavigation::validLinkTarget($mode, $path)) {
            throw BusinessException::invalid('ADMIN_MENU_DESTINATION_INVALID', '请填写与打开方式匹配的有效地址');
        }
        return ['paths' => $path, 'navigation_mode' => $mode, 'component' => ''];
    }

    private function legacyBindingWritable(TenantContext $actor, array $params): bool
    {
        if (!class_exists(TenantRoleNodeGrantStore::class)
            || app(TenantRoleNodeGrantStore::class)->source($actor->tenantId, true) === 'legacy') {
            return true;
        }
        if (array_key_exists('perms', $params)) {
            throw BusinessException::conflict('TENANT_LEGACY_AUTHORIZATION_CLOSED', '请在菜单 API 绑定中设置接口。');
        }
        return false;
    }

    private function validateBinding(array $params): ?int
    {
        $permission = (string) ($params['perms'] ?? '');
        if ($permission === '') {
            return null;
        }
        $definition = Db::name('permission')->where('key', $permission)->where('status', 'active')->find();
        if ($definition === null || $definition['key'] !== $permission
            || str_starts_with($permission, 'platform.')
            || in_array($definition['module_key'], ['platform', 'instance.platform'], true)
            || in_array($permission, InstanceControlPlanePolicy::tenantAdminPermissions(), true)) {
            throw BusinessException::conflict('MENU_PERMISSION_INVALID', '请选择启用的租户权限包');
        }
        return (int) $definition['id'];
    }

    private function validateActionIdentities(array $params, ?string $key = null): void
    {
        $records = array_column($this->records(), null, 'menu_key');
        $key ??= '__new_menu__';
        $records[$key] = [...($records[$key] ?? []), ...$params, 'menu_key' => $key];
        $affected = [];
        foreach ($records as $record) {
            if (($record['type'] ?? '') !== 'A' || ($record['paths'] ?? '') === '' || ($record['perms'] ?? '') === '') {
                continue;
            }
            $page = $records[$record['parent_key'] ?? ''] ?? null;
            if (($page['type'] ?? '') !== 'C' || ($page['paths'] ?? '') === '') {
                continue;
            }
            $identity = $page['paths'] . "\0" . $record['paths'];
            if ($record['menu_key'] === $key || $record['parent_key'] === $key) {
                $affected[$identity] = true;
            }
        }
        $seen = [];
        foreach ($records as $record) {
            if (($record['type'] ?? '') !== 'A' || ($record['paths'] ?? '') === '' || ($record['perms'] ?? '') === '') {
                continue;
            }
            $page = $records[$record['parent_key'] ?? ''] ?? null;
            if (($page['type'] ?? '') !== 'C' || ($page['paths'] ?? '') === '') {
                continue;
            }
            $identity = $page['paths'] . "\0" . $record['paths'];
            if (isset($affected[$identity], $seen[$identity]) && $seen[$identity] !== $record['perms']) {
                throw BusinessException::conflict('ACTION_PERMISSION_BINDING_CONFLICT', '同一页面动作只能关联一个权限包');
            }
            $seen[$identity] = $record['perms'];
        }
    }

    public function delete(string $key, ?TenantContext $actor = null): bool
    {
        return (bool) Db::transaction(function () use ($key, $actor): bool {
            $record = $this->detail($key);
            if ($record === []) {
                throw BusinessException::notFound('ADMIN_MENU_NOT_FOUND', '菜单不存在');
            }
            if ($record['managed']) {
                throw BusinessException::conflict('MANAGED_MENU_DELETE_FORBIDDEN', '系统及模块贡献菜单请通过所属模块生命周期移除');
            }
            foreach ($this->records() as $row) {
                if ($row['parent_key'] === $key) {
                    throw BusinessException::conflict('ADMIN_MENU_HAS_CHILDREN', '请先处理下级菜单');
                }
            }
            if ($record['perms'] !== '' && $this->permissionUsage->assigned($record['perms'])) {
                throw BusinessException::conflict('ADMIN_MENU_IN_USE', '菜单权限已被角色使用');
            }
            $this->catalog->deleteCustom($key, $actor);
            $this->recordsCache = null;
            return true;
        });
    }

    public function updateStatus(string $key, int $disabled): bool
    {
        return (bool) Db::transaction(function () use ($key, $disabled): bool {
            $row = $this->detail($key);
            if ($row === []) {
                throw BusinessException::notFound('ADMIN_MENU_NOT_FOUND', '菜单不存在');
            }
            $this->catalog->updateStatus($key, $disabled);
            $this->recordsCache = null;
            return true;
        });
    }

    private function presentation(array $params): array
    {
        return [
            'name' => $params['name'],
            'icon' => $params['icon'] ?? '',
            'sort' => (int) ($params['sort'] ?? 0),
            'is_cache' => (int) ($params['is_cache'] ?? 0),
            'is_show' => (int) ($params['is_show'] ?? 1),
            'is_disable' => (int) ($params['is_disable'] ?? 0),
        ];
    }

    private function assertParent(?string $key, ?string $menuKey = null): void
    {
        $rows = array_column($this->records(), null, 'menu_key');
        $seen = $menuKey === null ? [] : [$menuKey => true];
        while ($key !== null) {
            if (isset($seen[$key])) {
                throw BusinessException::invalid('ADMIN_MENU_PARENT_INVALID', '菜单不可形成循环');
            }
            $seen[$key] = true;
            $parent = $rows[$key] ?? null;
            if ($parent === null || in_array($parent['node_type'], ['action', 'operation', 'link'], true)) {
                throw BusinessException::invalid('ADMIN_MENU_PARENT_INVALID', '上级菜单必须是有效的分组或页面');
            }
            $key = $parent['parent_key'];
        }
    }
}
