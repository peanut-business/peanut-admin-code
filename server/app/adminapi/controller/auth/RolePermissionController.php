<?php

declare(strict_types=1);

namespace app\adminapi\controller\auth;

use think\App;

use app\adminapi\controller\BaseAdminController;
use app\common\services\authorization\AdminAuthorizationService;
use app\common\services\authorization\DevelopmentGrantDelta;
use PeanutAdmin\Kernel\Auth\TenantContext;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Kernel\Authorization\Application\PageRequest;
use PeanutAdmin\Modules\Identity\Authorization\Application\RoleAdminService;

final class RolePermissionController extends BaseAdminController
{
    public function __construct(App $app, protected readonly RoleAdminService $roles)
    {
        parent::__construct($app);
    }
    public function detail()
    {
        $input = $this->fields($this->request->get(), ['role_id']);
        $actor = $this->tenantAdminContext();
        $roleId = $this->positive($input['role_id'] ?? null);
        if (app(AdminAuthorizationService::class)->directRoleAuthorization($actor) !== null) {
            return $this->data($this->roles->nodes($actor, $roleId));
        }
        return $this->data($this->project($this->roles->get(
            $actor->tenantId,
            $roleId,
        )));
    }

    public function replace()
    {
        $actor = $this->tenantAdminContext();
        $raw = $this->request->put();
        if (array_key_exists('development_delta', $raw)) {
            return $this->data($this->developmentDelta($actor, $raw));
        }
        if (app(AdminAuthorizationService::class)->directRoleAuthorization($actor) !== null) {
            return $this->replaceNodes($actor);
        }
        $input = $this->fields($this->request->put(), ['role_id', 'expected_revision', 'permission_keys']);
        if (!isset($input['expected_revision'])) {
            throw AdminAccessException::preconditionRequired();
        }
        $keys = $input['permission_keys'] ?? null;
        if (!is_array($keys) || !array_is_list($keys) || count($keys) > 1000
            || array_filter($keys, static fn(mixed $key): bool => !is_string($key) || $key === '' || strlen($key) > 160)) {
            throw AdminAccessException::invalid('ROLE_PERMISSION_INPUT_INVALID', 'A list of registered permission keys is required.');
        }
        return $this->data($this->project($this->roles->replacePermissions(
            $actor,
            $this->positive($input['role_id'] ?? null),
            $keys,
            $this->positive($input['expected_revision']),
        )));
    }

    private function developmentDelta(TenantContext $actor, array $input): array
    {
        DevelopmentGrantDelta::enabled();
        DevelopmentGrantDelta::assertRequest($input, ['development_delta', 'role_id', 'node_keys', 'api_ids', 'permission_keys', 'confirm_sha256', 'change_reason']);
        $tenant = DevelopmentGrantDelta::target($actor->tenantId, env('PEANUT_DEV_GRANT_TENANT_ID', ''));
        $id = DevelopmentGrantDelta::target($input['role_id'] ?? null, env('PEANUT_DEV_GRANT_ROLE_ID', ''));
        $role = $this->roles->get($tenant, $id);
        $key = (string) env('PEANUT_DEV_GRANT_ROLE_KEY', '');
        if ($key === '' || $role['key'] !== $key || $role['is_builtin'] || $role['status'] !== 'active') {
            throw new AdminAccessException('DEV_GRANT_TARGET_DENIED', 403, 'An explicitly configured non-built-in active test role is required.');
        }
        $direct = app(AdminAuthorizationService::class)->directRoleAuthorization($actor) !== null;
        if ($direct) {
            if (array_key_exists('permission_keys', $input)) {
                throw AdminAccessException::invalid('DEV_GRANT_INPUT_INVALID', 'Select direct node/API identifiers.');
            }
            $snapshot = $this->roles->nodes($actor, $id);
            if ($snapshot['mode'] !== 'direct' || $snapshot['key'] !== $key
                || (int) $snapshot['revision'] !== (int) $role['revision']) {
                throw AdminAccessException::revisionMismatch();
            }
            $wanted = ['node_keys' => DevelopmentGrantDelta::keys($input['node_keys'] ?? []),
                'api_ids' => DevelopmentGrantDelta::keys($input['api_ids'] ?? [])];
            $preview = DevelopmentGrantDelta::preview('role_direct', $tenant, $id, $key, (int) $snapshot['revision'],
                'member:' . $actor->memberId,
                ['node_keys' => $snapshot['node_keys'], 'api_ids' => $snapshot['api_ids']], $wanted,
                ['node_keys' => array_column(array_filter($snapshot['nodes'], static fn(array $row): bool => $row['assignable']), 'key'),
                    'api_ids' => array_column(array_filter($snapshot['api_options'], static fn(array $row): bool => $row['assignable']), 'id')]);
            return DevelopmentGrantDelta::execute($input, $preview, function (array $next) use ($actor, $id, $snapshot, $input): void {
                $this->roles->replaceNodes($actor, $id, $next['node_keys'], (int) $snapshot['revision'], $input['change_reason'], $next['api_ids']);
            });
        }
        if (array_key_exists('node_keys', $input) || array_key_exists('api_ids', $input)) {
            throw AdminAccessException::invalid('DEV_GRANT_INPUT_INVALID', 'Select legacy permission identifiers.');
        }
        $wanted = DevelopmentGrantDelta::keys($input['permission_keys'] ?? null);
        $preview = DevelopmentGrantDelta::preview('role_legacy', $tenant, $id, $key, (int) $role['revision'],
            'member:' . $actor->memberId, ['permission_keys' => $role['permission_keys']],
            ['permission_keys' => $wanted], ['permission_keys' => $this->roles->assignableDevelopmentPermissionKeys($tenant, $wanted)]);
        return DevelopmentGrantDelta::execute($input, $preview, function (array $next) use ($actor, $id, $role): void {
            $this->roles->replacePermissions($actor, $id, $next['permission_keys'], (int) $role['revision']);
        });
    }

