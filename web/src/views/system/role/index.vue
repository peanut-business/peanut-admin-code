<template>
  <PageContent class="pa-list-page">
    <PageHeader>
      <h1>{{ $t('menu.system.role') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('systemRole.page.description') }}
      </p>
      <template #actions>
        <SuperAdminRecovery v-if="hasPermission('core.member.super-admin.recover', roleAuthorizationRoute.path)" />
        <el-button
          v-if="canOpenTenantMenuCatalog()"
          @click="$router.push({ name: 'TenantMenuCatalog' })"
        >
          {{ $t('menu.system.menu') }}
        </el-button>
        <el-button
          v-permission="['core.role.create']"
          type="primary"
          @click="handleAdd"
        >
          <template #icon><Plus /></template>
          {{ $t('systemRole.operation.create') }}
        </el-button>
      </template>
    </PageHeader>
    <el-card class="general-card">
      <TableResultsToolbar>
        <template #actions>
          <TableActionsMenu
            :label="$t('page.tableActions')"
            @command="fetchData(pagination.current)"
          >
            <el-dropdown-item command="refresh" :icon="Refresh">
              {{ $t('systemRole.operation.refresh') }}
            </el-dropdown-item>
          </TableActionsMenu>
        </template>
      </TableResultsToolbar>
      <el-alert
        v-if="loadFailed && !loading"
        class="pa-page-list-error"
        :title="$t('page.listError')"
        type="error"
        :closable="false"
        show-icon
      >
        <el-button link type="danger" @click="retryList">
          {{ $t('page.retry') }}
        </el-button>
      </el-alert>
      <el-table
        v-if="!loadFailed"
        v-loading="loading"
        class="pa-page-table"
        row-key="id"
        :data="renderData"
      >
        <el-table-column
          prop="id"
          :label="$t('systemRole.columns.id')"
          width="80"
        />
        <el-table-column
          prop="name"
          :label="$t('systemRole.columns.name')"
          min-width="230"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <el-space>
              <span>{{ row.key === 'core.tenant-owner' ? $t('systemRole.ownerName') : row.name }}</span>
              <el-tag v-if="isBuiltInRole(row.key)" size="small" type="info">{{ $t('systemRole.systemRole') }}</el-tag>
            </el-space>
          </template>
        </el-table-column>
        <el-table-column
          prop="desc"
          :label="$t('systemRole.columns.desc')"
          show-overflow-tooltip
        />
        <el-table-column
          prop="num"
          :label="$t('systemRole.columns.num')"
          width="120"
        />
        <el-table-column
          prop="status"
          :label="$t('systemRole.columns.status')"
          width="100"
        >
          <template #default="{ row }">
            <el-tag :type="row.status === 'active' ? 'success' : 'info'">
              {{ $t(`systemRole.status.${row.status}`) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column
          :label="$t('systemRole.columns.createTime')"
          width="180"
        >
          <template #default="{ row }">{{
            formatTime(row.create_time)
          }}</template>
        </el-table-column>
        <el-table-column
          :label="$t('systemRole.columns.operations')"
          width="220"
          :fixed="desktopTable ? 'right' : false"
        >
          <template #default="{ row }">
            <el-space v-if="row.status === 'active'">
              <el-button
                v-permission="['core.role.update']"
                v-if="!isBuiltInRole(row.key)"
                link
                size="small"
                @click="handleEdit(row)"
                >{{ $t('systemRole.operation.edit') }}</el-button
              >
              <el-button
                v-permission="[
                  userStore.authorization_source === 'direct'
                    ? 'core.role.authorization.read'
                    : 'core.role.permission.assign',
                ]"
                v-if="!isBuiltInRole(row.key)"
                link
                size="small"
                @click="handleAuth(row)"
                >{{ $t(userStore.authorization_source === 'direct' ? 'systemRole.operation.assignMenus' : 'systemRole.operation.permission') }}</el-button
              >
              <el-button
                v-permission="['core.role.data-policy.read']"
                link
                size="small"
                @click="dataPolicyRole = row"
                >数据权限</el-button
              >
              <el-popconfirm
                v-if="!isBuiltInRole(row.key)"
                :title="$t('systemRole.delete.confirm')"
                @confirm="handleDelete(row)"
              >
                <template #reference
                  ><el-button
                    v-permission="['core.role.archive']"
                    link
                    type="danger"
                    size="small"
                    >{{ $t('systemRole.operation.delete') }}</el-button
                  ></template
                >
              </el-popconfirm>
            </el-space>
            <span v-else>—</span>
          </template>
        </el-table-column>
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
      <nav
        v-if="!loadFailed"
        class="pa-page-pagination"
        :aria-label="$t('page.pagination')"
      >
        <el-pagination
          v-model:current-page="pagination.current"
          v-model:page-size="pagination.pageSize"
          :total="pagination.total"
          :page-sizes="[10, 15, 30, 50]"
          :layout="
            desktopTable
              ? 'total, sizes, prev, pager, next'
              : 'total, prev, pager, next'
          "
          :pager-count="5"
          @current-change="onPageChange"
          @size-change="onPageSizeChange"
        />
      </nav>
    </el-card>

    <el-dialog
      v-model="modalVisible"
      class="pa-page-form-dialog"
      :title="
        isEdit
          ? $t('systemRole.modal.editTitle')
          : $t('systemRole.modal.addTitle')
      "
      :close-on-click-modal="false"
    >
      <el-form ref="formRef" :model="form" :rules="rules" label-position="top">
        <el-form-item prop="name" :label="$t('systemRole.field.name')">
          <el-input
            v-model="form.name"
            :placeholder="$t('systemRole.field.name.placeholder')"
            clearable
          />
        </el-form-item>
        <el-form-item prop="desc" :label="$t('systemRole.field.desc')">
          <el-input
            v-model="form.desc"
            type="textarea"
            :placeholder="$t('systemRole.field.desc.placeholder')"
            :autosize="{ minRows: 4, maxRows: 6 }"
            maxlength="200"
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

    <el-dialog
      v-model="authVisible"
      class="pa-page-form-dialog"
      :title="$t(userStore.authorization_source === 'direct' ? 'systemRole.operation.assignMenus' : 'systemRole.modal.authTitle')"
      :close-on-click-modal="false"
      width="560px"
      align-center
    >
      <div v-loading="authLoading" style="width: 100%; min-height: 96px">
        <el-alert
          v-if="authLoadError"
          :title="authLoadError"
          type="error"
          :closable="false"
          show-icon
        />
        <template v-else-if="!authLoading && authMode === 'direct' && directAuth">
          <el-alert
            v-if="authRoleKey === 'core.tenant-owner'"
            :title="$t('systemRole.auth.ownerFixed')"
            type="info"
            :closable="false"
            show-icon
          />
          <el-tree
            :key="authForm.role_id"
            :data="directAuth.nodes"
            node-key="key"
            default-expand-all
            show-checkbox
            check-strictly
            :default-checked-keys="directAuth.selection"
            :props="{
              label: 'label',
              disabled: directNodeDisabled,
            }"
            :expand-on-click-node="false"
            @check="checkDirectNode"
          >
            <template #default="{ data }">
              <span>
                {{ $t('systemRole.auth.nodeType.' + data.type) }} · {{ data.label }}
                <small v-if="data.api_ids.length">
                  · {{ $t('systemRole.auth.nodeApiCount', { count: data.api_ids.length }) }}
                </small>
              </span>
            </template>
          </el-tree>
          <el-alert
            v-if="directAuth.unavailableKeys.length"
            :title="$t('systemRole.auth.retainedUnavailableNodes', { count: directAuth.unavailableKeys.length })"
            type="info"
            :closable="false"
          />
          <section v-if="directAuth.apiOptions.length || directAuth.unavailableApiIds.length">
            <h4>{{ $t('systemRole.auth.standaloneApis') }}</h4>
            <el-checkbox-group
              v-model="directAuth.apiSelection"
              class="action-permissions"
              :disabled="authSubmitLoading || !canWriteDirectAuthorization"
            >
              <el-checkbox
                v-for="api in directAuth.apiOptions"
                :key="api.id"
                :value="api.id"
                :disabled="!api.assignable && !directAuth.apiSelection.includes(api.id)"
              >
                {{ api.method }} {{ api.path }}
              </el-checkbox>
              <el-checkbox
                v-for="id in directAuth.unavailableApiIds"
                :key="id"
                :value="id"
                :disabled="!directAuth.apiSelection.includes(id)"
              >
                {{ id }} · {{ $t('systemRole.auth.unavailable') }}
              </el-checkbox>
            </el-checkbox-group>
          </section>
          <el-form
            v-if="canWriteDirectAuthorization"
            label-position="top"
          >
            <el-form-item :label="$t('systemRole.auth.changeReason')" required>
              <el-input
                v-model="directAuth.changeReason"
                type="textarea"
                maxlength="500"
                :disabled="authSubmitLoading"
              />
            </el-form-item>
          </el-form>
        </template>
        <template v-else-if="!authLoading && authMode === 'legacy'">
          <h4>角色权限</h4>
          <el-alert
            title="可在菜单树或权限包列表中配置角色权限。两处修改的是同一组权限。"
            type="info"
            :closable="false"
            show-icon
          />
          <section v-if="tenantMenuTree.length" aria-label="菜单与按钮权限">
            <h4>目录、菜单和按钮</h4>
            <el-alert
              title="只允许对当前租户可分配、独占的原生权限进行树授权。共享权限在下方统一维护，目录勾选不继承任何子按钮。"
              type="info"
              :closable="false"
            />
            <el-tree
              :key="authForm.role_id + ':' + tenantTreeRevision"
              :data="tenantAssignableMenuTree"
              node-key="menu_key"
              default-expand-all
              show-checkbox
              check-strictly
              :default-checked-keys="tenantMenuCheckedKeys"
              :props="{ label: 'name', children: 'children', disabled: 'disabled' }"
              :expand-on-click-node="false"
              @check="checkNativeMenuPermission"
            >
              <template #default="{ data }">
                <span>
                  {{ data.type === 'M' ? '目录' : data.type === 'A' ? '按钮' : '菜单' }}
                  · {{ data.name }}
                  <small v-if="data.perms">
                    · {{ data.perms }}
                    {{ authForm.permission_keys.includes(data.perms) ? '（本角色持有）' : '（未直接持有）' }}
                    {{ data.sharedCount > 1 ? ' · 共享权限（' + data.sharedCount + '个节点，须统一授权）' : '' }}
                  </small>
                </span>
              </template>
            </el-tree>
          </section>
          <p v-else-if="tenantMenuError" role="status">
            {{ tenantMenuError }}，可继续在下方配置权限包。
          </p>
          <h4>{{ $t('systemRole.auth.bundles') }}</h4>
          <p>{{ $t('systemRole.auth.bundleHint') }}</p>
          <el-alert
            v-if="authRoleKey === 'core.tenant-owner'"
            :title="$t('systemRole.auth.ownerFixed')"
            type="info"
            :closable="false"
            show-icon
          />
          <el-input
            v-model="permissionSearch"
            clearable
            :placeholder="$t('systemRole.auth.searchActions')"
          />
          <p v-if="!authLoading" role="status">
            {{
              $t('systemRole.auth.selectionSummary', {
                selected: authForm.permission_keys.length,
                visible: visiblePermissions.length,
              })
            }}
          </p>
          <el-empty
            v-if="!authLoading && visiblePermissions.length === 0"
            :description="$t('systemRole.auth.noMatches')"
            :image-size="64"
          />
          <el-checkbox-group
            v-model="authForm.permission_keys"
            class="action-permissions"
            :disabled="
              authLoading ||
              authSubmitLoading ||
              authRoleKey === 'core.tenant-owner'
            "
          >
            <el-checkbox
              v-for="permission in visiblePermissions"
              :key="permission.key"
              :value="permission.key"
              :title="permission.key"
            >
              {{ permission.name }}
              <small>{{ permission.key }} · {{ permission.module_key }}</small>
            </el-checkbox>
          </el-checkbox-group>
        </template>
      </div>
      <template #footer
        ><el-button @click="authVisible = false">取消</el-button
        ><el-button
          v-if="authMode === 'legacy' || (authMode === 'direct' && canWriteDirectAuthorization)"
          type="primary"
          :loading="authSubmitLoading"
          :disabled="
            authLoading ||
            authRoleKey === 'core.tenant-owner' ||
            (directAuth !== undefined && !directAuth.changeReason.trim())
          "
          @click="handleAuthSubmit"
          >保存</el-button
        ></template
      >
    </el-dialog>
    <RoleDataPolicyDialog
      v-if="dataPolicyRole"
      :key="dataPolicyRole.id"
      :role="dataPolicyRole"
      @close="dataPolicyRole = null"
    />
  </PageContent>
