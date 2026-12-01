<?php

declare(strict_types=1);

namespace app\platform\controller;

use app\platform\services\PlatformOperatorSessionService;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Modules\Identity\Authorization\Application\RoleAdminService;
use PeanutAdmin\Modules\Identity\Authorization\TenantPublicRoleAuthorization;
use PeanutAdmin\Modules\Identity\Authorization\TenantSystemRoles;
use think\facade\Db;

final class PlatformRoleAuthorizationController extends BasePlatformController
{
    public function rows()
    {
        $params = $this->request->get();
        $this->requireFields($params, [], ['scope', 'tenant_id', 'page']);
        $scope = $params['scope'] ?? 'all';
        if (!in_array($scope, ['all', 'platform', 'public', 'tenant'], true) || (isset($params['tenant_id']) && $scope !== 'tenant')) {
            throw AdminAccessException::invalid('PLATFORM_ROLE_SCOPE_INVALID', 'Select a valid role scope.');
        }
        $canReadTenants = in_array($scope, ['all', 'tenant'], true)
            && app(PlatformOperatorSessionService::class)->canReadTenantRoleAuthorization($this->platformContext);
        if ($scope === 'tenant' && !$canReadTenants) {
            throw new AdminAccessException('PLATFORM_TENANT_ROLE_FORBIDDEN', 403, 'Tenant role access is required.');
        }
        $tenantId = $scope === 'tenant' ? $this->positive($params['tenant_id'] ?? null) : null;
        $page = $this->positive($params['page'] ?? 1);
        if ($page > 100000) {
            throw AdminAccessException::invalid('PLATFORM_ROLE_PAGE_INVALID', 'The page is outside the supported range.');
        }
        $pageSize = 100;
        $offset = ($page - 1) * $pageSize;
        $platform = Db::name('platform_role');
        $platformTotal = in_array($scope, ['all', 'platform'], true) ? (int) (clone $platform)->count() : 0;
        $platformRows = $offset < $platformTotal ? $platform->field('id,key,name,description,status,is_builtin')
            ->order('id')->limit($offset, $pageSize)->select()->toArray() : [];
        $public = in_array($scope, ['all', 'public'], true) ? $this->publicRows() : [];
        $publicTotal = count($public);
        $publicRows = array_slice($public, max(0, $offset - $platformTotal), $pageSize - count($platformRows));
        $tenantTotal = 0;
        $tenantRows = [];
        if ($canReadTenants) {
            $query = Db::name('role')->alias('role')->join('tenant tenant', 'tenant.id = role.tenant_id');
            if ($tenantId !== null) {
                $query->where('role.tenant_id', $tenantId);
            } else {
                $publicKeys = [TenantSystemRoles::OWNER, ...array_keys(TenantSystemRoles::DEFINITIONS)];
                $query->where(static fn($roles) => $roles->where('role.is_builtin', 0)
                    ->whereOr('role.key', 'not in', $publicKeys));
            }
            $tenantTotal = (int) (clone $query)->count();
            $remaining = $pageSize - count($platformRows) - count($publicRows);
            if ($remaining > 0 && $tenantTotal > 0) {
                $tenantRows = $query->field('role.id,role.key,role.name,role.description,role.status,role.is_builtin,role.tenant_id,tenant.display_name AS tenant_name')
                    ->order('role.tenant_id,role.id')->limit(max(0, $offset - $platformTotal - $publicTotal), $remaining)->select()->toArray();
            }
        }
        $rowData = static fn(array $row): array => [
            'id' => (string) $row['id'], 'key' => $row['key'], 'name' => $row['name'],
            'description' => $row['description'], 'status' => $row['status'], 'is_builtin' => (bool) $row['is_builtin'],
            'scope' => isset($row['tenant_id']) ? 'tenant' : 'platform',
            'tenant_id' => isset($row['tenant_id']) ? (string) $row['tenant_id'] : null,
            'tenant_name' => $row['tenant_name'] ?? null,
        ];
        return $this->data([
            'items' => [...array_map($rowData, $platformRows), ...$publicRows, ...array_map($rowData, $tenantRows)],
            'total' => $platformTotal + $publicTotal + $tenantTotal,
        ]);
    }

    public function tenantNodes()
    {
        $params = $this->request->get();
        $this->requireFields($params, ['tenant_id', 'role_id']);
        $nodes = $this->roles()->platformNodes(
            $this->positive($params['tenant_id']),
            $this->positive($params['role_id']),
        );
        if ($nodes['mode'] !== 'direct') {
            throw AdminAccessException::conflict('TENANT_DIRECT_AUTHORIZATION_INACTIVE', '该租户的菜单与接口授权尚未启用。');
        }
        return $this->data($nodes);
    }

    public function publicMemberNodes()
    {
        $this->requireFields($this->request->get(), []);
        return $this->data(app(TenantPublicRoleAuthorization::class)->memberNodes());
    }

    public function replacePublicMemberNodes()
    {
        $params = $this->request->put();
        $this->requireFields($params, ['node_keys', 'expected_revision', 'change_reason']);
        $keys = $params['node_keys'];
        $reason = is_string($params['change_reason']) ? trim($params['change_reason']) : '';
        if ($reason === '' || mb_strlen($reason) > 500 || ($keys !== null
            && (!is_array($keys) || !array_is_list($keys) || count($keys) > 1000
                || array_filter($keys, static fn($key): bool => !is_string($key) || $key === '' || strlen($key) > 160) !== []
                || count(array_unique($keys)) !== count($keys)))) {
            throw AdminAccessException::invalid('TENANT_PUBLIC_ROLE_NODES_INVALID', 'Distinct node keys and a reason are required.');
        }
        $revision = in_array($params['expected_revision'], [0, '0'], true) ? 0 : $this->positive($params['expected_revision']);
        return $this->data(app(TenantPublicRoleAuthorization::class)->replaceMemberNodes(
            $this->platformContext->core, $keys, $revision, $reason,
        ));
    }

    private function publicRows(): array
    {
        $roles = [
            TenantSystemRoles::OWNER => ['name' => '租户 Owner', 'description' => '保留固定的租户恢复职责。'],
            ...TenantSystemRoles::DEFINITIONS,
        ];
        $rows = [];
        foreach ($roles as $key => $definition) {
            $rows[] = [
                'id' => (string) (count($rows) + 1), 'key' => $key, 'scope' => 'public',
                'name' => $definition['name'], 'description' => $definition['description'],
                'status' => 'active', 'is_builtin' => true, 'tenant_id' => null, 'tenant_name' => null,
            ];
        }
        return $rows;
    }

    private function roles(): RoleAdminService
    {
        if (!method_exists(RoleAdminService::class, 'platformNodes')) {
            throw AdminAccessException::conflict('TENANT_DIRECT_AUTHORIZATION_INACTIVE', 'The direct role source is not available.');
        }
        return app(RoleAdminService::class);
    }

    private function requireFields(array $params, array $required, array $optional = []): void
    {
        $keys = array_keys($params);
        if (array_diff($keys, [...$required, ...$optional]) !== [] || array_diff($required, $keys) !== []) {
            throw AdminAccessException::invalid('PLATFORM_ROLE_INPUT_INVALID', 'Role request fields do not match the contract.');
        }
    }

    private function positive(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw AdminAccessException::invalid('PLATFORM_ROLE_INPUT_INVALID', 'A positive integer is required.');
        }
        return (int) $value;
    }
}
