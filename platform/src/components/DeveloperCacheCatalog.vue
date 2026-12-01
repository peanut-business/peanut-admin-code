<template>
  <section v-loading="loading" class="platform-list-panel">
    <PageToolbar label="缓存目录筛选" class="pa-page-query">
      <el-input
        v-model="search"
        placeholder="搜索名称、键模板、模块或依赖"
        aria-label="搜索缓存目录"
        clearable
        class="cache-catalog-search"
      />
    </PageToolbar>
    <el-alert v-if="error" :title="error" type="error" :closable="false" show-icon />
    <div class="pa-page-results-toolbar">
      <span v-if="catalog">默认缓存存储 {{ catalog.default_store }} · {{ rows.length }} 项</span>
      <div class="pa-page-results-actions pa-page-results-actions--right">
        <el-button :loading="loading" @click="load">刷新目录</el-button>
      </div>
    </div>
    <el-table
      v-if="catalog"
      :data="rows"
      row-key="key_template"
      class="pa-page-table"
      empty-text="没有符合条件的缓存定义"
    >
      <el-table-column prop="name" label="缓存用途" min-width="165" />
      <el-table-column label="键模板" min-width="260">
        <template #default="{ row }"><code class="cache-catalog-key">{{ row.key_template }}</code></template>
      </el-table-column>
      <el-table-column prop="owner" label="所属模块" min-width="145" show-overflow-tooltip />
      <el-table-column prop="scope" label="作用域" min-width="130" />
      <el-table-column prop="storage" label="存储" min-width="110" />
      <el-table-column prop="ttl" label="有效期" min-width="115" />
      <el-table-column prop="dependencies" label="依赖" min-width="210" />
      <el-table-column prop="invalidation" label="失效与重建条件" min-width="250" />
      <el-table-column prop="read_entry" label="代码入口" min-width="190" show-overflow-tooltip />
    </el-table>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, ref } from 'vue';
  import { PageToolbar } from '@peanut-admin/ui-vue';
  import { useAsyncAction } from '@peanut-admin/vue';
  import { api } from '../api/platform';

  const search = ref('');
  const catalog = ref<Awaited<ReturnType<typeof api.developerCacheCatalog>>>();
  const { loading, error, run } = useAsyncAction((cause) =>
    cause instanceof Error ? cause.message : '读取缓存目录失败'
  );
  const rows = computed(() => {
    const keyword = search.value.trim().toLowerCase();
    return catalog.value?.items.filter((item) =>
      [item.name, item.key_template, item.owner, item.dependencies, item.read_entry]
        .some((value) => value.toLowerCase().includes(keyword))
    ) ?? [];
  });
  async function load() {
    const result = await run(({ signal }) => api.developerCacheCatalog(signal));
    if (result.status === 'completed') catalog.value = result.data;
  }
  onMounted(load);
</script>

<style scoped>
  .cache-catalog-search { width: min(360px, 100%); }
  .cache-catalog-key { overflow-wrap: anywhere; }
</style>
