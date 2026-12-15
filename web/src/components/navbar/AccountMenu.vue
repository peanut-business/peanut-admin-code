<template>
  <div class="account-control" :class="{ wide: sidebar }">
    <el-dropdown
      trigger="click"
      :class="{ 'sidebar-account': sidebar }"
      :placement="sidebar ? 'right-end' : 'bottom-end'"
      :popper-options="
        sidebar && appStore.device !== 'mobile' ? sidebarPosition : undefined
      "
      :show-arrow="false"
      popper-class="tenant-account-popover"
      @command="handleUserCommand"
    >
      <button
        type="button"
        class="account-trigger"
        :class="{ expanded: sidebar && !compact }"
        :aria-label="$t('navbar.userMenu') + ' · ' + displayName"
        :title="compact ? displayName : undefined"
      >
        <el-avatar :size="32" :src="userStore.avatar || undefined">{{
          initial
        }}</el-avatar>
        <span v-if="sidebar && !compact" class="account-label">
          <span>{{ displayName }}</span>
          <small v-if="accountLine" :title="accountLine">{{
            accountLine
          }}</small>
        </span>
      </button>
      <template #dropdown>
        <div class="account-identity">
          <el-avatar :size="22" :src="userStore.avatar || undefined">{{
            initial
          }}</el-avatar>
          <div class="identity-lines"
            ><strong>{{ displayName }}</strong>
            <div v-if="accountLine" class="email-row"
              ><small :title="accountLine">{{ accountLine }}</small
              ><button
                type="button"
                class="account-copy"
                :aria-label="$t('navbar.copyAccount')"
                :title="$t('navbar.copyAccount')"
                @click="copyAccount"
                ><el-icon
                  ><Check v-if="copied" /><CopyDocument
                    v-else /></el-icon></button
            ></div>
          </div>
        </div>
        <el-dropdown-menu>
          <el-dropdown-item command="settings">
            <el-icon><User /></el-icon>
            <span>{{ $t('navbar.userSettings') }}</span>
          </el-dropdown-item>
          <el-dropdown-item
            v-if="tenantSession && userStore.canSwitchTenant"
            command="tenant-switch"
          >
            <el-icon><Switch /></el-icon>
            <span>{{ $t('navbar.tenantSwitch') }}</span>
          </el-dropdown-item>
          <el-dropdown-item
            v-if="canRefreshCache"
            :disabled="refreshingCache"
            command="refresh-cache"
          >
            <el-icon><Refresh /></el-icon>
            <span>{{ $t('navbar.refreshCache') }}</span>
          </el-dropdown-item>
          <slot />
          <el-dropdown-item divided command="logout">
            <el-icon><SwitchButton /></el-icon>
            <span>{{ $t('navbar.logout') }}</span>
          </el-dropdown-item>
          <li
            v-if="userStore.tenantName"
            role="presentation"
            class="tenant-context"
            ><span>{{ $t('navbar.currentTenant') }}</span
            ><strong :title="userStore.tenantName">{{
              userStore.tenantName
            }}</strong></li
          >
        </el-dropdown-menu>
      </template>
    </el-dropdown>
    <button
      v-if="sidebar && !compact && accountLine"
      type="button"
      class="account-copy sidebar-copy"
      :aria-label="$t('navbar.copyAccount')"
      :title="$t('navbar.copyAccount')"
      @click="copyAccount"
      ><el-icon><Check v-if="copied" /><CopyDocument v-else /></el-icon
    ></button>
  </div>
  <el-dialog
    v-model="tenantSwitchVisible"
    :title="$t('navbar.tenantSwitch')"
    width="min(420px, calc(100vw - 32px))"
    destroy-on-close
  >
    <el-select
      v-model="selectedTenantId"
      :placeholder="$t('navbar.tenantSelect')"
      style="width: 100%"
    >
      <el-option
        v-for="tenant in tenantChoices"
        :key="tenant.tenant_id"
        :label="tenant.tenant_name"
        :value="tenant.tenant_id"
      />
    </el-select>
    <template #footer>
      <el-button @click="tenantSwitchVisible = false">
        {{ $t('navbar.cancel') }}
      </el-button>
      <el-button
        type="primary"
        :loading="tenantSwitching"
        @click="confirmTenantSwitch"
      >
        {{ $t('navbar.confirm') }}
      </el-button>
    </template>
  </el-dialog>
