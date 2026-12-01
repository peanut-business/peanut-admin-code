export const platformTenancyNavigation = {
  id: 'tenant-operations',
  key: 'platform.tenancy',
  parentKey: null,
  type: 'group',
  label: '租户运营',
  endpoints: [],
} as const;

export const platformTenantsPage = {
  key: 'platform.tenant.list',
  parentKey: platformTenancyNavigation.key,
  type: 'page',
  view: 'tenants',
  label: '租户管理',
  endpoints: [['GET', '/platformapi/v1/platform-tenant/lists']],
} as const;

export const platformTenantCreate = {
  key: 'platform.tenant.create',
  parentKey: platformTenantsPage.key,
  type: 'action',
  label: '新建租户',
  endpoints: [['POST', '/platformapi/v1/platform-tenant-invitation/provision']],
} as const;

export const platformTenantDetail = {
  key: 'platform.tenant.detail',
  parentKey: platformTenantsPage.key,
  type: 'action',
  label: '详情',
  endpoints: [['GET', '/platformapi/v1/platform-tenant/detail']],
} as const;

export const platformTenantProfileUpdate = {
  key: 'platform.tenant.profile.update',
  parentKey: platformTenantsPage.key,
  type: 'action',
  label: '编辑租户资料',
  endpoints: [['PUT', '/platformapi/v1/platform-tenant/update-profile']],
} as const;

export const platformTenantTransitions = {
  activate: {
    key: 'platform.tenant.activate',
    parentKey: platformTenantsPage.key,
    type: 'action',
    label: '启用',
    endpoints: [['POST', '/platformapi/v1/platform-tenant/activate']],
  },
  suspend: {
    key: 'platform.tenant.suspend',
    parentKey: platformTenantsPage.key,
    type: 'action',
    label: '暂停',
    endpoints: [['POST', '/platformapi/v1/platform-tenant/suspend']],
  },
  close: {
    key: 'platform.tenant.close',
    parentKey: platformTenantsPage.key,
    type: 'action',
    label: '关闭',
    endpoints: [['POST', '/platformapi/v1/platform-tenant/close']],
  },
} as const;

export const platformTenantOwnerInvitationsPage = {
  key: 'platform.tenant.owner-invitation.list',
  parentKey: platformTenancyNavigation.key,
  type: 'page',
  view: 'owners',
  label: '租户所有者邀请管理',
  endpoints: [platformTenantsPage.endpoints[0], ['GET', '/platformapi/v1/platform-tenant-invitation/lists']],
} as const;

export const platformTenantOwnerRead = {
  key: 'platform.tenant.owner.read',
  parentKey: platformTenantOwnerInvitationsPage.key,
  type: 'operation',
  label: '读取目标租户所有者',
  endpoints: [['GET', '/platformapi/v1/platform-control-plane-query/owner']],
} as const;

export const platformTenantOwnerInvitationActions = {
  create: {
    key: 'platform.tenant.owner-invitation.create',
    parentKey: platformTenantOwnerInvitationsPage.key,
    type: 'action',
    label: '发送邀请',
    endpoints: [['POST', '/platformapi/v1/platform-tenant-invitation/invite']],
  },
  resend: {
    key: 'platform.tenant.owner-invitation.resend',
    parentKey: platformTenantOwnerInvitationsPage.key,
    type: 'action',
    label: '重发',
    endpoints: [['POST', '/platformapi/v1/platform-tenant-invitation/resend']],
  },
  revoke: {
    key: 'platform.tenant.owner-invitation.revoke',
    parentKey: platformTenantOwnerInvitationsPage.key,
    type: 'action',
    label: '撤销',
    endpoints: [['POST', '/platformapi/v1/platform-tenant-invitation/revoke']],
  },
} as const;

export const platformTenantEntryBindingsPage = {
  key: 'platform.tenant.entry-binding.list',
  parentKey: platformTenancyNavigation.key,
  type: 'page',
  view: 'endpoints',
  label: '域名绑定',
  endpoints: [platformTenantsPage.endpoints[0], ['GET', '/platformapi/v1/platform-tenant-entry-binding/lists']],
} as const;

