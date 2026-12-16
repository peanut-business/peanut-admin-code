import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { webcrypto } from 'node:crypto';
import vm from 'node:vm';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import {
  createMemoryRefreshCoordinator,
  createSessionRecovery,
  createSessionFetch,
  formatRequestError,
} from '@peanut-admin/client';

const root = resolve(import.meta.dirname, '../../..');
const clientEntry = fileURLToPath(import.meta.resolve('@peanut-admin/client'));
const ts = createRequire(resolve(root, 'web/package.json'))('typescript');
const axios = createRequire(resolve(root, 'platform/package.json'))('axios');
const storage = () => {
  const data = new Map();
  return {
    getItem: (key) => data.get(key) ?? null,
    setItem: (key, value) => data.set(key, value),
    removeItem: (key) => data.delete(key),
  };
};
const deferred = () => {
  let resolve;
  const promise = new Promise((done) => {
    resolve = done;
  });
  return { promise, resolve };
};
function load(
  path,
  localStorage,
  bindings = {},
  window = { addEventListener() {}, removeEventListener() {}, location: { reload() {} } },
  modules = new Map()
) {
  const file = resolve(root, path);
  if (modules.has(file)) return modules.get(file);
  const exports = {};
  modules.set(file, exports);
  const source = readFileSync(file, 'utf8').replaceAll(
    'import.meta.env.VITE_API_BASE_URL',
    'undefined'
  ).replaceAll('import.meta.hot', 'undefined');
  const output = ts.transpileModule(source, {
    compilerOptions: {
      module: ts.ModuleKind.CommonJS,
      target: ts.ScriptTarget.ES2022,
    },
  }).outputText;
  vm.runInNewContext(output, {
    exports,
    localStorage,
    crypto: webcrypto,
    window: { ...window, crypto: webcrypto, localStorage },
    navigator: { locks: { request: async (_name, run) => run() } },
    URL,
    fetch: window.fetch,
    require: (name) => {
      if (Object.hasOwn(bindings, name)) return bindings[name];
      if (name === '@peanut-admin/client') return load(clientEntry, localStorage, {}, window, modules);
      if (name.startsWith('.')) {
        const child = name.endsWith('.js') ? name : name + '.ts';
        return load(resolve(dirname(file), child), localStorage, bindings, window, modules);
      }
      assert.fail(`Unexpected import: ${name}`);
    },
  });
  return exports;
}
function platform(transport, { status = 200, headers = {}, rejectHttp = false } = {}) {
  const localStorage = storage();
  localStorage.setItem('peanut-platform-token', 'old-token');
  localStorage.setItem('peanut-platform-session', 'old-session');
  const controlledAxios = {
    isAxiosError: axios.isAxiosError,
    isCancel: axios.isCancel,
    create: (options) => {
      const client = axios.create(options);
      client.defaults.adapter = async (config) => {
        const response = { data: await transport(config), status, statusText: 'fixture', headers, config };
        if (rejectHttp) throw Object.assign(new Error('HTTP failure'), { isAxiosError: true, response });
        return response;
      };
      return client;
    },
  };
  controlledAxios.default = controlledAxios;
  const api = load('platform/src/api/platform.ts', localStorage, {
    'axios': controlledAxios,
    '@peanut-admin/vue': { createMemoryRefreshCoordinator },
    './tenant-license': load(
      'platform/src/api/tenant-license.ts',
      localStorage
    ),
    './permission-bundles': load(
      'platform/src/api/permission-bundles.ts',
      localStorage
    ),
  });
  return { ...api, localStorage };
}
const envelope = (data, code = 20000) => ({
  code,
  msg: code === 20000 ? 'ok' : 'expired',
  data,
});
test('Platform entry binding displays the same localized business rejection on HTTP and envelope paths', async () => {
  const payload = { tenant_id: 4, host: 'fixture.test', client_key: 'admin-web', change_reason: 'fixture' };
  const cases = [
    ['TENANT_ENTRY_TENANT_UNAVAILABLE', 'provisioning', '该租户尚未激活。请先在租户管理中完成配置并激活，再绑定域名。', 409],
    ['TENANT_ENTRY_TENANT_UNAVAILABLE', 'active', '该租户当前不可绑定域名。请确认租户存在且已激活。', 409],
    ['TENANT_ENTRY_BINDING_CONFLICT', 'active', '该域名和客户端已绑定其他租户。', 409],
    ['TENANT_ENTRY_HOST_INVALID', 'active', '请输入有效的域名，不要包含协议、路径或查询参数。', 422],
    ['UNKNOWN_FAILURE', 'active', '服务暂时不可用，请稍后重试', 500],
  ];
  for (const [code, tenantStatus, expected, status] of cases) {
    for (const rejectHttp of [true, false]) {
      const h = platform(async () => ({
        code: status * 100, msg: 'private or generic rejection', data: { error_code: code },
      }), { status: rejectHttp ? status : 200, rejectHttp, headers: { 'X-Trace-Id': 'maintenance-fixture' } });
      await assert.rejects(h.api.enableEntryBinding(payload, tenantStatus), (error) =>
        error.message === expected + '（追踪 ID：maintenance-fixture）');
    }
  }
  const h = platform(async () => envelope({ id: 7 }));
  assert.equal((await h.api.enableEntryBinding(payload, 'active')).id, 7);
});
function replaceSession(h) {
  h.localStorage.setItem('peanut-platform-token', 'new-token');
  h.localStorage.setItem('peanut-platform-session', 'new-session');
}

