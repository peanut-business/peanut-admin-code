<?php

declare(strict_types=1);

use app\platform\controller\SessionController;
use app\platform\controller\PlatformSystemController;
use app\platform\controller\PlatformMenuApiBindingController;
use app\platform\controller\PlatformAccessController;
use app\platform\controller\PlatformRoleNodeWriteController;
use app\platform\controller\PlatformRoleAuthorizationController;
use app\platform\controller\PlatformTenantBoundaryController;
use app\platform\controller\PlatformTenantController;
use app\platform\controller\PlatformControlPlaneQueryController;
use app\platform\controller\PlatformOpsController;
use app\platform\controller\PlatformTenantInvitationController;
use app\platform\controller\PlatformTenantEntryBindingController;
use app\platform\controller\PlatformModuleLifecycleController;
use app\platform\controller\PlatformDeveloperCenterController;
use app\platform\http\middleware\PlatformLoginMiddleware;
use app\platform\http\middleware\PlatformHostMiddleware;
use app\platform\http\middleware\PlatformPermissionMiddleware;
use app\platform\http\middleware\PlatformInstanceToolMiddleware;
use think\facade\Route;

if (($peanutRouteApplication ?? null) !== 'platform') {
    return;
}

// Instance-local platform control plane. It never shares admin sessions, RBAC or routes.
Route::get('v1/platform-menu-api-binding/tenant-tree', [PlatformMenuApiBindingController::class, 'tenantTree'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.read');
Route::put('v1/platform-menu-api-binding/save-tenant-navigation', [PlatformMenuApiBindingController::class, 'saveTenantNavigation'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.manage');
Route::get('v1/platform-menu-api-binding/tenant-detail', [PlatformMenuApiBindingController::class, 'tenantDetail'])
    ->completeMatch()->option(['peanut_permission' => 'platform.tenant.menu.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read');
Route::put('v1/platform-menu-api-binding/replace-tenant-defaults', [PlatformMenuApiBindingController::class, 'replaceTenantDefaults'])
    ->completeMatch()->option(['peanut_permission' => 'platform.permission.api.manage'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.manage')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.manage');
Route::get('v1/platform-menu-api-binding/tenant-catalog', [PlatformMenuApiBindingController::class, 'tenantCatalog'])
    ->completeMatch()->option(['peanut_permission' => 'platform.tenant.menu.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read');
Route::get('v1/platform-menu-api-binding/tree', [PlatformMenuApiBindingController::class, 'tree'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.menu.read');
Route::put('v1/platform-menu-api-binding/save-navigation', [PlatformMenuApiBindingController::class, 'saveNavigation'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.menu.manage');
Route::get('v1/platform-menu-api-binding/catalog', [PlatformMenuApiBindingController::class, 'catalog'])
    ->completeMatch()->option(['peanut_permission' => 'platform.permission.api.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.menu.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read');
Route::get('v1/platform-menu-api-binding/detail', [PlatformMenuApiBindingController::class, 'detail'])
    ->completeMatch()->option(['peanut_permission' => 'platform.permission.api.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.menu.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read');
Route::put('v1/platform-menu-api-binding/replace', [PlatformMenuApiBindingController::class, 'replace'])
    ->completeMatch()->option(['peanut_permission' => 'platform.permission.api.manage'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.menu.manage')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.manage');
Route::get('v1/permission-api/menus', [\app\platform\controller\PermissionApiController::class, 'menus'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.read');
Route::put('v1/permission-api/replace-menu-binding', [\app\platform\controller\PermissionApiController::class, 'replaceMenuBinding'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.menu.manage');
Route::get('v1/permission-api/bundles', [\app\platform\controller\PermissionApiController::class, 'bundles'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.read');
Route::post('v1/permission-api/create', [\app\platform\controller\PermissionApiController::class, 'create'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.bundle.manage');
Route::put('v1/permission-api/update', [\app\platform\controller\PermissionApiController::class, 'update'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.bundle.manage');
Route::get('v1/permission-api/detail', [\app\platform\controller\PermissionApiController::class, 'detail'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read');
Route::put('v1/permission-api/replace', [\app\platform\controller\PermissionApiController::class, 'replace'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.manage');
Route::get('v1/permission-api/apis', [\app\platform\controller\PermissionApiController::class, 'apis'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read');

Route::post('v1/session/login', [SessionController::class, 'login'])
    ->middleware(PlatformHostMiddleware::class);
Route::post('v1/session/refresh', [SessionController::class, 'refresh'])
    ->middleware(PlatformHostMiddleware::class);
Route::post('v1/session/logout', [SessionController::class, 'logout'])
    ->middleware(PlatformHostMiddleware::class);
Route::get('v1/session/info', [SessionController::class, 'info'])
    ->middleware(PlatformLoginMiddleware::class);
Route::post('v1/platform-system/clear-cache', [PlatformSystemController::class, 'clearCache'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.maintenance.manage');
Route::get('v1/platform-tenant-boundary/capabilities', [PlatformTenantBoundaryController::class, 'capabilities'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::put('v1/platform-tenant/update-profile', [PlatformTenantController::class, 'updateProfile'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.update');
Route::get('v1/platform-tenant/detail', [PlatformTenantController::class, 'detail'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::post('v1/platform-tenant-invitation/provision', [PlatformTenantInvitationController::class, 'provision'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.create');
Route::post('v1/platform-tenant-invitation/resend', [PlatformTenantInvitationController::class, 'resend'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.provision-owner');
Route::post('v1/platform-tenant-invitation/revoke', [PlatformTenantInvitationController::class, 'revoke'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.provision-owner');
// ThinkPHP routes are prefix-sensitive: register invitation actions before the collection route.
Route::post('v1/platform-tenant-invitation/invite', [PlatformTenantInvitationController::class, 'invite'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.provision-owner');
Route::get('v1/platform-tenant-invitation/lists', [PlatformTenantInvitationController::class, 'lists'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.provision-owner');
Route::get('v1/platform-control-plane-query/owner', [PlatformControlPlaneQueryController::class, 'owner'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::get('v1/platform-control-plane-query/operators', [PlatformControlPlaneQueryController::class, 'operators'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.read');
Route::get('v1/platform-control-plane-query/roles', [PlatformControlPlaneQueryController::class, 'roles'])
    ->completeMatch()
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::get('v1/platform-control-plane-query/permissions', [PlatformControlPlaneQueryController::class, 'permissions'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.read');
Route::get('v1/platform-control-plane-query/audit', [PlatformControlPlaneQueryController::class, 'audit'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.audit.read');
Route::get('v1/platform-control-plane-query/module-states', [PlatformControlPlaneQueryController::class, 'moduleStates'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
// Installed-module inventory is available to authorized platform operators in production.
Route::get('v1/platform-module-lifecycle/lists', [PlatformModuleLifecycleController::class, 'lists'])
    ->completeMatch()
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.read');
Route::get('v1/platform-developer-center/catalog', [PlatformDeveloperCenterController::class, 'catalog'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.read');
Route::get('v1/platform-module-lifecycle/updates', [PlatformModuleLifecycleController::class, 'updates'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.read')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/official-install', [PlatformModuleLifecycleController::class, 'officialInstall'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.install')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/official-update', [PlatformModuleLifecycleController::class, 'officialUpdate'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.update')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/create', [PlatformModuleLifecycleController::class, 'create'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.create')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/install', [PlatformModuleLifecycleController::class, 'install'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.install')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/update', [PlatformModuleLifecycleController::class, 'update'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.update')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::get('v1/platform-module-lifecycle/task/:task_key', [PlatformModuleLifecycleController::class, 'task'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.read');
Route::post('v1/platform-module-lifecycle/uninstall', [PlatformModuleLifecycleController::class, 'uninstall'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.uninstall')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/disable', [PlatformModuleLifecycleController::class, 'disable'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.disable')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::post('v1/platform-module-lifecycle/sync', [PlatformModuleLifecycleController::class, 'sync'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.module.sync')
    ->middleware(PlatformInstanceToolMiddleware::class);
Route::get('v1/platform-tenant-entry-binding/lists', [PlatformTenantEntryBindingController::class, 'lists'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::post('v1/platform-tenant-entry-binding/enable', [PlatformTenantEntryBindingController::class, 'enable'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.update');
Route::get('v1/platform-ops/status', [PlatformOpsController::class, 'status'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/upgrade-readiness', [PlatformOpsController::class, 'upgradeReadiness'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/providers', [PlatformOpsController::class, 'providers'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/maintenance', [PlatformOpsController::class, 'maintenance'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/logs', [PlatformOpsController::class, 'logs'])
    ->option(['peanut_permission' => 'platform.ops.logs.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.logs.read');
Route::put('v1/platform-ops/schedule-maintenance', [PlatformOpsController::class, 'scheduleMaintenance'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.maintenance.manage');
Route::post('v1/platform-ops/close-maintenance/:maintenance_key', [PlatformOpsController::class, 'closeMaintenance'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.maintenance.manage');
Route::get('v1/platform-ops/diagnostics', [PlatformOpsController::class, 'diagnostics'])
    ->option(['peanut_permission' => 'platform.ops.logs.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.logs.read');
Route::post('v1/platform-ops/backup', [PlatformOpsController::class, 'backup'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.backup.manage');
Route::post('v1/platform-ops/restore', [PlatformOpsController::class, 'restore'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.restore.manage');
Route::post('v1/platform-ops/upgrade', [PlatformOpsController::class, 'upgrade'])
    ->option(['peanut_permission' => 'platform.ops.upgrade.manage'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.upgrade.manage');
Route::post('v1/platform-ops/module-operation', [PlatformOpsController::class, 'moduleOperation'])
    ->option(['peanut_permission' => 'platform.ops.module.manage'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.module.manage');
Route::get('v1/platform-ops/module-operations', [PlatformOpsController::class, 'moduleOperations'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/upgrades', [PlatformOpsController::class, 'upgrades'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/backups', [PlatformOpsController::class, 'backups'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::get('v1/platform-ops/task/:task_key', [PlatformOpsController::class, 'task'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.ops.read');
Route::post('v1/platform-tenant-entry-binding/disable', [PlatformTenantEntryBindingController::class, 'disable'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.update');
Route::post('v1/platform-tenant/activate', [PlatformTenantController::class, 'activate'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.lifecycle');
Route::post('v1/platform-tenant/suspend', [PlatformTenantController::class, 'suspend'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.lifecycle');
Route::post('v1/platform-tenant/close', [PlatformTenantController::class, 'close'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.lifecycle');
// ThinkPHP routes are prefix-sensitive: register the generic Tenant list after every /tenants/* route.
Route::get('v1/plan-license/lists', [\app\platform\controller\PlanLicenseController::class, 'lists'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.plan.read');
Route::post('v1/plan-license/create', [\app\platform\controller\PlanLicenseController::class, 'create'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.plan.manage');
Route::put('v1/plan-license/update', [\app\platform\controller\PlanLicenseController::class, 'update'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.plan.manage');
Route::get('v1/plan-license/license', [\app\platform\controller\PlanLicenseController::class, 'license'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::put('v1/plan-license/update-license', [\app\platform\controller\PlanLicenseController::class, 'updateLicense'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.license.manage');
Route::get('v1/platform-tenant/lists', [PlatformTenantController::class, 'lists'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::post('v1/platform-access/create-operator', [PlatformAccessController::class, 'createOperator'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.create');
Route::post('v1/platform-access/update-operator', [PlatformAccessController::class, 'updateOperator'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.update');
Route::post('v1/platform-access/replace-operator-roles', [PlatformAccessController::class, 'replaceOperatorRoles'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.role.assign');
Route::post('v1/platform-access/activate-operator', [PlatformAccessController::class, 'activateOperator'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.lifecycle');
Route::post('v1/platform-access/suspend-operator', [PlatformAccessController::class, 'suspendOperator'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.lifecycle');
Route::post('v1/platform-access/close-operator', [PlatformAccessController::class, 'closeOperator'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.lifecycle');
Route::post('v1/platform-access/create-role', [PlatformAccessController::class, 'createRole'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.create');
Route::post('v1/platform-access/update-role', [PlatformAccessController::class, 'updateRole'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.update');
Route::post('v1/platform-access/archive-role', [PlatformAccessController::class, 'archiveRole'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.archive');
Route::post('v1/platform-control-plane-query/preview-role-permissions', [PlatformControlPlaneQueryController::class, 'previewRolePermissions'])
    ->completeMatch()
    ->option(['peanut_permission' => 'platform.role.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::post('v1/platform-control-plane-query/audit-role-catalog', [PlatformControlPlaneQueryController::class, 'auditRoleCatalog'])
    ->completeMatch()
    ->option(['peanut_permission' => 'platform.role.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::get('v1/platform-role-authorization/rows', [PlatformRoleAuthorizationController::class, 'rows'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::get('v1/platform-role-authorization/tenant-nodes', [PlatformRoleAuthorizationController::class, 'tenantNodes'])
    ->completeMatch()->option(['peanut_permission' => 'platform.tenant.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.read');
Route::get('v1/platform-role-authorization/public-member-nodes', [PlatformRoleAuthorizationController::class, 'publicMemberNodes'])
    ->completeMatch()->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::put('v1/platform-role-authorization/replace-public-member-nodes', [PlatformRoleAuthorizationController::class, 'replacePublicMemberNodes'])
    ->completeMatch()->option(['peanut_permission' => 'platform.tenant.public-role.nodes.save'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.tenant.public-role.nodes.save');
Route::get('v1/platform-role-node-write/role-nodes', [PlatformRoleNodeWriteController::class, 'roleNodes'])
    ->completeMatch()->option(['peanut_permission' => 'platform.role.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::post('v1/platform-role-node-write/prepare', [PlatformRoleNodeWriteController::class, 'prepare'])
    ->completeMatch()
    ->option(['peanut_permission' => 'platform.role.read'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read');
Route::post('v1/platform-role-node-write/save', [PlatformRoleNodeWriteController::class, 'save'])
    ->completeMatch()
    ->option(['peanut_permission' => 'platform.role.permission.assign'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.permission.api.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.operator.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.read')
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.permission.assign');
Route::post('v1/platform-access/replace-role-permissions', [PlatformAccessController::class, 'replaceRolePermissions'])
    ->middleware(PlatformLoginMiddleware::class)
    ->middleware(PlatformPermissionMiddleware::class, 'platform.role.permission.assign');