export const platformTenantEntryBindingActions = {
  enable: {
    key: 'platform.tenant.entry-binding.enable',
    parentKey: platformTenantEntryBindingsPage.key,
    type: 'action',
    label: '启用绑定',
    endpoints: [['POST', '/platformapi/v1/platform-tenant-entry-binding/enable']],
  },
  disable: {
    key: 'platform.tenant.entry-binding.disable',
    parentKey: platformTenantEntryBindingsPage.key,
    type: 'action',
    label: '停用',
    endpoints: [['POST', '/platformapi/v1/platform-tenant-entry-binding/disable']],
  },
} as const;

export const platformPlansPage = {
  key: 'platform.plan.list',
  parentKey: platformTenancyNavigation.key,
  type: 'page',
  view: 'plans',
  label: '套餐管理',
  endpoints: [['GET', '/platformapi/v1/plan-license/lists']],
} as const;

export const platformTenantEntitlementsPage = {
  key: 'platform.tenant.entitlements',
  parentKey: platformTenancyNavigation.key,
  type: 'page',
  view: 'modules',
  label: '租户套餐授权',
  endpoints: [platformTenantsPage.endpoints[0], ['GET', '/platformapi/v1/plan-license/license']],
} as const;

export const platformTenantLicenseUpdate = {
  key: 'platform.tenant.license.update',
  parentKey: platformTenantEntitlementsPage.key,
  type: 'action',
  label: '维护套餐授权',
  endpoints: [['PUT', '/platformapi/v1/plan-license/update-license'], platformPlansPage.endpoints[0]],
} as const;

export const organizationAccessNavigation = {
  id: 'organization-access',
  key: 'platform.governance',
  parentKey: null,
  type: 'group',
  label: '组织与权限',
  endpoints: [],
} as const;

export const platformOperatorsPage = {
  key: 'platform.operator.list',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'operators',
  label: '平台账号管理',
  endpoints: [['GET', '/platformapi/v1/platform-control-plane-query/operators']],
} as const;

export const platformOperatorCreate = {
  key: 'platform.operator.create',
  parentKey: platformOperatorsPage.key,
  type: 'action',
  label: '创建操作员',
  endpoints: [['POST', '/platformapi/v1/platform-access/create-operator']],
} as const;

export const platformRolesPage = {
  key: 'platform.role.list',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'roles',
  label: '平台角色管理',
  endpoints: [['GET', '/platformapi/v1/platform-control-plane-query/roles']],
} as const;

export const platformRoleCreate = {
  key: 'platform.role.create',
  parentKey: platformRolesPage.key,
  type: 'action',
  label: '创建角色',
  endpoints: [['POST', '/platformapi/v1/platform-access/create-role']],
} as const;

export const platformRoleUpdate = {
  key: 'platform.role.update',
  parentKey: platformRolesPage.key,
  type: 'action',
  label: '编辑',
  endpoints: [['POST', '/platformapi/v1/platform-access/update-role']],
} as const;

export const platformRoleArchive = {
  key: 'platform.role.archive',
  parentKey: platformRolesPage.key,
  type: 'action',
  label: '归档',
  endpoints: [['POST', '/platformapi/v1/platform-access/archive-role']],
} as const;

export const platformOperatorUpdate = {
  key: 'platform.operator.update',
  parentKey: platformOperatorsPage.key,
  type: 'action',
  label: '编辑',
  endpoints: [['POST', '/platformapi/v1/platform-access/update-operator']],
} as const;

export const platformOperatorRolesReplace = [
  'POST',
  '/platformapi/v1/platform-access/replace-operator-roles',
] as const;

export const platformOperatorRolesAssign = {
  key: 'platform.operator.role.assign',
  parentKey: platformOperatorsPage.key,
  type: 'action',
  label: '分配角色',
  endpoints: [platformRolesPage.endpoints[0], platformOperatorRolesReplace],
} as const;

export const platformOperatorTransitions = {
  activate: {
    key: 'platform.operator.activate',
    parentKey: platformOperatorsPage.key,
    type: 'action',
    label: '启用',
    endpoints: [['POST', '/platformapi/v1/platform-access/activate-operator']],
  },
  suspend: {
    key: 'platform.operator.suspend',
    parentKey: platformOperatorsPage.key,
    type: 'action',
    label: '暂停',
    endpoints: [['POST', '/platformapi/v1/platform-access/suspend-operator']],
  },
  close: {
    key: 'platform.operator.close',
    parentKey: platformOperatorsPage.key,
    type: 'action',
    label: '关闭',
    endpoints: [['POST', '/platformapi/v1/platform-access/close-operator']],
  },
} as const;