test('Web tabs preserve refresh identity and invalidate a login/tenant transition', () => {
  const shared = storage();
  const a = load('web/src/utils/auth.ts', shared);
  a.setToken('old-token', 'tenant-switched');
  const b = load('web/src/utils/auth.ts', shared);
  const before = b.getSessionSnapshot();
  a.setToken('rotated-token', 'session-refreshed');
  const refreshed = b.getSessionSnapshot();
  assert.equal(refreshed.generation, before.generation);
  assert.equal(refreshed.token, 'rotated-token');
  a.setToken('new-account-token', 'tenant-switched');
  assert.ok(b.getSessionSnapshot().generation > before.generation);
  assert.equal(b.getToken(), null);
});

function tenantHost({ refresh, fetch, profile, status = 401, code = 40100 } = {}) {
  const localStorage = storage();
  const auth = load('web/src/utils/auth.ts', localStorage);
  auth.setToken('pa_tat_old', 'tenant-switched');
  const client = axios.create();
  client.isAxiosError = axios.isAxiosError;
  client.isCancel = axios.isCancel;
  client.default = client;
  let cleanups = 0;
  let redirects = 0;
  const router = {
    currentRoute: { value: { fullPath: '/customer?page=2', name: 'customer' } },
    replace: async (to) => {
      redirects++;
      assert.equal(to.name, 'login');
      assert.equal(to.query.redirect, '/customer?page=2');
      router.currentRoute.value.name = 'login';
    },
  };
  const isTenantAccessToken = (token) => token?.startsWith('pa_tat_') === true;
  const recovery = load('web/src/api/tenant-session-refresh.ts', localStorage, {
    'axios': client,
    '@peanut-admin/client': { createSessionRecovery },
    '@peanut-admin/vue': { isTenantAccessToken },
    '@/utils/auth': auth,
    '@/api/tenant-session': {
      queueSessionCookieRequest: async (run) => run(),
      refreshTenantSession:
        refresh ??
        (async () => {
          throw {
            isAxiosError: true,
            response: { status: 401, data: { code: 40100 } },
          };
        }),
    },
    '@/store': {
      useUserStore: () => ({
        logoutCallBack: async (generation, token) => {
          const current = auth.getSessionSnapshot();
          if (current.generation !== generation || current.token !== token)
            return false;
          cleanups++;
          auth.clearToken();
          return true;
        },
      }),
    },
    '@/router': { default: router },
  });
  const messages = [];
  load('web/src/api/interceptor.ts', localStorage, {
    'axios': client,
    'element-plus': {
      ElMessage: { error: (message) => messages.push(message) },
    },
    '@/utils/auth': auth,
    '@peanut-admin/client': { formatRequestError },
    '@/locale': { default: { global: { t: (key) => key } } },
    '@peanut-admin/vue': { isTenantAccessToken },
    '@/api/tenant-session-refresh': recovery,
  });
  client.defaults.adapter = async (config) => ({
    data: envelope(null, code),
    status,
    statusText: 'rejected',
    headers: {},
    config,
  });
  const user = load('web/src/store/modules/user/index.ts', localStorage, {
    pinia: {
      defineStore: (_key, definition) => {
        const store = {
          ...definition.state(),
          ...definition.actions,
          $patch(values) { Object.assign(this, values); },
        };
        return () => store;
      },
    },
    '@/api/user': { getUserInfo: async () => ({ data: await profile?.() ?? {} }) },
    '@/utils/auth': auth,
    '@/api/tenant-session': {},
    '@peanut-admin/vue': {},
    '@/utils/route-listener': {},
    '../app': { default: () => ({ setServerMenu() {} }) },
    '../brand': { default: () => ({ setTenantName() {}, replace() {} }) },
    '../tab-bar': { default: () => ({ resetTabList() {} }) },
  }).default();
  const store = { useUserStore: () => user };
  const permission = load('web/src/hooks/permission.ts', localStorage, {
    '@/store': store,
    '@/router/constants': {},
    '@/router/menu-link': {},
    '@/router/route-meta': {},
    '@/core/runtime': {},
    '@peanut-admin/vue': {},
  });
  const transport = fetch ?? (async () =>
    new Response(JSON.stringify(envelope(null, code)), { status }));
  const fetched = load(
    'web/src/api/tenant-session-fetch.ts',
    localStorage,
    {
      'element-plus': { ElMessage: { error: (message) => messages.push(message) } },
      '@/utils/auth': auth,
      '@peanut-admin/client': {
        formatRequestError,
        createSessionFetch: (options) =>
          createSessionFetch({
            ...options,
            fetch: options.fetch ?? transport,
          }),
      },
      '@/api/tenant-session-refresh': recovery,
      '@/hooks/permission': permission,
      '@/store': store,
    },
    { location: { href: 'https://example.test/admin/customer' }, fetch: transport }
  );
  return {
    client,
    auth,
    recovery,
    fetched,
    user,
    counts: () => ({ cleanups, redirects }),
    messages,
  };
}

