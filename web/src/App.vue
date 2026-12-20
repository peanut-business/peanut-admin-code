<template>
  <el-config-provider :locale="locale">
    <router-view />
    <global-setting v-if="settingsMounted" />
  </el-config-provider>
</template>

<script lang="ts" setup>
  import { computed, defineAsyncComponent, ref, watch } from 'vue';
  import enUS from 'element-plus/es/locale/lang/en';
  import zhCN from 'element-plus/es/locale/lang/zh-cn';
  import useLocale from '@/hooks/locale';
  import { useAppStore, useBrandStore } from '@/store';
  import { createShellTheme } from '@peanut-admin/ui-vue/theme';

  const GlobalSetting = defineAsyncComponent(
    () => import('@/components/global-setting/index.vue')
  );
  const { currentLocale } = useLocale();
  const appStore = useAppStore();
  // Keep the drawer mounted after first use for its close transition.
  const settingsMounted = ref(false);
  watch(
    () => !appStore.navbar || appStore.globalSettings,
    (needed) => {
      if (needed) settingsMounted.value = true;
    },
    { immediate: true }
  );
  watch(
    () => appStore.shellAppearance.theme,
    (theme) => {
      const root = document.documentElement;
      root.classList.toggle('dark', theme.mode === 'dark');
      Object.entries(createShellTheme(theme)).forEach(([property, value]) => {
        root.style.setProperty(property, value);
      });
    },
    { immediate: true, deep: true }
  );
  useBrandStore().load();
  const locale = computed(() => {
    switch (currentLocale.value) {
      case 'zh-CN':
        return zhCN;
      case 'en-US':
        return enUS;
      default:
        return enUS;
    }
  });
</script>
