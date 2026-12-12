import assert from 'node:assert/strict';
import { test } from 'node:test';
import { resolve } from 'node:path';
import { runnerImport } from 'vite';
import { createMemoryHistory, createRouter } from 'vue-router';

const { module: { loginDestination } } = await runnerImport(
  resolve(import.meta.dirname, '../../src/router/login-destination.ts'),
  { configFile: false }
);
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/login', name: 'login', component: {} },
    { path: '/dashboard', name: 'Workplace', component: {}, meta: { requiresAuth: true } },
    { path: '/list', name: 'list', component: {}, meta: { requiresAuth: true } },
    { path: '/redirect', name: 'Redirect', component: {}, meta: { requiresAuth: true } },
  ],
});

test('login retains deep link query, repeated filters and anchor', () => {
  const fullPath = '/list?q=a%2Bb&filter=a&filter=b#record';
  const target = loginDestination(router, fullPath);
  assert.equal(target.replace, true);
  assert.equal(router.resolve(target).fullPath, fullPath);
});

test('login ignores external, public or redirect-only paths and checks the fallback', () => {
  for (const path of ['https://example.org', '//example.org', '/\\example.org', '/login', '/redirect', ['bad']]) {
    assert.equal(router.resolve(loginDestination(router, path)).name, 'Workplace');
    assert.equal(router.resolve(loginDestination(router, path, '/list?p=2#row')).fullPath, '/list?p=2#row');
  }
});
