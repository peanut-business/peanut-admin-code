<template>
  <PageContent class="pa-list-page">
    <PageHeader>
      <h1>{{ $t('menu.devTools.code') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('codeGenerator.description') }}
      </p>
      <template #actions>
        <el-button
          v-if="canImport"
          type="primary"
          @click="openSourceTables"
        >
          <template #icon><Plus /></template>
          导入数据表
        </el-button>
      </template>
    </PageHeader>
    <el-card class="general-card">
      <PageToolbar class="pa-page-query" label="查询数据表">
        <el-form class="pa-page-filters" @submit.prevent="fetchData(1)">
          <el-form-item label="关键字">
            <el-input
              v-model="keyword"
              clearable
              placeholder="按表名、说明或实体筛选"
            />
          </el-form-item>
          <div class="pa-page-filters__actions">
            <el-button type="primary" native-type="submit">查询</el-button>
          </div>
        </el-form>
      </PageToolbar>
      <div class="pa-page-results-toolbar pa-page-results-toolbar--standalone">
        <div class="pa-page-results-actions pa-page-results-actions--right">
          <a
            v-if="canGenerate && archive"
            ref="archiveLink"
            :href="archive.url"
            :download="archive.name"
          >重新保存 ZIP</a>
          <el-dropdown
            v-if="canGenerate"
            :disabled="generateLoading"
            trigger="click"
            placement="bottom-end"
            @command="generateSelected"
          >
            <el-button :loading="generateLoading">
              {{ $t('page.tableActions') }}
              <el-icon class="el-icon--right"><ArrowDown /></el-icon>
            </el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item
                  command="generate"
                  :icon="Download"
                  :disabled="selectedKeys.length === 0"
                >
                  生成并下载
                </el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </div>
      </div>

      <el-table
        ref="generatorTable"
        v-loading="loading"
        row-key="id"
        class="pa-page-table"
        :data="renderData"
        border
        @selection-change="onSelectionChange"
      >
        <el-table-column type="selection" width="55" />
        <el-table-column prop="id" label="编号" width="70" />
        <el-table-column prop="table_name" label="数据表" min-width="180" />
        <el-table-column prop="table_comment" label="表说明" width="220" />
        <el-table-column prop="module_name" label="模块" width="140" />
        <el-table-column prop="entity_name" label="实体" width="160" />
        <el-table-column label="模板" width="90"
          ><template #default="{ row }"
            ><el-tag>{{
              row.template_type === 'tree' ? '树形' : 'CRUD'
            }}</el-tag></template
          ></el-table-column
        >
        <el-table-column label="操作" width="300"
          ><template #default="{ row }"
            ><el-space
              ><el-button
                v-if="canDetail"
                link
                size="small"
                @click="openEdit(row)"
                >配置</el-button
              ><el-button
                v-if="canSync"
                link
                size="small"
                @click="handleSync(row)"
                >同步字段</el-button
              ><el-button
                v-if="canPreview"
                link
                size="small"
                @click="openPreview(row)"
                >预览</el-button
              ><el-popconfirm
                v-if="canDelete"
                title="确定删除该生成配置吗？"
                @confirm="handleDelete(row)"
                ><template #reference
                  ><el-button
                    link
                    type="danger"
                    size="small"
                    >删除</el-button
                  ></template
                ></el-popconfirm
              ></el-space
            ></template
          ></el-table-column
        >
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
      <nav class="pa-page-pagination" :aria-label="$t('page.pagination')">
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
      v-if="canImport"
      v-model="sourceVisible"
      destroy-on-close
      class="pa-page-form-dialog"
      title="导入数据表"
      width="760px"
      @close="closeSourceTables"
    >
      <el-input
        v-model="sourceKeyword"
        clearable
        placeholder="按表名或说明筛选"
        style="margin-bottom: 12px"
        @keyup.enter="fetchSourceTables(1)"
      />
      <el-table
        v-loading="sourceLoading"
        row-key="table_name"
        class="pa-page-table"
        :data="sourceTables"
        border
        @selection-change="onSourceSelectionChange"
        ><el-table-column
          type="selection"
          width="55"
          reserve-selection /><el-table-column
          prop="table_name"
          label="表名" /><el-table-column
          prop="table_comment"
          label="表说明" /><el-table-column
          prop="engine"
          label="引擎"
          width="100" /><el-table-column
          prop="table_rows"
          label="估计行数"
          width="100" /><el-table-column
          prop="create_time"
          label="创建时间"
          width="180"
      />
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
      <nav class="pa-page-pagination" :aria-label="$t('page.pagination')">
        <el-pagination
          v-model:current-page="sourcePagination.current"
          v-model:page-size="sourcePagination.pageSize"
          :total="sourcePagination.total"
          layout="total, prev, pager, next"
          :pager-count="5"
          @current-change="fetchSourceTables"
        />
      </nav>
      <template #footer
        ><el-button @click="closeSourceTables">取消</el-button
        ><el-button
          v-if="canImport"
          type="primary"
          :loading="importLoading"
          @click="handleImport"
          >导入</el-button
        ></template
      >
    </el-dialog>

    <el-dialog
      v-if="canDetail"
      v-model="editVisible"
      class="pa-page-form-dialog"
      title="配置生成规则"
      width="1120px"
      :close-on-click-modal="false"
    >
      <el-form
        ref="formRef"
        :disabled="!canUpdate"
        :model="editForm"
        :rules="formRules"
        label-position="top"
      >
        <el-row :gutter="16">
          <el-col :span="8">
            <el-form-item prop="table_comment" label="表说明">
              <el-input v-model="editForm.table_comment" />
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item prop="module_name" label="模块名称">
              <el-input v-model="editForm.module_name" />
              <div class="form-tip"
                >仅可选择已登记且声明 admin-web 前端贡献的模块；请先用
                module:create/module:check 建立并检查模块。</div
              >
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item prop="entity_name" label="实体名称">
              <el-input v-model="editForm.entity_name" />
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item prop="template_type" label="模板类型">
              <el-select v-model="editForm.template_type">
                <el-option value="crud">CRUD</el-option>
                <el-option value="tree">树形</el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item prop="data_owner" label="数据所有权">
              <el-select v-model="editForm.data_owner">
                <el-option value="tenant-orm" label="租户业务数据" />
                <el-option value="platform" label="平台控制数据" />
                <el-option value="instance" label="实例配置数据" />
                <el-option value="shared" label="全局共享数据" />
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item prop="target_edition" label="目标 Edition">
              <el-select v-model="editForm.target_edition">
                <el-option value="standalone" label="Standalone" />
                <el-option value="multi-tenant" label="Multi-tenant" />
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item prop="author" label="作者">
              <el-input v-model="editForm.author" />
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item label="软删除能力">
              <el-switch v-model="editForm.soft_delete.enabled" />
            </el-form-item>
          </el-col>
          <el-col :span="8">
            <el-form-item label="软删除字段">
              <el-select
                v-model="editForm.soft_delete.field"
                :disabled="!editForm.soft_delete.enabled"
                clearable
                placeholder="启用后必须选择"
              >
                <el-option
                  v-for="column in softDeleteColumns"
                  :key="column.id"
                  :value="column.column_name"
                  :label="`${column.column_name}（${column.column_type}）`"
                />
              </el-select>
            </el-form-item>
          </el-col>
        </el-row>

        <el-divider content-position="left">字段配置</el-divider>
        <el-table row-key="id" :data="editForm.columns" border>
          <el-table-column label="字段" prop="column_name" :min-width="130" />
          <el-table-column label="类型" prop="column_type" :width="130" />
          <el-table-column label="说明" :width="220">
            <template #default="{ row: record }">
              <el-input v-model="record.column_comment" />
            </template>
          </el-table-column>
          <el-table-column label="列表" :width="80">
            <template #default="{ row: record }">
              <el-switch
                v-model="record.is_lists"
                :active-value="1"
                :inactive-value="0"
              />
            </template>
          </el-table-column>
          <el-table-column label="查询" :width="80">
            <template #default="{ row: record }">
              <el-switch
                v-model="record.is_query"
                :active-value="1"
                :inactive-value="0"
              />
            </template>
          </el-table-column>
          <el-table-column label="新增" :width="80">
            <template #default="{ row: record }">
              <el-switch
                v-model="record.is_insert"
                :active-value="1"
                :inactive-value="0"
              />
            </template>
          </el-table-column>
          <el-table-column label="编辑" :width="80">
            <template #default="{ row: record }">
              <el-switch
                v-model="record.is_update"
                :active-value="1"
                :inactive-value="0"
              />
            </template>
          </el-table-column>
          <el-table-column label="查询条件" :width="130">
            <template #default="{ row: record }">
              <el-select v-model="record.query_type" style="width: 115px">
                <el-option
                  v-for="item in queryTypes"
                  :key="item"
                  :value="item"
                  >{{ item }}</el-option
                >
              </el-select>
            </template>
          </el-table-column>
          <el-table-column label="控件" :width="130">
            <template #default="{ row: record }">
              <el-select v-model="record.view_type" style="width: 115px">
                <el-option
                  v-for="item in viewTypes"
                  :key="item"
                  :value="item"
                  >{{ item }}</el-option
                >
              </el-select>
            </template>
          </el-table-column>
          <el-table-column label="字典标识" :width="160">
            <template #default="{ row: record }">
              <el-input v-model="record.dict_type" />
            </template>
          </el-table-column>
          <template #empty><el-empty :image-size="64" /></template>
        </el-table>

        <template v-if="editForm.template_type === 'tree'">
          <el-divider content-position="left">树形配置</el-divider>
          <el-row :gutter="16">
            <el-col :span="8">
              <el-form-item label="主键字段">
                <el-select v-model="editForm.tree_config.id_field">
                  <el-option
                    v-for="column in editForm.columns"
                    :key="column.id"
                    :value="column.column_name"
                    >{{ column.column_name }}</el-option
                  >
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="8">
              <el-form-item label="父级字段">
                <el-select v-model="editForm.tree_config.parent_field">
                  <el-option
                    v-for="column in editForm.columns"
                    :key="column.id"
                    :value="column.column_name"
                    >{{ column.column_name }}</el-option
                  >
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="8">
              <el-form-item label="名称字段">
                <el-select v-model="editForm.tree_config.name_field">
                  <el-option
                    v-for="column in editForm.columns"
                    :key="column.id"
                    :value="column.column_name"
                    >{{ column.column_name }}</el-option
                  >
                </el-select>
              </el-form-item>
            </el-col>
          </el-row>
        </template>

        <el-divider content-position="left">模型关系</el-divider>
        <el-space direction="vertical" fill>
          <el-space
            v-for="(relation, index) in editForm.relations"
            :key="relationKey(relation, index)"
            fill
          >
            <el-select
              v-model="relation.target_table_id"
              placeholder="目标配置"
              style="width: 200px"
            >
              <el-option
                v-for="model in models"
                :key="model.id"
                :value="model.id"
                :label="`${model.entity_name}（${model.table_name}）`"
                >{{ model.entity_name }}（{{ model.table_name }}）</el-option
              >
            </el-select>
            <el-input
              v-model="relation.name"
              placeholder="关系名称"
              style="width: 150px"
            />
            <el-select v-model="relation.type" style="width: 130px">
              <el-option value="belongsTo">belongsTo</el-option>
              <el-option value="hasOne">hasOne</el-option>
              <el-option value="hasMany">hasMany</el-option>
            </el-select>
            <el-input
              v-model="relation.local_key"
              placeholder="本地字段"
              style="width: 130px"
            />
            <el-input
              v-model="relation.foreign_key"
              placeholder="目标字段"
              style="width: 130px"
            />
            <el-button v-if="canUpdate" link type="danger" @click="removeRelation(index)"
              >删除</el-button
            >
          </el-space>
          <el-button v-if="canUpdate" plain @click="addRelation">新增关系</el-button>
        </el-space>
      </el-form>
      <template #footer
        ><el-button @click="editVisible = false">取消</el-button
        ><el-button
          v-if="canUpdate"
          type="primary"
          :loading="saveLoading"
          @click="handleSave"
          >保存</el-button
        ></template
      >
    </el-dialog>

    <el-dialog
      v-if="canPreview"
      v-model="previewVisible"
      class="pa-page-form-dialog"
      title="代码预览"
      width="1080px"
      @close="closePreview"
    >
      <el-skeleton v-if="previewLoading" :rows="6" animated />
      <el-alert
        v-else-if="previewError"
        :title="previewError"
        type="error"
        :closable="false"
        show-icon
      >
        <template #default>
          <el-button type="primary" @click="retryPreview"
            >重试本次预览</el-button
          >
        </template>
      </el-alert>
      <el-tabs
        v-else-if="previewFiles.length"
        v-model="previewActiveKey"
        type="card"
      >
        <el-tab-pane
          v-for="file in previewFiles"
          :key="file.path"
          :name="file.path"
          :label="`${previewStatusText[file.operation]} · ${file.path}`"
        >
          <el-text style="display: block; margin-bottom: 8px">{{
            file.path
          }}</el-text>
          <el-button
            link
            size="small"
            style="margin-bottom: 8px"
            @click="copyPreview(file.content)"
          >
            复制
          </el-button>
          <el-tag type="primary" style="margin-bottom: 8px">
            {{ file.language }}
          </el-tag>
          <el-tag
            :type="previewStatusType[file.operation]"
            style="margin: 0 0 8px 8px"
            >{{ previewStatusText[file.operation] }}</el-tag
          >
          <el-alert
            v-if="file.operation === 'conflict'"
            type="warning"
            :closable="false"
            title="生成文件已有人工修改：以下仅为建议内容，不会覆盖现有源码"
            style="margin-bottom: 8px"
          />
          <el-text v-if="file.base_sha256" tag="p" size="small">
            当前 SHA-256：{{ file.base_sha256 }}
          </el-text>
          <el-text v-if="file.proposed_sha256" tag="p" size="small">
            建议 SHA-256：{{ file.proposed_sha256 }}
          </el-text>
          <pre class="code-preview"><code>{{ file.content }}</code></pre>
        </el-tab-pane>
      </el-tabs>
      <el-empty v-else description="暂无预览" />
    </el-dialog>
  </PageContent>
