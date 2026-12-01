import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { resolve } from 'node:path';
import vm from 'node:vm';
import test from 'node:test';
import { moduleFrontendEntries } from '../../scripts/module-frontend-entries.mjs';
const root = resolve(import.meta.dirname, '../..');
const require = createRequire(import.meta.url);
const native = createRequire(resolve(root, 'uniapp/package.json'));
const ts = require(resolve(root, 'tools/quality/node_modules/typescript'));
const vue = native('vue');
const pinia = native('pinia');
const sfc = native('vue/compiler-sfc');
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const memberRoot = 'uniapp/src/modules/peanut-member';
const memberInstalled = moduleFrontendEntries(root, 'uniapp', false)
  .includes(resolve(root, memberRoot, 'contribution.ts'));

function sessionFixture() {
  const navigation = [];
  const uni = {
    getStorageSync: () => '',
    setStorageSync() {},
    removeStorageSync() {},
    showModal: ({ success }) => success({ confirm: true }),
    reLaunch: ({ url }) => navigation.push(url),
  };
  function execute(source, bindings) {
    const exports = {};
    const output = ts.transpileModule(source, {
      compilerOptions: {
        module: ts.ModuleKind.CommonJS,
        target: ts.ScriptTarget.ES2022,
      },
    }).outputText;
    vm.runInNewContext(output, {
      uni,
      exports,
      require: (name) => {
        assert.ok(Object.hasOwn(bindings, name), name);
        return bindings[name];
      },
    });
    return exports;
  }
  pinia.setActivePinia(pinia.createPinia());
  const user = execute(read('uniapp/src/store/user.ts'), { vue, pinia });
  const store = user.useUserStore();
  return { execute, user, store, navigation };
}

for (const token of ['different-token', 'same-token']) {
  test(`UniApp relogin with ${token} advances session identity`, () => {
    const { store } = sessionFixture();
    store.login({ token: 'same-token', id: 1 });
    const generation = store.sessionGeneration;
    store.login({ token, id: 2 });
    assert.ok(store.sessionGeneration > generation);
    if (token !== 'same-token') assert.equal(store.clearIfToken('same-token'), false);
    assert.equal(store.token, token);
    assert.equal(store.userInfo.id, 2);
  });

  test(`explicit Member logout preserves ${token} relogin while remote logout is pending`, {
    skip: memberInstalled ? false : 'peanut.member UniApp contribution is not installed',
  }, async () => {
    let complete;
    let started;
    const beginning = new Promise((done) => { started = done; });
    const remote = new Promise((done) => { complete = done; });
    const { execute, user, store, navigation } = sessionFixture();
    store.login({ token: 'same-token', id: 1 });
    const { descriptor } = sfc.parse(
      read(`${memberRoot}/pages/user_set/user_set.vue`)
    );
    assert.match(descriptor.template.content, /@click="handleLogout"/);
    const pageSession = execute(read(`${memberRoot}/page-session.ts`), {
      '@/store/user': user,
      '@dcloudio/uni-app': { onShow() {} },
    });
    const page = execute(
      descriptor.scriptSetup.content + '\nexport { handleLogout };',
      {
        '@/modules/peanut-member/page-session': pageSession,
        '@/modules/peanut-member/api/account': {
          logout: () => {
            started();
            return remote;
          },
        },
      }
    );
    const work = page.handleLogout();
    await beginning;
    store.login({ token, id: 2 });
    complete();
    await work;
    assert.equal(store.token, token);
    assert.equal(store.userInfo.id, 2);
    assert.deepEqual(navigation, []);
  });
}
