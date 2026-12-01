<?php

declare(strict_types=1);

namespace app\common\infrastructure\authorization;

use app\common\validation\instance\InstanceToolAccessGuard;
use app\common\enum\instance\DeploymentMode;
use app\platform\infrastructure\module\ThinkPhpModuleGovernanceProvider;
use PeanutAdmin\Kernel\Auth\TenantContext;
use PeanutAdmin\Kernel\Authorization\TenantAuthorizationRepository;
use PeanutAdmin\Kernel\Menu\MenuDefinition;
use PeanutAdmin\Kernel\Menu\MenuCatalogRepository;
use PeanutAdmin\Kernel\Menu\MenuRegistry;
use PeanutAdmin\Modules\Identity\Authorization\CorePermissionCatalog;
use PeanutAdmin\Modules\Identity\Authorization\TenantRoleNodeAuthorization;
use PeanutAdmin\Modules\Identity\Contract\TenantAuthorizationQuery;
use PeanutAdmin\Modules\Identity\Menu\MenuAdministrationService;
use PeanutAdmin\Modules\Identity\Module\TenantEntitlementService;
use PeanutAdmin\Modules\Identity\Auth\TenantAuthService;
use think\facade\Cache;
use think\facade\Db;

/**
 * Adapts the deployment catalog and tenant license to the Admin Shell menu payload.
 *
 * The bridge is read-only: Plugin installation owns deployment state, the platform
 * owns tenant licenses, and Core RBAC owns member Permission grants.
 */
final class CoreTenantModuleAdminBridge
{
    private const APPLICATION_PERMISSION_OWNER = 'peanut.admin';
    private const CUSTOM_MENU_OWNER = 'application';

    /** @var array<string,array{key:string,module_key:string|null,status:string}|null> */
    private array $permissionStateCache = [];

    /** @var list<string>|null */
    private ?array $deploymentModulesCache = null;

    /** @var list<array<string,mixed>>|null */
    private ?array $menuRecordsCache = null;

    public function __construct(
        private readonly ThinkPhpModuleGovernanceProvider $moduleGovernance,
        private readonly TenantAuthorizationRepository $authorization,
        private readonly MenuCatalogRepository $menuCatalog,
        private readonly TenantAuthorizationQuery $identityAuthorization,
        private readonly MenuAdministrationService $menuAdministration,
        private readonly TenantEntitlementService $entitlements,
    ) {}

    /** @return list<string> */
    public function managedMenuKeys(): array
    {
        return array_column($this->menuAdministration->records(), 'key');
    }

    public function directRoleAuthorization(TenantContext $context): ?TenantRoleNodeAuthorization
    {
        if (!class_exists(TenantRoleNodeAuthorization::class)) {
            return null;
        }
        $authorization = app(TenantRoleNodeAuthorization::class);
        return $authorization->source($context) === 'direct' ? $authorization : null;
    }

    /**
     * Returns the effective permission keys without constructing menu projections.
     * @return list<string>
     */
    public function permissionsOnly(TenantContext $tenantContext): array
    {
        if ($tenantContext->tenantId < 1
            || $tenantContext->memberId < 1) {
            return [];
        }

        $permissions = $this->basePermissions($tenantContext);
        return $permissions;
    }

    /** @return array{menu:list<array<string,mixed>>,permissions:list<string>} */
    public function accessData(mixed $tenantContext): array
    {
        $direct = $tenantContext instanceof TenantContext ? $this->directRoleAuthorization($tenantContext) : null;
        $data = $this->accessProjection($tenantContext, false, direct: $direct);
        return ['menu' => $data['menu'], 'permissions' => $data['permissions']];
    }

    /** @param list<array<string,mixed>> $menus @return list<array<string,mixed>> */
    public function tenantMenuPresentation(int $tenantId, array $menus): array
    {
        return DeploymentMode::fromConfiguredValue(config('deployment.mode')) === DeploymentMode::MultiTenant
            ? $this->menuAdministration->applyTenantPresentation($tenantId, $menus)
            : $menus;
    }

