<template>
  <PageContent class="pa-list-page">
    <PageHeader>
      <h1>{{ $t('menu.system.dict') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('systemDict.page.description') }}
      </p>
      <template #actions>
        <el-button
          v-if="canManageDict('add')"
          type="primary"
          @click="handleAdd"
        >
          <template #icon><Plus /></template>
          {{ $t('systemDict.operation.create') }}
        </el-button>
      </template>
    </PageHeader>
    <el-card class="general-card">
      <PageToolbar class="pa-page-query" :label="$t('systemDict.form.search')">
        <el-form
          class="pa-page-filters"
          :model="formModel"
          label-position="left"
        >
          <el-form-item prop="name" :label="$t('systemDict.form.name')">
            <el-input
              v-model="formModel.name"
              clearable
              :placeholder="$t('systemDict.form.name.placeholder')"
              @keyup.enter="search"
            />
          </el-form-item>
          <el-form-item prop="type" :label="$t('systemDict.form.type')">
            <el-input
              v-model="formModel.type"
              clearable
              :placeholder="$t('systemDict.form.type.placeholder')"
              @keyup.enter="search"
            />
          </el-form-item>
          <el-form-item prop="is_disable" :label="$t('systemDict.form.status')">
            <el-select
              v-model="formModel.is_disable"
              clearable
              :placeholder="$t('systemDict.form.status.placeholder')"
            >
              <el-option
                v-for="option in statusOptions"
                :key="option.value"
                :label="option.label"
                :value="option.value"
              />
            </el-select>
          </el-form-item>
          <el-form-item class="pa-page-filters__actions" label-width="0">
            <el-space>
              <el-button type="primary" @click="search">
                <template #icon><Search /></template>
                {{ $t('systemDict.form.search') }}
              </el-button>
              <el-button @click="reset">
                <template #icon><Refresh /></template>
                {{ $t('systemDict.form.reset') }}
              </el-button>
            </el-space>
          </el-form-item>
        </el-form>
      </PageToolbar>
      <div
        v-if="listError && !loading"
        role="alert"
        style="margin-bottom: 16px"
      >
        <el-alert
          :title="
            renderData.length
              ? $t('systemDict.list.loadFailedRetained')
              : $t('systemDict.list.loadFailed')
          "
          :type="renderData.length ? 'warning' : 'error'"
          :closable="false"
        />
        <el-button type="primary" @click="retryList">
          {{ $t('systemDict.list.retry') }}
        </el-button>
      </div>
      <el-table
        v-if="!listError || renderData.length"
        v-loading="loading"
        class="pa-page-table"
        row-key="id"
        :data="renderData"
      >
        <el-table-column
          prop="id"
          :label="$t('systemDict.columns.id')"
          width="80"
        />
        <el-table-column prop="name" :label="$t('systemDict.columns.name')" />
        <el-table-column prop="type" :label="$t('systemDict.columns.type')" />
        <el-table-column
          prop="remark"
          :label="$t('systemDict.columns.remark')"
        />
        <el-table-column :label="$t('systemDict.columns.status')" width="90">
          <template #default="{ row }"
            ><el-switch
              v-if="canManageDict('status')"
              :model-value="row.is_disable === 0"
              @change="
                (v: string | number | boolean) =>
                  handleStatus(row, v as boolean)
              "
            />
            <el-tag v-else :type="row.is_disable === 0 ? 'success' : 'info'">{{
              row.is_disable === 0
                ? $t('systemDict.status.enabled')
                : $t('systemDict.status.disabled')
            }}</el-tag></template
          >
        </el-table-column>
        <el-table-column
          :label="$t('systemDict.columns.operations')"
          width="220"
        >
          <template #default="{ row }">
            <el-space>
              <el-button
                v-permission="['peanut.reference-codes.read']"
                link
                size="small"
                @click="openData(row)"
                >{{ $t('systemDict.operation.manageData') }}</el-button
              >
              <el-button
                v-if="canManageDict('edit')"
                link
                size="small"
                @click="handleEdit(row)"
                >{{ $t('systemDict.operation.edit') }}</el-button
              >
              <el-popconfirm
                :title="$t('systemDict.delete.confirm')"
                @confirm="handleDelete(row)"
                ><template #reference
                  ><el-button
                    v-if="canManageDict('delete')"
                    link
                    type="danger"
                    size="small"
                    >{{ $t('systemDict.operation.delete') }}</el-button
                  ></template
                ></el-popconfirm
              >
            </el-space>
          </template>
        </el-table-column>
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
      <nav
        v-if="!listError || renderData.length"
        class="pa-page-pagination"
        :aria-label="$t('page.pagination')"
      >
        <el-pagination
          v-model:current-page="pagination.current"
          v-model:page-size="pagination.pageSize"
          :total="pagination.total"
          layout="total, prev, pager, next"
          :pager-count="5"
          @current-change="onPageChange"
        />
      </nav>
    </el-card>

    <el-dialog
      v-model="modalVisible"
      class="pa-page-form-dialog"
      :title="
        isEdit
          ? $t('systemDict.modal.editTitle')
          : $t('systemDict.modal.addTitle')
      "
      :close-on-click-modal="false"
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-position="top">
        <el-form-item prop="name" :label="$t('systemDict.field.name')">
          <el-input
            v-model="form.name"
            :placeholder="$t('systemDict.field.name.placeholder')"
          />
        </el-form-item>
        <el-form-item prop="type" :label="$t('systemDict.field.type')">
          <el-input
            v-model="form.type"
            :placeholder="$t('systemDict.field.type.placeholder')"
          />
        </el-form-item>
        <el-form-item prop="remark" :label="$t('systemDict.field.remark')">
          <el-input
            v-model="form.remark"
            type="textarea"
            :placeholder="$t('systemDict.field.remark.placeholder')"
            maxlength="255"
            show-word-limit
          />
        </el-form-item>
      </el-form>
      <template #footer
        ><el-button @click="modalVisible = false">取消</el-button
        ><el-button
          type="primary"
          :loading="submitLoading"
          @click="handleSubmit"
          >保存</el-button
        ></template
      >
    </el-dialog>

    <DataDrawer
      v-model:visible="drawerVisible"
      :type-id="currentType.id"
      :type-name="currentType.name"
    />
  </PageContent>
