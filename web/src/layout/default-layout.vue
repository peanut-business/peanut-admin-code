<template>
  <component
    :is="workspaceShell"
    class="tenant-shell"
    :theme="theme"
    :layout="appearance.layout"
    :navigation-mode="navigationMode"
  >
    <template #header>
      <NavBar
        v-if="appStore.navbar"
        :navigation-mode="navigationMode"
        :brand="appearance.brand"
      >
        <template #breadcrumb>
          <Breadcrumb
            v-if="appearance.breadcrumb"
            class="tenant-breadcrumb"
            :items="breadcrumbs"
          />
        </template>
        <template #header-context
          ><ShellContributions name="header-context"
        /></template>
        <template #header-actions
          ><ShellContributions name="header-actions"
        /></template>
      </NavBar>
    </template>
    <template #sidebar>
      <aside
        v-if="appStore.menu && !isTop && !appStore.hideMenu"
        class="tenant-sidebar"
        :class="{
          'is-collapsed': appStore.menuCollapse,
        }"
      >
        <div class="tenant-sidebar__menu">
          <Menu :navigation-mode="navigationMode" />
        </div>
        <div class="tenant-sidebar__contributions">
          <ShellContributions name="sidebar-footer" />
        </div>
        <Footer
          v-if="appStore.footer"
          sidebar
          :compact="appStore.menuCollapse"
        />
      </aside>
      <el-drawer
        v-if="appStore.hideMenu"
        v-model="drawerVisible"
        class="tenant-navigation-drawer"
        direction="ltr"
        :size="`${appStore.menuWidth}px`"
        :with-header="false"
      >
        <div class="tenant-drawer__menu">
          <Menu
            :navigation-mode="
              navigationMode === 'top' ? 'tree' : navigationMode
            "
          />
        </div>
        <div class="tenant-drawer__contributions">
          <ShellContributions name="sidebar-footer" />
        </div>
        <Footer
          v-if="appStore.footer"
          sidebar
          @action="drawerVisible = false"
        />
      </el-drawer>
    </template>
    <template #tabs><TabBar v-if="appStore.tabBar" /></template>
    <CommandPalette
      :commands="commands"
      label="搜索菜单"
      @error="onCommandError"
    />
    <div class="tenant-page-body">
      <div class="tenant-page-tools"
        ><ShellContributions name="page-tools"
      /></div>
      <main ref="contentRef" class="tenant-content p-page" tabindex="0">
        <Breadcrumb
          v-if="appearance.breadcrumb"
          class="tenant-breadcrumb tenant-breadcrumb--mobile"
          :items="breadcrumbs"
        />
        <PageLayout />
      </main>
      <Footer v-if="appStore.footer" />
    </div>
  </component>
</template>