    /**
     * Lightweight, revision-keyed cached payload for /adminapi/v1/auth/tenant-session/info.
     * Skips unused registered_permissions / registered_system_menu_permissions calculations.
     *
     * @return array{menu:list<array<string,mixed>>,permissions:list<string>,system_menu_rows:list<array<string,mixed>>,managed_menu_keys:list<string>,assignable_menu_records:list<array<string,mixed>>,action_bindings?:list<array<string,mixed>>,authorization_source?:'direct',api_access?:list<array{method:string,path:string}>}
     */
    public function userAccessData(TenantContext $tenantContext): array
    {
        if ($tenantContext->tenantId < 1 || $tenantContext->memberId < 1) {
            return ['menu' => [], 'permissions' => [], 'system_menu_rows' => [], 'managed_menu_keys' => [], 'assignable_menu_records' => []];
        }
        $direct = $this->directRoleAuthorization($tenantContext);
        $pdo = Db::connect()->getPdo();
        if ($direct !== null || ($pdo !== false && $pdo->inTransaction())) {
            return $this->accessProjection($tenantContext, false, true, $direct);
        }
        $cacheKey = $this->memberProjectionKey($tenantContext, 'admin:user-access:v4');
        return Cache::remember(
            $cacheKey,
            fn(): array => $this->accessProjection($tenantContext, false, true),
            300,
        );
    }

    /**
     * One read-only Admin Shell projection; all qualification inputs are read here.
     * @return array{menu:list<array<string,mixed>>,permissions:list<string>,registered_permissions:list<string>,registered_system_menu_permissions:list<string>,managed_menu_keys:list<string>,system_menu_rows:list<array<string,mixed>>,assignable_menu_records:list<array<string,mixed>>}
     */
    public function adminShellAccessData(TenantContext $tenantContext): array
    {
        return $this->accessProjection($tenantContext, true, direct: $this->directRoleAuthorization($tenantContext));
    }