export const platformPermissionCatalogRead = [
  'GET',
  '/platformapi/v1/platform-control-plane-query/permissions',
] as const;

export const platformRoleAuthorizationPage = {
  key: 'platform.governance.workbench',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'role-permissions',
  label: '全站角色管理',
  endpoints: [['GET', '/platformapi/v1/platform-role-authorization/rows']],
} as const;

export const platformRoleNodePrepare = {
  key: 'platform.role.nodes.prepare',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'operation',
  label: '准备角色直接节点',
  endpoints: [['POST', '/platformapi/v1/platform-role-node-write/prepare']],
} as const;

export const platformRoleNodeSave = {
  key: 'platform.role.nodes.save',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'action',
  label: '保存角色直接节点',
  endpoints: [['POST', '/platformapi/v1/platform-role-node-write/save']],
} as const;

export const platformRoleNodesRead = {
  key: 'platform.role.nodes.read',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'action',
  label: '查看角色菜单与接口授权',
  endpoints: [['GET', '/platformapi/v1/platform-role-node-write/role-nodes']],
} as const;

export const platformTenantRoleNodesRead = {
  key: 'platform.tenant.role.nodes.read',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'action',
  label: '查看租户角色授权',
  endpoints: [['GET', '/platformapi/v1/platform-role-authorization/tenant-nodes']],
} as const;

export const platformTenantPublicRoleNodesRead = {
  key: 'platform.tenant.public-role.nodes.read',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'action',
  label: '查看租户公共角色授权',
  endpoints: [['GET', '/platformapi/v1/platform-role-authorization/public-member-nodes']],
} as const;

export const platformTenantPublicRoleNodesSave = {
  key: 'platform.tenant.public-role.nodes.save',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'action',
  label: '保存租户公共角色授权',
  endpoints: [['PUT', '/platformapi/v1/platform-role-authorization/replace-public-member-nodes']],
} as const;

export const platformRolePermissionAssign = {
  key: 'platform.role.permission.assign',
  parentKey: platformRoleAuthorizationPage.key,
  type: 'action',
  label: '保存角色授权',
  endpoints: [['POST', '/platformapi/v1/platform-access/replace-role-permissions'], platformPermissionCatalogRead],
} as const;

export const platformPermissionBundlesPage = {
  key: 'platform.permission.bundle.list',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'permission-bundles',
  label: '权限包管理',
  endpoints: [['GET', '/platformapi/v1/permission-api/bundles']],
} as const;

export const platformPermissionBundleCreate = {
  key: 'platform.permission.bundle.create',
  parentKey: platformPermissionBundlesPage.key,
  type: 'action',
  label: '创建权限包',
  endpoints: [['POST', '/platformapi/v1/permission-api/create']],
} as const;

export const platformPermissionBundleUpdate = {
  key: 'platform.permission.bundle.update',
  parentKey: platformPermissionBundlesPage.key,
  type: 'action',
  label: '编辑',
  endpoints: [['PUT', '/platformapi/v1/permission-api/update']],
} as const;

export const platformPermissionApisPage = {
  key: 'platform.permission.api.list',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'permission-apis',
  label: 'API 接口管理',
  endpoints: [['GET', '/platformapi/v1/permission-api/apis']],
} as const;

export const platformPermissionApiBindingRead = {
  key: 'platform.permission.api.binding.read',
  parentKey: platformPermissionBundlesPage.key,
  type: 'operation',
  label: '查看权限包 API 关联',
  endpoints: [['GET', '/platformapi/v1/permission-api/detail'], platformPermissionBundlesPage.endpoints[0]],
} as const;

export const platformPermissionApiBindingUpdate = {
  key: 'platform.permission.api.binding.update',
  parentKey: platformPermissionBundlesPage.key,
  type: 'action',
  label: '保存 API 关联',
  endpoints: [['PUT', '/platformapi/v1/permission-api/replace'], ...platformPermissionApiBindingRead.endpoints],
} as const;

export const platformPermissionMenusPage = {
  key: 'platform.permission.menu.list',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'permission-menus',
  label: '平台后台菜单',
  endpoints: [['GET', '/platformapi/v1/platform-menu-api-binding/tree']],
} as const;

export const platformTenantMenusPage = {
  key: 'platform.tenant.menu.list',
  parentKey: organizationAccessNavigation.key,
  type: 'page',
  view: 'tenant-menus',
  label: '租户后台菜单',
  endpoints: [['GET', '/platformapi/v1/platform-menu-api-binding/tenant-tree']],
} as const;