</template>

<script setup lang="ts">
  import { computed, ref } from 'vue';
  import { useRouter } from 'vue-router';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import { useClipboard } from '@vueuse/core';
  import {
    Check,
    CopyDocument,
    User,
    Refresh,
    Switch,
    SwitchButton,
  } from '@element-plus/icons-vue';
  import { useAppStore, useTabBarStore, useUserStore } from '@/store';
  import useUser from '@/hooks/user';
  import { canClearSystemCache } from '@/hooks/permission';
  import { clearSystemCache } from '@/api/system/system';
  import {
    queueSessionCookieRequest,
    selectTenant,
    tenantSwitch,
  } from '@/api/tenant-session';
  import {
    disposeTenantState,
    useAsyncAction,
    type TenantChoice,
  } from '@peanut-admin/vue';
  import {
    assertSessionGeneration,
    getSessionSnapshot,
    getToken,
    setToken,
  } from '@/utils/auth';

  defineProps<{ sidebar?: boolean; compact?: boolean }>();
  const emit = defineEmits<{ action: [command: string] }>();
  const userStore = useUserStore();
  const sidebarPosition = { modifiers: [{ name: 'flip', enabled: false }] };
  const appStore = useAppStore();
  const tabBarStore = useTabBarStore();
  const { t } = useI18n();
  const router = useRouter();
  const { logout } = useUser();
  const displayName = computed(
    () =>
      userStore.name?.trim() ||
      userStore.username?.trim() ||
      t('navbar.userMenu')
  );
  const accountLine = computed(() => userStore.username?.trim());
  const { copy, copied } = useClipboard({ legacy: true });
  const copyAccount = async () => {
    if (!accountLine.value) return;
    try {
      await copy(accountLine.value);
    } catch {
      ElMessage.error(t('navbar.copyAccountFailed'));
    }
  };
  const initial = computed(() =>
    Array.from(displayName.value)[0].toLocaleUpperCase()
  );
  const canRefreshCache = computed(canClearSystemCache);
  const { loading: refreshingCache, run: runCacheRefresh } = useAsyncAction(
    () => t('navbar.refreshCacheFailed')
  );
  const refreshCache = async () => {
    if (!canRefreshCache.value) return;
    const result = await runCacheRefresh(({ signal }) =>
      clearSystemCache(signal)
    );
    if (result.status === 'completed') window.location.reload();
    if (result.status === 'failed') ElMessage.error(result.error);
  };
  const tenantSession = computed(
    () => getToken()?.startsWith('pa_tat_') === true
  );
  const tenantSwitchVisible = ref(false);
  const tenantSwitching = ref(false);
  const tenantChoices = ref<TenantChoice[]>([]);
  const tenantChallenge = ref('');
  const selectedTenantId = ref<number>();
  let tenantSwitchGeneration: number | undefined;
  const beginTenantSwitch = async () => {
    const snapshot = getSessionSnapshot();
    const token = getToken();
    if (!token) return;
    const selection = await tenantSwitch(token);
    const current = getSessionSnapshot();
    if (
      snapshot.generation !== current.generation ||
      snapshot.token !== current.token
    )
      return;
    tenantSwitchGeneration = snapshot.generation;
    tenantChallenge.value = selection.challenge_token;
    tenantChoices.value = selection.tenants;
    selectedTenantId.value = selection.tenants[0]?.tenant_id;
    tenantSwitchVisible.value = true;
  };
  const confirmTenantSwitch = async () => {
    const challenge = tenantChallenge.value;
    const tenantId = selectedTenantId.value;
    const openingGeneration = tenantSwitchGeneration;
    if (!challenge || !tenantId || openingGeneration === undefined) return;
    tenantSwitching.value = true;
    try {
      const generation = await queueSessionCookieRequest(async () => {
        await disposeTenantState();
        assertSessionGeneration(openingGeneration);
        const authenticated = await selectTenant(challenge, tenantId);
        assertSessionGeneration(openingGeneration);
        setToken(authenticated.access_token, 'tenant-switched');
        return getSessionSnapshot().generation;
      }, openingGeneration);
      tenantSwitchVisible.value = false;
      userStore.resetInfo();
      appStore.clearServerMenu();
      tabBarStore.resetTabList();
      await userStore.info();
      if (getSessionSnapshot().generation !== generation) return;
      window.location.reload();
    } finally {
      tenantSwitching.value = false;
    }
  };
  const handleUserCommand = (command: string) => {
    emit('action', command);
    if (command === 'settings') {
      router.push({ name: 'Setting' });
      return;
    }
    if (command === 'tenant-switch') {
      beginTenantSwitch();
      return;
    }
    if (command === 'refresh-cache' && canRefreshCache.value) {
      refreshCache();
      return;
    }
    if (command === 'logout') {
      logout();
    }
  };