test('Web profile read failures abort navigation without remote logout or local cleanup', async () => {
  const shared = storage();
  const auth = load('web/src/utils/auth.ts', shared);
  auth.setToken('pa_tat_current', 'tenant-switched');
  let guard;
  let logoutCalls = 0;
  const { default: setup } = load(
    'web/src/router/guard/userLoginInfo.ts',
    shared,
    {
      'nprogress': { default: { start() {}, done() {} } },
      '@/store': {
        useBrandStore: () => ({ load: async () => {}, loginEnabled: true }),
        useUserStore: () => ({
          role: null,
          info: async () => {
            throw new Error('network/forbidden');
          },
          logout: async () => {
            logoutCalls++;
          },
        }),
      },
      '@/utils/auth': auth,
      '../constants': { WHITE_LIST: [{ name: 'login' }] },
    }
  );
  setup({
    beforeEach: (callback) => {
      guard = callback;
    },
  });
  const outcome = await guard(
    { name: 'customer', fullPath: '/customer', query: {} },
    {}
  );
  assert.equal(outcome, false);
  assert.equal(logoutCalls, 0);
  assert.equal(auth.getToken(), 'pa_tat_current');
});

test('Web API expiry clears and navigates immediately without a confirmation or remote logout', async () => {
  const h = tenantHost();
  await assert.rejects(h.client.get('/adminapi/v1/customer/lists'));
  assert.equal(h.auth.getToken(), null);
  assert.deepEqual(h.counts(), { cleanups: 1, redirects: 1 });
});

test('Axios and fetch share one local invalidation for the same failed session', async () => {
  const h = tenantHost();
  await Promise.allSettled([
    h.client.get('/adminapi/v1/customer/lists'),
    h.fetched.tenantSessionFetch(
      new Request('https://example.test/adminapi/v1/items')
    ),
  ]);
  assert.deepEqual(h.counts(), { cleanups: 1, redirects: 1 });
  assert.equal(typeof h.fetched.tenantSessionFetch, 'function');
});

