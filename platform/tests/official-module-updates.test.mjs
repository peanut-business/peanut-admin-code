import assert from 'node:assert/strict';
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

const updates = '/platformapi/v1/platform-module-lifecycle/updates';
const refresh = '/platformapi/v1/session/refresh';
const catalog = '/platformapi/v1/platform-developer-center/catalog';
const transportModules = await Promise.all(
  ['platform-shell-definitions', 'platform-access', 'tenant-license', 'permission-bundles', 'role-authorization-preview', 'platform'].map(async (name) => {
    const directory = name.startsWith('platform-') ? 'core' : 'api';
    const filename = fileURLToPath(
      new URL(`../src/${directory}/${name}.ts`, import.meta.url)
    );
    const { code } = await transformWithEsbuild(
      readFileSync(filename, 'utf8'),
      filename,
      {
        format: 'cjs',
        define: {
          'import.meta.env.VITE_API_BASE_URL': 'undefined',
          'import.meta.hot': 'undefined',
        },
      }
    );
    return { name, filename, code };
  })
);

const developerFilename = fileURLToPath(new URL('../src/components/DeveloperCenterPage.vue', import.meta.url));
const developer = parse(readFileSync(developerFilename, 'utf8'), { filename: developerFilename });
assert.deepEqual(developer.errors, []);
const developerModule = {
  name: 'developer-panel',
  filename: developerFilename,
  code: (await transformWithEsbuild(
    compileScript(developer.descriptor, { id: 'g18-developer-gates' }).content,
    developerFilename,
    { loader: 'ts', format: 'cjs' },
  )).code,
};

// Run the platform transport with its real Axios interceptors and Core
// session code. Only the network adapter and browser storage/lock are fixtures.
function fixture(t, adapter, loadDeveloper = false) {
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
    value: { request: (_name, operation) => operation() },
  });
  t.after(() => {
    delete globalThis.localStorage;
    delete navigator.locks;
  });

  const dependencies = {
    axios: {
      ...axios,
      create: (config) => axios.create({ ...config, adapter }),
    },
    '@peanut-admin/client': peanutClient,
    '@peanut-admin/vue': peanutVue,
    vue: { ...vue, onMounted: () => {} },
    'element-plus': { ElMessageBox: { confirm: async () => 'confirm' } },
    './StructuredDetails.vue': {},
  };
  const modules = loadDeveloper ? [...transportModules, developerModule] : transportModules;
  for (const { name, filename, code } of modules) {
    const module = { exports: {} };
    runInNewContext(
      code,
      {
        module,
        FormData,
        AbortController,
        crypto,
        navigator,
        require(dependency) {
          if (dependency === '../core/platform-shell-definitions')
            return dependencies['./platform-shell-definitions'];
          if (dependency === '../api/platform') return dependencies['./platform'];
          assert.ok(Object.hasOwn(dependencies, dependency), dependency);
          return dependencies[dependency];
        },
      },
      { filename }
    );
    dependencies[`./${name}`] = module.exports;
  }
  const { api } = dependencies['./platform'];
  if (!loadDeveloper) return api;
  return {
    mountDeveloper(access, section = 'operations') {
      const scope = vue.effectScope();
      t.after(() => scope.stop());
      const allowed = (method, path) =>
        access.some((item) => item.method === method && item.path === path);
      const props = {
        section,
        canReadCatalog: allowed('GET', '/platformapi/v1/platform-developer-center/catalog'),
        canReadUpdates: allowed('GET', '/platformapi/v1/platform-module-lifecycle/updates'),
        canReadRuntime: allowed('GET', '/platformapi/v1/platform-module-lifecycle/lists'),
        canReadTasks: allowed('GET', '/platformapi/v1/platform-module-lifecycle/task/{task_key}'),
        ...dependencies['./platform-access'].platformDeveloperModuleAccess(access),
      };
      return scope.run(() => {
        const panel = dependencies['./developer-panel'].default.setup(props, {
          expose: () => {},
          emit: (event) => {
            assert.equal(event, 'open-operations');
            props.section = 'operations';
          },
        });
        return { ...panel, setSection: (value) => { props.section = value; } };
      });
    },
  };
}