<script lang="ts" setup>
  import {
    ref,
    computed,
    watch,
    provide,
    onMounted,
    onBeforeUnmount,
  } from 'vue';
  import { ElMessage } from 'element-plus';
  import { CommandPalette, type ShellCommand } from '@peanut-admin/ui-vue';
  import type { RouteRecordRaw } from 'vue-router';
  import { useRouter, useRoute } from 'vue-router';
  import { useI18n } from 'vue-i18n';
  import { useAppStore, useUserStore } from '@/store';
  import { workspaceShell } from '@/core/runtime';
  import NavBar from '@/components/navbar/index.vue';
  import Breadcrumb from '@/components/breadcrumb/index.vue';
  import Menu from '@/components/menu/index.vue';
  import Footer from '@/components/footer/index.vue';
  import TabBar from '@/components/tab-bar/index.vue';
  import usePermission from '@/hooks/permission';
  import useResponsive from '@/hooks/responsive';
  import { DEFAULT_ROUTE } from '@/router/constants';
  import useMenuTree, {
    findMenuRoutePath,
  } from '@/components/menu/use-menu-tree';
  import PageLayout from './page-layout.vue';
  import ShellContributions from './shell-contributions.vue';

  const appStore = useAppStore();
  const userStore = useUserStore();
  const router = useRouter();
  const route = useRoute();
  const permission = usePermission();
  const { t, getLocaleMessage } = useI18n();
  const { menuTree } = useMenuTree();
  const translateMenuLocale = (locale: string) => {
    const hasMessage = (language: 'zh-CN' | 'en-US') =>
      Object.prototype.hasOwnProperty.call(getLocaleMessage(language), locale);
    return locale && (hasMessage('zh-CN') || hasMessage('en-US'))
      ? t(locale)
      : '';
  };
  const commands = computed<ShellCommand[]>(() => {
    const result: ShellCommand[] = [];
    const collect = (routes: RouteRecordRaw[]) => {
      routes.forEach((item) => {
        if (item.children?.length) {
          collect(item.children);
          return;
        }
        if (!item.name || item.meta?.hideInMenu) return;
        const { name } = item;
        const locale = String(item.meta?.locale || '');
        const translated = translateMenuLocale(locale);
        result.push({
          id: String(name),
          label:
            translated && translated !== locale
              ? translated
              : String(item.meta?.title || locale || name),
          run: async () => {
            await router.push({ name });
          },
        });
      });
    };
    collect(menuTree.value);
    return result;
  });
  const onCommandError = () => ElMessage.error('打开菜单失败');
  const protectEditorShortcut = (event: KeyboardEvent) => {
    const { target } = event;
    if (
      (event.ctrlKey || event.metaKey) &&
      event.key.toLowerCase() === 'k' &&
      target instanceof HTMLElement &&
      (target.isContentEditable ||
        /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName))
    )
      event.stopPropagation();
  };
  onMounted(() =>
    document.addEventListener('keydown', protectEditorShortcut, true)
  );
  onBeforeUnmount(() =>
    document.removeEventListener('keydown', protectEditorShortcut, true)
  );
  useResponsive();
  const appearance = computed(() => appStore.shellAppearance);
  const navigationMode = computed(() => appearance.value.navigationMode);
  const isTop = computed(
    () => navigationMode.value === 'top' && appStore.device !== 'mobile'
  );
  const theme = computed(() => ({
    ...appearance.value.theme,
    tokens: {
      '--pa-shell-sidebar-width': `${appStore.menuWidth}px`,
      ...appearance.value.theme.tokens,
    },
  }));
  const breadcrumbs = computed(() =>
    (findMenuRoutePath(menuTree.value, route) ?? route.matched)
      .filter(
        (item) =>
          item.path !== DEFAULT_ROUTE.fullPath &&
          (item.meta?.locale || item.meta?.title)
      )
      .map((item) => {
        const locale = String(item.meta?.locale || '');
        const translated = translateMenuLocale(locale);
        return {
          path: item.path,
          label:
            translated && translated !== locale
              ? translated
              : String(item.meta?.title || locale),
        };
      })
  );
  watch(
    () => userStore.role,
    (roleValue) => {
      if (roleValue && !permission.accessRouter(route))
        router.push({ name: 'notFound' });
    }
  );
  const drawerVisible = ref(false);
  const contentRef = ref<HTMLElement | null>(null);
  watch(
    () => route.fullPath,
    () => {
      drawerVisible.value = false;
      contentRef.value?.scrollTo({ top: 0, left: 0 });
    }
  );
  provide('toggleDrawerMenu', () => {
    drawerVisible.value = !drawerVisible.value;
  });
</script>

