<template>
  <div v-loading="loading" :aria-busy="loading">
    <el-alert v-if="error || saveError" :title="error || saveError || ''" type="error" :closable="false" show-icon>
      <el-button link :disabled="saving" @click="load">重新读取授权</el-button>
    </el-alert>
    <template v-if="selection">
      <el-alert
        v-if="publicMember"
        :title="selection.configured ? '使用平台选择的菜单，按各租户的套餐上限生效。' : '当前使用模块的普通成员默认配置。保存后，选中的菜单按各租户套餐和有效 API 绑定生效。'"
        type="info"
        :closable="false"
      />
      <el-alert
        v-if="!selection.editable"
        title="此角色的授权由平台恢复规则管理，或角色已归档。"
        type="info"
        :closable="false"
      />
      <el-tree
        :key="selection.revision + ':' + (selection.catalogSha256 ?? '')"
        :data="tree"
        :default-checked-keys="selection.nodeKeys"
        node-key="key"
        show-checkbox
        check-strictly
        :expand-on-click-node="false"
        @check="changeSelection"
      >
        <template #default="{ data }">
          <span class="role-node-label">{{ data.label }}</span>
          <span v-if="data.apis.length" :title="data.apis.join('、')" class="role-node-apis">{{ data.apis.join('、') }}</span>
        </template>
      </el-tree>
      <el-form-item v-if="independentApis.length" label="独立 API">
        <el-checkbox-group v-model="selectedApis" class="role-independent-apis" :disabled="!editable || saving">
          <el-checkbox
            v-for="endpoint in independentApis"
            :key="endpoint.id"
            :value="endpoint.id"
            :disabled="!endpoint.assignable && !selection.apiIds.includes(endpoint.id)"
          >{{ endpoint.label }}</el-checkbox>
        </el-checkbox-group>
      </el-form-item>
      <el-form v-if="editable" class="role-nodes-footer" label-position="top" :disabled="saving" @submit.prevent="save(false)">
        <el-form-item label="变更原因" required>
          <el-input v-model="reason" maxlength="500" type="textarea" :rows="2" />
        </el-form-item>
        <div class="role-nodes-actions">
          <el-button
            type="primary"
            native-type="submit"
            :loading="saving"
            :disabled="!changed || !reason.trim() || !!saveError || selected.length > maxSelection"
          >{{ publicMember ? '保存菜单授权' : '保存菜单与接口授权' }}</el-button>
          <el-button
            v-if="publicMember && selection.configured"
            :disabled="!reason.trim() || !!saveError"
            @click="save(true)"
          >恢复模块默认</el-button>
        </div>
      </el-form>
    </template>
  </div>
</template>