</template>

<script lang="ts" setup>
  import { computed, ref, reactive, onBeforeUnmount } from 'vue';
  import { PageContent, PageHeader, PageToolbar } from '@peanut-admin/ui-vue';
  import { useI18n } from 'vue-i18n';
  import { useRoute } from 'vue-router';
  import { hasMenuAction } from '@/hooks/permission';
  import { ElMessage } from 'element-plus';
  import type { FormInstance } from 'element-plus';
  import { Plus, Refresh, Search } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import {
    getDictTypeList,
    addDictType,
    editDictType,
    deleteDictType,
    updateDictTypeStatus,
    type DictTypeRecord,
    type DictTypeForm,
    type DictTypeListParams,
  } from '@/api/system/dict';
  import DataDrawer from './components/DataDrawer.vue';

  const { t } = useI18n();
  const route = useRoute();
  const canManageDict = (action: 'add' | 'edit' | 'delete' | 'status') =>
    hasMenuAction(
      `peanut.reference-codes.dictionary.type-${action}`,
      route.path,
      'peanut.reference-codes.manage'
    );
  const { loading, setLoading } = useLoading(true);
  const renderData = ref<DictTypeRecord[]>([]);
  const listError = ref(false);
  const failedQuery = ref<DictTypeListParams | null>(null);
  let requestSequence = 0;

  const generateFormModel = () => ({
    name: '',
    type: '',
    is_disable: '' as number | '',
  });
  const formModel = ref(generateFormModel());

  const pagination = reactive({
    current: 1,
    pageSize: 15,
    total: 0,
    showTotal: true,
  });

  const statusOptions = computed(() => [
    { label: t('systemDict.status.enabled'), value: 0 },
    { label: t('systemDict.status.disabled'), value: 1 },
  ]);

  const fetchData = async (page?: number, retryQuery?: DictTypeListParams) => {
    requestSequence += 1;
    const sequence = requestSequence;
    const params: DictTypeListParams = retryQuery
      ? { ...retryQuery }
      : {
          ...formModel.value,
          page_no: page ?? 1,
          page_size: pagination.pageSize,
        };
    setLoading(true);
    listError.value = false;
    try {
      const { data } = await getDictTypeList(params);
      if (sequence !== requestSequence) return;
      renderData.value = data.lists;
      pagination.current = data.pageNo;
      pagination.total = data.count;
      failedQuery.value = null;
    } catch {
      if (sequence === requestSequence) {
        failedQuery.value = params;
        listError.value = true;
      }
    } finally {
      if (sequence === requestSequence) setLoading(false);
    }
  };
  const retryList = () => {
    if (failedQuery.value) {
      return fetchData(failedQuery.value.page_no ?? 1, failedQuery.value);
    }
    return undefined;
  };
  onBeforeUnmount(() => {
    requestSequence += 1;
  });
  fetchData();

  const search = () => fetchData(1);
  const onPageChange = (current: number) => fetchData(current);
  const reset = () => {
    formModel.value = generateFormModel();
    fetchData(1);
  };

  // ---- 数据抽屉 ----
  const drawerVisible = ref(false);
  const currentType = reactive({ id: 0, name: '' });
  const openData = (record: DictTypeRecord) => {
    currentType.id = record.id;
    currentType.name = record.name;
    drawerVisible.value = true;
  };

  // ---- 弹窗 & 表单 ----
  const modalVisible = ref(false);
  const isEdit = ref(false);
  const submitLoading = ref(false);
  const formRef = ref<FormInstance>();

  const defaultForm = (): DictTypeForm => ({
    id: undefined,
    name: '',
    type: '',
    is_disable: 0,
    remark: '',
  });
  const form = reactive<DictTypeForm>(defaultForm());

  const rules = {
    name: [{ required: true, message: t('systemDict.field.name.required') }],
    type: [{ required: true, message: t('systemDict.field.type.required') }],
  };

  const resetForm = (patch: Partial<DictTypeForm> = {}) => {
    Object.assign(form, defaultForm(), patch);
  };

  const handleAdd = () => {
    if (!canManageDict('add')) return;
    isEdit.value = false;
    resetForm();
    modalVisible.value = true;
  };

  const handleEdit = (record: DictTypeRecord) => {
    if (!canManageDict('edit')) return;
    isEdit.value = true;
    resetForm({ ...record });
    modalVisible.value = true;
  };

  const handleSubmit = async () => {
    if (!canManageDict(isEdit.value ? 'edit' : 'add')) return;
    const valid = await formRef.value?.validate().catch(() => false);
    if (!valid) return;
    submitLoading.value = true;
    try {
      if (isEdit.value) {
        await editDictType(form);
      } else {
        await addDictType(form);
      }
      ElMessage.success(t('systemDict.tip.success'));
      modalVisible.value = false;
      await fetchData(pagination.current);
    } finally {
      submitLoading.value = false;
    }
  };

  const handleDelete = async (record: DictTypeRecord) => {
    if (!canManageDict('delete')) return;
    await deleteDictType(record.id);
    ElMessage.success(t('systemDict.tip.success'));
    await fetchData(pagination.current);
  };

  const handleStatus = async (record: DictTypeRecord, enabled: boolean) => {
    if (!canManageDict('status')) return;
    await updateDictTypeStatus(record.id, enabled ? 0 : 1);
    record.is_disable = enabled ? 0 : 1;
    ElMessage.success(t('systemDict.tip.success'));
  };
</script>

<script lang="ts">
  export default {
    name: 'SystemDict',
  };
</script>
