import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';
import axios from 'axios';
import * as vue from 'vue';
import { compileScript, parse } from 'vue/compiler-sfc';
import * as peanutClient from '@peanut-admin/client';
import * as peanutVue from '@peanut-admin/vue';
import { transformWithEsbuild } from 'vite';

const path = '../src/components/RoleAuthorizationPreview.vue';
const filename = fileURLToPath(new URL(path, import.meta.url));
const { descriptor, errors } = parse(readFileSync(filename, 'utf8'), {
  filename,
});
assert.deepEqual(errors, []);

const modules = [
  'platform-shell-definitions',
  'tenant-license',
  'permission-bundles',
  'role-authorization-preview',
  'platform',
].map((name) => {
  const directory = name === 'platform-shell-definitions' ? 'core' : 'api';
  const file = fileURLToPath(new URL(`../src/${directory}/${name}.ts`, import.meta.url));
  return [name, readFileSync(file, 'utf8'), file];
});
modules.push(['preview-panel', compileScript(descriptor, { id: 'g18' }).content, filename]);
const transpiled = await Promise.all(
  modules.map(async ([name, source, file]) => {
    const { code } = await transformWithEsbuild(source, file, {
      loader: 'ts',
      format: 'cjs',
      define: {
        'import.meta.env.VITE_API_BASE_URL': 'undefined',
        'import.meta.hot': 'undefined',
      },
    });
    return [name, code, file];
  })
);

const previewPath = '/platformapi/v1/platform-control-plane-query/preview-role-permissions';
const catalogAuditPath = '/platformapi/v1/platform-control-plane-query/audit-role-catalog';
const legacyPath = '/platformapi/v1/platform-access/replace-role-permissions';
const operatorsPath = '/platformapi/v1/platform-control-plane-query/operators';
const createOperatorPath = '/platformapi/v1/platform-access/create-operator';
const rolesPath = '/platformapi/v1/platform-control-plane-query/roles';
const createRolePath = '/platformapi/v1/platform-access/create-role';
const moduleTaskPath = '/platformapi/v1/platform-module-lifecycle/task/{task_key}';
const tenantsPath = '/platformapi/v1/platform-tenant/lists';
const tenantProvisionPath = '/platformapi/v1/platform-tenant-invitation/provision';
const tenantDetailPath = '/platformapi/v1/platform-tenant/detail';
const auditPath = '/platformapi/v1/platform-control-plane-query/audit';
const invitationsPath = '/platformapi/v1/platform-tenant-invitation/lists';
const tenantOwnerPath = '/platformapi/v1/platform-control-plane-query/owner';
const tenantLicensePath = '/platformapi/v1/plan-license/license';
const entryBindingsPath = '/platformapi/v1/platform-tenant-entry-binding/lists';
const plansPath = '/platformapi/v1/plan-license/lists';
const developerCatalogPath = '/platformapi/v1/platform-developer-center/catalog';
const instanceModulesPath = '/platformapi/v1/platform-module-lifecycle/lists';
const storagePath = '/platformapi/v1/file/platform-storage/snapshot';
const fileOwner = 'peanut.file';
const storageReads = [
  ['platform.storage.account.list', 'accounts'],
  ['platform.storage.space.list', 'spaces'],
  ['platform.storage.route.list', 'routes'],
];
const opsPath = '/platformapi/v1/platform-ops';
const opsReadPages = [
  ['platform.ops.console', 'ops', 'status'],
  ['platform.ops.maintenance', 'maintenance', 'maintenance'],
  ['platform.ops.backups', 'backups', 'backups'],
  ['platform.ops.providers', 'providers', 'providers'],
];
const opsAlternatePages = [
  ['platform.upgrade.status', 'upgrades', [
    ['platform.upgrade.readiness.read', 'upgrade-readiness'],
    ['platform.upgrade.history.read', 'upgrades'],
  ]],
  ['platform.ops.diagnostics', 'diagnostics', [
    ['platform.ops.logs.read', 'logs'],
    ['platform.ops.diagnostics.download', 'diagnostics'],
  ]],
];
const permissionCatalogPath = '/platformapi/v1/platform-control-plane-query/permissions';
const permissionBundlesPath = '/platformapi/v1/permission-api/bundles';
const permissionApisPath = '/platformapi/v1/permission-api/apis';
const permissionMenusPath = '/platformapi/v1/permission-api/menus';
const permissionApiBindingsPath = '/platformapi/v1/permission-api/detail';
const permissionMenuBindingPath = '/platformapi/v1/permission-api/replace-menu-binding';
const storageActionNodes = [
  ['platform.storage.account.create', 'platform.storage.account.list', 'action',
    [['POST', '/platformapi/v1/file/platform-storage/create-account']]],
  ...['fine', 'legacy'].map((variant) => [
    'platform.storage.space.create.' + variant, 'platform.storage.space.list', 'action',
    [['POST', '/platformapi/v1/file/platform-storage/create-space'], ['GET', variant === 'fine' ? '/platformapi/v1/file/platform-storage/accounts' : storagePath]],
  ]),
  ...['fine', 'legacy'].map((variant) => [
    'platform.storage.route.update.' + variant, 'platform.storage.route.list', 'action',
    [['POST', '/platformapi/v1/file/platform-storage/set-route'], ['GET', variant === 'fine' ? '/platformapi/v1/file/platform-storage/spaces' : storagePath]],
  ]),
  ['platform.storage.legacy.read', 'platform.storage', 'operation', [['GET', storagePath]]],
];
const ownerInvitationsPage = 'platform.tenant.owner-invitation.list';
const entryBindingsPage = 'platform.tenant.entry-binding.list';
const entitlementsPage = 'platform.tenant.entitlements';
const plansPage = 'platform.plan.list';
const developerPage = 'platform.developer.catalog';
const developerNodes = [
  ['platform.developer.tools', null, 'group', []],
  [developerPage, 'platform.developer.tools', 'page', [['GET', developerCatalogPath]]],
  ['platform.developer.installations', 'platform.developer.tools', 'page', [['GET', instanceModulesPath]]],
  ['platform.developer.official', 'platform.developer.tools', 'page', [['GET', '/platformapi/v1/platform-module-lifecycle/updates']]],
  ['platform.developer.operations', 'platform.developer.tools', 'page', [['GET', moduleTaskPath]]],
  ['platform.developer.diagnostics', 'platform.developer.tools', 'page', [['GET', developerCatalogPath]]],
  ['platform.developer.runtime.read', 'platform.developer.installations', 'operation', [['GET', instanceModulesPath]]],
  ['platform.developer.official-updates.read', 'platform.developer.official', 'operation', [['GET', '/platformapi/v1/platform-module-lifecycle/updates']]],
  ...[['upload-install', 'install'], ['upload-update', 'update'],
    ['official-install', 'official-install'], ['official-update', 'official-update']].map(([key, path]) => [
    'platform.developer.module.' + key, 'platform.developer.operations', 'action', [['POST', '/platformapi/v1/platform-module-lifecycle/' + path]],
  ]),
];
const updateOperatorPath = '/platformapi/v1/platform-access/update-operator';
const replaceOperatorRolesPath = '/platformapi/v1/platform-access/replace-operator-roles';
const updateRolePath = '/platformapi/v1/platform-access/update-role';
const archiveRolePath = '/platformapi/v1/platform-access/archive-role';
const operatorTransitions = ['activate', 'suspend', 'close'];
const apiId = 'a'.repeat(64);
const group = {
  key: 'platform.candidate',
  parent_key: null,
  type: 'group',
  api_ids: [],
};
const page = {
  key: 'platform.candidate.page',
  parent_key: group.key,
  type: 'page',
  api_ids: [apiId],
};
const result = {
  operator_id: '1',
  capability_equal: true,
  relation_coverage_complete: false,
  owner_dynamic: true,
  added: [],
  removed: [],
  non_http_permission_keys: ['platform.local.operation'],
  roles: [{
    role_id: '2',
    relation_equal: false,
    owner_dynamic: true,
    added: [],
    removed: [apiId],
  }],
  unresolved: [{ code: 'role_assignment_missing', role_id: '3' }],
};

const plain = (data) => JSON.parse(JSON.stringify(data));
function registeredPlatformApi(row) {
  assert.equal(row.application, 'platform');
  assert.equal(row.audience, 'platform');
  assert.equal(row.auth.mode, 'platform_permission');
  assert.equal(row.contract_quality, 'complete');
  return {
    id: row.api_id,
    method: row.method,
    path: row.path,
    audience: row.audience,
    module_key: row.owner.key,
    access_mode: row.auth.mode,
    status: 'active',
    default_permission_keys: row.default_permission_keys,
    prerequisite_permission_keys: row.prerequisite_permission_keys,
  };
}

function hostRoleSource() {
  const manifest = JSON.parse(readFileSync(
    new URL('../../server/generated/platform-role-source.json', import.meta.url), 'utf8'
  ));
  return manifest.nodes.filter((node) => node.api_owner !== fileOwner);
}

