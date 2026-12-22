import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { compileTemplate, parse } from 'vue/compiler-sfc';

for (const [name, expected] of [
  ['DeveloperCenterPage.vue', ['moduleLabel(row.key)', 'moduleLabel(row.module_key, row.name)']],
  ['PlanMenuEntitlementsDialog.vue', ['menu.name', 'menu.module_key', 'menu.key']],
]) {
  test(name + ' compiles real Module name and key display slots', () => {
    const filename = fileURLToPath(new URL('../src/components/' + name, import.meta.url));
    const source = readFileSync(filename, 'utf8');
    const { descriptor, errors: parseErrors } = parse(source, { filename });
    assert.deepEqual(parseErrors, [], 'Vue SFC parser must accept the author source');
    assert.ok(descriptor.template, 'Module list needs a real Vue template');
    const compiled = compileTemplate({
      source: descriptor.template.content,
      filename,
      id: 'platform-module-name-' + name,
    });
    assert.deepEqual(compiled.errors, [], 'Vue template compiler must accept named slots');
    for (const pattern of expected) assert.ok(source.includes(pattern), pattern);
  });
}

test('platform plan configuration submits selected menu identities', () => {
  const filename = fileURLToPath(new URL('../src/components/PlanMenuEntitlementsDialog.vue', import.meta.url));
  const source = readFileSync(filename, 'utf8');
  assert.match(source, /node-key="id"/);
  assert.match(source, /menu_ids: \[\.\.\.selected\.value\]/);
  assert.doesNotMatch(source, /module_keys/);
});

test('developer navigation declares five independently guarded routes and a legacy redirect', () => {
  const app = readFileSync(fileURLToPath(new URL('../src/App.vue', import.meta.url)), 'utf8');
  const source = readFileSync(fileURLToPath(new URL('../src/core/platform-shell-definitions.ts', import.meta.url)), 'utf8');
  for (const section of ['modules', 'installations', 'official', 'operations', 'diagnostics']) {
    assert.match(source, new RegExp("view: 'developer/" + section + "'"));
    assert.ok(app.includes("developer/" + section) || app.includes("platformDeveloperPages." + section + ".view") || (section === "modules" && app.includes("platformDeveloperPage.view")));
  }
  assert.match(app, /redirectLegacyDeveloper\(name: string\)/);
  assert.match(app, /authorizedDeveloperEntrance\(\)/);
  assert.match(app, /window\.history\.replaceState/);
  const navigation = app.slice(app.indexOf('async function selectNavigation('), app.indexOf('function navigateFromLocation('));
  assert.match(navigation, /if \(!canView\(next\)\)[\s\S]*showView\(next\);\s+await loadView\(\)/);
  assert.doesNotMatch(navigation, /loadSessionInfo\(/);
  assert.match(app, /:section="developerSection\(view\)"/);
});