function envelope(config, data, code = 20000, status = 200) {
  return { config, status, headers: {}, data: { code, msg: '', data } };
}

test('the official catalog uses the platform timeout with its own cancellation signal', async (t) => {
  const calls = [];
  const api = fixture(t, async (config) => {
    const { method, url, timeout, params } = config;
    calls.push([method, url, timeout, params?.channel, config.signal]);
    return envelope(config, { catalog: [] });
  });
  const controller = new AbortController();
  for (const channel of ['stable', 'prerelease']) {
    assert.deepEqual(await api.officialModuleUpdates(channel, controller.signal), { catalog: [] });
  }
  await api.developerCatalog();
  assert.deepEqual(calls, [
    ['get', updates, 15_000, 'stable', controller.signal],
    ['get', updates, 15_000, 'prerelease', controller.signal],
    ['get', catalog, 15_000, undefined, undefined],
  ]);
});

test('catalog timeouts and other network failures have distinct messages', async (t) => {
  const failures = [
    ['ECONNABORTED', '请求超时，请稍后重试'],
    ['ETIMEDOUT', '请求超时，请稍后重试'],
    ['ERR_NETWORK', '网络请求失败，请检查网络连接后重试'],
  ];
  for (const [code, message] of failures) {
    const api = fixture(t, async (config) => {
      throw new axios.AxiosError('transport error', code, config);
    });
    await assert.rejects(api.officialModuleUpdates('stable'), { code, message });
  }
});

test('concurrent catalog reads share session refresh and retain their timeout on retry', async (t) => {
  const attempts = [];
  const refreshCalls = [];
  const api = fixture(t, async (config) => {
    const { url, timeout, params, headers } = config;
    if (url === '/platformapi/v1/session/login') {
      return envelope(config, { access_token: 'initial-token' });
    }
    if (url === refresh) {
      refreshCalls.push(timeout);
      return envelope(config, { access_token: 'refreshed-token' });
    }
    assert.equal(url, updates);
    attempts.push([params.channel, timeout, headers.Authorization]);
    if (headers.Authorization === 'Bearer initial-token') {
      throw new axios.AxiosError(
        'session expired',
        'ERR_BAD_REQUEST',
        config,
        undefined,
        envelope(config, null, 40100, 401)
      );
    }
    return envelope(config, { channel: params.channel });
  });

  await api.login('operator@example.test', 'synthetic');
  const channels = ['stable', 'prerelease'];
  const snapshots = await Promise.all(
    channels.map((channel) => api.officialModuleUpdates(channel))
  );
  assert.deepEqual(snapshots, channels.map((channel) => ({ channel })));
  assert.deepEqual(refreshCalls, [15_000]);
  for (const channel of channels) {
    assert.deepEqual(attempts.filter(([attempt]) => attempt === channel), [
      [channel, 15_000, 'Bearer initial-token'],
      [channel, 15_000, 'Bearer refreshed-token'],
    ]);
  }
});

const selection = {
  module_key: 'peanut.file',
  version: '1.0.2',
  sha256: 'a'.repeat(64),
  catalog_tag: 'v1.0.2',
  channel: 'stable',
};

