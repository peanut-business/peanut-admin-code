<template>
  <section class="platform-list-panel" aria-label="租户套餐授权列表">
    <el-alert v-if="listError" :title="listError" type="error" :closable="false">
      <el-button link type="primary" @click="refresh">重试</el-button>
    </el-alert>
    <el-table
      v-loading="loadingList"
      class="pa-page-table"
      :data="rows"
      row-key="tenant_id"
      :empty-text="listError ? '套餐授权列表加载失败' : '暂无租户'"
    >
      <el-table-column label="租户" min-width="180">
        <template #default="{ row }">
          <el-button class="platform-table-link" link type="primary" aria-haspopup="dialog" :title="row.tenant_name" @click="open(row)">{{ row.tenant_name }}</el-button>
          <div class="text-secondary">{{ row.tenant_code }}</div>
        </template>
      </el-table-column>
      <el-table-column prop="license_count" label="授权笔数" width="96" />
      <el-table-column label="代表套餐" min-width="160" show-overflow-tooltip>
        <template #default="{ row }">{{ row.license?.plan_name ?? '—' }}</template>
      </el-table-column>
      <el-table-column label="生效时间" width="160">
        <template #default="{ row }">{{ time(row.license?.effective_at) }}</template>
      </el-table-column>
      <el-table-column label="到期时间" width="160">
        <template #default="{ row }">{{ row.license && !row.license.expires_at ? '长期有效' : time(row.license?.expires_at) }}</template>
      </el-table-column>
      <el-table-column label="状态" width="96" fixed="right">
        <template #default="{ row }">
          <el-tag :type="row.license?.state === 'active' ? 'success' : row.license?.state === 'upcoming' ? 'warning' : 'info'">
            {{ row.license ? licenseStates[row.license.state as keyof typeof licenseStates] : '未开通' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="首次开通时间" width="170">
        <template #default="{ row }">{{ time(row.opened_at) }}</template>
      </el-table-column>
    </el-table>
    <div v-if="total > 20" class="pa-page-pagination">
      <el-pagination
        v-model:current-page="page"
        :page-size="20"
        :total="total"
        :disabled="loadingList"
        layout="prev, pager, next, total"
        @current-change="refresh"
      />
    </div>
  </section>

  <el-drawer
    :model-value="selected !== null"
    :title="selected?.tenant_name ? selected.tenant_name + ' · 套餐授权' : '套餐授权'"
    direction="rtl"
    size="min(800px, 100vw)"
    destroy-on-close
    @update:model-value="handleDrawerVisibility"
  >
    <template v-if="selected">
      <TenantLicensePanel
        :key="selected.tenant_id"
        :tenant-id="selected.tenant_id"
        :can-manage="canManage"
        @saved="refreshAfterSave"
      />
    </template>
  </el-drawer>
</template>

<script setup lang="ts">
  import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
  import { useAsyncAction } from '@peanut-admin/vue';
  import { api, type Tenant } from '../api/platform';
  import TenantLicensePanel from './TenantLicensePanel.vue';

  type LicensePage = Awaited<ReturnType<typeof api.tenantLicenses>>;
  type TenantSelection = Pick<LicensePage['lists'][number], 'tenant_id' | 'tenant_name'>;
  const props = defineProps<{ initialTenant: Tenant | null; canManage: boolean }>();
  const rows = ref<LicensePage['lists']>([]);
  const selected = ref<TenantSelection | null>(null);
  const page = ref(1);
  const total = ref(0);
  const licenseStates = { active: '生效中', upcoming: '未生效', expired: '已到期', suspended: '已暂停' };
  const message = (cause: unknown) => cause instanceof Error ? cause.message : '请求失败';
  const { loading: loadingList, error: listError, run: runList, cancel: cancelList } = useAsyncAction(message);

  const time = (value?: string | null) => value ? new Date(value).toLocaleString() : '—';
  async function refresh() {
    if (loadingList.value) return;
    const result = await runList(({ signal }) => api.tenantLicenses(page.value, signal));
    if (result.status !== 'completed') return;
    rows.value = result.data.lists;
    total.value = result.data.count;
  }
  function refreshAfterSave() {
    cancelList();
    return refresh();
  }
  function handleDrawerVisibility(visible: boolean) {
    if (!visible) close();
  }
  function close() {
    selected.value = null;
  }
  function open(tenant: TenantSelection) {
    close();
    selected.value = { tenant_id: tenant.tenant_id, tenant_name: tenant.tenant_name };
  }
  watch(() => props.initialTenant, (tenant) => {
    if (tenant) open({ tenant_id: Number(tenant.id), tenant_name: tenant.display_name });
  }, { immediate: true });
  onMounted(refresh);
  onBeforeUnmount(() => {
    cancelList();
  });
  defineExpose({ refresh });
</script>