</script>

<style scoped>
  .account-control {
    position: relative;
    display: inline-flex;
    min-width: 0;
  }
  .account-control.wide,
  .account-label {
    width: 100%;
  }
  .email-row small {
    max-inline-size: 14ch;
  }
  .account-label small {
    margin-inline-end: 28px;
  }
  .account-copy {
    padding: 0;
    display: inline-grid;
    place-items: center;
    width: 24px;
    height: 24px;
    flex: none;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--el-text-color-secondary);
    cursor: pointer;
  }
  .account-copy:hover,
  .account-copy:focus-visible {
    color: var(--el-color-primary);
    background: var(--el-fill-color);
  }
  .sidebar-copy {
    position: absolute;
    font-size: 12px;
    inset-inline-end: 8px;
    bottom: 6px;
  }
  .identity-lines {
    flex: 1;
  }
  .email-row {
    display: flex;
    align-items: center;
    gap: 4px;
  }
  .email-row .account-copy {
    margin-inline-start: auto;
  }
  .tenant-context {
    margin: 0 8px;
    padding: 8px 4px;
    border-top: 1px solid var(--el-border-color-lighter);
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
  }
  .tenant-context span {
    flex: none;
    color: var(--el-text-color-secondary);
    font-size: 12px;
  }
  .tenant-context strong {
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    font-weight: 500;
  }

  .sidebar-account {
    display: flex;
    width: 100%;
    justify-content: center;
  }
  .account-trigger {
    display: flex;
    align-items: center;
    justify-content: center;
    border: 0;
    background: transparent;
    color: var(--el-text-color-primary);
    padding: 0;
    border-radius: 50%;
    cursor: pointer;
    font: inherit;
  }
  .sidebar-account .account-trigger {
    box-sizing: border-box;
    width: 100%;
    min-height: 56px;
    border-radius: 0;
  }
  .sidebar-account .account-trigger:focus-visible {
    outline-offset: -2px;
  }
  .account-trigger.expanded {
    justify-content: flex-start;
    gap: 8px;
    padding: 10px 12px;
  }
  .account-trigger:hover {
    background: var(--el-fill-color-light);
  }
  .account-trigger:focus-visible {
    outline: 2px solid var(--el-color-primary);
    outline-offset: 2px;
  }
  .account-label {
    display: grid;
    gap: 2px;
    min-width: 0;
    text-align: start;
  }
  .account-label small {
    font-size: 12px;
    color: var(--el-text-color-secondary);
  }
  .account-label > *,
  .account-identity strong,
  .account-identity small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .account-trigger .el-avatar,
  .account-identity .el-avatar {
    flex-shrink: 0;
    background: var(--el-color-primary-light-8);
    color: var(--el-color-primary-dark-2);
  }
  .account-identity .el-avatar {
    font-size: 11px;
  }
  :global(.tenant-account-popover .el-dropdown-menu__item) {
    display: flex;
    align-items: center;
    gap: 8px;
    line-height: 20px;
  }
  :global(.tenant-account-popover .el-dropdown-menu__item .el-icon) {
    flex: none;
    width: 15px;
    height: 15px;
    margin: 0;
    font-size: 15px;
  }
  .account-copy .el-icon {
    font-size: 12px;
  }
  .account-identity {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 8px;
    padding: 10px 4px;
    border-bottom: 1px solid var(--el-border-color-lighter);
  }
  .account-identity div {
    min-width: 0;
  }
  .account-identity strong,
  .account-identity small {
    display: block;
  }
  .account-identity small {
    color: var(--el-text-color-secondary);
  }
  :global(.tenant-account-popover.el-popper) {
    width: min(204px, 90vw);
    border-radius: 12px;
    overflow: hidden;
  }
</style>
