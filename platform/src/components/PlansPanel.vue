<template>
    <PageHeader>
      <h1>{{ title }}</h1>
      <p class="pa-page-header__description">套餐定义租户可用的菜单与操作。停售套餐已签发的许可证仍按期限生效。</p>
      <template #actions>
        <el-button
          v-if="canCreate"
          type="primary"
          :disabled="loading"
          @click="open()"
        >{{ platformPlanActions.create.label }}</el-button>
      </template>
    </PageHeader>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <section v-loading="loading" class="platform-list-panel">
      <div class="pa-page-results-toolbar">
        <span>套餐列表</span>
        <el-dropdown trigger="click" :disabled="loading" @command="runListAction">
          <el-button>列表操作</el-button>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item command="refresh">刷新列表</el-dropdown-item>
              <el-dropdown-item v-if="error" command="retry">重试</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </div>
      <el-table class="pa-page-table"
        :data="plans"
        :empty-text="
          error ? '套餐列表加载失败' : loading ? '正在加载套餐…' : '尚未创建套餐'
        "
      >
        <el-table-column prop="code" label="编码" min-width="180" show-overflow-tooltip />
        <el-table-column prop="name" label="名称" min-width="180" show-overflow-tooltip />
        <el-table-column label="状态" width="96"
          ><template #default="{ row }">{{
            row.status === 'active' ? '在售' : '停售'
          }}</template></el-table-column
        >
        <el-table-column label="关联菜单" width="100">
          <template #default="{ row }">{{ row.menu_count === undefined ? '—' : row.menu_count + ' 项' }}</template>
        </el-table-column>
        <el-table-column v-if="canUpdate" label="操作" width="160" fixed="right"
          ><template #default="{ row }"
            ><el-button link type="primary" @click="open(row)"
              >{{ platformPlanActions.update.label }}</el-button
            >
            <el-button link type="primary" @click="menuPlan = row">配置菜单</el-button>
          </template
          ></el-table-column
        >
        <template #empty><el-empty :image-size="64" :description="
          error ? '套餐列表加载失败' : loading ? '正在加载套餐…' : '尚未创建套餐'
        " /></template>
      </el-table>
    </section>
    <el-pagination
      :current-page="page"
      :page-size="100"
      :total="total"
      layout="prev, pager, next, total"
      @current-change="changePage"
    />
    <el-dialog
      class="platform-dialog"
      v-model="visible"
      :title="editing ? '编辑套餐' : '新建套餐'"
      width="min(760px, 94vw)"
      align-center
      :close-on-click-modal="false"
    >
      <el-alert
        v-if="formError"
        :title="formError"
        type="error"
        :closable="false"
      />
      <el-form
        label-position="top"
        @submit.prevent="save"
      >
        <el-form-item label="编码"
          ><el-input v-model="form.code" :disabled="!!editing" maxlength="64"
        /></el-form-item>
        <el-form-item label="名称"
          ><el-input v-model="form.name" maxlength="160"
        /></el-form-item>
        <el-form-item v-if="editing" label="销售状态"
          ><el-select v-model="form.status"
            ><el-option label="在售" value="active" /><el-option
              label="停售（现有许可证继续按期限生效）"
              value="inactive" /></el-select
        ></el-form-item>
        <el-form-item label="变更原因"
          ><el-input
            v-model="form.change_reason"
            type="textarea"
            maxlength="500"
        /></el-form-item>
      </el-form>
      <template #footer
        ><el-button :disabled="saving" @click="visible = false">取消</el-button
        ><el-button
          type="primary"
          :loading="saving"
          :disabled="loading"
          @click="save"
          >保存</el-button
        ></template
      >
    </el-dialog>
    <PlanMenuEntitlementsDialog v-model="menuPlan" @saved="load()" />
</template>

<script setup lang="ts">
  import { PageHeader } from '@peanut-admin/ui-vue';
  import { useAsyncAction, useAsyncList } from '@peanut-admin/vue';
  import { computed, onMounted, reactive, ref, toRef } from 'vue';
  import { ElMessage } from 'element-plus';
  import { api } from '../api/platform';
  import PlanMenuEntitlementsDialog from './PlanMenuEntitlementsDialog.vue';
  import type { Plan } from '../api/tenant-license';
  import { platformPlanActions } from '../core/platform-shell-definitions';

  const props = defineProps<{
    title: string;
    canApi: (method: string, path: string) => boolean;
  }>();
  const canCreate = computed(() => props.canApi(...platformPlanActions.create.endpoints[0]));
  const canUpdate = computed(() => props.canApi(...platformPlanActions.update.endpoints[0]));
  const formError = ref('');
  const visible = ref(false);
  const editing = ref<Plan | null>(null);
  const menuPlan = ref<{ id: number; name: string } | null>(null);
  const form = reactive({
    code: '',
    name: '',
    status: 'active' as Plan['status'],
    change_reason: '',
  });
  function message(cause: unknown) {
    return cause instanceof Error ? cause.message : '请求失败';
  }
  const {
    items: plans,
    pagination,
    loading,
    error,
    load: loadPage,
    reload: load,
  } = useAsyncList({
    initialFilters: {},
    initialPageSize: 100,
    errorMessage: message,
    load: async ({ page, pageSize }) => {
      const result = await api.plans(page);
      return { items: result.lists, total: result.count, page, pageSize };
    },
  });
  const page = toRef(pagination, 'page');
  const total = toRef(pagination, 'total');
  const { loading: saving, run: runSave } = useAsyncAction(message);

  function open(plan?: Plan) {
    if (plan ? !canUpdate.value : !canCreate.value) return;
    editing.value = plan || null;
    Object.assign(form, {
      code: plan?.code || '',
      name: plan?.name || '',
      status: plan?.status || 'active',
      change_reason: '',
    });
    formError.value = '';
    visible.value = true;
  }
  async function save() {
    if (saving.value || (editing.value ? !canUpdate.value : !canCreate.value)) return;
    if (!form.code.trim() || !form.name.trim() || !form.change_reason.trim()) {
      formError.value = '请填写编码、名称及变更原因';
      return;
    }
    formError.value = '';
    const result = await runSave(async () => {
      const details = {
        name: form.name.trim(),
        change_reason: form.change_reason.trim(),
      };
      if (editing.value)
        await api.updatePlan({
          ...details,
          id: editing.value.id,
          expected_revision: editing.value.revision,
          status: form.status,
        });
      else await api.createPlan({ ...details, code: form.code.trim() });
      visible.value = false;
      ElMessage.success('套餐已保存');
      await load();
    });
    if (result.status === 'failed') formError.value = result.error;
  }
  function changePage(value: number) {
    void loadPage(value);
  }
  function runListAction(command: 'refresh' | 'retry') {
    if (command === 'retry') retryPage();
    else void load();
  }
  function retryPage() {
    void loadPage(pagination.page);
  }
  onMounted(() => {
    void load();
  });
</script>
