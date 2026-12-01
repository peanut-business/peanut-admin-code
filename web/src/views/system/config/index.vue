<template>
  <PageContent class="pa-page-stack">
    <PageHeader>
      <h1>{{ $t('menu.appSetting.website') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('systemConfig.page.description') }}
      </p>
      <template #actions>
        <el-button
          v-if="canSave()"
          type="primary"
          :disabled="loading"
          :loading="submitLoading"
          @click="handleSubmit"
        >
          {{ $t('systemConfig.operation.save') }}
        </el-button>
      </template>
    </PageHeader>
    <el-card class="general-card">
      <div v-loading="loading" style="width: 100%">
        <el-form
          ref="formRef"
          :model="form"
          :rules="rules"
          label-position="top"
          style="max-width: 560px"
        >
          <fieldset class="pa-page-form-section">
            <legend>{{ $t('systemConfig.identity.title') }}</legend>
            <el-form-item
              v-for="field in fields"
              :key="field.key"
              :prop="field.key"
              :label="$t(`systemConfig.field.${field.key}`)"
            >
              <el-input
                v-model="form[field.key]"
                :type="field.multiline ? 'textarea' : 'text'"
                :rows="field.multiline ? 3 : undefined"
                :placeholder="$t('systemConfig.field.placeholder')"
              />
            </el-form-item>
          </fieldset>
          <fieldset class="pa-page-form-section">
            <legend>{{ $t('systemConfig.footer.title') }}</legend>
            <el-form-item :label="$t('systemConfig.footer.groupTitle')">
              <el-input v-model="form.sidebar_footer_title" :maxlength="60" />
            </el-form-item>
            <p class="pa-page-form-help">
              {{ $t('systemConfig.footer.permissionNote') }}
            </p>
            <el-form-item
              v-for="field in footerFlags"
              :key="field"
              :label="$t(`systemConfig.footer.${field}`)"
            >
              <el-switch
                v-model="form[field]"
                :aria-label="$t(`systemConfig.footer.${field}`)"
              />
            </el-form-item>
          </fieldset>
        </el-form>
      </div>
    </el-card>
  </PageContent>
</template>

<script lang="ts" setup>
  import { useRoute } from 'vue-router';
  import { hasMenuAction } from '@/hooks/permission';
  import { reactive, ref } from 'vue';
  import { useI18n } from 'vue-i18n';
  import { ElMessage } from 'element-plus';
  import type { FormInstance } from 'element-plus';
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import useLoading from '@/hooks/loading';
  import { useBrandStore } from '@/store';
  import {
    getWebsiteConfig,
    saveWebsiteConfig,
    type WebsiteConfig,
  } from '@/api/system/config';

  const route = useRoute();
  const canSave = () =>
    hasMenuAction('peanut.settings.website.save', route.path, 'peanut.settings.manage');
  const { t } = useI18n();
  const { loading, setLoading } = useLoading(true);
  const submitLoading = ref(false);
  const formRef = ref<FormInstance>();
  const brandStore = useBrandStore();

  const form = reactive<WebsiteConfig>({ ...brandStore.website });

  const fields: { key: keyof WebsiteConfig; multiline?: boolean }[] = [
    { key: 'name' },
    { key: 'web_logo' },
    { key: 'web_favicon' },
    { key: 'login_image' },
    { key: 'shop_name' },
    { key: 'shop_logo' },
    { key: 'pc_logo' },
    { key: 'pc_title' },
    { key: 'pc_ico' },
    { key: 'pc_desc', multiline: true },
    { key: 'pc_keywords', multiline: true },
    { key: 'h5_favicon' },
    { key: 'slogan', multiline: true },
    { key: 'copyright' },
    { key: 'official_url' },
    { key: 'github_url' },
  ];

  const footerFlags = [
    'sidebar_footer_enabled',
    'sidebar_footer_settings',
    'sidebar_footer_license',
    'sidebar_footer_about',
  ] as const;

  const rules = {
    name: [{ required: true, message: t('systemConfig.field.name.required') }],
    shop_name: [
      { required: true, message: t('systemConfig.field.shop_name.required') },
    ],
  };

  const fetchData = async () => {
    setLoading(true);
    try {
      const { data } = await getWebsiteConfig();
      Object.assign(form, data);
    } finally {
      setLoading(false);
    }
  };
  fetchData();

  const handleSubmit = async () => {
    if (!canSave()) return;
    const valid = await formRef.value?.validate().catch(() => false);
    if (!valid) return;
    submitLoading.value = true;
    try {
      const { data } = await saveWebsiteConfig({ ...form });
      brandStore.replace(data);
      ElMessage.success(t('systemConfig.tip.success'));
    } finally {
      submitLoading.value = false;
    }
  };
</script>

<script lang="ts">
  export default {
    name: 'SystemConfig',
  };
</script>
