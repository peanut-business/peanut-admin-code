<template>
  <PageContent class="pa-list-page">
    <PageHeader>
      <h1>{{ $t('menu.system.menu') }}</h1>
      <p class="pa-page-header__description">
        {{
          $t(
            readOnly
              ? 'systemMenu.page.catalogDescription'
              : 'systemMenu.page.description'
          )
        }}
      </p>
      <template #actions>
        <el-button v-if="canManageMenus('create')" type="primary" @click="handleAdd()">
          <template #icon><Plus /></template>
          {{ $t('systemMenu.operation.create') }}
        </el-button>
      </template>
    </PageHeader>
    <el-card class="general-card">
      <MenuFilterBar
        v-model="criteria"
        :module-keys="moduleKeys"
        :type-labels="menuTypeLabels"
      />
      <div class="pa-page-results-toolbar pa-page-results-toolbar--standalone">
        <span v-if="result.filtered" aria-live="polite">命中 {{ result.count }} 项</span>
        <div class="pa-page-results-actions pa-page-results-actions--right">
          <el-button @click="setExpanded(true)">展开全部</el-button>
          <el-button @click="setExpanded(false)">收起全部</el-button>
          <el-dropdown
            trigger="click"
            placement="bottom-end"
            @command="fetchData"
          >
            <el-button>
              {{ $t('page.tableActions') }}
              <el-icon class="el-icon--right"><ArrowDown /></el-icon>
            </el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item command="refresh" :icon="Refresh">
                  {{ $t('systemMenu.operation.refresh') }}
                </el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </div>
      </div>
      <el-alert
        v-if="loadFailed && !loading"
        class="pa-page-list-error"
        :title="$t('page.listError')"
        type="error"
        :closable="false"
        show-icon
      >
        <el-button link type="danger" @click="fetchData">
          {{ $t('page.retry') }}
        </el-button>
      </el-alert>
      <el-table
        v-if="!loadFailed"
        v-loading="loading"
        class="pa-page-table"
        row-key="menu_key"
        :data="result.rows"
        :empty-text="result.filtered ? '没有符合条件的菜单' : undefined"
        border
        :key="tableKey"
        :default-expand-all="defaultExpanded"
        :tree-props="{ children: 'children' }"
      >
        <el-table-column prop="name" :label="$t('systemMenu.columns.name')" min-width="200" show-overflow-tooltip>
          <template #default="{ row }">
            {{ row.name }}
            <el-text v-if="result.contextKeys.has(row.menu_key)" type="info" size="small">上级路径</el-text>
          </template>
        </el-table-column>
        <el-table-column prop="menu_key" label="菜单标识" min-width="160" show-overflow-tooltip />
        <el-table-column label="来源" width="104">
          <template #default="{ row }">
            <el-tag>{{ menuSourceLabel(row.source, row.module_key) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="module_key" label="所属模块" min-width="135" show-overflow-tooltip />
        <el-table-column :label="$t('systemMenu.columns.type')" width="84">
          <template #default="{ row }">
            <el-tag :type="typeColor[row.type as MenuType]">{{
              menuTypeLabels[menuMetadata(row).type]
            }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column
          :label="$t('systemMenu.field.navigationMode')"
          width="112"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <span v-if="row.type === 'C'">
              {{ $t(`systemMenu.navigation.${row.navigation_mode ?? 'route'}`) }}
            </span>
          </template>
        </el-table-column>
        <el-table-column
          prop="icon"
          :label="$t('systemMenu.columns.icon')"
          width="110"
          show-overflow-tooltip
        />
        <el-table-column
          v-if="!directAuthorization"
          prop="perms"
          :label="$t('systemMenu.columns.perms')"
          min-width="140"
          show-overflow-tooltip
        />
        <el-table-column
          prop="sort"
          :label="$t('systemMenu.columns.sort')"
          width="72"
        />
        <el-table-column :label="$t('systemMenu.columns.status')" width="84" fixed="right">
          <template #default="{ row }">
            <el-switch
              v-if="canManageMenus('status') && row.status === 'active'"
              :model-value="row.status === 'active' && row.is_disable === 0"
              @change="
                (v: string | number | boolean) =>
                  handleStatus(row, v as boolean)
              "
            />
            <el-tag
              v-else
              :type="
                row.status !== 'active'
                  ? 'info'
                  : row.is_disable === 0
                  ? 'success'
                  : 'danger'
              "
              >{{
                row.status !== 'active'
                  ? $t('systemMenu.status.retired')
                  : row.is_disable === 0
                  ? $t('systemMenu.status.enabled')
                  : $t('systemMenu.status.disabled')
              }}</el-tag
            >
          </template>
        </el-table-column>
        <el-table-column
          v-if="canManageMenus('create') || canManageMenus('update') || canManageMenus('delete')"
          :label="$t('systemMenu.columns.operations')"
          width="280"
        >
          <template #default="{ row }">
            <el-space>
              <el-button
                v-if="canManageMenus('create') && row.type !== 'A' && row.node_type !== 'link' && row.status === 'active'"
                link
                size="small"
                @click="handleAdd(row)"
                >{{ $t('systemMenu.operation.addChild') }}</el-button
              >
              <el-button
                v-if="canManageMenus('update') && row.status === 'active'"
                link
                size="small"
                @click="handleEdit(row)"
                >{{ $t('systemMenu.operation.edit') }}</el-button
              >
              <el-popconfirm
                v-if="canManageMenus('delete') && !row.managed"
                :title="$t('systemMenu.delete.confirm')"
                @confirm="handleDelete(row)"
              >
                <template #reference>
                  <el-button
                    link
                    type="danger"
                    size="small"
                    >{{ $t('systemMenu.operation.delete') }}</el-button
                  >
                </template>
              </el-popconfirm>
            </el-space>
          </template>
        </el-table-column>
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
    </el-card>

    <el-dialog
      v-if="!readOnly"
      v-model="modalVisible"
      class="pa-page-form-dialog"
      :title="
        isEdit
          ? $t('systemMenu.modal.editTitle')
          : $t('systemMenu.modal.addTitle')
      "
      :close-on-click-modal="false"
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-position="top">
        <el-form-item prop="type" :label="$t('systemMenu.field.type')">
          <el-radio-group v-model="form.type" :disabled="form.managed">
            <el-radio-button label="M">{{
              $t('systemMenu.type.M')
            }}</el-radio-button>
            <el-radio-button label="C">{{
              $t('systemMenu.type.C')
            }}</el-radio-button>
            <el-radio-button label="A">{{
              $t('systemMenu.type.A')
            }}</el-radio-button>
          </el-radio-group>
        </el-form-item>
        <el-form-item prop="parent_key" :label="$t('systemMenu.field.pid')">
          <el-tree-select
            v-model="form.parent_key"
            :data="parentTree"
            :props="{ value: 'menu_key', label: 'name', children: 'children' }"
            :placeholder="$t('systemMenu.field.pid.placeholder')"
            clearable
            check-strictly
          />
        </el-form-item>
        <el-form-item prop="name" :label="$t('systemMenu.field.name')">
          <el-input
            v-model="form.name"
            :placeholder="$t('systemMenu.field.name.placeholder')"
          />
        </el-form-item>
        <el-form-item
          v-if="form.type !== 'A'"
          prop="icon"
          :label="$t('systemMenu.field.icon')"
        >
          <el-input
            v-model="form.icon"
            :placeholder="$t('systemMenu.field.icon.placeholder')"
          />
        </el-form-item>
        <el-form-item
          v-if="form.type === 'C'"
          prop="navigation_mode"
          :label="$t('systemMenu.field.navigationMode')"
        >
          <el-select v-model="form.navigation_mode" :disabled="form.managed">
            <el-option
              v-for="mode in navigationModes"
              :key="mode"
              :value="mode"
              :label="$t(`systemMenu.navigation.${mode}`)"
            />
          </el-select>
        </el-form-item>
        <el-form-item
          v-if="form.type !== 'M'"
          prop="paths"
          :label="
            $t(
              form.type === 'A'
                ? 'systemMenu.field.action'
                : destinationField
            )
          "
        >
          <el-input
            v-model="form.paths"
            :disabled="form.managed"
            :placeholder="
              $t(
                form.type === 'A'
                  ? 'systemMenu.field.action.placeholder'
                  : `${destinationField}.placeholder`
              )
            "
          />
          <p v-if="form.type === 'A'">{{
            $t('systemMenu.field.action.hint')
          }}</p>
        </el-form-item>
        <el-form-item
          v-if="form.type === 'C' && form.navigation_mode === 'route'"
          prop="component"
          :label="$t('systemMenu.field.component')"
        >
          <el-input
            v-model="form.component"
            :disabled="form.managed"
            :placeholder="$t('systemMenu.field.component.placeholder')"
          />
        </el-form-item>
        <el-form-item
          v-if="!directAuthorization"
          prop="perms"
          :label="$t('systemMenu.field.perms')"
        >
          <el-select
            v-model="form.perms"
            :disabled="permissionLoading || !!permissionError"
            :loading="permissionLoading"
            filterable
            clearable
            :placeholder="
              $t(
                form.managed
                  ? 'systemMenu.field.perms.managed.placeholder'
                  : 'systemMenu.field.perms.placeholder'
              )
            "
          >
            <el-option
              v-if="
                form.managed &&
                form.perms &&
                !permissionOptions.some((item) => item.key === form.perms)
              "
              :value="form.perms"
              :label="`${$t('systemMenu.field.perms.default')}（${
                form.perms
              }）`"
            />
            <el-option
              v-for="permission in permissionOptions"
              :key="permission.key"
              :value="permission.key"
              :label="`${permission.name}（${permission.key}）`"
            />
          </el-select>
          <p>{{
            $t(
              form.managed
                ? 'systemMenu.field.perms.managed.hint'
                : 'systemMenu.field.perms.hint'
            )
          }}</p>
          <el-alert
            v-if="permissionError"
            :title="permissionError"
            type="error"
            :closable="false"
          />
        </el-form-item>
        <el-form-item prop="sort" :label="$t('systemMenu.field.sort')">
          <el-input-number v-model="form.sort" :min="0" style="width: 160px" />
        </el-form-item>
        <el-form-item :label="$t('systemMenu.field.flags')">
          <el-space size="large">
            <el-checkbox v-model="showChecked">
              {{ $t('systemMenu.field.isShow') }}
            </el-checkbox>
            <el-checkbox
              v-if="form.type === 'C' && form.navigation_mode === 'route'"
              v-model="cacheChecked"
            >
              {{ $t('systemMenu.field.isCache') }}
            </el-checkbox>
          </el-space>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="modalVisible = false">取消</el-button>
        <el-button
          v-if="canManageMenus(isEdit ? 'update' : 'create')"
          type="primary"
          :loading="submitLoading"
          :disabled="!directAuthorization && (permissionLoading || !!permissionError)"
          @click="handleSubmit"
          >保存</el-button
        >
      </template>
    </el-dialog>
  </PageContent>
</template>

<script lang="ts" setup>
  import { computed, ref, reactive, onBeforeUnmount, watch } from 'vue';
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import { useRoute } from 'vue-router';
  import { hasMenuAction } from '@/hooks/permission';
  import { useAppStore, useUserStore } from '@/store';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import type { FormInstance, TagProps } from 'element-plus';
  import { ArrowDown, Plus, Refresh } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import useTreeExpansion from '@/services/tree-expansion';
  import menuSourceLabel from '@/services/menu-source';
  import {
    emptyMenuFilterCriteria,
    filterMenus,
    menuFilterModuleKeys,
  } from '@/services/menu-filters';
  import MenuFilterBar from '@/components/menu/MenuFilterBar.vue';
  import {
    getRolePermissionCatalog,
    type RolePermissionOption,
  } from '@/api/system/role';
  import {
    getMenuAll,
    getMenuList,
    addMenu,
    editMenu,
    deleteMenu,
    updateMenuStatus,
    type MenuRecord,
    type MenuForm,
    type MenuType,
  } from '@/api/system/menu';

  const props = defineProps<{ readOnly?: boolean }>();
  const { t } = useI18n();
  const route = useRoute();
  const appStore = useAppStore();
  const userStore = useUserStore();
  const directAuthorization = computed(() => userStore.authorization_source === 'direct');
  const canManageMenus = (action: 'create' | 'update' | 'delete' | 'status') =>
    !props.readOnly &&
    hasMenuAction(
      `core.menu.management.${action}`,
      directAuthorization.value ? '' : route.path,
      'core.menu.manage'
    );
  const { loading, setLoading } = useLoading(true);
  const renderData = ref<MenuRecord[]>([]);
  const legacyNodeTypes = { M: 'group', C: 'page', A: 'action' } as const;
  const menuTypeLabels = computed(() => ({
    group: t('systemMenu.type.M'),
    page: t('systemMenu.type.C'),
    action: t('systemMenu.type.A'),
    operation: t('systemMenu.type.operation'),
    link: t('systemMenu.type.link'),
  }));
  const menuMetadata = (row: MenuRecord) => ({
    source: row.source,
    moduleKey: row.module_key,
    type: row.node_type ?? legacyNodeTypes[row.type],
  });
  const criteria = ref(emptyMenuFilterCriteria());
  const moduleKeys = computed(() =>
    menuFilterModuleKeys(renderData.value, menuMetadata)
  );
  const result = computed(() =>
    filterMenus(renderData.value, menuMetadata, criteria.value)
  );

  const typeColor: Record<MenuType, TagProps['type']> = {
    M: 'primary',
    C: 'success',
    A: 'info',
  };

  const loadFailed = ref(false);
  let listRequest = 0;
  const fetchData = async () => {
    listRequest += 1;
    const request = listRequest;
    renderData.value = [];
    setLoading(true);
    loadFailed.value = false;
    try {
      const { data } = await (props.readOnly ? getMenuAll() : getMenuList());
      if (request === listRequest) renderData.value = data;
    } catch {
      if (request === listRequest) loadFailed.value = true;
    } finally {
      if (request === listRequest) setLoading(false);
    }
  };
  watch(() => props.readOnly, fetchData, { immediate: true });

  // ---- 上级菜单选择树：只允许挂在 M/C 下，按钮(A)不能当父级 ----
  interface MenuParentOption {
    menu_key: string | null;
    name: string;
    children: MenuParentOption[];
  }

  const parentTree = computed<MenuParentOption[]>(() => {
    if (form.type === 'A') {
      const pages = (nodes: MenuRecord[]): MenuParentOption[] =>
        nodes.filter((node) => node.menu_key !== form.menu_key).flatMap((node) => [
          ...(node.type === 'C' && node.node_type !== 'link' && node.status === 'active'
            ? [{ menu_key: node.menu_key, name: node.name, children: [] }]
            : []),
          ...pages(node.children || []),
        ]);
      return pages(renderData.value);
    }
    const strip = (nodes: MenuRecord[]): MenuParentOption[] =>
      nodes
        .filter(
          (n) =>
            n.menu_key !== form.menu_key &&
            n.type !== 'A' && n.node_type !== 'link' && n.status === 'active' &&
            (!form.managed ||
              form.source !== 'module' ||
              (n.source === 'module' && n.type === 'M') ||
              n.menu_key === form.parent_key)
        )
        .map((n) => ({
          menu_key: n.menu_key,
          name: n.name,
          children: n.children ? strip(n.children) : [],
        }));
    return [
      {
        menu_key: null,
        name: t('systemMenu.field.pid.root'),
        children: strip(renderData.value),
      },
    ];
  });

  // ---- 弹窗 & 表单 ----
  const modalVisible = ref(false);
  const isEdit = ref(false);
  const submitLoading = ref(false);
  const formRef = ref<FormInstance>();
  const permissionOptions = ref<RolePermissionOption[]>([]);
  const permissionLoading = ref(false);
  const permissionError = ref('');
  let permissionRequest = 0;
  onBeforeUnmount(() => {
    permissionRequest += 1;
  });

  const loadPermissions = async () => {
    permissionRequest += 1;
    const request = permissionRequest;
    permissionLoading.value = true;
    permissionError.value = '';
    permissionOptions.value = [];
    try {
      const first = (
        await getRolePermissionCatalog({
          page_no: 1,
          page_size: 100,
        })
      ).data;
      const pages = Math.min(100, Math.max(1, Math.ceil(first.total / 100)));
      const buckets: RolePermissionOption[][] = new Array(pages);
      buckets[0] = first.items;
      if (pages > 1) {
        let nextPage = 2;
        const worker = async () => {
          if (nextPage > pages || request !== permissionRequest) return;
          const page = nextPage;
          nextPage += 1;
          const { data } = await getRolePermissionCatalog({
            page_no: page,
            page_size: 100,
          });
          if (!data.items.length && page < pages)
            throw new Error(t('systemMenu.field.perms.error'));
          buckets[page - 1] = data.items;
          await worker();
        };
        await Promise.all(
          Array.from({ length: Math.min(4, pages - 1) }, () => worker())
        );
      }
      if (request === permissionRequest)
        permissionOptions.value = buckets.flat();
    } catch (error) {
      if (request === permissionRequest)
        permissionError.value =
          error instanceof Error
            ? error.message
            : t('systemMenu.field.perms.error');
    } finally {
      if (request === permissionRequest) permissionLoading.value = false;
    }
  };

  const navigationModes = [
    'route',
    'internal',
    'external',
    'external-new-window',
    'iframe',
  ] as const satisfies readonly NonNullable<MenuForm['navigation_mode']>[];

  const defaultForm = (): MenuForm => ({
    id: undefined,
    parent_key: null,
    managed: false,
    type: 'C',
    name: '',
    icon: '',
    sort: 0,
    perms: '',
    paths: '',
    navigation_mode: 'route',
    component: '',
    is_cache: 0,
    is_show: 1,
    is_disable: 0,
  });
  const form = reactive<MenuForm>(defaultForm());
  const destinationField = computed(() => {
    if (form.navigation_mode === 'internal')
      return 'systemMenu.field.internalUrl';
    if (form.navigation_mode === 'iframe') return 'systemMenu.field.iframeUrl';
    if (form.navigation_mode !== 'route') return 'systemMenu.field.externalUrl';
    return 'systemMenu.field.paths';
  });

  // 布尔勾选 ↔ 后端 0/1 映射
  const showChecked = computed({
    get: () => form.is_show === 1,
    set: (v: boolean) => {
      form.is_show = v ? 1 : 0;
    },
  });
  const cacheChecked = computed({
    get: () => form.is_cache === 1,
    set: (v: boolean) => {
      form.is_cache = v ? 1 : 0;
    },
  });

  const rules = {
    name: [{ required: true, message: t('systemMenu.field.name.required') }],
    type: [{ required: true, message: t('systemMenu.field.type.required') }],
  };

  const { defaultExpanded, tableKey, setExpanded } = useTreeExpansion();
  watch(criteria, () => setExpanded(true));

  const resetForm = (patch: Partial<MenuForm> = {}) => {
    permissionRequest += 1;
    permissionError.value = '';
    permissionLoading.value = false;
    permissionOptions.value = [];
    Object.assign(form, defaultForm(), patch);
  };

  const handleAdd = (parent?: MenuRecord) => {
    if (!canManageMenus('create')) return;
    isEdit.value = false;
    resetForm({ parent_key: parent?.menu_key ?? null });
    modalVisible.value = true;
    if (!directAuthorization.value) loadPermissions();
  };

  const handleEdit = (record: MenuRecord) => {
    if (!canManageMenus('update')) return;
    isEdit.value = true;
    resetForm({ ...record, children: undefined });
    modalVisible.value = true;
    if (!directAuthorization.value) loadPermissions();
  };

  const handleSubmit = async () => {
    if (!canManageMenus(isEdit.value ? 'update' : 'create')) return;
    if (!directAuthorization.value && (permissionLoading.value || permissionError.value)) return;
    const valid = await formRef.value?.validate().catch(() => false);
    if (!valid || !form.type || !form.name) return;
    submitLoading.value = true;
    try {
      const navigationMode = form.type === 'C' ? form.navigation_mode : 'route';
      const payload = {
        name: form.name,
        type: form.type,
        icon: form.icon,
        sort: form.sort,
        is_show: form.is_show,
        parent_key: form.parent_key || null,
        ...(!directAuthorization.value ? { perms: form.perms || '' } : {}),
        paths: form.type === 'M' ? '' : form.paths,
        navigation_mode: navigationMode,
        component: navigationMode === 'route' ? form.component : '',
        is_cache: form.type === 'C' && navigationMode === 'route' ? form.is_cache : 0,
        is_disable: form.is_disable,
      };
      if (isEdit.value) {
        await editMenu({ menu_key: form.menu_key, ...payload });
      } else {
        await addMenu(payload);
      }
      ElMessage.success(t('systemMenu.tip.success'));
      modalVisible.value = false;
      await Promise.all([
        fetchData(),
        appStore.menuFromServer ? appStore.fetchServerMenuConfig() : undefined,
      ]);
    } finally {
      submitLoading.value = false;
    }
  };

  const handleDelete = async (record: MenuRecord) => {
    if (!canManageMenus('delete')) return;
    await deleteMenu(record.menu_key);
    ElMessage.success(t('systemMenu.tip.success'));
    await Promise.all([
      fetchData(),
      appStore.menuFromServer ? appStore.fetchServerMenuConfig() : undefined,
    ]);
  };

  const handleStatus = async (record: MenuRecord, enabled: boolean) => {
    if (!canManageMenus('status')) return;
    await updateMenuStatus(record.menu_key, enabled ? 0 : 1);
    record.is_disable = enabled ? 0 : 1;
    ElMessage.success(t('systemMenu.tip.success'));
    if (appStore.menuFromServer) await appStore.fetchServerMenuConfig();
  };
</script>

<script lang="ts">
  export default {
    name: 'SystemMenu',
  };
</script>
