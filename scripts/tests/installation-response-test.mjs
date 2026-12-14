import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const root = new URL('../../', import.meta.url);
const html = readFileSync(new URL('server/public/install/index.html', root), 'utf8');
const routes = readFileSync(new URL('server/route/app.php', root), 'utf8');
const wizard = html.match(/<script>([\s\S]+?)<\/script>/)[1];
const configuration = {
  code: 'INSTALL_UNCONFIGURED',
  state: 'unconfigured',
  configured: false,
  application: { edition: 'multi-tenant', name: 'Test' },
};

function client() {
  const fields = new Map();
  const calls = [];
  function element() {
    return {
      value: '', children: [], options: [{}, {}], events: {}, focus() {},
      addEventListener(name, callback) { this.events[name] = callback; },
      append(...items) { this.children.push(...items); },
      replaceChildren() { this.children = []; },
      querySelectorAll() { return []; },
      setCustomValidity(message) { this.validationMessage = message; },
      reportValidity() { return !this.validationMessage; },
      get childElementCount() { return this.children.length; },
    };
  }
  const document = {
    createElement: element,
    getElementById(id) {
      if (!fields.has(id)) fields.set(id, element());
      return fields.get(id);
    },
    querySelectorAll() { return []; },
  };
  const context = vm.createContext({
    document,
    Option: class {},
    fetch(url, options) {
      calls.push({ url, options });
      return Promise.resolve({ ok: true, json: async () => ({ code: 20000, data: configuration }) });
    },
  });
  vm.runInContext(wizard, context);
  return { calls, context, document };
}

test('the shipped wizard loads configuration on step entry and uses registered server methods', () => {
  const { calls } = client();
  assert.equal(calls.length, 0);
  const registered = new Set(Array.from(routes.matchAll(/Route::(get|post)\('(v1\/installation\/[^']+)'/g),
    ([, method, path]) => method.toUpperCase() + ' /installapi/' + path));
  const requests = Array.from(wizard.matchAll(/jsonRequest\('(\/installapi\/[^']+)'(,\s*\{\s*method: 'POST')?/g),
    ([, path, post]) => (post ? 'POST ' : 'GET ') + path);
  for (const request of requests) assert.ok(registered.has(request), request);
  assert.equal(new Set(requests).size, 7);
});

test('configuration step offers a form for fresh instances and uses existing local connections', async () => {
  const { context, document, calls } = client();
  const field = (id) => document.getElementById(id);
  await context.configurationStep();
  assert.equal(calls[0].url, '/installapi/v1/installation/configuration');
  assert.equal(calls[0].options.headers, undefined);
  assert.equal(field('configurationForm').hidden, false);
  assert.equal(field('configure').disabled, false);
  assert.equal(field('database').hidden, true);
  context.fetch = async () => ({ ok: true, json: async () => ({
    code: 20000, data: { ...configuration, state: 'configured', configured: true,
      code: 'INSTALL_CONFIGURATION_LOCAL_READY',
      database: { host: 'local-mysql', port: '3306', database: 'example' } },
  }) });
  await context.configurationStep();
  assert.equal(field('configurationForm').hidden, true);
  assert.equal(field('database').disabled, false);
  assert.equal(field('configuredDetail').textContent, 'local-mysql:3306 / example');
});

test('configuration rejects malformed state, identity and environment data', () => {
  const { context } = client();
  assert.equal(context.configurationResponse(configuration), configuration);
  for (const value of [null, [], { ...configuration, state: 'other' },
    { ...configuration, configured: 1 }, { ...configuration, application: [] },
    { ...configuration, app_environments: ['other'] }]) {
    assert.throws(() => context.configurationResponse(value));
  }
});

test('requests preserve server errors and send the setup token only in the write headers', async () => {
  const { context, document } = client();
  document.getElementById('token').value = '  test-token ';
  assert.equal(vm.runInContext('headers()', context).Authorization, 'Bearer test-token');
  const diagnostic = { reason: 'INSTALL_NOT_READY' };
  context.fetch = async () => ({ ok: false, json: async () => ({ code: 40900, msg: 'pending', data: diagnostic }) });
  await assert.rejects(context.jsonRequest('/installapi/v1/installation/status'), error => error.diagnostic === diagnostic);
  context.fetch = async () => ({ ok: true, json: async () => ({ code: 20000, data: configuration }) });
  assert.equal(await context.jsonRequest('/installapi/v1/installation/configuration'), configuration);
});

test('resume locks the original selection, requires the setup token and never reposts credentials', async () => {
  const { context, document, calls } = client();
  const field = (id) => document.getElementById(id);
  vm.runInContext(`
    databaseReady = true;
    multiTenant = true;
    installation = {
      code: 'INSTALL_RESUME_READY', resume_stage: 'health',
      official_module_selection: ['peanut.identity', 'peanut.task'],
      official_modules: [
        {key: 'peanut.identity', required: true},
        {key: 'peanut.task', default: false},
        {key: 'peanut.ops', default: true},
      ],
    };
    modules();
  `, context);
  const choices = field('moduleOptions').children.map((label) => label.children[0]);
  assert.deepEqual(choices.map(({ checked, disabled }) => [checked, disabled]),
    [[true, true], [true, true], [false, true]]);
  field('adminPassword').value = 'discard-this-fixture';
  await field('executionNext').events.click();
  assert.equal(field('adminAccount').hidden, true);
  assert.equal(field('platformAccount').hidden, true);
  assert.equal(field('adminPassword').value, '');
  assert.match(field('executionIntro').textContent, /检查安装结果/);
  assert.equal(field('install').disabled, false);
  const submit = () => field('executionForm').events.submit({ preventDefault() {} });
  await submit();
  assert.equal(calls.length, 0);
  field('token').value = 'fixture-setup';
  context.fetch = async (url, options) => {
    calls.push({ url, options });
    return { ok: true, json: async () => ({ code: 20000, data: { state: 'installed' } }) };
  };
  await submit();
  assert.equal(calls.length, 1);
  assert.equal(calls[0].url, '/installapi/v1/installation/execute');
  assert.equal(calls[0].options.headers.Authorization, 'Bearer fixture-setup');
  assert.deepEqual(JSON.parse(calls[0].options.body), { official_modules: ['peanut.identity', 'peanut.task'] });
  assert.equal(field('completePanel').hidden, false);
  assert.equal(field('token').value, '');
});

test('a resume selection without matching loaded sources cannot advance', () => {
  const { context, calls } = client();
  assert.throws(() => vm.runInContext(`
    databaseReady = true;
    installation = {
      code: 'INSTALL_RESUME_READY', official_module_selection: ['peanut.identity'], official_modules: [],
    };
    modules();
  `, context), /原模块选择/);
  assert.equal(vm.runInContext('databaseReady', context), false);
  assert.equal(calls.length, 0);
});
