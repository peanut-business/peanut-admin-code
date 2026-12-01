<template>
  <PageContent class="pa-page-stack">
    <PageHeader>
      <h1>{{ $t('menu.appSetting.user') }}</h1>
      <p class="pa-page-header__description">
        {{ $t('appUserSettings.description') }}
      </p>
      <template #actions>
        <el-button
          v-if="canSave(activeTab === 'profile' ? 'save-user' : 'save-login')"
          type="primary"
          :disabled="loading"
          :loading="activeTab === 'profile' ? savingUser : savingLogin"
          @click="activeTab === 'profile' ? submitUser() : submitLogin()"
        >
          {{
            $t(
              activeTab === 'profile'
                ? 'appUserSettings.saveProfile'
                : 'appUserSettings.saveLogin'
            )
          }}
        </el-button>
      </template>
    </PageHeader>
    <el-tabs v-loading="loading" v-model="activeTab" class="pa-page-tabs">
      <el-tab-pane name="profile" :label="$t('appUserSettings.profile')">
        <el-form :model="user" label-position="top" class="form-width">
          <el-form-item label="默认头像">
            <FilePicker
              :type="10"
              :limit="1"
              button-text="选择头像"
              @select="
                (urls, files) =>
                  (user.default_avatar = images.select(
                    urls,
                    files,
                    user.default_avatar
                  ))
              "
            />
            <img
              v-if="images.preview(user.default_avatar)"
              :src="images.preview(user.default_avatar)"
              class="avatar"
              alt="默认头像"
            />
          </el-form-item>
        </el-form>
      </el-tab-pane>
      <el-tab-pane name="login" :label="$t('appUserSettings.login')">
        <el-form :model="login" label-position="top" class="form-width">
          <el-form-item label="登录方式">
            <el-checkbox-group v-model="login.login_way">
              <el-checkbox :value="1">账号密码</el-checkbox>
              <el-checkbox :value="2">手机验证码</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item label="登录协议">
            <el-switch
              v-model="login.login_agreement"
              :active-value="1"
              :inactive-value="0"
            />
          </el-form-item>
          <el-form-item label="第三方登录总开关">
            <el-switch
              v-model="login.third_auth"
              :active-value="1"
              :inactive-value="0"
            />
          </el-form-item>
          <el-form-item label="微信登录">
            <el-switch
              v-model="login.wechat_auth"
              :active-value="1"
              :inactive-value="0"
            />
          </el-form-item>
          <el-form-item label="微信首次登录强制绑定手机">
            <el-switch
              v-model="login.coerce_mobile"
              :active-value="1"
              :inactive-value="0"
            />
          </el-form-item>
        </el-form>
      </el-tab-pane>
    </el-tabs>
  </PageContent>
</template>

<script setup lang="ts">
  import { useRoute } from 'vue-router';
  import { hasMenuAction } from '@/hooks/permission';
  import { PageContent, PageHeader } from '@peanut-admin/ui-vue';
  import { reactive, ref } from 'vue';
  import { ElMessage } from 'element-plus';
  import FilePicker from '@/components/file-picker/index.vue';
  import usePublicImageReferences from '@/hooks/public-image-references';
  import useLoading from '@/hooks/loading';
  import {
    getLoginSetting,
    getUserSetting,
    saveLoginSetting,
    saveUserSetting,
    type LoginSetting,
    type UserSetting,
  } from '@/api/system-settings';

  const route = useRoute();
  const canSave = (action: 'save-user' | 'save-login') =>
    hasMenuAction(`peanut.settings.user.${action}`, route.path, 'peanut.settings.manage');
  const { loading, setLoading } = useLoading(true);
  const activeTab = ref('profile');
  const savingUser = ref(false);
  const savingLogin = ref(false);
  const user = reactive<UserSetting>({ default_avatar: '' });
  const images = usePublicImageReferences();
  const login = reactive<LoginSetting>({
    login_way: [1, 2],
    coerce_mobile: 0,
    login_agreement: 0,
    third_auth: 0,
    wechat_auth: 0,
  });

  async function load() {
    setLoading(true);
    try {
      const [userResult, loginResult] = await Promise.all([
        getUserSetting(),
        getLoginSetting(),
      ]);
      Object.assign(user, userResult.data);
      images.replace({
        [user.default_avatar]: userResult.data.default_avatar_url || '',
      });
      Object.assign(login, loginResult.data);
    } finally {
      setLoading(false);
    }
  }
  load();

  async function submitUser() {
    if (!canSave('save-user')) return;
    savingUser.value = true;
    try {
      await saveUserSetting({ ...user });
      ElMessage.success('用户配置已保存');
    } finally {
      savingUser.value = false;
    }
  }

  async function submitLogin() {
    if (!canSave('save-login')) return;
    savingLogin.value = true;
    try {
      await saveLoginSetting({ ...login });
      ElMessage.success('登录配置已保存');
    } finally {
      savingLogin.value = false;
    }
  }
</script>

<style scoped lang="less">
  .form-width {
    max-width: 620px;
  }

  .avatar {
    width: 72px;
    height: 72px;
    margin-left: 12px;
    border-radius: 50%;
    object-fit: cover;
  }
</style>