export const platformTenantMenuNavigationUpdate = {
  key: 'platform.tenant.menu.navigation.update',
  parentKey: platformTenantMenusPage.key,
  type: 'action',
  label: '编辑租户默认菜单',
  endpoints: [['PUT', '/platformapi/v1/platform-menu-api-binding/save-tenant-navigation']],
} as const;

export const platformTenantMenuBindingRead = {
  key: 'platform.tenant.menu.binding.read',
  parentKey: platformTenantMenusPage.key,
  type: 'action',
  label: '查看租户菜单默认 API',
  endpoints: [
    ['GET', '/platformapi/v1/platform-menu-api-binding/tenant-detail'],
    ['GET', '/platformapi/v1/platform-menu-api-binding/tenant-catalog'],
    platformTenantMenusPage.endpoints[0],
  ],
} as const;

export const platformTenantMenuBindingWrite = {
  key: 'platform.tenant.menu.binding.update',
  parentKey: platformTenantMenusPage.key,
  type: 'action',
  label: '绑定租户菜单默认 API',
  endpoints: [['PUT', '/platformapi/v1/platform-menu-api-binding/replace-tenant-defaults']],
} as const;

export const platformPermissionMenuBindingUpdate = {
  key: 'platform.permission.menu.binding.update',
  parentKey: platformTenantMenusPage.key,
  type: 'action',
  label: '编辑菜单与按钮引用',
  endpoints: [['PUT', '/platformapi/v1/permission-api/replace-menu-binding'], platformPermissionBundlesPage.endpoints[0]],
} as const;

export const platformMenuNavigationUpdate = {
  key: 'platform.permission.menu.navigation.update',
  parentKey: platformPermissionMenusPage.key,
  type: 'action',
  label: '编辑平台菜单',
  endpoints: [['PUT', '/platformapi/v1/platform-menu-api-binding/save-navigation']],
} as const;

export const platformMenuDirectApiBindingRead = {
  key: 'platform.permission.menu.direct-api.read',
  parentKey: platformPermissionMenusPage.key,
  type: 'action',
  label: '查看菜单 API 绑定',
  endpoints: [
    ['GET', '/platformapi/v1/platform-menu-api-binding/detail'],
    ['GET', '/platformapi/v1/platform-menu-api-binding/catalog'],
    platformPermissionMenusPage.endpoints[0],
  ],
} as const;

export const platformMenuDirectApiBindingWrite = {
  key: 'platform.menu.direct-api.update',
  parentKey: platformPermissionMenusPage.key,
  type: 'action',
  label: '保存菜单 API 绑定',
  endpoints: [['PUT', '/platformapi/v1/platform-menu-api-binding/replace']],
} as const;

export const platformRoleAuthorizationPreview = {
  key: 'platform.role.authorization.preview',
  parentKey: null,
  type: 'operation',
  label: '只读候选预览',
  source: '平台角色与角色授权 · 只读候选预览',
  endpoints: [['POST', '/platformapi/v1/platform-control-plane-query/preview-role-permissions'], platformOperatorsPage.endpoints[0], platformRolesPage.endpoints[0], platformPermissionApisPage.endpoints[0]],
} as const;

export const platformRoleAuthorizationCatalogAudit = {
  key: 'platform.role.authorization.catalog-audit',
  parentKey: null,
  type: 'operation',
  label: '全角色目录只读审计',
  source: '平台角色与角色授权 · 包含无成员角色的原生目录审计',
  endpoints: [['POST', '/platformapi/v1/platform-control-plane-query/audit-role-catalog'], platformOperatorsPage.endpoints[0], platformRolesPage.endpoints[0], platformPermissionApisPage.endpoints[0]],
} as const;

export const platformStorageCatalogOwner = 'peanut.file';

export const platformStorageNavigation = {
  id: 'storage',
  key: 'platform.storage',
  parentKey: null,
  type: 'group',
  label: '基础设施',
  endpoints: [],
} as const;

export const platformStoragePages = {
  accounts: {
    key: 'platform.storage.account.list',
    parentKey: platformStorageNavigation.key,
    type: 'page',
    view: 'storage-accounts',
    label: '存储账号',
    endpoints: [['GET', '/platformapi/v1/file/platform-storage/accounts']],
  },
  spaces: {
    key: 'platform.storage.space.list',
    parentKey: platformStorageNavigation.key,
    type: 'page',
    view: 'storage-spaces',
    label: '存储空间',
    endpoints: [['GET', '/platformapi/v1/file/platform-storage/spaces']],
  },
  routes: {
    key: 'platform.storage.route.list',
    parentKey: platformStorageNavigation.key,
    type: 'page',
    view: 'storage-routes',
    label: '上传路由',
    endpoints: [['GET', '/platformapi/v1/file/platform-storage/routes']],
  },
} as const;

