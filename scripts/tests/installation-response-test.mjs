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
  const document = {
    getElementById(id) {
      if (!fields.has(id)) fields.set(id, { value: '', addEventListener() {} });
      return fields.get(id);
    },
    querySelectorAll() { return []; },
  };
  const context = vm.createContext({
    document,
    fetch(url, options) {
      calls.push({ url, options });
      // Leave page startup pending until a test provides an explicit response.
      return new Promise(() => {});
    },
  });
  vm.runInContext(wizard, context);
  return { calls, context, document };
}

test('the shipped wizard starts on the configuration route and uses registered server methods', () => {
  const { calls } = client();
  assert.equal(calls[0].url, '/installapi/v1/installation/configuration');
  const registered = new Set(Array.from(routes.matchAll(/Route::(get|post)\('(v1\/installation\/[^']+)'/g),
    ([, method, path]) => method.toUpperCase() + ' /installapi/' + path));
  const requests = Array.from(wizard.matchAll(/jsonRequest\('(\/installapi\/[^']+)'(,\s*\{\s*method: 'POST')?/g),
    ([, path, post]) => (post ? 'POST ' : 'GET ') + path);
  for (const request of requests) assert.ok(registered.has(request), request);
  assert.equal(new Set(requests).size, 7);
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
  const { context, document, calls } = client();
  assert.equal(calls[0].options.headers, undefined);
  document.getElementById('token').value = '  test-token ';
  assert.equal(vm.runInContext('headers()', context).Authorization, 'Bearer test-token');
  const diagnostic = { reason: 'INSTALL_NOT_READY' };
  context.fetch = async () => ({ ok: false, json: async () => ({ code: 40900, msg: 'pending', data: diagnostic }) });
  await assert.rejects(context.jsonRequest('/installapi/v1/installation/status'), error => error.diagnostic === diagnostic);
  context.fetch = async () => ({ ok: true, json: async () => ({ code: 20000, data: configuration }) });
  assert.equal(await context.jsonRequest('/installapi/v1/installation/configuration'), configuration);
});
