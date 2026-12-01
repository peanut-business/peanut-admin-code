<template>
  <div class="navbar" :class="{ 'navbar--top': topMenu }">
    <div
      class="left-side"
      :class="{ 'is-collapsed': sidebarCollapsed }"
      :style="brandAreaStyle"
    >
      <div class="left-content">
        <img
          v-if="brand?.logo || brandStore.website.web_logo"
          class="brand-logo"
          alt="logo"
          :src="brand?.logo || brandStore.website.web_logo"
          :style="brandLogoStyle"
        />
        <h5
          v-if="!sidebarCollapsed"
          class="brand-title"
          :title="brandTitle"
          :aria-label="brandTitle"
        >
          {{ brandTitle }}
        </h5>
      </div>
    </div>
    <el-button
      v-if="!topMenu"
      class="navigation-toggle"
      text
      circle
      size="small"
      :aria-label="navigationToggleLabel"
      :title="navigationToggleLabel"
      @click="toggleNavigation"
    >
      <el-icon>
        <Expand v-if="appStore.device === 'mobile' || appStore.menuCollapse" />
        <Fold v-else />
      </el-icon>
    </el-button>
    <div class="breadcrumb-side">
      <slot name="breadcrumb" />
    </div>
    <div class="center-side">
      <MenuComponent v-if="topMenu" navigation-mode="top" />
    </div>
    <slot name="header-context" />
    <ul class="right-side">
      <li><slot name="header-actions" /></li>
      <li v-if="navbarActions"><component :is="navbarActions" /></li>
      <li>
        <el-tooltip :content="$t('settings.search')">
          <el-button
            ref="menuSearchTrigger"
            class="nav-btn"
            plain
            circle
            :aria-label="$t('settings.search')"
            @click="openMenuSearch"
          >
            <el-icon><Search /></el-icon>
          </el-button>
        </el-tooltip>
      </li>
      <li class="desktop-action">
        <el-tooltip :content="$t('settings.language')">
          <el-dropdown trigger="click" @command="handleLocaleChange">
            <el-button
              class="nav-btn"
              plain
              circle
              :aria-label="$t('settings.language')"
            >
              <el-icon><Platform /></el-icon>
            </el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item
                  v-for="item in locales"
                  :key="item.value"
                  :command="item.value"
                >
                  <el-icon v-if="item.value === currentLocale"
                    ><Check
                  /></el-icon>
                  <span v-else class="dropdown-icon-placeholder" />
                  {{ item.label }}
                </el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </el-tooltip>
      </li>
      <li v-if="shellUserOptions.modes.length > 1" class="desktop-action">
        <el-tooltip
          :content="
            theme === 'light'
              ? $t('settings.navbar.theme.toDark')
              : $t('settings.navbar.theme.toLight')
          "
        >
          <el-button
            class="nav-btn"
            plain
            circle
            :aria-label="
              theme === 'light'
                ? $t('settings.navbar.theme.toDark')
                : $t('settings.navbar.theme.toLight')
            "
            @click="handleToggleTheme"
          >
            <el-icon><Moon v-if="theme === 'dark'" /><Sunny v-else /></el-icon>
          </el-button>
        </el-tooltip>
      </li>
      <li class="desktop-action">
        <el-tooltip
          :content="
            isFullscreen
              ? $t('settings.navbar.screen.toExit')
              : $t('settings.navbar.screen.toFull')
          "
        >
          <el-button
            class="nav-btn"
            plain
            circle
            :aria-label="
              isFullscreen
                ? $t('settings.navbar.screen.toExit')
                : $t('settings.navbar.screen.toFull')
            "
            @click="toggleFullScreen"
          >
            <el-icon>
              <ScaleToOriginal v-if="isFullscreen" />
              <FullScreen v-else />
            </el-icon>
          </el-button>
        </el-tooltip>
      </li>
      <li class="desktop-action">
        <el-tooltip :content="$t('settings.title')">
          <el-button
            class="nav-btn"
            plain
            circle
            :aria-label="$t('settings.title')"
            @click="setVisible"
          >
            <el-icon><Setting /></el-icon>
          </el-button>
        </el-tooltip>
      </li>
      <li v-if="appStore.device === 'mobile'">
        <el-dropdown trigger="click" @command="handleMoreCommand">
          <el-button
            class="nav-btn"
            plain
            circle
            :aria-label="$t('settings.navbar.more')"
          >
            <el-icon><MoreFilled /></el-icon>
          </el-button>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item disabled>{{
                $t('settings.language')
              }}</el-dropdown-item>
              <el-dropdown-item
                v-for="item in locales"
                :key="item.value"
                :command="`locale:${item.value}`"
              >
                <el-icon v-if="item.value === currentLocale"><Check /></el-icon>
                {{ item.label }}
              </el-dropdown-item>
              <el-dropdown-item
                v-if="shellUserOptions.modes.length > 1"
                command="theme"
                >{{
                  theme === 'light'
                    ? $t('settings.navbar.theme.toDark')
                    : $t('settings.navbar.theme.toLight')
                }}</el-dropdown-item
              >
              <el-dropdown-item command="fullscreen">{{
                isFullscreen
                  ? $t('settings.navbar.screen.toExit')
                  : $t('settings.navbar.screen.toFull')
              }}</el-dropdown-item>
              <el-dropdown-item command="settings">{{
                $t('settings.title')
              }}</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </li>
      <li>
        <AccountMenu />
      </li>
    </ul>
    <el-dialog
      v-model="menuSearchVisible"
      :title="$t('settings.search')"
      width="min(420px, calc(100vw - 32px))"
      destroy-on-close
      @opened="menuSearchInput?.focus()"
      @closed="menuSearchTrigger?.ref?.focus({ preventScroll: true })"
    >
      <el-input
        ref="menuSearchInput"
        v-model="menuSearchQuery"
        :placeholder="$t('settings.search')"
        clearable
        autofocus
        @keyup.enter="openFirstMenuSearchResult"
      />
      <div v-if="menuSearchResults.length" class="menu-search-results">
        <el-button
          v-for="item in menuSearchResults"
          :key="String(item.name)"
          class="menu-search-result"
          text
          @click="openMenuSearchResult(item)"
        >
          {{ getMenuLabel(item) }}
        </el-button>
      </div>
      <p
        v-else-if="menuSearchQuery.trim()"
        class="menu-search-empty"
        role="status"
      >
        {{ $t('settings.search.empty') }}
      </p>
    </el-dialog>
  </div>