test('official preflight explains only known module rejection codes', async (t) => {
  let errorCode;
  const fallback = 'Module runtime request was rejected.';
  const api = fixture(t, async (config) => {
    const response = envelope(config, { error_code: errorCode }, 42200, 422);
    response.data.msg = fallback;
    response.headers['X-Trace-Id'] = 'module-preview-trace';
    throw new axios.AxiosError(
      'rejected',
      'ERR_BAD_REQUEST',
      config,
      undefined,
      response
    );
  });
  for (const [code, message] of [
    [
      'MODULE_RELEASE_WITHDRAWN',
      '所选模块版本已撤回，请刷新官方目录并选择其他版本。',
    ],
    [
      'MODULE_KERNEL_INCOMPATIBLE',
      '所选模块版本与当前应用的 Kernel 版本不兼容。',
    ],
    [
      'MODULE_PACKAGE_DEPENDENCY_MISSING',
      '所选模块版本缺少必需的前置模块，请核对模块依赖。',
    ],
    ['MODULE_FUTURE_REJECTION', fallback],
  ]) {
    errorCode = code;
    await assert.rejects(api.previewOfficialModule(selection, 'install'), {
      message: message + '（追踪 ID：module-preview-trace）',
    });
  }
  errorCode = 'MODULE_RELEASE_WITHDRAWN';
  await assert.rejects(api.developerCatalog(), {
    message: fallback + '（追踪 ID：module-preview-trace）',
  });
});

test('module failures with a 5xx status retain the safe message and trace ID', async (t) => {
  const api = fixture(t, async (config) => {
    const response = envelope(
      config,
      { error_code: 'MODULE_KERNEL_INCOMPATIBLE' },
      50300,
      503
    );
    response.data.msg = 'Private upstream details';
    response.headers['X-Trace-Id'] = 'module-service-trace';
    throw new axios.AxiosError(
      'unavailable',
      'ERR_BAD_RESPONSE',
      config,
      undefined,
      response
    );
  });
  await assert.rejects(api.previewOfficialModule(selection), {
    message: '服务暂时不可用，请稍后重试（追踪 ID：module-service-trace）',
  });
});

test('official install and update preserve dry run, confirmation and task lookup', async (t) => {
  const digest = 'b'.repeat(64);
  const idempotencyKey = 'test-fixed-intent';
  const preview = { dry_run: true, selection_sha256: digest, plan: {} };
  const task = { task_key: 'job_module_update', status: 'queued' };
  const receipt = {
    ...task,
    status: 'succeeded',
    result: { operation: 'upgraded' },
  };
  let url;
  let applied;
  const api = fixture(t, async (config) => {
    assert.equal(config.url, url);
    if (config.method === 'get') return envelope(config, receipt);
    assert.equal(config.method, 'post');
    assert.deepEqual(JSON.parse(config.data), {
      ...selection,
      dry_run: !applied,
      ...(applied ? { confirm_selection_sha256: digest } : {}),
    });
    assert.equal(
      (config.headers || {})['Idempotency-Key'],
      applied ? idempotencyKey : undefined
    );
    return envelope(config, applied ? task : preview);
  });

  for (const operation of ['install', 'update']) {
    url = '/platformapi/v1/platform-module-lifecycle/official-' + operation;
    applied = false;
    assert.deepEqual(
      await api.previewOfficialModule(selection, operation),
      preview
    );
    applied = true;
    assert.deepEqual(
      await api.applyOfficialModule(
        selection,
        digest,
        idempotencyKey,
        operation
      ),
      task
    );
    url = '/platformapi/v1/platform-module-lifecycle/task/' + task.task_key;
    assert.deepEqual(await api.moduleOperationTask(task.task_key), receipt);
  }
});