<script setup lang="ts">
  import { computed, onMounted, ref } from 'vue';
  import { useAsyncAction } from '@peanut-admin/vue';
  import { api, type PlatformPublicMemberRoleNodes, type PlatformRoleNodeSelection, type PlatformTenantRoleNodes } from '../api/platform';
  import { platformShellPreviewDefinitions } from '../core/platform-shell-definitions';

  const props = defineProps<{ roleId: string; tenantId: string | null; canWrite: boolean; publicMember?: boolean }>();
  type Choice = { id: string; label: string; assignable: boolean };
  type Node = {
    key: string; parentKey: string | null; label: string; apis: string[]; assignable: boolean;
  };
  type Selection = {
    revision: string; catalogSha256?: string; editable: boolean; configured?: boolean;
    nodeKeys: string[]; nodes: Node[]; apiIds: string[]; apiOptions: Choice[];
  };
  const emit = defineEmits<{ saved: [] }>();
  const selection = ref<Selection>();
  const selected = ref<string[]>([]);
  const selectedApis = ref<string[]>([]);
  const maxSelection = computed(() => props.tenantId === null && !props.publicMember ? 200 : 1000);
  const reason = ref('');
  const errorMessage = (error: unknown) =>
    error instanceof Error ? error.message : '平台角色授权请求失败。';
  const { loading, error, run: read } = useAsyncAction(errorMessage);
  const { loading: saving, error: saveError, run: write, cancel: clearSaveError } =
    useAsyncAction(errorMessage);

  const editable = computed(() => props.canWrite && selection.value?.editable === true);
  function differs(before: string[], after: string[]) {
    return before.length !== after.length || after.some((key) => !before.includes(key));
  }
  const changed = computed(() => selection.value && (
    (props.publicMember && !selection.value.configured) || differs(selection.value.nodeKeys, selected.value)
    || differs(selection.value.apiIds, selectedApis.value)
  ));
  const independentApis = computed(() => {
    const choices = selection.value?.apiOptions ?? [];
    const known = new Set(choices.map((choice) => choice.id));
    return [...choices, ...(selection.value?.apiIds ?? []).filter((id) => !known.has(id))
      .map((id) => ({ id, label: id, assignable: false }))];
  });

  type TreeNode = {
    key: string;
    label: string;
    apis: string[];
    disabled: boolean;
    children: TreeNode[];
  };

  const labels = new Map<string, string>(
    platformShellPreviewDefinitions.map((node) => [node.key, node.label])
  );
  function platformSelection(selection: PlatformRoleNodeSelection): Selection {
    const endpoints = new Map(selection.endpoints.map((api) => [api.id, `${api.method} ${api.path}`]));
    return {
      revision: String(selection.expected_revision),
      catalogSha256: selection.expected_catalog_sha256,
      editable: selection.editable,
      nodeKeys: selection.node_keys,
      nodes: selection.nodes.map((node) => ({
        key: node.key, parentKey: node.parent_key,
        label: node.label ?? labels.get(node.key) ?? (node.key.startsWith('platform.api.') ? '独立 API' : node.key),
        apis: node.api_ids.map((id) => endpoints.get(id) ?? id),
        assignable: node.type !== 'group' || node.api_ids.length > 0,
      })),
      apiIds: [],
      apiOptions: [],
    };
  }

  function publicMemberSelection(selection: PlatformPublicMemberRoleNodes): Selection {
    return {
      revision: selection.revision,
      configured: selection.configured,
      editable: true,
      nodeKeys: selection.node_keys,
      nodes: selection.nodes.map((node) => ({
        key: node.key, parentKey: node.parent_key, label: node.label, assignable: true, apis: [],
      })),
      apiIds: [],
      apiOptions: [],
    };
  }

  function tenantSelection(selection: PlatformTenantRoleNodes): Selection {
    return {
      revision: String(selection.revision),
      editable: !['core.tenant-owner', 'core.tenant-super-admin', 'core.tenant-member'].includes(selection.key),
      nodeKeys: selection.node_keys,
      nodes: selection.nodes.map((node) => ({
        key: node.key, parentKey: node.parent_key, label: node.label, assignable: node.assignable,
        apis: node.api_ids.length ? [`${node.api_ids.length} 个 API`] : [],
      })),
      apiIds: selection.api_ids,
      apiOptions: selection.api_options.map((endpoint) => ({
        id: endpoint.id, label: `${endpoint.method} ${endpoint.path}`, assignable: endpoint.assignable,
      })),
    };
  }

  const tree = computed(() => {
    const current = selection.value;
    if (!current) return [];
    const source = [...current.nodes];
    const known = new Set(source.map((node) => node.key));
    for (const key of current.nodeKeys) {
      if (!known.has(key)) source.push({ key, parentKey: null, label: key, apis: [], assignable: false });
    }
    const initial = new Set(current.nodeKeys);
    const nodes = new Map<string, TreeNode>(source.map((node) => [node.key, {
      key: node.key,
      label: node.label,
      apis: node.apis,
      disabled: !editable.value || saving.value || (!node.assignable && !initial.has(node.key)),
      children: [],
    }]));
    const roots: TreeNode[] = [];
    for (const node of source) {
      const row = nodes.get(node.key);
      if (!row) continue;
      const parent = node.parentKey ? nodes.get(node.parentKey) : undefined;
      (parent ? parent.children : roots).push(row);
    }
    return roots;
  });

  function changeSelection(_node: TreeNode, state: { checkedKeys: Array<string | number> }) {
    selected.value = state.checkedKeys.map(String);
  }

  async function load() {
    clearSaveError();
    selection.value = undefined;
    const result = await read(async ({ signal }) => {
      if (props.publicMember) return publicMemberSelection(await api.publicMemberRoleNodes(signal));
      return props.tenantId === null
        ? platformSelection(await api.roleNodes(props.roleId, signal))
        : tenantSelection(await api.tenantRoleNodes(props.tenantId, props.roleId, signal));
    });
    if (result.status !== 'completed') return;
    selection.value = result.data;
    selected.value = [...result.data.nodeKeys];
    selectedApis.value = [...result.data.apiIds];
    reason.value = '';
  }

  async function save(restoreDefaults: boolean) {
    const current = selection.value;
    if (saving.value || props.tenantId !== null || !current || !editable.value || !reason.value.trim()) return;
    if (!restoreDefaults && (!changed.value || selected.value.length > maxSelection.value
      || selectedApis.value.length > maxSelection.value)) return;
    const payload = {
      expected_revision: current.revision,
      node_keys: [...selected.value],
      change_reason: reason.value.trim(),
    };
    const catalogSha256 = current.catalogSha256;
    if (!props.publicMember && !catalogSha256) return;
    const result = await write(async ({ signal }) => {
      if (props.publicMember) {
        await api.replacePublicMemberRoleNodes({ ...payload, node_keys: restoreDefaults ? null : payload.node_keys }, signal);
      } else if (catalogSha256) {
        await api.replaceRoleNodes({ ...payload, role_id: props.roleId, expected_catalog_sha256: catalogSha256 }, signal);
      }
    });
    if (result.status !== 'completed') return;
    emit('saved');
    await load();
  }

  onMounted(load);
</script>

<style scoped>
  .role-node-label {
    flex-shrink: 0;
    margin-inline-end: 0.75rem;
  }

  .role-node-apis {
    overflow: hidden;
    text-overflow: ellipsis;
    color: var(--el-text-color-secondary);
  }

  .role-independent-apis {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));
    gap: 6px 16px;
    width: 100%;
  }

  .role-independent-apis :deep(.el-checkbox) {
    height: auto;
    align-items: flex-start;
    margin-right: 0;
  }

  .role-independent-apis :deep(.el-checkbox__label) {
    white-space: normal;
    overflow-wrap: anywhere;
    line-height: 1.4;
  }

  .role-nodes-footer {
    position: sticky;
    bottom: 0;
    z-index: 2;
    margin-block-start: 1rem;
    padding-block: 12px 4px;
    background: var(--el-bg-color-overlay);
    border-top: 1px solid var(--el-border-color-lighter);
  }

  .role-nodes-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }

  .role-nodes-actions > .el-button + .el-button {
    margin-left: 0;
  }
</style>
