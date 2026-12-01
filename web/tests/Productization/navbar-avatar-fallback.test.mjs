import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const webRoot = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const navbar = readFileSync(
  resolve(webRoot, 'src/components/navbar/AccountMenu.vue'),
  'utf8'
);
const zhLocale = readFileSync(resolve(webRoot, 'src/locale/zh-CN.ts'), 'utf8');
const enLocale = readFileSync(resolve(webRoot, 'src/locale/en-US.ts'), 'utf8');

function expect(condition, message) {
  if (!condition) throw new Error(message);
}

expect(
  /<el-avatar[^>]*:src="userStore.avatar \|\| undefined">\s*\{\{\s*initial\s*\}\}/.test(navbar),
  'empty and failed avatar sources must show the identity initial slot'
);
expect(
  /userStore.name\?\.trim\(\) \|\|\s*userStore.username\?\.trim\(\) \|\|\s*t\('navbar.userMenu'\)/.test(navbar) &&
    navbar.includes('Array.from(displayName.value)[0].toLocaleUpperCase()'),
  'avatar fallback must derive a Unicode initial from the displayed identity'
);
expect(
  /<button\s+type="button"\s+class="account-trigger"[\s\S]*?:aria-label="\$t\('navbar.userMenu'\) \+ ' · ' \+ displayName"/.test(navbar),
  'the account trigger must have a localized accessible name'
);
expect(
  zhLocale.includes("'navbar.userMenu': '打开用户菜单'") &&
    enLocale.includes("'navbar.userMenu': 'Open user menu'"),
  'the accessible user menu label must exist in both locales'
);

console.log('NAVBAR-AVATAR-FALLBACK Web passed');