    /** Local values never survive this call or bypass a later independent qualification. */
    private function accessProjection(
        mixed $tenantContext,
        bool $includeShell,
        bool $includeActionBindings = false,
        ?TenantRoleNodeAuthorization $direct = null,
    ): array
    {
        if (!$tenantContext instanceof TenantContext
            || $tenantContext->tenantId < 1
            || $tenantContext->memberId < 1) {
            return ['menu' => [], 'permissions' => [], 'registered_permissions' => [],
                'registered_system_menu_permissions' => [], 'managed_menu_keys' => [],
                'system_menu_rows' => [], 'assignable_menu_records' => []];
        }

        if ($direct !== null) {
            $selected = $direct->selectedNodeKeys($tenantContext);
            $menu = $this->directMenuRecords($selected);
            return [
                'menu' => $menu,
                'permissions' => $direct->grantedOperations($tenantContext),
                'registered_permissions' => [],
                'registered_system_menu_permissions' => [],
                'managed_menu_keys' => array_column($this->cachedMenuRecords(), 'key'),
                'system_menu_rows' => [],
                'assignable_menu_records' => $menu,
                'authorization_source' => 'direct',
                'api_access' => $includeActionBindings ? $direct->grantedApiAccess($tenantContext) : [],
                'action_bindings' => $includeActionBindings
                    ? $this->directActionBindings(
                        $menu, [...$selected, ...$direct->ownerRecoveryActionKeys($tenantContext)], includeGroupActions: true,
                    )
                    : [],
            ];
        }

        $permissions = $this->basePermissions($tenantContext);
        $tenantOwner = $this->isTenantOwner($tenantContext);
        $deploymentModules = $this->cachedDeploymentModules();
        $permissionsInPlans = ($tenantOwner || $includeShell)
            ? $this->entitlements->permissionKeys($tenantContext->tenantId) : [];
        $installed = array_fill_keys($deploymentModules, true);
        $activeOwners = [self::APPLICATION_PERMISSION_OWNER, 'instance.tenant', ...$deploymentModules];
        $nativeRecords = $this->cachedMenuRecords();
        $allowStandaloneMenus = InstanceToolAccessGuard::fromConfiguredValue(config('deployment.mode'))->allows();
        $definitions = $this->activeDefinitionsFromRecords($nativeRecords, $allowStandaloneMenus);
        $corePermissions = ($tenantOwner || $includeShell) ? $this->registeredCoreTenantPermissions() : [];
        $registeredPermissions = ($tenantOwner || $includeShell)
            ? $this->registeredSubset(
                array_values(array_intersect($this->registeredPermissionsForOwners($activeOwners, $corePermissions), $permissionsInPlans)),
                installed: $installed,
            ) : [];
        $roleKeys = $this->identityAuthorization->legacyMenuRoleKeys($tenantContext);
        $visible = (new MenuRegistry($definitions))->visible(
            'admin-web',
            static fn(string $moduleKey): bool => ($allowStandaloneMenus && $moduleKey === self::CUSTOM_MENU_OWNER) || isset($installed[$moduleKey]),
            static fn(): bool => true,
            static fn(string $permission): bool => in_array($permission, $roleKeys, true),
        );
        $licensedKeys = $this->identityAuthorization->legacyMenuKeys($tenantContext->tenantId);
        $menuRows = $this->renderServerMenuRecords($visible, $nativeRecords, $roleKeys);
        $systemMenus = [];
        $data = [
            'menu' => $this->licensedMenuRows($menuRows, $licensedKeys, $tenantOwner),
            'permissions' => array_values(array_unique($permissions)),
        ];
        if ($includeShell) {
            $data['registered_permissions'] = $registeredPermissions;
            $data['registered_system_menu_permissions'] = $this->registeredSubset(
                array_values(array_intersect(
                    $this->registeredSystemMenuPermissionsForOwners($activeOwners, $corePermissions, $nativeRecords),
                    $permissionsInPlans,
                )),
                installed: $installed,
            );
            $data['managed_menu_keys'] = array_column($nativeRecords, 'key');
            $data['system_menu_rows'] = $systemMenus;
            $assignable = (new MenuRegistry($definitions))->visible(
                'admin-web',
                static fn(string $moduleKey): bool => isset($installed[$moduleKey]),
                static fn(): bool => true,
                static fn(string $permission): bool => in_array($permission, $permissionsInPlans, true),
            );
            $data['assignable_menu_records'] = $this->licensedMenuRows($this->renderServerMenuRecords($assignable, $nativeRecords, null), $licensedKeys);
        } elseif ($includeActionBindings) {
            $data['managed_menu_keys'] = array_column($nativeRecords, 'key');
            $data['system_menu_rows'] = $systemMenus;
            $data['assignable_menu_records'] = $data['menu'];
            $roleSet = array_fill_keys($roleKeys, true);
            $licensed = array_fill_keys($licensedKeys, true);
            $actions = [];
            foreach ($nativeRecords as $node) {
                $gate = $node['instance_permission'] ?? $node['required_permission'] ?? $node['key'];
                if (isset($licensed[$node['key']], $roleSet[$gate])) {
                    $actions[] = $node['key'];
                }
            }
            $recovery = $tenantOwner ? app(TenantRoleNodeAuthorization::class)->ownerRecoveryActionKeys($tenantContext) : [];
            $data['action_bindings'] = $this->directActionBindings($data['menu'], [...$actions, ...$recovery]);
        }
        return $data;
    }

    /** @return list<array<string,mixed>> */
    public function assignableMenuRecords(int $tenantId): array
    {
        if ($tenantId < 1) {
            return [];
        }
        $deploymentModules = $this->cachedDeploymentModules();
        $permissions = $this->entitlements->permissionKeys($tenantId);
        $catalogRecords = $this->cachedMenuRecords();
        $managed = array_fill_keys(array_column(array_filter($catalogRecords, static fn(array $row): bool =>
            ($row['source'] ?? null) !== 'custom' && !in_array($row['type'] ?? null, ['action', 'operation'], true)), 'key'), true);
        $definitions = array_filter($this->menuCatalog->activeDefinitions('tenant'), static fn(MenuDefinition $definition): bool =>
            isset($managed[$definition->key]));
        $visible = (new MenuRegistry($definitions))->visible(
            'admin-web',
            static fn(string $moduleKey): bool => in_array($moduleKey, $deploymentModules, true),
            static fn(): bool => true,
            static fn(string $permission): bool => in_array($permission, $permissions, true),
        );

        return $this->licensedMenuRows($this->renderServerMenuRecords($visible, $catalogRecords, null),
            $this->identityAuthorization->legacyMenuKeys($tenantId));
    }

