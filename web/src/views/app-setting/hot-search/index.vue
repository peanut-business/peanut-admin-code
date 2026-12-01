<template>
  <PageContent class="pa-page-stack">
    <PageHeader>
      <h1>{{ $t('menu.appSetting.hotSearch') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('hotSearch.page.description') }}
      </p>
      <template #actions>
        <el-button
          v-if="canSave()"
          type="primary"
          :disabled="loading"
          :loading="submitLoading"
          @click="handleSubmit"
        >
          {{ $t('hotSearch.operation.save') }}
        </el-button>
      </template>
    </PageHeader>
    <el-card v-loading="loading" class="general-card">
      <el-form :model="form" label-position="top" style="max-width: 640px">
        <el-form-item :label="$t('hotSearch.field.status')">
          <el-switch
            v-model="form.status"
            :active-value="1"
            :inactive-value="0"
          />
          <span class="tip">{{ $t('hotSearch.field.status.tip') }}</span>
        </el-form-item>

        <el-form-item :label="$t('hotSearch.field.words')">
          <div style="width: 100%">
            <div
              v-for="(item, index) in form.data"
              :key="index"
              class="word-row"
            >
              <el-input
                v-model="item.name"
                :placeholder="$t('hotSearch.field.word.placeholder')"
                :aria-label="$t('hotSearch.field.word.placeholder')"
                clearable
              />
              <el-input-number
                v-model="item.sort"
                :min="0"
                :aria-label="$t('hotSearch.field.sort')"
                :placeholder="$t('hotSearch.field.sort')"
              />
              <el-button
                type="danger"
                link
                :icon="Delete"
                :aria-label="
                  $t('hotSearch.operation.removeWord', { index: index + 1 })
                "
                @click="removeRow(index)"
              />
            </div>
            <el-button plain size="small" :icon="Plus" @click="addRow">
              {{ $t('hotSearch.operation.addWord') }}
            </el-button>
          </div>
        </el-form-item>
      </el-form>
    </el-card>
  </PageContent>
</template>

<script lang="ts" setup>
  import { useRoute } from 'vue-router';
  import { hasMenuAction } from '@/hooks/permission';
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import { reactive, ref } from 'vue';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import { Delete, Plus } from '@element-plus/icons-vue';
  import useLoading from '@/hooks/loading';
  import {
    getHotSearchConfig,
    saveHotSearchConfig,
    type HotSearchConfig,
  } from '@/api/app';

  const route = useRoute();
  const canSave = () =>
    hasMenuAction('peanut.settings.hot-search.save', route.path, 'peanut.settings.manage');
  const { t } = useI18n();
  const { loading, setLoading } = useLoading(true);
  const submitLoading = ref(false);

  const form = reactive<HotSearchConfig>({
    status: 0,
    data: [],
  });

  const fetchData = async () => {
    setLoading(true);
    try {
      const { data } = await getHotSearchConfig();
      form.status = data.status;
      form.data = data.data ?? [];
    } finally {
      setLoading(false);
    }
  };
  fetchData();

  const addRow = () => {
    form.data.push({ name: '', sort: 0 });
  };
  const removeRow = (index: number) => {
    form.data.splice(index, 1);
  };

  const handleSubmit = async () => {
    if (!canSave()) return;
    submitLoading.value = true;
    try {
      const payload: HotSearchConfig = {
        status: form.status,
        data: form.data.filter((item) => item.name.trim() !== ''),
      };
      await saveHotSearchConfig(payload);
      ElMessage.success(t('hotSearch.tip.success'));
      await fetchData();
    } finally {
      submitLoading.value = false;
    }
  };
</script>

<script lang="ts">
  export default {
    name: 'AppSettingHotSearch',
  };
</script>

<style scoped lang="less">
  .tip {
    margin-left: 12px;
    color: var(--el-text-color-secondary);
    font-size: 12px;
  }

  .word-row {
    display: grid;
    grid-template-columns: minmax(0, 260px) minmax(104px, 140px) auto;
    justify-content: start;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;

    .el-input-number {
      width: 100%;
    }
  }
</style>