test('Web module fetch refreshes and replays protected routes under both tenant API prefixes', async () => {
  for (const path of ['/adminapi/v1/workflow/workflow/inbox', '/adminapi/api/v1/sales/crm/accounts']) {
    const seen = [];
    let refreshes = 0;
    const h = tenantHost({
      refresh: async () => {
        refreshes++;
        h.auth.setToken('pa_tat_new', 'session-refreshed');
        return 'pa_tat_new';
      },
      fetch: async (request) => {
        seen.push([new URL(request.url).pathname, request.headers.get('Authorization')]);
        return new Response(JSON.stringify(envelope(null, seen.length === 1 ? 40100 : 20000)), {
          status: seen.length === 1 ? 401 : 200,
        });
      },
    });
    const response = await h.fetched.tenantSessionFetch(new Request(`https://example.test${path}`));
    assert.equal(response.status, 200);
    assert.equal(refreshes, 1);
    assert.deepEqual(seen, [[path, 'Bearer pa_tat_old'], [path, 'Bearer pa_tat_new']]);
  }
});

test('Web module fetch keeps tenant credentials out of other origins, audiences and lookalike prefixes', async () => {
  const h = tenantHost({
    refresh: async () => assert.fail('Unexpected tenant refresh'),
    fetch: async () => assert.fail('Unexpected credentialed transport'),
  });
  for (const url of [
    'https://outside.test/adminapi/v1/workflow/workflow/inbox',
    'https://outside.test/adminapi/api/v1/sales/crm/accounts',
    'https://example.test/platformapi/v1/tenants',
    'https://example.test/api/v1/account/profile',
    'https://example.test/adminapi/v1-extra/workflow/inbox',
    'https://example.test/adminapi/api/v10/sales/crm/accounts',
    'https://example.test/adminapi/api/v1',
  ]) {
    await assert.rejects(h.fetched.tenantSessionFetch(new Request(url)), /origin or audience is invalid/);
  }
});

test('Web module fetch leaves unrelated permission or authentication errors as received', async () => {
  for (const [status, code] of [[403, 40300], [401, 40101]]) {
    const original = new Response(JSON.stringify(envelope(null, code)), { status });
    const h = tenantHost({
      fetch: async () => original,
      refresh: async () => assert.fail('Unexpected tenant refresh'),
    });
    const response = await h.fetched.tenantSessionFetch(
      new Request('https://example.test/adminapi/api/v1/dcs/product/spu/records')
    );
    assert.equal(response, original);
    assert.equal(h.auth.getToken(), 'pa_tat_old');
  }
});

test('Web module fetch displays HTTP 200 failure envelopes and preserves the response body', async () => {
  for (const code of [20000, 40900, 50000]) {
    const body = {
      code,
      msg: code === 50000 ? 'Private server details' : '该文件当前不可用',
      data: { error_code: 'FILE_ACCESS_DENIED' },
    };
    const h = tenantHost({
      fetch: async () => Response.json(body, {
        headers: { 'X-Trace-Id': 'fixture-fetch-envelope' },
      }),
      refresh: async () => assert.fail('Unexpected tenant refresh'),
    });
    const response = await h.fetched.tenantSessionFetch(
      new Request('https://example.test/adminapi/v1/file/file/resolve')
    );
    assert.equal(response.status, 200);
    assert.deepEqual(await response.json(), body);
    const message = code === 50000 ? '服务暂时不可用，请稍后重试' : body.msg;
    assert.deepEqual(h.messages, code === 20000 ? [] : [
      `${message}（追踪 ID：fixture-fetch-envelope）`,
    ]);
  }
});

const mediaRead = '/adminapi/custom.newsroom.editorialRequest';
const mediaWrite = '/adminapi/custom.newsroom.editorialCommand';
const directAccess = (method, path) => ({
  authorization_source: 'direct',
  api_access: [{ method, path: path.toLowerCase() }],
});

