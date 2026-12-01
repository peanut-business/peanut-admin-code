<template>
  <nav class="container-breadcrumb" :aria-label="$t('page.breadcrumb')">
    <ol class="breadcrumb-path">
      <li :aria-current="items.length ? undefined : 'page'">
        <router-link :to="{ name: DEFAULT_ROUTE_NAME }" class="breadcrumb-home">
          <el-icon aria-hidden="true"><House /></el-icon>
          {{ $t('page.home') }}
        </router-link>
      </li>
      <li
        v-for="(item, index) in items"
        :key="typeof item === 'string' ? item : item.path"
        :aria-current="index === items.length - 1 ? 'page' : undefined"
      >
        <span class="breadcrumb-separator" aria-hidden="true">/</span>
        <span class="breadcrumb-label">
          {{ typeof item === 'string' ? $t(item) : item.label }}
        </span>
      </li>
    </ol>
  </nav>
</template>

<script lang="ts" setup>
  import { House } from '@element-plus/icons-vue';
  import { DEFAULT_ROUTE_NAME } from '@/router/constants';

  withDefaults(
    defineProps<{
      items?: readonly (string | { path: string; label: string })[];
    }>(),
    { items: () => [] }
  );
</script>

<style scoped lang="less">
  .container-breadcrumb {
    min-width: 0;
    color: var(--el-text-color-secondary);
  }
  .breadcrumb-path {
    display: flex;
    align-items: center;
    margin: 0;
    padding: 0;
    list-style: none;
  }
  .breadcrumb-path > li {
    display: flex;
    min-width: 0;
    align-items: center;
    white-space: nowrap;
  }
  .breadcrumb-path > li:first-child {
    flex-shrink: 0;
  }
  .breadcrumb-path > [aria-current='page'] {
    color: var(--el-text-color-primary);
  }
  .breadcrumb-label {
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .breadcrumb-separator {
    margin-inline: 8px;
    color: var(--el-text-color-placeholder);
  }
  .breadcrumb-home {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: inherit;
    text-decoration: none;
  }
  .breadcrumb-home:hover,
  .breadcrumb-home:focus-visible {
    color: var(--el-color-primary);
  }
</style>