    /** Keep original role visibility; an unselected ancestor is only a container. */
    private function licensedMenuRows(array $rows, array $licensedKeys, bool $owner = false): array
    {
        $selected = array_fill_keys($licensedKeys, true);
        $byKey = array_column($rows, null, 'menu_key');
        $visible = [];
        foreach ($byKey as $key => $row) {
            if ((!isset($selected[$key]) && !($owner && TenantRoleNodeAuthorization::isOwnerRecoveryMenu($key)))
                || $row['type'] === 'M') {
                continue;
            }
            $visible[$key] = $row;
            $parent = $row['parent_key'];
            while ($parent !== null && isset($byKey[$parent]) && !isset($visible[$parent])) {
                $container = $byKey[$parent];
                $container['type'] = 'M';
                $container['paths'] = '';
                $visible[$parent] = $container;
                $parent = $container['parent_key'];
            }
        }
        return array_values($visible);
    }

    /** @return list<string> */
    public function registeredPermissions(int $tenantId): array
    {
        if ($tenantId < 1) {
            return [];
        }
        $active = [self::APPLICATION_PERMISSION_OWNER, 'instance.tenant', ...$this->cachedDeploymentModules()];
        return $this->registeredPermissionSubset($tenantId, $this->registeredPermissionsForOwners($active, $this->registeredCoreTenantPermissions()));
    }

    /** A decision checks only its permission owner; menu projections still enumerate the catalog. */
    public function registeredPermission(int $tenantId, string $permission): bool
    {
        if ($tenantId < 1 || $permission === '') {
            return false;
        }
        return $this->registeredPermissionSubset($tenantId, [$permission]) !== [];
    }

    /** One admitted read shares its versioned effective grants across endpoint and business decisions.
     * @param list<string> $permissions
     * @return array{registered:list<string>,owned:list<string>}
     */
    public function permissionInputs(TenantContext $context, array $permissions): array
    {
        if ($permissions === []) {
            return ['registered' => [], 'owned' => []];
        }
        if (TenantAuthService::authenticatedRead($context) !== null) {
            $key = $this->memberProjectionKey($context, 'identity:permission-snapshot:v4');
            $snapshot = Cache::remember($key,
                fn(): array => $this->identityAuthorization->permissionSnapshot($context), 300);
            $states = array_intersect_key($snapshot, array_fill_keys($permissions, true));
        } else {
            $states = $this->identityAuthorization->permissionGrants($context, $permissions);
        }
        $owned = array_keys($states);
        return [
            'registered' => $this->registeredSubset($owned, $states),
            'owned' => $owned,
        ];
    }

    private function memberProjectionKey(TenantContext $context, string $projection): string
    {
        $versions = [];
        foreach ($this->entitlements->licenses($context->tenantId, context: $context) as $license) {
            if ($license['effective']) {
                $versions[] = [$license['id'], $license['revision'], $license['plan_id'], $license['plan_revision']];
            }
        }
        return implode(':', ['rebuildable:tenant', $context->tenantId, $projection, $context->memberId,
            $context->authorizationRevision, $context->tenantAuthorizationRevision, hash('sha256', json_encode($versions, JSON_THROW_ON_ERROR))]);
    }

    public function legacyApiKeys(TenantContext $actor, array $endpoint, array $keys): array
    {
        return $this->identityAuthorization->legacyApiKeys($actor, $endpoint, $keys);
    }

