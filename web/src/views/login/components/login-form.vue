<template>
  <div class="login-form-wrapper">
    <h1 class="login-form-title">{{ $t('login.form.title') }}</h1>
    <div class="login-form-sub-title">{{ brandStore.website.slogan }}</div>
    <div v-if="errorMessage" class="login-form-error-msg" role="alert">{{
      errorMessage
    }}</div>
    <p v-if="!brandStore.loginEnabled" class="login-disabled-message">
      {{ $t('login.form.disabled') }}
    </p>
    <el-form
      v-else
      ref="loginForm"
      :model="userInfo"
      class="login-form"
      label-position="top"
      @submit.prevent="handleSubmit"
    >
      <el-form-item
        prop="username"
        :label="$t('login.form.userName.placeholder')"
        :rules="[
          { required: true, message: $t('login.form.userName.errMsg') },
          { type: 'email', message: $t('login.form.userName.formatErrMsg') },
        ]"
      >
        <el-input v-model="userInfo.username" autocomplete="username">
          <template #prefix>
            <el-icon><User /></el-icon>
          </template>
        </el-input>
      </el-form-item>
      <el-form-item
        v-if="tenantChoices.length > 0"
        prop="tenantId"
        :label="$t('login.form.tenant.label')"
      >
        <el-select
          v-model="userInfo.tenantId"
          :placeholder="$t('login.form.tenant.placeholder')"
          style="width: 100%"
        >
          <el-option
            v-for="tenant in tenantChoices"
            :key="tenant.tenant_id"
            :label="tenant.tenant_name"
            :value="tenant.tenant_id"
          />
        </el-select>
      </el-form-item>
      <el-form-item
        prop="password"
        :label="$t('login.form.password.placeholder')"
        :rules="[{ required: true, message: $t('login.form.password.errMsg') }]"
      >
        <el-input
          v-model="userInfo.password"
          autocomplete="current-password"
          type="password"
          clearable
          show-password
        >
          <template #prefix>
            <el-icon><Lock /></el-icon>
          </template>
        </el-input>
      </el-form-item>
      <div class="login-form-actions">
        <el-button
          class="login-form-button"
          type="primary"
          native-type="submit"
          :loading="loading"
        >
          {{ $t(entering ? 'login.form.entering' : 'login.form.login') }}
        </el-button>
      </div>
    </el-form>
  </div>
</template>

<script lang="ts" setup>
  import { ref, reactive, watch } from 'vue';
  import {
    isNavigationFailure,
    NavigationFailureType,
    useRouter,
  } from 'vue-router';
  import { ElMessage, type FormInstance } from 'element-plus';
  import { Lock, User } from '@element-plus/icons-vue';
  import { useI18n } from 'vue-i18n';
  import { useBrandStore, useUserStore } from '@/store';
  import useLoading from '@/hooks/loading';
  import type { LoginData } from '@/api/user';
  import type { TenantChoice } from '@peanut-admin/vue';
  import { loginDestination } from '@/router/login-destination';

  const router = useRouter();
  const { t } = useI18n();
  const errorMessage = ref('');
  const { loading, setLoading } = useLoading();
  const entering = ref(false);
  const userStore = useUserStore();
  const brandStore = useBrandStore();
  const loginForm = ref<FormInstance>();

  const userInfo = reactive({
    username: '',
    password: '',
    tenantId: undefined as number | undefined,
    challengeToken: undefined as string | undefined,
  });
  const tenantChoices = ref<TenantChoice[]>([]);

  watch(
    () => brandStore.demo,
    (demo) => {
      if (!demo.enabled) return;
      if (!userInfo.username) userInfo.username = demo.email;
      if (!userInfo.password) userInfo.password = demo.password;
    },
    { immediate: true, deep: true }
  );

  const handleSubmit = async () => {
    if (!brandStore.loginEnabled) return;
    if (loading.value) return;
    setLoading(true);
    try {
      const valid = await loginForm.value?.validate().catch(() => false);
      if (!valid) return;
      errorMessage.value = '';
      const outcome = await userStore.login({ ...userInfo } as LoginData);
      if (
        outcome &&
        typeof outcome === 'object' &&
        'state' in outcome &&
        outcome.state === 'tenant_selection_required'
      ) {
        tenantChoices.value = outcome.tenants;
        userInfo.challengeToken = outcome.challenge_token;
        userInfo.tenantId = tenantChoices.value[0]?.tenant_id;
        return;
      }
      entering.value = true;
      const failure = await router.replace(
        loginDestination(router, router.currentRoute.value.query.redirect)
      );
      if (!failure) {
        ElMessage.success(t('login.form.login.success'));
      } else if (
        isNavigationFailure(failure, NavigationFailureType.aborted) &&
        router.currentRoute.value.name === 'login'
      ) {
        errorMessage.value = t('login.form.enterFailed');
      }
    } catch (err) {
      errorMessage.value = (err as Error).message;
    } finally {
      entering.value = false;
      setLoading(false);
    }
  };
</script>

<style lang="less" scoped>
  .login-form {
    &-wrapper {
      width: 100%;
    }

    &-title {
      margin: 0 0 16px;
      color: var(--el-text-color-primary);
      font-weight: 600;
      font-size: 24px;
      line-height: 32px;
    }

    &-sub-title {
      display: none;
      margin-bottom: 16px;
      color: var(--el-text-color-secondary);
      font-size: 16px;
      line-height: 24px;
    }

    &-error-msg {
      margin-bottom: 12px;
      color: var(--el-color-danger);
      line-height: 28px;
    }

    &-disabled-message {
      color: var(--el-text-color-secondary);
      line-height: 24px;
    }

    &-actions {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    &-button {
      width: 100%;
      min-height: 40px;
      margin-left: 0;
    }
  }
  .login-form :deep(.el-input__wrapper) {
    min-height: 40px;
  }
  @media (max-width: 1024px) {
    .login-form-sub-title {
      display: block;
    }
  }

  @media (max-width: 480px) {
    .login-form-title {
      font-size: 20px;
      line-height: 28px;
    }
  }
</style>