test('the Developer Center independently gates uploaded and official install endpoints', async (t) => {
  const uploadPath = '/platformapi/v1/platform-module-lifecycle/install';
  const officialPath = '/platformapi/v1/platform-module-lifecycle/official-install';
  const digest = 'd'.repeat(64);
  const preview = { dry_run: true, selection_sha256: digest, plan: {} };
  const task = { task_key: 'job_synthetic', status: 'queued' };
  const calls = [];
  const { mountDeveloper } = fixture(t, async (config) => {
    assert.equal(config.method, 'post');
    const idempotency = config.headers?.['Idempotency-Key'];
    if (config.url === uploadPath) {
      assert.equal(config.data.get('package').name, 'synthetic.tar');
      assert.equal(config.data.get('expected_sha256'), digest);
      assert.match(idempotency, /^module-/);
      calls.push([uploadPath, 'multipart']);
      return envelope(config, task);
    }
    assert.equal(config.url, officialPath);
    const body = JSON.parse(config.data);
    assert.deepEqual(body, {
      ...selection,
      dry_run: body.dry_run,
      ...(body.dry_run ? {} : { confirm_selection_sha256: digest }),
    });
    if (body.dry_run) {
      assert.equal(config.timeout, 60_000);
      assert.equal(idempotency, undefined);
    } else {
      assert.match(idempotency, /^official-module-/);
    }
    calls.push([officialPath, body.dry_run]);
    return envelope(config, body.dry_run ? preview : task);
  }, true);
  const officialRow = {
    key: selection.module_key, version: selection.version,
    sha256: selection.sha256, catalog_tag: selection.catalog_tag,
    channel: selection.channel, availability: 'available',
  };
  const prepareUpload = (panel) => {
    panel.packageOperation.value = 'install';
    panel.packageFile.value = new File(['synthetic'], 'synthetic.tar');
    panel.packageSha.value = digest;
  };

  const uploadOnly = mountDeveloper([{ method: 'POST', path: uploadPath }]);
  await uploadOnly.previewCatalog(officialRow);
  assert.deepEqual(calls, []);
  uploadOnly.officialOperation.value = 'install';
  uploadOnly.officialSelection.value = selection;
  uploadOnly.officialPreview.value = preview;
  assert.equal(uploadOnly.canSubmitOfficial.value, false);
  await uploadOnly.applyOfficial();
  assert.deepEqual(calls, []);
  prepareUpload(uploadOnly);
  await uploadOnly.submitPackage();
  assert.deepEqual(calls, [[uploadPath, 'multipart']]);

  const officialOnly = mountDeveloper([{ method: 'POST', path: officialPath }]);
  prepareUpload(officialOnly);
  await officialOnly.submitPackage();
  assert.deepEqual(calls, [[uploadPath, 'multipart']]);
  officialOnly.setSection('official');
  await officialOnly.previewCatalog(officialRow);
  assert.equal(officialOnly.canSubmitOfficial.value, true);
  await officialOnly.applyOfficial();
  assert.deepEqual(calls, [[uploadPath, 'multipart'], [officialPath, true], [officialPath, false]]);
});

test('official preflight delivers a dependency rejection after the default timeout', async (t) => {
  const rejectionAtMs = 29_000;
  const requests = [];
  const api = fixture(t, async (config) => {
    const { dry_run: dryRun } = JSON.parse(config.data);
    requests.push([config.url, dryRun, config.timeout]);
    if (!dryRun) return envelope(config, { task_key: 'job_module_update' });

    // Model the XHR deadline without waiting or sending a network request.
    if (config.timeout > 0 && config.timeout <= rejectionAtMs) {
      throw new axios.AxiosError('timeout', 'ECONNABORTED', config);
    }
    const response = envelope(
      config,
      { error_code: 'MODULE_PACKAGE_DEPENDENCY_INCOMPATIBLE' },
      42200,
      422
    );
    response.headers['X-Trace-Id'] = 'preflight-trace';
    throw new axios.AxiosError(
      'rejected',
      'ERR_BAD_REQUEST',
      config,
      undefined,
      response
    );
  });

  for (const operation of ['install', 'update']) {
    await assert.rejects(api.previewOfficialModule(selection, operation), {
      message:
        '前置模块的当前版本不满足所选模块版本的要求。（追踪 ID：preflight-trace）',
    });
    await api.applyOfficialModule(
      selection,
      'b'.repeat(64),
      'fixed-intent',
      operation
    );
  }

  const route = '/platformapi/v1/platform-module-lifecycle/official-';
  assert.deepEqual(requests, [
    [route + 'install', true, 60_000],
    [route + 'install', false, 15_000],
    [route + 'update', true, 60_000],
    [route + 'update', false, 15_000],
  ]);
});