    /** @param list<string> $permissions @return list<string> */
    public function registeredPermissionSubset(int $tenantId, array $permissions): array
    {
        if ($tenantId < 1 || $permissions === []) {
            return [];
        }
        return $this->registeredSubset(
            array_values(array_intersect($permissions, $this->entitlements->permissionKeys($tenantId))),
        );
    }

    /** @param list<string> $permissions
     * @param array<string,array{key:string,module_key:string|null,status:string}>|null $states
     * @param array<string,true>|null $installed Qualified by installedModules in this same projection.
     * @return list<string>
     */
    private function registeredSubset(array $permissions, ?array $states = null, ?array $installed = null): array
    {
        if ($permissions === []) {
            return [];
        }
        $states ??= $this->cachedPermissionStates(array_values(array_unique($permissions)));
        $owners = [];
        $registered = [];
        foreach ($permissions as $permission) {
            $state = $states[$permission] ?? null;
            if (($state['key'] ?? null) !== $permission || $state['status'] !== 'active') {
                continue;
            }
            $owner = $state['module_key'];
            if (($owner === 'core' && in_array($permission, CorePermissionCatalog::TENANT, true))
                || in_array($owner, [self::APPLICATION_PERMISSION_OWNER, 'instance.tenant'], true)) {
                $registered[] = $permission;
                continue;
            }
            if ($owner === null || $owner === '') {
                continue;
            }
            if ($installed !== null) {
                if (isset($installed[$owner])) {
                    $registered[] = $permission;
                }
                continue;
            }
            if (!array_key_exists($owner, $owners)) {
                try {
                    $this->moduleGovernance->registry()->requireInstalled($owner, false);
                    $owners[$owner] = true;
                } catch (\PeanutAdmin\Kernel\Module\ModuleException $exception) {
                    if (!in_array($exception->errorCode, ['MODULE_NOT_INSTALLED', 'MODULE_INSTALLATION_FAILED'], true)) {
                        throw $exception;
                    }
                    $owners[$owner] = false;
                }
            }
            if ($owners[$owner]) {
                $registered[] = $permission;
            }
        }
        return array_values(array_unique($registered));
    }

    /** @return list<string> */
    public function registeredSystemMenuPermissions(int $tenantId): array
    {
        if ($tenantId < 1) {
            return [];
        }
        $active = [self::APPLICATION_PERMISSION_OWNER, 'instance.tenant', ...$this->cachedDeploymentModules()];
        return $this->registeredPermissionSubset($tenantId, $this->registeredSystemMenuPermissionsForOwners($active, $this->registeredCoreTenantPermissions()));
    }

    /** Read current grants without retaining them beyond this projection. @return list<string> */
    public function basePermissions(TenantContext $tenantContext): array
    {
        // Identity's effective set already includes application grants and the license ceiling.
        return $this->authorization->permissions(
            $tenantContext->tenantId,
            $tenantContext->memberId,
        )->keys();
    }

    /** @param list<string> $active @param list<string> $corePermissions @return list<string> */
    private function registeredPermissionsForOwners(array $active, array $corePermissions): array
    {
        return array_values(array_unique([
            ...$this->identityAuthorization->registeredPermissionKeys($active),
            ...$corePermissions,
        ]));
    }