function nativePlatformApis() {
  const source = process.env.PEANUT_PLATFORM_PREVIEW_API_CATALOG ||
    new URL('../../server/generated/api-catalog.json', import.meta.url);
  const { endpoints } = JSON.parse(readFileSync(source, 'utf8'));
  const references = [
    ['GET', rolesPath],
    ...hostRoleSource()
      .flatMap((node) => node.api_endpoints),
  ];
  return [...new Map(references.map(([method, path]) => [method + ' ' + path, [method, path]])).values()]
    .map(([method, path]) => {
      const matches = endpoints.filter((row) => row.path === path && row.method === method);
      assert.equal(matches.length, 1, method + ' ' + path);
      return registeredPlatformApi(matches[0]);
    });
}

function fileCatalogApis() {
  const source = process.env.PEANUT_PLATFORM_PREVIEW_FILE_API_CATALOG;
  if (source) {
    const { endpoints } = JSON.parse(readFileSync(source, 'utf8'));
    return endpoints
      .filter((row) => row.audience === 'platform' && row.owner.key === fileOwner)
      .map((row) => {
        assert.equal(row.owner.type, 'module');
        return registeredPlatformApi(row);
      });
  }

  // A standalone Code checkout can run the behavior checks without an assembled Module catalog.
  return [
    ...storageReads.map(([, section]) => ['GET', '/platformapi/v1/file/platform-storage/' + section]),
    ['GET', storagePath],
    ['POST', '/platformapi/v1/file/platform-storage/create-account'],
    ['POST', '/platformapi/v1/file/platform-storage/create-space'],
    ['POST', '/platformapi/v1/file/platform-storage/set-route'],
  ].map(([method, path], index) => ({
    id: (index + 1).toString(16).padStart(64, '0'),
    method,
    path,
    audience: 'platform',
    module_key: fileOwner,
    access_mode: 'platform_permission',
    status: 'active',
    default_permission_keys: [],
    prerequisite_permission_keys: [],
  }));
}

const reply = (config, data, code = 20000, status = 200, msg = '') => ({
  config,
  status,
  headers: {},
  data: { code, msg, data },
});

function fixture(t, adapter, { withWebLocks = true } = {}) {
  const storage = new Map();
  Object.defineProperty(globalThis, 'localStorage', {
    configurable: true,
    value: {
      getItem: (key) => storage.get(key) ?? null,
      setItem: (key, value) => storage.set(key, value),
      removeItem: (key) => storage.delete(key),
    },
  });
  Object.defineProperty(navigator, 'locks', {
    configurable: true,
    value: withWebLocks ? { request: (_name, operation) => operation() } : undefined,
  });
  t.after(() => {
    delete globalThis.localStorage;
    delete navigator.locks;
  });

  let start;
  const dependencies = {
    axios: { ...axios, create: (config) => axios.create({ ...config, adapter }) },
    vue: { ...vue, onMounted: (callback) => { start = callback; } },
    'element-plus': { ElDialog: {} },
    '@peanut-admin/client': peanutClient,
    '@peanut-admin/vue': peanutVue,
  };
  for (const [name, code, filename] of transpiled) {
    const module = { exports: {} };
    runInNewContext(code, {
      module,
      Error,
      Headers,
      TextDecoder,
      URLSearchParams,
      crypto,
      navigator,
      require(dependency) {
        if (dependency === '../api/platform') return dependencies['./platform'];
        if (dependency === '../core/platform-shell-definitions')
          return dependencies['./platform-shell-definitions'];
        if (dependency === '../api/role-authorization-preview')
          return dependencies['./role-authorization-preview'];
        assert.ok(Object.hasOwn(dependencies, dependency), dependency);
        return dependencies[dependency];
      },
    }, { filename });
    dependencies['./' + name] = module.exports;
  }

  let allowed = true;
  const platform = dependencies['./platform'];
  const contract = dependencies['./role-authorization-preview'];
  const canPreview = () => allowed;
  return {
    api: platform.api,
    createPlatformOpsTransport: platform.createPlatformOpsTransport,
    session: platform.getPlatformSessionSnapshot,
    onSessionChange: platform.onPlatformSessionChange,
    onAccessDenied: platform.onPlatformAccessDenied,
    contract,
    revoke: () => { allowed = false; },
    async mount(useOfficialDirectory = false, mode = 'manual') {
      const scope = vue.effectScope();
      const state = scope.run(() =>
        dependencies['./preview-panel'].default.setup({
          canPreview,
          canCatalogAudit: () => allowed,
          loadDirectory: useOfficialDirectory
            ? (signal) => contract.readRoleAuthorizationPreviewDirectory(platform.api, canPreview, signal)
            : async () => ({
            operators: [
              { id: '1', role_keys: ['editor', 'reviewer'] },
              { id: '4', role_keys: ['reviewer'] },
            ],
            roles: [
              { id: '2', key: 'editor', name: 'Editor', revision: 1, status: 'active' },
              { id: '3', key: 'reviewer', name: 'Reviewer', revision: 3, status: 'active' },
            ],
            apis: [],
          }),
        }, { emit: (event) => { if (event === 'close') scope.stop(); }, expose: () => {} })
      );
      t.after(() => scope.stop());
      await start();
      if (!useOfficialDirectory) {
        state.operatorId.value = '1';
        state.roleId.value = '2';
      }
      if (mode === 'manual') {
        state.candidateMode.value = mode;
        state.candidateText.value = JSON.stringify([group, page]);
      }
      return state;
    },
  };
}