test('Platform Module list preserves canonical Chinese names and technical keys without changing entitlements', async (t) => {
  const calls = [];
  const row = {
    module_key: 'peanut.file',
    name: '文件与媒体',
    version: '1.0.50-rc.24',
    status: 'active',
    plan_reference_count: 1,
    dependencies: [],
    optional_dependencies: [],
    pending_actions: [],
    tenant: { enableable: true, required: false, requires: [] },
  };
  const api = fixture(t, async (config) => {
    calls.push([config.method, config.url]);
    assert.equal(config.url, '/platformapi/v1/platform-module-lifecycle/lists');
    return envelope(config, { lists: [row], count: 1 });
  });
  const runtime = await api.runtimeModules('', 1);
  assert.deepEqual(JSON.parse(JSON.stringify(runtime.lists[0])), {
    module_key: row.module_key,
    name: row.name,
    version: row.version,
    status: row.status,
    plan_reference_count: row.plan_reference_count,
    dependencies: [],
    optional_dependencies: [],
    pending_actions: [],
  });
  assert.deepEqual(calls, [['get', '/platformapi/v1/platform-module-lifecycle/lists']]);
});

test('a Module list with missing author display name is rejected rather than mislabeled', async (t) => {
  const api = fixture(t, async (config) =>
    envelope(config, {
      lists: [{
        module_key: 'peanut.file',
        version: '1.0.50-rc.24',
        status: 'active',
        plan_reference_count: 0,
        dependencies: [],
        optional_dependencies: [],
        pending_actions: [],
        tenant: { enableable: true, required: false, requires: [] },
      }],
      count: 1,
    })
  );
  await assert.rejects(api.runtimeModules(), { message: 'Invalid Module installation row' });
});

test('each developer subpage only loads its own read contracts and never loads catalog on operations', async (t) => {
  const catalog = '/platformapi/v1/platform-developer-center/catalog';
  const runtime = '/platformapi/v1/platform-module-lifecycle/lists';
  const updates = '/platformapi/v1/platform-module-lifecycle/updates';
  const calls = [];
  const { mountDeveloper } = fixture(t, async (config) => {
    calls.push(config.url);
    if (config.url === catalog)
      return envelope(config, { modules: [], status: {}, summary: {
        modules: 0, discovered: 0, registered: 0, generated_api_operations: 0,
      } });
    if (config.url === runtime) return envelope(config, { lists: [], count: 0 });
    if (config.url === updates) return envelope(config, {
      schema_version: 1, channel: 'stable', edition: 'multi-tenant',
      modules: [], catalog: [], withdrawal_policy: 'verified-current',
      scaffold: { current_version: '5.1.18-rc.39', available_version: null },
    });
    throw new Error('A developer view called an unrelated endpoint: ' + config.url);
  }, true);
  const rights = [
    { method: 'GET', path: catalog },
    { method: 'GET', path: runtime },
    { method: 'GET', path: updates },
  ];
  const drain = () => new Promise((resolve) => setImmediate(resolve));
  for (const [section, expected] of [
    ['modules', [catalog]],
    ['installations', [runtime]],
    ['official', [updates, catalog]],
    ['operations', []],
    ['diagnostics', [catalog]],
  ]) {
    calls.length = 0;
    const panel = mountDeveloper(rights, section);
    panel.activateSection(section);
    await drain();
    assert.deepEqual(calls.slice().sort(), expected.slice().sort(), section);
  }
});

test('the developer page opens only when its declared read or write capability is present', async (t) => {
  const catalog = '/platformapi/v1/platform-developer-center/catalog';
  const runtime = '/platformapi/v1/platform-module-lifecycle/lists';
  const { mountDeveloper } = fixture(t, async (config) => {
    throw new Error('No unauthorized request may be made: ' + config.url);
  }, true);
  const panel = mountDeveloper([], 'official');
  panel.activateSection('official');
  panel.setSection('modules');
  panel.activateSection('modules');
  panel.setSection('installations');
  panel.activateSection('installations');
  panel.setSection('operations');
  panel.activateSection('operations');
  panel.setSection('diagnostics');
  panel.activateSection('diagnostics');
  assert.equal(panel.snapshot.value, null);
  assert.equal(panel.runtimeLoaded.value, false);
  assert.equal(panel.officialUpdates.value, null);
  assert.equal(panel.canSubmitOfficial.value, false);
  assert.ok(catalog && runtime);
});

