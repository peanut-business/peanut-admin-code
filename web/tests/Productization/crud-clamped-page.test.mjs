import assert from 'node:assert/strict';
import test from 'node:test';
import loadClampedPage from '../../src/hooks/loadClampedPage.ts';

test('deleting or restoring the final row of a page reloads only the last valid page', async () => {
  const calls = [];
  const result = await loadClampedPage(3, 10, new AbortController().signal, async (page) => {
    calls.push(page);
    return { items: page === 3 ? [] : [11], total: 20, page, pageSize: 10 };
  });
  assert.deepEqual(calls, [3, 2]);
  assert.equal(result.page, 2);
  assert.deepEqual(result.items, [11]);
});

test('empty collection returns to first page without a second request', async () => {
  let calls = 0;
  const result = await loadClampedPage(4, 10, new AbortController().signal, async () => {
    calls++;
    return { items: [], total: 0, page: 4 };
  });
  assert.equal(calls, 1);
  assert.equal(result.page, 1);
});

test('server already corrected the page: do not request again', async () => {
  let calls = 0;
  const result = await loadClampedPage(4, 10, new AbortController().signal, async () => {
    calls++;
    return { items: [1], total: 1, page: 1, pageSize: 10 };
  });
  assert.equal(calls, 1);
  assert.equal(result.page, 1);
});

test('aborted query does not issue a corrective request', async () => {
  const controller = new AbortController();
  let calls = 0;
  await assert.rejects(loadClampedPage(4, 10, controller.signal, async () => {
    calls++;
    controller.abort();
    return { items: [], total: 1, page: 4 };
  }), { name: 'AbortError' });
  assert.equal(calls, 1);
});