    private function replaceNodes(TenantContext $actor)
    {
        $input = $this->fields($this->request->put(), ['role_id', 'expected_revision', 'node_keys', 'change_reason', 'api_ids']);
        if (!isset($input['expected_revision'])) {
            throw AdminAccessException::preconditionRequired();
        }
        $keys = $input['node_keys'] ?? null;
        $reason = $input['change_reason'] ?? null;
        $apis = $input['api_ids'] ?? null;
        if (!is_array($keys) || !array_is_list($keys) || !is_string($reason)
            || (array_key_exists('api_ids', $input) && !is_array($apis))) {
            throw AdminAccessException::invalid('ROLE_NODE_INPUT_INVALID', 'Node keys and a change reason are required.');
        }
        return $this->data($this->roles->replaceNodes(
            $actor,
            $this->positive($input['role_id'] ?? null),
            $keys,
            $this->positive($input['expected_revision']),
            $reason,
            $apis,
        ));
    }

    public function catalog()
    {
        if (app(AdminAuthorizationService::class)->directRoleAuthorization($this->tenantAdminContext()) !== null) {
            throw AdminAccessException::notFound();
        }
        $input = $this->fields($this->request->get(), ['page_no', 'page_size', 'search']);
        $search = $input['search'] ?? '';
        if (!is_string($search) || mb_strlen($search) > 120) {
            throw AdminAccessException::invalid('ROLE_PERMISSION_INPUT_INVALID', 'A bounded permission search is required.');
        }
        $page = new PageRequest($this->positive($input['page_no'] ?? 1), $this->positive($input['page_size'] ?? 20));
        return $this->data($this->roles->permissionCatalog($this->tenantAdminContext()->tenantId, $page, trim($search))
            + ['page_no' => $page->page, 'page_size' => $page->pageSize]);
    }

    public function apis()
    {
        if (app(AdminAuthorizationService::class)->directRoleAuthorization($this->tenantAdminContext()) !== null) {
            throw AdminAccessException::notFound();
        }
        $input = $this->fields($this->request->get(), ['permission_key']);
        $key = $input['permission_key'] ?? null;
        if (!is_string($key) || $key === '' || strlen($key) > 160
            || !app(\app\common\infrastructure\authorization\CoreTenantModuleAdminBridge::class)->registeredPermission($this->tenantAdminContext()->tenantId, $key)) {
            throw AdminAccessException::notFound();
        }
        return $this->data(app(\PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog::class)->bundle($key));
    }

    private function project(array $role): array
    {
        return ['role_id' => $role['id'], 'key' => $role['key'], 'revision' => $role['revision'],
            'permission_keys' => $role['permission_keys']];
    }

    private function fields(array $input, array $allowed): array
    {
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw AdminAccessException::invalid('ROLE_PERMISSION_INPUT_INVALID', 'Unknown permission request fields are rejected.');
        }
        return $input;
    }

    private function positive(mixed $value): int
    {
        if ((!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1)) || (int) $value < 1) {
            throw AdminAccessException::invalid('ROLE_PERMISSION_INPUT_INVALID', 'A positive integer is required.');
        }
        return (int) $value;
    }
}