function officialResult(config, version = '5.1.18-rc.40', channel = 'stable') {
  return envelope(config, {
    schema_version: 1,
    channel,
    edition: 'multi-tenant',
    modules: [],
    catalog: [],
    withdrawal_policy: 'verified-current',
    scaffold: { current_version: version, available_version: null },
  });
}

test('official release refresh uses one outbound discovery for repeated clicks while pending', async (t) => {
  const pending = [];
  const endpoint = '/platformapi/v1/platform-module-lifecycle/updates';
  const { mountDeveloper } = fixture(t, async (config) => {
    assert.equal(config.url, endpoint);
    return new Promise((resolve) => pending.push({ resolve, config }));
  }, true);
  const panel = mountDeveloper([{ method: 'GET', path: endpoint }], 'official');
  const first = panel.checkOfficialUpdates();
  await panel.checkOfficialUpdates();
  await panel.checkOfficialUpdates();
  assert.equal(pending.length, 1, 'A second click must not spawn another GitHub listing chain');
  assert.equal(panel.updatesLoading.value, true);
  pending[0].resolve(officialResult(pending[0].config));
  await first;
  assert.equal(panel.updatesLoading.value, false);
  assert.equal(panel.officialUpdates.value.scaffold.current_version, '5.1.18-rc.40');
});

test('old official release response cannot overwrite a newer view after leaving and returning', async (t) => {
  const pending = [];
  const endpoint = '/platformapi/v1/platform-module-lifecycle/updates';
  const { mountDeveloper } = fixture(t, async (config) =>
    new Promise((resolve) => pending.push({ resolve, config })),
  true);
  const panel = mountDeveloper([{ method: 'GET', path: endpoint }], 'official');
  const first = panel.checkOfficialUpdates();
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(pending.length, 1);
  panel.setSection('operations');
  panel.activateSection('operations');
  assert.equal(panel.updatesLoading.value, false);
  panel.setSection('official');
  const next = panel.checkOfficialUpdates();
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(pending.length, 2);
  pending[1].resolve(officialResult(pending[1].config, '5.1.18-rc.44'));
  await next;
  pending[0].resolve(officialResult(pending[0].config, '5.1.18-rc.18'));
  await first;
  assert.equal(panel.officialUpdates.value.scaffold.current_version, '5.1.18-rc.44');
  assert.equal(panel.updatesLoading.value, false);
});

test('changing channels invalidates pending official result and stale failures cannot hide new channel', async (t) => {
  const pending = [];
  const endpoint = '/platformapi/v1/platform-module-lifecycle/updates';
  const { mountDeveloper } = fixture(t, async (config) =>
    new Promise((resolve, reject) => pending.push({ resolve, reject, config })),
  true);
  const panel = mountDeveloper([{ method: 'GET', path: endpoint }], 'official');
  const first = panel.checkOfficialUpdates();
  await new Promise((resolve) => setImmediate(resolve));
  panel.releaseChannel.value = 'prerelease';
  const latest = panel.changeReleaseChannel();
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(pending.length, 2);
  pending[1].resolve(officialResult(pending[1].config, '5.1.18-rc.44', 'prerelease'));
  await latest;
  pending[0].reject(new Error('stale official listing failed'));
  await first;
  assert.equal(panel.officialUpdates.value.channel, 'prerelease');
  assert.equal(panel.updatesError.value, '');
  assert.equal(panel.updatesLoading.value, false);
});

function deferredIntent() {
  let resolve;
  let reject;
  const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
  return { promise, resolve, reject };
}

