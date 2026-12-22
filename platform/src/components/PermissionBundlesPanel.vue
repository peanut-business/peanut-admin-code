<template>
    <PageHeader>
      <h1>{{ title }}</h1>
      <p class="pa-page-header__description">{{ panelDescriptions[section] }}</p>
      <template #actions>
        <el-button
          v-if="section === 'bundles' && canCreate"
          type="primary"
          :disabled="saving || loading || !!error"
          @click="create"
        >{{ platformPermissionBundleCreate.label }}</el-button>
      </template>
    </PageHeader>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <section v-if="section === 'bundles'" class="platform-list-panel">
      <PageToolbar label="权限目录筛选" class="pa-page-query permission-main-toolbar">
        <el-select v-model="audience" aria-label="权限安全域" :disabled="saving">
          <el-option label="租户业务权限" value="tenant" />
          <el-option label="平台权限" value="platform" />
        </el-select>
        <el-input v-model="search" placeholder="搜索权限包" aria-label="搜索权限包" clearable />
      </PageToolbar>
      <div class="pa-page-results-toolbar">
        <span>{{ visibleBundles.length }} 个权限包</span>
        <el-dropdown trigger="click" :disabled="loading || saving" @command="load">
          <el-button>列表操作</el-button>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item command="refresh">刷新列表</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </div>
      <el-table class="pa-page-table"
        v-loading="loading"
        :data="visibleBundles"
        max-height="440"
        row-key="key"
        empty-text="暂无权限包"
      >
        <el-table-column prop="name" label="权限包" />
        <el-table-column prop="key" label="标识" />
        <el-table-column prop="module_key" label="模块" />
        <el-table-column prop="status" label="状态" width="90" />
        <el-table-column label="关联 API" width="100"
          ><template #default="{ row }">{{
            row.api_ids.length
          }}</template></el-table-column
        >
        <el-table-column label="来源" width="130"
          ><template #default="{ row }">{{
            sourceLabel(row)
          }}</template></el-table-column
        >
        <el-table-column label="操作" width="180"
          ><template #default="{ row }"
            ><el-button
              v-if="canReadBindings && canReadApis"
              link
              :disabled="saving || loading"
              @click="open(row)"
              >关联 API</el-button>
            <el-button
              v-if="canUpdate && row.source === 'custom'"
              link
              :disabled="saving"
              @click="edit(row)"
              >{{ platformPermissionBundleUpdate.label }}</el-button
            ></template
          ></el-table-column
        >
        <template #empty><el-empty :image-size="64" description="暂无权限包" /></template>
      </el-table>
    </section>
    <section v-if="section === 'apis'" class="platform-list-panel">
      <PageToolbar label="权限目录筛选" class="pa-page-query permission-main-toolbar">
        <el-select v-model="apiAudience" aria-label="业务范围">
          <el-option label="全部业务范围" value="all" />
          <el-option label="租户" value="tenant" />
          <el-option label="平台" value="platform" />
        </el-select>
        <el-select v-model="apiAccessFilter" aria-label="访问类型" placeholder="全部访问类型">
          <el-option label="全部访问类型" value="" />
          <el-option v-for="label in apiAccessLabels" :key="label" :label="label" :value="label" />
        </el-select>
        <el-input v-model="apiSearch" placeholder="搜索说明、路径、模块或控制器" aria-label="搜索接口目录" clearable />
      </PageToolbar>
      <div class="pa-page-results-toolbar">
        <span>{{ visibleApis.length }} 个接口</span>
        <div class="pa-page-results-actions pa-page-results-actions--right">
          <el-button @click="setExpanded(true)">展开全部</el-button>
          <el-button @click="setExpanded(false)">收起全部</el-button>
        </div>
        <el-dropdown trigger="click" :disabled="loading || saving" @command="load">
          <el-button>列表操作</el-button>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item command="refresh">刷新目录</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </div>
      <el-table class="pa-page-table"
        v-loading="loading"
        :data="visibleApiTree"
        row-key="key"
        :default-expand-all="defaultExpanded"
        :key="tableKey"
        empty-text="暂无 API"
      >
        <el-table-column prop="label" label="业务范围 / 模块 / 控制器 / 接口" min-width="310" show-overflow-tooltip />
        <el-table-column label="接口说明" min-width="215" show-overflow-tooltip>
          <template #default="{ row }">
            <template v-if="row.api">
              {{ row.api.summary || row.api.description || '未登记说明' }}
            </template>
          </template>
        </el-table-column>
        <el-table-column prop="api.method" label="方法" width="90" />
        <el-table-column prop="api.action" label="Action" min-width="125" show-overflow-tooltip />
        <el-table-column label="访问类型"
          ><template #default="{ row }">{{
            row.api ? accessModeLabel(row.api.access_mode) : ''
          }}</template></el-table-column
        >
        <el-table-column v-if="!directAuthorization" label="源默认权限"
          ><template #default="{ row }">{{
            row.api ? row.api.default_permission_keys.join('、') || '无' : ''
          }}</template></el-table-column
        >
        <el-table-column :label="directAuthorization ? '仍须满足的前置能力' : '同时需要'" min-width="160"
          ><template #default="{ row }">{{
            row.api ? row.api.prerequisite_permission_keys.join('、') || '无' : ''
          }}</template></el-table-column
        >
        <template #empty><el-empty :image-size="64" description="暂无 API" /></template>
      </el-table>

    </section>
    <el-dialog
    class="platform-dialog"
      v-model="editing"
      :title="editingBundle ? '编辑自建权限包' : '创建权限包'"
      width="min(520px, 94vw)"
      :close-on-click-modal="false"
      :close-on-press-escape="!saving"
      :show-close="!saving"
    >
      <el-form label-position="top">
        <el-form-item label="标识"
          ><el-input
            v-model="definition.key"
            :disabled="!!editingBundle || saving"
            :placeholder="
              audience === 'platform'
                ? '如 platform.custom.orders，创建后不可修改'
                : '如 custom.orders，创建后不可修改'
            "
            maxlength="100"
        /></el-form-item>
        <el-form-item label="名称"
          ><el-input
            v-model="definition.name"
            :disabled="saving"
            maxlength="120"
        /></el-form-item>
        <el-form-item label="安全域"
          ><el-input
            :model-value="audience === 'tenant' ? '租户业务权限' : '平台权限'"
            disabled
        /></el-form-item>
        <el-form-item v-if="editingBundle" label="状态"
          ><el-select v-model="definition.status" :disabled="saving"
            ><el-option label="启用" value="active" /><el-option
              label="停用"
              value="retired" /></el-select
        ></el-form-item>
      </el-form>
      <el-alert
        v-if="definitionError"
        :title="definitionError"
        type="error"
        :closable="false"
      />
      <template #footer
        ><el-button :disabled="saving" @click="editing = false">取消</el-button
        ><el-button
          type="primary"
          :loading="saving"
          :disabled="!definition.key.trim() || !definition.name.trim()"
          @click="saveDefinition"
          >保存</el-button
        ></template
      >
    </el-dialog>
    <el-dialog
    class="platform-dialog"
      v-model="visible"
      title="权限包关联 API"
      width="min(850px, 94vw)"
      :close-on-click-modal="false"
      :close-on-press-escape="!saving"
      :show-close="!saving"
    >
      <div v-loading="detailLoading">
        <p>{{ selected?.name }} · {{ selected?.key }}</p>
        <p>同一 API 可被多个权限包引用。公共与上下文接口仅供查阅，不能绑定。</p>
        <el-input
          v-model="apiSearch"
          placeholder="搜索说明、路径、模块或控制器"
          clearable
        />
        <el-checkbox-group
          v-model="selection"
          :disabled="
            !canManage ||
            saving ||
            detailLoading ||
            selected?.status !== 'active'
          "
        >
          <div
            v-for="item in visibleApis"
            :key="item.id"
            class="permission-api-row"
          >
            <el-checkbox :value="item.id" :disabled="!bindable(item)">
              {{ item.method }} {{ item.path }}
              <small>{{ item.summary || item.description || '未登记说明' }}</small>
              <small
                >{{ item.module_key }} · {{ item.access_mode }} ·
                {{ item.status }}</small
              >
            </el-checkbox>
            <p v-if="item.prerequisite_permission_keys.length">
              前置权限：{{
                item.prerequisite_permission_keys.join('、')
              }}（仍须同时满足）
            </p>
          </div>
        </el-checkbox-group>
        <el-alert
          v-if="detailError"
          :title="detailError"
          type="error"
          :closable="false"
        />
      </div>
      <template #footer>
        <el-button :disabled="saving" @click="visible = false">关闭</el-button>
        <el-button
          v-if="canManage"
          type="primary"
          :disabled="
            detailLoading || !!detailError || selected?.status !== 'active'
          "
          :loading="saving"
          @click="save"
          >保存关联</el-button
        >
      </template>
    </el-dialog>
    <section v-if="section === 'menus'">


      <el-alert
        v-if="menuError"
        :title="menuError"
        type="error"
        :closable="false"
      />
      <section class="platform-list-panel">
        <PageToolbar label="菜单树筛选" class="pa-page-query permission-main-toolbar">
          <el-input
            v-model="menuSearch"
            aria-label="搜索名称、页面或动作"
            placeholder="搜索名称、页面或动作"
            clearable
          />
        </PageToolbar>
        <div class="pa-page-results-toolbar">
          <span>租户目录 → 菜单 → 按钮</span>
          <el-dropdown trigger="click" :disabled="saving || loading || menuLoading" @command="runMenuListAction">
            <el-button>列表操作</el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item command="references">刷新引用</el-dropdown-item>
                <el-dropdown-item command="catalog">刷新权限目录与引用</el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </div>
        <el-table class="pa-page-table"
          v-loading="menuLoading"
          :data="visibleMenuBindings"
          max-height="600"
          row-key="menu_key"
          default-expand-all
          :tree-props="{ children: 'children' }"
          empty-text="暂无目录、菜单或按钮"
        >
          <el-table-column prop="name" label="目录 / 菜单 / 按钮" min-width="210" />
          <el-table-column label="类型" width="85"
            ><template #default="{ row }">{{
              row.type === 'M' ? '目录' : row.type === 'A' ? '按钮' : '菜单'
            }}</template></el-table-column
          >
          <el-table-column prop="page_path" label="所属页面" />
          <el-table-column prop="action_key" label="动作标识" />
          <el-table-column prop="permission_key" label="当前授权标识（旧合同）" min-width="170" />
          <el-table-column
            v-if="canReadApis && canReadBundles"
            label="当前关联 API（正式目录只读投影）"
            min-width="310"
          >
            <template #default="{ row }">
              <template v-if="row.type !== 'M'">
                <div v-for="endpoint in effectiveMenuApis(row)" :key="endpoint.id">
                  {{ endpoint.method }} {{ endpoint.path }}
                </div>
                <span v-if="effectiveMenuApis(row).length === 0">无已登记关联</span>
              </template>
            </template>
        </el-table-column>
        <el-table-column
          v-if="canManage && canReadBundles"
          label="兼容维护"
          width="120"
          ><template #default="{ row }"
            ><el-button
              v-if="row.type !== 'M'"
              link
              :disabled="
                saving || loading || menuLoading || !!error || !!menuError
              "
              @click="openMenuBinding(row)"
              >旧权限引用</el-button
            ></template
          ></el-table-column
        >
        <template #empty><el-empty :image-size="64" description="暂无目录、菜单或按钮" /></template>
        </el-table>
      </section>
    </section>
    <el-dialog
    class="platform-dialog"
      v-model="menuVisible"
      title="历史菜单权限引用（兼容维护，非直接API授权）"
      width="min(620px, 94vw)"
      :close-on-click-modal="false"
      :close-on-press-escape="!saving"
      :show-close="!saving"
    >
      <el-form v-if="selectedMenu" label-position="top">
        <el-form-item label="菜单 / 按钮"
          ><el-input
            :model-value="`${selectedMenu.name}（${selectedMenu.menu_key}）`"
            disabled
        /></el-form-item>
        <el-form-item label="所属页面"
          ><el-input :model-value="selectedMenu.page_path" disabled
        /></el-form-item>
        <el-form-item v-if="selectedMenu.type === 'A'" label="页面动作标识">
          <el-input
            v-model="menuActionKey"
            :disabled="saving || !!selectedMenu.action_key"
            maxlength="160"
            placeholder="与页面 v-permission 的动作标识一致，如 role/add"
          />
          <p
            >已有动作标识不可修改；尚未配置的按钮可填写一次。动作仅在所属页面使用。</p
          >
        </el-form-item>
        <el-form-item label="引用权限包">
          <el-select
            v-model="menuPermissionKey"
            :disabled="saving"
            :clearable="selectedMenu.default_permission_key !== null"
            filterable
            placeholder="留空恢复源默认权限包"
            style="width: 100%"
          >
            <el-option
              v-if="
                menuPermissionKey &&
                !activeTenantBundles.some(
                  (item) => item.key === menuPermissionKey
                )
              "
              :value="menuPermissionKey"
              :label="`${menuPermissionKey}（当前引用，已不可选）`"
              disabled
            />
            <el-option
              v-for="bundle in activeTenantBundles"
              :key="bundle.key"
              :value="bundle.key"
              :label="`${bundle.name}（${bundle.key}）`"
            />
          </el-select>
          <p
            >源默认：{{
              selectedMenu.default_permission_key === null
                ? '未登记，不能恢复'
                : selectedMenu.default_permission_key || '无需权限包'
            }}。清空并保存后恢复源默认。</p
          >
        </el-form-item>
      </el-form>
      <el-alert
        v-if="menuSaveError"
        :title="menuSaveError"
        type="error"
        :closable="false"
      />
      <template #footer>
        <el-button :disabled="saving" @click="menuVisible = false"
          >关闭</el-button
        >
        <el-button
          v-if="canManage"
          type="primary"
          :loading="saving"
          :disabled="!canSaveMenuBinding"
          @click="saveMenuBinding"
          >保存引用</el-button
        >
      </template>
    </el-dialog>
