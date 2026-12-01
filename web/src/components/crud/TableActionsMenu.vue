<template>
  <el-dropdown trigger="click" placement="bottom-end">
    <el-button>
      {{ label }}
      <el-icon class="el-icon--right"><ArrowDown /></el-icon>
    </el-button>
    <template #dropdown>
      <el-dropdown-menu><slot /></el-dropdown-menu>
    </template>
  </el-dropdown>
</template>

<script setup lang="ts">
  import { ArrowDown } from '@element-plus/icons-vue';

  defineProps<{ label: string }>();
</script>
