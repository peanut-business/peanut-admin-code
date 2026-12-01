<template>
  <PageToolbar label="菜单筛选" class="pa-page-query">
    <slot />
    <el-select
      :model-value="filters.source"
      placeholder="全部来源"
      aria-label="来源"
      clearable
      @update:model-value="update('source', $event)"
    >
      <el-option
        v-for="(label, key) in menuSourceLabels"
        :key="key"
        :label="label"
        :value="key"
      />
    </el-select>
    <el-select
      :model-value="filters.moduleKey"
      placeholder="全部所属模块"
      aria-label="所属模块"
      clearable
      filterable
      @update:model-value="update('moduleKey', $event)"
    >
      <el-option
        v-for="key in moduleKeys"
        :key="key"
        :label="key"
        :value="key"
      />
    </el-select>
    <el-select
      :model-value="filters.type"
      placeholder="全部类型"
      aria-label="类型"
      clearable
      @update:model-value="update('type', $event)"
    >
      <el-option
        v-for="(label, key) in (typeLabels ?? menuTypeLabels)"
        :key="key"
        :label="label"
        :value="key"
      />
    </el-select>
    <el-input
      :model-value="filters.keyword"
      placeholder="搜索菜单名称或标识"
      aria-label="关键字"
      clearable
      @update:model-value="update('keyword', $event)"
    />
    <el-button @click="reset">重置筛选</el-button>
  </PageToolbar>
</template>

<script setup lang="ts">
  import { PageToolbar } from '@peanut-admin/ui-vue';
  import {
    emptyMenuFilterCriteria,
    menuTypeLabels,
    type MenuFilterCriteria,
  } from '../../services/menu-filters';
  import { menuSourceLabels } from '../../services/menu-source';

  defineProps<{
    moduleKeys: string[];
    typeLabels?: Record<keyof typeof menuTypeLabels, string>;
  }>();
  const filters = defineModel<MenuFilterCriteria>({ required: true });

  function update(key: keyof MenuFilterCriteria, value?: string) {
    filters.value = { ...filters.value, [key]: value ?? '' };
  }

  function reset() {
    filters.value = emptyMenuFilterCriteria();
  }
</script>

<style scoped>
  .el-select {
    width: min(150px, 100%);
  }

  .el-input {
    width: min(220px, 100%);
  }
</style>