    /** @param list<string> $activeOwners @param list<string> $corePermissions @param list<array<string,mixed>>|null $menuRecords @return list<string> */
    private function registeredSystemMenuPermissionsForOwners(array $activeOwners, array $corePermissions, ?array $menuRecords = null): array
    {
        $active = array_fill_keys($activeOwners, true);
        $permissions = [];
        if ($menuRecords !== null) {
            $menuPermissions = [];
            foreach ($menuRecords as $row) {
                if (($row['scope'] ?? null) !== 'tenant'
                    || ($row['status'] ?? null) !== 'active'
                    || (int) ($row['is_disable'] ?? 0) !== 0) {
                    continue;
                }
                $key = $row['instance_permission'] ?? $row['required_permission'] ?? null;
                if (is_string($key) && $key !== '') {
                    $menuPermissions[] = $key;
                }
            }
            $menuPermissions = array_values(array_unique($menuPermissions));
        } else {
            $menuPermissions = array_map('strval', Db::table('pa_system_menu')
                ->alias('menu')
                ->join('pa_permission permission', 'permission.id = COALESCE(menu.instance_permission_id, menu.required_permission_id)')
                ->where('menu.scope', 'tenant')
                ->where('menu.status', 'active')
                ->where('menu.is_disable', 0)
                ->distinct(true)
                ->column('permission.key'));
        }
        $states = $this->cachedPermissionStates($menuPermissions);
        $registeredCorePermissions = array_fill_keys(
            $corePermissions,
            true,
        );
        foreach ($menuPermissions as $permission) {
            $state = $states[$permission] ?? null;
            $moduleKey = $state['module_key'] ?? null;
            if (str_starts_with($permission, 'core.')) {
                if (!isset($registeredCorePermissions[$permission])
                    || $moduleKey !== 'core'
                    || $state['status'] !== 'active') {
                    continue;
                }
                $permissions[] = $permission;
                continue;
            }
            if ($moduleKey !== null && $moduleKey !== '') {
                if ($state['status'] !== 'active' || !isset($active[$moduleKey])) {
                    continue;
                }
            }
            $permissions[] = $permission;
        }

        return array_values(array_unique($permissions));
    }

    /** @return list<string> */
    private function registeredCoreTenantPermissions(): array
    {
        $permissionKeys = CorePermissionCatalog::TENANT;
        $states = $this->cachedPermissionStates($permissionKeys);
        $registered = [];
        foreach ($permissionKeys as $permission) {
            $state = $states[$permission] ?? null;
            if (($state['key'] ?? null) === $permission
                && ($state['module_key'] ?? null) === 'core'
                && $state['status'] === 'active') {
                $registered[] = $permission;
            }
        }
        return $registered;
    }

