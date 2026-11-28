<template>
  <nav class="platform-breadcrumb" aria-label="面包屑">
    <ol>
      <li :aria-current="atHome ? 'page' : undefined">
        <a href="#/overview" class="platform-breadcrumb-home">
          <el-icon aria-hidden="true"><House /></el-icon>
          首页
        </a>
      </li>
      <li v-if="group" class="platform-breadcrumb-group">
        <span class="platform-breadcrumb-separator" aria-hidden="true">/</span>
        {{ group }}
      </li>
      <li v-if="!atHome" aria-current="page">
        <span class="platform-breadcrumb-separator" aria-hidden="true">/</span>
        <span class="platform-breadcrumb-title">{{ title }}</span>
      </li>
    </ol>
  </nav>
</template>

<script setup lang="ts">
  import { House } from '@element-plus/icons-vue';

  defineProps<{ atHome: boolean; title: string; group?: string }>();
</script>
