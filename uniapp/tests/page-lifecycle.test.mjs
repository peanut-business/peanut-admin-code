import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import test from 'node:test';
import { moduleFrontendEntries } from '../../scripts/module-frontend-entries.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const require = createRequire(import.meta.url);
const native = createRequire(resolve(root, 'uniapp/package.json'));
const ts = require(resolve(root, 'tools/quality/node_modules/typescript'));
const vue = native('vue');
const pinia = native('pinia');
const sfc = native('vue/compiler-sfc');
const read = (path) => readFileSync(resolve(root, path), 'utf8');
const deferred = () => {
  let resolve;
  let reject;
  const promise = new Promise((yes, no) => {
    resolve = yes;
    reject = no;
  });
  return { promise, resolve, reject };
};
const pageData = (name) => ({ id: 1, type: 1, name, data: [], meta: [] });
const homeData = (name) => ({ article: [], decorate: pageData(name) });

const installedEntries = moduleFrontendEntries(root, 'uniapp', false);
const pageFixtures = {
  index: { owner: 'peanut-article', source: 'components/HomeContent.vue' },
  user: { owner: 'peanut-member', source: 'pages/user/user.vue' },
};
const sourcePath = (kind) =>
  `uniapp/src/modules/${pageFixtures[kind].owner}/${pageFixtures[kind].source}`;
const installed = (owner) => installedEntries.includes(
  resolve(root, 'uniapp/src/modules', owner, 'contribution.ts')
);
function pageTest(kind, name, body) {
  const owner = pageFixtures[kind].owner;
  test(name, { skip: installed(owner) ? false : `${owner} UniApp contribution is not installed` }, body);
}

test('host home renders its registered home slot and brand fallback', () => {
  const { descriptor, errors } = sfc.parse(read('uniapp/src/pages/index/index.vue'));
  assert.deepEqual(errors, []);
  assert.match(descriptor.template.content, /<ModuleSlot v-if="hasModuleSlot\('home'\)" name="home"/);
  assert.match(descriptor.template.content, /<view v-else class="home-brand">\s*<text>\{\{ name \}\}/);
  assert.match(descriptor.scriptSetup.content, /resolveBrandName\(appStore\.config\?\.website\)/);
});

function harness(kind, overrides = {}) {
  const hooks = { show: [], hide: [], unload: [] };
  const navigation = [];
  const metadata = [];
  const warnings = [];
  const environment = {
    uni: {
      getStorageSync: () => '',
      setStorageSync() {},
      removeStorageSync() {},
      navigateTo: ({ url }) => navigation.push(url),
      setNavigationBarTitle: (value) => metadata.push(value),
    },
    console: {
      error: (...args) => warnings.push(args),
      warn: (...args) => warnings.push(args),
    },
  };
  function execute(source, bindings) {
    const exports = {};
    const output = ts.transpileModule(source, {
      compilerOptions: {
        target: ts.ScriptTarget.ES2022,
        module: ts.ModuleKind.CommonJS,
      },
    }).outputText;
    vm.runInNewContext(output, {
      ...environment,
      exports,
      Error,
      require(name) {
        assert.ok(
          Object.hasOwn(bindings, name),
          `Unexpected dependency: ${name}`
        );
        return bindings[name];
      },
    });
    return exports;
  }
  pinia.setActivePinia(pinia.createPinia());
  const user = execute(read('uniapp/src/store/user.ts'), { vue, pinia });
  const moduleBindings = {
    moduleAvailable: (key) => installed(key.replace('.', '-')),
    pageAvailable: (url) => JSON.parse(read('uniapp/src/pages.json')).pages.some(
      ({ path }) => '/' + path === url.split('?')[0]
    ),
  };
  const decoration = execute(read('uniapp/src/utils/decoration.ts'), {
    '@/module-contributions': moduleBindings,
    '@/utils/request': {
      http: { get: () => Promise.resolve(pageData('profile')) },
    },
  });
  const api = {
    getConfig: async () => ({ theme: null }),
    getIndexData: async () => homeData('home'),
    ...overrides,
  };
  const app = execute(read('uniapp/src/store/app.ts'), {
    vue,
    pinia,
    '@/api/index': api,
    '@/utils/decoration': decoration,
  });
  const userStore = user.useUserStore();
  userStore.login({ token: 'session-a', id: 1, nickname: 'account-a' });
  const path = sourcePath(kind);
  const { descriptor, errors } = sfc.parse(read(path), { filename: path });
  assert.deepEqual(errors, []);
  assert.equal(descriptor.scriptSetup.lang, 'ts');
  const names =
    kind === 'index'
      ? 'load: loadHome, data: decorate, articles, navigate: goNews'
      : 'load: loadProfile, data: decorate, navigate: goWallet';
  const source =
    descriptor.scriptSetup.content +
    `\nexport const observed = { ${names}, loading: typeof loading === 'undefined' ? null : loading, error: typeof error === 'undefined' ? null : error };`;
  const scope = vue.effectScope();
  const page = scope.run(() =>
    execute(source, {
      vue,
      '@dcloudio/uni-app': {
        onShow: (fn) => hooks.show.push(fn),
        onHide: (fn) => hooks.hide.push(fn),
        onUnload: (fn) => hooks.unload.push(fn),
      },
      '../api/index': api,
      '@/module-contributions': moduleBindings,
      '@/modules/peanut-member/api/user': {
        getUserCenter:
          overrides.getUserCenter ??
          (async () => ({ id: 1, nickname: 'current' })),
      },
      '@/store/user': user,
      '@/store/app': app,
      '@/components/DecorationTabbar.vue': {},
      '@/utils/decoration': {
        ...decoration,
        getMobileDecoration:
          overrides.getMobileDecoration ?? decoration.getMobileDecoration,
      },
    })
  ).observed;
  return {
    page,
    hooks,
    userStore,
    metadata,
    navigation,
    warnings,
    stop: () => scope.stop(),
  };
}