test('Web module fetch accepts only exact extra-route grants from the current direct profile', async () => {
  let profile = directAccess('GET', mediaRead);
  const sent = [];
  const h = tenantHost({
    profile: async () => profile,
    fetch: async (request) => {
      sent.push(new URL(request.url).pathname);
      return new Response(null, { status: 204 });
    },
  });
  const get = () => h.fetched.tenantSessionFetch(new Request(`https://example.test${mediaRead}?draft=fixture`));
  const denied = /origin or audience is invalid/;
  await assert.rejects(get(), denied);
  await h.user.info();
  assert.equal((await get()).status, 204);
  for (const [url, method] of [
    [`https://example.test${mediaRead}`, 'POST'],
    [`https://example.test${mediaRead}Extra`, 'GET'],
    [`https://outside.test${mediaRead}`, 'GET'],
    ['https://example.test/platformapi/v1/tenants', 'GET'],
    ['https://example.test/adminapi/chengxin.directory.list', 'GET'],
  ]) {
    await assert.rejects(h.fetched.tenantSessionFetch(new Request(url, { method })), denied);
  }
  profile = { authorization_source: 'direct', api_access: [] };
  await h.user.info();
  await assert.rejects(get(), denied);
  profile = { ...directAccess('GET', mediaRead), authorization_source: 'legacy' };
  await h.user.info();
  await assert.rejects(get(), denied);
  profile = {};
  await h.user.info();
  await assert.rejects(get(), denied);
  profile = directAccess('GET', mediaRead);
  await h.user.info();
  h.auth.setToken('pa_tat_other', 'tenant-switched');
  await assert.rejects(get(), denied);
  assert.deepEqual(sent, [mediaRead]);
});

for (const consequence of ['still granted', 'revoked', 'tenant switched', 'profile read failed']) {
  test(`Web extra-route 40100 replay when authorization is ${consequence}`, async () => {
    let authorization = directAccess('POST', mediaWrite);
    const attempts = [];
    let profiles = 0;
    let refreshes = 0;
    const h = tenantHost({
      profile: async () => {
        profiles++;
        if (profiles > 1 && consequence === 'profile read failed') throw new Error('profile offline');
        return authorization;
      },
      refresh: async () => {
        refreshes++;
        if (consequence === 'revoked') authorization = { authorization_source: 'direct' };
        h.auth.setToken('pa_tat_rotated', consequence === 'tenant switched' ? 'tenant-switched' : 'session-refreshed');
        return 'pa_tat_rotated';
      },
      fetch: async (request) => {
        attempts.push([new URL(request.url).pathname, request.headers.get('Authorization'), await request.text()]);
        return attempts.length === 1
          ? new Response(JSON.stringify(envelope(null, 40100)), { status: 401 })
          : new Response(null, { status: 204 });
      },
    });
    await h.user.info();
    const work = h.fetched.tenantSessionFetch(new Request(`https://example.test${mediaWrite}`, {
      method: 'POST', body: 'fixture command',
    }));
    if (consequence === 'still granted') {
      assert.equal((await work).status, 204);
    } else {
      await assert.rejects(work, {
        revoked: /origin or audience is invalid/,
        'tenant switched': /session has changed/,
        'profile read failed': /profile offline/,
      }[consequence]);
    }
    const expected = [[mediaWrite, 'Bearer pa_tat_old', 'fixture command']];
    if (consequence === 'still granted') expected.push([mediaWrite, 'Bearer pa_tat_rotated', 'fixture command']);
    assert.deepEqual(attempts, expected);
    assert.equal(refreshes, 1);
    assert.equal(profiles, consequence === 'tenant switched' ? 1 : 2);
  });
}

test('Web refresh network failure and forbidden API response do not log out', async () => {
  const h = tenantHost({
    refresh: async () => {
      throw new Error('network offline');
    },
  });
  await assert.rejects(
    h.client.get('/adminapi/v1/customer/lists'),
    /network offline/
  );
  assert.equal(h.auth.getToken(), 'pa_tat_old');
  assert.deepEqual(h.counts(), { cleanups: 0, redirects: 0 });
  const forbidden = tenantHost({ status: 403, code: 40300 });
  await assert.rejects(forbidden.client.get('/adminapi/v1/customer/lists'));
  assert.equal(forbidden.auth.getToken(), 'pa_tat_old');
  assert.deepEqual(forbidden.counts(), { cleanups: 0, redirects: 0 });
});

