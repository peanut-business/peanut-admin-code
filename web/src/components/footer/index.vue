<template>
  <component :is="footerOverride" v-if="footerOverride" />
  <footer
    v-else-if="sidebar && menuEnabled"
    class="footer sidebar-footer"
    :class="{ 'is-compact': compact }"
  >
    <AccountMenu sidebar :compact="compact" @action="handleAction">
      <el-dropdown-item v-if="showSettings" command="appearance"
        ><el-icon><Setting /></el-icon
        ><span>{{ $t('settings.title') }}</span></el-dropdown-item
      >
      <el-dropdown-item v-if="showLicense" command="license"
        ><el-icon><Key /></el-icon
        ><span>{{ $t('footer.license') }}</span></el-dropdown-item
      >
      <el-dropdown-item
        v-if="showAbout"
        command="about"
        :divided="showSettings || showLicense"
        ><el-icon><InfoFilled /></el-icon
        ><span>{{ $t('footer.about') }}</span></el-dropdown-item
      >
    </AccountMenu>
    <el-dialog
      v-if="showLicense"
      v-model="licenseVisible"
      :title="$t('footer.license')"
      width="min(540px, calc(100vw - 24px))"
      append-to-body
      destroy-on-close
    >
      <p class="license-description">{{ $t('footer.license.description') }}</p>
      <TenantLicense v-if="licenseVisible" />
    </el-dialog>
    <el-dialog
      v-model="aboutVisible"
      :title="$t('footer.about')"
      width="min(360px, calc(100vw - 24px))"
      append-to-body
    >
      <dl class="about-details">
        <dt>{{ $t('footer.brand') }}</dt>
        <dd>{{ brandStore.website.name }}</dd>
        <dt>{{ $t('footer.version') }}</dt>
        <dd>
          {{ version }}
          <span v-if="isDevelopment" class="environment">
            DEV · {{ $t('footer.development') }}
          </span>
        </dd>
        <dt>{{ $t('footer.copyright') }}</dt>
        <dd>
          © {{ new Date().getFullYear() }} {{ brandStore.website.copyright }}
        </dd>
      </dl>
    </el-dialog>
  </footer>
  <footer v-else-if="!sidebar" class="footer">
    © {{ new Date().getFullYear() }} {{ brandStore.website.copyright }}
  </footer>
</template>

<script lang="ts" setup>
  import { footerOverride } from '@/core/runtime';
  import { computed, ref, watch } from 'vue';
  import AccountMenu from '@/components/navbar/AccountMenu.vue';
  import { InfoFilled, Key, Setting } from '@element-plus/icons-vue';
  import { useAppStore, useBrandStore, useUserStore } from '@/store';
  import TenantLicense from '@/components/tenant-license/index.vue';
  import packageJson from '../../../package.json';

  withDefaults(defineProps<{ sidebar?: boolean; compact?: boolean }>(), {
    sidebar: false,
    compact: false,
  });

  const brandStore = useBrandStore();
  const appStore = useAppStore();
  const userStore = useUserStore();
  const emit = defineEmits<{ action: [] }>();
  const showSettings = computed(
    () => brandStore.website.sidebar_footer_settings
  );
  const showLicense = computed(
    () =>
      brandStore.website.sidebar_footer_license &&
      userStore.canReadTenantLicense()
  );
  const showAbout = computed(() => brandStore.website.sidebar_footer_about);
  const menuEnabled = computed(() => brandStore.website.sidebar_footer_enabled);
  const aboutVisible = ref(false);
  const licenseVisible = ref(false);
  watch(showLicense, (allowed) => {
    if (!allowed) licenseVisible.value = false;
  });
  const isDevelopment = import.meta.env.DEV;
  const { version } = packageJson;
  const handleAction = (action: string) => {
    if (action !== 'tenant-switch') emit('action');
    if (action === 'appearance')
      appStore.updateSettings({ globalSettings: true });
    else if (action === 'license' && showLicense.value)
      licenseVisible.value = true;
    else if (action === 'about') aboutVisible.value = true;
  };
</script>

<style lang="less" scoped>
  .footer {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 40px;
    color: var(--el-text-color-secondary);
    text-align: center;
  }
  .sidebar-footer {
    flex: 0 0 auto;
    height: auto;
    min-height: 40px;
    padding: 0;
    background: var(--el-fill-color-lighter);
    border-top: 1px solid var(--el-border-color-light);
  }
  .license-description {
    margin: 0 0 16px;
    color: var(--el-text-color-secondary);
    line-height: 22px;
  }
  .about-details {
    display: grid;
    grid-template-columns: max-content 1fr;
    gap: 12px;
    margin: 0;
    dt {
      color: var(--el-text-color-secondary);
    }
    dd {
      min-width: 0;
      margin: 0;
      overflow-wrap: anywhere;
    }
  }
  .environment {
    display: block;
    margin-top: 4px;
    color: var(--el-color-warning);
    font-size: 12px;
  }
</style>
