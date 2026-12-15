<template>
  <el-form-item
    v-for="field in fields"
    :key="field.key"
    :label="field.label"
    :prop="field.key"
    :rules="field.rules"
    :class="{ 'pa-page-filter-range': field.kind === 'datetimerange' }"
  >
    <slot :name="field.key" :field="field">
      <el-select
        v-if="field.kind === 'select'"
        v-model="values<string | number>()[field.key]"
        clearable
        :placeholder="field.placeholder"
      >
        <el-option
          v-for="item in field.options"
          :key="item.value"
          v-bind="item"
        />
      </el-select>
      <el-date-picker
        v-else-if="field.kind === 'datetimerange'"
        v-model="values<string[]>()[field.key]"
        type="datetimerange"
        value-format="YYYY-MM-DD HH:mm:ss"
        style="width: 100%"
      />
      <el-input
        v-else
        v-model="values<string>()[field.key]"
        :type="field.kind === 'textarea' || field.kind === 'number' || field.kind === 'password' ? field.kind : 'text'"
        :show-password="field.kind === 'password'"
        @keydown.enter="onEnter"
        clearable
        :placeholder="field.placeholder"
      />
    </slot>
  </el-form-item>
</template>

<script lang="ts">
  import type { FormItemRule } from 'element-plus';
  export interface CrudControl {
    key: string;
    label: string;
    placeholder?: string;
    kind?: 'text' | 'select' | 'datetimerange' | 'number' | 'textarea' | 'password';
    rules?: FormItemRule[];
    options?: readonly { label: string; value: string | number }[];
  }
</script>

<script setup lang="ts">
  const props = defineProps<{
    search?: () => void;
    model: object;
    fields: readonly CrudControl[];
  }>();
  function onEnter(event: Event | KeyboardEvent) {
    if (!props.search || ('isComposing' in event && event.isComposing)) return;
    event.preventDefault();
    props.search();
  }
  // Bind to the existing el-form model; filters may be replaced on reset.
  const values = <T,>() => props.model as Record<string, T>;
</script>