export const platformStorageLegacyRead = [
  'GET',
  '/platformapi/v1/file/platform-storage/snapshot',
] as const;

export const platformStorageReadAlternatives = {
  accounts: [platformStoragePages.accounts.endpoints[0], platformStorageLegacyRead],
  spaces: [platformStoragePages.spaces.endpoints[0], platformStorageLegacyRead],
  routes: [platformStoragePages.routes.endpoints[0], platformStorageLegacyRead],
} as const;

export const platformStorageLegacyOperation = {
  key: 'platform.storage.legacy.read',
  parentKey: platformStorageNavigation.key,
  type: 'operation',
  label: '读取旧聚合存储目录',
  source: '存储管理 · File 旧聚合兼容入口',
  endpoints: [platformStorageLegacyRead],
} as const;

export const platformStorageAccountCreate = {
  key: 'platform.storage.account.create',
  parentKey: platformStoragePages.accounts.key,
  type: 'action',
  label: '新增存储账号',
  endpoints: [['POST', '/platformapi/v1/file/platform-storage/create-account']],
} as const;

const platformStorageSpaceCreateEndpoint = ['POST', '/platformapi/v1/file/platform-storage/create-space'] as const;
const platformStorageRouteUpdateEndpoint = ['POST', '/platformapi/v1/file/platform-storage/set-route'] as const;

export const platformStorageSpaceCreateActions = {
  fine: {
    key: 'platform.storage.space.create.fine',
    parentKey: platformStoragePages.spaces.key,
    type: 'action',
    label: '新增存储空间（分项读取账号）',
    endpoints: [platformStorageSpaceCreateEndpoint, platformStorageReadAlternatives.accounts[0]],
  },
  legacy: {
    key: 'platform.storage.space.create.legacy',
    parentKey: platformStoragePages.spaces.key,
    type: 'action',
    label: '新增存储空间（旧聚合读取）',
    endpoints: [platformStorageSpaceCreateEndpoint, platformStorageReadAlternatives.accounts[1]],
  },
} as const;

export const platformStorageRouteUpdateActions = {
  fine: {
    key: 'platform.storage.route.update.fine',
    parentKey: platformStoragePages.routes.key,
    type: 'action',
    label: '调整上传路由（分项读取空间）',
    endpoints: [platformStorageRouteUpdateEndpoint, platformStorageReadAlternatives.spaces[0]],
  },
  legacy: {
    key: 'platform.storage.route.update.legacy',
    parentKey: platformStoragePages.routes.key,
    type: 'action',
    label: '调整上传路由（旧聚合读取）',
    endpoints: [platformStorageRouteUpdateEndpoint, platformStorageReadAlternatives.spaces[1]],
  },
} as const;

export const platformOperationsNavigation = {
  id: 'operations-audit',
  key: 'platform.operations',
  parentKey: null,
  type: 'group',
  label: '运维与审计',
  endpoints: [],
} as const;

export const platformRefreshCache = {
  key: 'platform.system.cache.clear',
  parentKey: platformOperationsNavigation.key,
  type: 'operation',
  label: '更新缓存',
  endpoints: [['POST', '/platformapi/v1/platform-system/clear-cache']],
} as const;

export const platformOpsOverviewPage = {
  key: 'platform.ops.console',
  parentKey: platformOperationsNavigation.key,
  type: 'page',
  view: 'ops',
  label: '运行状态与维护',
  endpoints: [['GET', '/platformapi/v1/platform-ops/status']],
} as const;

export const platformOpsMaintenancePage = {
  key: 'platform.ops.maintenance',
  parentKey: platformOperationsNavigation.key,
  type: 'page',
  view: 'maintenance',
  label: '维护窗口',
  endpoints: [['GET', '/platformapi/v1/platform-ops/maintenance']],
} as const;

export const platformOpsMaintenanceSchedule = {
  key: 'platform.ops.maintenance.schedule',
  parentKey: platformOpsMaintenancePage.key,
  type: 'action',
  label: '安排或替换维护窗口',
  endpoints: [['PUT', '/platformapi/v1/platform-ops/schedule-maintenance'], platformOpsMaintenancePage.endpoints[0]],
} as const;