</template>

<script lang="ts" setup>
  import { useMediaQuery } from '@vueuse/core';
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import TableActionsMenu from '@/components/crud/TableActionsMenu.vue';
  import TableResultsToolbar from '@/components/crud/TableResultsToolbar.vue';
  import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import type { FormInstance } from 'element-plus';
  import { Plus, Refresh } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import { useUserStore } from '@/store';
  import { useRoute, useRouter } from 'vue-router';
  import usePermission, { hasMenuAction, hasPermission } from '@/hooks/permission';
  import { getMenuAll, type MenuRecord } from '@/api/system/menu';
  import {
    addRole,
    deleteRole,
    editRole,
    getRolePermissions,
    getRolePermissionCatalog,
    replaceRolePermissions,
    getRoleList,
    type RolePermissionWrite,
    type RoleNodeGrant,
    type RoleNodeAuthorization,
    type RolePermissionOption,
    type RoleBaseForm,
    type RoleRecord,
  } from '@/api/system/role';
  import RoleDataPolicyDialog from './RoleDataPolicyDialog.vue';
  import SuperAdminRecovery from './SuperAdminRecovery.vue';
  import {
    buildNativeRoleMenuTree,
    buildRoleGrantTree,
    checkedNativeRoleMenuKeys,
    toggleNativeRoleMenuPermission,
    type RoleGrantTreeNode,
    type RoleMenuPermissionNode,
  } from './native-role-menu-tree';

  const { t } = useI18n();
  const desktopTable = useMediaQuery('(min-width: 769px)');
  const { loading, setLoading } = useLoading(true);
  const renderData = ref<RoleRecord[]>([]);
  const dataPolicyRole = ref<RoleRecord | null>(null);

  const pagination = reactive({
    current: 1,
    pageSize: 15,
    total: 0,
    showTotal: true,
    showPageSize: true,
  });

  const loadFailed = ref(false);
  let failedPage = 1;
  let latestListRequest = 0;
  const fetchData = async (page = 1) => {
    latestListRequest += 1;
    const requestId = latestListRequest;
    setLoading(true);
    loadFailed.value = false;
    try {
      const { data } = await getRoleList({
        page_no: page,
        page_size: pagination.pageSize,
      });
      if (requestId !== latestListRequest) return;
      renderData.value = data.lists;
      pagination.current = data.pageNo;
      pagination.total = data.count;
    } catch {
      if (requestId !== latestListRequest) return;
      failedPage = page;
      renderData.value = [];
      pagination.total = 0;
      loadFailed.value = true;
    } finally {
      if (requestId === latestListRequest) setLoading(false);
    }
  };

  const retryList = () => fetchData(failedPage);

  const onPageChange = (current: number) => fetchData(current);
  const onPageSizeChange = (pageSize: number) => {
    pagination.pageSize = pageSize;
    fetchData(1);
  };

  const formatTime = (value?: number | string) => {
    if (!value) return '-';
    if (typeof value === 'number') {
      return new Date(value * 1000).toLocaleString();
    }
    return value;
  };

  fetchData();

  // ---- 新增/编辑基本信息 ----
  const modalVisible = ref(false);
  const isEdit = ref(false);
  const submitLoading = ref(false);
  const formRef = ref<FormInstance>();

  const defaultForm = (): RoleBaseForm => ({
    id: undefined,
    name: '',
    desc: '',
  });
  const form = reactive<RoleBaseForm>(defaultForm());

  const rules = {
    name: [{ required: true, message: t('systemRole.field.name.required') }],
  };

  const resetForm = (patch: Partial<RoleBaseForm> = {}) => {
    Object.assign(form, defaultForm(), patch);
  };

  const handleAdd = () => {
    isEdit.value = false;
    resetForm();
    modalVisible.value = true;
  };

  const handleEdit = (record: RoleRecord) => {
    isEdit.value = true;
    resetForm({
      id: record.id,
      name: record.name,
      desc: record.desc,
    });
    modalVisible.value = true;
  };

  const handleSubmit = async () => {
    const valid = await formRef.value?.validate().catch(() => false);
    if (!valid) return false;

    submitLoading.value = true;
    try {
      const payload: RoleBaseForm = {
        id: form.id,
        name: form.name,
        desc: form.desc,
      };
      if (isEdit.value) {
        await editRole(payload);
      } else {
        await addRole(payload);
      }
      ElMessage.success(t('systemRole.tip.success'));
      modalVisible.value = false;
      await fetchData(pagination.current);
      return true;
    } catch {
      // The shared Axios interceptor already shows the server error; keep the form open and its values intact.
      return false;
    } finally {
      submitLoading.value = false;
    }
  };

  const handleDelete = async (record: RoleRecord) => {
    await deleteRole(record.id);
    ElMessage.success(t('systemRole.tip.success'));
    await fetchData(pagination.current);
  };

  // ---- 独立分配权限 ----
  const authVisible = ref(false);
  const authLoading = ref(false);
  const authLoadError = ref('');
  const authMode = ref<'direct' | 'legacy'>();
  const authSubmitLoading = ref(false);
  const authForm = reactive<RolePermissionWrite>({
    role_id: 0,
    expected_revision: '',
    permission_keys: [],
  });
  const authRoleKey = ref('');
  const isBuiltInRole = (key: string) =>
    ['core.tenant-owner', 'core.tenant-super-admin', 'core.tenant-member'].includes(key);
  const directAuth = ref<{
    nodes: RoleGrantTreeNode[];
    unavailableKeys: string[];
    selection: string[];
    apiOptions: RoleNodeAuthorization['api_options'];
    unavailableApiIds: string[];
    apiSelection: string[];
    changeReason: string;
  }>();

  const roleAuthorizationRoute = useRoute();
  const canWriteDirectAuthorization = computed(
    () => authRoleKey.value !== 'core.tenant-owner' &&
      hasPermission('core.role.authorization.save', roleAuthorizationRoute.path)
  );

  function directNodeDisabled(node: RoleNodeGrant): boolean {
    return authLoading.value || authSubmitLoading.value ||
      !canWriteDirectAuthorization.value ||
      (!node.assignable && !directAuth.value?.selection.includes(node.key));
  }

  function checkDirectNode(node: RoleNodeGrant, state: { checkedKeys: string[] }): void {
    const draft = directAuth.value;
    if (!draft || directNodeDisabled(node)) return;
    const selected = new Set(draft.selection);
    if (state.checkedKeys.includes(node.key)) {
      if (node.assignable) selected.add(node.key);
    } else {
      selected.delete(node.key);
    }
    draft.selection = [...selected];
  }

  const permissionCatalog = ref<RolePermissionOption[]>([]);
  const permissionSearch = ref('');
  const tenantMenuTree = ref<MenuRecord[]>([]);
  const tenantMenuError = ref('');
  const tenantTreeRevision = ref(0);
  const tenantAssignableMenuTree = computed(() =>
    buildNativeRoleMenuTree(
      tenantMenuTree.value,
      new Set(permissionCatalog.value.map((item) => item.key)),
      authLoading.value || authSubmitLoading.value || authRoleKey.value === 'core.tenant-owner',
    )
  );
  const tenantMenuCheckedKeys = computed(() =>
    checkedNativeRoleMenuKeys(
      tenantAssignableMenuTree.value, new Set(authForm.permission_keys)
    )
  );
  function checkNativeMenuPermission(
    data: RoleMenuPermissionNode,
    state: { checkedKeys: string[] }
  ): void {
    if (authLoading.value || authSubmitLoading.value || authRoleKey.value === 'core.tenant-owner')
      return;
    authForm.permission_keys = toggleNativeRoleMenuPermission(
      authForm.permission_keys, data, state.checkedKeys.includes(data.menu_key)
    );
  }
  watch(() => [...authForm.permission_keys], () => { tenantTreeRevision.value += 1; });
  const userStore = useUserStore();
  // This is an additional tenant-scoped, authorized read only. The role
  // editor itself must remain usable for actors without core.menu.read.
  const canReadTenantMenuTree = () =>
    hasMenuAction(
      'core.role.authorization.menu-catalog',
      roleAuthorizationRoute.path,
      'core.menu.read'
    );
  const { accessRouter } = usePermission();
  const router = useRouter();
  const canOpenTenantMenuCatalog = () => {
    const destination = router.resolve({ name: 'TenantMenuCatalog' });
    return accessRouter({ ...destination, name: destination.name ?? undefined });
  };
  let authGeneration = 0;

  watch(
    authVisible,
    (visible) => {
      if (!visible) {
        // Invalidate synchronously even if the same role reopens this tick.
        authGeneration += 1;
        authLoading.value = false;
        authSubmitLoading.value = false;
      }
    },
    { flush: 'sync' }
  );
  onBeforeUnmount(() => {
    authGeneration += 1;
  });

  const visiblePermissions = computed(() => {
    const options = [...permissionCatalog.value];
    const available = new Set(options.map((item) => item.key));
    authForm.permission_keys.forEach((key) => {
      if (!available.has(key))
        options.push({
          key,
          name: t('systemRole.auth.unavailable'),
          module_key: key,
        });
    });
    const search = permissionSearch.value.trim().toLowerCase();
    return options.filter((item) =>
      `${item.name} ${item.key} ${item.module_key}`
        .toLowerCase()
        .includes(search)
    );
  });

  const loadPermissionCatalog = async () => {
    const items: RolePermissionOption[] = [];
    const readPage = async (page: number): Promise<void> => {
      const { data } = await getRolePermissionCatalog({
        page_no: page,
        page_size: 100,
      });
      if (data.items.length === 0 && items.length < data.total)
        throw new Error(t('systemRole.auth.catalogIncomplete'));
      items.push(...data.items);
      if (items.length < data.total) return readPage(page + 1);
      return undefined;
    };
    await readPage(1);
    return items;
  };

  const handleAuth = async (record: RoleRecord) => {
    authGeneration += 1;
    const generation = authGeneration;
    authLoading.value = true;
    authLoadError.value = '';
    authMode.value = undefined;
    authSubmitLoading.value = false;
    Object.assign(authForm, {
      role_id: record.id,
      expected_revision: '',
      permission_keys: [],
    });
    authRoleKey.value = '';
    directAuth.value = undefined;
    permissionCatalog.value = [];
    tenantMenuTree.value = [];
    tenantMenuError.value = '';
    authVisible.value = true;
    const isCurrent = () => generation === authGeneration && authVisible.value;
    try {
      const { data } = await getRolePermissions(record.id);
      if (!isCurrent()) return;
      if (String(data.role_id) !== String(record.id))
        throw new Error('Role permission response target changed');
      if ('mode' in data) {
        const known = new Set(data.nodes.map((node) => node.key));
        const knownApis = new Set(data.api_options.map((api) => api.id));
        directAuth.value = {
          nodes: buildRoleGrantTree(data.nodes),
          unavailableKeys: data.node_keys.filter((key) => !known.has(key)),
          selection: [...data.node_keys],
          apiOptions: data.api_options,
          unavailableApiIds: data.api_ids.filter((id) => !knownApis.has(id)),
          apiSelection: [...data.api_ids],
          changeReason: '',
        };
        authForm.role_id = data.role_id;
        authForm.expected_revision = data.revision;
        authRoleKey.value = data.key;
        authMode.value = 'direct';
        return;
      }
      if (userStore.authorization_source === 'direct') {
        throw new Error(t('systemRole.auth.catalogIncomplete'));
      }
      const menuRead = canReadTenantMenuTree()
        ? getMenuAll()
            .then(({ data }) => ({ data, error: '' }))
            .catch(() => ({
              data: [] as MenuRecord[],
              error: '当前账号不能读取正式菜单目录',
            }))
        : Promise.resolve({
            data: [] as MenuRecord[],
            error: '没有 core.menu.read 目录读取权限',
          });
      const [catalog, menus] = await Promise.all([
        loadPermissionCatalog(),
        menuRead,
      ]);
      if (!isCurrent()) return;
      permissionCatalog.value = catalog;
      if (!Array.isArray(menus.data)) throw new Error('Invalid native tenant menu tree');
      tenantMenuTree.value = menus.data;
      tenantMenuError.value = menus.error;
      Object.assign(authForm, {
        role_id: data.role_id,
        expected_revision: data.revision,
        permission_keys: [...data.permission_keys],
      });
      authRoleKey.value = data.key;
      permissionSearch.value = '';
      authMode.value = 'legacy';
    } catch (error) {
      // Helpers return local data, so an obsolete response/error cannot mutate
      // the active role, its menus, catalog, visibility or loading indicators.
      if (isCurrent()) {
        authLoadError.value =
          error instanceof Error && error.message
            ? error.message
            : t('systemRole.auth.catalogIncomplete');
      }
    } finally {
      if (isCurrent()) authLoading.value = false;
    }
  };

  const handleAuthSubmit = async () => {
    const draft = directAuth.value;
    if (
      !authVisible.value ||
      authLoading.value ||
      authLoadError.value ||
      authMode.value === undefined ||
      authSubmitLoading.value ||
      !authForm.expected_revision ||
      authRoleKey.value === 'core.tenant-owner' ||
      (draft !== undefined &&
        (!canWriteDirectAuthorization.value || !draft.changeReason.trim()))
    )
      return false;
    const generation = authGeneration;
    const isCurrent = () => generation === authGeneration && authVisible.value;
    authSubmitLoading.value = true;
    try {
      const target = {
        role_id: authForm.role_id,
        expected_revision: authForm.expected_revision,
      };
      await replaceRolePermissions(draft
        ? {
            ...target,
            node_keys: draft.selection,
            api_ids: draft.apiSelection,
            change_reason: draft.changeReason.trim(),
          }
        : { ...target, permission_keys: [...new Set(authForm.permission_keys)] });
      if (!isCurrent()) return false;
      ElMessage.success(t('systemRole.tip.success'));
      authVisible.value = false;
      await fetchData(pagination.current);
      return true;
    } catch {
      return false;
    } finally {
      if (isCurrent()) authSubmitLoading.value = false;
    }
  };
</script>

<script lang="ts">
  export default {
    name: 'SystemRole',
  };
</script>

<style scoped lang="less">
  .action-permissions {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 4px;
    margin-top: 8px;

    :deep(.el-checkbox) {
      min-width: 0;
      height: auto;
      align-items: flex-start;
      margin: 0;
      padding-block: 6px;
    }

    :deep(.el-checkbox__input) {
      flex: none;
      margin-top: 3px;
    }

    :deep(.el-checkbox__label) {
      min-width: 0;
      line-height: 20px;
      white-space: normal;
      overflow-wrap: anywhere;
    }

    small {
      display: block;
    }
  }
</style>
