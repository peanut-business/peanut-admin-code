<template>
  <PageContent class="pa-list-page">
    <PageHeader>
      <h1>{{ $t('menu.system.dept') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('systemDept.page.description') }}
      </p>
      <template #actions>
        <el-button
          v-permission="['core.department.create']"
          type="primary"
          @click="handleAdd()"
        >
          <template #icon><Plus /></template>
          {{ $t('systemDept.operation.create') }}
        </el-button>
      </template>
    </PageHeader>
    <el-card class="general-card">
      <PageToolbar
        class="pa-page-query"
        :label="$t('systemDept.operation.search')"
      >
        <el-form
          class="pa-page-filters"
          :model="queryParams"
          label-position="left"
          @submit.prevent="fetchData"
        >
          <el-form-item prop="name" :label="$t('systemDept.search.name')">
            <el-input
              v-model="queryParams.name"
              :placeholder="$t('systemDept.search.name.placeholder')"
              clearable
            />
          </el-form-item>
          <el-form-item prop="status" :label="$t('systemDept.search.status')">
            <el-select
              v-model="queryParams.status"
              :placeholder="$t('systemDept.search.status.all')"
              clearable
            >
              <el-option :value="1" :label="$t('systemDept.status.normal')">{{
                $t('systemDept.status.normal')
              }}</el-option>
              <el-option :value="0" :label="$t('systemDept.status.disabled')">{{
                $t('systemDept.status.disabled')
              }}</el-option>
            </el-select>
          </el-form-item>
          <el-form-item class="pa-page-filters__actions" label-width="0">
            <el-space>
              <el-button type="primary" native-type="submit">
                {{ $t('systemDept.operation.search') }}
              </el-button>
              <el-button @click="resetQuery">
                {{ $t('systemDept.operation.reset') }}
              </el-button>
            </el-space>
          </el-form-item>
        </el-form>
      </PageToolbar>
      <TableResultsToolbar>
        <template #hint>
          <span aria-live="polite">
            <template v-if="loading">{{ $t('systemDept.results.loading') }}</template>
            <template v-else-if="isSearch && !directory.error.value">
              {{ $t('systemDept.results.matches', { count: directory.pages.value[0]?.count ?? 0 }) }}
            </template>
            <template v-else-if="!directory.error.value">
              {{ $t('systemDept.results.hint') }}
            </template>
          </span>
        </template>
        <template #actions>
          <TableActionsMenu :label="$t('systemDept.results.actions')" @command="fetchData">
            <el-dropdown-item command="refresh">
              {{ $t('systemDept.results.refresh') }}
            </el-dropdown-item>
          </TableActionsMenu>
        </template>
      </TableResultsToolbar>
      <el-alert
        v-if="directory.error.value && !loading"
        class="pa-page-list-error"
        :title="directory.error.value"
        type="error"
        :closable="false"
        show-icon
      >
        <el-button link type="danger" @click="fetchData">
          {{ $t('page.retry') }}
        </el-button>
      </el-alert>
      <el-table
        v-if="!directory.error.value || directory.tree.value.length"
        :key="tableRevision"
        ref="departmentTable"
        v-loading="loading"
        class="pa-page-table"
        row-key="id"
        :data="isSearch ? directory.tree.value : rootDepartments"
        :lazy="!isSearch"
        :load="loadBranch"
        :default-expand-all="isSearch"
        scrollbar-tabindex="0"
        aria-label="部门列表；可水平滚动查看全部列和操作"
        :tree-props="{ children: 'children', hasChildren: 'hasChildren' }"
      >
        <el-table-column
          prop="name"
          :label="$t('systemDept.columns.name')"
          min-width="220"
        >
          <template #default="{ row }">
            <span :title="row.name">{{ row.name }}</span>
            <span v-if="row.structuralOnly">（路径）</span>
            <el-button
              v-if="!isSearch && directory.pages.value[row.id]?.hasMore"
              link
              @click="loadMoreChildren(row.id)"
              >加载下一页</el-button
            >
          </template>
        </el-table-column>
        <el-table-column :label="$t('systemDept.columns.status')" width="110">
          <template #default="{ row }">
            <el-tag :type="row.status === 1 ? 'success' : 'danger'">{{
              row.status_desc
            }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column
          prop="sort"
          :label="$t('systemDept.columns.sort')"
          width="100"
        />
        <el-table-column
          :label="$t('systemDept.columns.updateTime')"
          width="180"
        >
          <template #default="{ row }">{{
            formatTime(row.update_time)
          }}</template>
        </el-table-column>
        <el-table-column
          :label="$t('systemDept.columns.operations')"
          width="220"
        >
          <template #default="{ row }">
            <el-space v-if="!row.structuralOnly">
              <el-button
                v-permission="['core.department.create']"
                link
                size="small"
                @click="handleAdd(row)"
                >{{ $t('systemDept.operation.addChild') }}</el-button
              >
              <el-button
                v-if="canEditRecord()"
                link
                size="small"
                @click="handleEdit(row)"
                >{{ $t('systemDept.operation.edit') }}</el-button
              >
              <el-popconfirm
                :title="$t('systemDept.delete.confirm')"
                @confirm="handleDelete(row)"
              >
                <template #reference>
                  <el-button
                    v-permission="['core.department.archive']"
                    link
                    type="danger"
                    size="small"
                    >{{ $t('systemDept.operation.delete') }}</el-button
                  >
                </template>
              </el-popconfirm>
            </el-space>
          </template>
        </el-table-column>
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
      <div v-if="directory.pages.value[0]?.hasMore" class="pa-page-pagination">
        <el-button
          :loading="directory.busy.value[0]"
          @click="directory.read(0, true)"
        >{{ $t('systemDept.results.more') }}</el-button>
      </div>
    </el-card>

    <el-dialog
      v-model="modalVisible"
      class="pa-page-form-dialog"
      width="min(680px, calc(100vw - 24px))"
      align-center
      :title="
        isEdit
          ? $t('systemDept.modal.editTitle')
          : $t('systemDept.modal.addTitle')
      "
      :close-on-click-modal="false"
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-position="top">
        <el-form-item prop="pid" :label="$t('systemDept.field.pid')">
          <DepartmentPicker
            :key="pickerRevision"
            v-model="form.pid"
            :root-label="$t('systemDept.field.pid.root')"
            :disabled="isRootDepartmentEdit || (isEdit && !canMoveDepartment)"
          />
        </el-form-item>
        <el-form-item prop="name" :label="$t('systemDept.field.name')">
          <el-input
            v-model="form.name"
            maxlength="30"
            :placeholder="$t('systemDept.field.name.placeholder')"
          />
        </el-form-item>
        <el-form-item label="部门标识">
          <el-input
            v-model="form.code"
            :disabled="isEdit"
            maxlength="128"
            placeholder="留空时自动生成；工作流按此标识查找部门"
          />
        </el-form-item>
        <el-form-item v-if="isEdit" label="绑定负责人（本租户有效成员）">
          <el-select
            :model-value="form.leader_member_id"
            clearable
            filterable
            remote
            :remote-method="searchLeaders"
            :loading="leaderLoading"
            @update:model-value="form.leader_member_id = $event || null"
          >
            <el-option
              v-if="
                form.leader_member_id &&
                !leaderCandidates.some(
                  (item) => item.id === form.leader_member_id
                )
              "
              :value="form.leader_member_id"
              :label="`已绑定成员 #${form.leader_member_id}`"
            />
            <el-option
              v-for="candidate in leaderCandidates"
              :key="candidate.id"
              :value="candidate.id"
              :label="candidate.name"
            />
          </el-select>
          <el-button
            v-if="leaderHasMore"
            link
            :loading="leaderLoading"
            @click="loadLeaders(true)"
            >加载更多成员</el-button
          >
          <div
            >绑定用于工作流分配；清空后不再提供部门负责人。联系人文字不会自动绑定账号。</div
          >
        </el-form-item>
        <div v-else>先保存部门并为其分配成员，再编辑绑定负责人。</div>
        <el-form-item prop="leader" :label="$t('systemDept.field.leader')">
          <el-input
            v-model="form.leader"
            maxlength="30"
            :placeholder="$t('systemDept.field.leader.placeholder')"
          />
        </el-form-item>
        <el-form-item prop="mobile" :label="$t('systemDept.field.mobile')">
          <el-input
            v-model="form.mobile"
            :placeholder="$t('systemDept.field.mobile.placeholder')"
          />
        </el-form-item>
        <el-form-item prop="sort" :label="$t('systemDept.field.sort')">
          <el-input-number
            v-model="form.sort"
            :min="0"
            :max="9999"
            style="width: 160px"
          />
        </el-form-item>
        <el-form-item prop="status" :label="$t('systemDept.field.status')">
          <el-switch
            v-model="form.status"
            :active-value="1"
            :inactive-value="0"
          />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="modalVisible = false">取消</el-button>
        <el-button type="primary" :loading="submitLoading" @click="handleSubmit"
          >保存</el-button
        >
      </template>
    </el-dialog>
  </PageContent>
