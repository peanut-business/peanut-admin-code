import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';
import { moduleFrontendEntries } from '../../../scripts/module-frontend-entries.mjs';

const uniRoot = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const repoRoot = resolve(uniRoot, '..');
const read = (path) => readFileSync(resolve(repoRoot, path), 'utf8');

test('uniapp home provides a fallback when no module supplies the home slot', () => {
  const home = read('uniapp/src/pages/index/index.vue');
  assert.match(home, /<ModuleSlot[^>]* name="home"/);
  assert.match(home, /v-else class="home-brand"/);
});

const articleInstalled = moduleFrontendEntries(repoRoot, 'uniapp', false)
  .includes(resolve(repoRoot, 'uniapp/src/modules/peanut-article/contribution.ts'));

test('Article article-module-capability (uniapp)', {
  skip: articleInstalled ? false : 'peanut.article uniapp contribution is not installed',
}, () => {
  const routeSource = read('server/app/modules/peanut/article/route/app.php');
  const indexPage = read('uniapp/src/modules/peanut-article/components/HomeContent.vue');
  const newsPage = read('uniapp/src/modules/peanut-article/pages/news/news.vue');
  const detailPage = read('uniapp/src/modules/peanut-article/pages/news_detail/news_detail.vue');
  const newsApi = read('uniapp/src/modules/peanut-article/api/news.ts');

  for (const endpoint of [
    'api/v1/article/consumer-article/cate',
    'api/v1/article/consumer-article/lists',
    'api/v1/article/consumer-article/detail',
    'api/v1/article/consumer-article/add-collect',
    'api/v1/article/consumer-article/cancel-collect',
  ]) {
    assert.equal(
      newsApi.includes(`'${endpoint}'`),
      true,
      `UniApp Article API drifted: ${endpoint}`
    );
  }
  for (const route of [
    "Route::get('v1/article/consumer-article/mobile-index'",
    "Route::get('v1/article/consumer-article/cate'",
    "Route::get('v1/article/consumer-article/lists'",
    "Route::get('v1/article/consumer-article/detail'",
  ]) {
    assert.equal(
      routeSource.includes(route),
      true,
      `missing UniApp public Article route: ${route}`
    );
  }
  assert.equal(
    routeSource.match(
      /->middleware\(PublicTenantModuleMiddleware::class, 'peanut\.article\.public-read', 'peanut\.article'/g
    )?.length >= 7,
    true,
    'UniApp public Article routes are not Module guarded'
  );

  assert.equal(
    indexPage.includes('articles.value = []') &&
      indexPage.includes('decorate.value = null'),
    true,
    'disabled home Article data was not cleared'
  );
  assert.equal(
    newsPage.includes('categories.value = []') &&
      newsPage.includes('articles.value = []'),
    true,
    'disabled news Article data was not cleared'
  );
  assert.equal(
    detailPage.includes('article.value = null'),
    true,
    'disabled Article deep-link detail was not cleared'
  );
  assert.equal(
    indexPage.includes('/pages/news_detail/news_detail?id=${id}'),
    true,
    'UniApp Article deep-link is not explicit'
  );
});
