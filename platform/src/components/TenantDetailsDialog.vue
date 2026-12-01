<script setup lang="ts">
  import { useAsyncAction } from '@peanut-admin/vue';
  import { ElMessage } from 'element-plus';
  import { onBeforeUnmount, reactive, ref, watch } from 'vue';
  import { api, type TenantProfile } from '../api/platform';

  const props = defineProps<{
    modelValue: boolean;
    detail: TenantProfile | null;
    canEdit: boolean;
  }>();
  const emit = defineEmits<{
    (event: 'update:modelValue', value: boolean): void;
    (event: 'saved', detail: TenantProfile): void;
  }>();
  const editing = ref(false);
  const form = reactive({ display_name: '', name: '', locale: '', timezone: '', change_reason: '' });
  const { loading: saving, error, run, cancel } = useAsyncAction(
    (cause) => cause instanceof Error ? cause.message : '保存失败'
  );
  watch(() => props.modelValue, (visible) => {
    if (!visible) {
      editing.value = false;
      cancel();
    }
  });
  onBeforeUnmount(cancel);

  function startEditing() {
    if (!props.canEdit || !props.detail || props.detail.status === 'closed') return;
    cancel();
    const { display_name, name, locale, timezone } = props.detail;
    Object.assign(form, { display_name, name, locale, timezone, change_reason: '' });
    editing.value = true;
  }

  async function save() {
    const detail = props.detail;
    if (!editing.value || !props.canEdit || !detail || saving.value || detail.status === 'closed') return;
    const result = await run(({ signal }) => api.updateTenantProfile({
      tenant_id: Number(detail.id),
      expected_revision: Number(detail.revision),
      display_name: form.display_name.trim(),
      name: form.name.trim(),
      locale: form.locale.trim(),
      timezone: form.timezone.trim(),
      change_reason: form.change_reason.trim(),
    }, signal));
    if (result.status !== 'completed' || !props.modelValue || props.detail?.id !== detail.id) return;
    editing.value = false;
    emit('saved', result.data);
    ElMessage.success('租户资料已保存');
  }
  const fields = [
    ['display_name', '显示名称'],
    ['name', '内部名称'],
    ['code', '租户编码'],
    ['status', '状态'],
    ['locale', '语言'],
    ['timezone', '时区'],
    ['activated_at', '启用时间'],
    ['suspended_at', '暂停时间'],
    ['closed_at', '关闭时间'],
    ['created_at', '创建时间'],
    ['updated_at', '更新时间'],
  ] as const;
  function display(key: string, value: unknown): string {
    if (value === null || value === undefined || value === '') return '—';
    if (key === 'status' && typeof value === 'string')
      return (
        (
          {
            active: '运行中',
            provisioning: '开通中',
            suspended: '已暂停',
            closed: '已关闭',
          } as Record<string, string>
        )[value] || value
      );
    return typeof value === 'string' || typeof value === 'number'
      ? String(value)
      : '—';
  }
</script>

<template>
  <el-dialog
    class="platform-dialog"
    :model-value="modelValue"
    :title="editing ? '编辑租户资料' : '租户详情'"
    :close-on-click-modal="!editing"
    :close-on-press-escape="!saving"
    :show-close="!saving"
    width="min(760px, 94vw)"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <el-form v-if="editing && detail" label-position="top" @submit.prevent="save">
      <el-alert v-if="error" :title="error" type="error" :closable="false" />
      <p>租户编码 {{ detail.code }}</p>
      <el-form-item label="显示名称" required>
        <el-input v-model="form.display_name" maxlength="160" :disabled="saving" />
      </el-form-item>
      <el-form-item label="内部名称" required>
        <el-input v-model="form.name" maxlength="160" :disabled="saving" />
      </el-form-item>
      <el-form-item label="语言" required>
        <el-input v-model="form.locale" placeholder="zh-CN" :disabled="saving" />
      </el-form-item>
      <el-form-item label="时区" required>
        <el-input v-model="form.timezone" placeholder="Asia/Shanghai" :disabled="saving" />
      </el-form-item>
      <el-form-item label="变更原因" required>
        <el-input v-model="form.change_reason" type="textarea" maxlength="255" :disabled="saving" />
      </el-form-item>
      <div class="platform-dialog-actions">
        <el-button :disabled="saving" @click="editing = false">取消</el-button>
        <el-button
          native-type="submit" type="primary" :loading="saving"
          :disabled="!canEdit || Object.values(form).some((value) => !value.trim())"
        >保存</el-button>
      </div>
    </el-form>
    <el-descriptions v-else-if="detail" :column="1" border>
      <el-descriptions-item
        v-for="[key, label] in fields"
        :key="key"
        :label="label"
        >{{ display(key, detail[key]) }}</el-descriptions-item
      >
    </el-descriptions>
    <el-collapse v-if="detail && !editing" class="tenant-technical">
      <el-collapse-item title="技术信息（用于诊断）" name="technical">
        <el-descriptions :column="1">
          <el-descriptions-item label="记录编号">{{
            display('id', detail.id)
          }}</el-descriptions-item>
          <el-descriptions-item label="数据修订">{{
            display('revision', detail.revision)
          }}</el-descriptions-item>
          <el-descriptions-item label="安全修订">{{
            display('security_revision', detail.security_revision)
          }}</el-descriptions-item>
          <el-descriptions-item label="授权修订">{{
            display('authorization_revision', detail.authorization_revision)
          }}</el-descriptions-item>
        </el-descriptions>
      </el-collapse-item>
    </el-collapse>
    <template v-if="!editing" #footer>
      <el-button @click="emit('update:modelValue', false)">关闭</el-button>
      <el-button v-if="canEdit && detail && detail.status !== 'closed'" type="primary" @click="startEditing">
        编辑资料
      </el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
  .tenant-technical {
    margin-top: 18px;
  }
</style>