</template>

<script lang="ts" setup>
  import { PageContent, PageHeader, PageToolbar } from '@peanut-admin/ui-vue';
  import { computed, nextTick, onBeforeUnmount, onDeactivated, reactive, ref, watch } from 'vue';
  import { useRoute } from 'vue-router';
  import { ElMessage } from 'element-plus';
  import type { FormInstance } from 'element-plus';
  import { ArrowDown, Download, Plus } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import { hasApiAccess } from '@/hooks/permission';
  import {
    deleteGenerator,
    downloadGenerator,
    generateGenerator,
    getGeneratorDetail,
    getGeneratorList,
    getGeneratorModels,
    getGeneratorSourceTables,
    importGeneratorTables,
    previewGenerator,
    syncGenerator,
    updateGenerator,
    type GeneratorColumn,
    type GeneratorModel,
    type GeneratorPreviewFile,
    type GeneratorRecord,
    type GeneratorRelation,
    type GeneratorSourceTable,
    type GeneratorUpdateForm,
  } from '@/api/system/generator';

  const route = useRoute();
  const canEndpoint = (method: string, action: string, legacy: string) =>
    hasApiAccess(method, `/adminapi/v1/generator/generator/${action}`, legacy, route.path);
  const canList = computed(() => canEndpoint('GET', 'lists', 'core.generator.read'));
  const canSourceTables = computed(() => canEndpoint('GET', 'source-tables', 'core.generator.read'));
  const canImport = computed(
    () => canSourceTables.value && canEndpoint('POST', 'import', 'core.generator.manage')
  );
  const canSync = computed(() => canEndpoint('POST', 'sync', 'core.generator.manage'));
  const canDetail = computed(() => canEndpoint('GET', 'detail', 'core.generator.read'));
  const canModels = computed(() => canEndpoint('GET', 'models', 'core.generator.read'));
  const canUpdate = computed(() => canEndpoint('POST', 'update', 'core.generator.manage'));
  const canDelete = computed(() => canEndpoint('POST', 'delete', 'core.generator.manage'));
  const canPreview = computed(() => canEndpoint('POST', 'preview', 'core.generator.read'));
  const canGenerate = computed(
    () =>
      canEndpoint('POST', 'generate', 'core.generator.generate') &&
      canEndpoint('GET', 'download', 'core.generator.generate')
  );

  const { loading, setLoading } = useLoading(false);
  const renderData = ref<GeneratorRecord[]>([]);
  const keyword = ref('');
  const selectedKeys = ref<number[]>([]);
  const generatorTable = ref<{ clearSelection: () => void }>();
  const pagination = reactive({
    current: 1,
    pageSize: 15,
    total: 0,
    showTotal: true,
  });

  let listRequestEpoch = 0;
  const fetchData = async (page = 1) => {
    if (!canList.value) {
      renderData.value = [];
      pagination.total = 0;
      selectedKeys.value = [];
      return;
    }
    listRequestEpoch += 1;
    const request = listRequestEpoch;
    setLoading(true);
    try {
      const { data } = await getGeneratorList({
        keyword: keyword.value || undefined,
        page_no: page,
        page_size: pagination.pageSize,
      });
      if (request !== listRequestEpoch) return;
      renderData.value = data.lists;
      pagination.current = data.pageNo;
      pagination.total = data.count;
      selectedKeys.value = [];
    } catch {
      // The shared API interceptor already reports the request failure.
    } finally {
      if (request === listRequestEpoch) setLoading(false);
    }
  };
  fetchData();
  const onPageChange = (page: number) => fetchData(page);
  const onSelectionChange = (rows: GeneratorRecord[]) => {
    selectedKeys.value = rows.filter((row) => renderData.value.includes(row)).map((row) => row.id);
  };

  const sourceVisible = ref(false);
  const sourceLoading = ref(false);
  const importLoading = ref(false);
  const sourceKeyword = ref('');
  const sourceTables = ref<GeneratorSourceTable[]>([]);
  const sourceSelectedKeys = ref<string[]>([]);
  const sourcePagination = reactive({
    current: 1,
    pageSize: 10,
    total: 0,
    showTotal: true,
  });
  let sourceRequestEpoch = 0;
  const fetchSourceTables = async (page = 1) => {
    if (!canImport.value) return;
    sourceRequestEpoch += 1;
    const request = sourceRequestEpoch;
    sourceLoading.value = true;
    try {
      const { data } = await getGeneratorSourceTables({
        keyword: sourceKeyword.value || undefined,
        page_no: page,
        page_size: sourcePagination.pageSize,
      });
      if (request !== sourceRequestEpoch || !sourceVisible.value) return;
      sourceTables.value = data.lists;
      sourcePagination.current = data.pageNo;
      sourcePagination.total = data.count;
    } catch {
      // The shared API interceptor already reports the request failure.
    } finally {
      if (request === sourceRequestEpoch) sourceLoading.value = false;
    }
  };
  const closeSourceTables = () => {
    sourceRequestEpoch += 1;
    sourceVisible.value = false;
    sourceLoading.value = false;
    sourceTables.value = [];
    sourceSelectedKeys.value = [];
    sourcePagination.current = 1;
    sourcePagination.total = 0;
  };
  onBeforeUnmount(() => {
    listRequestEpoch += 1;
    sourceRequestEpoch += 1;
  });
  const onSourceSelectionChange = (rows: GeneratorSourceTable[]) => {
    sourceSelectedKeys.value = rows.map((row) => row.table_name);
  };
  const openSourceTables = async () => {
    if (!canImport.value) return;
    sourceVisible.value = true;
    sourceSelectedKeys.value = [];
    await fetchSourceTables(1);
  };
  const handleImport = async () => {
    if (!canImport.value) return false;
    if (!sourceSelectedKeys.value.length) {
      ElMessage.warning('请选择至少一张数据表');
      return false;
    }
    importLoading.value = true;
    try {
      await importGeneratorTables(sourceSelectedKeys.value);
      ElMessage.success('导入成功');
      sourceVisible.value = false;
      await fetchData(1);
      return true;
    } catch {
      return false;
    } finally {
      importLoading.value = false;
    }
  };

  const editVisible = ref(false);
  const saveLoading = ref(false);
  const formRef = ref<FormInstance>();
  const models = ref<GeneratorModel[]>([]);
  const emptyEditForm = (): GeneratorUpdateForm & {
      columns: GeneratorColumn[];
      relations: GeneratorRelation[];
      tree_config: Record<string, string>;
    } => ({
    id: 0,
    table_comment: '',
    module_name: '',
    entity_name: '',
    template_type: 'crud',
    data_owner: '' as GeneratorUpdateForm['data_owner'],
    target_edition: '' as GeneratorUpdateForm['target_edition'],
    author: '',
    tree_config: { id_field: '', parent_field: '', name_field: '' },
    relations: [],
    soft_delete: { enabled: false, field: '' },
    columns: [],
  });
  const editForm = reactive(emptyEditForm());
  let editEpoch = 0;
  watch(canDetail, (allowed) => {
    if (allowed) return;
    editEpoch += 1;
    editVisible.value = false;
    models.value = [];
    Object.assign(editForm, emptyEditForm());
  }, { flush: 'sync' });
  onBeforeUnmount(() => { editEpoch += 1; });
  const formRules = {
    table_comment: [{ required: true, message: '表说明不能为空' }],
    module_name: [{ required: true, message: '模块名称不能为空' }],
    entity_name: [{ required: true, message: '实体名称不能为空' }],
    template_type: [{ required: true, message: '模板类型不能为空' }],
    data_owner: [{ required: true, message: '请选择数据所有权' }],
    target_edition: [{ required: true, message: '请选择目标 Edition' }],
  };
  const openEdit = async (record: GeneratorRecord) => {
    if (!canDetail.value) return;
    editEpoch += 1;
    const request = editEpoch;
    try {
      const [{ data }, modelResult] = await Promise.all([
        getGeneratorDetail(record.id),
        canModels.value ? getGeneratorModels() : Promise.resolve({ data: [] as GeneratorModel[] }),
      ]);
      if (request !== editEpoch || !canDetail.value) return;
      Object.assign(editForm, {
        id: data.id,
        table_comment: data.table_comment,
        module_name: data.module_name,
        entity_name: data.entity_name,
        template_type: data.template_type === 'tree' ? 'tree' : 'crud',
        data_owner: data.data_owner,
        target_edition: data.target_edition,
        author: data.author || '',
        tree_config: {
          id_field: data.tree_config?.id_field || '',
          parent_field: data.tree_config?.parent_field || '',
          name_field: data.tree_config?.name_field || '',
        },
        relations: (data.relations || []).map((relation) => ({ ...relation })),
        soft_delete: {
          enabled: data.soft_delete?.enabled === true,
          field: data.soft_delete?.field || '',
        },
        columns: (data.columns || []).map((column) => ({ ...column })),
      });
      models.value = modelResult.data.filter(
        (model) =>
          model.id !== data.id && model.module_name === data.module_name
      );
      editVisible.value = true;
    } catch {
      // The shared API interceptor already reports the request failure.
    }
  };
  const handleSave = async () => {
    if (!canDetail.value || !canUpdate.value) return false;
    const request = editEpoch;
    const valid = await formRef.value?.validate().catch(() => false);
    if (!valid || request !== editEpoch || !canUpdate.value) return false;
    saveLoading.value = true;
    try {
      await updateGenerator({
        ...editForm,
        columns: editForm.columns.map((column) => ({
          id: column.id,
          column_comment: column.column_comment,
          is_required: column.is_required,
          is_insert: column.is_insert,
          is_update: column.is_update,
          is_lists: column.is_lists,
          is_query: column.is_query,
          query_type: column.query_type,
          view_type: column.view_type,
          dict_type: column.dict_type,
        })),
      });
      ElMessage.success('保存成功');
      editVisible.value = false;
      await fetchData(pagination.current);
      return true;
    } catch {
      return false;
    } finally {
      saveLoading.value = false;
    }
  };
  const addRelation = () => {
    const first = models.value[0];
    if (!first) {
      ElMessage.warning('暂无可关联的生成配置');
      return;
    }
    editForm.relations.push({
      target_table_id: first.id,
      name: '',
      type: 'belongsTo',
      local_key: 'id',
      foreign_key: 'id',
    });
  };
  const removeRelation = (index: number) => editForm.relations.splice(index, 1);
  const relationKey = (relation: GeneratorRelation, index: number) =>
    `${relation.target_table_id}-${index}`;
  const softDeleteColumns = computed(() =>
    editForm.columns.filter(
      (column) => column.is_pk !== 1 && column.column_name !== 'tenant_id'
    )
  );

  const handleSync = async (record: GeneratorRecord) => {
    if (!canSync.value) return;
    try {
      await syncGenerator(record.id);
      ElMessage.success('同步成功');
      await fetchData(pagination.current);
    } catch {
      // The shared API interceptor already reports the request failure.
    }
  };
  const handleDelete = async (record: GeneratorRecord) => {
    if (!canDelete.value) return;
    try {
      await deleteGenerator([record.id]);
      ElMessage.success('删除成功');
      renderData.value = renderData.value.filter((row) => row.id !== record.id);
      selectedKeys.value = [];
      await fetchData(pagination.current);
    } catch {
      // The shared API interceptor already reports the request failure.
    }
  };

  const previewStatusText = {
    create: '新增',
    merge: '待合并',
    unchanged: '无变化',
    conflict: '冲突',
  } as const;
  const previewStatusType = {
    create: 'success',
    merge: 'warning',
    unchanged: 'info',
    conflict: 'danger',
  } as const;
  const previewVisible = ref(false);
  const previewFiles = ref<GeneratorPreviewFile[]>([]);
  const previewActiveKey = ref('');
  const previewLoading = ref(false);
  const previewError = ref('');
  const previewRecord = ref<GeneratorRecord | null>(null);
  let previewEpoch = 0;
  const closePreview = () => {
    previewEpoch += 1;
    previewLoading.value = false;
    previewRecord.value = null;
    previewFiles.value = [];
    previewActiveKey.value = '';
    previewError.value = '';
  };
  watch(canPreview, (allowed) => {
    if (allowed) return;
    previewVisible.value = false;
    closePreview();
  }, { flush: 'sync' });
  onBeforeUnmount(closePreview);
  const openPreview = async (record: GeneratorRecord) => {
    if (!canPreview.value) return;
    previewEpoch += 1;
    const request = previewEpoch;
    previewRecord.value = record;
    previewVisible.value = true;
    previewLoading.value = true;
    previewError.value = '';
    previewFiles.value = [];
    previewActiveKey.value = '';
    try {
      const { data } = await previewGenerator(record.id);
      if (request !== previewEpoch || !previewVisible.value) return;
      previewFiles.value = data;
      previewActiveKey.value = data[0]?.path || '';
    } catch {
      if (request !== previewEpoch || !previewVisible.value) return;
      previewError.value =
        '代码预览读取失败；未生成任何文件。请检查权限或请求回执后重试。';
    } finally {
      if (request === previewEpoch && previewVisible.value)
        previewLoading.value = false;
    }
  };
  const retryPreview = () => {
    if (previewRecord.value && !previewLoading.value)
      openPreview(previewRecord.value);
  };
  const copyPreview = async (content: string) => {
    await navigator.clipboard.writeText(content);
    ElMessage.success('已复制');
  };

  const generateLoading = ref(false);
  const archive = ref<{ url: string; name: string }>();
  const archiveLink = ref<HTMLAnchorElement>();
  let downloadEpoch = 0;
  let releaseTimer: ReturnType<typeof setTimeout> | undefined;
  const clearArchive = () => {
    downloadEpoch += 1;
    clearTimeout(releaseTimer);
    if (archive.value) URL.revokeObjectURL(archive.value.url);
    archive.value = undefined;
  };
  onBeforeUnmount(clearArchive);
  onDeactivated(clearArchive);
  watch(canGenerate, (allowed) => {
    if (!allowed) clearArchive();
  });
  const generateSelected = async () => {
    if (generateLoading.value || !canGenerate.value || !selectedKeys.value.length) return;
    clearArchive();
    const epoch = downloadEpoch;
    generateLoading.value = true;
    try {
      const { data } = await generateGenerator(selectedKeys.value);
      if (epoch !== downloadEpoch) return;
      // Consume the token once. A manual save reuses the same in-memory ZIP.
      const blob = await downloadGenerator(data.download_token);
      if (epoch !== downloadEpoch) return;
      archive.value = { url: URL.createObjectURL(blob), name: data.file_name };
      releaseTimer = setTimeout(clearArchive, 600_000);
      await nextTick();
      if (epoch !== downloadEpoch) return;
      archiveLink.value?.click();
      ElMessage.success('已请求下载，如未保存可在 10 分钟内点击“重新保存 ZIP”');
      generatorTable.value?.clearSelection();
      selectedKeys.value = [];
    } catch {
      if (epoch === downloadEpoch) ElMessage.error('生成或下载失败，请检查当前会话及生成配置');
    } finally {
      generateLoading.value = false;
    }
  };

  const queryTypes = ['=', '<>', '>', '>=', '<', '<=', 'like', 'between'];
  const viewTypes = [
    'input',
    'textarea',
    'select',
    'radio',
    'checkbox',
    'switch',
    'date',
    'datetime',
    'number',
  ];
</script>

<style scoped lang="less">
  .code-preview {
    max-height: 62vh;
    margin: 0;
    padding: 16px;
    overflow: auto;
    color: var(--el-text-color-primary);
    background: var(--el-fill-color-light);
    border-radius: 4px;
    white-space: pre;
  }
</style>
