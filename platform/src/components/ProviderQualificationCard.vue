<template>
  <el-card v-loading="loading">
    <template #header><h2 class="ops-card-heading">外部服务配置与资格</h2></template>
    <div class="pa-page-stack">
    <el-alert
      title="这里显示当前配置与已有验证结果。刷新只读取记录，不会连接外部平台、发送消息或发起资金动作。"
      type="info"
      :closable="false"
    />
    <p v-if="snapshot" class="pa-page-results-toolbar"
      >表格可左右滚动；键盘可聚焦表格后使用方向键查看全部列。</p
    >
    <el-table class="pa-page-table"
      v-if="snapshot"
      :data="snapshot.providers"
      empty-text="暂无 Provider"
      scrollbar-tabindex="0"
      aria-label="服务提供者资格表；可水平滚动查看全部列"
    >
      <el-table-column prop="provider_key" label="Provider" min-width="210" show-overflow-tooltip />
      <el-table-column prop="category" label="类别" width="124" />
      <el-table-column label="范围" min-width="180" show-overflow-tooltip>
        <template #default="{ row }">
          {{ row.scope.type }} · {{ row.scope.key.slice(0, 18) }}…
        </template>
      </el-table-column>
      <el-table-column label="配置" width="80">
        <template #default="{ row }">{{
          row.status_code === 'NOT_IMPLEMENTED'
            ? '—'
            : row.configured
            ? '是'
            : '否'
        }}</template>
      </el-table-column>
      <el-table-column label="连通" min-width="110">
        <template #default="{ row }">{{
          verificationLabel(row.connected, row.status_code)
        }}</template>
      </el-table-column>
      <el-table-column label="回调" min-width="110">
        <template #default="{ row }">{{
          verificationLabel(row.callback_verified, row.status_code)
        }}</template>
      </el-table-column>
      <el-table-column label="生产资格" min-width="120">
        <template #default="{ row }">
          <el-tag :type="row.qualified ? 'success' : 'warning'">
            {{
              row.qualified ? '有效' : verificationLabel(false, row.status_code)
            }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="status_code" label="资格说明" min-width="230">
        <template #default="{ row }">{{
          reasonLabel(row.status_code)
        }}</template>
      </el-table-column>
      <el-table-column label="凭据轮换" min-width="170">
        <template #default="{ row }">{{
          row.credential_rotated_at || '未记录'
        }}</template>
      </el-table-column>
      <el-table-column label="最近失败" min-width="220">
        <template #default="{ row }">
          {{
            row.recent_failure
              ? `${row.recent_failure.code} · ${row.recent_failure.observed_at}`
              : '—'
          }}
        </template>
      </el-table-column>
      <el-table-column label="证据有效期" min-width="170">
        <template #default="{ row }">{{
          row.expires_at || '无有效证据'
        }}</template>
      </el-table-column>
      <template #empty><el-empty :image-size="64" description="暂无 Provider" /></template>
    </el-table>
    <el-pagination
      v-if="snapshot"
      :current-page="snapshot.page"
      :page-size="snapshot.page_size"
      :total="snapshot.total"
      layout="prev, pager, next, total"
      @current-change="emit('pageChange', $event)"
    />
    <el-empty v-else description="Provider 资格投影尚未加载" />
  </div>
  </el-card>
</template>

<script setup lang="ts">
  import type { ProviderQualificationSnapshot } from '../api/platform';

  const verificationLabel = (passed: boolean, code: string): string => {
    if (passed) return '已验证';
    return code === 'NOT_IMPLEMENTED' ? '未接入核验' : '未验证';
  };

  const reasonLabel = (code: string): string =>
    ((
      {
        NOT_IMPLEMENTED: '尚未接入资格核验',
        CONFIGURATION_REQUIRED: '尚未配置',
        PROVIDER_RECENT_FAILURE: '近期存在失败证据',
        PROVIDER_EVIDENCE_STALE: '证据已过期',
        CONNECTIVITY_EVIDENCE_REQUIRED: '缺少连通验证证据',
        CALLBACK_EVIDENCE_REQUIRED: '需要回调验证证据',
        PRODUCTION_QUALIFICATION_REQUIRED: '尚未完成生产资格验证',
        PROVIDER_PRODUCTION_QUALIFIED: '生产资格有效',
      } as Record<string, string>
    )[code] || code);

  const emit = defineEmits<{ (event: 'pageChange', page: number): void }>();
  defineProps<{
    loading: boolean;
    snapshot: ProviderQualificationSnapshot | null;
  }>();
</script>

<style scoped>
  .ops-card-heading { margin: 0; font-size: var(--el-font-size-medium); }
</style>
