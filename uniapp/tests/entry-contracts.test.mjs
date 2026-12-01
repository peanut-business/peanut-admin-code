import assert from 'node:assert/strict';
import { readFileSync, readdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { moduleFrontendEntries } from '../../scripts/module-frontend-entries.mjs';

const root = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  '../..'
);
const require = createRequire(import.meta.url);
const native = createRequire(path.join(root, 'uniapp/package.json'));
const ts = require(path.join(root, 'tools/quality/node_modules/typescript'));
const sfc = native('vue/compiler-sfc');
const files = new Set();
function collect(directory) {
  for (const entry of readdirSync(path.join(root, directory), { withFileTypes: true })) {
    const file = `${directory}/${entry.name}`;
    assert.ok(!entry.isSymbolicLink(), `Source must not escape the checkout: ${file}`);
    if (entry.isDirectory()) collect(file);
    else if (entry.isFile()) files.add(file);
  }
}
collect('uniapp/src');
const read = (file) => readFileSync(path.join(root, file), 'utf8');
const pagesJson = JSON.parse(read('uniapp/src/pages.json'));
const routes = pagePaths(pagesJson);
function pagePaths(manifest) {
  return [...manifest.pages.map((page) => page.path), ...(manifest.subPackages ?? []).flatMap(
    (pack) => pack.pages.map((page) => `${pack.root}/${page.path}`)
  )];
}
const expectedRoutes = pagePaths(JSON.parse(read('uniapp/src/pages.base.json')));
const requiredModuleRoutes = {
  'peanut.article': ['pages/news/news', 'pages/news_detail/news_detail', 'pages/search/search', 'pages/collection/collection'],
  'peanut.member': ['pages/login/login', 'pages/register/register', 'pages/user/user', 'pages/user_data/user_data', 'pages/user_set/user_set',
    'pages/change_password/change_password', 'pages/bind_mobile/bind_mobile', 'pages/forget_pwd/forget_pwd', 'packages/pages/user_wallet/user_wallet'],
  'peanut.oauth': ['pages/oauth/callback', 'pages/oauth/complete'],
  'peanut.payment': ['packages/pages/recharge/recharge', 'packages/pages/recharge_record/recharge_record'],
};
const installedEntries = moduleFrontendEntries(root, 'uniapp', false);
const { loadConfigFromFile } = native('vite');
const tabbarConsumers = [];
for (const entry of installedEntries) {
  const { config } = await loadConfigFromFile({ mode: 'production', command: 'build' }, entry, path.join(root, 'uniapp'));
  const contributed = (config.pages ?? []).map((page) => page.path);
  for (const route of requiredModuleRoutes[config.moduleKey] ?? []) {
    assert.ok(contributed.includes(route), `${config.moduleKey} is missing its public page ${route}`);
  }
  expectedRoutes.push(...contributed);
  if (config.moduleKey === 'peanut.article') {
    tabbarConsumers.push('uniapp/src/modules/peanut-article/components/HomeContent.vue', 'uniapp/src/modules/peanut-article/pages/news/news.vue');
  }
  if (config.moduleKey === 'peanut.member') tabbarConsumers.push('uniapp/src/modules/peanut-member/pages/user/user.vue');
}

function exactFile(file) {
  assert.ok(files.has(file), `Missing or case-mismatched source: ${file}`);
  let directory = root;
  for (const part of file.split('/')) {
    assert.ok(
      readdirSync(directory).includes(part),
      `Incorrect path casing: ${file}`
    );
    directory = path.join(directory, part);
  }
  return file;
}

function localImport(from, specifier) {
  if (!specifier.startsWith('.') && !specifier.startsWith('@/')) return null;
  const target = path.posix.normalize(
    specifier.startsWith('@/')
      ? `uniapp/src/${specifier.slice(2)}`
      : path.posix.join(path.posix.dirname(from), specifier)
  );
  assert.ok(
    target.startsWith('uniapp/src/'),
    `Import outside native source: ${target}`
  );
  const candidates = [
    target,
    ...['.ts', '.tsx', '.vue', '.d.ts', '.js', '.json'].map(
      (ext) => target + ext
    ),
    `${target}/index.ts`,
    `${target}/index.js`,
  ];
  const found = candidates.find((file) => files.has(file));
  assert.ok(found, `Unresolved exact import: ${from} -> ${specifier}`);
  return exactFile(found);
}

function script(file) {
  if (!file.endsWith('.vue')) return read(file);
  const parsed = sfc.parse(read(file), { filename: file });
  assert.deepEqual(parsed.errors, []);
  if (read(file).startsWith('<!-- Generated Module page: ')) {
    const adapter = parsed.descriptor.script;
    assert.equal(adapter?.lang, 'ts');
    assert.match(adapter.content, /import Page from '@\/modules\/.+';\s*export default Page;/);
    return adapter.content;
  }
  assert.equal(
    parsed.descriptor.script,
    null,
    `Use the approved script setup entry: ${file}`
  );
  assert.ok(parsed.descriptor.scriptSetup, `Missing script setup: ${file}`);
  assert.equal(parsed.descriptor.scriptSetup.lang, 'ts');
  return parsed.descriptor.scriptSetup.content;
}

