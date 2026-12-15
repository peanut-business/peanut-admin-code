<template>
  <el-drawer v-model="visible" title="回收站" @closed="cancel">
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <el-table v-loading="loading" :data="rows">
      <slot name="columns" />
      <el-table-column label="操作" width="150">
        <template #default="{ row }">
          <el-button
            v-if="canRestore"
            link
            type="primary"
            :disabled="loading"
            @click="restore(row)"
            >恢复</el-button
          >
          <el-button
            v-if="canPurge"
            link
            type="danger"
            :disabled="loading"
            @click="purge(row)"
            >永久删除</el-button
          >
        </template>
      </el-table-column>
      <template #empty><el-empty :image-size="64" /></template>
    </el-table>
    <el-pagination
      :current-page="page"
      :page-size="pageSize"
      :total="total"
      :disabled="loading"
      layout="total, prev, pager, next"
      @current-change="changePage"
    />
  </el-drawer>
</template>

<script setup lang="ts" generic="TRow extends object">
  import { ref, shallowRef, watch } from 'vue';
  import { ElMessageBox } from 'element-plus';
  import useCrudTab from '@/hooks/useCrudTab';
  import loadClampedPage from '@/hooks/loadClampedPage';

  const props = defineProps<{
    modelValue: boolean;
    canList: boolean;
    canRestore: boolean;
    canPurge?: boolean;
    purge?: (row: TRow, signal: AbortSignal) => Promise<unknown>;
    list: (
      page: number,
      pageSize: number,
      signal: AbortSignal
    ) => Promise<{ items: TRow[]; total: number }>;
    restore: (row: TRow, signal: AbortSignal) => Promise<unknown>;
  }>();
  const emit = defineEmits<{
    (event: 'update:modelValue', value: boolean): void;
    (event: 'restored'): void;
    (event: 'purged'): void;
  }>();
  const visible = ref(props.modelValue);
  const rows = shallowRef<TRow[]>([]);
  const page = ref(1);
  const pageSize = 20;
  const total = ref(0);
  const loading = ref(false);
  const error = ref('');
  let request: AbortController | undefined;
  const cancel = () => {
    request?.abort();
    request = undefined;
    loading.value = false;
  };
  const current = useCrudTab(() => {
    cancel();
    visible.value = false;
  });
  const run = async (operation: (signal: AbortSignal) => Promise<void>) => {
    cancel();
    const controller = new AbortController();
    request = controller;
    loading.value = true;
    error.value = '';
    try {
      await operation(controller.signal);
    } catch (cause) {
      if (!controller.signal.aborted)
        error.value = cause instanceof Error ? cause.message : String(cause);
    } finally {
      if (request === controller) {
        request = undefined;
        loading.value = false;
      }
    }
  };
  const read = async (next: number, signal: AbortSignal) => {
    const result = await loadClampedPage(next, pageSize, signal,
      (requested) => props.list(requested, pageSize, signal));
    if (signal.aborted) return;
    rows.value = [...result.items];
    total.value = result.total;
    page.value = result.page;
  };
  const load = (next = page.value) => {
    if (!visible.value || !current.value || !props.canList) return;
    return run((signal) => read(next, signal));
  };
  const changePage = (next: number) => {
    if (next !== page.value && !loading.value) void load(next);
  };
  const restore = (row: TRow) => {
    if (!props.canRestore || !props.canList || !visible.value || !current.value || loading.value)
      return;
    run(async (signal) => {
      await props.restore(row, signal);
      if (signal.aborted) return;
      emit('restored');
      await read(page.value, signal);
    });
  };
  const purge = async (row: TRow) => {
    if (
      !props.canPurge ||
      !props.purge ||
      !props.canList ||
      !visible.value ||
      !current.value ||
      loading.value
    )
      return;
    try {
      await ElMessageBox.confirm(
        '永久删除后无法恢复，确定删除这条记录吗？',
        '确认永久删除',
        {
          type: 'warning',
          confirmButtonText: '永久删除',
          cancelButtonText: '取消',
        }
      );
    } catch {
      return;
    }
    if (
      !props.canPurge ||
      !props.purge ||
      !props.canList ||
      !visible.value ||
      !current.value ||
      loading.value
    )
      return;
    const purgeAction = props.purge;
    run(async (signal) => {
      await purgeAction(row, signal);
      if (signal.aborted) return;
      emit('purged');
      await read(page.value, signal);
    });
  };
  watch(
    () => props.modelValue,
    (value) => {
      visible.value = value && props.canList;
      if (visible.value) load(1);
    },
    { immediate: true }
  );
  watch(
    () => props.canRestore,
    (allowed) => {
      if (!allowed) cancel();
    }
  );
  watch(
    () => props.canPurge,
    (allowed) => {
      if (!allowed) cancel();
    }
  );
  watch(visible, (value) => {
    if (!value) cancel();
    emit('update:modelValue', value);
  });
  watch(
    () => props.canList,
    (allowed) => {
      if (!allowed) {
        cancel();
        visible.value = false;
        rows.value = [];
      }
    }
  );
</script>