</template>

<script lang="ts" setup>
  import { computed, inject, ref } from 'vue';
  import type { ButtonInstance, InputInstance } from 'element-plus';
  import { useI18n } from 'vue-i18n';
  import { useFullscreen } from '@vueuse/core';
  import { useRouter } from 'vue-router';
  import type { RouteRecordRaw } from 'vue-router';
  import {
    Check,
    Expand,
    Fold,
    FullScreen,
    MoreFilled,
    Moon,
    Platform,
    ScaleToOriginal,
    Search,
    Setting,
    Sunny,
  } from '@element-plus/icons-vue';
  import { useAppStore, useBrandStore, useUserStore } from '@/store';
  import { navbarActions, shellUserOptions } from '@/core/runtime';
  import { LOCALE_OPTIONS } from '@/locale';
  import useLocale from '@/hooks/locale';
  import MenuComponent from '@/components/menu/index.vue';
  import useMenuTree from '@/components/menu/use-menu-tree';
  import { openMenuItem } from '@/router/menu-link';
  import AccountMenu from './AccountMenu.vue';

  const appStore = useAppStore();
  const brandStore = useBrandStore();
  const userStore = useUserStore();
  const router = useRouter();
  const { t, te } = useI18n();
  const { menuTree } = useMenuTree();
  const { changeLocale, currentLocale } = useLocale();
  const { isFullscreen, toggle: toggleFullScreen } = useFullscreen();
  const locales = [...LOCALE_OPTIONS];
  const props = defineProps<{
    navigationMode?: 'tree' | 'grouped' | 'top';
    brand?: { name?: string; logo?: string };
  }>();
  const brandTitle = computed(
    () =>
      props.brand?.name ||
      (userStore.tenantName
        ? `${userStore.tenantName} - ${brandStore.website.name}`
        : brandStore.website.name)
  );
  const topMenu = computed(
    () =>
      (props.navigationMode === undefined
        ? appStore.shellAppearance.navigationMode === 'top'
        : props.navigationMode === 'top') &&
      appStore.menu &&
      appStore.device !== 'mobile'
  );
  const sidebarCollapsed = computed(
    () =>
      appStore.device === 'desktop' && !topMenu.value && appStore.menuCollapse
  );
  const navigationToggleLabel = computed(() =>
    appStore.device === 'mobile'
      ? t('settings.menu')
      : t(
          sidebarCollapsed.value
            ? 'settings.menu.expand'
            : 'settings.menu.collapse'
        )
  );
  const brandLogoStyle = computed(() =>
    sidebarCollapsed.value ? { width: '24px', height: '24px' } : undefined
  );
  const brandAreaStyle = computed(() => {
    if (appStore.device !== 'desktop') return undefined;
    const width = sidebarCollapsed.value
      ? 'var(--pa-shell-sidebar-collapsed-width)'
      : 'var(--pa-shell-sidebar-width)';
    return { width, flex: `0 0 ${width}` };
  });
  const theme = computed(() => {
    return appStore.shellAppearance.theme.mode;
  });
  const menuSearchVisible = ref(false);
  const menuSearchQuery = ref('');
  const menuSearchTrigger = ref<ButtonInstance>();
  const menuSearchInput = ref<InputInstance>();
  const searchableMenuItems = computed(() => {
    const items: RouteRecordRaw[] = [];
    const collect = (routes: RouteRecordRaw[]) => {
      routes.forEach((item) => {
        if (item.children?.length) collect(item.children);
        else if (item.name) items.push(item);
      });
    };
    collect(menuTree.value);
    return items;
  });
  const getMenuLabel = (item: RouteRecordRaw) => {
    const locale = String(item.meta?.locale || '');
    return locale && te(locale)
      ? t(locale)
      : String(item.meta?.title || locale || item.name || '');
  };
  const menuSearchResults = computed(() => {
    const query = menuSearchQuery.value.trim().toLocaleLowerCase();
    if (!query) return searchableMenuItems.value;
    return searchableMenuItems.value.filter((item) =>
      getMenuLabel(item).toLocaleLowerCase().includes(query)
    );
  });
  const openMenuSearch = () => {
    menuSearchQuery.value = '';
    menuSearchVisible.value = true;
  };
  const openMenuSearchResult = (item: RouteRecordRaw) => {
    menuSearchVisible.value = false;
    openMenuItem(router, item);
  };
  const openFirstMenuSearchResult = () => {
    const [first] = menuSearchResults.value;
    if (first) openMenuSearchResult(first);
  };
  const handleToggleTheme = () => {
    appStore.toggleTheme(theme.value !== 'dark');
  };
  const setVisible = () => {
    appStore.updateSettings({ globalSettings: true });
  };
  const handleLocaleChange = (value: string) => {
    changeLocale(value);
  };
  const handleMoreCommand = (command: string) => {
    if (command.startsWith('locale:')) handleLocaleChange(command.slice(7));
    else if (command === 'theme') handleToggleTheme();
    else if (command === 'fullscreen') toggleFullScreen();
    else if (command === 'settings') setVisible();
  };
  const toggleDrawerMenu = inject('toggleDrawerMenu') as () => void;
  const toggleNavigation = () => {
    if (appStore.device === 'mobile') {
      toggleDrawerMenu();
      return;
    }
    appStore.updateSettings({ menuCollapse: !appStore.menuCollapse });
  };
