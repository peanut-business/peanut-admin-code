<template>
  <el-drawer
    :model-value="true"
    :title="`${editable ? '绑定 API' : '查看 API 绑定'} · ${menuName}`"
    :close-on-click-modal="false"
    :close-on-press-escape="!saving"
    :show-close="!saving"
    direction="rtl"
    size="min(860px, 92vw)"
    @update:model-value="close"
  >
    <el-alert
      v-if="detailError || catalogError || saveError"
      :title="detailError || catalogError || saveError || ''"
      type="error"
      :closable="false"
      show-icon
    >
      <el-button link @click="reload">重新读取绑定</el-button>
    </el-alert>
    <div v-loading="reading || loadingChoices" :aria-busy="reading || loadingChoices">
      <template v-if="snapshot">
        <el-alert
          v-if="snapshot.staged || tenantDefaults"
          type="info"
          :closable="false"
          :title="snapshot.staged ? '保存为直接授权配置，启用直接授权后生效。' : '修改租户后台的菜单绑定，实际访问仍受本租户的角色授权和套餐限制。'"
        />
        <el-form label-position="top" :disabled="saving">
          <el-form-item label="搜索接口">
            <el-input
              v-model="search"
              placeholder="搜索说明、路径、模块或控制器"
              maxlength="120"
              clearable
            />
          </el-form-item>
          <div class="pa-page-results-toolbar">
            <span aria-live="polite">已选 {{ selectedIds.length }} 个接口</span>
            <div class="pa-page-results-actions pa-page-results-actions--right">
              <el-button @click="setExpanded(true)">展开全部</el-button>
              <el-button @click="setExpanded(false)">收起全部</el-button>
            </div>
          </div>
          <el-table
            :key="tableKey"
            :data="tree"
            row-key="key"
            :default-expand-all="defaultExpanded"
            :empty-text="search.trim() || editable ? '没有符合条件的接口' : '暂无关联接口'"
          >
            <el-table-column label="业务范围 / 模块 / 控制器 / 接口" prop="label" min-width="360" show-overflow-tooltip />
            <el-table-column label="接口说明" min-width="220" show-overflow-tooltip>
              <template #default="{ row }">
                <template v-if="row.api">
                  {{ row.api.summary || row.api.description || '未登记说明' }}
                </template>
              </template>
            </el-table-column>
            <el-table-column label="方法" width="90" prop="api.method" />
            <el-table-column label="Action" min-width="130" prop="api.action" show-overflow-tooltip />
            <el-table-column :label="editable ? '选择' : '已关联'" width="88" align="center">
              <template #default="{ row }">
                <el-checkbox
                  v-if="row.api"
                  :model-value="selection.has(row.api.id)"
                  :disabled="!editable || saving || loadingChoices || (!availableIds.has(row.api.id) && !selection.has(row.api.id))"
                  :aria-label="`选择 ${row.api.method} ${row.api.path}`"
                  @change="toggle(row.api.id, $event === true)"
                />
              </template>
            </el-table-column>
          </el-table>
          <el-form-item v-if="editable" label="变更原因" required>
            <el-input v-model="reason" maxlength="500" type="textarea" />
          </el-form-item>
        </el-form>
      </template>
    </div>
    <template #footer>
      <div class="menu-api-drawer-actions">
        <el-button :disabled="saving" @click="close">{{ editable ? '取消' : '关闭' }}</el-button>
        <el-button
          v-if="editable"
          type="primary"
          :loading="saving"
          :disabled="loadingChoices || !!catalogError || !snapshot || !hasChanges || !reason.trim() || selectedIds.length > 2000 || !!saveError"
          @click="save"
        >保存绑定</el-button>
      </div>
    </template>
  </el-drawer>
</template>

