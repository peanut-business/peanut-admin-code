// @vitest-environment happy-dom

// @vue/test-utils and Vitest are provided by the locked quality toolchain.
// eslint-disable-next-line import/no-unresolved
import { mount } from '@vue/test-utils';
import { ElButton } from 'element-plus';
import { createRouter, createMemoryHistory } from 'vue-router';
import { defineComponent, h, withDirectives } from 'vue';
// eslint-disable-next-line import/no-unresolved
import { describe, expect, it, vi } from 'vitest';
import { canClearSystemCache, hasApiAccess, hasMenuAction, hasPermission } from '@/hooks/permission';
import permission from './index';

const { user, appRouter } = vi.hoisted(() => ({
  user: {
    permissions: ['peanut.settings.manage'],
    authorization_source: 'legacy',
    api_access: [] as Array<{ method: string; path: string }>,
    action_bindings: [] as Array<{
      page_path: string;
      action_key: string;
      permission_key: string;
      granted?: boolean;
    }>,
  },
  appRouter: { currentRoute: { value: { path: '' } } },
}));

vi.mock('@/store', () => ({
  useUserStore: () => user,
  useAppStore: () => ({}),
}));
vi.mock('@/router', () => ({ default: appRouter }));

describe('permission directive', () => {
  it('checks the exact action when several actions share a legacy permission', () => {
    const page = '/article/list';
    const permissionKey = 'peanut.article.edit';
    user.authorization_source = 'direct';
    user.permissions = [permissionKey];
    user.action_bindings = [
      ['peanut.article.articles.edit', true],
      ['peanut.article.articles.body-connect', false],
    ].map(([actionKey, granted]) => ({
      page_path: page,
      action_key: String(actionKey),
      permission_key: permissionKey,
      granted: granted === true,
    }));

    try {
      expect(hasMenuAction('peanut.article.articles.edit', page, permissionKey)).toBe(true);
      expect(hasMenuAction('peanut.article.articles.body-connect', page, permissionKey)).toBe(false);
      expect(hasMenuAction('peanut.article.articles.body-save', page, permissionKey)).toBe(false);
    } finally {
      user.authorization_source = 'legacy';
      user.permissions = [];
      user.action_bindings = [];
    }
  });

  it('honors the cache permission for a legacy session and preserves explicit denials', () => {
    const key = 'core.system.cache.clear';
    user.permissions = [key];
    try {
      expect(hasMenuAction(key, '', key)).toBe(true);
      user.action_bindings = [{ page_path: '', action_key: key, permission_key: key, granted: false }];
      expect(hasMenuAction(key, '', key)).toBe(false);
      user.action_bindings = [];
      user.permissions = [];
      expect(hasMenuAction(key, '', key)).toBe(false);
    } finally {
      user.permissions = [];
      user.action_bindings = [];
    }
  });

  it('uses the cache endpoint in direct mode and the configured permission in legacy mode', () => {
    const key = 'core.system.cache.clear';
    const custom = 'custom.cache.operator';
    const path = '/adminapi/v1/system/system/clear-cache';
    try {
      user.permissions = [custom];
      user.action_bindings = [{ page_path: '', action_key: key, permission_key: custom }];
      expect(canClearSystemCache()).toBe(true);
      user.authorization_source = 'direct';
      expect(canClearSystemCache()).toBe(false);
      user.action_bindings = [];
      user.api_access = [{ method: 'POST', path }];
      expect(canClearSystemCache()).toBe(true);
    } finally {
      user.authorization_source = 'legacy';
      user.permissions = [];
      user.api_access = [];
      user.action_bindings = [];
    }
  });

  it('requires a cross-page action grant in the cross-page scope', () => {
    const action = 'custom.ai-assistant.group.generate-text';
    const permissionKey = 'custom.ai-assistant.use';
    user.authorization_source = 'direct';
    user.permissions = [permissionKey];
    user.action_bindings = [{
      page_path: '',
      action_key: action,
      permission_key: permissionKey,
      granted: true,
    }];

    try {
      expect(hasMenuAction(action, '', permissionKey)).toBe(true);
      expect(hasMenuAction(action, '/article/list', permissionKey)).toBe(false);
      expect(hasMenuAction('custom.ai-assistant.group.text-routes', '', permissionKey)).toBe(false);
    } finally {
      user.authorization_source = 'legacy';
      user.permissions = [];
      user.action_bindings = [];
    }
  });

  it('checks exact per-endpoint api_access for standalone generator and falls back in legacy mode', () => {
    const page = '/dev-tools/code';
    const importPath = '/adminapi/v1/generator/generator/import';
    const syncPath = '/adminapi/v1/generator/generator/sync';
    const updatePath = '/adminapi/v1/generator/generator/update';
    const deletePath = '/adminapi/v1/generator/generator/delete';
    user.authorization_source = 'direct';
    user.permissions = ['core.generator.manage'];
    user.api_access = [{ method: 'POST', path: importPath }];

    try {
      expect(hasApiAccess('POST', importPath, 'core.generator.manage', page)).toBe(true);
      expect(hasApiAccess('POST', syncPath, 'core.generator.manage', page)).toBe(false);
      expect(hasApiAccess('POST', updatePath, 'core.generator.manage', page)).toBe(false);
      expect(hasApiAccess('POST', deletePath, 'core.generator.manage', page)).toBe(false);

      // After revocation in direct mode
      user.api_access = [];
      expect(hasApiAccess('POST', importPath, 'core.generator.manage', page)).toBe(false);

      // Unmigrated legacy instance keeps legacy permission semantics
      user.authorization_source = 'legacy';
      expect(hasApiAccess('POST', importPath, 'core.generator.manage', page)).toBe(true);
      expect(hasApiAccess('POST', syncPath, 'core.generator.manage', page)).toBe(true);
    } finally {
      user.authorization_source = 'legacy';
      user.permissions = [];
      user.api_access = [];
      user.action_bindings = [];
    }
  });

  it.each([
    { permissions: ['peanut.settings.manage'], visible: true },
    { permissions: [], visible: false },
  ])(
    'uses the current page path with permissions $permissions',
    async ({ permissions, visible }) => {
      user.permissions = permissions;
      const router = createRouter({
        history: createMemoryHistory(),
        routes: [
          {
            path: '/app-setting/website',
            component: { render: () => h('div') },
          },
        ],
      });
      await router.push('/app-setting/website');
      await router.isReady();
      appRouter.currentRoute.value.path = router.currentRoute.value.path;
      expect(
        hasPermission(
          ['peanut.settings.manage'],
          router.currentRoute.value.path
        )
      ).toBe(visible);

      const component = defineComponent({
        setup(_, { expose }) {
          expose({});
          return () =>
            h('div', [
              withDirectives(
                h(ElButton, { type: 'primary' }, { default: () => 'Save' }),
                [[permission, ['peanut.settings.manage']]]
              ),
            ]);
        },
      });
      const wrapper = mount(component, {
        global: { plugins: [router] },
      });

      expect(wrapper.find('button').exists()).toBe(visible);
      if (visible) expect(wrapper.get('button').text()).toBe('Save');
      wrapper.unmount();
    }
  );
});
