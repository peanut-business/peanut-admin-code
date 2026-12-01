<template>
  <PageContent class="pa-page-stack">
    <PageHeader>
      <h1>{{ frame?.meta?.title || $t('menu.frame.title') }}</h1>
    </PageHeader>
    <iframe
      v-if="frame"
      class="menu-frame"
      :key="frame.name"
      :src="frame.meta?.menuTarget?.url"
      :title="String(frame.meta?.title || $t('menu.frame.title'))"
      sandbox="allow-scripts"
      referrerpolicy="no-referrer"
    ></iframe>
    <ElAlert
      v-else
      :title="$t('menu.frame.unavailable')"
      type="error"
      :closable="false"
    />
  </PageContent>
</template>

<script setup lang="ts">
  import { computed } from 'vue';
  import { useRoute } from 'vue-router';
  import { ElAlert } from 'element-plus';
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import usePermission from '@/hooks/permission';

  const route = useRoute();
  const { authorizedMenuFrame } = usePermission();
  const frame = computed(() => authorizedMenuFrame(route.params.menuKey));
</script>

<style scoped>
  .menu-frame {
    display: block;
    width: 100%;
    height: 72vh;
    min-height: 20rem;
    border: 0;
  }
</style>