</template>

<script lang="ts" setup>
  import TableActionsMenu from '@/components/crud/TableActionsMenu.vue';
  import TableResultsToolbar from '@/components/crud/TableResultsToolbar.vue';
  import { PageContent, PageHeader, PageToolbar } from '@peanut-admin/ui-vue';
  import { computed, ref, reactive } from 'vue';
  import { useRoute } from 'vue-router';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import type { FormInstance, TableInstance } from 'element-plus';
  import { Plus } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import {
    getDeptList,
    getDeptDetail,
    addDept,
    editDept,
    deleteDept,
    getDepartmentLeaderCandidates,
    type DepartmentLeaderCandidate,
    type DeptForm,
    type DirectoryDepartment,
  } from '@/api/system/dept';
  import { hasMenuAction, hasPermission } from '@/hooks/permission';
  import {
    DepartmentPicker,
    useDepartmentDirectory,
    initialParentDepartmentId,
    ROOT_DEPARTMENT_ID,
  } from './parent-options';

  const route = useRoute();
  const canEditRecord = () =>
    hasMenuAction('core.department.update', route.path, 'core.department.update');
  const { t } = useI18n();
  const { loading, setLoading } = useLoading(true);
  const directory = useDepartmentDirectory(getDeptList);
  const departmentTable = ref<TableInstance>();
  const tableRevision = ref(0);
  const pickerRevision = ref(0);
  const { isSearch } = directory;
  const queryParams = reactive<{
    name: string;
    status: number | '' | null | undefined;
  }>({
    name: '',
    status: '',
  });

  const fetchData = async () => {
    setLoading(true);
    try {
      tableRevision.value += 1;
      await directory.reset({
        name: queryParams.name,
        status: queryParams.status,
      });
    } finally {
      setLoading(false);
    }
  };

  const resetQuery = () => {
    queryParams.name = '';
    queryParams.status = '';
    fetchData();
  };

  const childrenOf = (parent: number) =>
    directory.rows.value
      .filter((row) => row.pid === parent)
      .sort((a, b) => a.sort - b.sort || a.id - b.id);

  const rootDepartments = computed(() => childrenOf(ROOT_DEPARTMENT_ID));
  const loadBranch = async (
    row: DirectoryDepartment,
    _node: unknown,
    resolve: (children: DirectoryDepartment[]) => void
  ) => {
    const table = departmentTable.value;
    await directory.read(row.id);
    if (table === departmentTable.value) resolve(childrenOf(row.id));
  };

  const loadMoreChildren = async (id: number) => {
    const table = departmentTable.value;
    await directory.read(id, true);
    if (table === departmentTable.value) {
      table?.updateKeyChildren(String(id), childrenOf(id));
    }
  };

  const formatTime = (value?: number | string): string => {
    if (!value) return '-';
    const date = new Date(typeof value === 'number' ? value * 1000 : value);
    return Number.isNaN(date.getTime())
      ? '-'
      : date.toLocaleString('zh-CN', { hour12: false });
  };

  fetchData();

  // ---- 弹窗 & 表单 ----
  const modalVisible = ref(false);
  const isEdit = ref(false);
  const isRootDepartmentEdit = ref(false);
  const canMoveDepartment = computed(() =>
    hasPermission('core.department.move', route.path)
  );
  const originalParentDepartmentId = ref<number | undefined>();
  const submitLoading = ref(false);
  const formRef = ref<FormInstance>();
  const leaderCandidates = ref<DepartmentLeaderCandidate[]>([]);
  const leaderLoading = ref(false);
  const leaderSearch = ref('');
  const leaderPage = ref(0);
  const leaderHasMore = ref(false);
  let leaderRequest = 0;

  const loadLeaders = async (next = false) => {
    if (!form.id) return;
    leaderRequest += 1;
    const request = leaderRequest;
    const departmentId = form.id;
    const page = next ? leaderPage.value + 1 : 1;
    leaderLoading.value = true;
    try {
      const { data } = await getDepartmentLeaderCandidates({
        department_id: departmentId,
        page_no: page,
        page_size: 20,
        search: leaderSearch.value,
      });
      if (request !== leaderRequest || form.id !== departmentId) return;
      leaderCandidates.value = next
        ? [...leaderCandidates.value, ...data.items]
        : data.items;
      leaderPage.value = page;
      leaderHasMore.value = page * data.page_size < data.total;
    } finally {
      if (request === leaderRequest) leaderLoading.value = false;
    }
  };
  const searchLeaders = (search: string) => {
    leaderSearch.value = search;
    leaderHasMore.value = false;
    loadLeaders().catch(() => {
      /* Shared interceptor displays the request error. */
    });
  };

  const defaultForm = (): DeptForm => ({
    id: undefined,
    pid: ROOT_DEPARTMENT_ID,
    name: '',
    code: '',
    leader: '',
    leader_member_id: null,
    mobile: '',
    sort: 0,
    status: 1,
    is_disable: 0,
  });
  const form = reactive<DeptForm>(defaultForm());

  const rules = {
    name: [{ required: true, message: t('systemDept.field.name.required') }],
    pid: [{ required: true, message: t('systemDept.field.pid.required') }],
    mobile: [
      {
        validator: (
          _rule: unknown,
          value: string,
          callback: (error?: string | Error) => void
        ) => {
          if (!value || /^1[3-9]\d{9}$/.test(value)) callback();
          else callback(new Error(t('systemDept.field.mobile.invalid')));
        },
      },
    ],
  };

  const resetForm = (patch: Partial<DeptForm> = {}) => {
    leaderRequest += 1;
    leaderCandidates.value = [];
    leaderSearch.value = '';
    leaderPage.value = 0;
    leaderHasMore.value = false;
    leaderLoading.value = false;
    Object.assign(form, defaultForm(), patch);
  };

  const handleAdd = async (parent?: DirectoryDepartment) => {
    isEdit.value = false;
    isRootDepartmentEdit.value = false;
    originalParentDepartmentId.value = undefined;
    pickerRevision.value += 1;
    resetForm({ pid: initialParentDepartmentId(parent?.id) });
    modalVisible.value = true;
  };

  const handleEdit = async (record: DirectoryDepartment) => {
    if (!canEditRecord()) return;
    isEdit.value = true;
    isRootDepartmentEdit.value = record.pid === ROOT_DEPARTMENT_ID;
    const { data } = await getDeptDetail(record.id);
    pickerRevision.value += 1;
    resetForm({ ...data, children: undefined });
    originalParentDepartmentId.value = data.pid;
    modalVisible.value = true;
    if (data.status === 1) await loadLeaders();
  };

  const handleSubmit = async () => {
    if (isEdit.value && !canEditRecord()) return;
    const valid = await formRef.value?.validate().catch(() => false);
    if (!valid) return;
    submitLoading.value = true;
    try {
      if (isEdit.value) {
        if (!canMoveDepartment.value) {
          form.pid = originalParentDepartmentId.value ?? form.pid;
        }
        await editDept(form);
      } else {
        const { code, ...input } = form;
        await addDept(code?.trim() ? { ...input, code: code.trim() } : input);
      }
      ElMessage.success(t('systemDept.tip.success'));
      modalVisible.value = false;
      await fetchData();
    } catch {
      // The shared Axios interceptor already shows the server error; keep the form open and its values intact.
    } finally {
      submitLoading.value = false;
    }
  };

  const handleDelete = async (record: DirectoryDepartment) => {
    await deleteDept(record.id);
    ElMessage.success(t('systemDept.tip.success'));
    await fetchData();
  };
</script>

<script lang="ts">
  export default {
    name: 'TenantDepartmentsList',
  };
</script>

<style scoped lang="less">
  :deep(.el-table .el-scrollbar__wrap:focus-visible) {
    outline: 2px solid var(--el-color-primary);
    outline-offset: -2px;
  }
</style>