    /**
     * @param list<string> $keys
     * @return array<string,array{key:string,module_key:string|null,status:string}>
     */
    private function cachedPermissionStates(array $keys): array
    {
        $missing = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $this->permissionStateCache)) {
                $missing[] = $key;
            }
        }
        if ($missing !== []) {
            $fetched = $this->identityAuthorization->permissionStates(array_values(array_unique($missing)));
            foreach ($missing as $key) {
                $this->permissionStateCache[$key] = $fetched[$key] ?? null;
            }
        }
        $result = [];
        foreach ($keys as $key) {
            if (($this->permissionStateCache[$key] ?? null) !== null) {
                $result[$key] = $this->permissionStateCache[$key];
            }
        }
        return $result;
    }

    /** @return list<string> */
    private function cachedDeploymentModules(): array
    {
        if ($this->deploymentModulesCache === null) {
            $qualification = $this->moduleGovernance->qualification();
            $this->deploymentModulesCache = array_map(
                static fn($module): string => $module->moduleKey,
                $qualification->installedModules(),
            );
        }
        return $this->deploymentModulesCache;
    }

    /** @return list<array<string,mixed>> */
    private function cachedMenuRecords(): array
    {
        return $this->menuRecordsCache ??= $this->menuAdministration->records();
    }

    /**
     * @param list<array<string,mixed>> $records
     * @return list<MenuDefinition>
     */
    private function activeDefinitionsFromRecords(array $records, bool $allowStandaloneMenus, bool $direct = false): array
    {
        $definitions = [];
        foreach ($records as $row) {
            if (($row['scope'] ?? null) !== 'tenant' || ($row['status'] ?? null) !== 'active'
                || in_array($row['type'], ['action', 'operation'], true)) {
                continue;
            }
            $rawClientKeys = $row['client_keys_json'] ?? ($row['client_keys'] ?? []);
            $clientKeys = is_array($rawClientKeys) ? $rawClientKeys : json_decode((string) $rawClientKeys, true);
            $type = (string) $row['type'];
            $routeName = $row['route_name'] === null ? null : (string) $row['route_name'];
            $componentKey = $row['component_key'] === null ? null : (string) $row['component_key'];
            $permission = $row['instance_permission'] ?? $row['required_permission'];
            if (($row['source'] ?? null) === 'custom' && $row['module_key'] === self::CUSTOM_MENU_OWNER) {
                $isPage = in_array($type, ['page', 'link'], true);
                $canNavigate = $isPage && ($direct || (is_string($permission) && $permission !== ''));
                $isLink = $isPage && ($row['navigation_mode'] ?? 'route') !== 'route';
                $clientKeys = $allowStandaloneMenus && ($type === 'group' || $canNavigate) ? ['admin-web'] : [];
                if ($isLink && $canNavigate) {
                    // The application resolves the configured target. The adopted Core
                    // registry represents tenant navigation entries using page metadata.
                    $type = 'page';
                    $routeName ??= (string) $row['key'];
                    $componentKey = 'AdminMenuNavigation';
                } elseif ($isPage && !$canNavigate) {
                    // An ungated legacy page remains in the tree as an ancestor only.
                    $type = 'group';
                }
            }
            $definitions[] = new MenuDefinition(
                (string) $row['key'],
                (string) $row['module_key'],
                (string) $row['scope'],
                $row['parent_key'] === null ? null : (string) $row['parent_key'],
                $type,
                (string) $row['name'],
                $routeName,
                $row['route_path'] === null ? null : (string) $row['route_path'],
                $componentKey,
                $permission === null ? null : (string) $permission,
                is_array($clientKeys) ? array_values(array_map('strval', $clientKeys)) : [],
                (int) ($row['sort_order'] ?? 0),
                $row['icon'] === null ? null : (string) $row['icon'],
                $row['navigation_mode'] ?? null,
            );
        }
        return $definitions;
    }

    /** @param list<string> $selectedKeys @return list<array<string,mixed>> */
    private function directMenuRecords(array $selectedKeys): array
    {
        if ($selectedKeys === []) {
            return [];
        }
        $records = $this->cachedMenuRecords();
        $allowStandaloneMenus = InstanceToolAccessGuard::fromConfiguredValue(config('deployment.mode'))->allows();
        $availableModules = array_fill_keys($this->cachedDeploymentModules(), true);
        $clientMenus = array_column(array_filter(
            $this->activeDefinitionsFromRecords($records, $allowStandaloneMenus, direct: true),
            static fn(MenuDefinition $definition): bool => in_array('admin-web', $definition->clientKeys, true)
                && ($definition->moduleKey === 'core'
                    || isset($availableModules[$definition->moduleKey])
                    || ($allowStandaloneMenus && $definition->moduleKey === self::CUSTOM_MENU_OWNER)),
        ), null, 'key');
        $visible = [];
        foreach ($selectedKeys as $key) {
            $chain = [];
            while ($key !== null && isset($clientMenus[$key]) && !isset($chain[$key])) {
                $chain[$key] = $clientMenus[$key];
                $key = $clientMenus[$key]->parentKey;
            }
            if ($key === null) {
                $visible += $chain;
            }
        }
        $selected = array_fill_keys($selectedKeys, true);
        $menus = $this->renderServerMenuRecords(array_values($visible), $records, null);
        foreach ($menus as &$menu) {
            $menu['perms'] = '';
            $menu['required_permission'] = null;
            if (!isset($selected[$menu['menu_key']])) {
                // A structural ancestor cannot grant its own route.
                $menu['type'] = 'M';
                $menu['paths'] = '';
            }
        }
        unset($menu);
        return $menus;
    }

    private function directActionBindings(array $menus, array $selectedKeys, bool $includeGroupActions = false): array
    {
        $pages = array_column(array_filter($menus, static fn(array $menu): bool =>
            $menu['type'] === 'C' && $menu['navigation_mode'] === 'route' && str_starts_with($menu['paths'], '/')),
            'paths', 'menu_key');
        $selected = array_fill_keys($selectedKeys, true);
        $bindings = [];
        $records = $this->cachedMenuRecords();
        $groups = $includeGroupActions ? array_fill_keys(array_column(array_filter(
            $records, static fn(array $node): bool =>
                $node['type'] === 'group' && $node['status'] === 'active' && (int) $node['is_disable'] === 0
        ), 'key'), true) : [];
        foreach ($records as $node) {
            $parent = $node['parent_key'] ?? '';
            $path = $pages[$parent] ?? (isset($groups[$parent]) ? '' : null);
            if ($path === null || ($node['status'] ?? null) !== 'active'
                || !in_array($node['type'], ['action', 'operation'], true)) {
                continue;
            }
            $bindings[] = [
                'page_path' => $path,
                'action_key' => $path === '' ? $node['key'] : ($node['route_path'] ?: $node['key']),
                'permission_key' => $node['instance_permission'] ?? $node['required_permission'] ?? $node['key'],
                'granted' => isset($selected[$node['key']]) && (int) $node['is_show'] === 1
                    && (int) $node['is_disable'] === 0,
            ];
        }
        return $bindings;
    }

    /** @param list<MenuDefinition> $definitions @param list<array<string,mixed>> $nativeRecords */
    private function renderServerMenuRecords(array $definitions, array $nativeRecords, ?array $permissions): array
    {
        if ($definitions === []) {
            return [];
        }
        $nativeRows = array_column($nativeRecords, null, 'key');
        $ids = [];
        foreach ($definitions as $definition) {
            if (!isset($nativeRows[$definition->key]) || $nativeRows[$definition->key]['status'] !== 'active') {
                continue;
            }
            $ids[$definition->key] = (int) $nativeRows[$definition->key]['id'];
        }

        $records = [];
        foreach ($definitions as $definition) {
            if (!isset($ids[$definition->key])) {
                continue;
            }
            $native = $nativeRows[$definition->key];
            $instancePermission = $native['instance_permission'] ?? null;
            $navigationMode = $native['navigation_mode'] ?? 'route';
            $records[$definition->key] = [
                'id' => $ids[$definition->key],
                'pid' => $ids[$definition->parentKey] ?? 0,
                'parent_key' => $definition->parentKey,
                'type' => $definition->type === 'group' ? 'M' : 'C',
                'name' => $definition->name,
                'icon' => $definition->icon ?? '',
                'sort' => -$definition->sortOrder,
                'perms' => $instancePermission ?? $definition->requiredPermission ?? '',
                'paths' => $definition->routePath ?? '',
                'navigation_mode' => $native['type'] === 'link' && $navigationMode === 'route'
                    ? 'external-new-window' : $navigationMode,
                'component' => $nativeRows[$definition->key]['component_key'] ?? '',
                'is_cache' => (int) $nativeRows[$definition->key]['is_cache'],
                'is_show' => (int) $nativeRows[$definition->key]['is_show'],
                'is_disable' => (int) $nativeRows[$definition->key]['is_disable'],
                'module_key' => $definition->moduleKey,
                'required_permission' => $instancePermission ?? $definition->requiredPermission,
                'menu_key' => $definition->key,
                'children' => [],
            ];
        }

        return array_values(array_filter($records, fn(array $row): bool =>
            $this->effectivePresentationVisible($row['menu_key'], $records, $permissions)));
    }

    /** The rendered parent chain, disable flags and instance references are also the visibility input. */
    private function effectivePresentationVisible(string $key, array $records, ?array $permissions): bool
    {
        $seen = [];
        while (true) {
            if (isset($seen[$key]) || !isset($records[$key])) {
                return false;
            }
            $seen[$key] = true;
            $row = $records[$key];
            if ((int) $row['is_disable'] !== 0) {
                return false;
            }
            $permission = (string) $row['perms'];
            if ($permissions !== null && $permission !== '' && !in_array($permission, $permissions, true)) {
                return false;
            }
            if ($row['parent_key'] === null) {
                return true;
            }
            $key = $row['parent_key'];
        }
    }

    private function isTenantOwner(TenantContext $context): bool
    {
        return $this->identityAuthorization->isTenantOwner($context);
    }
}