<style lang="less">
  .tenant-shell {
    display: flex;
    flex-direction: column;
    height: 100dvh;
    min-height: 0;
    overflow: hidden;
    background: var(--el-bg-color-page);
    .navbar {
      height: var(--pa-shell-header-height);
      flex: 0 0 auto;
    }
    .pa-shell__workspace {
      display: flex;
      flex: 1 1 auto;
      min-height: 0;
      min-width: 0;
      overflow: hidden;
    }
    .pa-shell__main {
      display: flex;
      flex-direction: column;
      flex: 1;
      min-height: 0;
      min-width: 0;
      width: 100%;
      padding: 0;
      overflow: hidden;
      > .tab-bar-container {
        flex: 0 0 auto;
      }
    }
    .tenant-sidebar {
      width: var(--pa-shell-sidebar-width);
      flex-shrink: 0;
      background: var(--pa-shell-surface-color);
      border-right: 1px solid var(--el-border-color-extra-light);
      box-shadow: var(--pa-shell-sidebar-shadow);
      transition: width var(--pa-shell-motion-duration);
      &.is-collapsed {
        width: var(--pa-shell-sidebar-collapsed-width);
        .el-menu-item-group__title {
          display: none;
        }
      }
      .menu-container {
        height: auto;
        min-height: 100%;
      }
      display: flex;
      flex-direction: column;
      height: 100%;
      min-height: 0;
      overflow: hidden;
      .tenant-sidebar__menu {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
      }
      .tenant-sidebar__contributions {
        flex: 0 0 auto;
      }
    }
    .tenant-drawer__menu {
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
    }
    .tenant-drawer__contributions {
      flex: 0 0 auto;
    }
    .tenant-navigation-drawer .el-drawer__body {
      display: flex;
      flex-direction: column;
      min-height: 0;
      padding: 0;
      overflow: hidden;
    }
    .tenant-page-body {
      --pa-page-inset: var(--pa-shell-spacing);
      display: flex;
      flex-direction: column;
      flex: 1 1 auto;
      min-height: 0;
      min-width: 0;
      width: 100%;
      overflow: hidden;
      > .tenant-page-tools,
      > .footer {
        flex: 0 0 auto;
        margin-inline: var(--pa-page-inset);
      }
    }
    .tenant-breadcrumb {
      min-width: 0;
      overflow: hidden;
      font-size: 13px;
      line-height: 20px;
      white-space: nowrap;
    }
    .tenant-breadcrumb--mobile {
      display: none;
    }
    .tenant-page-tools:empty {
      display: none;
    }
    .tenant-content {
      flex: 1 1 auto;
      min-height: 0;
      min-width: 0;
      width: 100%;
      // Wide page content scrolls here rather than expanding the workspace.
      overflow: auto;
      > * {
        min-width: 0;
        max-width: 100%;
      }
    }
    &.pa-shell--layout-workspace .tenant-page-body {
      max-width: var(--pa-shell-content-max-width);
      margin-inline: auto;
    }
    &.pa-shell--navigation-top .pa-shell__workspace {
      flex-direction: column;
    }
    a:focus-visible,
    button:focus-visible {
      outline-color: var(--pa-shell-focus-color);
    }
  }
  @media (max-width: 991px) {
    .tenant-shell .tenant-breadcrumb {
      display: none;
    }
    .tenant-shell .tenant-breadcrumb--mobile {
      display: block;
      margin-bottom: var(--pa-shell-gap);
    }
  }
  @media (max-width: 768px) {
    .tenant-shell .tenant-page-body {
      --pa-page-inset: max(12px, var(--pa-shell-gap));
    }
  }
</style>

<style>
  .peanut-command-palette {
    position: fixed;
    z-index: 3000;
    top: 15vh;
    left: 50%;
    transform: translateX(-50%);
    width: min(520px, 90vw);
    max-height: 70vh;
    overflow: auto;
    padding: 16px;
    background: var(--el-bg-color-overlay);
    box-shadow: var(--el-box-shadow-dark);
    border-radius: 8px;
  }
  .peanut-command-palette input {
    width: 100%;
    box-sizing: border-box;
  }
  .peanut-command-palette ul {
    padding: 0;
    list-style: none;
  }
  .peanut-command-palette li button {
    width: 100%;
    padding: 8px;
    text-align: left;
    border: 0;
    background: transparent;
    color: var(--el-text-color-primary);
    cursor: pointer;
  }
</style>
