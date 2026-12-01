<template>
  <el-drawer
    v-model="drawerVisible"
    size="min(720px, 100vw)"
    :title="`${$t('systemDict.data.title')} - ${typeName}`"
    destroy-on-close
  >
    <PageToolbar :label="$t('systemDict.data.search.placeholder')">
      <el-form class="pa-page-filters" @submit.prevent="fetchData(1)">
        <el-form-item :label="$t('systemDict.data.columns.name')">
          <el-input
            v-model="keyword"
            clearable
            :placeholder="$t('systemDict.data.search.placeholder')"
          />
        </el-form-item>
        <div class="pa-page-filters__actions">
          <el-button type="primary" native-type="submit">
            {{ $t('systemDict.form.search') }}
          </el-button>
        </div>
      </el-form>
    </PageToolbar>
    <div class="pa-page-results-toolbar">
      <div class="pa-page-results-actions pa-page-results-actions--right">
        <el-button
          v-if="canManageDict('add')"
          type="primary"
          @click="handleAdd"
        >
          <template #icon><Plus /></template>
          {{ $t('systemDict.data.create') }}
        </el-button>
      </div>
    </div>
    <div v-if="listError && !loading" role="alert" style="margin-bottom: 16px">
      <el-alert
        :title="
          renderData.length
            ? $t('systemDict.data.loadFailedRetained')
            : $t('systemDict.data.loadFailed')
        "
        :type="renderData.length ? 'warning' : 'error'"
        :closable="false"
      />
      <el-button type="primary" @click="retryList">
        {{ $t('systemDict.data.retry') }}
      </el-button>
    </div>
    <el-table
      v-if="!listError || renderData.length"
      v-loading="loading"
      class="pa-page-table"
      row-key="id"
      :data="renderData"
      border
    >
      <el-table-column
        prop="name"
        :label="$t('systemDict.data.columns.name')"
      />
      <el-table-column
        prop="value"
        :label="$t('systemDict.data.columns.value')"
      />
      <el-table-column
        prop="sort"
        :label="$t('systemDict.data.columns.sort')"
        width="80"
      />
      <el-table-column :label="$t('systemDict.data.columns.status')" width="80"
        ><template #default="{ row }"
          ><el-switch
            v-if="canManageDict('status')"
            :model-value="row.is_disable === 0"
            @change="(v: string | number | boolean) => handleStatus(row, v as boolean)"
          />
          <el-tag v-else :type="row.is_disable === 0 ? 'success' : 'info'">{{
            row.is_disable === 0
              ? $t('systemDict.status.enabled')
              : $t('systemDict.status.disabled')
          }}</el-tag></template
        ></el-table-column
      >
      <el-table-column
        :label="$t('systemDict.data.columns.operations')"
        width="140"
        ><template #default="{ row }"
          ><el-space
            ><el-button
              v-if="canManageDict('edit')"
              link
              size="small"
              @click="handleEdit(row)"
              >{{ $t('systemDict.operation.edit') }}</el-button
            ><el-popconfirm
              :title="$t('systemDict.data.delete.confirm')"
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
            ></el-space
          ></template
        ></el-table-column
      >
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

    <el-dialog
      v-model="modalVisible"
      class="pa-page-form-dialog"
      :title="
        isEdit
          ? $t('systemDict.data.modal.editTitle')
          : $t('systemDict.data.modal.addTitle')
      "
      :close-on-click-modal="false"
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-position="top">
        <el-form-item prop="name" :label="$t('systemDict.data.field.name')">
          <el-input
            v-model="form.name"
            :placeholder="$t('systemDict.data.field.name.placeholder')"
          />
        </el-form-item>
        <el-form-item prop="value" :label="$t('systemDict.data.field.value')">
          <el-input
            v-model="form.value"
            :placeholder="$t('systemDict.data.field.value.placeholder')"
          />
        </el-form-item>
        <el-form-item prop="sort" :label="$t('systemDict.data.field.sort')">
          <el-input-number v-model="form.sort" :min="0" style="width: 160px" />
        </el-form-item>
        <el-form-item prop="remark" :label="$t('systemDict.data.field.remark')">
          <el-input
            v-model="form.remark"
            type="textarea"
            :placeholder="$t('systemDict.data.field.remark.placeholder')"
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
  </el-drawer>
</template>