test('the default preview projects the real Platform Shell branches and a no-menu operation', async (t) => {
  const apis = nativePlatformApis();
  const node = (key, parent_key, type, endpoints = []) => ({
    key,
    parent_key,
    type,
    api_ids: endpoints.map(([method, path]) => {
      const api = apis.find((row) => row.method === method && row.path === path);
      assert.ok(api, method + ' ' + path);
      return api.id;
    }).sort(),
  });
  const previewCalls = [];
  const taskKey = 'synthetic/key?x=1';
  const taskUrl = moduleTaskPath.replace('{task_key}', encodeURIComponent(taskKey));
  const roleInput = { key: 'platform.synthetic', name: 'Synthetic' };
  const operatorInput = { email: 'operator@example.test', display_name: 'Synthetic' };
  const bundleInput = { key: 'platform.synthetic', name: 'Synthetic', audience: 'platform' };
  const bundleUpdate = {
    permission_key: bundleInput.key,
    name: bundleInput.name,
    status: 'active',
    expected_revision: 'r1',
  };
  const bundle = {
    ...bundleInput,
    module_key: 'platform',
    status: 'active',
    revision: 'r1',
    api_ids: [],
    configured: false,
    source: 'custom',
  };
  const { api, mount } = fixture(t, async (config) => {
    if (config.method === 'get') {
      if (config.url === operatorsPath)
        return reply(config, {
          count: 1,
          lists: [{ id: '1', display_name: 'Operator', role_keys: ['editor', 'reviewer'] }],
        });
      if (config.url === rolesPath)
        return reply(config, {
          count: 2,
          lists: [
            { id: '2', key: 'editor', name: 'Editor', revision: 1, status: 'active' },
            { id: '3', key: 'reviewer', name: 'Reviewer', revision: 3, status: 'active' },
          ],
        });
      if (config.url === taskUrl) return reply(config, { task_key: taskKey });
      if (config.url === permissionCatalogPath) {
        assert.deepEqual(plain(config.params), { page: 2, page_size: 20 });
        return reply(config, { lists: [], count: 0 });
      }
      if (config.url === permissionBundlesPath) {
        assert.deepEqual(plain(config.params), { audience: 'platform', page_no: 2, page_size: 100 });
        return reply(config, { items: [bundle], total: 1 });
      }
      assert.equal(config.url, permissionApisPath);
      assert.equal(config.params.audience, 'platform');
      return reply(config, { items: apis, total: apis.length });
    }
    if (['/platformapi/v1/permission-api/create', '/platformapi/v1/permission-api/update'].includes(config.url)) {
      assert.ok(config.method === 'post' || config.method === 'put');
      assert.deepEqual(JSON.parse(config.data), config.method === 'post' ? bundleInput : bundleUpdate);
      return reply(config, bundle);
    }
    assert.equal(config.method, 'post');
    if (config.url === createRolePath) {
      assert.deepEqual(JSON.parse(config.data), roleInput);
      return reply(config, null);
    }
    if (config.url === createOperatorPath) {
      assert.deepEqual(JSON.parse(config.data), operatorInput);
      return reply(config, null);
    }
    assert.equal(config.url, previewPath);
    previewCalls.push(JSON.parse(config.data));
    return reply(config, result);
  });
  const panel = await mount(true, 'shell');
  assert.equal(panel.candidate.value.error, '');
  assert.equal(panel.candidateMode.value, 'shell');
  assert.equal(panel.candidateText.value, '');
  assert.match(panel.candidate.value.notice, /当前 Platform API 目录未见 File 存储来源/);
  const [tenancy, groupNode, previewOperation, catalogAuditOperation, infrastructure, operations, developerTools] =
    panel.candidate.value.data.tree;
  const [tenantsPage] = tenancy.children;
  for (const [key, view] of opsReadPages) {
    const parent = key === 'platform.ops.providers' ? infrastructure : operations;
    const opsPage = parent.children.find((child) => child.key === key);
    assert.ok(opsPage, key);
    assert.ok(opsPage.source.endsWith('#/' + view));
  }
  for (const [key, view, alternatives] of opsAlternatePages) {
    const opsPage = operations.children.find((child) => child.key === key);
    assert.ok(opsPage, key);
    assert.match(opsPage.source, /入口择一，显式选择下方读取能力/);
    assert.ok(opsPage.source.includes('#/' + view));
    assert.equal(opsPage.disabled, true);
    assert.deepEqual(plain(opsPage.api_ids), []);
    const readOptions = opsPage.children.filter((child) => child.type === 'operation');
    assert.deepEqual(plain(readOptions.map((child) => child.key)), alternatives.map(([key]) => key));
    assert.ok(readOptions.every((child) => !child.disabled));
  }
  const auditPage = operations.children.find((child) => child.key === 'platform.audit.list');
  assert.equal(tenancy.label, '租户运营');
  assert.match(tenantsPage.source, /#\/tenants$/);
  assert.deepEqual(
    plain(tenantsPage.children.map((child) => child.label)),
    ['新建租户', '详情', '编辑租户资料', '启用', '暂停', '关闭']
  );
  assert.ok(tenantsPage.children.every((child) => child.source.endsWith(tenantsPage.label)));
  assert.deepEqual(plain(tenancy.children.map((child) => child.key)), [
    'platform.tenant.list', ownerInvitationsPage, entryBindingsPage, plansPage, entitlementsPage,
  ]);
  assert.equal(operations.label, '运维与审计');
  assert.match(auditPage.source, /#\/audit$/);
  assert.equal(developerTools.key, 'platform.developer.tools');
  assert.equal(developerTools.label, '模块与研发');
  assert.deepEqual(plain(developerTools.children.map((child) => child.key)), [
    'platform.developer.installations', 'platform.developer.official',
    'platform.developer.operations', developerPage, 'platform.developer.diagnostics',
  ]);
  const developer = developerTools.children.find((child) => child.key === developerPage);
  assert.match(developer.source, /#\/developer\/modules$/);
  assert.deepEqual(plain(developer.children), []);
  const installs = developerTools.children.find((child) => child.key === 'platform.developer.installations');
  assert.match(installs.source, /#\/developer\/installations$/);
  assert.deepEqual(plain(installs.children.map((child) => child.key)),
    ['platform.developer.runtime.read']);
  const official = developerTools.children.find((child) => child.key === 'platform.developer.official');
  assert.match(official.source, /#\/developer\/official$/);
  assert.deepEqual(plain(official.children.map((child) => child.key)),
    ['platform.developer.official-updates.read']);
  const operationsPage = developerTools.children.find((child) => child.key === 'platform.developer.operations');
  assert.match(operationsPage.source, /#\/developer\/operations$/);
  assert.equal(operationsPage.api_ids.length, 1);
  assert.deepEqual(plain(operationsPage.children.map((child) => child.key)),
    [...developerNodes.slice(8).map(([key]) => key), 'platform.module.operation-task.read']);
  assert.match(
    developerTools.children.find((child) => child.key === 'platform.developer.diagnostics').source,
    /#\/developer\/diagnostics$/
  );
  const [operatorsNode, pageNode, workbench, bundlesPage, apisPage, menusPage] =
    groupNode.children;
  const [operatorAction] = operatorsNode.children;
  const [action] = pageNode.children;
  assert.equal(groupNode.label, '组织与权限');
  assert.match(groupNode.source, /侧栏分组/);
  assert.equal(groupNode.disabled, true);
  assert.equal(operatorsNode.label, '平台账号管理');
  assert.match(operatorsNode.source, /#\/operators$/);
  assert.equal(operatorAction.label, '创建操作员');
  assert.match(operatorAction.source, /平台账号管理$/);
  assert.equal(pageNode.label, '平台角色管理');
  assert.match(pageNode.source, /#\/roles$/);
  assert.equal(action.label, '创建角色');
  assert.match(action.source, /平台角色管理$/);
  assert.match(workbench.source, /#\/role-permissions$/);
  assert.equal(workbench.api_ids.length, 1);
  assert.deepEqual(plain(bundlesPage.children.map((child) => child.label)), ['创建权限包', '编辑', '查看权限包 API 关联', '保存 API 关联']);
  assert.match(apisPage.source, /#\/permission-apis$/);
  assert.match(menusPage.source, /#\/permission-menus$/);
  assert.deepEqual(plain(menusPage.children.map((child) => child.key)), ['platform.permission.menu.direct-api.read', 'platform.menu.direct-api.update', 'platform.permission.menu.navigation.update']);
  assert.equal(previewOperation.label, '只读候选预览');
  assert.equal(previewOperation.api_ids.length, 4);
  assert.equal(catalogAuditOperation.label, '全角色目录只读审计');
  assert.equal(catalogAuditOperation.api_ids.length, 4);
  const operation = operationsPage.children.find((child) => child.key === 'platform.module.operation-task.read');
  assert.equal(operation.label, '读取模块操作任务');
  assert.match(operation.source, /开发者工具.*安装与升级.*模块任务回执/);
  assert.equal(panel.describeApis(operation.api_ids), 'GET ' + moduleTaskPath);
  assert.equal(previewCalls.length, 0);

  panel.operatorId.value = '1';
  panel.roleId.value = '2';
  panel.setRoleSelection([]);
  await panel.runPreview();
  assert.deepEqual(previewCalls, [{
    operator_id: '1',
    nodes: hostRoleSource().map((definition) =>
      node(definition.key, definition.parent_key, definition.type, definition.api_endpoints)
    ),
    role_assignments: [{ role_id: '2', node_keys: [] }],
  }]);
  assert.equal(panel.result.value.capability_equal, true);
  assert.equal(panel.result.value.relation_coverage_complete, false);
  for (const [pageKey, , alternatives] of opsAlternatePages) {
    for (const [key, endpoint] of alternatives) {
      panel.changeCheckedNodes({}, { checkedKeys: [key] });
      await panel.runPreview();
      const payload = previewCalls.at(-1);
      assert.deepEqual(payload.role_assignments, [{ role_id: '2', node_keys: [key] }]);
      assert.deepEqual(
        payload.nodes.filter((item) => item.key === pageKey || item.key === key),
        [node(pageKey, 'platform.operations', 'page'), node(key, pageKey, 'operation', [['GET', opsPath + '/' + endpoint]])]
      );
    }
  }
  await api.createRole(roleInput);
  await api.createOperator(operatorInput);
  assert.deepEqual(await api.permissions(2, 20), { lists: [], count: 0 });
  assert.deepEqual(plain(await api.permissionBundles('platform', 2)), { items: [bundle], total: 1 });
  assert.deepEqual(plain(await api.createPermissionBundle(bundleInput)), bundle);
  assert.deepEqual(plain(await api.updatePermissionBundle(bundleUpdate)), bundle);
  assert.deepEqual(await api.moduleOperationTask(taskKey), { task_key: taskKey });
});

test('existing Platform management actions retain methods, data, and revisions', async (t) => {
  const calls = [];
  const { api } = fixture(t, async (config) => {
    calls.push([config.method, config.url, config.data ? JSON.parse(config.data) : null]);
    return reply(config, config.url === permissionMenusPath ? { items: [], total: 0 } : null);
  });
  const role = { id: 41, revision: 7 };
  const operator = { id: 43, security_revision: 8 };
  const roleChange = { role_id: 41, expected_revision: 7, change_reason: 'synthetic' };
  const operatorChange = { operator_id: 43, expected_revision: 8, change_reason: 'synthetic' };
  await api.updateRole(role, 'Updated role', 'Description', 'synthetic');
  await api.archiveRole(role, 'synthetic');
  await api.updateOperator(operator, 'Display name', 'synthetic');
  await api.replaceOperatorRoles(operator, [41], 'synthetic');
  for (const action of operatorTransitions)
    await api.transitionOperator(action, operator, 'synthetic');
  await api.permissionMenus();
  assert.deepEqual(calls, [
    ['post', updateRolePath, { ...roleChange, name: 'Updated role', description: 'Description' }],
    ['post', archiveRolePath, roleChange],
    ['post', updateOperatorPath, { ...operatorChange, display_name: 'Display name' }],
    ['post', replaceOperatorRolesPath, { ...operatorChange, role_ids: [41] }],
    ...operatorTransitions.map((action) => ['post', '/platformapi/v1/platform-access/' + action + '-operator', operatorChange]),
    ['get', permissionMenusPath, null],
  ]);
});

test('the tenant lifecycle and audit consumers retain their request contracts', async (t) => {
  const calls = [];
  const invitation = { id: 91, status: 'pending' };
  const { api } = fixture(t, async (config) => {
    calls.push([
      config.method,
      config.url,
      config.params ? plain(config.params) : null,
      config.data ? JSON.parse(config.data) : null,
    ]);
    return reply(config, config.url === tenantProvisionPath ? invitation : null);
  });
  const provision = {
    tenant_code: 'synthetic',
    tenant_name: 'Synthetic tenant',
    owner_email: 'owner@example.test',
    owner_display_name: 'Synthetic owner',
    expires_in_hours: 72,
  };
  const tenant = { id: 42, revision: 7 };
  const change = { tenant_id: 42, expected_revision: 7, change_reason: 'synthetic' };
  await api.tenants(2, 30);
  await api.tenantDetail(tenant.id);
  assert.deepEqual(await api.provision(provision), invitation);
  for (const action of ['activate', 'suspend', 'close'])
    await api.transition(action, tenant, 'synthetic');
  await api.audit(3, 20);
  assert.deepEqual(calls, [
    ['get', tenantsPath, { page: 2, page_size: 30 }, null],
    ['get', tenantDetailPath, { id: 42 }, null],
    ['post', tenantProvisionPath, null, provision],
    ['post', '/platformapi/v1/platform-tenant/activate', null, change],
    ['post', '/platformapi/v1/platform-tenant/suspend', null, change],
    ['post', '/platformapi/v1/platform-tenant/close', null, change],
    ['get', auditPath, { page: 3, page_size: 20 }, null],
  ]);
});

test('the single-read Ops pages preserve host request and response contracts', async (t) => {
  const calls = [];
  const { api, createPlatformOpsTransport } = fixture(t, async (config) => {
    calls.push([
      config.method,
      config.url,
      config.params ? plain(config.params) : null,
      config.signal ?? null,
    ]);
    return {
      ...reply(config, { source: config.url }),
      headers: { 'x-request-id': 'synthetic-ops-request' },
    };
  });
  const transport = createPlatformOpsTransport();
  const { signal } = new AbortController();
  for (const [read, path] of [
    [transport.overview, '/platformapi/v1/platform-ops/status'],
    [transport.maintenance, '/platformapi/v1/platform-ops/maintenance'],
  ]) {
    const result = await read(signal);
    assert.equal(result.status, 200);
    assert.equal(result.headers.get('x-request-id'), 'synthetic-ops-request');
    assert.deepEqual(plain(result.body), {
      data: { source: path },
      meta: { request_id: 'synthetic-ops-request' },
    });
  }
  assert.deepEqual(await api.backupCenter(3), { source: '/platformapi/v1/platform-ops/backups' });
  assert.deepEqual(await api.providerQualifications(4), { source: '/platformapi/v1/platform-ops/providers' });
  assert.deepEqual(calls, [
    ['get', '/platformapi/v1/platform-ops/status', null, signal],
    ['get', '/platformapi/v1/platform-ops/maintenance', null, signal],
    ['get', '/platformapi/v1/platform-ops/backups', { page: 3, page_size: 20 }, null],
    ['get', '/platformapi/v1/platform-ops/providers', { page: 4, page_size: 20 }, null],
  ]);
});

test('alternate Ops reads keep each route, request options, and independent transport behavior', async (t) => {
  const calls = [];
  const { api, createPlatformOpsTransport } = fixture(t, async (config) => {
    calls.push([
      config.method,
      config.url,
      config.params ? plain(config.params) : null,
      config.responseType ?? null,
      config.signal ?? null,
    ]);
    if (config.url === '/platformapi/v1/platform-ops/diagnostics')
      return {
        config,
        status: 200,
        headers: {},
        data: new TextEncoder().encode('{"msg":"synthetic diagnostic refusal"}').buffer,
      };
    return reply(config, { route: config.url });
  });
  const transport = createPlatformOpsTransport();
  const { signal } = new AbortController();
  await api.upgradeReadiness();
  await api.upgradeCenter();
  await transport.logs('platform.audit', 'warn', 'progress 7', 20, signal);
  await assert.rejects(api.downloadDiagnostics(360), /synthetic diagnostic refusal/);
  const taskKey = 'synthetic/task?x=1';
  await transport.task(taskKey, signal);
  assert.deepEqual(calls, [
    ['get', '/platformapi/v1/platform-ops/upgrade-readiness', null, null, null],
    ['get', '/platformapi/v1/platform-ops/upgrades', null, null, null],
    ['get', opsPath + '/logs?source=platform.audit&severity=warn&page_size=20&cursor=progress+7', null, null, signal],
    ['get', '/platformapi/v1/platform-ops/diagnostics', { window_minutes: 360 }, 'arraybuffer', null],
    ['get', opsPath + '/task/' + encodeURIComponent(taskKey), null, null, signal],
  ]);
});

test('tenant invitations, binding, license, and plan callers preserve their exact request contracts', async (t) => {
  const calls = [];
  const tenantId = 5;
  const plan = {
    id: 7, code: 'synthetic', name: 'Synthetic', status: 'active', revision: 9,
  };
  const { api } = fixture(t, async (config) => {
    calls.push([
      config.method, config.url, config.params ? plain(config.params) : null,
      config.data ? JSON.parse(config.data) : null,
    ]);
    if ([tenantLicensePath, '/platformapi/v1/plan-license/update-license'].includes(config.url))
      return reply(config, { tenant_id: tenantId, license: null, licenses: [], menus: [], plan_menu_ids: [] });
    if ([plansPath, '/platformapi/v1/plan-license/create', '/platformapi/v1/plan-license/update'].includes(config.url))
      return reply(config, config.method === 'get' ? { lists: [plan], count: 1 } : plan);
    if (config.url === permissionBundlesPath)
      return reply(config, { items: [], total: 0 });
    return reply(config, { lists: [], count: 0 });
  });
  const invite = { tenant_id: tenantId, owner_email: 'owner@example.test', expires_in_hours: 48 };
  const enable = { tenant_id: tenantId, host: 'synthetic.example.test', client_key: 'admin-web', change_reason: 'synthetic' };
  const license = {
    tenant_id: tenantId, plan_id: 7, status: 'active', effective_at: '2026-11-01T00:00:00Z',
    expires_at: null, expected_revision: 16, change_reason: 'synthetic',
  };
  const planDetails = {
    name: plan.name,
    change_reason: 'synthetic',
  };
  const create = { ...planDetails, code: plan.code };
  const update = { ...planDetails, id: 7, expected_revision: 9, status: 'inactive' };
  await api.invitations(tenantId);
  await api.tenantOwner(tenantId);
  await api.inviteOwner(invite);
  await api.resendInvitation(8);
  await api.revokeInvitation(8);
  await api.entryBindings();
  await api.entryBindings(tenantId);
  await api.enableEntryBinding(enable);
  await api.disableEntryBinding(11, 'synthetic disable');
  await api.tenantLicense(tenantId);
  await api.saveTenantLicense(license);
  assert.deepEqual(plain(await api.plans(2)), { lists: [plan], count: 1 });
  await api.permissionBundles('tenant', 4);
  await api.createPlan(create);
  await api.updatePlan(update);
  assert.deepEqual(calls, [
    ['get', invitationsPath, { tenant_id: tenantId, page: 1, page_size: 100 }, null],
    ['get', tenantOwnerPath, { tenant_id: tenantId }, null],
    ['post', '/platformapi/v1/platform-tenant-invitation/invite', null, invite],
    ['post', '/platformapi/v1/platform-tenant-invitation/resend', null, { invitation_id: 8, expires_in_hours: 72 }],
    ['post', '/platformapi/v1/platform-tenant-invitation/revoke', null, { invitation_id: 8 }],
    ['get', entryBindingsPath, {}, null],
    ['get', entryBindingsPath, { tenant_id: tenantId }, null],
    ['post', '/platformapi/v1/platform-tenant-entry-binding/enable', null, enable],
    ['post', '/platformapi/v1/platform-tenant-entry-binding/disable', null, { binding_id: 11, change_reason: 'synthetic disable' }],
    ['get', tenantLicensePath, { tenant_id: tenantId }, null],
    ['put', '/platformapi/v1/plan-license/update-license', null, license],
    ['get', plansPath, { page: 2, page_size: 100 }, null],
    ['get', permissionBundlesPath, { audience: 'tenant', page_no: 4, page_size: 100 }, null],
    ['post', '/platformapi/v1/plan-license/create', null, create],
    ['put', '/platformapi/v1/plan-license/update', null, update],
  ]);
});

test('the File catalog keeps fine and aggregate action variants independent', async (t) => {
  const hostApis = nativePlatformApis();
  const fileApis = fileCatalogApis();
  const fineApis = storageReads.map(([, section]) => {
    const matches = fileApis.filter((row) => row.method === 'GET' && row.path === '/platformapi/v1/file/platform-storage/' + section);
    assert.equal(matches.length, 1, section);
    return matches[0];
  });
  assert.ok(fileApis.some((row) => row.method === 'GET' && row.path === storagePath));
  assert.ok(fileApis.some((row) => row.method === 'POST'));
  const storageCalls = [];
  const previewCalls = [];
  let fileRows = fileApis;
  const { api, contract, mount } = fixture(t, async (config) => {
    if (config.url === operatorsPath)
      return reply(config, {
        count: 1,
        lists: [{ id: '1', display_name: 'Operator', role_keys: ['editor'] }],
      });
    if (config.url === rolesPath)
      return reply(config, { count: 1, lists: [{ id: '2', key: 'editor', name: 'Editor', revision: 1, status: 'active' }] });
    if (config.url === permissionApisPath) {
      const items = [...hostApis, ...fileRows];
      return reply(config, { items, total: items.length });
    }
    if (config.url === previewPath) {
      assert.equal(config.method, 'post');
      previewCalls.push(JSON.parse(config.data));
      return reply(config, result);
    }
    assert.ok(config.url.startsWith('/platformapi/v1/file/platform-storage/'));
    storageCalls.push([
      config.method, config.url, config.data ? JSON.parse(config.data) : null,
    ]);
    return reply(config, {});
  });
  const panel = await mount(true, 'shell');
  assert.equal(panel.candidate.value.error, '');
  assert.equal(panel.candidate.value.notice, '');
  const storage = panel.candidate.value.data.tree.find((node) => node.key === 'platform.storage');
  assert.equal(storage.label, '基础设施');
  assert.equal(storage.disabled, true);
  assert.deepEqual(plain(storage.api_ids), []);
  for (const [index, [key, section]] of storageReads.entries()) {
    const child = storage.children[index];
    assert.equal(child.key, key);
    assert.deepEqual(plain(child.api_ids), [fineApis[index].id]);
    assert.match(child.source, new RegExp('#/storage-' + section + '.*peanut\\.file'));
  }
  panel.operatorId.value = '1';
  panel.roleId.value = '2';
  panel.changeCheckedNodes({}, { checkedKeys: [storageReads[0][0]] });
  await panel.runPreview();
  assert.deepEqual(previewCalls[0].role_assignments, [{ role_id: '2', node_keys: [storageReads[0][0]] }]);
  assert.deepEqual(previewCalls[0].nodes.filter((node) => node.parent_key === 'platform.storage' && node.type === 'page' && node.key.startsWith('platform.storage.')),
    storageReads.map(([key], index) => ({
      key, parent_key: 'platform.storage', type: 'page', api_ids: [fineApis[index].id],
    })));
  for (const [key, parent, type, endpoints] of storageActionNodes) {
    const expected = endpoints.map(([method, path]) => {
      const matching = fileApis.filter((row) => row.method === method && row.path === path);
      assert.equal(matching.length, 1, method + ' ' + path);
      return matching[0].id;
    }).sort();
    assert.deepEqual(previewCalls[0].nodes.find((item) => item.key === key), {
      key, parent_key: parent, type, api_ids: expected,
    });
    if (key.endsWith('.fine') || key.endsWith('.legacy')) {
      panel.changeCheckedNodes({}, { checkedKeys: [key] });
      await panel.runPreview();
      const payload = previewCalls.at(-1);
      assert.deepEqual(payload.role_assignments, [{ role_id: '2', node_keys: [key] }]);
      assert.deepEqual(payload.nodes.find((item) => item.key === key).api_ids, expected);
    }
  }
  const selectedIds = new Set(previewCalls[0].nodes.flatMap((node) => node.api_ids));
  for (const row of fileApis)
    assert.equal(selectedIds.has(row.id), fineApis.includes(row) ||
      storageActionNodes.some(([, , , endpoints]) =>
        endpoints.some(([method, path]) => row.method === method && row.path === path)
      ), row.method + ' ' + row.path);

  const [account, space, route] = fineApis;
  const invalidSources = [
    [[account, space], /\/platform-storage\/routes：API 未登记/],
    [[{ ...account, module_key: 'platform' }], /目录来源为 platform，需要 peanut.file/],
    [[account, { ...space, status: 'retired' }, route], /目录状态为 retired/],
    [[account, { ...space, audience: 'tenant' }, route], /受众不是 Platform/],
    [[account, { ...space, access_mode: 'platform_bearer' }, route], /授权模式为 platform_bearer/],
    [[account, space, route, { ...space, id: apiId }], /存在多个目录条目/],
  ];
  for (const [rows, expected] of invalidSources)
    assert.throws(() => contract.buildPlatformShellCandidate([...hostApis, ...rows]), expected);
  fileRows = [account, space];
  await panel.loadDirectory();
  assert.equal(panel.candidate.value.data, null);
  assert.match(panel.candidate.value.error, /\/platform-storage\/routes：API 未登记/);
  await panel.runPreview();
  assert.equal(previewCalls.length, 5);

  await api.storageAccounts();
  await api.storageSpaces();
  await api.storageRoutes();
  await api.storageSnapshot();
  const accountInput = { account_key: 'synthetic', driver: 'local', name: 'Synthetic', credentials: {} };
  const spaceInput = { account_id: 17, space_key: 'synthetic', access_type: 'private' };
  const routeInput = { route_key: 'default', access_type: 'private', space_id: 21 };
  await api.createStorageAccount(accountInput);
  await api.createStorageSpace(spaceInput);
  await api.setStorageRoute(routeInput);
  assert.deepEqual(storageCalls, [
    ['get', '/platformapi/v1/file/platform-storage/accounts', null],
    ['get', '/platformapi/v1/file/platform-storage/spaces', null],
    ['get', '/platformapi/v1/file/platform-storage/routes', null],
    ['get', storagePath, null],
    ['post', '/platformapi/v1/file/platform-storage/create-account', accountInput],
    ['post', '/platformapi/v1/file/platform-storage/create-space', spaceInput],
    ['post', '/platformapi/v1/file/platform-storage/set-route', routeInput],
  ]);
});

test('governance binding consumers preserve tenant filter, revisions and explicit empty API links', async (t) => {
  const calls = [];
  const bundle = {
    key: 'tenant.synthetic', name: 'Synthetic', module_key: 'synthetic',
    audience: 'tenant', status: 'active', revision: 'bundle-rev', api_ids: [],
    configured: true, source: 'custom',
  };
  const menu = {
    menu_key: 'tenant.synthetic', parent_key: null, type: 'A', name: 'Synthetic',
    page_path: '/synthetic', action_key: 'synthetic.run', permission_key: bundle.key,
    default_permission_key: bundle.key, revision: 'menu-rev',
  };
  const menuChange = {
    menu_key: menu.menu_key, permission_key: null,
    action_key: 'synthetic.run', expected_revision: menu.revision,
  };
  const { api } = fixture(t, async (config) => {
    calls.push([
      config.method, config.url, config.params ? plain(config.params) : null,
      config.data ? JSON.parse(config.data) : null,
    ]);
    if (config.url === permissionBundlesPath)
      return reply(config, { items: [bundle], total: 1 });
    return reply(config, config.url === permissionMenuBindingPath ? menu : bundle);
  });
  await api.permissionBundles('tenant', 2);
  await api.permissionBindings(bundle.key);
  await api.replacePermissionBindings(bundle.key, bundle.revision, []);
  await api.replacePermissionMenuBinding(menuChange);
  assert.deepEqual(calls, [
    ['get', permissionBundlesPath, { audience: 'tenant', page_no: 2, page_size: 100 }, null],
    ['get', permissionApiBindingsPath, { permission_key: bundle.key }, null],
    ['put', '/platformapi/v1/permission-api/replace', null, {
      permission_key: bundle.key, expected_revision: bundle.revision, api_ids: [],
    }],
    ['put', permissionMenuBindingPath, null, menuChange],
  ]);
});

test('Ops control requests preserve their exact methods, state headers, task identifier and signals', async (t) => {
  const calls = [];
  const { api, createPlatformOpsTransport } = fixture(t, async (config) => {
    calls.push([
      config.method, config.url, config.data ? JSON.parse(config.data) : null,
      config.headers?.['If-Match'] ?? null, config.headers?.['Idempotency-Key'] ?? null,
      config.signal ?? null,
    ]);
    return {
      ...reply(config, { source: config.url }),
      headers: { 'x-request-id': 'synthetic-ops-control' },
    };
  });
  const transport = createPlatformOpsTransport();
  const { signal } = new AbortController();
  await transport.submitBackup('synthetic', 'backup-intent', signal);
  await transport.submitRestore('synthetic', 'backup-synthetic', 'isolated', 'restore-intent', signal);
  await transport.task('synthetic/task', signal);
  await transport.scheduleMaintenance(
    { reasonKey: 'planned-upgrade', startsAt: '2026-11-01T00:00:00Z', endsAt: '2026-11-01T01:00:00Z' },
    17, 'schedule-intent', signal
  );
  await transport.closeMaintenance('synthetic/window', 18, 'close-intent', signal);
  await api.submitUpgrade();
  assert.deepEqual(calls.slice(0, 5), [
    ['post', '/platformapi/v1/platform-ops/backup', { provider_key: 'synthetic' }, null, 'backup-intent', signal],
    ['post', '/platformapi/v1/platform-ops/restore', {
      provider_key: 'synthetic', backup_reference_key: 'backup-synthetic', target_key: 'isolated',
    }, null, 'restore-intent', signal],
    ['get', opsPath + '/task/synthetic%2Ftask', null, null, null, signal],
    ['put', '/platformapi/v1/platform-ops/schedule-maintenance', {
      reason_key: 'planned-upgrade', starts_at: '2026-11-01T00:00:00Z', ends_at: '2026-11-01T01:00:00Z',
    }, '"rev-17"', 'schedule-intent', signal],
    ['post', opsPath + '/close-maintenance/synthetic%2Fwindow', {}, '"rev-18"', 'close-intent', signal],
  ]);
  assert.deepEqual(calls[5].slice(0, 4), ['post', '/platformapi/v1/platform-ops/upgrade', {}, null]);
  assert.match(calls[5][4], /^platform-upgrade-/);
  assert.equal(calls[5][5], null);
});

test('formal candidates stop on missing, inactive, incompatible or ambiguous API rows', async (t) => {
  const apis = nativePlatformApis();
  const [roles, ...otherApis] = apis;
  const { contract, mount } = fixture(t, () => assert.fail('unexpected request'));
  const diagnostics = [
    [otherApis, /GET \/platformapi\/v1\/platform-control-plane-query\/roles：API 未登记/],
    [[{ ...roles, status: 'retired' }, ...otherApis], /目录状态为 retired/],
    [[{ ...roles, audience: 'tenant' }, ...otherApis], /受众不是 Platform/],
    [[{ ...roles, access_mode: 'platform_bearer' }, ...otherApis], /授权模式为 platform_bearer/],
    [[...apis, { ...roles, id: apiId }], /存在多个目录条目/],
  ];
  for (const [rows, error] of diagnostics)
    assert.throws(() => contract.buildPlatformShellCandidate(rows), error);

  const panel = await mount(false, 'shell');
  panel.operatorId.value = '1';
  assert.match(panel.candidate.value.error, /API 未登记/);
  assert.equal(panel.candidate.value.data, null);
  await panel.runPreview();
});

test('preview access requires the exact POST and all three read endpoints', (t) => {
  const { contract } = fixture(t, () => assert.fail('unexpected request'));
  const grants = new Set([
    'POST ' + previewPath,
    'GET /platformapi/v1/platform-control-plane-query/operators',
    'GET /platformapi/v1/platform-control-plane-query/roles',
    'GET /platformapi/v1/permission-api/apis',
  ]);
  const canApi = (method, path) => grants.has(method + ' ' + path);
  assert.equal(contract.allowsRoleAuthorizationPreview(canApi), true);
  for (const grant of grants) {
    const allowed = (method, path) =>
      canApi(method, path) && method + ' ' + path !== grant;
    assert.equal(contract.allowsRoleAuthorizationPreview(allowed), false, grant);
  }
});

test('preview sends explicit empty but omits untouched roles and preserves both outcomes', async (t) => {
  const calls = [];
  const { mount, contract } = fixture(t, async (config) => {
    calls.push([config.method, config.url, JSON.parse(config.data)]);
    return reply(config, result);
  });
  const panel = await mount();
  assert.equal(calls.length, 0);
  assert.equal(panel.candidate.value.data.tree[0].disabled, true);

  panel.setRoleSelection([]);
  assert.equal(panel.selectionLabel('2'), '明确空选择');
  assert.equal(panel.selectionLabel('3'), '未提供选择');
  await panel.runPreview();
  assert.deepEqual(calls, [['post', previewPath, {
    operator_id: '1',
    nodes: [group, page],
    role_assignments: [{ role_id: '2', node_keys: [] }],
  }]]);
  assert.deepEqual(plain(panel.result.value), result);

  panel.roleId.value = '3';
  assert.equal(panel.result.value, undefined);
  panel.changeCheckedNodes(page, { checkedKeys: [page.key] });
  await panel.runPreview();
  assert.deepEqual(calls[1][2].role_assignments, [
    { role_id: '2', node_keys: [] },
    { role_id: '3', node_keys: [page.key] },
  ]);

  panel.candidateText.value = JSON.stringify([{
    key: page.key, parent_key: null, type: 'page',
  }]);
  assert.match(panel.candidate.value.error, /缺少 api_ids/);
  await panel.runPreview();
  assert.equal(calls.length, 2);
  assert.equal(panel.result.value, undefined);
  assert.equal(panel.selectionLabel('2'), '未提供选择');
  assert.throws(
    () => contract.readCandidateNodes(JSON.stringify([group, page, { ...page, api_ids: [] }])),
    /定义冲突/
  );
});

test('reopening reloads all paginated directories and preserves large textual IDs and diagnostics', async (t) => {
  const operatorId = '9007199254740993';
  const editorId = '9007199254740995';
  const reviewerId = '9007199254740997';
  const diagnosticId = 'legacy/api-id';
  let roleKey = 'editor';
  const directoryReads = [];
  const previews = [];
  const { mount } = fixture(t, async (config) => {
    const { url, params } = config;
    if (config.method === 'get') directoryReads.push([url, params]);
    if (url === '/platformapi/v1/platform-control-plane-query/operators') {
      return reply(config, {
        count: 1,
        lists: [{ id: operatorId, display_name: 'Operator', role_keys: [roleKey] }],
      });
    }
    if (url === '/platformapi/v1/platform-control-plane-query/roles') {
      const filler = Array.from({ length: 99 }, (_, index) => ({
        id: index + 10, key: 'other-' + index, name: 'Other ' + index, revision: 1, status: 'active',
      }));
      return reply(config, {
        count: 101,
        lists: params.page === 1
          ? [{ id: editorId, key: 'editor', name: 'Editor', revision: 1, status: 'active' }, ...filler]
          : [{ id: reviewerId, key: 'reviewer', name: 'Reviewer', revision: 3, status: 'active' }],
      });
    }
    if (url === '/platformapi/v1/permission-api/apis')
      return reply(config, { items: [], total: 0 });
    assert.equal(url, previewPath);
    const candidate = JSON.parse(config.data);
    previews.push(candidate);
    return reply(config, {
      ...result,
      operator_id: operatorId,
      unresolved: [{ code: 'legacy_api_not_active_platform', api_id: diagnosticId }],
    });
  });

  const first = await mount(true);
  assert.equal(first.directoryReady.value, true);
  first.operatorId.value = operatorId;
  assert.deepEqual(plain(first.targetRoles.value.map((role) => role.id)), [editorId]);
  first.close();

  roleKey = 'reviewer';
  const second = await mount(true);
  assert.equal(second.directoryReady.value, true);
  second.operatorId.value = operatorId;
  assert.deepEqual(plain(second.targetRoles.value.map((role) => role.id)), [reviewerId]);
  second.roleId.value = reviewerId;
  second.setRoleSelection([]);
  await second.runPreview();
  assert.deepEqual(previews, [{
    operator_id: operatorId,
    nodes: [group, page],
    role_assignments: [{ role_id: reviewerId, node_keys: [] }],
  }]);
  assert.equal(second.previewError.value, null);
  assert.equal(second.result.value.unresolved[0].api_id, diagnosticId);
  assert.equal(second.result.value.capability_equal, true);

  const reads = [
    ['/platformapi/v1/platform-control-plane-query/operators', { page: 1, page_size: 100 }],
    ['/platformapi/v1/platform-control-plane-query/roles', { page: 1, page_size: 100 }],
    ['/platformapi/v1/permission-api/apis', { audience: 'platform', page_no: 1, page_size: 100 }],
    ['/platformapi/v1/platform-control-plane-query/roles', { page: 2, page_size: 100 }],
  ];
  assert.deepEqual(plain(directoryReads), [...reads, ...reads]);
});

test('unsafe numeric directory IDs fail before a preview can be sent', async (t) => {
  const { mount } = fixture(t, async (config) => {
    assert.equal(config.method, 'get');
    if (config.url === '/platformapi/v1/platform-control-plane-query/operators')
      return reply(config, {
        count: 1,
        lists: [{ id: Number.MAX_SAFE_INTEGER + 1, display_name: 'Operator', role_keys: [] }],
      });
    if (config.url === '/platformapi/v1/platform-control-plane-query/roles')
      return reply(config, { count: 0, lists: [] });
    assert.equal(config.url, '/platformapi/v1/permission-api/apis');
    return reply(config, { total: 0, items: [] });
  });
  const panel = await mount(true);
  assert.equal(panel.directoryReady.value, false);
  assert.match(panel.directoryError.value, /无效的操作员或角色标识/);
  await panel.runPreview();
});

test('operator, candidate, source, role selection, and closing cancel or ignore stale responses', async (t) => {
  let pending;
  const { mount } = fixture(t, (config) => new Promise((resolve) => {
    pending = {
      signal: config.signal,
      finish: () => resolve(reply(config, result)),
    };
  }));
  const panel = await mount();
  const changes = [
    () => { panel.operatorId.value = '4'; },
    () => { panel.candidateText.value = '[]'; },
    () => { panel.candidateMode.value = 'shell'; },
    () => { panel.setRoleSelection([]); },
    () => { panel.close(); },
  ];
  for (const change of changes) {
    panel.candidateMode.value = 'manual';
    panel.operatorId.value = '1';
    panel.roleId.value = '2';
    panel.candidateText.value = JSON.stringify([group, page]);
    pending = undefined;
    const action = panel.runPreview();
    await new Promise((resolve) => setImmediate(resolve));
    assert.ok(pending);
    change();
    assert.equal(pending.signal.aborted, true);
    pending.finish();
    await action;
    assert.equal(panel.result.value, undefined);
    assert.equal(panel.previewError.value, null);
  }
});

test('only business denials invalidate platform access, never session/info itself', async (t) => {
  let denials = 0;
  const { api, onAccessDenied } = fixture(t, async (config) => {
    if (config.url === '/platformapi/v1/session/login')
      return reply(config, { access_token: 'synthetic' });
    if (config.url.endsWith('/operators')) return reply(config, null, 40300, 200);
    throw new axios.AxiosError('denied', 'ERR_BAD_REQUEST', config, undefined,
      reply(config, null, 40300, 403));
  });
  t.after(onAccessDenied(() => { denials += 1; }));
  await api.login('operator@example.test', 'synthetic');
  await assert.rejects(api.roles(1));
  assert.equal(denials, 1);
  await assert.rejects(api.operators(1));
  assert.equal(denials, 2);
  await assert.rejects(api.sessionInfo());
  assert.equal(denials, 2);
});

test('malformed responses and refusal do not show success or retry', async (t) => {
  const calls = [];
  let errorCode;
  const { api, mount, revoke } = fixture(t, async (config) => {
    calls.push(config.url);
    if (config.url === '/platformapi/v1/session/login')
      return reply(config, { access_token: 'synthetic' });
    if (!errorCode)
      return reply(config, { ...result, relation_coverage_complete: 'false' });
    const status = errorCode === 40300 ? 403 : 401;
    throw new axios.AxiosError('denied', 'ERR_BAD_REQUEST', config, undefined,
      reply(config, null, errorCode, status, '权限不足'));
  });
  const panel = await mount();
  await api.login('operator@example.test', 'synthetic');
  await panel.runPreview();
  assert.match(panel.previewError.value, /响应格式异常/);
  assert.equal(panel.result.value, undefined);
  for (const code of [40300, 40100]) {
    errorCode = code;
    await panel.runPreview();
    assert.match(panel.previewError.value, /权限不足/);
    assert.equal(panel.result.value, undefined);
  }
  revoke();
  await panel.runPreview();
  assert.deepEqual(calls, ['/platformapi/v1/session/login', previewPath, previewPath, previewPath]);
});

for (const status of [200, 401]) {
  test('initial preview 40100 via HTTP ' + status + ' preserves session and draft', async (t) => {
    const calls = [];
    const { api, mount, onSessionChange, session } = fixture(t, async (config) => {
      if (config.url === '/platformapi/v1/session/login')
        return reply(config, { access_token: 'synthetic' });
      calls.push([config.method, config.url, config.headers.Authorization]);
      assert.equal(config.url, previewPath);
      const response = reply(config, null, 40100, status, '本次预览的访问凭据已过期');
      if (status === 401)
        throw new axios.AxiosError('unauthorized', 'ERR_BAD_REQUEST', config, undefined, response);
      return response;
    });
    await api.login('operator@example.test', 'synthetic');
    const authenticated = plain(session());
    assert.equal(authenticated.token, 'synthetic');
    let sessionChanges = 0;
    t.after(onSessionChange(() => { sessionChanges += 1; }));

    const panel = await mount();
    panel.setRoleSelection([]);
    const candidate = panel.candidateText.value;
    await panel.runPreview();

    assert.deepEqual(calls, [['post', previewPath, 'Bearer synthetic']]);
    assert.deepEqual(plain(session()), authenticated);
    assert.equal(sessionChanges, 0);
    assert.equal(panel.operatorId.value, '1');
    assert.equal(panel.candidateText.value, candidate);
    assert.equal(panel.selectionLabel('2'), '明确空选择');
    assert.equal(panel.result.value, undefined);
    assert.match(panel.previewError.value, /本次预览的访问凭据已过期/);
  });
}

test('ordinary Platform requests still refresh once and clear a rejected replay', async (t) => {
  const attempts = [];
  const catalog = '/platformapi/v1/platform-developer-center/catalog';
  const refresh = '/platformapi/v1/session/refresh';
  const { api, onSessionChange, session } = fixture(t, async (config) => {
    if (config.url === '/platformapi/v1/session/login')
      return reply(config, { access_token: 'expired' });
    attempts.push([config.url, config.headers.Authorization]);
    if (config.url === refresh)
      return reply(config, { access_token: 'replacement' });
    assert.equal(config.url, catalog);
    return reply(config, null, 40100, 200, '会话已过期');
  });
  await api.login('operator@example.test', 'synthetic');
  const changes = [];
  t.after(onSessionChange((present) => changes.push(present)));
  await assert.rejects(api.developerCatalog(), /会话已过期/);
  assert.deepEqual(attempts, [
    [catalog, 'Bearer expired'],
    [refresh, 'Bearer expired'],
    [catalog, 'Bearer replacement'],
  ]);
  assert.equal(session().token, null);
  assert.deepEqual(changes, [false]);
});

test('ordinary Platform requests clear an expired session without Web Locks', async (t) => {
  const catalog = '/platformapi/v1/platform-developer-center/catalog';
  const attempts = [];
  const { api, onSessionChange, session } = fixture(t, async (config) => {
    if (config.url === '/platformapi/v1/session/login')
      return reply(config, { access_token: 'expired' });
    attempts.push([config.url, config.headers.Authorization]);
    assert.equal(config.url, catalog);
    return reply(config, null, 40100, 200, '会话已过期');
  }, { withWebLocks: false });

  await api.login('operator@example.test', 'synthetic');
  const changes = [];
  t.after(onSessionChange((present) => changes.push(present)));

  await assert.rejects(api.developerCatalog(), /会话已过期/);
  assert.deepEqual(attempts, [[catalog, 'Bearer expired']]);
  assert.equal(session().token, null);
  assert.deepEqual(changes, [false]);
});

test('existing role save uses its original independent contract', async (t) => {
  let request;
  const { api } = fixture(t, async (config) => {
    request = [config.method, config.url, JSON.parse(config.data)];
    return reply(config, null);
  });
  await api.replaceRolePermissions({ id: 2, revision: 7 }, ['platform.role.read'], 'synthetic');
  assert.deepEqual(request, ['post', legacyPath, {
    role_id: 2,
    permission_keys: ['platform.role.read'],
    expected_revision: 7,
    change_reason: 'synthetic',
  }]);
});

test('catalog audit uses the formal graph, includes a memberless role, and distinguishes empty from missing', async (t) => {
  const apis = nativePlatformApis();
  const roles = [
    { id: '2', key: 'platform.fixture.reader', name: 'Reader', revision: 7, status: 'active' },
    { id: '6', key: 'platform.fixture.future', name: 'Future without members', revision: 2, status: 'active' },
  ];
  const requests = [];
  const { mount, contract } = fixture(t, async (config) => {
    if (config.method === 'get') {
      if (config.url === operatorsPath)
        return reply(config, { count: 1, lists: [{ id: '3', display_name: 'Reader', role_keys: [roles[0].key] }] });
      if (config.url === rolesPath) return reply(config, { count: roles.length, lists: roles });
      assert.equal(config.url, permissionApisPath);
      return reply(config, { total: apis.length, items: apis });
    }
    assert.equal(config.method, 'post');
    assert.equal(config.url, catalogAuditPath);
    const candidate = JSON.parse(config.data);
    requests.push(candidate);
    assert.deepEqual(candidate.role_ids, ['2', '6']);
    assert.deepEqual(candidate.role_assignments, [
      { role_id: '2', expected_revision: '7', node_keys: [] },
    ]);
    assert.equal(Object.hasOwn(candidate, 'nodes'), false, 'The audit never accepts a client-owned API graph');
    const removed = [apis.find((row) => row.method === 'POST' && row.path === catalogAuditPath).id];
    return reply(config, {
      catalog_total: 2, scope_covers_catalog: true, equivalent: false,
      roles: [
        {
          role_id: '2', role_key: roles[0].key, status: 'active', member_count: 1,
          expected_revision: 7, observed_revision: 7, relation_equal: false,
          capability_equal: false, relation: { added: [], removed },
          capability: { added: [], removed }, owner_dynamic: false,
          non_http_permission_keys: [], prerequisite_permission_keys: ['platform.role.read'],
        },
        {
          role_id: '6', role_key: roles[1].key, status: 'active', member_count: 0,
          expected_revision: null, observed_revision: 2, relation_equal: false,
          capability_equal: false, relation: { added: [], removed: [] },
          capability: { added: [], removed: [] }, owner_dynamic: false,
          non_http_permission_keys: [], prerequisite_permission_keys: [],
        },
      ],
      unresolved: [{ code: 'role_assignment_missing', role_id: '6' }],
    });
  });
  assert.equal(contract.allowsRoleAuthorizationCatalogAudit(
    (method, path) => !(method === 'POST' && path === catalogAuditPath)
  ), false);
  assert.equal(contract.allowsRoleAuthorizationCatalogAudit(() => true), true);
  const panel = await mount(true, 'shell');
  assert.equal(panel.candidate.value.error, '');
  panel.targetMode.value = 'catalog';
  assert.deepEqual(plain(panel.targetRoles.value.map((role) => role.id)), ['2', '6']);
  assert.equal(panel.selectionLabel('6'), '未提供选择');
  panel.roleId.value = '2';
  panel.setRoleSelection([]);
  assert.equal(panel.selectionLabel('2'), '明确空选择');
  await panel.runCatalogAudit();
  assert.equal(requests.length, 1);
  assert.equal(panel.catalogResult.value.scope_covers_catalog, true);
  assert.equal(panel.catalogResult.value.equivalent, false);
  assert.equal(panel.catalogResult.value.roles[1].member_count, 0);
  assert.deepEqual(plain(panel.catalogResult.value.unresolved),
    [{ code: 'role_assignment_missing', role_id: '6' }]);
  assert.equal(panel.result.value, undefined);
});

test('catalog audit covers more than 200 roles by bounded native batches and rejects stale directory facts', async (t) => {
  const { contract } = fixture(t, async () => { throw new Error('No HTTP needed for the pure batch contract.'); });
  const roles = Array.from({ length: 201 }, (_, index) => ({
    id: String(index + 1), key: 'platform.fixture.' + (index + 1),
    name: 'Role ' + (index + 1), revision: '1', status: 'active',
  }));
  const directory = { roles, operators: [], apis: [] };
  const selections = new Map([['1', []], ['201', ['platform.candidate.page']]]);
  const batches = contract.buildRoleCatalogAuditBatches(roles, selections);
  assert.deepEqual(plain(batches.map((row) => row.role_ids.length)), [200, 1]);
  assert.deepEqual(plain(batches[0].role_assignments), [
    { role_id: '1', expected_revision: '1', node_keys: [] },
  ]);
  assert.deepEqual(plain(batches[1].role_assignments), [
    { role_id: '201', expected_revision: '1', node_keys: ['platform.candidate.page'] },
  ]);
  let calls = 0;
  const responder = async (batch) => {
    calls += 1;
    return {
      catalog_total: 201, scope_covers_catalog: false, equivalent: false,
      roles: batch.role_ids.map((role_id) => ({
        role_id, role_key: 'platform.fixture.' + role_id, status: 'active',
        member_count: role_id === '201' ? 0 : 1,
        observed_revision: 1,
        expected_revision: selections.has(role_id) ? 1 : null,
        relation_equal: selections.has(role_id),
        capability_equal: selections.has(role_id),
        relation: { added: [], removed: [] }, capability: { added: [], removed: [] },
        owner_dynamic: false, non_http_permission_keys: [], prerequisite_permission_keys: [],
      })),
      unresolved: batch.role_ids.filter((id) => !selections.has(id))
        .map((role_id) => ({ code: 'role_assignment_missing', role_id })),
    };
  };
  const result = await contract.auditCompleteRoleCatalog(
    directory, selections, responder, new AbortController().signal
  );
  assert.equal(calls, 2);
  assert.equal(result.scope_covers_catalog, true);
  assert.equal(result.atomic_snapshot, false);
  assert.equal(result.roles.length, 201);
  assert.equal(result.unresolved.length, 199);
  assert.equal(result.equivalent, false);
  const stale = async (batch) => {
    const response = await responder(batch);
    response.roles[0].observed_revision = 2;
    return response;
  };
  await assert.rejects(
    contract.auditCompleteRoleCatalog(directory, selections, stale, new AbortController().signal),
    /角色内容或修订发生变化/
  );
});

test('native Platform role-node source is bound to the Shell definition and current generated API catalog', () => {
  const manifest = JSON.parse(readFileSync(new URL('../../server/generated/platform-role-source.json', import.meta.url), 'utf8'));
  const source = readFileSync(new URL('../src/core/platform-shell-definitions.ts', import.meta.url), 'utf8');
  const catalog = JSON.parse(readFileSync(new URL('../../server/generated/api-catalog.json', import.meta.url), 'utf8'));
  const manifestHash = createHash('sha256').update(
    readFileSync(new URL('../../server/generated/platform-role-source.json', import.meta.url))
  ).digest('hex');
  assert.equal(catalog.inputs.find((entry) =>
    entry.path === 'server/generated/platform-role-source.json')?.sha256, manifestHash);
  assert.equal(manifest.schema_version, 1);
  assert.equal(manifest.source_path, 'platform/src/core/platform-shell-definitions.ts');
  assert.equal(manifest.source_sha256, createHash('sha256').update(source).digest('hex'));
  assert.equal(manifest.nodes.length, 100);
  const developerGroup = manifest.nodes.find((node) => node.key === 'platform.developer.tools');
  assert.equal(developerGroup?.type, 'group');
  assert.equal(developerGroup?.parent_key, null);
  assert.equal(manifest.nodes.find((node) => node.key === developerPage)?.parent_key, developerGroup.key);
  for (const [key, route, parent] of [
    [developerPage, '/platform/#/developer/modules', developerGroup.key],
    ['platform.developer.installations', '/platform/#/developer/installations', developerGroup.key],
    ['platform.developer.official', '/platform/#/developer/official', developerGroup.key],
    ['platform.developer.operations', '/platform/#/developer/operations', developerGroup.key],
    ['platform.developer.diagnostics', '/platform/#/developer/diagnostics', developerGroup.key],
  ]) {
    const page = manifest.nodes.find((node) => node.key === key);
    assert.equal(page?.type, 'page');
    assert.equal(page?.route_path, route);
    assert.equal(page?.parent_key, parent);
  }
  assert.equal(manifest.nodes.find((node) => node.key === 'platform.module.operation-task.read')?.parent_key,
    'platform.developer.operations');
  assert.equal(new Set(manifest.nodes.map((node) => node.key)).size, manifest.nodes.length);
  const byKey = Object.fromEntries(manifest.nodes.map((node) => [node.key, node]));
  for (const [key, type, path, parent] of [
    ['platform.role.list', 'page', '/platformapi/v1/platform-control-plane-query/roles', 'platform.governance'],
    ['platform.role.create', 'action', '/platformapi/v1/platform-access/create-role', 'platform.role.list'],
    ['platform.role.authorization.catalog-audit', 'operation', '/platformapi/v1/platform-control-plane-query/audit-role-catalog', null],
  ]) {
    const node = byKey[key];
    assert.ok(node, key);
    assert.equal(node.type, type);
    assert.equal(node.parent_key, parent);
    const links = node.api_endpoints.filter(([method, endpoint]) => endpoint === path);
    assert.equal(links.length, 1, key);
    const matches = catalog.endpoints.filter((api) => api.method === links[0][0] && api.path === path);
    assert.equal(matches.length, 1, key + ' must have one current generated route');
    assert.equal(matches[0].audience, 'platform');
    assert.equal(matches[0].auth.mode, 'platform_permission');
    assert.equal(matches[0].contract_quality, 'complete');
    assert.deepEqual(matches[0].owner, { type: 'application', key: 'platform' });
  }
});

test('direct role-node writes use the current catalog and revision even for an empty selection', async (t) => {
  const calls = [];
  const loaded = { role_id: '2', expected_revision: '7', expected_catalog_sha256: 'a'.repeat(64) };
  const { api } = fixture(t, async (config) => {
    calls.push([config.method, config.url, config.params ?? null, config.data ? JSON.parse(config.data) : null]);
    return reply(config, config.method === 'get' ? loaded : { revision: '8', node_keys: [] });
  });
  const signal = new AbortController().signal;
  const selection = await api.roleNodes('2', signal);
  const change = { ...selection, node_keys: [], change_reason: 'synthetic change' };
  const saved = await api.replaceRoleNodes(change, signal);
  assert.equal(saved.revision, '8');
  assert.deepEqual(plain(calls), [
    ['get', '/platformapi/v1/platform-role-node-write/role-nodes', { role_id: '2' }, null],
    ['post', '/platformapi/v1/platform-role-node-write/save', null, change],
  ]);
});