</template>

<script setup lang="ts">
  import { useAsyncAction } from '@peanut-admin/vue';
  import { PageHeader, PageToolbar } from '@peanut-admin/ui-vue';
  import { computed, onBeforeUnmount, ref, watch } from 'vue';
  import { ElMessage } from 'element-plus';
  import { api } from '../api/platform';
  import useTreeExpansion from '../../../web/src/services/tree-expansion';
  import { apiDirectoryTree, matchesApiDirectoryEntry } from '../../../web/src/services/api-directory-tree';
  import { permissionMenuTree } from '../core/permission-menu-tree';
  import type {
    PermissionApi,
    PermissionAudience,
    PermissionBundle,
    PermissionMenuBinding,
  } from '../api/permission-bundles';
  import {
    platformPermissionApisPage,
    platformPermissionApiBindingRead,
    platformPermissionApiBindingUpdate,
    platformPermissionBundleCreate,
    platformPermissionBundlesPage,
    platformPermissionBundleUpdate,
    platformPermissionMenuBindingUpdate,
  } from '../core/platform-shell-definitions';

  const emit = defineEmits<{ 'access-changed': [] }>();
  const props = defineProps<{
    title: string;
    section: 'bundles' | 'apis' | 'menus';
    canApi: (method: string, path: string) => boolean;
    directAuthorization?: boolean;
  }>();
  const panelDescriptions = {
    bundles: '按安全域查看权限包，管理自建权限包的名称、状态和权限范围。',
    apis: '按平台或租户安全域查找接口，查看请求方法、所属模块和访问条件。',
    menus: '浏览租户后台的分组、页面和按钮，查看所关联的正式接口。',
  };
  const canCreate = computed(() =>
    props.canApi(...platformPermissionBundleCreate.endpoints[0])
  );
  const canUpdate = computed(() =>
    props.canApi(...platformPermissionBundleUpdate.endpoints[0])
  );
  const canReadBundles = computed(() =>
    props.canApi(...platformPermissionBundlesPage.endpoints[0])
  );
  const canReadApis = computed(() =>
    props.canApi(...platformPermissionApisPage.endpoints[0])
  );
  const canReadBindings = computed(() =>
    props.canApi(...platformPermissionApiBindingRead.endpoints[0])
  );
  const canManage = computed(() =>
    props.section === 'menus'
      ? props.canApi(...platformPermissionMenuBindingUpdate.endpoints[0])
      : props.canApi(...platformPermissionApiBindingUpdate.endpoints[0])
  );
  const accessModeLabel = (mode: string) =>
    ((
      {
        public: '访客权限',
        public_tenant_module: '访客权限',
        authenticated: '用户权限',
        context: '上下文接口',
        platform_permission: '平台权限',
        tenant_permission: '租户权限',
      } as Record<string, string>
    )[mode] || mode);
  const audience = ref<PermissionAudience>('tenant');
  const apiAudience = ref<PermissionAudience | 'all'>('all');
  const { defaultExpanded, tableKey, setExpanded } = useTreeExpansion();
  const bundles = ref<PermissionBundle[]>([]);
  const apis = ref<PermissionApi[]>([]);
  const search = ref('');
  const apiSearch = ref('');
  const apiAccessFilter = ref('');
  const apiAccessLabels = computed(() =>
    [...new Set(apis.value.map((item) => accessModeLabel(item.access_mode)))].sort()
  );
  const visible = ref(false);
  const selected = ref<PermissionBundle | null>(null);
  const editing = ref(false);
  const editingBundle = ref<PermissionBundle | null>(null);
  const definition = ref({
    key: '',
    name: '',
    status: 'active' as 'active' | 'retired',
  });
  const definitionError = ref('');
  const sourceLabel = (bundle: PermissionBundle) =>
    ({ system: '系统内置', module: '模块声明', custom: '后台自建' }[
      bundle.source
    ]);
  const selection = ref<string[]>([]);
  const menuBindings = ref<PermissionMenuBinding[]>([]);
  const menuSearch = ref('');
  const menuVisible = ref(false);
  const selectedMenu = ref<PermissionMenuBinding | null>(null);
  const menuPermissionKey = ref('');
  const menuActionKey = ref('');
  const menuSaveError = ref('');
  let generation = 0;
  let detailGeneration = 0;
  const message = (cause: unknown) =>
    cause instanceof Error ? cause.message : '权限目录加载失败';
  const visibleBundles = computed(() =>
    bundles.value.filter((item) =>
      `${item.name} ${item.key} ${item.module_key}`
        .toLowerCase()
        .includes(search.value.toLowerCase().trim())
    )
  );
  const visibleApis = computed(() =>
    apis.value.filter((item) =>
      (apiAudience.value === 'all' || item.audience === apiAudience.value) &&
      (props.section !== 'apis' || !apiAccessFilter.value || accessModeLabel(item.access_mode) === apiAccessFilter.value) &&
      matchesApiDirectoryEntry(item, apiSearch.value.toLowerCase().trim())
    )
  );
  const visibleApiTree = computed(() => apiDirectoryTree(visibleApis.value, (item) => item.audience));
  const activeTenantBundles = computed(() =>
    bundles.value.filter(
      (item) => item.audience === 'tenant' && item.status === 'active'
    )
  );
  const visibleMenuBindings = computed(() =>
    permissionMenuTree(menuBindings.value, menuSearch.value)
  );
  // Resolve in memory from two bounded, independently authorized catalogs.
  // No per-row HTTP fetch, no permission grant, and no fake direct API binding.
  const effectiveApiIndex = computed(() => {
    const directory = new Map(apis.value.map((row) => [row.id, row]));
    return new Map(bundles.value
      .filter((bundle) => bundle.audience === 'tenant')
      .map((bundle) => [bundle.key, bundle.api_ids
        .map((id) => directory.get(id))
        .filter((api): api is PermissionApi =>
          api !== undefined && api.audience === 'tenant' && api.status === 'active')]));
  });
  const effectiveMenuApis = (row: PermissionMenuBinding): PermissionApi[] =>
    row.type === 'M' ? [] : (effectiveApiIndex.value.get(row.permission_key) ?? []);
  const canSaveMenuBinding = computed(() => {
    const row = selectedMenu.value;
    return (
      !!row &&
      canManage.value &&
      !saving.value &&
      !menuSaveError.value &&
      !menuLoading.value &&
      !menuError.value &&
      !error.value &&
      (row.type !== 'A' || (!!row.page_path && !!menuActionKey.value.trim())) &&
      (menuPermissionKey.value
        ? activeTenantBundles.value.some(
            (item) => item.key === menuPermissionKey.value
          )
        : row.default_permission_key !== null)
    );
  });
  const bindable = (item: PermissionApi) =>
    item.access_mode === `${audience.value}_permission` &&
    (item.status === 'active' || selected.value?.api_ids.includes(item.id));

  async function readAll<T>(
    read: (page: number) => Promise<{ items: T[]; total: number }>
  ): Promise<T[]> {
    const first = await read(1);
    const pages = Math.min(100, Math.max(1, Math.ceil(first.total / 100)));
    if (pages === 1) {
      if (first.items.length !== first.total) throw new Error('权限目录未完整加载');
      return [...first.items];
    }
    const buckets: T[][] = new Array(pages);
    buckets[0] = first.items;
    let nextPage = 2;
    const worker = async () => {
      while (nextPage <= pages) {
        const page = nextPage++;
        const next = await read(page);
        if (next.total !== first.total || !next.items.length)
          throw new Error('权限目录在读取期间变化，请刷新后重试');
        buckets[page - 1] = next.items;
      }
    };
    await Promise.all(Array.from({ length: Math.min(4, pages - 1) }, () => worker()));
    const items = buckets.flat();
    if (items.length !== first.total) throw new Error('权限目录未完整加载');
    return items;
  }

  const { loading, error, run: runLoad, cancel: cancelLoad } = useAsyncAction(message);
  const {
    loading: detailLoading,
    error: detailError,
    run: runDetail,
    cancel: cancelDetail,
  } = useAsyncAction(message);
  const {
    loading: menuLoading,
    error: menuLoadError,
    run: runMenuLoad,
    cancel: cancelMenuLoad,
  } = useAsyncAction(message);
  const menuError = computed(() => menuSaveError.value || menuLoadError.value);
  const { loading: saving, run: runSave } = useAsyncAction(message);

  async function load() {
    const request = ++generation;
    detailGeneration += 1;
    visible.value = false;
    editing.value = false;
    selected.value = null;
    menuVisible.value = false;
    menuBindings.value = [];
    menuSaveError.value = '';
    bundles.value = [];
    apis.value = [];
    cancelLoad();
    cancelDetail();
    cancelMenuLoad();
    const scope = audience.value;
    await runLoad(async () => {
      if (props.section === 'menus') {
        await loadMenuBindings(request);
        if (canReadBundles.value && canReadApis.value) {
          const [bundleRows, apiRows] = await Promise.all([
            readAll((page) => api.permissionBundles('tenant', page)),
            readAll((page) => api.permissionApis('tenant', page)),
          ]);
          if (request === generation) {
            bundles.value = bundleRows;
            apis.value = apiRows;
          }
        } else if (canReadBundles.value) {
          const rows = await readAll((page) =>
            api.permissionBundles('tenant', page)
          );
          if (request === generation) bundles.value = rows;
        }
      } else if (props.section === 'bundles') {
        const rows = await readAll((page) =>
          api.permissionBundles(scope, page)
        );
        if (request === generation) bundles.value = rows;
        if (canReadBindings.value && canReadApis.value) {
          const apiRows = await readAll((page) => api.permissionApis(scope, page));
          if (request === generation) apis.value = apiRows;
        }
      } else {
        const [tenant, platform] = await Promise.all([
          readAll((page) => api.permissionApis('tenant', page)),
          readAll((page) => api.permissionApis('platform', page)),
        ]);
        if (tenant.some((row) => row.audience !== 'tenant') || platform.some((row) => row.audience !== 'platform'))
          throw new Error('权限目录安全域不一致');
        if (request === generation) apis.value = [...tenant, ...platform];
        return;
      }
      if (request !== generation) return;
      if (
        bundles.value.some((row) => row.audience !== scope) ||
        apis.value.some((row) => row.audience !== scope)
      )
        throw new Error('权限目录安全域不一致');
    });
  }

  function runMenuListAction(command: 'catalog' | 'references') {
    if (command === 'catalog') void load();
    else void loadMenuBindings(generation);
  }

  async function loadMenuBindings(request: number) {
    menuVisible.value = false;
    selectedMenu.value = null;
    await runMenuLoad(async () => {
      const result = await api.permissionMenus();
      if (request !== generation || audience.value !== 'tenant') return;
      if (result.total !== result.items.length)
        throw new Error('菜单引用未完整加载');
      menuBindings.value = result.items;
    });
  }

  function openMenuBinding(row: PermissionMenuBinding) {
    if (row.type === 'M' || !canManage.value || !canReadBundles.value) return;
    selectedMenu.value = row;
    menuPermissionKey.value = row.permission_key;
    menuActionKey.value = row.action_key;
    menuSaveError.value = '';
    menuVisible.value = true;
  }

  async function saveMenuBinding() {
    if (!canSaveMenuBinding.value || !selectedMenu.value) return;
    const selected = selectedMenu.value;
    const result = await runSave(async () => {
      const row = await api.replacePermissionMenuBinding({
        menu_key: selected.menu_key,
        permission_key: menuPermissionKey.value || null,
        action_key:
          selected.type === 'A'
            ? selected.action_key || menuActionKey.value.trim()
            : null,
        expected_revision: selected.revision,
      });
      if (row.menu_key !== selected.menu_key)
        throw new Error('菜单引用响应目标不一致');
      menuBindings.value = menuBindings.value.map((item) =>
        item.menu_key === row.menu_key ? row : item
      );
      menuVisible.value = false;
      ElMessage.success('菜单与按钮引用已保存');
    });
    if (result.status === 'failed') {
      menuSaveError.value = `${result.error}。请关闭并刷新引用，核对最新状态后再操作。`;
    }
  }

  function create() {
    if (!canCreate.value) return;
    editingBundle.value = null;
    definition.value = { key: '', name: '', status: 'active' };
    definitionError.value = '';
    editing.value = true;
  }

  function edit(bundle: PermissionBundle) {
    if (!canUpdate.value || bundle.source !== 'custom') return;
    editingBundle.value = bundle;
    definition.value = {
      key: bundle.key,
      name: bundle.name,
      status: bundle.status === 'active' ? 'active' : 'retired',
    };
    definitionError.value = '';
    editing.value = true;
  }

  async function saveDefinition() {
    if (
      (editingBundle.value ? !canUpdate.value : !canCreate.value) ||
      saving.value ||
      !definition.value.key.trim() ||
      !definition.value.name.trim()
    )
      return;
    definitionError.value = '';
    const result = await runSave(async () => {
      const bundle = editingBundle.value;
      const row = bundle
        ? await api.updatePermissionBundle({
            permission_key: bundle.key,
            name: definition.value.name.trim(),
            status: definition.value.status,
            expected_revision: bundle.revision,
          })
        : await api.createPermissionBundle({
            key: definition.value.key.trim(),
            name: definition.value.name.trim(),
            audience: audience.value,
          });
      if (row.audience !== audience.value || (bundle && row.key !== bundle.key))
        throw new Error('权限包响应目标不一致');
      bundles.value = [
        ...bundles.value.filter((item) => item.key !== row.key),
        row,
      ];
      editing.value = false;
      if (row.audience === 'platform' && bundle && bundle.status !== row.status)
        emit('access-changed');
      ElMessage.success('权限包已保存');
    });
    if (result.status === 'failed') definitionError.value = result.error;
  }

  async function open(bundle: PermissionBundle) {
    if (!canReadBindings.value || props.section !== 'bundles' || !canReadApis.value) return;
    const request = ++detailGeneration;
    visible.value = true;
    cancelDetail();
    selected.value = null;
    selection.value = [];
    apiSearch.value = '';
    await runDetail(async () => {
      const row = await api.permissionBindings(bundle.key);
      if (request !== detailGeneration || !visible.value) return;
      if (row.key !== bundle.key || row.audience !== audience.value)
        throw new Error('权限包响应目标不一致');
      if (row.api_ids.some((id) => !apis.value.some((item) => item.id === id)))
        throw new Error('关联 API 未完整包含于目录，不能编辑');
      selected.value = row;
      selection.value = [...row.api_ids];
    });
  }

  async function save() {
    if (
      !canManage.value ||
      selected.value?.status !== 'active' ||
      !selected.value ||
      saving.value ||
      detailLoading.value ||
      detailError.value
    )
      return;
    const bundle = selected.value;
    const result = await runSave(async () => {
      const row = await api.replacePermissionBindings(
        bundle.key,
        bundle.revision,
        [...selection.value]
      );
      if (row.key !== bundle.key || row.audience !== audience.value)
        throw new Error('权限包响应目标不一致');
      selected.value = row;
      bundles.value = bundles.value.map((item) =>
        item.key === row.key ? row : item
      );
      if (row.audience === 'platform') emit('access-changed');
      ElMessage.success('API 关联已保存');
      visible.value = false;
    });
    if (result.status === 'failed') ElMessage.error(result.error);
  }
  watch(audience, load);
  watch(visible, (value) => {
    if (!value) {
      detailGeneration += 1;
      cancelDetail();
    }
  });
  onBeforeUnmount(() => {
    generation += 1;
    detailGeneration += 1;
  });
  load();
</script>

<style scoped>
  .permission-main-toolbar .el-input {
    width: min(260px, 100%);
  }
  .permission-api-row {
    margin: 8px 0;
  }
  small {
    margin-left: 8px;
  }
</style>