<script lang="ts" setup>
  import { PageToolbar } from '@peanut-admin/ui-vue';
  import { computed, onBeforeUnmount, ref, reactive, watch } from 'vue';
  import { useI18n } from 'vue-i18n';
  import { useRoute } from 'vue-router';
  import { hasMenuAction } from '@/hooks/permission';
  import { ElMessage } from 'element-plus';
  import type { FormInstance } from 'element-plus';
  import { Plus } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import {
    getDictDataList,
    addDictData,
    editDictData,
    deleteDictData,
    updateDictDataStatus,
    type DictDataRecord,
    type DictDataForm,
    type DictDataListParams,
  } from '@/api/system/dict';

  const props = defineProps<{
    visible: boolean;
    typeId: number;
    typeName: string;
  }>();
  const emit = defineEmits<{ (e: 'update:visible', v: boolean): void }>();
  const drawerVisible = computed({
    get: () => props.visible,
    set: (value: boolean) => emit('update:visible', value),
  });

  const { t } = useI18n();
  const route = useRoute();
  const canManageDict = (action: 'add' | 'edit' | 'delete' | 'status') =>
    hasMenuAction(
      `peanut.reference-codes.dictionary.data-${action}`,
      route.path,
      'peanut.reference-codes.manage'
    );
  const { loading, setLoading } = useLoading(false);
  const renderData = ref<DictDataRecord[]>([]);
  const listError = ref(false);
  const failedQuery = ref<DictDataListParams | null>(null);
  const keyword = ref('');
  let requestSequence = 0;

  const pagination = reactive({
    current: 1,
    pageSize: 10,
    total: 0,
    showTotal: true,
  });

  const fetchData = async (page?: number, retryQuery?: DictDataListParams) => {
    if (!props.visible || !props.typeId) return;
    requestSequence += 1;
    const sequence = requestSequence;
    const params: DictDataListParams = retryQuery
      ? { ...retryQuery }
      : {
          type_id: props.typeId,
          name: keyword.value,
          page_no: page ?? 1,
          page_size: pagination.pageSize,
        };
    // A failed read may be retried only in its original tenant/type scope.
    if (params.type_id !== props.typeId) return;
    setLoading(true);
    listError.value = false;
    try {
      const { data } = await getDictDataList(params);
      if (sequence !== requestSequence || !props.visible) return;
      renderData.value = data.lists;
      pagination.current = data.pageNo;
      pagination.total = data.count;
      failedQuery.value = null;
    } catch {
      if (sequence === requestSequence && props.visible) {
        failedQuery.value = params;
        listError.value = true;
      }
    } finally {
      if (sequence === requestSequence && props.visible) setLoading(false);
    }
  };
  const retryList = () => {
    if (failedQuery.value && failedQuery.value.type_id === props.typeId) {
      return fetchData(failedQuery.value.page_no ?? 1, failedQuery.value);
    }
    return undefined;
  };
  const onPageChange = (current: number) => fetchData(current);

  // 抽屉打开或切换类型时刷新
  watch(
    () => [props.visible, props.typeId],
    ([vis, typeId], previous) => {
      if (!vis || (previous && previous[1] !== typeId)) {
        requestSequence += 1;
        renderData.value = [];
        pagination.total = 0;
        listError.value = false;
        failedQuery.value = null;
        setLoading(false);
      }
      if (vis) {
        keyword.value = '';
        pagination.current = 1;
        fetchData(1);
      }
    }
  );
  onBeforeUnmount(() => {
    requestSequence += 1;
  });

  // ---- 弹窗 & 表单 ----
  const modalVisible = ref(false);
  const isEdit = ref(false);
  const submitLoading = ref(false);
  const formRef = ref<FormInstance>();

  const defaultForm = (): DictDataForm => ({
    id: undefined,
    name: '',
    value: '',
    sort: 0,
    is_disable: 0,
    remark: '',
  });
  const form = reactive<DictDataForm>(defaultForm());

  const rules = {
    name: [
      { required: true, message: t('systemDict.data.field.name.required') },
    ],
    value: [
      { required: true, message: t('systemDict.data.field.value.required') },
    ],
  };

  const resetForm = (patch: Partial<DictDataForm> = {}) => {
    Object.assign(form, defaultForm(), patch);
  };

  const handleAdd = () => {
    if (!canManageDict('add')) return;
    isEdit.value = false;
    resetForm();
    modalVisible.value = true;
  };

  const handleEdit = (record: DictDataRecord) => {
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
        await editDictData(form);
      } else {
        await addDictData({ ...form, type_id: props.typeId });
      }
      ElMessage.success(t('systemDict.tip.success'));
      modalVisible.value = false;
      await fetchData(pagination.current);
    } finally {
      submitLoading.value = false;
    }
  };

  const handleDelete = async (record: DictDataRecord) => {
    if (!canManageDict('delete')) return;
    await deleteDictData(record.id);
    ElMessage.success(t('systemDict.tip.success'));
    await fetchData(pagination.current);
  };

  const handleStatus = async (record: DictDataRecord, enabled: boolean) => {
    if (!canManageDict('status')) return;
    await updateDictDataStatus(record.id, enabled ? 0 : 1);
    record.is_disable = enabled ? 0 : 1;
    ElMessage.success(t('systemDict.tip.success'));
  };
</script>
