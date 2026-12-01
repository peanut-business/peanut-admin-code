<template>
  <main class="not-found pa-blank-layout pa-blank-layout--centered">
    <el-result icon="warning" :sub-title="$t('page.notFound.description')">
      <template #title>
        <h1>{{ $t('page.notFound.title') }}</h1>
      </template>
      <template #extra>
        <el-button type="primary" @click="back">
          {{ $t('page.notFound.back') }}
        </el-button>
      </template>
    </el-result>
  </main>
</template>

<script lang="ts" setup>
  import { useRouter } from 'vue-router';

  const router = useRouter();
  const back = () => router.push({ name: 'Workplace' });
</script>

<style scoped lang="less">
  .not-found {
    h1 {
      margin: 0;
      color: var(--el-text-color-primary);
      font-size: 24px;
      line-height: 32px;
    }
  }
</style>