</script>

<style scoped lang="less">
  .navbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    min-width: 0;
    height: 100%;
    background-color: var(--el-bg-color);
    border-bottom: 1px solid var(--el-border-color-extra-light);
    box-shadow: var(--pa-shell-header-shadow);
  }

  .left-side {
    display: flex;
    align-items: center;
    box-sizing: border-box;
    min-width: 0;
    flex: 0 1 auto;
    padding-inline: 20px;
    align-self: stretch;
    overflow: hidden;
    border-right: 1px solid var(--el-border-color-extra-light);
    transition: width var(--pa-shell-motion-duration);
  }

  .left-side.is-collapsed {
    padding-inline: 20px;
  }

  .brand-logo {
    width: 28px;
    height: 28px;
    object-fit: contain;
  }

  .left-content {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    img,
    .brand-logo,
    .navigation-toggle {
      flex-shrink: 0;
    }
  }

  .left-side.is-collapsed .left-content {
    justify-content: center;
    gap: 0;
  }

  .left-side.is-collapsed {
    justify-content: center;
    padding-inline: 0;
  }

  .left-side.is-collapsed .brand-logo {
    width: 20px;
    height: 20px;
  }

  .brand-title {
    margin: 0;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--el-text-color-primary);
    font-size: 16px;
    font-weight: 600;
  }

  .navigation-toggle {
    flex: 0 0 auto;
    margin-inline: 12px;
    font-size: 18px;
    color: var(--el-text-color-regular);
    cursor: pointer;
  }

  .breadcrumb-side {
    display: flex;
    min-width: 0;
    align-items: center;
    overflow: hidden;
  }

  .navbar--top .breadcrumb-side {
    flex: 0 1 220px;
    margin-inline: 16px;
  }

  .center-side {
    flex: 1;
    min-width: 0;
    overflow: hidden;
  }

  .right-side {
    display: flex;
    align-items: center;
    flex-shrink: 0;
    margin: 0;
    padding-left: 0;
    padding-right: 20px;
    list-style: none;
    li {
      display: flex;
      align-items: center;
      padding: 0 10px;
    }

    .nav-btn {
      border-color: var(--el-border-color);
      color: var(--el-text-color-regular);
      font-size: 16px;
    }

    .dropdown-icon-placeholder {
      display: inline-block;
      width: 14px;
      height: 14px;
    }
  }
  @media (max-width: 991px) {
    .left-side {
      padding-inline: 12px 0;
      border-right: 0;
    }
    .navigation-toggle {
      margin-inline: 8px;
    }
    .left-content {
      gap: 6px;
    }
    .brand-title {
      font-size: 15px;
    }
    .breadcrumb-side {
      display: none;
    }
    .center-side,
    .right-side .desktop-action {
      display: none;
    }
    .right-side {
      padding-right: 8px;
    }
    .right-side li {
      padding: 0 3px;
    }
  }

  .menu-search-results {
    display: flex;
    max-height: 320px;
    margin-top: 12px;
    flex-direction: column;
    align-items: stretch;
    overflow-y: auto;
  }

  .menu-search-result {
    justify-content: flex-start;
    overflow: hidden;
    text-align: left;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .menu-search-empty {
    margin: 16px 0 4px;
    color: var(--el-text-color-secondary);
    text-align: center;
  }
</style>
