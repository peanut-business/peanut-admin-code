<template>
  <el-popover v-model:visible="open" trigger="click" placement="bottom-start"
    :width="'min(328px, calc(100vw - 32px))'" :disabled="disabled"
    @after-enter="search?.focus()" @hide="query = ''">
    <template #reference>
      <el-button ref="trigger" native-type="button"
        :disabled="disabled" :aria-expanded="open">
        <span class="menu-icon-picker__trigger">
          <el-icon v-if="model" :size="18" aria-hidden="true"><component :is="resolveIcon(model)" /></el-icon>
          {{ model ? `图标：${model}` : '选择图标' }}
          <el-icon aria-hidden="true"><ArrowDown /></el-icon>
        </span>
      </el-button>
    </template>
    <div @keydown.esc.stop.prevent="closePicker">
      <el-input ref="search" v-model="query" clearable aria-label="搜索图标名称"
        placeholder="搜索图标名称" @keydown.enter.prevent />
      <div v-if="matches.length" class="menu-icon-picker__grid" role="group" aria-label="可选图标">
        <button v-for="key in matches" :key="key" type="button" :title="key"
          :aria-label="key" :aria-pressed="key === model" @click="selectIcon(key)">
          <el-icon :size="20" aria-hidden="true"><component :is="resolveIcon(key)" /></el-icon>
        </button>
      </div>
      <p v-else class="menu-icon-picker__empty" role="status">没有匹配的图标</p>
      <el-button v-if="model" link native-type="button" @click="selectIcon('')">清除图标</el-button>
    </div>
  </el-popover>
</template>

<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { ArrowDown } from '@element-plus/icons-vue';
import type { ButtonInstance, InputInstance } from 'element-plus';

const model = defineModel<string>({ required: true });
const props = defineProps<{
  options: readonly string[];
  resolveIcon: (key: string) => Component;
  disabled: boolean;
}>();

const open = ref(false);
const query = ref('');
const search = ref<InputInstance>();
const trigger = ref<ButtonInstance>();
const matches = computed(() => {
  const keyword = query.value.trim().toLowerCase();
  return props.options.filter((key) => key.toLowerCase().includes(keyword));
});

function closePicker() {
  open.value = false;
  trigger.value?.ref?.focus();
}

function selectIcon(key: string) {
  model.value = key;
  closePicker();
}
</script>

<style scoped>
.menu-icon-picker__trigger {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.menu-icon-picker__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(40px, 1fr));
  gap: 4px;
  max-height: 228px;
  overflow-y: auto;
  padding: 4px;
  margin-block: 8px;
}

.menu-icon-picker__grid button {
  display: grid;
  place-items: center;
  min-height: 36px;
  border: 1px solid var(--el-border-color-light);
  border-radius: var(--el-border-radius-base);
  background: var(--el-fill-color-blank);
  color: var(--el-text-color-primary);
  cursor: pointer;
}

.menu-icon-picker__grid button:hover,
.menu-icon-picker__grid button[aria-pressed='true'] {
  border-color: var(--el-color-primary);
  background: var(--el-color-primary-light-9);
  color: var(--el-color-primary);
}

.menu-icon-picker__empty {
  margin-block: 12px;
  color: var(--el-text-color-secondary);
}
</style>
