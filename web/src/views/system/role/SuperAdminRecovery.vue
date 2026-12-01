<template>
  <el-button @click="open">{{ $t('systemRole.recovery.title') }}</el-button>
  <el-dialog
    v-model="visible"
    :title="$t('systemRole.recovery.title')"
    width="min(540px, 100vw - 32px)"
    :before-close="beforeClose"
  >
    <el-form label-position="top" @submit.prevent="save">
      <el-form-item :label="$t('systemRole.recovery.member')">
        <el-select
          v-model="target"
          value-key="id"
          filterable
          remote
          :remote-method="searchMembers"
          :loading="loading"
          :disabled="saving"
          :placeholder="$t('systemRole.recovery.search')"
        >
          <el-option
            v-for="member in candidates"
            :key="member.id"
            :label="member.name + ' (#' + member.id + ')'"
            :value="member"
          />
        </el-select>
      </el-form-item>
      <el-form-item :label="$t('systemRole.recovery.reason')">
        <el-input
          v-model="reason"
          type="textarea"
          maxlength="500"
          :disabled="saving"
        />
      </el-form-item>
    </el-form>
    <el-alert
      v-if="lookupFailed"
      :title="$t('page.listError')"
      type="error"
      :closable="false"
    >
      <el-button text @click="searchMembers(query)">{{
        $t('page.retry')
      }}</el-button>
    </el-alert>
    <template #footer>
      <el-button :disabled="saving" @click="visible = false">{{
        $t('systemRole.recovery.cancel')
      }}</el-button>
      <el-button
        type="primary"
        :loading="saving"
        :disabled="!target || !reason.trim()"
        @click="save"
      >
        {{ $t('systemRole.recovery.confirm') }}
      </el-button>
    </template>
  </el-dialog>
</template>

<script setup lang="ts">
  import axios from 'axios';
  import { ElMessage } from 'element-plus';
  import { onBeforeUnmount, ref } from 'vue';
  import { useI18n } from 'vue-i18n';
  import type { paths } from '@/generated/openapi';

  type CandidateResponse =
    paths['/adminapi/v1/auth/admin/super-admin-recovery-candidates']['get']['responses'][200]['content']['application/json']['data'];
  type RecoveryInput =
    paths['/adminapi/v1/auth/admin/recover-super-admin']['post']['requestBody']['content']['application/json'];
  type Candidate = CandidateResponse['items'][number];

  const { t } = useI18n();
  const visible = ref(false);
  const loading = ref(false);
  const saving = ref(false);
  const lookupFailed = ref(false);
  const target = ref<Candidate>();
  const candidates = ref<Candidate[]>([]);
  const reason = ref('');
  const query = ref('');
  let request = 0;

  onBeforeUnmount(() => {
    request += 1;
  });

  async function searchMembers(search: string) {
    query.value = search;
    request += 1;
    const current = request;
    loading.value = true;
    lookupFailed.value = false;
    try {
      const { data } = await axios.get<CandidateResponse>(
        '/adminapi/v1/auth/admin/super-admin-recovery-candidates',
        {
          params: { search, page_size: 25 },
        }
      );
      if (current === request) candidates.value = data.items;
    } catch {
      if (current === request) {
        candidates.value = [];
        lookupFailed.value = true;
      }
    } finally {
      if (current === request) loading.value = false;
    }
  }

  async function open() {
    target.value = undefined;
    candidates.value = [];
    reason.value = '';
    visible.value = true;
    await searchMembers('');
  }

  function beforeClose(done: () => void) {
    if (!saving.value) done();
  }

  async function save() {
    const member = target.value;
    const changeReason = reason.value.trim();
    if (saving.value || !member || !changeReason) return;
    saving.value = true;
    try {
      const data: RecoveryInput = {
        id: member.id,
        expected_revision: member.revision,
        change_reason: changeReason,
      };
      await axios.post('/adminapi/v1/auth/admin/recover-super-admin', data);
      ElMessage.success(t('systemRole.recovery.saved'));
      visible.value = false;
    } catch {
      target.value = undefined;
      await searchMembers(query.value);
    } finally {
      saving.value = false;
    }
  }
</script>