export const platformOpsMaintenanceClose = {
  key: 'platform.ops.maintenance.close',
  parentKey: platformOpsMaintenancePage.key,
  type: 'action',
  label: '关闭维护窗口',
  endpoints: [['POST', '/platformapi/v1/platform-ops/close-maintenance/{maintenance_key}'], platformOpsMaintenancePage.endpoints[0]],
} as const;

export const platformOpsBackupsPage = {
  key: 'platform.ops.backups',
  parentKey: platformOperationsNavigation.key,
  type: 'page',
  view: 'backups',
  label: '备份与恢复',
  endpoints: [['GET', '/platformapi/v1/platform-ops/backups']],
} as const;

export const platformOpsBackupCreate = {
  key: 'platform.ops.backup.create',
  parentKey: platformOpsBackupsPage.key,
  type: 'action',
  label: '创建备份',
  endpoints: [['POST', '/platformapi/v1/platform-ops/backup']],
} as const;

export const platformOpsRestoreVerify = {
  key: 'platform.ops.restore.verify',
  parentKey: platformOpsBackupsPage.key,
  type: 'action',
  label: '恢复并验证',
  endpoints: [['POST', '/platformapi/v1/platform-ops/restore']],
} as const;

export const platformOpsTaskRead = {
  key: 'platform.ops.task.read',
  parentKey: platformOpsBackupsPage.key,
  type: 'operation',
  label: '刷新运维任务状态',
  endpoints: [['GET', '/platformapi/v1/platform-ops/task/{task_key}']],
} as const;

const opsUpgradesPageKey = 'platform.upgrade.status';

export const platformOpsUpgradeReadiness = {
  key: 'platform.upgrade.readiness.read',
  parentKey: opsUpgradesPageKey,
  type: 'operation',
  label: '读取升级就绪状态',
  endpoints: [['GET', '/platformapi/v1/platform-ops/upgrade-readiness']],
} as const;

export const platformOpsUpgradeHistory = {
  key: 'platform.upgrade.history.read',
  parentKey: opsUpgradesPageKey,
  type: 'operation',
  label: '读取升级任务',
  endpoints: [['GET', '/platformapi/v1/platform-ops/upgrades']],
} as const;

export const platformOpsUpgradesPage = {
  key: opsUpgradesPageKey,
  parentKey: platformOperationsNavigation.key,
  type: 'page',
  view: 'upgrades',
  label: '应用版本升级',
  endpoints: [],
  readAlternatives: [platformOpsUpgradeReadiness, platformOpsUpgradeHistory],
} as const;

export const platformOpsUpgradeExecute = {
  key: 'platform.ops.upgrade.execute',
  parentKey: platformOpsUpgradesPage.key,
  type: 'action',
  label: '执行固定升级',
  endpoints: [['POST', '/platformapi/v1/platform-ops/upgrade'], platformOpsUpgradeReadiness.endpoints[0], platformOpsUpgradeHistory.endpoints[0]],
} as const;

const opsDiagnosticsPageKey = 'platform.ops.diagnostics';

export const platformOpsLogs = {
  key: 'platform.ops.logs.read',
  parentKey: opsDiagnosticsPageKey,
  type: 'operation',
  label: '读取运行日志',
  endpoints: [['GET', '/platformapi/v1/platform-ops/logs']],
} as const;

export const platformOpsDiagnosticsDownload = {
  key: 'platform.ops.diagnostics.download',
  parentKey: opsDiagnosticsPageKey,
  type: 'operation',
  label: '下载脱敏诊断包',
  endpoints: [['GET', '/platformapi/v1/platform-ops/diagnostics']],
} as const;

export const platformOpsDiagnosticsPage = {
  key: opsDiagnosticsPageKey,
  parentKey: platformOperationsNavigation.key,
  type: 'page',
  view: 'diagnostics',
  label: '运行日志与诊断',
  endpoints: [],
  readAlternatives: [platformOpsLogs, platformOpsDiagnosticsDownload],
} as const;

export const platformOpsProvidersPage = {
  key: 'platform.ops.providers',
  parentKey: platformStorageNavigation.key,
  type: 'page',
  view: 'providers',
  label: '外部服务资格',
  endpoints: [['GET', '/platformapi/v1/platform-ops/providers']],
} as const;

