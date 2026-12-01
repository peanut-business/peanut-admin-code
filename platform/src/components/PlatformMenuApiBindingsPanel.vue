<template>
    <PageHeader>
      <h1>{{ title }}</h1>
      <p class="pa-page-header__description">
        {{ isTenant ? '管理租户后台的默认菜单和 API 绑定，按租户查看生效配置。' : '管理平台后台的菜单、按钮和 API 绑定。' }}
      </p>
      <template #actions>
        <el-button v-if="canConfigure && !isTenant" type="primary" @click="editMenu()">新建链接</el-button>
      </template>
    </PageHeader>
  <section class="platform-list-panel">
    <MenuFilterBar v-model="criteria" :module-keys="moduleKeys">
        <el-select v-if="canPreviewTenant" v-model="tenantId" aria-label="查看范围" placeholder="全部租户的默认配置" clearable filterable style="width: 240px; max-width: 100%"
          :loading="tenantsLoading"
          @visible-change="(visible: boolean) => visible && loadTenants()" @change="changeTenant">
          <el-option v-for="tenant in tenantOptions" :key="tenant.id" :value="String(tenant.id)"
            :label="tenant.display_name || tenant.code" />
        </el-select>
    </MenuFilterBar>
    <p v-if="tenantId">
      <el-text type="info">按实例已启用的模块、租户套餐菜单和展示设置预览。成员实际看到的菜单还取决于角色权限。</el-text>
    </p>
    <el-text v-if="tenantsError" type="danger">{{ tenantsError }}</el-text>
    <div class="pa-page-results-toolbar">
      <span v-if="result.filtered" aria-live="polite">命中 {{ result.count }} 项</span>
      <div class="pa-page-results-actions pa-page-results-actions--right">
        <el-button @click="setExpanded(true)">展开全部</el-button>
        <el-button @click="setExpanded(false)">收起全部</el-button>
      </div>
    </div>
    <el-alert v-if="error" :title="error" type="error" :closable="false" show-icon>
      <el-button link @click="load">重试</el-button>
    </el-alert>
    <el-table
      v-else
      v-loading="loading"
      class="pa-page-table"
      :data="result.rows"
      row-key="menu_key"
      :key="tableKey"
      :default-expand-all="defaultExpanded"
      :empty-text="result.filtered ? '没有符合条件的菜单' : '没有可用的菜单节点'"
    >
      <el-table-column prop="name" label="菜单" min-width="245">
        <template #default="{ row }">
          {{ row.name }}
          <el-text v-if="result.contextKeys.has(row.menu_key)" type="info" size="small">上级路径</el-text>
        </template>
      </el-table-column>
      <el-table-column label="图标" width="90" align="center">
        <template #default="{ row }">
          <el-icon v-if="row.navigation_config?.icon" :size="18" role="img"
            :aria-label="row.navigation_config.icon" :title="row.navigation_config.icon">
            <component :is="resolveIcon(row.navigation_config.icon)" />
          </el-icon>
        </template>
      </el-table-column>
      <el-table-column prop="menu_key" label="菜单标识" min-width="230" show-overflow-tooltip />
      <el-table-column label="类型" width="84">
        <template #default="{ row }">{{ nodeLabels[row.type as MenuNode['type']] }}</template>
      </el-table-column>
      <el-table-column label="来源" width="115">
        <template #default="{ row }">
          <el-tag v-if="row.navigation_config">
            {{ menuSourceLabel(row.navigation_config.source, row.navigation_config.module_key) }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="navigation_config.module_key" label="所属模块" min-width="165" show-overflow-tooltip />
      <el-table-column label="目标" min-width="180" show-overflow-tooltip>
        <template #default="{ row }">
          <template v-if="row.navigation_config?.route_path">
            {{ modes[row.navigation_config.navigation_mode as MenuMode] }} ·
            {{ row.navigation_config.route_path }}
          </template>
        </template>
      </el-table-column>
      <el-table-column label="排序" width="76" prop="navigation_config.sort_order" />
      <el-table-column label="状态" width="90">
        <template #default="{ row }">
          <el-tag v-if="row.navigation_config?.is_disable" type="danger">停用</el-tag>
          <el-tag v-else-if="!row.navigation_config?.is_show" type="info">隐藏</el-tag>
          <el-tag v-else type="success">启用</el-tag>
        </template>
      </el-table-column>
      <el-table-column v-if="canReadBinding || canConfigure" label="操作" width="145" fixed="right">
        <template #default="{ row }">
          <el-button v-if="canConfigure && row.navigation_config" link type="primary" @click="editMenu(row.navigation_config)">
            编辑
          </el-button>
          <el-button v-if="canReadBinding && !row.navigation_config?.is_disable && (!isCustom(row.navigation_config) || row.type === 'link')" link @click="selected = row">
            {{ canWriteBinding ? '绑定 API' : '查看 API' }}
          </el-button>
        </template>
      </el-table-column>
    </el-table>
    <MenuApiBindingDialog
      v-if="selected && canReadBinding"
      :key="selected.menu_key"
      :menu-key="selected.menu_key"
      :menu-name="selected.name"
      :scope="scope"
      :tenant-defaults="isTenant"
      :access="bindingAccess"
      @close="selected = undefined"
      @saved="bindingSaved"
    />
    <el-dialog
      class="platform-dialog"
      v-model="editing"
      :title="form.menu_key ? '编辑菜单' : '新建平台链接'"
      width="min(560px, 94vw)"
      align-center
      :close-on-click-modal="!saving"
    >
      <el-form label-position="top" :disabled="saving" @submit.prevent="saveMenu">
        <el-alert v-if="saveError" :title="saveError" type="error" :closable="false" show-icon />
        <el-form-item label="名称" required>
          <el-input v-model="form.name" maxlength="160" />
        </el-form-item>
        <el-form-item label="节点类型" required>
          <el-select v-model="form.type" disabled>
            <el-option v-for="(label, type) in nodeLabels" :key="type" :value="type" :label="label" />
          </el-select>
        </el-form-item>
        <el-form-item label="上级节点" :required="form.type === 'action'">
          <el-select
            :model-value="form.parent_key ?? undefined"
            :clearable="form.type !== 'action'"
            :disabled="managed"
            filterable
            :placeholder="form.type === 'action' ? '选择页面' : '顶级'"
            @update:model-value="form.parent_key = $event || null"
          >
            <el-option v-for="item in parentOptions" :key="item.menu_key" :value="item.menu_key" :label="item.label" />
          </el-select>
        </el-form-item>
        <el-form-item v-if="form.type === 'page'" label="页面" required>
          <el-select v-model="form.route_path" filterable :disabled="managed" placeholder="选择已登记页面">
            <el-option v-for="page in routePages" :key="page.menu_key" :value="page.route_path" :label="page.label" />
          </el-select>
        </el-form-item>
        <template v-if="form.type === 'link'">
          <el-form-item label="打开方式" required>
            <el-select v-model="form.navigation_mode" :disabled="managed">
              <el-option v-for="mode in linkModes" :key="mode" :value="mode" :label="modes[mode]" />
            </el-select>
          </el-form-item>
          <el-form-item label="目标地址" required>
            <el-input
              v-model="form.route_path"
              :disabled="managed"
              maxlength="255"
              :placeholder="form.navigation_mode === 'internal' ? '/path' : 'https://example.com'"
            />
          </el-form-item>
        </template>
        <el-form-item label="图标">
          <MenuIconPicker v-if="editing" v-model="form.icon" :options="iconOptions"
            :resolve-icon="resolveIcon" :disabled="saving" />
        </el-form-item>
        <el-form-item label="排序（从小到大）">
          <el-input-number v-model="form.sort_order" :min="-2147483648" :max="2147483647" :precision="0" />
        </el-form-item>
        <el-form-item v-if="form.type !== 'action' && form.type !== 'operation'" label="在导航中显示">
          <el-switch v-model="form.is_show" />
        </el-form-item>
        <el-form-item label="启用">
          <el-switch :model-value="!form.is_disable" :disabled="managed" @update:model-value="form.is_disable = !$event" />
        </el-form-item>
        <el-form-item label="变更原因" required>
          <el-input v-model="form.change_reason" type="textarea" maxlength="500" />
        </el-form-item>
        <el-button @click="editing = false">取消</el-button>
        <el-button type="primary" native-type="submit" :loading="saving" :disabled="!canSave">保存</el-button>
      </el-form>
    </el-dialog>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref, watch } from 'vue';
  import { List } from '@element-plus/icons-vue';
  import { menuIconOptions, resolveMenuIcon } from '../core/menu-icons';
  import { menuIcons as tenantMenuIcons } from '../../../web/src/components/menu/menu-icons';
  import { useAsyncAction } from '@peanut-admin/vue';
  import useTreeExpansion from '../../../web/src/services/tree-expansion';
  import menuSourceLabel from '../../../web/src/services/menu-source';
  import { emptyMenuFilterCriteria, filterMenus, menuFilterModuleKeys, menuTypeLabels as nodeLabels } from '../../../web/src/services/menu-filters';
  import MenuFilterBar from '../../../web/src/components/menu/MenuFilterBar.vue';
  import MenuIconPicker from './MenuIconPicker.vue';
  import { PageHeader } from '@peanut-admin/ui-vue';
  import MenuApiBindingDialog from '../../../web/src/components/authorization/MenuApiBindingDialog.vue';
  import { api, platformMenuApiBindings, platformTenantMenus, type PlatformNavigationMenuWrite } from '../api/platform';
  import { platformMenuDirectApiBindingRead, platformMenuDirectApiBindingWrite, platformMenuNavigationUpdate, platformTenantMenuBindingRead, platformTenantMenuBindingWrite, platformTenantMenuNavigationUpdate, platformTenantsPage } from '../core/platform-shell-definitions';
  import { platformPermissionBundlesPage, platformPermissionMenuBindingUpdate, platformRolePermissionAssign } from '../core/platform-shell-definitions';

  type MenuNode = Awaited<ReturnType<typeof platformMenuApiBindings.tree>>[number];
  type Configuration = NonNullable<MenuNode['navigation_config']>;
  type MenuMode = Configuration['navigation_mode'];

  const props = defineProps<{
    title: string;
    scope: 'platform' | 'tenant';
    canApi: (method: string, path: string) => boolean;
    directAuthorization: boolean;
  }>();
  const emit = defineEmits<{ saved: []; 'navigation-saved': [] }>();
  const { defaultExpanded, tableKey, setExpanded } = useTreeExpansion();
  const isTenant = computed(() => props.scope === 'tenant');
  const tenantId = ref<string>();
  const canPreviewTenant = computed(() => isTenant.value && props.canApi(...platformTenantsPage.endpoints[0]));
  type TenantOption = Awaited<ReturnType<typeof api.tenants>>['lists'][number];
  const tenantOptions = ref<TenantOption[]>([]);
  const { loading: tenantsLoading, error: tenantsError, run: runTenantSearch } = useAsyncAction((cause) =>
    cause instanceof Error ? cause.message : '租户读取失败'
  );
  const tenantsLoaded = ref(false);
  async function loadTenants() {
    if (tenantsLoaded.value) return;
    const result = await runTenantSearch(async ({ signal }) => {
      const pageSize = 100;
      const first = await api.tenants(1, pageSize, signal);
      const rows = [...first.lists];
      for (let page = 2; rows.length < first.count; page++) {
        const next = await api.tenants(page, pageSize, signal);
        if (!next.lists.length) break;
        rows.push(...next.lists);
      }
      return rows.filter((tenant) => tenant.status === 'active');
    });
    if (result.status === 'completed') {
      tenantOptions.value = result.data;
      tenantsLoaded.value = true;
    }
  }
  function changeTenant() {
    selected.value = undefined;
    nodes.value = [];
    return load();
  }
  const access = computed(() => isTenant.value ? platformTenantMenus : platformMenuApiBindings);
  const canReadBinding = computed(() => !tenantId.value &&
    (isTenant.value ? platformTenantMenuBindingRead : platformMenuDirectApiBindingRead)
      .endpoints.every(([method, path]) => props.canApi(method, path))
  );
  const canWriteBinding = computed(() => {
    const action = isTenant.value ? platformTenantMenuBindingWrite : platformMenuDirectApiBindingWrite;
    const [method, path] = action.endpoints[0];
    return canReadBinding.value && props.canApi(method, path);
  });
  const bindingAccess = computed(() => ({
    detail: access.value.detail,
    catalog: access.value.catalog,
    replace: canWriteBinding.value ? access.value.replace : undefined,
  }));
  function bindingSaved() {
    selected.value = undefined;
    emit('saved');
  }

  const modes: Record<MenuMode, string> = {
    route: '系统页面', internal: '站内链接', external: '外链', 'external-new-window': '新窗口', iframe: '内嵌页面',
  };
  const linkModes = ['internal', 'external', 'external-new-window', 'iframe'] as const;
  const nodes = ref<MenuNode[]>([]);
  const legacyMenuKeys = new Set<string>([
    platformPermissionBundlesPage.key,
    platformRolePermissionAssign.key,
    platformPermissionMenuBindingUpdate.key,
  ]);
  const directMenuNodes = (rows: MenuNode[]): MenuNode[] => rows
    .filter((row) => !legacyMenuKeys.has(row.menu_key))
    .map((row) => row.children?.length ? { ...row, children: directMenuNodes(row.children) } : row);
  const visibleNodes = computed(() => !isTenant.value && props.directAuthorization
    ? directMenuNodes(nodes.value)
    : nodes.value);
  const menuMetadata = (row: MenuNode) => ({
    source: row.navigation_config?.source,
    moduleKey: row.navigation_config?.module_key,
    type: row.type,
  });
  const criteria = ref(emptyMenuFilterCriteria());
  const moduleKeys = computed(() => menuFilterModuleKeys(visibleNodes.value, menuMetadata));
  const result = computed(() => filterMenus(visibleNodes.value, menuMetadata, criteria.value));
  watch(criteria, () => setExpanded(true));
  const selected = ref<MenuNode>();
  const { loading, error, run } = useAsyncAction((cause) =>
    cause instanceof Error ? cause.message : '平台菜单读取失败'
  );

  async function load() {
    const result = await run(({ signal }) => isTenant.value
      ? platformTenantMenus.tree(signal, tenantId.value) : platformMenuApiBindings.tree(signal));
    if (result.status === 'completed') nodes.value = result.data;
  }

  const canConfigure = computed(() => {
    const update = isTenant.value ? platformTenantMenuNavigationUpdate : platformMenuNavigationUpdate;
    const [method, path] = update.endpoints[0];
    return !loading.value && !tenantId.value && props.canApi(method, path);
  });
  const editing = ref(false);
  const managed = ref(false);
  const form = reactive<PlatformNavigationMenuWrite & { icon: string }>({
    menu_key: null, parent_key: null, type: 'link', name: '', navigation_mode: 'internal',
    route_path: '', icon: '', sort_order: 0, is_show: true, is_disable: false, expected_revision: null, change_reason: '',
  });
  const iconOptions = computed(() => isTenant.value ? Object.keys(tenantMenuIcons) : menuIconOptions);
  const resolveIcon = (key: string) => resolveMenuIcon(key) ?? List;
  const flattened = computed(() => {
    const options: Array<Configuration & { label: string; ancestors: string[] }> = [];
    const visit = (items: MenuNode[], ancestors: string[], names: string[]) => {
      for (const item of items) {
        const path = [...names, item.name];
        if (item.navigation_config) options.push({ ...item.navigation_config, label: path.join(' / '), ancestors });
        if (item.children?.length) visit(item.children, [...ancestors, item.menu_key], path);
      }
    };
    visit(visibleNodes.value, [], []);
    return options;
  });
  const parentOptions = computed(() => {
    const allowed = form.type === 'action' ? ['page'] : form.type === 'operation' ? ['group', 'page', 'action'] : ['group'];
    return flattened.value.filter((item) =>
      item.menu_key === form.parent_key || (
        allowed.includes(item.type) && !item.is_disable &&
        (form.menu_key === null || (item.menu_key !== form.menu_key && !item.ancestors.includes(form.menu_key)))
      )
    );
  });
  const routePages = computed(() => flattened.value.filter((item) =>
    item.type === 'page' && !isCustom(item) && item.route_path && (!item.is_disable || item.route_path === form.route_path)
  ));
  const canSave = computed(() => canConfigure.value && form.name.trim() &&
    form.change_reason.trim() && Number.isInteger(form.sort_order) &&
    (form.type !== 'action' || !!form.parent_key) &&
    (!['page', 'link'].includes(form.type) || !!form.route_path));

  const { loading: saving, error: saveError, run: submit } = useAsyncAction((cause) =>
    cause instanceof Error ? cause.message : '平台菜单保存失败'
  );

  function isCustom(configuration?: Configuration) {
    return configuration?.source === 'custom' && configuration.module_key === 'platform';
  }

  function editMenu(configuration?: Configuration) {
    if (!canConfigure.value) return;
    managed.value = isTenant.value || (!!configuration && !isCustom(configuration));
    Object.assign(form, {
      menu_key: configuration?.menu_key ?? null,
      parent_key: configuration?.parent_key ?? null,
      type: configuration?.type ?? 'link',
      name: configuration?.name ?? '',
      navigation_mode: configuration?.navigation_mode ?? 'internal',
      route_path: configuration?.route_path ?? '',
      icon: configuration?.icon ?? '',
      sort_order: configuration?.sort_order ?? 0,
      is_show: configuration?.is_show ?? true,
      is_disable: configuration?.is_disable ?? false,
      expected_revision: configuration?.revision ?? null,
      change_reason: '',
    });
    saveError.value = '';
    editing.value = true;
  }

  async function saveMenu() {
    if (!canSave.value || saving.value) return;
    const result = await submit(({ signal }) => access.value.saveNavigation({ ...form }, signal));
    if (result.status === 'completed') {
      editing.value = false;
      emit('navigation-saved');
      await load();
    }
  }

  onMounted(load);
</script>