test('old official preflight cannot reappear after a channel reset during its network request', async (t) => {
  const pending = [];
  const endpoint = '/platformapi/v1/platform-module-lifecycle/official-update';
  const { mountDeveloper } = fixture(t, (config) => {
    const call = deferredIntent();
    pending.push({ config, ...call });
    return call.promise;
  }, true);
  const panel = mountDeveloper([{ method: 'POST', path: endpoint }], 'official');
  const preflight = panel.previewOfficialCandidate(selection, 'update');
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(pending.length, 1);
  panel.releaseChannel.value = 'prerelease';
  await panel.changeReleaseChannel();
  pending[0].resolve(envelope(pending[0].config, {
    dry_run: true, selection_sha256: 'b'.repeat(64), plan: {},
  }));
  await preflight;
  assert.equal(panel.officialSelection.value, null);
  assert.equal(panel.officialPreview.value, null);
  assert.equal(panel.officialBusy.value, false);
});

test('navigating away before official preflight response discards its action intent', async (t) => {
  const pending = [];
  const endpoint = '/platformapi/v1/platform-module-lifecycle/official-update';
  const { mountDeveloper } = fixture(t, (config) => {
    const call = deferredIntent();
    pending.push({ config, ...call });
    return call.promise;
  }, true);
  const panel = mountDeveloper([{ method: 'POST', path: endpoint }], 'official');
  const preflight = panel.previewOfficialCandidate(selection, 'update');
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(pending.length, 1);
  panel.setSection('operations');
  panel.activateSection('operations');
  pending[0].resolve(envelope(pending[0].config, {
    dry_run: true, selection_sha256: 'b'.repeat(64), plan: {},
  }));
  await preflight;
  assert.equal(panel.officialSelection.value, null);
  assert.equal(panel.officialPreview.value, null);
  assert.equal(panel.officialBusy.value, false);
});

test('confirming an old official operation after leaving and returning never submits a task', async (t) => {
  const endpoint = '/platformapi/v1/platform-module-lifecycle/official-update';
  let submissions = 0;
  const confirmation = deferredIntent();
  const { mountDeveloper } = fixture(t, async (config) => {
    submissions += 1;
    return envelope(config, { task_key: 'unexpected', status: 'queued' });
  }, true, () => confirmation.promise);
  const panel = mountDeveloper([{ method: 'POST', path: endpoint }], 'operations');
  panel.officialSelection.value = { ...selection };
  panel.officialOperation.value = 'update';
  panel.officialPreview.value = {
    dry_run: true, selection_sha256: 'b'.repeat(64), plan: {},
  };
  const pending = panel.applyOfficial();
  assert.equal(panel.officialBusy.value, true);
  panel.setSection('modules');
  panel.activateSection('modules');
  panel.setSection('operations');
  panel.activateSection('operations');
  confirmation.resolve('confirm');
  await pending;
  assert.equal(submissions, 0);
  assert.equal(panel.officialBusy.value, false);
  assert.equal(panel.packageTask.value, null);
});

test('valid preflight and unchanged confirmation still deliver one exact native task submission', async (t) => {
  const endpoint = '/platformapi/v1/platform-module-lifecycle/official-update';
  const posted = [];
  const { mountDeveloper } = fixture(t, async (config) => {
    posted.push({ url: config.url, payload: JSON.parse(config.data) });
    assert.equal(config.url, endpoint);
    return envelope(config, posted.length === 1
      ? { dry_run: true, selection_sha256: 'b'.repeat(64), plan: {} }
      : { task_key: 'job_valid_official_update', status: 'queued' });
  }, true);
  const panel = mountDeveloper([{ method: 'POST', path: endpoint }], 'official');
  await panel.previewOfficialCandidate(selection, 'update');
  assert.equal(panel.officialPreview.value.selection_sha256, 'b'.repeat(64));
  assert.equal(panel.officialBusy.value, false);
  await panel.applyOfficial();
  assert.equal(posted.length, 2);
  assert.equal(posted[0].payload.dry_run, true);
  assert.equal(posted[1].payload.dry_run, false);
  assert.equal(posted[1].payload.confirm_selection_sha256, 'b'.repeat(64));
  assert.deepEqual(
    Object.fromEntries(Object.entries(posted[1].payload).filter(([key]) =>
      ['module_key', 'version', 'sha256', 'catalog_tag', 'channel'].includes(key))),
    selection
  );
  assert.equal(panel.packageTask.value.task_key, 'job_valid_official_update');
  assert.equal(panel.officialSelection.value, null);
  assert.equal(panel.officialPreview.value, null);
});