export const platformAuditPage = {
  key: 'platform.audit.list',
  parentKey: platformOperationsNavigation.key,
  type: 'page',
  view: 'audit',
  label: '平台操作审计',
  endpoints: [['GET', '/platformapi/v1/platform-control-plane-query/audit']],
} as const;

// Instance-level developer capabilities belong to the Platform control plane.
// Tenant self-service features remain in the Admin menu with tenant permissions.
export const platformDeveloperNavigation = {
  id: 'platform-developer-tools',
  key: 'platform.developer.tools',
  parentKey: null,
  type: 'group',
  label: '模块与研发',
  endpoints: [],
} as const;

// Preserve the historical catalog permission key when splitting its large UI.
// Each child is a real, deep-linkable Platform page, never a tenant-admin installer.
export const platformDeveloperPage = {
  key: 'platform.developer.catalog',
  parentKey: platformDeveloperNavigation.key,
  type: 'page',
  view: 'developer/modules',
  label: '模块源码与注册检查',
  endpoints: [['GET', '/platformapi/v1/platform-developer-center/catalog']],
} as const;

export const platformDeveloperPages = {
  installations: {
    key: 'platform.developer.installations',
    parentKey: platformDeveloperNavigation.key,
    type: 'page',
    view: 'developer/installations',
    label: '已装模块与依赖',
    endpoints: [['GET', '/platformapi/v1/platform-module-lifecycle/lists']],
  },
  official: {
    key: 'platform.developer.official',
    parentKey: platformDeveloperNavigation.key,
    type: 'page',
    view: 'developer/official',
    label: '模块安装与更新',
    endpoints: [['GET', '/platformapi/v1/platform-module-lifecycle/updates']],
  },
  operations: {
    key: 'platform.developer.operations',
    parentKey: platformDeveloperNavigation.key,
    type: 'page',
    view: 'developer/operations',
    label: '离线包与模块任务',
    // Reuses the existing task read contract for the formal role directory.
    // The client may also display this page with any authorized module write;
    // opening it never fetches a task or grants that read capability.
    endpoints: [['GET', '/platformapi/v1/platform-module-lifecycle/task/{task_key}']],
  },
  diagnostics: {
    key: 'platform.developer.diagnostics',
    parentKey: platformDeveloperNavigation.key,
    type: 'page',
    view: 'developer/diagnostics',
    label: '编译与注册诊断',
    endpoints: [['GET', '/platformapi/v1/platform-developer-center/catalog']],
  },
} as const;

export const platformDeveloperCachePage = {
  view: 'developer/cache',
  label: '缓存定义目录',
  endpoints: platformDeveloperPage.endpoints,
} as const;

export const platformDeveloperRuntimeRead = {
  key: 'platform.developer.runtime.read',
  parentKey: platformDeveloperPages.installations.key,
  type: 'operation',
  label: '读取安装与依赖状态',
  endpoints: [['GET', '/platformapi/v1/platform-module-lifecycle/lists']],
} as const;

export const platformDeveloperOfficialUpdatesRead = {
  key: 'platform.developer.official-updates.read',
  parentKey: platformDeveloperPages.official.key,
  type: 'operation',
  label: '刷新官方目录',
  endpoints: [['GET', '/platformapi/v1/platform-module-lifecycle/updates']],
} as const;

export const platformDeveloperUploadActions = {
  install: {
    key: 'platform.developer.module.upload-install',
    parentKey: platformDeveloperPages.operations.key,
    type: 'action',
    label: '上传包安装',
    endpoints: [['POST', '/platformapi/v1/platform-module-lifecycle/install']],
  },
  update: {
    key: 'platform.developer.module.upload-update',
    parentKey: platformDeveloperPages.operations.key,
    type: 'action',
    label: '上传包升级',
    endpoints: [['POST', '/platformapi/v1/platform-module-lifecycle/update']],
  },
} as const;

export const platformDeveloperOfficialActions = {
  install: {
    key: 'platform.developer.module.official-install',
    parentKey: platformDeveloperPages.operations.key,
    type: 'action',
    label: '官方安装',
    endpoints: [['POST', '/platformapi/v1/platform-module-lifecycle/official-install']],
  },
  update: {
    key: 'platform.developer.module.official-update',
    parentKey: platformDeveloperPages.operations.key,
    type: 'action',
    label: '官方升级',
    endpoints: [['POST', '/platformapi/v1/platform-module-lifecycle/official-update']],
  },
} as const;

