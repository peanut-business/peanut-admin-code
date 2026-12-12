import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdtemp, copyFile, writeFile, rm } from 'node:fs/promises';
import { request } from 'node:http';
import { createServer as createNetServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';
import { createServer, loadConfigFromFile } from 'vite';
import { developmentApiProxy } from '../../../scripts/development-https-proxy.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const temporary = await mkdtemp(join(tmpdir(), 'peanut-development-https-'));
const proof = randomBytes(32).toString('hex');
const header = 'x-peanut-dev-https-proof';
const host = 'tenant-a.mt.dev.peanut.test';
const savedEnvironment = new Map();
let php;
let phpExited;
let vite;

function setEnvironment(values) {
  for (const [key, value] of Object.entries(values)) {
    if (!savedEnvironment.has(key)) savedEnvironment.set(key, process.env[key]);
    process.env[key] = value;
  }
}

async function freePort() {
  const server = createNetServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const { port } = server.address();
  await new Promise((resolveClose, reject) => server.close(error => error ? reject(error) : resolveClose()));
  return port;
}

function get(port, path, headers = {}) {
  return new Promise((resolveRequest, reject) => {
    const req = request({ host: '127.0.0.1', port, path, headers: { Host: host, ...headers } }, res => {
      let body = '';
      res.setEncoding('utf8');
      res.on('data', chunk => { body += chunk; });
      res.on('end', () => {
        try {
          assert.equal(res.statusCode, 200, 'fixture must reach the native PHP policy');
          resolveRequest(JSON.parse(body));
        } catch (error) { reject(error); }
      });
    });
    req.on('error', reject);
    req.setTimeout(3000, () => req.destroy(new Error('fixture request timed out')));
    req.end();
  });
}

function expectResult(result, expected, label) {
  // The fixture reports booleans only, never the proof itself.
  assert.deepEqual(result, { enabled: expected, proofReceived: expected }, label);
}

try {
  await copyFile(join(root, 'server/config/peanut.php'), join(temporary, 'peanut.php'));
  await writeFile(join(temporary, 'router.php'), `<?php
function env(string $name, mixed $default = null): mixed {
    $value = getenv($name);
    return $value === false ? $default : $value;
}
$config = require __DIR__ . '/peanut.php';
header('Content-Type: application/json');
echo json_encode([
    'enabled' => $config['development_admin_session'] === ['refresh_seconds' => 86400, 'renewal_grace_seconds' => 86400, 'idle_seconds' => 172800],
    'proofReceived' => isset($_SERVER['HTTP_X_PEANUT_DEV_HTTPS_PROOF']),
], JSON_THROW_ON_ERROR);
`);
  const port = await freePort();
  php = spawn(process.env.PEANUT_TEST_PHP || 'php', ['-S', '127.0.0.1:' + port, join(temporary, 'router.php')], {
    cwd: temporary,
    env: { PATH: process.env.PATH, APP_ENV: 'development', PEANUT_DEV_ADMIN_LONG_SESSION: 'enabled', PEANUT_DEV_HTTPS_PROXY_PROOF: proof },
    stdio: 'ignore',
  });
  phpExited = new Promise(resolveExit => {
    php.once('exit', resolveExit);
    php.once('error', resolveExit);
  });
  let ready = false;
  for (let attempt = 0; attempt < 60 && !ready; attempt++) {
    try { expectResult(await get(port, '/'), false, 'default denial'); ready = true; }
    catch (error) {
      if (attempt === 59 || php.exitCode !== null) throw error;
      await delay(50);
    }
  }

  const forged = { 'X-Forwarded-Proto': 'https', 'Peanut-Verified-Forwarded-Https': '1' };
  expectResult(await get(port, '/', forged), false, 'direct PHP header forgery');
  assert.equal((await get(port, '/', { ...forged, [header]: '0'.repeat(64) })).enabled, false);

  setEnvironment({
    VITE_API_PROXY_TARGET: 'http://127.0.0.1:' + port,
    VITE_DEPLOYMENT_MODE: 'multi-tenant',
    VITE_COLLABORATION_PROXY_TARGET: '',
    PEANUT_DEV_HTTPS_PROXY_PROOF: proof,
  });
  for (const client of ['web', 'platform']) {
    const clientRoot = join(root, client);
    const configPath = join(clientRoot, 'vite.config.ts');
    const loaded = await loadConfigFromFile({ command: 'serve', mode: 'development' }, configPath, clientRoot, 'silent', undefined, 'runner');
    assert.ok(loaded);
    const proxy = loaded.config.server.proxy;
    const path = client === 'web' ? '/adminapi/v1/fixture' : '/platformapi/v1/fixture';
    assert.ok(Object.values(proxy).every(option => typeof option.bypass === 'function' && option.changeOrigin === false));
    const fixturePort = await freePort();
    vite = await createServer({
      root: temporary, configFile: false, logLevel: 'silent', appType: 'custom',
      optimizeDeps: { noDiscovery: true, include: [] },
      server: { host: '127.0.0.1', port: fixturePort, strictPort: true, watch: null, ws: false, allowedHosts: [host], proxy },
    });
    await vite.listen(fixturePort);
    const vitePort = vite.httpServer.address().port;
    expectResult(await get(vitePort, path, forged), false, client + ': bare forwarded HTTPS');
    expectResult(await get(vitePort, path, { ...forged, [header]: '0'.repeat(64) }), false, client + ': wrong proof');
    expectResult(await get(vitePort, path, { ...forged, [header]: proof + ', ' + proof }), false, client + ': duplicate proof');
    expectResult(await get(vitePort, path, { ...forged, 'X-Forwarded-Proto': 'http', [header]: proof }), false, client + ': plaintext scheme');
    expectResult(await get(vitePort, path, { ...forged, 'X-Forwarded-Proto': 'https,http', [header]: proof }), false, client + ': mixed scheme');
    expectResult(await get(vitePort, path, { ...forged, [header]: proof }), true, client + ': verified ingress');
    await vite.close();
    vite = undefined;

    for (const configEnv of [{ command: 'serve', mode: 'development', isPreview: true }, { command: 'build', mode: 'multi-tenant' }]) {
      const inactive = await loadConfigFromFile(configEnv, configPath, clientRoot, 'silent', undefined, 'runner');
      for (const option of Object.values(inactive.config.server.proxy)) {
        const synthetic = { headers: { 'x-forwarded-proto': 'https', [header]: proof }, socket: { encrypted: true } };
        option.bypass(synthetic);
        assert.equal(header in synthetic.headers, false, client + ': inactive proxy must not send proof');
      }
    }
    console.log(client + ': 6 real Vite-to-PHP requests and inactive-proxy boundary PASS');
  }
  for (const target of ['http://192.0.2.10:80', 'ws://127.0.0.1:80']) {
    const synthetic = { headers: { 'x-forwarded-proto': 'https', [header]: proof }, socket: { encrypted: true } };
    developmentApiProxy(target, proof).bypass(synthetic);
    assert.equal(header in synthetic.headers, false, 'non-HTTP-loopback upstream must not receive proof');
  }
  const unconfigured = { headers: { 'x-forwarded-proto': 'https', [header]: proof }, socket: { encrypted: true } };
  developmentApiProxy('http://127.0.0.1:80').bypass(unconfigured);
  assert.equal(header in unconfigured.headers, false, 'missing proof defaults to denial');
  console.log('DEVELOPMENT-HTTPS-PROXY PASS');
} finally {
  if (vite) await vite.close();
  if (php && php.exitCode === null) { php.kill(); await phpExited; }
  for (const [key, value] of savedEnvironment) {
    if (value === undefined) delete process.env[key]; else process.env[key] = value;
  }
  await rm(temporary, { recursive: true, force: true });
}