for (const event of ['hide', 'unload', 'scope']) {
  pageTest('index', `home ignores completion after ${event}`, async () => {
    const pending = deferred();
    const started = deferred();
    const h = harness('index', {
      getIndexData: () => {
        started.resolve();
        return pending.promise;
      },
    });
    try {
      const work = h.page.load();
      await started.promise;
      if (event === 'scope') h.stop();
      else h.hooks[event].forEach((fn) => fn());
      pending.resolve(homeData('late'));
      await work;
      assert.equal(h.page.data.value, null);
      assert.equal(h.page.loading?.value, false);
    } finally {
      h.stop();
    }
  });
}

pageTest('index', 'home keeps the newest response and ignores an older failure', async () => {
  const old = deferred();
  const fresh = deferred();
  let calls = 0;
  const firstStarted = deferred();
  const secondStarted = deferred();
  const h = harness('index', {
    getIndexData: () => {
      if (++calls === 1) {
        firstStarted.resolve();
        return old.promise;
      }
      secondStarted.resolve();
      return fresh.promise;
    },
  });
  try {
    const first = h.page.load();
    await firstStarted.promise;
    const second = h.page.load();
    await secondStarted.promise;
    fresh.resolve(homeData('new'));
    await second;
    old.reject(new Error('late upstream failure'));
    await first;
    assert.equal(h.page.data.value.name, 'new');
    assert.equal(h.page.error?.value, '');
    assert.equal(h.page.loading?.value, false);
  } finally {
    h.stop();
  }
});

pageTest('index', 'home does not start its data request after hiding during config loading', async () => {
  const config = deferred();
  let calls = 0;
  const h = harness('index', {
    getConfig: () => config.promise,
    getIndexData: async () => {
      calls++;
      return homeData('late');
    },
  });
  try {
    const work = h.page.load();
    h.hooks.hide.forEach((fn) => fn());
    config.resolve({ theme: null });
    await work;
    assert.equal(calls, 0);
  } finally {
    h.stop();
  }
});

pageTest('index', 'home exposes failure separately and clears it on a successful retry', async () => {
  let calls = 0;
  const h = harness('index', {
    getIndexData: async () => {
      if (++calls === 1) throw new Error('private detail');
      return homeData('retry');
    },
  });
  try {
    await h.page.load();
    assert.equal(typeof h.page.error?.value, 'string');
    assert.ok(h.page.error.value.length > 0);
    assert.doesNotMatch(h.page.error.value, /private detail/);
    await h.page.load();
    assert.equal(h.page.error.value, '');
    assert.equal(h.page.data.value.name, 'retry');
  } finally {
    h.stop();
  }
});

for (const change of ['logout', 'replacement', 'same-token-relogin']) {
  pageTest('user', `profile rejects old account data after ${change}`, async () => {
    const center = deferred();
    const h = harness('user', { getUserCenter: () => center.promise });
    try {
      const work = h.page.load();
      h.userStore.logout();
      if (change !== 'logout')
        h.userStore.login({
          token: change === 'replacement' ? 'session-b' : 'session-a',
          id: 2,
          nickname: 'account-b',
        });
      center.resolve({ id: 1, nickname: 'stale-account-a' });
      await work;
      assert.notEqual(h.userStore.userInfo.nickname, 'stale-account-a');
      assert.equal(h.page.loading?.value, false);
    } finally {
      h.stop();
    }
  });
}

for (const event of ['hide', 'unload', 'scope']) {
  pageTest('user', `profile rejects pending store and metadata writes after ${event}`, async () => {
    const center = deferred();
    const h = harness('user', { getUserCenter: () => center.promise });
    try {
      const work = h.page.load();
      if (event === 'scope') h.stop();
      else h.hooks[event].forEach((fn) => fn());
      center.resolve({ id: 1, nickname: 'late' });
      await work;
      assert.equal(h.userStore.userInfo.nickname, 'account-a');
      assert.equal(h.page.data.value, null);
    } finally {
      h.stop();
    }
  });
}

pageTest('user', 'profile can load again on a later native show and keeps registered navigation', async () => {
  const h = harness('user');
  try {
    await h.hooks.show[0]();
    h.hooks.hide.forEach((fn) => fn());
    await h.hooks.show[0]();
    assert.equal(h.userStore.userInfo.nickname, 'current');
    h.page.navigate();
    assert.equal(h.navigation[0], '/packages/pages/user_wallet/user_wallet');
  } finally {
    h.stop();
  }
});

for (const kind of ['index', 'user']) {
  pageTest(kind, `${kind} template renders load/error/retry rather than only a success branch`, () => {
    const { descriptor } = sfc.parse(
      read(sourcePath(kind))
    );
    const template = descriptor.template.content;
    assert.match(template, /v-if="loading"/);
    assert.match(template, /v-else-if="error"/);
    assert.match(template, /role="alert"/);
    assert.match(
      template,
      kind === 'index' ? /@click="loadHome"/ : /@click="loadProfile"/
    );
  });
}