for (const transition of ['session-refreshed', 'tenant-switched', 'logout']) {
  test(`Web Axios late write after ${transition} never submits twice`, async () => {
    const h = tenantHost();
    let calls = 0;
    h.client.defaults.adapter = async (config) => {
      ++calls;
      if (transition === 'logout') h.auth.clearToken();
      else h.auth.setToken('pa_tat_next', transition);
      return { data: envelope('saved'), status: 200, statusText: 'OK', headers: {}, config };
    };
    const write = h.client.post('/adminapi/v1/customer/create', {});
    if (transition === 'session-refreshed') assert.equal((await write).data, 'saved');
    else await assert.rejects(write, /session has changed/);
    assert.equal(calls, 1);
  });
}

for (const identity of ['session-change', 'token-refresh'])
  for (const code of [20000, 40100]) {
    test(`Platform handles late ${code} after ${identity} without clearing the current token`, async () => {
      const response = deferred();
      const started = deferred();
      let calls = 0;
      const canReplay = identity === 'token-refresh' && code === 40100;
      const h = platform(async (config) => {
        calls++;
        if (calls > 1) {
          assert.equal(config.headers.Authorization, 'Bearer new-token');
          return envelope({ lists: ['current'] });
        }
        started.resolve();
        return response.promise;
      });
      const work = h.api.tenants();
      const result = identity === 'token-refresh' ? work : assert.rejects(work, /session has changed/);
      await started.promise;
      if (identity === 'session-change') replaceSession(h);
      else h.localStorage.setItem('peanut-platform-token', 'new-token');
      response.resolve(envelope({ lists: [{ id: 'old' }] }, code));
      const page = await result;
      if (canReplay) assert.deepEqual(Array.from(page.lists), ['current']);
      else if (identity === 'token-refresh') assert.equal(page.lists[0].id, 'old');
      assert.equal(h.localStorage.getItem('peanut-platform-token'), 'new-token');
      assert.equal(calls, canReplay ? 2 : 1);
    });
  }

test('Platform rejects a late refresh token after another tab logs in', async () => {
  const refresh = deferred();
  const started = deferred();
  const h = platform(async (config) => {
    if (config.url === '/platformapi/v1/session/refresh') {
      started.resolve();
      return refresh.promise;
    }
    return envelope(null, 40100);
  });
  const work = h.api.tenants();
  const rejection = assert.rejects(work, /session has changed/);
  await started.promise;
  replaceSession(h);
  refresh.resolve(envelope({ access_token: 'stale-refresh-token' }));
  await rejection;
  assert.equal(h.localStorage.getItem('peanut-platform-token'), 'new-token');
});

test('Platform old logout await does not clear a new login', async () => {
  const response = deferred();
  const started = deferred();
  const h = platform(async () => {
    started.resolve();
    return response.promise;
  });
  const work = h.api.logout();
  const rejection = assert.rejects(work, /session has changed/);
  await started.promise;
  replaceSession(h);
  response.resolve(envelope(null));
  await rejection;
  assert.equal(h.localStorage.getItem('peanut-platform-token'), 'new-token');
});

test('Platform refresh updates only its own token and replays the actual request', async () => {
  const calls = [];
  const h = platform(async (config) => {
    calls.push(config.url);
    if (config.url === '/platformapi/v1/session/refresh')
      return envelope({ access_token: 'rotated-token' });
    return config.headers.Authorization === 'Bearer rotated-token'
      ? envelope({ lists: ['current'] })
      : envelope(null, 40100);
  });
  assert.deepEqual(Array.from((await h.api.tenants()).lists), ['current']);
  assert.equal(h.localStorage.getItem('peanut-platform-token'), null);
  assert.deepEqual(JSON.parse(h.localStorage.getItem('peanut-platform-session')), {
    identity: 'old-session',
    token: 'rotated-token',
  });
  assert.deepEqual(calls, [
    '/platformapi/v1/platform-tenant/lists',
    '/platformapi/v1/session/refresh',
    '/platformapi/v1/platform-tenant/lists',
  ]);
});

test('Platform logout returns only the snapshot it cleared', async () => {
  const h = platform(async () => envelope(null));
  const cleared = await h.api.logout();
  assert.ok(cleared);
  assert.equal(cleared.token, null);
  assert.equal(h.isPlatformSessionCurrent(cleared), true);
});