<script lang="ts" setup>
  import { computed, onMounted, ref } from 'vue';
  import { useAsyncAction } from '@peanut-admin/vue';
  import useTreeExpansion from '../../services/tree-expansion';
  import { apiDirectoryTree, matchesApiDirectoryEntry, type ApiScope } from '../../services/api-directory-tree';
  import type { components } from '../../generated/openapi';

  type MenuApiBinding = components['schemas']['MenuApiBinding'];
  type MenuApiChoice = components['schemas']['MenuApiChoice'];
  type MenuApiChoices = components['schemas']['MenuApiChoices'];
  type MenuApiBindingWrite = components['schemas']['MenuApiBindingWrite'];

  const props = defineProps<{
    menuKey: string;
    menuName: string;
    scope: ApiScope;
    tenantDefaults?: boolean;
    access: {
      detail: (menuKey: string, signal: AbortSignal) => Promise<MenuApiBinding>;
      catalog: (params: {
        menu_key: string;
        search?: string;
        page_no?: number;
        page_size?: number;
      }, signal: AbortSignal) => Promise<MenuApiChoices>;
      replace?: (data: MenuApiBindingWrite, signal: AbortSignal) => Promise<MenuApiBinding>;
    };
  }>();

  const { defaultExpanded, tableKey, setExpanded } = useTreeExpansion();
  const emit = defineEmits<{ close: []; saved: [] }>();
  const errorMessage = (error: unknown) =>
    error instanceof Error ? error.message : '菜单 API 绑定请求失败。';
  const { loading: reading, error: detailError, run: read } = useAsyncAction(errorMessage);
  const { loading: saving, error: saveError, run: write, cancel: clearSaveError } =
    useAsyncAction(errorMessage);
  const snapshot = ref<MenuApiBinding>();
  const editable = computed(() => !!props.access.replace && snapshot.value?.writable === true);
  const selectedIds = ref<string[]>([]);
  const choices = ref<MenuApiChoice[]>([]);
  const search = ref('');
  const reason = ref('');
  const { loading: loadingChoices, error: catalogError, run: readChoices, cancel: resetChoices } =
    useAsyncAction(errorMessage);
  const selection = computed(() => new Set(selectedIds.value));
  const availableIds = computed(() => new Set(choices.value.map((api) => api.id)));
  const tree = computed(() => {
    const choicesById = new Map(choices.value.map((api) => [api.id, api]));
    snapshot.value?.apis?.forEach((api) => choicesById.set(api.id, api));
    selectedIds.value.forEach((id) => {
      if (!choicesById.has(id)) choicesById.set(id, { id, method: '', path: '' });
    });
    const keyword = search.value.trim().toLowerCase();
    return apiDirectoryTree(
      [...choicesById.values()].filter((api) => matchesApiDirectoryEntry(api, keyword)),
      () => props.scope,
    );
  });

  async function loadChoices() {
    const result = await readChoices(async ({ signal }) => {
      const pageSize = 100;
      const request = (page: number) => props.access.catalog({
        menu_key: props.menuKey, page_no: page, page_size: pageSize,
      }, signal);
      const first = await request(1);
      const pages = Math.ceil(first.total / pageSize);
      const remaining = await Promise.all(
        Array.from({ length: Math.max(0, pages - 1) }, (_, index) => request(index + 2)),
      );
      const items = [first, ...remaining].flatMap((page) => page.items);
      if (remaining.some((page) => page.total !== first.total) ||
        items.length !== first.total || new Set(items.map((item) => item.id)).size !== first.total) {
        throw new Error('接口目录在读取时发生变化，请重试。');
      }
      return items;
    });
    if (result.status === 'completed') choices.value = result.data;
  }

  const hasChanges = computed(() => {
    const original = snapshot.value?.api_ids;
    return original && (selectedIds.value.length !== original.length ||
      selectedIds.value.some((id) => !original.includes(id)));
  });

  function toggle(id: string, selected: boolean) {
    if (selected && !selectedIds.value.includes(id)) selectedIds.value.push(id);
    if (!selected) selectedIds.value = selectedIds.value.filter((value) => value !== id);
  }

  async function reload() {
    if (reading.value || saving.value) return;
    resetChoices();
    choices.value = [];
    clearSaveError();
    snapshot.value = undefined;
    const result = await read(({ signal }) => props.access.detail(props.menuKey, signal));
    if (result.status !== 'completed') return;
    snapshot.value = result.data;
    selectedIds.value = [...result.data.api_ids];
    await loadChoices();
  }

  async function save() {
    if (!editable.value || loadingChoices.value || catalogError.value || !snapshot.value ||
      !hasChanges.value || !reason.value.trim() || saveError.value) return;
    const data = {
      menu_key: props.menuKey,
      expected_revision: snapshot.value.revision,
      api_ids: [...selectedIds.value],
      change_reason: reason.value.trim(),
    };
    const { replace } = props.access;
    if (!replace) return;
    const result = await write(({ signal }) => replace(data, signal));
    if (result.status === 'completed') emit('saved');
  }

  function close() {
    if (!saving.value) emit('close');
  }

  onMounted(reload);
</script>

<style scoped>
  .menu-api-drawer-actions {
    display: flex;
    justify-content: flex-start;
  }
</style>
