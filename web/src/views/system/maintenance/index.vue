<template>
  <PageContent class="pa-page-stack">
    <PageHeader>
      <h1>{{ $t('menu.system.maintenance') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('systemMaintenance.page.description') }}
      </p>
      <template #actions>
        <el-popconfirm
          v-if="activeTab === 'cache' && canClearCache"
          :title="$t('systemMaintenance.cache.confirm')"
          @confirm="handleClearCache"
        >
          <template #reference
            ><el-button
              type="primary"
              plain
              :disabled="loading"
              :loading="clearing"
            >
              <template #icon><Delete /></template>
              {{ $t('systemMaintenance.cache.clear') }}
            </el-button></template
          >
        </el-popconfirm>
      </template>
    </PageHeader>
    <el-tabs v-loading="loading" v-model="activeTab" class="pa-page-tabs">
      <el-tab-pane name="server" :label="$t('systemMaintenance.server.title')">
        <el-descriptions :column="1" bordered>
          <el-descriptions-item
            v-for="item in info.server"
            :key="item.param"
            :label="item.param"
          >
            {{ item.value }}
          </el-descriptions-item>
        </el-descriptions>
      </el-tab-pane>
      <el-tab-pane
        name="environment"
        :label="$t('systemMaintenance.env.title')"
      >
        <el-table
          class="pa-page-table"
          :data="info.env"
          border
          row-key="option"
        >
          <el-table-column
            :label="$t('systemMaintenance.env.option')"
            prop="option"
          />
          <el-table-column
            :label="$t('systemMaintenance.env.require')"
            prop="require"
          />
          <el-table-column :label="$t('systemMaintenance.env.status')">
            <template #default="{ row: record }">
              <el-tag :type="record.status ? 'success' : 'danger'">
                {{
                  record.status
                    ? $t('systemMaintenance.status.ok')
                    : $t('systemMaintenance.status.fail')
                }}
              </el-tag>
            </template>
          </el-table-column>
          <template #empty><el-empty :image-size="64" /></template>
        </el-table>
      </el-tab-pane>
      <el-tab-pane
        name="permissions"
        :label="$t('systemMaintenance.auth.title')"
      >
        <el-table class="pa-page-table" :data="info.auth" border row-key="dir">
          <el-table-column
            :label="$t('systemMaintenance.auth.dir')"
            prop="dir"
          />
          <el-table-column
            :label="$t('systemMaintenance.auth.require')"
            prop="require"
          />
          <el-table-column :label="$t('systemMaintenance.env.status')">
            <template #default="{ row: record }">
              <el-tag :type="record.status ? 'success' : 'danger'">
                {{
                  record.status
                    ? $t('systemMaintenance.status.writable')
                    : $t('systemMaintenance.status.readonly')
                }}
              </el-tag>
            </template>
          </el-table-column>
          <template #empty><el-empty :image-size="64" /></template>
        </el-table>
      </el-tab-pane>
      <el-tab-pane name="cache" :label="$t('systemMaintenance.cache.title')">
        <el-text type="info">
          {{ $t('systemMaintenance.cache.desc') }}
        </el-text>
      </el-tab-pane>
    </el-tabs>
  </PageContent>
</template>

<script lang="ts" setup>
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import { computed, reactive, ref } from 'vue';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import { Delete } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import { canClearSystemCache } from '@/hooks/permission';
  import {
    getSystemInfo,
    clearSystemCache,
    type SystemInfo,
  } from '@/api/system/system';

  const { t } = useI18n();
  const { loading, setLoading } = useLoading(true);
  const activeTab = ref('server');
  const clearing = ref(false);

  const info = reactive<SystemInfo>({
    server: [],
    env: [],
    auth: [],
  });

  const fetchData = async () => {
    setLoading(true);
    try {
      const { data } = await getSystemInfo();
      info.server = data.server;
      info.env = data.env;
      info.auth = data.auth;
    } finally {
      setLoading(false);
    }
  };
  fetchData();

  const canClearCache = computed(canClearSystemCache);

  const handleClearCache = async () => {
    if (!canClearCache.value) return;
    clearing.value = true;
    try {
      await clearSystemCache();
      ElMessage.success(t('systemMaintenance.cache.success'));
    } finally {
      clearing.value = false;
    }
  };
</script>

<script lang="ts">
  export default {
    name: 'SystemMaintenance',
  };
</script>
