<template>
  <div v-if="canReadLicense" class="tenant-license">
    <el-alert
      v-if="error"
      :title="error"
      type="warning"
      :closable="false"
      show-icon
    >
      <el-button link @click="load">重新加载许可证</el-button>
    </el-alert>
    <template v-else-if="state?.licenses.length">
      <el-descriptions
        v-for="license in state.licenses"
        :key="license.id"
        :column="1"
        border
        :size="details ? 'default' : 'small'"
      >
        <el-descriptions-item label="套餐名称">
          {{ license.plan_name }} ({{ license.plan_code }})
        </el-descriptions-item>
        <el-descriptions-item label="授权状态">
          {{ labels[license.state] }}
        </el-descriptions-item>
        <el-descriptions-item label="生效时间">
          {{ displayTime(license.effective_at) }}
        </el-descriptions-item>
        <el-descriptions-item label="到期时间">
          {{
            license.expires_at ? displayTime(license.expires_at) : '长期有效'
          }}
        </el-descriptions-item>
      </el-descriptions>
      <p v-if="!hasEffectiveLicense" class="tenant-license-note">
        当前没有生效的商业套餐。基础许可证仍有效，可进入工作台和管理本人账号。
      </p>
    </template>
    <el-alert
      v-else-if="state"
      type="info"
      title="基础许可证已生效，尚未开通商业套餐"
      :closable="false"
      show-icon
    />
  </div>
</template>

<script setup lang="ts">
  import { computed, onBeforeUnmount, ref, watch } from 'vue';
  import { getTenantLicense, type TenantLicenseState } from '@/api/tenant-license';
  import { useUserStore } from '@/store';

  defineProps<{ details?: boolean }>();

  const userStore = useUserStore();
  const canReadLicense = computed(() => userStore.canReadTenantLicense());
  const state = ref<TenantLicenseState>();
  const hasEffectiveLicense = computed(() => state.value?.licenses.some((row) => row.effective));
  const error = ref('');
  const labels = {
    active: '生效中',
    suspended: '已暂停',
    upcoming: '未生效',
    expired: '已到期',
  };
  let controller: AbortController | null = null;
  function displayTime(value: string) {
    return new Date(value).toLocaleString();
  }
  async function load() {
    controller?.abort();
    const current = new AbortController();
    controller = current;
    error.value = '';
    try {
      const result = await getTenantLicense(current.signal);
      if (current.signal.aborted) return;
      state.value = result;
    } catch (cause) {
      if (!current.signal.aborted)
        error.value = cause instanceof Error ? cause.message : '无法加载许可证';
    }
  }
  watch(
    canReadLicense,
    (allowed) => {
      if (allowed) {
        void load();
        return;
      }
      controller?.abort();
      state.value = undefined;
      error.value = '';
    },
    { immediate: true }
  );
  onBeforeUnmount(() => {
    controller?.abort();
  });
</script>

<style scoped>
  .tenant-license {
    min-width: 0;
  }
  .tenant-license :deep(.el-descriptions + .el-descriptions) {
    margin-top: 12px;
  }
  .tenant-license-note {
    margin: 12px 0 4px;
    color: var(--el-text-color-secondary);
  }
  .tenant-license :deep(.el-alert) {
    align-items: flex-start;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 10px;
    padding: 14px 18px;
  }
  @media (max-width: 768px) {
    .tenant-license :deep(.el-alert) {
      padding: 12px;
    }
  }
</style>