function moduleSpecifiers(source) {
  const tree = ts.createSourceFile(
    'source.ts',
    source,
    ts.ScriptTarget.Latest,
    true
  );
  const result = [];
  function visit(node) {
    if (
      (ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) &&
      node.moduleSpecifier
    ) {
      assert.ok(ts.isStringLiteral(node.moduleSpecifier));
      result.push(node.moduleSpecifier.text);
    }
    if (
      ts.isCallExpression(node) &&
      node.expression.kind === ts.SyntaxKind.ImportKeyword
    ) {
      assert.ok(
        node.arguments.length === 1 && ts.isStringLiteral(node.arguments[0]),
        'Dynamic imports need an explicit reviewed registration'
      );
      result.push(node.arguments[0].text);
    }
    ts.forEachChild(node, visit);
  }
  visit(tree);
  return result;
}

test('native pages and subpackage URLs remain unchanged, unique and case-exact', () => {
  for (const route of ['pages/index/index', 'pages/customer_service/customer_service', 'pages/as_us/as_us', 'pages/agreement/agreement']) {
    assert.ok(routes.includes(route), `Missing host page: ${route}`);
  }
  assert.deepEqual([...routes].sort(), [...expectedRoutes].sort());
  assert.equal(new Set(routes).size, routes.length);
  for (const route of routes) exactFile(`uniapp/src/${route}.vue`);
  const registered = new Set(routes.map((route) => `uniapp/src/${route}.vue`));
  const sourcePages = [...files].filter((file) =>
    /^uniapp\/src\/(?:packages\/)?pages\/.*\.vue$/.test(file)
  );
  assert.equal(sourcePages.length, registered.size);
  for (const file of sourcePages)
    assert.ok(registered.has(file), `Unregistered native page: ${file}`);
});

test('framework entries, ordinary files and display components retain distinct naming roles', () => {
  for (const file of [
    'uniapp/src/App.vue',
    'uniapp/src/main.ts',
    'uniapp/src/pages.json',
    'uniapp/src/manifest.json',
  ])
    exactFile(file);
  for (const file of files) {
    if (file.endsWith('.ts')) {
      const name = path.posix.basename(file).replace(/(?:\.d)?\.ts$/, '');
      assert.match(
        name,
        /^(?:[a-z][a-z0-9]*(?:-[a-z0-9]+)*|use[A-Z][A-Za-z0-9]*)$/,
        file
      );
    }
    if (file.startsWith('uniapp/src/components/') && file.endsWith('.vue')) {
      const name = path.posix.basename(file, '.vue');
      assert.match(name, /^[A-Z][A-Za-z0-9]*[A-Z][A-Za-z0-9]*$/, file);
    }
  }
  // This application uses explicit imports; no speculative easycom remapping is introduced.
  assert.equal(pagesJson.easycom?.custom, undefined);
});

test('source checkout tracks all native TypeScript and Vue inputs', {
  skip: existsSync(path.join(root, '.git')) ? false : 'source archive has no Git index',
}, () => {
  const tracked = execFileSync('git', ['ls-files', '-z', 'uniapp/src'], { cwd: root, encoding: 'utf8' }).split('\0');
  const sources = (entries) => [...entries].filter((file) => /\.(?:ts|tsx|vue)$/.test(file)).sort();
  assert.deepEqual(sources(files), sources(tracked));
});

test('all native TypeScript and Vue imports resolve through exact source paths', (t) => {
  const sources = [...files].filter((file) => /\.(?:ts|tsx|vue)$/.test(file));
  for (const required of [
    'uniapp/src/App.vue',
    'uniapp/src/main.ts',
    'uniapp/src/store/user.ts',
    'uniapp/src/utils/request.ts',
  ]) {
    assert.ok(
      sources.includes(required),
      `Missing native consumer: ${required}`
    );
  }
  let imports = 0;
  for (const file of sources) {
    const source = script(file);
    for (const specifier of moduleSpecifiers(source))
      if (localImport(file, specifier)) imports++;
  }
  assert.ok(imports > 0, 'An empty import scope is not a pass');
  t.diagnostic(
    `${sources.length} native source files; ${imports} exact local imports; ${routes.length} registered pages`
  );
});

test('PascalCase tabbar consumers use the real component rather than easycom assumptions', () => {
  const component = exactFile('uniapp/src/components/DecorationTabbar.vue');
  for (const file of tabbarConsumers) {
    const parsed = sfc.parse(read(file), { filename: file });
    assert.match(parsed.descriptor.template.content, /<DecorationTabbar\s*\/>/);
    assert.ok(
      moduleSpecifiers(script(file)).includes(
        '@/components/DecorationTabbar.vue'
      )
    );
    assert.equal(
      localImport(file, '@/components/DecorationTabbar.vue'),
      component
    );
  }
});

for (const specifier of [
  '@/components/decorationTabbar.vue',
  '@/api/News',
  '@/../packages/pages/404/404.vue',
  './missing-module',
]) {
  test(`the path guard rejects ${specifier}`, () => {
    assert.throws(
      () => localImport('uniapp/src/pages/news/news.vue', specifier),
      /case|Unresolved|outside/i
    );
  });
}

test('dynamic imports are inspected and unregistered expression imports fail explicitly', () => {
  assert.deepEqual(
    moduleSpecifiers("const page = () => import('@/pages/news/news.vue');"),
    ['@/pages/news/news.vue']
  );
  assert.throws(
    () => moduleSpecifiers('const page = (path: string) => import(path);'),
    /explicit reviewed registration/
  );
});