const installedRow = (key = 'peanut.task') => ({
  module_key: key, name: key === 'peanut.task' ? '任务调度' : '业务文档',
  version: '1.0.36-rc.8', status: 'active', plan_reference_count: 1,
  dependencies: [], optional_dependencies: [], pending_actions: [],
});

test('installation list coalesces the same pending filter/page and keeps the successful row on a later 503', async (t) => {
  const endpoint = '/platformapi/v1/platform-module-lifecycle/lists';
  const calls = [];
  const { mountDeveloper } = fixture(t, (config) => {
    const deferred = deferredIntent();
    calls.push({ config, ...deferred });
    return deferred.promise;
  }, true);
  const panel = mountDeveloper([{ method: 'GET', path: endpoint }], 'installations');
  const load = panel.loadRuntime(1);
  await panel.loadRuntime(1);
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(calls.length, 1);
  calls[0].resolve(envelope(calls[0].config, { lists: [installedRow()], count: 1 }));
  await load;
  assert.equal(panel.runtimeRows.value[0].name, '任务调度');
  assert.equal(panel.runtimeLoaded.value, true);
  const refresh = panel.loadRuntime(1);
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(calls.length, 2);
  calls[1].resolve(envelope(calls[1].config, { code: 50300, msg: 'Unavailable', data: {} }));
  await refresh;
  assert.equal(panel.runtimeRows.value[0].name, '任务调度');
  assert.equal(panel.runtimeTotal.value, 1);
  assert.equal(panel.runtimeLoaded.value, true);
  assert.ok(panel.runtimeError.value);
});

test('newest page/filter result wins over a late older installation list', async (t) => {
  const endpoint = '/platformapi/v1/platform-module-lifecycle/lists';
  const calls = [];
  const { mountDeveloper } = fixture(t, (config) => {
    const deferred = deferredIntent();
    calls.push({ config, ...deferred });
    return deferred.promise;
  }, true);
  const panel = mountDeveloper([{ method: 'GET', path: endpoint }], 'installations');
  const old = panel.loadRuntime(1);
  panel.selected.value = 'peanut.document';
  const current = panel.loadRuntime(2);
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(calls.length, 2);
  calls[1].resolve(envelope(calls[1].config, {
    lists: [installedRow('peanut.document')], count: 21,
  }));
  await current;
  calls[0].resolve(envelope(calls[0].config, { lists: [installedRow()], count: 1 }));
  await old;
  assert.equal(panel.runtimeRows.value[0].module_key, 'peanut.document');
  assert.equal(panel.runtimePage.value, 2);
  assert.equal(panel.runtimeTotal.value, 21);
  assert.equal(panel.runtimeLoading.value, false);
});

test('installation result arriving after leaving section never restores old module list', async (t) => {
  const endpoint = '/platformapi/v1/platform-module-lifecycle/lists';
  const calls = [];
  const { mountDeveloper } = fixture(t, (config) => {
    const deferred = deferredIntent();
    calls.push({ config, ...deferred });
    return deferred.promise;
  }, true);
  const panel = mountDeveloper([{ method: 'GET', path: endpoint }], 'installations');
  const old = panel.loadRuntime();
  await new Promise((resolve) => setImmediate(resolve));
  panel.setSection('operations');
  panel.activateSection('operations');
  calls[0].resolve(envelope(calls[0].config, { lists: [installedRow()], count: 1 }));
  await old;
  assert.equal(panel.runtimeLoaded.value, false);
  assert.equal(panel.runtimeRows.value.length, 0);
  assert.equal(panel.runtimeLoading.value, false);
});