export const platformPlanActions = {
  create: {
    key: 'platform.plan.create',
    parentKey: platformPlansPage.key,
    type: 'action',
    label: '新建套餐',
    endpoints: [['POST', '/platformapi/v1/plan-license/create']],
  },
  update: {
    key: 'platform.plan.update',
    parentKey: platformPlansPage.key,
    type: 'action',
    label: '编辑',
    endpoints: [['PUT', '/platformapi/v1/plan-license/update']],
  },
} as const;

export const platformModuleTaskRead = {
  key: 'platform.module.operation-task.read',
  parentKey: platformDeveloperPages.operations.key,
  type: 'operation',
  label: '读取模块操作任务',
  source: '开发者工具 · 安装与升级 · 模块任务回执',
  endpoints: [['GET', '/platformapi/v1/platform-module-lifecycle/task/{task_key}']],
} as const;

export function platformViewHash(view: string): string {
  return '#/' + view;
}

export const platformShellPreviewDefinitions = [
  platformTenancyNavigation,
  platformTenantsPage,
  platformTenantCreate,
  platformTenantDetail,
  platformTenantProfileUpdate,
  ...Object.values(platformTenantTransitions),
  platformTenantOwnerInvitationsPage,
  platformTenantOwnerRead,
  ...Object.values(platformTenantOwnerInvitationActions),
  platformTenantEntryBindingsPage,
  ...Object.values(platformTenantEntryBindingActions),
  platformPlansPage,
  ...Object.values(platformPlanActions),
  platformTenantEntitlementsPage,
  platformTenantLicenseUpdate,
  organizationAccessNavigation,
  platformOperatorsPage,
  platformOperatorCreate,
  platformOperatorUpdate,
  platformOperatorRolesAssign,
  ...Object.values(platformOperatorTransitions),
  platformRolesPage,
  platformRoleCreate,
  platformRoleUpdate,
  platformRoleArchive,
  platformRoleAuthorizationPage,
  platformRoleNodePrepare,
  platformRoleNodeSave,
  platformRoleNodesRead,
  platformTenantRoleNodesRead,
  platformTenantPublicRoleNodesRead,
  platformTenantPublicRoleNodesSave,
  platformRolePermissionAssign,
  platformPermissionBundlesPage,
  platformPermissionBundleCreate,
  platformPermissionBundleUpdate,
  platformPermissionApisPage,
  platformPermissionApiBindingRead,
  platformPermissionApiBindingUpdate,
  platformPermissionMenusPage,
  platformTenantMenusPage,
  platformTenantMenuNavigationUpdate,
  platformTenantMenuBindingRead,
  platformTenantMenuBindingWrite,
  platformPermissionMenuBindingUpdate,
  platformMenuDirectApiBindingRead,
  platformMenuDirectApiBindingWrite,
  platformMenuNavigationUpdate,
  platformRoleAuthorizationPreview,
  platformRoleAuthorizationCatalogAudit,
  platformStorageNavigation,
  ...Object.values(platformStoragePages),
  platformStorageAccountCreate,
  ...Object.values(platformStorageSpaceCreateActions),
  ...Object.values(platformStorageRouteUpdateActions),
  platformStorageLegacyOperation,
  platformOpsProvidersPage,
  platformOperationsNavigation,
  platformRefreshCache,
  platformOpsOverviewPage,
  platformOpsMaintenancePage,
  platformOpsMaintenanceSchedule,
  platformOpsMaintenanceClose,
  platformOpsDiagnosticsPage,
  ...platformOpsDiagnosticsPage.readAlternatives,
  platformOpsBackupsPage,
  platformOpsBackupCreate,
  platformOpsRestoreVerify,
  platformOpsTaskRead,
  platformOpsUpgradesPage,
  ...platformOpsUpgradesPage.readAlternatives,
  platformOpsUpgradeExecute,
  platformAuditPage,
  platformDeveloperNavigation,
  platformDeveloperPages.installations,
  platformDeveloperRuntimeRead,
  platformDeveloperPages.official,
  platformDeveloperOfficialUpdatesRead,
  platformDeveloperPages.operations,
  ...Object.values(platformDeveloperUploadActions),
  ...Object.values(platformDeveloperOfficialActions),
  platformModuleTaskRead,
  platformDeveloperPage,
  platformDeveloperPages.diagnostics,
] as const;
