<template>
  <el-dialog
    v-model="visible"
    class="platform-dialog"
    :title="plan ? `配置套餐菜单 · ${plan.name}` : '配置套餐菜单'"
    width="min(700px, 94vw)"
    :close-on-click-modal="false"
    :close-on-press-escape="!saving"
    :show-close="!saving"
  >
    <el-alert v-if="error || saveError" :title="error || saveError || ''"
      type="error" :closable="false" />
    <el-form v-loading="loading" label-position="top" @submit.prevent="save">
      <el-form-item label="租户菜单与操作">
        <div class="plan-menu-picker">
          <el-input v-model="search" clearable placeholder="搜索菜单名称、标识或模块" />
          <el-tree
            v-if="snapshot"
            ref="tree"
            :data="menuTree"
            node-key="id"
            show-checkbox
            check-strictly
            :default-checked-keys="selected"
            :expand-on-click-node="false"
            :filter-node-method="filterMenu"
            @check="changeSelection"
          />
        </div>
      </el-form-item>
      <el-form-item v-if="fixedMenus.length" label="基础权益">
        <el-space wrap>
          <el-tag v-for="menu in fixedMenus" :key="menu.id" type="info">{{ menu.name }} · 固定可用</el-tag>
        </el-space>
      </el-form-item>
      <el-alert v-if="invalidSelection" title="部分已选菜单已停用或暂不可用，请移除后保存。"
        type="warning" :closable="false" />
      <el-form-item label="变更原因" required>
        <el-input v-model="reason" type="textarea" maxlength="500"
          :disabled="!snapshot || saving" />
      </el-form-item>
    </el-form>
    <template #footer>
      <el-button :disabled="saving" @click="visible = false">取消</el-button>
      <el-button type="primary" :loading="saving"
        :disabled="loading || !snapshot || invalidSelection || !reason.trim()"
        @click="save">保存</el-button>
    </template>
  </el-dialog>
</template>

<script setup lang="ts">
  import { useAsyncAction } from '@peanut-admin/vue';
  import { ElMessage, type ElTree } from 'element-plus';
  import { computed, ref, watch } from 'vue';
  import { api, type PlanMenuEntitlements } from '../api/platform';

  const plan = defineModel<{ id: number; name: string } | null>({ required: true });
  const emit = defineEmits<{ saved: [] }>();
  const visible = computed({
    get: () => plan.value !== null,
    set: (open) => { if (!open) plan.value = null; },
  });
  const snapshot = ref<PlanMenuEntitlements>();
  const selected = ref<number[]>([]);
  const reason = ref('');
  const message = (cause: unknown) => cause instanceof Error ? cause.message : '套餐授权请求失败';
  const { loading, error, run: load, cancel } = useAsyncAction(message);
  const { loading: saving, error: saveError, run: submit, cancel: clearSave } = useAsyncAction(message);
  const fixedMenus = computed(() => (snapshot.value?.menus ?? []).filter((menu) => menu.fixed));
  const commercialMenus = computed(() => (snapshot.value?.menus ?? []).filter((menu) => !menu.fixed));
  type Choice = PlanMenuEntitlements['menus'][number];
  type MenuBranch = { id: number; label: string; disabled: boolean; children: MenuBranch[] };
  const tree = ref<InstanceType<typeof ElTree>>();
  function changeSelection(_node: unknown, state: { checkedKeys: (number | string)[] }) {
    selected.value = state.checkedKeys.map(Number);
  }
  const search = ref('');
  const filterMenu = (query: string, node: MenuBranch) =>
    node.label.toLowerCase().includes(query.trim().toLowerCase());
  watch(search, (query) => tree.value?.filter(query));
  const menuTree = computed(() => {
    const nodes = new Map(commercialMenus.value.map((menu: Choice) => [menu.key, {
      id: menu.id, label: menuLabel(menu),
      disabled: saving.value || (!menu.assignable && !selected.value.includes(menu.id)),
      children: [] as MenuBranch[],
    }]));
    const roots: MenuBranch[] = [];
    for (const menu of commercialMenus.value) {
      const parent = menu.parent_key ? nodes.get(menu.parent_key) : undefined;
      (parent?.children ?? roots).push(nodes.get(menu.key)!);
    }
    return roots;
  });
  const invalidSelection = computed(() =>
    commercialMenus.value.some((menu) => !menu.assignable && selected.value.includes(menu.id))
  );
  const types: Record<string, string> = {
    group: '分组', page: '页面', action: '按钮', operation: '操作', link: '链接',
  };
  function menuLabel(menu: PlanMenuEntitlements['menus'][number]): string {
    return `${menu.name} · ${types[menu.type] ?? menu.type} · ${menu.module_key} · ${menu.key}`;
  }

  watch(plan, async (target) => {
    cancel();
    clearSave();
    snapshot.value = undefined;
    selected.value = [];
    reason.value = '';
    search.value = '';
    if (!target) return;
    const result = await load(async ({ signal }) => {
      const data = await api.planMenus(target.id, signal);
      if (data.id !== target.id) throw new Error('套餐关联数据与当前套餐不符');
      return data;
    });
    if (result.status === 'completed' && plan.value?.id === target.id) {
      snapshot.value = result.data;
      const commercialIds = new Set(commercialMenus.value.map((menu) => menu.id));
      selected.value = result.data.menu_ids.filter((id) => commercialIds.has(id));
    }
  });

  async function save() {
    const current = snapshot.value;
    if (!current || invalidSelection.value || saving.value || !reason.value.trim()) return;
    const result = await submit(({ signal }) => api.replacePlanMenus({
      id: current.id,
      expected_revision: current.revision,
      menu_ids: [...selected.value],
      change_reason: reason.value.trim(),
    }, signal));
    if (result.status === 'completed' && plan.value?.id === current.id) {
      plan.value = null;
      ElMessage.success('套餐授权已保存');
      emit('saved');
    }
  }
</script>

<style scoped>
  .plan-menu-picker { width: 100%; }
  .plan-menu-picker :deep(.el-tree) { max-height: 44vh; overflow: auto; }
</style>
