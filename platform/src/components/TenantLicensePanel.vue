<template>
  <section v-loading="loading">
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <div class="toolbar">
      <el-button :disabled="saving || loading" @click="load">刷新套餐授权</el-button>
      <el-button v-if="canManage && detail" type="primary" @click="open(null)">新增套餐授权</el-button>
    </div>
    <template v-if="detail">
      <h3>套餐授权记录（{{ detail.licenses.length }}）</h3>
      <el-table :data="detail.licenses" row-key="id" empty-text="暂无套餐授权">
        <el-table-column type="expand">
          <template #default="{ row }">
            <h4>本笔授权的套餐菜单</h4>
            <el-tree :data="menuTrees.byPlan.get(row.plan_id) ?? []" node-key="id" empty-text="该套餐未授权菜单" />
          </template>
        </el-table-column>
        <el-table-column prop="id" label="授权编号" width="90" />
        <el-table-column label="套餐" min-width="140">
          <template #default="{ row }">{{ row.plan_name }}（{{ row.plan_code }}）</template>
        </el-table-column>
        <el-table-column label="状态" width="84">
          <template #default="{ row }">{{ stateLabels[row.state as TenantLicense['state']] }}</template>
        </el-table-column>
        <el-table-column label="有效期" min-width="180">
          <template #default="{ row }">
            {{ displayTime(row.effective_at) }} 至 {{ row.expires_at ? displayTime(row.expires_at) : '长期有效' }}
          </template>
        </el-table-column>
        <el-table-column v-if="canManage" label="操作" width="72">
          <template #default="{ row }"><el-button link type="primary" @click="open(row)">编辑</el-button></template>
        </el-table-column>
      </el-table>
      <h3>当前生效授权的菜单</h3>
      <el-tree :data="menuTrees.effective" node-key="id" empty-text="暂无生效的套餐菜单授权" />
    </template>
    <el-dialog
      class="platform-dialog"
      v-model="visible"
      :title="editing ? '编辑套餐授权 #' + editing.id : '新增套餐授权'"
      :show-close="!saving"
      :close-on-press-escape="!saving"
      width="min(600px, 94vw)"
      :close-on-click-modal="false"
    >
      <el-alert
        v-if="formError"
        :title="formError"
        type="error"
        :closable="false"
      />
      <el-form label-position="top" @submit.prevent="save">
        <el-form-item label="套餐"
          ><el-select v-model="form.plan_id" filterable style="width: 100%"
            ><el-option
              v-for="item in plans"
              :key="item.id"
              :value="item.id"
              :label="`${item.name} (${item.code})${
                item.status === 'inactive' ? ' · 已停售' : ''
              }`"
              :disabled="
                item.status === 'inactive' && item.id !== editing?.plan_id
              " /></el-select
        ></el-form-item>
        <el-form-item label="套餐授权状态"
          ><el-select v-model="form.status"
            ><el-option
              label="启用（还需在有效期内）"
              value="active" /><el-option
              label="暂停"
              value="suspended" /></el-select
        ></el-form-item>
        <el-form-item label="生效时间（当前时区）"
          ><el-date-picker v-model="form.effective_at" type="datetime"
        /></el-form-item>
        <el-form-item label="到期时间（留空为长期有效）"
          ><el-date-picker v-model="form.expires_at" type="datetime" clearable
        /></el-form-item>
        <el-form-item label="变更原因"
          ><el-input
            v-model="form.change_reason"
            type="textarea"
            maxlength="500"
        /></el-form-item>
      </el-form>
      <p
        >保存后仍需在租户后台给具体成员授权。停售套餐只能保留当前引用，不能新开通。</p
      >
      <template #footer
        ><el-button :disabled="saving" @click="visible = false">取消</el-button
        ><el-button
          type="primary"
          :loading="saving"
          :disabled="catalogLoading || !!catalogError"
          @click="save"
          >保存套餐授权</el-button
        ></template
      >
    </el-dialog>
  </section>
</template>

<script setup lang="ts">
  import { useAsyncAction } from '@peanut-admin/vue';
  import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
  import { ElMessage } from 'element-plus';
  import { api } from '../api/platform';
  import type { Plan, TenantLicense } from '../api/tenant-license';

  const props = defineProps<{ tenantId: number; canManage: boolean }>();
  const emit = defineEmits<{ (event: 'saved'): void; (event: 'modules', keys: string[]): void }>();
  type Detail = Awaited<ReturnType<typeof api.tenantLicense>>;
  type Menu = Detail['menus'][number];
  type Branch = { id: number; label: string; children: Branch[] };
  const detail = ref<Detail | null>(null);
  const editing = ref<TenantLicense | null>(null);
  let afterLicenseId = 0;
  const menuTrees = computed(() => {
    const menus = detail.value?.menus ?? [];
    const catalog = new Map(menus.map((menu) => [menu.key, menu]));
    function tree(ids: Set<number>) {
      const nodes = new Map<string, Branch>();
      for (const menu of menus) {
        if (!ids.has(menu.id)) continue;
        let item: Menu | undefined = menu;
        while (item && !nodes.has(item.key)) {
          nodes.set(item.key, {
            id: item.id, label: ids.has(item.id) ? item.name : item.name + '（仅作分组）', children: [],
          });
          item = item.parent_key ? catalog.get(item.parent_key) : undefined;
        }
      }
      const roots: Branch[] = [];
      for (const menu of menus) {
        const node = nodes.get(menu.key);
        if (!node) continue;
        const parent = menu.parent_key ? nodes.get(menu.parent_key) : undefined;
        (parent?.children ?? roots).push(node);
      }
      return roots;
    }
    const effectivePlans = new Set(detail.value?.licenses.filter((row) => row.effective).map((row) => row.plan_id));
    const effectiveIds = new Set<number>();
    const byPlan = new Map<number, Branch[]>();
    for (const { plan_id, menu_ids } of detail.value?.plan_menu_ids ?? []) {
      byPlan.set(plan_id, tree(new Set(menu_ids)));
      if (effectivePlans.has(plan_id)) menu_ids.forEach((id) => effectiveIds.add(id));
    }
    return { byPlan, effective: tree(effectiveIds) };
  });
  const plans = ref<Plan[]>([]);
  const visible = ref(false);
  const formError = ref('');
  let request = 0;
  const form = reactive({
    plan_id: null as number | null,
    status: 'active' as TenantLicense['status'],
    effective_at: null as Date | null,
    expires_at: null as Date | null,
    change_reason: '',
  });
  const stateLabels = {
    active: '生效中',
    suspended: '已暂停',
    upcoming: '未生效',
    expired: '已到期',
  };
  function displayTime(value: string) {
    return new Date(value).toLocaleString();
  }
  function message(cause: unknown) {
    return cause instanceof Error ? cause.message : '请求失败';
  }
  const { loading, error, run: fetchLicense, cancel: cancelLoad } = useAsyncAction(message);
  const {
    loading: catalogLoading,
    error: catalogError,
    run: fetchPlans,
    cancel: cancelCatalog,
  } = useAsyncAction(message);
  const { loading: saving, run: runSave } = useAsyncAction(message);

  async function load() {
    const current = ++request;
    const tenantId = props.tenantId;
    cancelLoad();
    detail.value = null;
    const result = await fetchLicense(({ signal }) => api.tenantLicense(tenantId, signal));
    if (current !== request || result.status !== 'completed') return;
    detail.value = result.data;
  }
  async function open(row: TenantLicense | null) {
    if (!props.canManage || !detail.value || saving.value) return;
    editing.value = row;
    afterLicenseId = detail.value.licenses.reduce((last, item) => Math.max(last, item.id), 0);
    const current = request;
    plans.value = [];
    Object.assign(form, {
      plan_id: row?.plan_id || null,
      status: row?.status || 'active',
      effective_at: row ? new Date(row.effective_at) : new Date(),
      expires_at: row?.expires_at ? new Date(row.expires_at) : null,
      change_reason: '',
    });
    visible.value = true;
    formError.value = '';
    cancelCatalog();
    const result = await fetchPlans(async () => {
      const rows: Plan[] = [];
      for (let page = 1; ; page += 1) {
        const result = await api.plans(page);
        rows.push(...result.lists);
        if (rows.length >= result.count) break;
        if (!result.lists.length) throw new Error('套餐目录分页不完整');
      }
      return rows;
    });
    if (current !== request) return;
    if (result.status === 'completed') plans.value = result.data;
    if (result.status === 'failed') formError.value = result.error;
  }
  async function save() {
    if (!props.canManage || saving.value || catalogLoading.value || catalogError.value) return;
    const reason = form.change_reason.trim();
    const { plan_id, effective_at, expires_at, status } = form;
    if (!reason || !plan_id || !effective_at) {
      formError.value = '请选择套餐、生效时间并填写变更原因';
      return;
    }
    if (expires_at && expires_at <= effective_at) {
      formError.value = '到期时间须晚于生效时间';
      return;
    }
    const expires = expires_at?.toISOString() ?? null;
    const current = request;
    const tenant_id = props.tenantId;
    const target = editing.value
      ? { license_id: editing.value.id, expected_revision: editing.value.revision }
      : { after_license_id: afterLicenseId, expected_revision: 0 };
    formError.value = '';
    const result = await runSave(() =>
      api.saveTenantLicense({
        tenant_id, plan_id, status,
        effective_at: effective_at.toISOString(), expires_at: expires,
        ...target, change_reason: reason,
      })
    );
    if (current !== request) return;
    if (result.status === 'failed') formError.value = result.error;
    if (result.status === 'completed') {
      detail.value = result.data;
      visible.value = false;
      ElMessage.success('套餐授权已保存');
      emit('saved');
    }
  }
  watch(
    () => props.tenantId,
    () => {
      visible.value = false;
      cancelCatalog();
      editing.value = null;
      void load();
    },
    { immediate: true }
  );
  onBeforeUnmount(() => {
    request += 1;
    cancelLoad();
    cancelCatalog();
  });
</script>
