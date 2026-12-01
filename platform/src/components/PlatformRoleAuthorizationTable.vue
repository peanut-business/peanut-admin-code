<template>
  <section class="platform-list-panel">
    <PageToolbar label="角色授权筛选" class="pa-page-query">
      <el-select v-model="scope" aria-label="角色归属" style="width: min(20rem, 100%)" @change="filterChanged">
        <el-option label="全部角色" value="all" />
        <el-option label="平台级" value="platform" />
        <el-option label="租户公共角色" value="public" />
        <el-option v-if="canReadTenant && canListTenants" label="指定租户" value="tenant" />
      </el-select>
      <el-select
        v-if="scope === 'tenant'"
        v-model="tenantId"
        filterable
        aria-label="归属租户"
        placeholder="选择租户"
        :loading="loadingTenants"
        style="width: min(20rem, 100%)"
        @change="filterChanged"
      >
        <el-option v-for="tenant in tenants" :key="tenant.id" :label="tenant.display_name" :value="String(tenant.id)" />
      </el-select>
    </PageToolbar>
    <el-alert v-if="error || tenantError" :title="error || tenantError || ''" type="error" :closable="false" show-icon>
      <el-button link @click="reload">重试</el-button>
    </el-alert>
    <el-table v-loading="loading" :data="rows" :row-key="rowKey" class="pa-page-table" empty-text="暂无角色">
      <el-table-column prop="name" label="角色名称" min-width="160" />
      <el-table-column prop="key" label="角色标识" min-width="180" />
      <el-table-column label="归属" min-width="160">
        <template #default="{ row }">{{ scopeLabel(row) }}</template>
      </el-table-column>
      <el-table-column label="来源" width="105">
        <template #default="{ row }">{{ row.is_builtin ? '系统内置' : '自建' }}</template>
      </el-table-column>
      <el-table-column label="状态" width="105">
        <template #default="{ row }">{{ row.status === 'active' ? '启用' : '已归档' }}</template>
      </el-table-column>
      <el-table-column label="操作" width="132" fixed="right">
        <template #default="{ row }">
          <el-button v-if="canRead(row)" type="primary" link @click="selected = row">角色授权菜单</el-button>
          <el-tooltip v-else-if="row.scope === 'public' && row.key !== memberRoleKey" :content="row.description ?? ''">
            <span>固定规则</span>
          </el-tooltip>
        </template>
      </el-table-column>
    </el-table>
    <el-pagination
      v-if="total > pageSize"
      v-model:current-page="page"
      :page-size="pageSize"
      :total="total"
      layout="prev, pager, next, total"
      @current-change="load"
    />
    <el-dialog
      class="platform-dialog"
      :model-value="!!selected"
      :title="selected ? `${selected.name} · ${scopeLabel(selected)}` : '角色授权菜单'"
      :close-on-click-modal="false"
      width="min(900px, 96vw)"
      align-center
      destroy-on-close
      @update:model-value="selected = undefined"
    >
      <template v-if="selected">
        <el-alert
          v-if="selected.scope === 'platform' && authorizationSource !== 'direct'"
          title="平台的菜单与接口授权尚未启用。"
          type="info"
          :closable="false"
        />
        <PlatformRoleNodesPanel
          v-else
          :key="rowKey(selected)"
          :role-id="selected.id"
          :public-member="selected.scope === 'public'"
          :tenant-id="selected.tenant_id"
          :can-write="selected.status === 'active' && canWrite(selected)"
          @saved="emit('saved')"
        />
      </template>
    </el-dialog>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, ref } from 'vue';
  import { useAsyncAction } from '@peanut-admin/vue';
  import { PageToolbar } from '@peanut-admin/ui-vue';
  import { api, type PlatformRoleAuthorizationRow, type Tenant } from '../api/platform';
  import {
    platformRoleNodeSave, platformRoleNodesRead, platformTenantRoleNodesRead,
    platformTenantPublicRoleNodesRead, platformTenantPublicRoleNodesSave,
    platformTenantsPage,
  } from '../core/platform-shell-definitions';
  import PlatformRoleNodesPanel from './PlatformRoleNodesPanel.vue';

  const props = defineProps<{
    canApi: (method: string, path: string) => boolean;
    authorizationSource: 'legacy' | 'direct';
    initialRoleId?: number;
  }>();
  const emit = defineEmits<{ saved: []; initialRoleRead: [] }>();
  const pageSize = 100;
  const memberRoleKey = 'core.tenant-member';
  const rows = ref<PlatformRoleAuthorizationRow[]>([]);
  const tenants = ref<Tenant[]>([]);
  const tenantId = ref<string>();
  const scope = ref<'all' | 'platform' | 'public' | 'tenant'>('all');
  const page = ref(1);
  const total = ref(0);
  const selected = ref<PlatformRoleAuthorizationRow>();
  const errorMessage = (cause: unknown) => cause instanceof Error ? cause.message : '角色目录读取失败。';
  const { loading, error, run, cancel } = useAsyncAction(errorMessage);
  const { loading: loadingTenants, error: tenantError, run: readTenants } = useAsyncAction(errorMessage);
  const canReadTenant = computed(() => props.canApi(...platformTenantRoleNodesRead.endpoints[0]));
  const canListTenants = computed(() => props.canApi(...platformTenantsPage.endpoints[0]));

  const rowKey = (row: PlatformRoleAuthorizationRow) => `${row.scope}:${row.tenant_id ?? ''}:${row.id}`;
  const scopeLabel = (row: PlatformRoleAuthorizationRow) => row.scope === 'public'
    ? '租户公共角色'
    : row.tenant_name ?? '平台级';
  function canRead(row: PlatformRoleAuthorizationRow) {
    if (row.scope === 'public') {
      return row.key === memberRoleKey && props.canApi(...platformTenantPublicRoleNodesRead.endpoints[0]);
    }
    return row.scope === 'tenant' ? canReadTenant.value : props.canApi(...platformRoleNodesRead.endpoints[0]);
  }
  function canWrite(row: PlatformRoleAuthorizationRow) {
    if (row.scope === 'public') return props.canApi(...platformTenantPublicRoleNodesSave.endpoints[0]);
    return row.scope === 'platform' && props.canApi(...platformRoleNodeSave.endpoints[0]);
  }

  async function load() {
    if (scope.value === 'tenant' && !tenantId.value) {
      cancel();
      rows.value = [];
      total.value = 0;
      return;
    }
    const params = { scope: scope.value, page: page.value, ...(scope.value === 'tenant' ? { tenant_id: tenantId.value } : {}) };
    const result = await run(({ signal }) => api.roleAuthorizationRows(params, signal));
    if (result.status !== 'completed') return;
    rows.value = result.data.items;
    total.value = result.data.total;
  }

  async function loadTenantChoices() {
    if (!canReadTenant.value || !canListTenants.value || loadingTenants.value) return;
    const result = await readTenants(async ({ signal }) => {
      const first = await api.tenants(1);
      const items = [...first.lists];
      for (let current = 2; current <= Math.ceil(first.count / pageSize) && !signal.aborted; current += 1) {
        items.push(...(await api.tenants(current)).lists);
      }
      return items;
    });
    if (result.status === 'completed') tenants.value = result.data;
  }

  function filterChanged() {
    page.value = 1;
    selected.value = undefined;
    if (scope.value === 'tenant' && !tenants.value.length) void loadTenantChoices();
    void load();
  }

  async function reload() {
    if (tenantError.value) void loadTenantChoices();
    await load();
  }

  onMounted(async () => {
    await load();
    const initial = props.initialRoleId && rows.value.find((row) => row.scope === 'platform' && row.id === String(props.initialRoleId));
    if (initial && canRead(initial)) selected.value = initial;
    if (props.initialRoleId) emit('initialRoleRead');
  });
</script>
