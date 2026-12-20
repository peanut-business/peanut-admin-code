<template>
  <el-config-provider :locale="zhCn">
  <section v-if="invitationToken" class="pa-blank-layout pa-blank-layout--centered login-shell">
    <el-card class="login-card pa-auth-card" v-loading="loading">
      <p class="brand">PEANUT ADMIN</p>
      <h1>接受租户所有者邀请</h1>
      <template v-if="invitation">
        <p class="muted"
          >{{ invitation.tenant_name }} · {{ invitation.display_name }}（{{
            invitation.email_hint
          }}）</p
        >
        <el-alert
          :title="`邀请有效期至 ${invitation.expires_at}`"
          type="info"
          :closable="false"
        />
        <el-alert
          v-if="error"
          :title="error"
          type="error"
          :closable="false"
          show-icon
        />
        <el-form
          v-if="invitation.requires_password"
          label-position="top"
          @submit.prevent="acceptInvitation"
        >
          <el-form-item label="设置账户密码"
            ><el-input
              v-model="acceptPassword"
              :placeholder="passwordHint"
              type="password"
              show-password
              autocomplete="new-password"
          /></el-form-item>
          <el-button
            native-type="submit"
            type="primary"
            :loading="loading"
            class="wide"
            >接受邀请</el-button
          >
        </el-form>
        <el-button
          v-else
          type="primary"
          :loading="loading"
          class="wide"
          @click="acceptInvitation"
          >接受邀请</el-button
        >
        <el-button class="wide" :disabled="loading" @click="goToTenantLogin"
          >取消并前往租户管理端登录</el-button
        >
      </template>
      <el-result
        v-else-if="error"
        icon="error"
        title="邀请不可用"
        :sub-title="error"
        ><template #extra
          ><el-button @click="goToTenantLogin"
            >前往租户管理端登录</el-button
          ></template
        ></el-result
      >
      <p v-else role="status">正在核对邀请…</p>
    </el-card>
  </section>
  <section v-else-if="!authenticated" class="pa-blank-layout pa-blank-layout--centered login-shell"
    ><el-card class="login-card pa-auth-card"
      ><p class="brand">PEANUT ADMIN</p><h1>实例平台管理</h1
      ><p class="muted"
        >实例平台操作员使用独立平台会话；平台身份不授予租户业务权限。</p
      ><el-form label-position="top" @submit.prevent="login"
        ><el-form-item label="平台操作员邮箱"
          ><el-input
            v-model="credentials.email"
            autocomplete="username" /></el-form-item
        ><el-form-item label="密码"
          ><el-input
            v-model="credentials.password"
            type="password"
            show-password
            autocomplete="current-password" /></el-form-item
        ><el-alert
          v-if="error"
          :title="error"
          type="error"
          :closable="false"
          show-icon
        /><el-button
          native-type="submit"
          type="primary"
          :loading="loading"
          class="wide"
          >登录实例平台</el-button
        ></el-form
      ></el-card
    ></section
  >
  <component
    v-else
    :is="platformShell"
    class="app-shell platform-preset"
    :theme="platformTheme"
    :layout="platformPresentation.layout"
    :navigation-mode="platformPresentation.navigationMode"
  >
    <template #header>
      <el-header class="platform-header">
        <span class="platform-brand">{{ platformPresentation.brand }}</span>
        <el-button
          class="navigation-toggle"
          text
          :aria-label="navigationOpen ? '关闭导航菜单' : '打开导航菜单'"
          :aria-expanded="navigationOpen"
          aria-controls="platform-navigation-menu"
          @click="toggleNavigation"
          >菜单</el-button
        ><PlatformBreadcrumb
          :at-home="view === 'overview'"
          :title="title"
          :group="visibleNavigationGroups.find(group => group.items.some(item => item === view))?.title"
        />
        <div class="platform-header-actions">
          <span v-if="platformAccountLabel" class="platform-header-account" :title="platformAccountLabel">
            {{ platformAccountLabel }}
          </span>
          <el-popover
            v-if="hasPresentationChoices"
            trigger="click"
            width="260"
            :teleported="false"
          >
            <template #reference><el-button text>展示设置</el-button></template>
            <el-form label-position="top">
              <el-form-item
                v-if="platformUserOptions.presets.length > 1"
                label="展示预设"
              >
                <el-select
                  :model-value="platformPresentation.preset"
                  @change="selectPlatformPreset"
                >
                  <el-option
                    v-for="value in platformUserOptions.presets"
                    :key="value"
                    :value="value"
                    :label="value === 'admin' ? '默认管理台' : '工作台'"
                  />
                </el-select>
              </el-form-item>
              <el-form-item
                v-if="platformUserOptions.layouts.length > 1"
                label="布局"
              >
                <el-select v-model="platformPresentation.layout"
                  ><el-option
                    v-for="value in platformUserOptions.layouts"
                    :key="value"
                    :value="value"
                    :label="value === 'admin' ? '管理台' : '工作台'"
                /></el-select>
              </el-form-item>
              <el-form-item
                v-if="platformUserOptions.navigationModes.length > 1"
                label="导航方式"
              >
                <el-select v-model="platformPresentation.navigationMode"
                  ><el-option
                    v-for="value in platformUserOptions.navigationModes"
                    :key="value"
                    :value="value"
                    :label="
                      { tree: '树形', grouped: '分组平铺', top: '顶部' }[value]
                    "
                /></el-select>
              </el-form-item>
              <el-form-item
                v-if="platformUserOptions.densities.length > 1"
                label="界面密度"
              >
                <el-select v-model="platformPresentation.theme.density"
                  ><el-option
                    v-for="value in platformUserOptions.densities"
                    :key="value"
                    :value="value"
                    :label="value === 'compact' ? '紧凑' : '舒适'"
                /></el-select>
              </el-form-item>
              <el-form-item
                v-if="platformUserOptions.modes.length > 1"
                label="主题模式"
              >
                <el-select v-model="platformPresentation.theme.mode"
                  ><el-option
                    v-for="value in platformUserOptions.modes"
                    :key="value"
                    :value="value"
                    :label="value === 'dark' ? '暗色' : '亮色'"
                /></el-select>
              </el-form-item>
            </el-form> </el-popover
          ><el-button text :loading="loading" @click="refreshView"
            >刷新</el-button
          ><el-button
            v-if="canApi(...platformRefreshCache.endpoints[0])"
            text
            :loading="refreshingCache"
            @click="refreshCache"
          >更新缓存</el-button
          ><el-button text @click="logout">退出登录</el-button></div
        ></el-header>
    </template>
    <template #sidebar>
      <el-aside
        class="platform-navigation"
        :class="{ 'navigation-open': navigationOpen }"
        @keydown.esc.capture="closeNavigation"
        >
        <el-menu
          ref="platformMenu"
          :key="
            platformPresentation.navigationMode === 'top' && !narrowNavigation
              ? 'horizontal'
              : platformPresentation.navigationMode
          "
          id="platform-navigation-menu"
          :mode="
            platformPresentation.navigationMode === 'top' && !narrowNavigation
              ? 'horizontal'
              : 'vertical'
          "
          :default-active="view"
          @select="selectNavigation"
          >
          <el-menu-item index="overview" class="platform-nav-root">
            <el-icon><Odometer /></el-icon><span>概览</span>
          </el-menu-item>
          <component
            v-for="group in visibleNavigationGroups"
            :key="group.key"
            :is="navigationGroup"
            :index="group.key"
          >
            <template #title>
              <el-icon v-if="platformPresentation.navigationMode !== 'grouped'">
                <component :is="group.icon" />
              </el-icon>
              <span>{{ group.title }}</span>
            </template>
            <el-menu-item
              v-for="item in group.items"
              :key="item"
              :index="item"
              class="platform-nav-child"
              :title="navigationLabel(item)"
            >
              <el-icon><component :is="navigationIcon(item) ?? group.icon" /></el-icon>
              <span>{{ navigationLabel(item) }}</span>
            </el-menu-item>
          </component>
        </el-menu>
      </el-aside>
    </template>
    <el-container>
      <el-main
        :key="accessRevision"
        ref="mainContent"
        class="p-page"
        tabindex="0"
        :aria-label="title"
      >
        <PageContent class="pa-page-stack platform-page">
        <PageHeader v-if="navigationChecking || navigationError || (!opsSections[view] && !panelHeaderViews.has(view))">
          <h1>{{ title }}</h1>
          <p v-if="pageDescriptions[view]" class="pa-page-header__description">{{ pageDescriptions[view] }}</p>
          <template v-if="!navigationChecking && !navigationError" #actions>
            <el-button
              v-if="view === platformTenantsPage.view && can(platformTenantCreate.key)"
              type="primary"
              @click="openProvisionDialog"
            >{{ platformTenantCreate.label }}</el-button>
            <el-button
              v-if="view === platformTenantEntryBindingsPage.view && canApi(...platformTenantEntryBindingActions.enable.endpoints[0])"
              type="primary"
              :disabled="loading || !bindingTenant"
              @click="openBindingDialog"
            >{{ platformTenantEntryBindingActions.enable.label }}</el-button>
            <el-button
              v-if="view === platformOperatorsPage.view && can(platformOperatorCreate.key)"
              type="primary"
              @click="operatorDialog = true"
            >{{ platformOperatorCreate.label }}</el-button>
            <template v-if="view === platformRolesPage.view">
              <el-button
                v-if="canPreviewRoleAuthorization()"
                :disabled="loading"
                @click="roleAuthorizationPreviewOpen = true"
              >只读候选预览</el-button>
              <el-button
                v-if="can(platformRoleCreate.key)"
                type="primary"
                @click="roleDialog = true"
              >{{ platformRoleCreate.label }}</el-button>
            </template>
            <el-button
              v-if="view === platformStoragePages.accounts.view && canApi(...platformStorageAccountCreate.endpoints[0])"
              type="primary"
              @click="createStorageAccount"
            >{{ platformStorageAccountCreate.label }}</el-button>
            <el-button
              v-if="view === platformStoragePages.spaces.view && canCreateStorageSpace()"
              type="primary"
              :loading="storageOptionsLoading"
              @click="createStorageSpace"
            >新增存储空间</el-button>
          </template>
        </PageHeader>
        <el-alert
          v-if="!navigationChecking && !navigationError && error && view !== platformAuditPage.view"
          :title="error"
          type="error"
          show-icon
          @close="error = ''"
        />
        <el-skeleton v-if="navigationChecking" :rows="4" animated aria-label="正在确认页面访问权限" />
        <el-alert v-else-if="navigationError" :title="navigationError" type="error" :closable="false" show-icon>
          <el-button link type="primary" @click="selectView(view)">重试打开页面</el-button>
        </el-alert>
        <template v-else-if="view === 'overview'">
          <div class="metric-grid">
            <el-card v-if="canApi(...platformTenantsPage.endpoints[0])"
              ><span>租户总数</span><strong>{{ overviewTenantTotal ?? (loading ? '…' : '未取得') }}</strong></el-card
            >
            <el-card v-if="canApi(...platformOperatorsPage.endpoints[0])"
              ><span>{{ platformOperatorsPage.label }}</span
              ><strong>{{ overviewOperatorTotal ?? (loading ? '…' : '未取得') }}</strong></el-card
            >
            <el-card
              ><span>可访问功能</span
              ><strong>{{
                visibleNavigationGroups.reduce(
                  (total, group) => total + group.items.length,
                  0
                )
              }}</strong></el-card
            >
          </div>
          <el-card>
            <template #header>实例状态</template>
            <el-descriptions class="instance-status" :column="1">
              <el-descriptions-item label="控制面"
                >实例平台操作员独立会话</el-descriptions-item
              >
              <el-descriptions-item label="治理范围"
                >管理本实例租户、平台授权与基础设施；业务操作请进入租户后台。</el-descriptions-item
              >
            </el-descriptions>
          </el-card>
        </template>
        <iframe
          v-else-if="activeEmbeddedLink"
          :key="activeEmbeddedLink.route_path"
          class="platform-embedded-link"
          :src="activeEmbeddedLink.route_path"
          :title="activeEmbeddedLink.name"
          sandbox="allow-scripts allow-forms"
          referrerpolicy="no-referrer"
        />
        <template v-else-if="opsSections[view]">
          <ops-console-page
            :key="view"
            :section="opsSections[view]"
            :source-identity-known="
              backupCenter?.source_identity_known === true
            "
          >
            <template #refresh
              ><el-button :loading="loading" @click="refreshView"
                >刷新当前页面</el-button
              ></template
            >
            <template #upgrade
              ><el-alert
                v-if="opsRuntime.canReadMaintenance()"
                :title="maintenanceNotice"
                :type="opsRuntime.state.maintenanceLoaded && opsRuntime.state.maintenance?.state === 'active' ? 'warning' : 'info'"
                :closable="false"
                show-icon
                ><el-button
                  link
                  type="primary"
                  @click="selectView(canView(platformOpsOverviewPage.view) ? platformOpsOverviewPage.view : platformOpsMaintenancePage.view)"
                  >前往运行状态与维护</el-button
                ></el-alert
              ><el-alert
                v-if="opsErrors.readiness"
                :title="opsErrors.readiness"
                type="warning"
                :closable="false" /><el-alert
                v-if="opsErrors.upgrades"
                :title="opsErrors.upgrades"
                type="warning"
                :closable="false" /><el-card
                v-if="canApi(...platformOpsUpgradeReadiness.endpoints[0])"
                v-loading="upgradeReadinessLoading"
                class="backup-center-card"
                ><template #header>升级就绪</template
                ><div v-if="upgradeReadiness" class="pa-page-stack"
                  ><el-alert
                    :title="`${readinessLabel(
                      upgradeReadiness.state
                    )} · ${opsReason(upgradeReadiness.code)}`"
                    :type="
                      upgradeReadiness.code === 'SOURCE_IDENTITY_UNKNOWN'
                        ? 'info'
                        : readinessType(upgradeReadiness.state)
                    "
                    :closable="false"
                  /><el-descriptions :column="2" border
                    ><el-descriptions-item label="静态预检"
                      >{{ readinessLabel(upgradeReadiness.preflight.state) }}
                      ·
                      {{
                        opsReason(upgradeReadiness.preflight.code)
                      }}</el-descriptions-item
                    ><el-descriptions-item label="当前 Runtime">{{
                      upgradeReadiness.source.runtime.release_key ||
                      upgradeReadiness.source.runtime.commit?.slice(0, 12) ||
                      '未知（源码运行）'
                    }}</el-descriptions-item
                    ><el-descriptions-item label="目标 Release">{{
                      upgradeReadiness.target?.release_key ||
                      '尚未由 Deployment 固定'
                    }}</el-descriptions-item
                    ><el-descriptions-item label="目标迁移">{{
                      upgradeReadiness.migrations.release
                        ? `${
                            upgradeReadiness.migrations.release.pending_count ??
                            '待分析'
                          } 项待应用`
                        : '待分析'
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Module 兼容"
                      >{{ upgradeReadiness.modules.compatible_count }} /
                      {{
                        upgradeReadiness.modules.installed_count
                      }}</el-descriptions-item
                    >
                    <el-descriptions-item label="Scaffold 来源">{{
                      upgradeReadiness.source.application &&
                      upgradeReadiness.target
                        ? `${upgradeReadiness.source.application.template_version} → ${upgradeReadiness.target.scaffold.to_version} · ${upgradeReadiness.scaffold.code}`
                        : '待核验'
                    }}</el-descriptions-item>
                    <el-descriptions-item label="部署语义"
                      >完整应用发布，业务代码随本应用发布包部署；不在运行环境合并脚手架文件</el-descriptions-item
                    >
                    <el-descriptions-item label="恢复指针">{{
                      upgradeReadiness.recovery_pointer
                        ? `${
                            upgradeReadiness.recovery_pointer
                              .backup_reference_key
                          } / ${upgradeReadiness.recovery_pointer.restore_verification_sha256.slice(
                            0,
                            12
                          )}…`
                        : '尚未形成'
                    }}</el-descriptions-item></el-descriptions
                  ><section>
            <div class="pa-page-results-toolbar">升级预检明细</div>
            <el-table class="pa-page-table"
                    :data="upgradeReadiness.checks"
                    empty-text="暂无升级检查"
                    ><el-table-column prop="key" label="检查" /><el-table-column
                      label="状态"
                      ><template #default="{ row }"
                        ><el-tag :type="readinessType(row.status)">{{
                          readinessLabel(row.status)
                        }}</el-tag></template
                      ></el-table-column
                    ><el-table-column prop="code" label="原因"
                      ><template #default="{ row }">{{
                        opsReason(row.code)
                      }}</template></el-table-column
                    >
              <template #empty><el-empty :image-size="64" description="暂无升级检查" /></template>
            </el-table
                  >
          </section></div
                ><el-empty v-else description="升级就绪投影尚未加载" /></el-card
              ><el-card
                v-if="canApi(...platformOpsUpgradeHistory.endpoints[0])"
                v-loading="upgradeCenterLoading"
                class="backup-center-card"
                ><template #header
                  ><div class="card-header"
                    ><span>应用升级执行</span
                    ><el-button
                      v-if="canUseEndpoints(platformOpsUpgradeExecute.endpoints)"
                      type="primary"
                      :loading="upgradeSubmitting"
                      :disabled="
                        !upgradeReadiness ||
                        upgradeReadiness.preflight.state !== 'ready' ||
                        !!activeUpgrade
                      "
                      @click="executeUpgrade"
                      >{{ platformOpsUpgradeExecute.label }}</el-button
                    ></div
                  ></template
                ><el-alert
                  title="执行目标只来自 Deployment 已固定的 descriptor。页面不能提交路径、URL、命令、Release、镜像、凭据或部署目标。"
                  type="info"
                  :closable="false" /><template v-if="latestUpgrade"
                  ><el-descriptions :column="2" border
                    ><el-descriptions-item label="任务">{{
                      latestUpgrade.task_key
                    }}</el-descriptions-item
                    ><el-descriptions-item label="状态">{{
                      statusLabel(latestUpgrade.status)
                    }}</el-descriptions-item
                    ><el-descriptions-item label="当前步骤">{{
                      upgradeStepLabel(latestUpgrade.current_step)
                    }}</el-descriptions-item
                    ><el-descriptions-item label="目标 Release">{{
                      latestUpgrade.target.release_key
                    }}</el-descriptions-item
                    ><el-descriptions-item label="新备份">{{
                      latestUpgrade.backup_reference_key || '待执行'
                    }}</el-descriptions-item
                    ><el-descriptions-item label="恢复指针">{{
                      latestUpgrade.recovery_pointer_sha256
                        ? `${latestUpgrade.recovery_pointer_sha256.slice(
                            0,
                            12
                          )}…`
                        : '待形成'
                    }}</el-descriptions-item></el-descriptions
                  ><section class="platform-list-panel">
            <div class="pa-page-results-toolbar">最新升级任务的步骤记录</div>
            <el-table class="pa-page-table"
                    :data="latestUpgrade.steps"
                    empty-text="任务尚未被控制 worker 领取"
                    ><el-table-column label="步骤"
                      ><template #default="{ row }">{{
                        upgradeStepLabel(row.step_key)
                      }}</template></el-table-column
                    ><el-table-column label="状态"
                      ><template #default="{ row }">{{
                        statusLabel(row.status)
                      }}</template></el-table-column
                    ><el-table-column prop="last_error_code" label="停止原因"
                      ><template #default="{ row }">{{
                        row.last_error_code || '—'
                      }}</template></el-table-column
                    ><el-table-column prop="completed_at" label="完成时间"
                      ><template #default="{ row }">{{
                        row.completed_at || '—'
                      }}</template></el-table-column
                    >
              <template #empty><el-empty :image-size="64" description="任务尚未被控制 worker 领取" /></template>
            </el-table
                  >
          </section></template
                ><el-empty v-else description="暂无应用升级任务" /></el-card
            ></template>
            <template #backup
              ><el-alert
                v-if="opsRuntime.canReadMaintenance()"
                :title="maintenanceNotice"
                :type="opsRuntime.state.maintenanceLoaded && opsRuntime.state.maintenance?.state === 'active' ? 'warning' : 'info'"
                :closable="false"
                show-icon
                ><el-button
                  link
                  type="primary"
                  @click="selectView(canView(platformOpsOverviewPage.view) ? platformOpsOverviewPage.view : platformOpsMaintenancePage.view)"
                  >前往运行状态与维护</el-button
                ></el-alert
              ><el-alert
                v-if="opsErrors.backups"
                :title="opsErrors.backups"
                type="warning"
                :closable="false" /><el-card v-loading="backupCenterLoading">
                <template #header>备份与恢复记录</template>
                <div class="platform-ops-content pa-page-stack"><el-alert
                  v-if="backupCenter && !backupCenter.source_identity_known"
                  title="源码运行未提供可验证发行身份。可查看备份历史；创建备份、恢复及升级仍需完整来源资格。"
                  type="info"
                  :closable="false" /><template v-if="backupCenter"
                  ><p class="muted">最新已验证备份</p
                  ><p v-if="backupCenter.latest_verified === null" class="text-secondary">{{
                      backupCenter.backup_contract_status ===
                      'unsupported_schema'
                        ? '需要重新备份，旧记录不适用于当前部署'
                        : '尚无已验证备份'
                     }}</p><el-descriptions
                    v-else
                    :column="2"
                    border
                    ><el-descriptions-item label="Provider">{{
                      backupCenter.provider.key
                    }}</el-descriptions-item
                    ><el-descriptions-item label="完成时间">{{
                      backupCenter.latest_verified.consistency_completed_at
                    }}</el-descriptions-item
                    ><el-descriptions-item label="年龄">{{
                      formatBackupAge(backupCenter.latest_verified.age_seconds)
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Runtime source">{{
                      backupCenter.latest_verified.source_matches_runtime ===
                      null
                        ? '当前源码身份未知，未判定匹配'
                        : backupCenter.latest_verified.source_matches_runtime
                        ? '匹配当前 Runtime'
                        : '不匹配当前 Runtime'
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Manifest SHA-256"
                      >{{
                        backupCenter.latest_verified.manifest_sha256.slice(
                          0,
                          12
                        )
                      }}…</el-descriptions-item
                    ></el-descriptions
                  ><p class="muted">最近恢复验证</p
                  ><p v-if="backupCenter.latest_restore_verified === null" class="text-secondary">{{
                      backupCenter.restore_contract_status ===
                      'unsupported_schema'
                        ? '需要重新备份并验证恢复，旧记录不适用于当前部署'
                        : '尚无已验证恢复'
                    }}</p><el-descriptions
                    v-else
                    :column="2"
                    border
                    ><el-descriptions-item label="Backup reference">{{
                      backupCenter.latest_restore_verified.backup_reference_key
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Target">{{
                      backupCenter.latest_restore_verified.target_key
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Verified at">{{
                      backupCenter.latest_restore_verified.verified_at
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Verification SHA-256"
                      >{{
                        backupCenter.latest_restore_verified.verification_sha256.slice(
                          0,
                          12
                        )
                      }}…</el-descriptions-item
                    ><el-descriptions-item label="表数量">{{
                      backupCenter.latest_restore_verified.table_count
                    }}</el-descriptions-item
                    ><el-descriptions-item label="迁移数量">{{
                      backupCenter.latest_restore_verified.migration_count
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Tenant 数量">{{
                      backupCenter.latest_restore_verified.tenant_count
                    }}</el-descriptions-item
                    ><el-descriptions-item label="Account 数量">{{
                      backupCenter.latest_restore_verified.account_count
                    }}</el-descriptions-item
                    ><el-descriptions-item label="TenantMember 数量">{{
                      backupCenter.latest_restore_verified.tenant_member_count
                    }}</el-descriptions-item
                    ><el-descriptions-item label="文件数量">{{
                      backupCenter.latest_restore_verified.file_count
                    }}</el-descriptions-item></el-descriptions
                  ><p class="muted">备份与恢复任务</p
                  ><p class="pa-page-results-toolbar"
                    >表格可左右滚动；键盘可聚焦表格后使用方向键查看全部列。</p
                  ><el-table class="pa-page-table"
                    :data="backupCenter.tasks"
                    empty-text="暂无备份或恢复任务"
                    scrollbar-tabindex="0"
                    aria-label="备份与恢复任务表；可水平滚动查看全部列"
                    ><el-table-column
                      prop="task_key"
                      label="任务标识" /><el-table-column
                      prop="task_type"
                      label="任务类型" /><el-table-column
                      prop="status"
                      label="状态"
                      ><template #default="{ row }">{{
                        statusLabel(row.status)
                      }}</template></el-table-column
                    ><el-table-column label="尝试次数"
                      ><template #default="{ row }"
                        >{{ row.attempt_count }} /
                        {{ row.max_attempts }}</template
                      ></el-table-column
                    ><el-table-column prop="last_error_code" label="失败原因"
                      ><template #default="{ row }">{{
                        row.last_error_code || '—'
                      }}</template></el-table-column
                    ><el-table-column
                      prop="created_at"
                      label="提交时间" /><el-table-column
                      prop="completed_at"
                      label="完成时间"
                      ><template #default="{ row }">{{
                        row.completed_at || '未完成'
                      }}</template></el-table-column
                    ><el-table-column
                      prop="updated_at"
                      label="更新时间" />
                     <template #empty><el-empty :image-size="64" description="暂无备份或恢复任务" /></template>
                   </el-table
                  ><el-pagination
                    :current-page="backupCenter.page"
                    :page-size="backupCenter.page_size"
                    :total="backupCenter.total"
                    layout="prev, pager, next, total"
                    @current-change="loadBackupCenter" /></template
                ><el-empty v-else description="备份中心快照尚未加载" /></div></el-card>
            </template>
            <template #providers
              ><el-alert
                v-if="opsErrors.providers"
                :title="opsErrors.providers"
                type="warning"
                :closable="false" /><provider-qualification-card
                :loading="providerQualificationsLoading"
                :snapshot="providerQualifications"
                @page-change="loadProviderQualifications"
            /></template>
            <template #diagnostics
              ><div
                v-if="canApi(...platformOpsDiagnosticsDownload.endpoints[0])"
                class="toolbar"
                ><el-button
                  :loading="diagnosticLoading"
                  @click="downloadDiagnosticBundle"
                  >{{ platformOpsDiagnosticsDownload.label }}（最近 1 小时）</el-button
                ></div
              ></template
            >
          </ops-console-page>
        </template>
        <template v-else-if="view === platformTenantsPage.view"
          ><section class="platform-list-panel">
            <div class="pa-page-results-toolbar">共 {{ tenantTotal }} 个租户</div>
            <el-table class="pa-page-table"
            v-loading="loading"
            :data="tenants"
            row-key="id"
            empty-text="暂无租户"
            ><el-table-column prop="code" label="租户编码" min-width="180" show-overflow-tooltip /><el-table-column
              prop="display_name"
              label="名称"
              min-width="180"
            >
              <template #default="{ row }">
                <el-button
                  v-if="canApi(...platformTenantDetail.endpoints[0])"
                  class="platform-table-link"
                  link
                  type="primary"
                  aria-haspopup="dialog"
                  :title="row.display_name"
                  @click="showTenant(row)"
                >{{ row.display_name }}</el-button>
                <span v-else :title="row.display_name">{{ row.display_name }}</span>
              </template>
            </el-table-column><el-table-column prop="status" label="状态" width="96"
              ><template #default="{ row }"
                ><el-tag :type="statusType(row.status)">{{
                  statusLabel(row.status)
                }}</el-tag></template
              ></el-table-column
            ><el-table-column
              prop="revision"
              label="版本"
              width="80"
            /><el-table-column label="操作" width="260" fixed="right"
              ><template #default="{ row }"
                ><el-button
                  v-if="canOpenInvitations()"
                  link
                  type="primary"
                  :disabled="invitationBusy"
                  @click="openInvitations(row)"
                >邀请</el-button><el-button
                  v-if="canView(platformTenantEntitlementsPage.view)"
                  link
                  type="primary"
                  @click="
                    entitlementTarget = row;
                    selectView(platformTenantEntitlementsPage.view);
                  "
                  >套餐授权</el-button
                ><el-button
                  v-if="
                    row.status !== 'active' &&
                    row.status !== 'closed' &&
                    canApi(...platformTenantTransitions.activate.endpoints[0])
                  "
                  link
                  type="success"
                  @click="changeTenant(row, 'activate')"
                  >{{ platformTenantTransitions.activate.label }}</el-button
                ><el-button
                  v-if="
                    row.status === 'active' &&
                    canApi(...platformTenantTransitions.suspend.endpoints[0])
                  "
                  link
                  type="warning"
                  @click="changeTenant(row, 'suspend')"
                  >{{ platformTenantTransitions.suspend.label }}</el-button
                ><el-button
                  v-if="
                    row.status !== 'closed' &&
                    canApi(...platformTenantTransitions.close.endpoints[0])
                  "
                  link
                  type="danger"
                  @click="changeTenant(row, 'close')"
                  >{{ platformTenantTransitions.close.label }}</el-button
                ></template
              ></el-table-column
            >
              <template #empty><el-empty :image-size="64" description="暂无租户" /></template>
            </el-table
          >
            <el-pagination
              :current-page="tenantPage"
              :page-size="100"
              :total="tenantTotal"
              layout="prev, pager, next, total"
              @current-change="changeTenantPage"
            />
          </section>
        </template>
        <template v-else-if="view === platformTenantEntryBindingsPage.view"
        >
          <section class="platform-list-panel">
            <PageToolbar class="pa-page-query" label="域名绑定筛选">
              <span class="muted">租户</span>
              <el-select
                :model-value="bindingTenantId"
                :disabled="loading"
                class="platform-tenant-select"
                aria-label="筛选租户"
                @update:model-value="filterBindings"
              >
                <el-option label="全部租户" :value="0" />
                <el-option
                  v-for="tenant in tenants"
                  :key="tenant.id"
                  :label="`${tenant.display_name} (${tenant.code})`"
                  :value="tenant.id"
                />
              </el-select>
            </PageToolbar>
            <el-table class="pa-page-table"
            v-loading="loading"
            :data="bindings"
            :empty-text="
              bindingLoadState === 'error'
                ? '入口绑定加载失败，请刷新重试'
                : bindingLoadState === 'ready'
                ? '暂无入口绑定'
                : '正在加载入口绑定'
            "
            >
              <el-table-column prop="tenant_name" label="租户" min-width="160" show-overflow-tooltip>
                <template #default="{ row }">{{ bindingTenantNames.get(row.tenant_id) || row.tenant_name }}</template>
              </el-table-column>
              <el-table-column prop="host" label="域名" min-width="240" show-overflow-tooltip />
              <el-table-column prop="client_key" label="客户端" width="120"
              ><template #default="{ row }">{{
                clientLabel(row.client_key)
              }}</template></el-table-column
            ><el-table-column prop="status" label="状态" width="96"
              ><template #default="{ row }">{{
                statusLabel(row.status)
              }}</template></el-table-column
            ><el-table-column label="操作" width="96" fixed="right"
              ><template #default="{ row }"
                ><el-button
                  v-if="
                    row.status === 'active' &&
                    canApi(...platformTenantEntryBindingActions.disable.endpoints[0])
                  "
                  link
                  type="danger"
                  @click="disableBinding(row)"
                  >{{ platformTenantEntryBindingActions.disable.label }}</el-button
                ></template
              ></el-table-column
            >
              <template #empty><el-empty :image-size="64" :description="
              bindingLoadState === 'error'
                ? '入口绑定加载失败，请刷新重试'
                : bindingLoadState === 'ready'
                ? '暂无入口绑定'
                : '正在加载入口绑定'
            " /></template>
            </el-table
          >
          </section></template
        >
        <PlansPanel v-else-if="view === platformPlansPage.view" :title="title" :can-api="canApi" />
        <TenantEntitlementsPanel
          v-else-if="view === platformTenantEntitlementsPage.view"
          ref="entitlementsPanel"
          :initial-tenant="entitlementTarget"
          :can-manage="canUseEndpoints(platformTenantLicenseUpdate.endpoints)"
        />
        <template v-else-if="Object.hasOwn(storageSections, view)">
          <template v-if="view === platformStoragePages.accounts.view">
            <section class="platform-list-panel">
            <div class="pa-page-results-toolbar">已登记的存储账号</div>
            <el-table class="pa-page-table"
              v-loading="loading"
              :data="storage.accounts"
              empty-text="暂无存储账号"
            >
              <el-table-column prop="account_key" label="标识" />
              <el-table-column prop="driver" label="供应商" />
              <el-table-column prop="name" label="名称" />
              <el-table-column label="状态"
                ><template #default="{ row }">{{
                  statusLabel(row.status)
                }}</template></el-table-column
              >
              <template #empty><el-empty :image-size="64" description="暂无存储账号" /></template>
            </el-table>
          </section>
          </template>
          <template v-else-if="view === platformStoragePages.spaces.view">
            <section class="platform-list-panel">
            <div class="pa-page-results-toolbar">已登记的存储空间</div>
            <el-table class="pa-page-table"
              v-loading="loading"
              :data="storage.spaces"
              empty-text="暂无存储空间"
            >
              <el-table-column prop="space_key" label="标识" min-width="130" show-overflow-tooltip />
              <el-table-column prop="account_key" label="账号" min-width="110" show-overflow-tooltip />
              <el-table-column prop="name" label="名称" min-width="130" show-overflow-tooltip />
              <el-table-column label="访问方式" width="96"
                ><template #default="{ row }">{{
                  row.access_type === 'public' ? '公开' : '私有'
                }}</template></el-table-column
              >
              <el-table-column label="Bucket / 目录" min-width="160" show-overflow-tooltip
                ><template #default="{ row }">{{
                  row.bucket || row.local_path || '—'
                }}</template></el-table-column
              >
              <el-table-column label="状态" width="96"
                ><template #default="{ row }">{{
                  statusLabel(row.status)
                }}</template></el-table-column
              >
              <template #empty><el-empty :image-size="64" description="暂无存储空间" /></template>
            </el-table>
          </section>
          </template>
          <section v-else class="platform-list-panel">
            <div class="pa-page-results-toolbar">
              <span>上传用途与目标空间</span>
              <span class="text-secondary">修改仅影响新文件</span>
            </div>
            <el-table class="pa-page-table"
            v-loading="loading"
            :data="storage.routes"
            empty-text="暂无上传路由"
          >
            <el-table-column prop="route_key" label="用途 / 默认规则" min-width="160" show-overflow-tooltip />
            <el-table-column label="访问方式" width="96"
              ><template #default="{ row }">{{
                row.access_type === 'public' ? '公开' : '私有'
              }}</template></el-table-column
            >
            <el-table-column prop="space_name" label="目标存储空间" min-width="140" show-overflow-tooltip />
            <el-table-column prop="driver" label="供应商" width="100" />
            <el-table-column
              v-if="canChangeStorageRoute()"
              label="调整存储空间"
              width="240"
            >
              <template #default="{ row }">
                <el-select
                  :model-value="row.space_id"
                  :disabled="loading"
                  :loading="storageOptionsLoading"
                  @visible-change="loadStorageRouteOptions"
                  @change="changeStorageRoute(row, $event)"
                >
                  <el-option
                    v-if="
                      !storage.spaces.some((item) => item.id === row.space_id)
                    "
                    :value="row.space_id"
                    :label="row.space_name + '（当前）'"
                  />
                  <el-option
                    v-for="space in storage.spaces.filter(
                      (item) =>
                        item.status === 'active' &&
                        item.access_type === row.access_type
                    )"
                    :key="space.id"
                    :value="space.id"
                    :label="space.name + '（' + space.space_key + '）'"
                  />
                </el-select>
              </template>
            </el-table-column>
            <template #empty><el-empty :image-size="64" description="暂无上传路由" /></template>
            </el-table>
          </section>
        </template>
        <template v-else-if="view === platformOperatorsPage.view">
          <section class="platform-list-panel">
            <div class="pa-page-results-toolbar">共 {{ operatorTotal }} 名平台操作员</div>
            <el-table class="pa-page-table"
            v-loading="loading"
            :data="operators"
            row-key="id"
            empty-text="暂无平台操作员"
          >
            <el-table-column prop="display_name" label="显示名" min-width="120" show-overflow-tooltip />
            <el-table-column prop="email" label="邮箱" min-width="220" show-overflow-tooltip />
            <el-table-column label="状态" width="96"
              ><template #default="{ row }">{{
                statusLabel(row.status)
              }}</template></el-table-column
            >
            <el-table-column label="角色" min-width="180" show-overflow-tooltip
              ><template #default="{ row }">{{
                row.role_keys.join('、') || '无'
              }}</template></el-table-column
            >
            <el-table-column label="操作" width="220" fixed="right">
              <template #default="{ row }">
                <el-button
                  v-if="can(platformOperatorUpdate.key)"
                  link
                  @click="editOperator(row)"
                  >{{ platformOperatorUpdate.label }}</el-button
                >
                <el-button
                  v-if="canAssignOperatorRoles()"
                  link
                  type="primary"
                  @click="assignOperatorRoles(row)"
                  >{{ platformOperatorRolesAssign.label }}</el-button
                >
                <el-button
                  v-if="
                    row.status !== 'active' &&
                    row.status !== 'closed' &&
                    canApi(...platformOperatorTransitions.activate.endpoints[0])
                  "
                  link
                  type="success"
                  @click="transitionOperator(row, 'activate')"
                  >{{ platformOperatorTransitions.activate.label }}</el-button
                >
                <el-button
                  v-if="
                    row.status === 'active' &&
                    canApi(...platformOperatorTransitions.suspend.endpoints[0])
                  "
                  link
                  type="warning"
                  @click="transitionOperator(row, 'suspend')"
                  >{{ platformOperatorTransitions.suspend.label }}</el-button
                >
                <el-button
                  v-if="
                    row.status !== 'closed' &&
                    canApi(...platformOperatorTransitions.close.endpoints[0])
                  "
                  link
                  type="danger"
                  @click="transitionOperator(row, 'close')"
                  >{{ platformOperatorTransitions.close.label }}</el-button
                >
              </template>
            </el-table-column>
            <template #empty><el-empty :image-size="64" description="暂无平台操作员" /></template>
            </el-table>
            <el-pagination
              :current-page="operatorPage"
              :page-size="100"
              :total="operatorTotal"
              layout="prev, pager, next, total"
              @current-change="changeOperatorPage"
            />
          </section>
        </template>
        <template v-else-if="view === platformRolesPage.view">
          <section class="platform-list-panel">
            <div class="pa-page-results-toolbar">共 {{ roleTotal }} 个平台角色</div>
            <el-table class="pa-page-table"
            v-loading="loading"
            :data="roles"
            row-key="id"
            empty-text="暂无平台角色"
          >
            <el-table-column prop="name" label="角色名称" min-width="150" show-overflow-tooltip />
            <el-table-column prop="key" label="稳定标识" min-width="180" show-overflow-tooltip />
            <el-table-column prop="description" label="说明" min-width="200" show-overflow-tooltip />
            <el-table-column label="来源" width="96"
              ><template #default="{ row }">{{
                row.is_builtin ? '系统内置' : '自建'
              }}</template></el-table-column
            >
            <el-table-column label="状态" width="84"
              ><template #default="{ row }">{{
                statusLabel(row.status)
              }}</template></el-table-column
            >
            <el-table-column
              prop="permission_count"
              label="已授权数"
              width="96"
            />
            <el-table-column label="操作" width="180" fixed="right">
              <template #default="{ row }">
                <el-button
                  v-if="can(platformRoleUpdate.key)"
                  link
                  :disabled="row.status !== 'active'"
                  @click="editRole(row)"
                  >{{ platformRoleUpdate.label }}</el-button
                >
                <el-button
                  v-if="canView(platformRoleAuthorizationPage.view)"
                  link
                  type="primary"
                  @click="openRolePermissions(row)"
                  >查看授权</el-button
                >
                <el-button
                  v-if="
                    can(platformRoleArchive.key) &&
                    !row.is_builtin &&
                    row.status === 'active'
                  "
                  link
                  type="danger"
                  @click="archiveRole(row)"
                  >{{ platformRoleArchive.label }}</el-button
                >
                <span v-if="row.status === 'archived'" class="muted"
                  >已归档</span
                >
              </template>
            </el-table-column>
            <template #empty><el-empty :image-size="64" description="暂无平台角色" /></template>
            </el-table>
            <el-pagination
              :current-page="rolePage"
              :page-size="100"
              :total="roleTotal"
              layout="prev, pager, next, total"
              @current-change="changeRolePage"
            />
          </section>
        </template>
        <PlatformRoleAuthorizationTable
          v-else-if="view === platformRoleAuthorizationPage.view"
          :key="accessRevision"
          :can-api="canApi"
          :authorization-source="platformAuthorizationSource"
          :initial-role-id="initialAuthorizationRoleId"
          @initial-role-read="initialAuthorizationRoleId = undefined"
          @saved="refreshRoleAuthorization"
        />
        <PermissionBundlesPanel
          v-else-if="
            view === platformPermissionBundlesPage.view &&
            platformAuthorizationSource !== 'direct'
          "
          :key="platformPermissionBundlesPage.view"
          :title="title"
          section="bundles"
          :can-api="canApi"
        />
        <PermissionBundlesPanel
          v-else-if="view === platformPermissionApisPage.view"
          :key="platformPermissionApisPage.view"
          :title="title"
          section="apis"
          :can-api="canApi"
          :direct-authorization="platformAuthorizationSource === 'direct'"
        />
        <PlatformMenuApiBindingsPanel
          v-else-if="view === platformPermissionMenusPage.view || view === platformTenantMenusPage.view"
          :key="view"
          :scope="view === platformTenantMenusPage.view ? 'tenant' : 'platform'"
          :title="title"
          :can-api="canApi"
          :direct-authorization="platformAuthorizationSource === 'direct'"
          @saved="refreshRoleAuthorization"
          @navigation-saved="refreshView"
        />
        <template v-else-if="view === platformAuditPage.view"
          ><p
            v-if="auditLoadState === 'loading'"
            role="status"
            aria-live="polite"
            >正在加载平台审计事件…</p
          ><template v-else-if="auditLoadState === 'error'"
            ><el-alert
              :title="error || '平台审计事件加载失败'"
              type="error"
              show-icon
              :closable="false"
            /><el-button @click="loadView">重试</el-button></template
          ><template v-else-if="auditLoadState === 'ready'"
            ><section class="platform-list-panel">
            <PageToolbar class="pa-page-query permission-main-toolbar" label="平台审计筛选">
              <el-input
                v-model="auditKeyword"
                maxlength="160"
                @keyup.enter="applyAuditFilters"
                clearable
                aria-label="搜索请求 ID、操作或目标"
                placeholder="搜索请求 ID、事件类型、操作或目标"
              />
              <el-select
                v-model="auditOutcome"
                aria-label="操作结果"
                placeholder="全部结果"
              >
                <el-option label="全部结果" value="" />
                <el-option label="成功 (success)" value="success" />
                <el-option label="异常 / 拒绝" value="non-success" />
              </el-select>
              <el-date-picker
                v-model="auditTimeRange"
                type="datetimerange"
                range-separator="至"
                start-placeholder="开始时间"
                end-placeholder="结束时间"
                clearable
              />
              <el-button type="primary" @click="applyAuditFilters">查询</el-button>
              <el-button
                v-if="auditKeyword || auditOutcome || auditTimeRange || auditFiltered"
                @click="resetAuditFilters"
              >重置筛选</el-button>
            </PageToolbar>
            <div class="pa-page-results-toolbar">
              <span>{{
                auditFiltered
                  ? `共匹配 ${auditTotal} 条审计事件`
                  : `共 ${auditTotal} 条审计事件`
              }}</span>
            </div>
            <el-table class="pa-page-table" :data="audits" :empty-text="auditFiltered ? '没有匹配的审计事件' : '暂无平台审计事件'"
              ><el-table-column
                prop="occurred_at"
                label="时间"
                width="175" /><el-table-column
                prop="event_type"
                label="事件类型"
                min-width="160"
                show-overflow-tooltip /><el-table-column
                prop="action"
                label="操作"
                min-width="160"
                show-overflow-tooltip /><el-table-column
                prop="outcome"
                label="结果"
                width="90" /><el-table-column
                prop="target_type"
                label="目标"
                min-width="140"
                show-overflow-tooltip /><el-table-column
                prop="target_id"
                label="目标 ID"
                width="90" /><el-table-column
                prop="request_id"
                label="请求 ID"
                min-width="180"
                show-overflow-tooltip />
              <template #empty><el-empty :image-size="64" :description="auditFiltered ? '没有匹配的审计事件' : '暂无平台审计事件'" /></template>
            </el-table
            >
            <el-pagination
              v-if="auditTotal > 0"
              :current-page="auditPage"
              :page-size="auditPageSize"
              :total="auditTotal"
              layout="prev, pager, next, total"
              @current-change="changeAuditPage"
            />
          </section></template
        ></template>
        <DeveloperCacheCatalog v-else-if="view === platformDeveloperCachePage.view" />
        <template v-else-if="isDeveloperView(view)"
          ><developer-center-page
            :section="developerSection(view)"
            v-bind="developerModuleAccess"
            :can-view-plans="canView(platformPlansPage.view)"
            :can-view-entitlements="canView(platformTenantEntitlementsPage.view)"
            :can-read-catalog="canApi(...platformDeveloperPage.endpoints[0])"
            :can-read-updates="canApi(...platformDeveloperOfficialUpdatesRead.endpoints[0])"
            :can-read-runtime="canApi(...platformDeveloperRuntimeRead.endpoints[0])"
            :can-read-tasks="canApi(...platformModuleTaskRead.endpoints[0])"
            @open-operations="view !== platformDeveloperPages.official.view && selectView(platformDeveloperPages.operations.view, true)"
            @navigate="selectView($event)"
        /></template>
        </PageContent>
      </el-main
    ></el-container>
  </component>
  <el-drawer
    v-if="view === platformTenantsPage.view"
    v-model="invitationDrawer"
    :title="invitationTenant ? `邀请 · ${invitationTenant.display_name}（${invitationTenant.code}）` : '邀请'"
    size="min(760px, 100vw)"
    :close-on-click-modal="false"
    :close-on-press-escape="!invitationBusy"
    :show-close="!invitationBusy"
    @close="!invitationDrawer && clearInvitations()"
  >
    <div v-if="invitationTenant" class="pa-page-stack">
      <el-alert v-if="invitationError" :title="invitationError" type="error" :closable="false" />
      <el-card v-if="invitationManualLink">
        <template #header>一次性邀请链接</template>
        <div class="pa-page-stack">
          <el-text>当前实例使用人工交付，请记录链接并交给租户所有者。</el-text>
          <el-input :model-value="invitationManualLink" readonly aria-label="一次性邀请链接" @focus="selectInvitationLink" @click="selectInvitationLink" />
          <PageToolbar label="邀请链接操作">
            <el-button @click="copyInvitationLink(invitationManualLink)">复制链接</el-button>
            <el-link :href="invitationManualLink" target="_blank" rel="noopener noreferrer">打开接受页面</el-link>
            <el-button type="primary" @click="invitationManualLink = ''">已记录</el-button>
          </PageToolbar>
        </div>
      </el-card>
      <el-descriptions v-if="canApi(...platformTenantOwnerRead.endpoints[0]) && !invitationLoading" title="当前所有者" :column="1">
        <el-descriptions-item label="姓名">{{ owner?.display_name ?? '尚未找到租户所有者' }}</el-descriptions-item>
        <el-descriptions-item v-if="owner" label="邮箱">{{ owner.email || '未登记' }}</el-descriptions-item>
      </el-descriptions>
    <el-form v-if="canApi(...platformTenantOwnerInvitationActions.create.endpoints[0])" label-position="top" @submit.prevent="sendInvitation">
      <el-form-item label="所有者邮箱">
        <el-input v-model="inviteForm.owner_email" />
      </el-form-item>
      <el-form-item label="所有者显示名">
        <el-input v-model="inviteForm.owner_display_name" />
      </el-form-item>
      <el-form-item label="有效期（小时）">
        <el-input-number v-model="inviteForm.expires_in_hours" :min="1" :max="720" />
      </el-form-item>
      <div class="platform-dialog-actions">
        <el-button native-type="submit" type="primary" :loading="invitationBusy" :disabled="invitationLoading || !!invitationManualLink">
          {{ platformTenantOwnerInvitationActions.create.label }}
        </el-button>
      </div>
    </el-form>
      <section v-if="canApi(...platformTenantOwnerInvitationsPage.endpoints[1])" class="platform-list-panel">
            <div class="pa-page-results-toolbar">邀请记录</div>
            <el-table class="pa-page-table"
            v-loading="invitationLoading"
            :data="invitations"
            empty-text="暂无邀请"
            ><el-table-column prop="email" label="邮箱" /><el-table-column
              prop="display_name"
              label="显示名"
            /><el-table-column prop="status" label="状态"
              ><template #default="{ row }">{{
                statusLabel(row.status)
              }}</template></el-table-column
            ><el-table-column prop="delivery_status" label="投递状态"
              ><template #default="{ row }">{{
                statusLabel(row.delivery_status)
              }}</template></el-table-column
            ><el-table-column
              prop="expires_at"
              label="过期时间"
            /><el-table-column label="操作" width="160"
              ><template #default="{ row }"
                ><el-button
                  v-if="
                    row.status === 'pending' &&
                    canApi(...platformTenantOwnerInvitationActions.resend.endpoints[0])
                  "
                  link
                  type="primary"
                  :disabled="invitationBusy || !!invitationManualLink"
                  @click="resendInvitation(row)"
                  >{{ platformTenantOwnerInvitationActions.resend.label }}</el-button
                ><el-button
                  v-if="
                    row.status === 'pending' &&
                    canApi(...platformTenantOwnerInvitationActions.revoke.endpoints[0])
                  "
                  link
                  type="danger"
                  :disabled="invitationBusy || !!invitationManualLink"
                  @click="revokeInvitation(row)"
                  >{{ platformTenantOwnerInvitationActions.revoke.label }}</el-button
                ></template
              ></el-table-column
            >
              <template #empty><el-empty :image-size="64" description="暂无邀请" /></template>
            </el-table
          >
      </section>
    </div>
  </el-drawer>
  <el-dialog
    v-if="view === platformTenantEntryBindingsPage.view && canApi(...platformTenantEntryBindingActions.enable.endpoints[0])"
    v-model="bindingDialog"
    class="platform-dialog"
    title="启用入口绑定"
    width="min(520px, 94vw)"
    :close-on-click-modal="false"
    :close-on-press-escape="!loading"
    :show-close="!loading"
  >
    <p class="muted">目标租户：{{ bindingTenant?.display_name }}。同一域名和客户端只能绑定一个有效租户。</p>
    <el-alert v-if="error" :title="error" type="error" :closable="false" />
    <el-form label-position="top" @submit.prevent="enableBinding">
      <el-form-item label="域名">
        <el-input v-model="bindingForm.host" placeholder="admin.example.com" />
      </el-form-item>
      <el-form-item label="客户端">
        <el-select v-model="bindingForm.client_key" class="full">
          <el-option label="管理端网页" value="admin-web" />
          <el-option label="会员接口" value="member-api" />
        </el-select>
      </el-form-item>
      <el-form-item label="变更原因">
        <el-input v-model="bindingForm.change_reason" />
      </el-form-item>
      <div class="platform-dialog-actions">
        <el-button :disabled="loading" @click="bindingDialog = false">取消</el-button>
        <el-button native-type="submit" type="primary" :disabled="!bindingTenant" :loading="loading">
          {{ platformTenantEntryBindingActions.enable.label }}
        </el-button>
      </div>
    </el-form>
  </el-dialog>
  <TenantDetailsDialog
    v-model="tenantDetailVisible"
    :detail="tenantDetail"
    :can-edit="canApi(...platformTenantProfileUpdate.endpoints[0])"
    @saved="refreshSavedTenant"
  />
  <RoleAuthorizationPreview
    v-if="roleAuthorizationPreviewOpen && canPreviewRoleAuthorization()"
    :can-preview="canPreviewRoleAuthorization"
    :can-catalog-audit="canAuditRoleAuthorizationCatalog"
    :load-directory="loadRoleAuthorizationPreviewDirectory"
    @close="roleAuthorizationPreviewOpen = false"
  />
  <el-dialog
    class="platform-dialog"
    v-model="roleDialog"
    title="创建平台角色"
    width="min(520px, 94vw)"
    :close-on-click-modal="!loading"
  >
    <el-form label-position="top" @submit.prevent="createRole">
      <el-form-item label="角色标识"
        ><el-input v-model="roleForm.key" placeholder="如 platform.editor"
      /></el-form-item>
      <el-form-item label="名称"
        ><el-input v-model="roleForm.name"
      /></el-form-item>
      <el-form-item label="说明"
        ><el-input v-model="roleForm.description" type="textarea"
      /></el-form-item>
      <el-button
        v-if="can(platformRoleCreate.key)"
        native-type="submit"
        type="primary"
        :loading="loading"
        >{{ platformRoleCreate.label }}</el-button
      >
    </el-form>
  </el-dialog>
  <el-dialog
    class="platform-dialog"
    v-model="operatorDialog"
    title="创建平台操作员"
    width="min(520px, 94vw)"
    :close-on-click-modal="!loading"
  >
    <el-form label-position="top" @submit.prevent="createOperator">
      <el-form-item label="邮箱"
        ><el-input v-model="operatorForm.email"
      /></el-form-item>
      <el-form-item label="显示名"
        ><el-input v-model="operatorForm.display_name"
      /></el-form-item>
      <el-form-item label="初始密码（已有账户可留空）"
        ><el-input
          v-model="operatorForm.initial_password"
          :placeholder="passwordHint"
          type="password"
          show-password
          autocomplete="new-password"
      /></el-form-item>
      <el-button
        v-if="can(platformOperatorCreate.key)"
        native-type="submit"
        type="primary"
        :loading="loading"
        >{{ platformOperatorCreate.label }}</el-button
      >
    </el-form>
  </el-dialog>
  <el-dialog
    class="platform-dialog"
    v-model="operatorRoleDialog"
    title="分配平台角色"
    width="min(640px, 94vw)"
    :close-on-click-modal="!loading"
  >
    <el-form label-position="top" @submit.prevent="saveOperatorRoles">
      <el-form-item label="操作员"
        ><el-input :model-value="assigningOperator?.display_name" disabled
      /></el-form-item>
      <el-form-item label="角色">
        <el-select
          v-model="operatorRoleSelection"
          multiple
          filterable
          :disabled="loading"
          style="width: 100%"
        >
          <el-option
            v-for="role in roles.filter((item) => item.status === 'active')"
            :key="role.id"
            :value="role.id"
            :label="role.name + '（' + role.key + '）'"
          />
        </el-select>
      </el-form-item>
      <el-alert
        title="已预选当前角色。清空后保存将撤销该操作员的全部平台角色。"
        type="info"
        :closable="false"
      />
      <el-form-item label="变更原因"
        ><el-input v-model="operatorRoleReason" type="textarea"
      /></el-form-item>
      <el-button
        v-if="can(platformOperatorRolesAssign.key)"
        native-type="submit"
        type="primary"
        :loading="loading"
        :disabled="!operatorRoleReason.trim()"
        >保存角色分配</el-button
      >
    </el-form>
  </el-dialog>
  <el-dialog
    class="platform-dialog"
    v-model="provisionDialog"
    title="新建租户"
    width="520px"
    :close-on-click-modal="!loading"
    :close-on-press-escape="!loading"
    :show-close="!loading"
    ><el-form
      ref="provisionFormRef"
      :model="provision"
      :rules="provisionRules"
      label-position="top"
      @submit.prevent="createTenant"
      ><el-alert
        v-if="provisionError"
        :title="provisionError"
        type="error"
        :closable="false"
        show-icon /><el-form-item label="租户编码" prop="tenant_code"
        ><el-input
          v-model="provision.tenant_code"
          :maxlength="64"
          placeholder="小写字母开头，可含数字和连字符，最多 64 位" /></el-form-item
      ><el-form-item label="租户名称" prop="tenant_name"
        ><el-input
          v-model="provision.tenant_name"
          :maxlength="160"
          show-word-limit /></el-form-item
      ><el-form-item label="首位所有者邮箱" prop="owner_email"
        ><el-input
          v-model="provision.owner_email"
          type="email"
          :maxlength="255" /></el-form-item
      ><el-form-item label="首位所有者显示名" prop="owner_display_name"
        ><el-input
          v-model="provision.owner_display_name"
          :maxlength="120"
          show-word-limit /></el-form-item
      ><el-form-item label="邀请有效期（小时）" prop="expires_in_hours"
        ><el-input-number
          v-model="provision.expires_in_hours"
          :min="1"
          :max="720" /></el-form-item></el-form
    ><template #footer
      ><el-button :disabled="loading" @click="provisionDialog = false"
        >取消</el-button
      ><el-button type="primary" :loading="loading" @click="createTenant"
        >创建并发送邀请</el-button
      ></template
    ></el-dialog
  >
  </el-config-provider>
</template>

<script setup lang="ts">
  import zhCn from 'element-plus/es/locale/lang/zh-cn';
  import {
    computed,
    h,
    nextTick,
    onMounted,
    onUnmounted,
    provide,
    reactive,
    ref,
    watch,
  } from 'vue';
  import {
    ElMessage,
    ElMessageBox,
    ElButton,
    ElInput,
    type FormInstance,
    type FormRules,
    type MenuInstance,
  } from 'element-plus';
  import {
    Box, Calendar, Collection, Connection, DataAnalysis, Document, FolderOpened,
    Guide, House, Key, List, Lock, Monitor, Odometer, Operation, SetUp,
    Switch, Tickets, Tools, Upload, User, UserFilled,
  } from '@element-plus/icons-vue';
  import type { Component } from 'vue';
  import { PageContent, PageHeader, PageToolbar } from '@peanut-admin/ui-vue';
  import { useAsyncAction } from '@peanut-admin/vue';
  import {
    createOpsConsoleRuntime,
    OpsConsolePage,
    opsConsoleRuntimeKey,
  } from './modules/peanut-ops/contribution';
  import {
    api,
    platformMenuApiBindings,
    createPlatformOpsTransport,
    hasPlatformSession,
    isPlatformSessionCurrent,
    onPlatformSessionChange,
    type AuditEvent,
    type EntryBinding,
    type Invitation,
    type InvitationInspection,
    type Operator,
    type OpsBackupCenterSnapshot,
    type OpsUpgradeCenterSnapshot,
    type OpsUpgradeReadinessSnapshot,
    type OpsUpgradeReadinessState,
    type PlatformNavigationLink,
    type PlatformMenuPresentation,
    type PlatformRole,
    type ProviderQualificationSnapshot,
    type StorageSnapshot,
    type StorageRoute,
    type Tenant,
    type TenantProfile,
    type TenantOwner,
  } from './api/platform';
  import type { OpsConsoleSection } from './modules/peanut-ops/runtime/src/runtime';
  import {
    getPasswordPolicy,
    passwordWithinPolicy,
    passwordRequirementsHint,
    type PasswordPolicy,
  } from './api/password-policy';
  import ProviderQualificationCard from './components/ProviderQualificationCard.vue';
  import PlatformBreadcrumb from './components/PlatformBreadcrumb.vue';
  import DeveloperCenterPage from './components/DeveloperCenterPage.vue';
  import DeveloperCacheCatalog from './components/DeveloperCacheCatalog.vue';
  import PermissionBundlesPanel from './components/PermissionBundlesPanel.vue';
  import PlatformRoleAuthorizationTable from './components/PlatformRoleAuthorizationTable.vue';
  import { resolveMenuIcon } from './core/menu-icons';
  import PlatformMenuApiBindingsPanel from './components/PlatformMenuApiBindingsPanel.vue';
  import RoleAuthorizationPreview from './components/RoleAuthorizationPreview.vue';
  import {
    allowsRoleAuthorizationPreview,
    allowsRoleAuthorizationCatalogAudit,
    readRoleAuthorizationPreviewDirectory,
  } from './api/role-authorization-preview';
  import TenantDetailsDialog from './components/TenantDetailsDialog.vue';
  import {
    allowsPlatformAction,
    allowsPlatformApi,
    platformDeveloperModuleAccess,
    type PlatformApiAccess,
  } from './core/platform-access';
  import {
    organizationAccessNavigation,
    platformAuditPage,
    platformDeveloperOfficialUpdatesRead,
    platformDeveloperNavigation,
    platformDeveloperPage,
    platformDeveloperPages,
    platformDeveloperCachePage,
    platformDeveloperRuntimeRead,
    platformModuleTaskRead,
    platformOperationsNavigation,
    platformOpsBackupsPage,
    platformOpsBackupCreate,
    platformOpsDiagnosticsDownload,
    platformOpsDiagnosticsPage,
    platformOpsLogs,
    platformOpsMaintenancePage,
    platformOpsMaintenanceClose,
    platformOpsMaintenanceSchedule,
    platformOpsOverviewPage,
    platformRefreshCache,
    platformOpsProvidersPage,
    platformOpsRestoreVerify,
    platformOpsTaskRead,
    platformOpsUpgradeExecute,
    platformOpsUpgradeHistory,
    platformOpsUpgradeReadiness,
    platformOpsUpgradesPage,
    platformOperatorCreate,
    platformOperatorRolesAssign,
    platformOperatorsPage,
    platformOperatorTransitions,
    platformOperatorUpdate,
    platformPermissionApisPage,
    platformPermissionBundlesPage,
    platformPermissionMenusPage,
    platformTenantMenusPage,
    platformPlansPage,
    platformRoleArchive,
    platformRoleAuthorizationPage,
    platformRoleCreate,
    platformRolesPage,
    platformRoleUpdate,
    platformStorageAccountCreate,
    platformStorageNavigation,
    platformStoragePages,
    platformStorageReadAlternatives,
    platformStorageRouteUpdateActions,
    platformStorageSpaceCreateActions,
    platformTenancyNavigation,
    platformTenantCreate,
    platformTenantDetail,
    platformTenantProfileUpdate,
    platformTenantEntitlementsPage,
    platformTenantEntryBindingActions,
    platformTenantEntryBindingsPage,
    platformTenantLicenseUpdate,
    platformTenantOwnerInvitationActions,
    platformTenantOwnerInvitationsPage,
    platformTenantOwnerRead,
    platformTenantsPage,
    platformTenantTransitions,
    platformViewHash,
  } from './core/platform-shell-definitions';
  import PlansPanel from './components/PlansPanel.vue';
  import TenantEntitlementsPanel from './components/TenantEntitlementsPanel.vue';
  import {
    platformPresentation,
    platformShell,
    platformTheme,
    platformUserOptions,
    selectPlatformPreset,
  } from './core/presentation';

  const hasPresentationChoices = Object.values(platformUserOptions).some(
    (values) => values.length > 1
  );

  const navigationGroup = computed(() =>
    platformPresentation.navigationMode === 'grouped'
      ? 'ElMenuItemGroup'
      : 'ElSubMenu'
  );

  const tokenFromUrl = new URLSearchParams(window.location.search).get(
    'invitation'
  );
  const invitationToken = ref(tokenFromUrl || '');
  const invitation = ref<InvitationInspection | null>(null);
  const acceptPassword = ref('');
  const passwordPolicy = ref<PasswordPolicy | null>(null);
  const passwordHint = computed(() =>
    passwordPolicy.value
      ? `密码须为 ${passwordPolicy.value.minimum_length}～${passwordPolicy.value.maximum_length} 个 UTF-8 字节` +
        passwordRequirementsHint(passwordPolicy.value)
      : '提交时读取密码要求'
  );
  async function validateNewPassword(value: string) {
    passwordPolicy.value = await getPasswordPolicy();
    if (!passwordWithinPolicy(value, passwordPolicy.value))
      throw new Error(passwordHint.value);
  }
  const authenticated = ref(hasPlatformSession());
  const platformAccount = ref('');
  const platformAccountEmail = ref('');
  const platformAccountLabel = computed(() =>
    platformAccountEmail.value && platformAccount.value
      ? `${platformAccountEmail.value}（ID ${platformAccount.value}）`
      : ''
  );
  const loading = ref(false);
  const { loading: refreshingCache, run: runCacheRefresh } = useAsyncAction(message);
  const error = ref('');
  const view = ref('overview');
  const navigationOpen = ref(false);
  const navigationViewport = window.matchMedia('(max-width: 768px)');
  const narrowNavigation = ref(navigationViewport.matches);
  function handleNavigationViewportChange(event: MediaQueryListEvent) {
    narrowNavigation.value = event.matches;
    if (!event.matches) navigationOpen.value = false;
  }
  function closeNavigation() {
    if (!navigationOpen.value) return;
    navigationOpen.value = false;
    (
      document.querySelector('.navigation-toggle') as HTMLElement | null
    )?.focus();
  }
  function toggleNavigation() {
    navigationOpen.value = !navigationOpen.value;
    if (navigationOpen.value) {
      nextTick(() =>
        (
          document.querySelector(
            '.platform-navigation .el-menu-item'
          ) as HTMLElement | null
        )?.focus()
      );
    }
  }
  const tenants = ref<Tenant[]>([]);
  const invitations = ref<Invitation[]>([]);
  const bindings = ref<EntryBinding[]>([]);
  const bindingTenantId = ref(0);
  const bindingLoadState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
  const entitlementTarget = ref<Tenant | null>(null);
  const entitlementsPanel = ref<InstanceType<typeof TenantEntitlementsPanel> | null>(null);
  const operators = ref<Operator[]>([]);
  const roles = ref<PlatformRole[]>([]);
  const audits = ref<AuditEvent[]>([]);
  const auditPageSize = 20;
  const auditPage = ref(1);
  const auditTotal = ref(0);
  const auditLoadState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
  const auditKeyword = ref('');
  const auditOutcome = ref<'' | 'success' | 'non-success'>('');
  const auditTimeRange = ref<[Date, Date] | null>(null);
  const auditFilters = ref<NonNullable<Parameters<typeof api.audit>[2]>>({});
  const auditFiltered = computed(() => Object.values(auditFilters.value).some(Boolean));
  function applyAuditFilters() {
    auditFilters.value = {
      keyword: auditKeyword.value.trim() || undefined,
      outcome: auditOutcome.value || undefined,
      from: auditTimeRange.value?.[0].toISOString(),
      until: auditTimeRange.value?.[1].toISOString(),
    };
    auditPage.value = 1;
    void loadView();
  }
  function resetAuditFilters() {
    auditKeyword.value = '';
    auditOutcome.value = '';
    auditTimeRange.value = null;
    applyAuditFilters();
  }
  const storage = ref<StorageSnapshot>({
    accounts: [],
    spaces: [],
    routes: [],
    purposes: [],
  });
  const storageOptionsLoading = ref(false);
  type StorageSection = keyof typeof platformStoragePages;
  const owner = ref<TenantOwner | null>(null);
  let viewRequest = 0;
  const provisionDialog = ref(false);
  const initialAuthorizationRoleId = ref<number>();
  const roleAuthorizationPreviewOpen = ref(false);
  const platformPermissions = ref<string[]>([]);
  const platformAuthorizationSource = ref<'legacy' | 'direct'>('legacy');
  const apiAccess = ref<PlatformApiAccess[]>([]);
  const platformMenu = ref<MenuInstance>();
  const platformNavigationLinks = ref(new Map<string, PlatformNavigationLink>());
  const platformMenuPresentation = ref<PlatformMenuPresentation[]>([]);
  const developerCacheAvailable = ref(false);
  const menuGroupsByKey = computed(() => new Map(
    platformMenuPresentation.value
      .filter((item) => item.route_path === null)
      .map((item) => [item.key, item])
  ));
  const menuPagesByView = computed(() => new Map(
    platformMenuPresentation.value.flatMap((item) => {
      const prefix = '/platform/#/';
      return item.route_path?.startsWith(prefix) ? [[item.route_path.slice(prefix.length), item] as const] : [];
    })
  ));

  const activeEmbeddedLink = computed(() => {
    const link = platformNavigationLinks.value.get(view.value);
    return link?.navigation_mode === 'iframe' ? link : undefined;
  });
  const navigationIcon = (item: string) =>
    resolveMenuIcon(platformNavigationLinks.value.get(item)?.icon ?? menuPagesByView.value.get(item)?.icon)
    ?? navigationIcons[item];
  const navigationLabel = (item: string) =>
    platformNavigationLinks.value.get(item)?.name ?? menuPagesByView.value.get(item)?.name ?? labels[item];
  const accessRevision = ref(0);
  const tenantDetail = ref<TenantProfile | null>(null);
  const tenantDetailVisible = ref(false);
  const roleDialog = ref(false);
  const operatorDialog = ref(false);
  const operatorRoleDialog = ref(false);
  const assigningOperator = ref<Operator | null>(null);
  const operatorRoleSelection = ref<number[]>([]);
  const operatorRoleReason = ref('');
  const overviewTenantTotal = ref<number | null>(null);
  const overviewOperatorTotal = ref<number | null>(null);
  const tenantPage = ref(1);
  const tenantTotal = ref(0);
  const operatorPage = ref(1);
  const operatorTotal = ref(0);
  const rolePage = ref(1);
  const roleTotal = ref(0);
  const diagnosticLoading = ref(false);
  const backupCenter = ref<OpsBackupCenterSnapshot | null>(null);
  let backupCenterRequest = 0;
  let providerQualificationsRequest = 0;
  const backupCenterLoading = ref(false);
  const opsErrors = ref<Record<string, string>>({});
  const upgradeReadiness = ref<OpsUpgradeReadinessSnapshot | null>(null);
  const upgradeReadinessLoading = ref(false);
  const upgradeCenter = ref<OpsUpgradeCenterSnapshot | null>(null);
  const upgradeCenterLoading = ref(false);
  const upgradeSubmitting = ref(false);
  const providerQualifications = ref<ProviderQualificationSnapshot | null>(
    null
  );
  const providerQualificationsLoading = ref(false);
  const navigationChecking = ref(false);
  const navigationError = ref('');
  let navigationRequest = 0;
  let requestedSessionInfo = 0;
  let appliedSessionInfo = 0;
  let navigationSession: AbortController | undefined;
  const stopPlatformSessionSync = onPlatformSessionChange((present) => {
    navigationRequest += 1;
    navigationSession?.abort();
    navigationChecking.value = false;
    navigationError.value = '';
    if (!present) error.value = '';
    authenticated.value = present;
    platformPermissions.value = [];
    platformAuthorizationSource.value = 'legacy';
    apiAccess.value = [];
    accessRevision.value += 1;
    clearProtectedData();
    platformAccount.value = '';
    platformAccountEmail.value = '';
    tenants.value = [];
    invitations.value = [];
    bindings.value = [];
    bindingLoadState.value = 'idle';
    entitlementTarget.value = null;
    operators.value = [];
    roles.value = [];
    audits.value = [];
    auditPage.value = 1;
    auditTotal.value = 0;
    auditLoadState.value = 'idle';
    storage.value = { accounts: [], spaces: [], routes: [], purposes: [] };
    provisionDialog.value = false;
    view.value = 'overview';
    bindingTenantId.value = 0;
    backupCenterRequest += 1;
    providerQualificationsRequest += 1;
    backupCenter.value = null;
    upgradeReadiness.value = null;
    upgradeCenter.value = null;
    providerQualifications.value = null;
    opsRuntime.dispose();
  });
  const canApi = (method: string, path: string) =>
    allowsPlatformApi(apiAccess.value, method, path);
  const canUseEndpoints = (endpoints: readonly (readonly [string, string])[]) =>
    endpoints.every(([method, path]) => canApi(method, path));
  const canAssignOperatorRoles = () =>
    canUseEndpoints(platformOperatorRolesAssign.endpoints);
  const canPreviewRoleAuthorization = () =>
    platformAuthorizationSource.value === 'legacy' &&
    (view.value === platformRolesPage.view ||
      view.value === platformRoleAuthorizationPage.view) &&
    allowsRoleAuthorizationPreview(canApi);
  const canAuditRoleAuthorizationCatalog = () =>
    canPreviewRoleAuthorization() && allowsRoleAuthorizationCatalogAudit(canApi);
  watch([view, canPreviewRoleAuthorization], () => {
    roleAuthorizationPreviewOpen.value = false;
  });
  const can = (permission: string) =>
    allowsPlatformAction(apiAccess.value, permission);
  const developerModuleAccess = computed(() =>
    platformDeveloperModuleAccess(apiAccess.value)
  );
  type DeveloperSection = 'modules' | 'installations' | 'official' | 'operations' | 'diagnostics';
  const developerViews: Record<string, DeveloperSection> = {
    [platformDeveloperPage.view]: 'modules',
    [platformDeveloperPages.installations.view]: 'installations',
    [platformDeveloperPages.official.view]: 'official',
    [platformDeveloperPages.operations.view]: 'operations',
    [platformDeveloperPages.diagnostics.view]: 'diagnostics',
  };
  const isDeveloperView = (name: string) => Object.hasOwn(developerViews, name);
  const developerSection = (name: string): DeveloperSection => developerViews[name] ?? 'modules';
  const authorizedDeveloperEntrance = () =>
    [platformDeveloperPage, ...Object.values(platformDeveloperPages)]
      .find(({ view: name }) => canView(name))?.view ?? 'overview';
  function redirectLegacyDeveloper(name: string): string {
    return name === 'developer' ? authorizedDeveloperEntrance() : name;
  }
  function replaceLegacyDeveloperUrl(requested: string, destination: string) {
    if (requested === 'developer' && destination !== 'overview')
      window.history.replaceState({}, '', platformViewHash(destination));
  }
  const storageSections: Record<string, StorageSection> = {
    [platformStoragePages.accounts.view]: 'accounts',
    [platformStoragePages.spaces.view]: 'spaces',
    [platformStoragePages.routes.view]: 'routes',
  };
  const canReadStorageSection = (section: StorageSection) => {
    const [method, path] = platformStorageReadAlternatives[section][0];
    return canApi(method, path);
  };
  const canReadStorage = (section: StorageSection) =>
    platformStorageReadAlternatives[section].some(([method, path]) => canApi(method, path));
  const canCreateStorageSpace = () =>
    Object.values(platformStorageSpaceCreateActions).some(({ endpoints }) => canUseEndpoints(endpoints));
  const canChangeStorageRoute = () =>
    Object.values(platformStorageRouteUpdateActions).some(({ endpoints }) => canUseEndpoints(endpoints));
  const opsSections: Record<string, OpsConsoleSection> = {
    [platformOpsOverviewPage.view]: 'overview',
    [platformOpsMaintenancePage.view]: 'maintenance',
    [platformOpsBackupsPage.view]: 'backups',
    [platformOpsUpgradesPage.view]: 'upgrades',
    [platformOpsDiagnosticsPage.view]: 'diagnostics',
    [platformOpsProvidersPage.view]: 'providers',
  };
  const viewRequirements: Record<
    string,
    readonly (readonly [string, string])[]
  > = {
    'overview': [],
    [platformTenantsPage.view]: platformTenantsPage.endpoints,
    [platformTenantEntryBindingsPage.view]: platformTenantEntryBindingsPage.endpoints,
    [platformTenantEntitlementsPage.view]: platformTenantEntitlementsPage.endpoints,
    [platformPlansPage.view]: platformPlansPage.endpoints,
    [platformOperatorsPage.view]: platformOperatorsPage.endpoints,
    [platformRolesPage.view]: platformRolesPage.endpoints,
    [platformRoleAuthorizationPage.view]: platformRoleAuthorizationPage.endpoints,
    [platformPermissionBundlesPage.view]: platformPermissionBundlesPage.endpoints,
    [platformPermissionApisPage.view]: platformPermissionApisPage.endpoints,
    [platformPermissionMenusPage.view]: platformPermissionMenusPage.endpoints,
    [platformTenantMenusPage.view]: platformTenantMenusPage.endpoints,
    [platformOpsOverviewPage.view]: platformOpsOverviewPage.endpoints,
    [platformOpsMaintenancePage.view]: platformOpsMaintenancePage.endpoints,
    [platformOpsBackupsPage.view]: platformOpsBackupsPage.endpoints,
    [platformOpsProvidersPage.view]: platformOpsProvidersPage.endpoints,
    [platformDeveloperPage.view]: platformDeveloperPage.endpoints,
    ...Object.fromEntries(Object.values(platformDeveloperPages).map((page) => [
      page.view, page.endpoints,
    ])),
    [platformAuditPage.view]: platformAuditPage.endpoints,
  };
  const canView = (name: string) => {
    if (name === platformPermissionBundlesPage.view && platformAuthorizationSource.value === 'direct')
      return false;
    if (name === platformDeveloperCachePage.view)
      return developerCacheAvailable.value && canUseEndpoints(platformDeveloperCachePage.endpoints);
    if (name === platformDeveloperPages.operations.view)
      return developerModuleAccess.value.canInstall
        || developerModuleAccess.value.canUpdate
        || developerModuleAccess.value.canInstallOfficial
        || developerModuleAccess.value.canUpdateOfficial
        || canApi(...platformModuleTaskRead.endpoints[0]);
    if (name.startsWith('link/'))
      return platformNavigationLinks.value.get(name)?.navigation_mode === 'iframe';
    if (Object.hasOwn(storageSections, name))
      return canReadStorage(storageSections[name]!);
    const alternateReadPage = [
      platformOpsUpgradesPage,
      platformOpsDiagnosticsPage,
    ].find((page) => page.view === name);
    if (alternateReadPage)
      return alternateReadPage.readAlternatives.some(
        ({ endpoints: [[method, path]] }) => canApi(method, path)
      );
    return (
      Object.hasOwn(viewRequirements, name) &&
      canUseEndpoints(viewRequirements[name]!)
    );
  };
  const navigationIcons: Record<string, Component> = {
    tenants: House,
    endpoints: Connection,
    modules: Box,
    plans: Tickets,
    operators: User,
    roles: UserFilled,
    'role-permissions': Key,
    'permission-bundles': Collection,
    'permission-apis': Connection,
    'permission-menus': List,
    'tenant-menus': List,
    'storage-accounts': User,
    'storage-spaces': FolderOpened,
    'storage-routes': Guide,
    ops: DataAnalysis,
    maintenance: Calendar,
    backups: Collection,
    upgrades: Upload,
    diagnostics: Monitor,
    providers: Switch,
    audit: Document,
    'developer/modules': Box,
    'developer/installations': SetUp,
    'developer/official': Collection,
    'developer/operations': Upload,
    'developer/diagnostics': Monitor,
    'developer/cache': Monitor,
  };

  const navigationGroups = [
    {
      key: platformTenancyNavigation.id,
      sourceKey: platformTenancyNavigation.key,
      title: platformTenancyNavigation.label,
      icon: House,
      items: [
        platformTenantsPage.view,
        platformTenantEntryBindingsPage.view,
        platformPlansPage.view,
        platformTenantEntitlementsPage.view,
      ],
    },
    {
      key: organizationAccessNavigation.id,
      sourceKey: organizationAccessNavigation.key,
      title: organizationAccessNavigation.label,
      icon: Lock,
      items: [
        platformOperatorsPage.view,
        platformRolesPage.view,
        platformRoleAuthorizationPage.view,
        platformPermissionBundlesPage.view,
        platformPermissionApisPage.view,
        platformPermissionMenusPage.view,
        platformTenantMenusPage.view,
      ],
    },
    {
      key: platformStorageNavigation.id,
      sourceKey: platformStorageNavigation.key,
      title: platformStorageNavigation.label,
      icon: FolderOpened,
      items: [
        ...Object.values(platformStoragePages).map((page) => page.view),
        platformOpsProvidersPage.view,
      ],
    },
    {
      key: platformOperationsNavigation.id,
      sourceKey: platformOperationsNavigation.key,
      title: platformOperationsNavigation.label,
      icon: Operation,
      items: [
        platformOpsOverviewPage.view,
        platformOpsMaintenancePage.view,
        platformOpsDiagnosticsPage.view,
        platformOpsBackupsPage.view,
        platformOpsUpgradesPage.view,
        platformAuditPage.view,
      ],
    },
    {
      key: platformDeveloperNavigation.id,
      sourceKey: platformDeveloperNavigation.key,
      title: platformDeveloperNavigation.label,
      icon: Tools,
      items: [
        platformDeveloperPages.installations.view,
        platformDeveloperPages.official.view,
        platformDeveloperPages.operations.view,
        platformDeveloperPage.view,
        platformDeveloperPages.diagnostics.view,
        platformDeveloperCachePage.view,
      ],
    },
  ];
  const mergedCompanionViews: Record<string, string> = {
    [platformOpsMaintenancePage.view]: platformOpsOverviewPage.view,
    [platformDeveloperPages.operations.view]: platformDeveloperPages.official.view,
    [platformDeveloperPages.diagnostics.view]: platformDeveloperPage.view,
  };
  const visibleNavigationGroups = computed(() => {
    const groups = navigationGroups.map((group) => {
      const settings = menuGroupsByKey.value.get(group.sourceKey);
      const items: string[] = group.items
        .filter((item) => {
          if (!canView(item) || menuPagesByView.value.get(item)?.is_show === false) {
            return false;
          }
          const primary = mergedCompanionViews[item];
          if (primary && canView(primary) && menuPagesByView.value.get(primary)?.is_show !== false) {
            return false;
          }
          return true;
        })
        .sort((left, right) =>
          (menuPagesByView.value.get(left)?.sort_order ?? 99) -
          (menuPagesByView.value.get(right)?.sort_order ?? 99)
        );
      return { ...group, title: settings?.name ?? group.title, icon: resolveMenuIcon(settings?.icon) ?? group.icon, items, settings };
    }).sort((left, right) => (left.settings?.sort_order ?? 0) - (right.settings?.sort_order ?? 0));
    const links = { key: 'navigation-links', sourceKey: '', title: '链接', icon: Connection, items: [] as string[] };
    for (const [item, link] of platformNavigationLinks.value) {
      const group = groups.find((entry) => entry.sourceKey === link.parent_key);
      (group ?? links).items.push(item);
    }
    return [...groups.filter((group) => group.settings?.is_show !== false), links]
      .filter((group) => group.items.length);
  });
  function locationView(): string {
    const hash = window.location.hash.replace(/^#\/?/, '');
    const path = window.location.pathname
      .replace(/^\/platform\/?/, '')
      .replace(/\/$/, '');
    const name = hash || path || 'overview';
    return (
      (
        {
          owners: platformTenantsPage.view,
          governance: platformRoleAuthorizationPage.view,
          storage: platformStoragePages.accounts.view,
          upgrade: 'upgrades',
        } as Record<string, string>
      )[name] || name
    );
  }
  function clearProtectedData() {
    developerCacheAvailable.value = false;
    platformNavigationLinks.value.clear();
    platformMenuPresentation.value = [];
    viewRequest += 1;
    overviewTenantTotal.value = null;
    overviewOperatorTotal.value = null;
    storageOptionsLoading.value = false;
    roles.value = [];
    operators.value = [];
    tenants.value = [];
    entitlementTarget.value = null;
    bindings.value = [];
    audits.value = [];
    storage.value = { accounts: [], spaces: [], routes: [], purposes: [] };
    tenantDetail.value = null;
    tenantDetailVisible.value = false;
    roleAuthorizationPreviewOpen.value = false;
    provisionDialog.value = false;
    clearInvitations();
    bindingDialog.value = false;
    roleDialog.value = false;
    operatorDialog.value = false;
    operatorRoleDialog.value = false;
    assigningOperator.value = null;
    operatorRoleSelection.value = [];
    operatorRoleReason.value = '';
    backupCenter.value = null;
    upgradeReadiness.value = null;
    upgradeCenter.value = null;
    providerQualifications.value = null;
    opsRuntime.dispose();
  }
  const opsRuntime = createOpsConsoleRuntime({
    transport: createPlatformOpsTransport(),
    providers: [
      {
        key: 'peanut.paired-db-files',
        backup: true,
        restoreTargets: ['isolated-new-target'],
      },
    ],
    maintenanceReasons: [
      'planned-upgrade',
      'database-maintenance',
      'security-maintenance',
    ],
    logSources: ['platform.audit'],
    canRead: () => can('platform.ops.read'),
    canBackup: () => canApi(...platformOpsBackupCreate.endpoints[0]),
    canRestore: () => canApi(...platformOpsRestoreVerify.endpoints[0]),
    canMaintain: () => canUseEndpoints(platformOpsMaintenanceSchedule.endpoints),
    canReadMaintenance: () => canApi(...platformOpsMaintenancePage.endpoints[0]),
    canCloseMaintenance: () => canUseEndpoints(platformOpsMaintenanceClose.endpoints),
    canReadTask: () => canApi(...platformOpsTaskRead.endpoints[0]),
    canReadLogs: () => can(platformOpsLogs.key),
  });
  const maintenanceNotice = computed(() => {
    const state = opsRuntime.state;
    if (!state.maintenanceLoaded)
      return state.loading ? '正在读取维护窗口…' : '维护窗口状态未知，请刷新后确认。';
    const window = state.maintenance;
    if (window?.state === 'scheduled') return `已安排维护窗口：${window.startsAt} 至 ${window.endsAt}`;
    if (window?.state === 'active') return `维护窗口进行中，至 ${window.endsAt}`;
    return window ? '维护窗口已关闭。' : '当前未安排维护窗口。';
  });
  provide(opsConsoleRuntimeKey, opsRuntime);
  const credentials = reactive({ email: '', password: '' });
  const provision = reactive({
    tenant_code: '',
    tenant_name: '',
    owner_email: '',
    owner_display_name: '',
    expires_in_hours: 72,
  });
  const provisionFormRef = ref<FormInstance>();
  const provisionError = ref('');
  const requiredTextRule = (label: string, max: number) => ({
    validator: (
      _rule: unknown,
      value: string,
      callback: (error?: Error) => void
    ) => {
      const length = Array.from(String(value ?? '').trim()).length;
      callback(
        length < 1 || length > max
          ? new Error(`${label}不能为空且最多 ${max} 个字`)
          : undefined
      );
    },
    trigger: 'blur',
  });
  const provisionRules: FormRules = {
    tenant_code: [
      { required: true, message: '请输入租户编码', trigger: 'blur' },
      {
        pattern: /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/,
        message: '租户编码须以小写字母开头，只能使用小写字母、数字和连字符',
        trigger: 'blur',
      },
      { max: 64, message: '租户编码最多 64 位', trigger: 'blur' },
    ],
    tenant_name: [requiredTextRule('租户名称', 160)],
    owner_email: [
      { required: true, message: '请输入所有者邮箱', trigger: 'blur' },
      { type: 'email', message: '请输入有效的所有者邮箱', trigger: 'blur' },
      { max: 255, message: '所有者邮箱最多 255 位', trigger: 'blur' },
    ],
    owner_display_name: [requiredTextRule('所有者显示名', 120)],
    expires_in_hours: [
      {
        validator: (
          _rule: unknown,
          value: number,
          callback: (error?: Error) => void
        ) => {
          callback(
            !Number.isInteger(value) || value < 1 || value > 720
              ? new Error('邀请有效期须为 1～720 小时的整数')
              : undefined
          );
        },
        trigger: 'change',
      },
    ],
  };
  const invitationDrawer = ref(false);
  const invitationTenant = ref<Tenant | null>(null);
  const invitationLoading = ref(false);
  const invitationBusy = ref(false);
  const invitationError = ref('');
  const invitationManualLink = ref('');
  const bindingDialog = ref(false);
  function openBindingDialog() {
    error.value = '';
    bindingDialog.value = true;
  }
  const inviteForm = reactive({
    owner_email: '',
    owner_display_name: '',
    expires_in_hours: 72,
  });
  const bindingForm = reactive({
    host: '',
    client_key: 'admin-web',
    change_reason: '',
  });
  const operatorForm = reactive({
    email: '',
    display_name: '',
    initial_password: '',
  });
  const roleForm = reactive({ key: '', name: '', description: '' });
  const labels: Record<string, string> = {
    'overview': '概览',
    [platformOpsOverviewPage.view]: platformOpsOverviewPage.label,
    [platformOpsMaintenancePage.view]: platformOpsMaintenancePage.label,
    [platformOpsBackupsPage.view]: platformOpsBackupsPage.label,
    [platformOpsUpgradesPage.view]: platformOpsUpgradesPage.label,
    [platformOpsDiagnosticsPage.view]: platformOpsDiagnosticsPage.label,
    [platformOpsProvidersPage.view]: platformOpsProvidersPage.label,
    [platformTenantsPage.view]: platformTenantsPage.label,
    [platformTenantEntryBindingsPage.view]: platformTenantEntryBindingsPage.label,
    [platformTenantEntitlementsPage.view]: platformTenantEntitlementsPage.label,
    [platformPlansPage.view]: platformPlansPage.label,
    [platformDeveloperPage.view]: platformDeveloperPage.label,
    ...Object.fromEntries(Object.values(platformDeveloperPages).map((page) => [
      page.view, page.label,
    ])),
    [platformDeveloperCachePage.view]: platformDeveloperCachePage.label,
    [platformStoragePages.accounts.view]: platformStoragePages.accounts.label,
    [platformStoragePages.spaces.view]: platformStoragePages.spaces.label,
    [platformStoragePages.routes.view]: platformStoragePages.routes.label,
    [platformOperatorsPage.view]: platformOperatorsPage.label,
    [platformRolesPage.view]: platformRolesPage.label,
    [platformRoleAuthorizationPage.view]: platformRoleAuthorizationPage.label,
    [platformPermissionBundlesPage.view]: platformPermissionBundlesPage.label,
    [platformPermissionApisPage.view]: platformPermissionApisPage.label,
    [platformPermissionMenusPage.view]: platformPermissionMenusPage.label,
    [platformTenantMenusPage.view]: platformTenantMenusPage.label,
    [platformAuditPage.view]: platformAuditPage.label,
  };
  const panelHeaderViews = new Set<string>([
    platformPlansPage.view,
    platformPermissionBundlesPage.view,
    platformPermissionApisPage.view,
    platformPermissionMenusPage.view,
    platformTenantMenusPage.view,
  ]);
  const pageDescriptions: Record<string, string> = {
    overview: '查看本实例的租户规模、平台操作员和当前可访问的功能。',
    [platformTenantsPage.view]: '查看租户资料并管理租户的创建、启用、暂停和关闭。',
    [platformTenantEntryBindingsPage.view]: '按租户管理域名和客户端绑定，决定请求进入哪个租户。',
    [platformTenantEntitlementsPage.view]: '查看每个租户的全部许可证、各自的有效期和合并后的授权菜单。',
    [platformStoragePages.accounts.view]: '查看实例配置的存储供应商账号及其启用状态。',
    [platformStoragePages.spaces.view]: '查看各存储账号下的 Bucket 或目录、访问方式和状态。',
    [platformStoragePages.routes.view]: '设置各上传用途的目标存储空间，变更适用于后续上传的文件。',
    [platformOperatorsPage.view]: '管理平台操作员账号，分配平台角色并调整账号状态。',
    [platformRolesPage.view]: '维护平台角色的基本信息、稳定标识和状态。',
    [platformRoleAuthorizationPage.view]: '按归属筛选平台或租户角色，查看和分配角色可使用的菜单。',
    [platformAuditPage.view]: '按时间、操作结果或请求 ID 检索追踪平台治理与运维事件。',
    [platformDeveloperPage.view]: '查看本机模块源码合同、路由、权限、打包预览及编译与注册阶段证据。',
    [platformDeveloperPages.installations.view]: '查看已安装模块的版本、依赖和引用套餐数。可在套餐管理中选择模块提供的菜单。',
    [platformDeveloperPages.official.view]: '按发行渠道查看官方模块、可用更新和任务进度。',
    [platformDeveloperPages.operations.view]: '提交固定模块包的安装或升级任务，并按任务编号查询结果。',
    [platformDeveloperPages.diagnostics.view]: '查看模块源码发现、注册和生成 API 各阶段的运行证据。',
    [platformDeveloperCachePage.view]: '查看源码登记的缓存键模板、数据依赖和失效规则。',
  };
  const title = computed(() => navigationLabel(view.value));
  const mainContent = ref<{ $el: HTMLElement } | null>(null);
  watch(view, (next) => {
    if (next !== platformTenantEntitlementsPage.view) entitlementTarget.value = null;
    clearInvitations();
    bindingDialog.value = false;
    mainContent.value?.$el.scrollTo(0, 0);
  }, { flush: 'post' });
  const bindingTenantNames = computed(
    () => new Map(tenants.value.map((tenant) => [tenant.id, tenant.display_name]))
  );
  const bindingTenant = computed(() =>
    tenants.value.find((tenant) => tenant.id === bindingTenantId.value)
  );
  function filterBindings(id: number) {
    bindingTenantId.value = id;
    void loadView();
  }
  const latestUpgrade = computed(() => upgradeCenter.value?.tasks[0] || null);
  const activeUpgrade = computed(() =>
    ['queued', 'running'].includes(latestUpgrade.value?.status || '')
  );
  function statusType(status: string) {
    return status === 'active' || status === 'enabled'
      ? 'success'
      : status === 'suspended'
      ? 'warning'
      : status === 'closed' || status === 'disabled'
      ? 'danger'
      : 'info';
  }
  function statusLabel(status: string) {
    return (
      (
        {
          active: '正常',
          enabled: '已启用',
          not_enabled: '未开通',
          provisioning: '待配置',
          pending: '待接受',
          pending_delivery: '待投递',
          delivered: '已投递',
          accepted: '已接受',
          revoked: '已撤销',
          expired: '已过期',
          suspended: '已暂停',
          disabled: '已停用',
          closed: '已关闭',
          archived: '已归档',
          queued: '排队中',
          running: '执行中',
          succeeded: '已完成',
          dead: '失败',
          cancelled: '已取消',
        } as Record<string, string>
      )[status] || status
    );
  }
  function clientLabel(client: string) {
    return (
      (
        { 'admin-web': '管理端网页', 'member-api': '会员接口' } as Record<
          string,
          string
        >
      )[client] || client
    );
  }
  function formatBackupAge(seconds: number) {
    const safeSeconds = Math.max(0, Math.floor(seconds));
    const minutes = Math.floor(safeSeconds / 60);
    if (minutes < 1) return `${safeSeconds} 秒`;
    const hours = Math.floor(minutes / 60);
    if (hours < 1) return `${minutes} 分钟`;
    const days = Math.floor(hours / 24);
    return days < 1 ? `${hours} 小时` : `${days} 天`;
  }
  function opsReason(code: string) {
    return (
      (
        {
          SOURCE_IDENTITY_UNKNOWN:
            '当前为源码运行，未提供可验证发行身份。健康、维护与日志可独立使用；升级需先固定来源与目标。',
          UPGRADE_TARGET_NOT_STAGED: '尚未配置固定升级目标。',
          UPGRADE_SOURCE_APPLICATION_MANIFEST_REQUIRED:
            '当前应用尚未提供升级来源清单。',
          UPGRADE_REPOSITORY_DIRTY: '源码存在未提交变更，暂不具备升级条件。',
        } as Record<string, string>
      )[code] || code
    );
  }
  function readinessLabel(state: OpsUpgradeReadinessState) {
    return (
      {
        ready: '已就绪',
        blocked: '已阻塞',
        configuration_required: '待配置',
      } as Record<OpsUpgradeReadinessState, string>
    )[state];
  }
  function readinessType(state: OpsUpgradeReadinessState) {
    return state === 'ready'
      ? 'success'
      : state === 'blocked'
      ? 'danger'
      : 'warning';
  }
  function upgradeStepLabel(step: string) {
    return (
      (
        {
          preflight: '静态预检',
          backup: '新鲜配对备份',
          restore_verification: '隔离恢复验证',
          maintenance: '维护门禁',
          deployment: '部署与迁移',
          smoke: 'Runtime smoke',
          recovery_pointer: '恢复指针',
          completed: '已完成',
        } as Record<string, string>
      )[step] || step
    );
  }
  function message(cause: unknown) {
    return cause instanceof Error ? cause.message : '请求失败，请稍后重试';
  }
  async function run(action: () => Promise<unknown>, success: string) {
    loading.value = true;
    error.value = '';
    try {
      await action();
      ElMessage.success(success);
      await loadSessionInfo();
      await loadView();
    } catch (cause) {
      if (hasPlatformSession()) error.value = message(cause);
    } finally {
      loading.value = false;
    }
  }
  async function readSelectionPages<T>(
    read: (page: number) => Promise<{ lists: T[]; count: number }>
  ): Promise<T[]> {
    const first = await read(1);
    const items = [...first.lists];
    const pages = Math.ceil(first.count / 100);
    for (let page = 2; page <= pages; page += 1) {
      const next = await read(page);
      if (next.count !== first.count || !next.lists.length)
        throw new Error('目录在读取期间变化，请刷新后重试');
      items.push(...next.lists);
    }
    if (items.length !== first.count)
      throw new Error('目录未完整加载，已停止编辑');
    return items;
  }
  const loadRoleAuthorizationPreviewDirectory = (signal: AbortSignal) =>
    readRoleAuthorizationPreviewDirectory(
      api, canPreviewRoleAuthorization, signal,
      canApi(...platformPermissionMenusPage.endpoints[0])
        ? () => platformMenuApiBindings.tree(signal, true)
        : undefined
    );
  async function loadTenants(
    isCurrent: () => boolean = () => true,
    all = true
  ) {
    if (!canApi(...platformTenantsPage.endpoints[0])) return;
    if (all) {
      const rows = await readSelectionPages((page) => api.tenants(page));
      if (!isCurrent()) return;
      tenants.value = rows;
      tenantTotal.value = rows.length;
    } else {
      const result = await api.tenants(tenantPage.value);
      if (!isCurrent()) return;
      tenants.value = result.lists;
      tenantTotal.value = result.count;
    }
  }
  async function loadSessionInfo(isCurrent = () => true, signal?: AbortSignal) {
    const request = ++requestedSessionInfo;
    const info = await api.sessionInfo(signal);
    if (!isCurrent() || request < appliedSessionInfo) return;
    appliedSessionInfo = request;
    const fingerprint = (items: PlatformApiAccess[]) =>
      items
        .map((item) => item.method + ' ' + item.path)
        .sort()
        .join('\n');
    if (
      fingerprint(apiAccess.value) !== fingerprint(info.api_access) ||
      platformAccount.value !== info.account_id
    ) {
      clearProtectedData();
      accessRevision.value += 1;
    }
    platformAccount.value = info.account_id;
    platformAccountEmail.value = info.account_email ?? '';
    platformPermissions.value = info.permissions;
    platformAuthorizationSource.value = info.authorization_source;
    apiAccess.value = info.api_access;
    developerCacheAvailable.value = info.navigation.includes(
      '/platform/' + platformViewHash(platformDeveloperCachePage.view)
    );
    platformNavigationLinks.value = new Map(
      info.navigation_links.map((link) => ['link/' + link.key, link])
    );
    platformMenuPresentation.value = info.menu_presentation;
    if (!canView(view.value)) {
      view.value = 'overview';
      window.history.replaceState({}, '', platformViewHash(view.value));
    }
  }
  async function loadBackupCenter(page = 1) {
    if (!canApi(...platformOpsBackupsPage.endpoints[0])) return;
    const current = ++backupCenterRequest;
    backupCenterLoading.value = true;
    opsErrors.value.backups = '';
    try {
      const snapshot = await api.backupCenter(page);
      if (current === backupCenterRequest) backupCenter.value = snapshot;
    } catch (cause) {
      if (current !== backupCenterRequest) return;
      opsErrors.value.backups = message(cause);
      if (!hasPlatformSession()) authenticated.value = false;
    } finally {
      if (current === backupCenterRequest) backupCenterLoading.value = false;
    }
  }
  async function loadUpgradeReadiness() {
    if (!canApi(...platformOpsUpgradeReadiness.endpoints[0])) return;
    const access = accessRevision.value;
    upgradeReadinessLoading.value = true;
    opsErrors.value.readiness = '';
    try {
      const result = await api.upgradeReadiness();
      if (access === accessRevision.value) upgradeReadiness.value = result;
    } catch (cause) {
      if (access !== accessRevision.value) return;
      opsErrors.value.readiness = message(cause);
      if (!hasPlatformSession()) authenticated.value = false;
    } finally {
      upgradeReadinessLoading.value = false;
    }
  }
  async function loadUpgradeCenter() {
    if (!canApi(...platformOpsUpgradeHistory.endpoints[0])) return;
    const access = accessRevision.value;
    upgradeCenterLoading.value = true;
    opsErrors.value.upgrades = '';
    try {
      const result = await api.upgradeCenter();
      if (access === accessRevision.value) upgradeCenter.value = result;
    } catch (cause) {
      if (access !== accessRevision.value) return;
      opsErrors.value.upgrades = message(cause);
      if (!hasPlatformSession()) authenticated.value = false;
    } finally {
      upgradeCenterLoading.value = false;
    }
  }
  async function loadProviderQualifications(page = 1) {
    if (!canApi(...platformOpsProvidersPage.endpoints[0])) return;
    const current = ++providerQualificationsRequest;
    providerQualificationsLoading.value = true;
    opsErrors.value.providers = '';
    try {
      const snapshot = await api.providerQualifications(page);
      if (current === providerQualificationsRequest)
        providerQualifications.value = snapshot;
    } catch (cause) {
      if (current !== providerQualificationsRequest) return;
      opsErrors.value.providers = message(cause);
      if (!hasPlatformSession()) authenticated.value = false;
    } finally {
      if (current === providerQualificationsRequest)
        providerQualificationsLoading.value = false;
    }
  }
  async function loadOpsView(section: string) {
    const canReadMaint = canApi(...platformOpsMaintenancePage.endpoints[0]);
    if (section === platformOpsOverviewPage.view) {
      await opsRuntime.load('all');
    } else if (section === platformOpsMaintenancePage.view)
      await opsRuntime.load('maintenance');
    else if (section === platformOpsBackupsPage.view)
      await Promise.all([
        loadBackupCenter(),
        canReadMaint ? opsRuntime.load('maintenance') : Promise.resolve(),
      ]);
    else if (section === platformOpsUpgradesPage.view)
      await Promise.all([
        loadUpgradeReadiness(),
        loadUpgradeCenter(),
        canReadMaint ? opsRuntime.load('maintenance') : Promise.resolve(),
      ]);
    else if (
      section === platformOpsDiagnosticsPage.view &&
      canApi(...platformOpsLogs.endpoints[0])
    )
      await opsRuntime.loadLogs();
    else if (section === platformOpsProvidersPage.view)
      await loadProviderQualifications();
  }
  async function readStorageSection(
    section: StorageSection
  ): Promise<Partial<StorageSnapshot>> {
    if (canReadStorageSection(section)) {
      if (section === 'accounts') return api.storageAccounts();
      if (section === 'spaces') return api.storageSpaces();
      return api.storageRoutes();
    }
    if (!canApi(...platformStorageReadAlternatives[section][1]))
      throw new Error('缺少读取此存储目录的权限');
    const snapshot = await api.storageSnapshot();
    return { [section]: snapshot[section] };
  }
  async function loadStorageRouteOptions(visible: boolean) {
    if (
      !visible ||
      storageOptionsLoading.value ||
      !canChangeStorageRoute()
    )
      return;
    const request = viewRequest;
    storageOptionsLoading.value = true;
    try {
      const result = await readStorageSection('spaces');
      if (request === viewRequest && view.value === platformStoragePages.routes.view)
        storage.value.spaces = result.spaces || [];
    } catch (cause) {
      if (request === viewRequest && hasPlatformSession()) error.value = message(cause);
    } finally {
      storageOptionsLoading.value = false;
    }
  }
  async function loadView() {
    if (!canView(view.value)) {
      error.value = '当前账号无权访问此页面';
      return;
    }
    if (activeEmbeddedLink.value) {
      viewRequest += 1;
      loading.value = false;
      error.value = '';
      return;
    }
    const request = ++viewRequest;
    const requestedView = view.value;
    const isCurrentRequest = () =>
      request === viewRequest && requestedView === view.value;
    if (opsSections[requestedView]) {
      loading.value = true;
      error.value = '';
      try {
        await loadOpsView(requestedView);
      } finally {
        if (request === viewRequest) loading.value = false;
      }
      return;
    }
    loading.value = true;
    error.value = '';
    if (requestedView === platformTenantEntryBindingsPage.view) {
      bindingLoadState.value = 'loading';
      bindings.value = [];
    } else if (requestedView === platformAuditPage.view) {
      auditLoadState.value = 'loading';
      audits.value = [];
      auditTotal.value = 0;
    }
    try {
      if (requestedView === 'overview') {
        await Promise.all([
          canApi(...platformTenantsPage.endpoints[0])
            ? api.tenants(1, 1).then((result) => {
                if (isCurrentRequest()) overviewTenantTotal.value = result.count;
              })
            : Promise.resolve(),
          canApi(...platformOperatorsPage.endpoints[0])
            ? api.operators(1, 1).then((result) => {
                if (isCurrentRequest()) overviewOperatorTotal.value = result.count;
              })
            : Promise.resolve(),
        ]);
      } else if (requestedView === platformTenantsPage.view) {
        await loadTenants(isCurrentRequest, false);
      } else if (requestedView === platformTenantEntryBindingsPage.view) {
        await loadTenants(isCurrentRequest);
        if (!isCurrentRequest()) return;
        if (!bindingTenant.value) bindingTenantId.value = 0;
        const tenantId = bindingTenantId.value;
        const bindingData = await api.entryBindings(tenantId || undefined);
        if (!isCurrentRequest() || bindingTenantId.value !== tenantId) return;
        bindings.value = bindingData;
        bindingLoadState.value = 'ready';
      } else if (requestedView === platformTenantEntitlementsPage.view) {
        await entitlementsPanel.value?.refresh();
      } else if (Object.hasOwn(storageSections, requestedView)) {
        const result = await readStorageSection(
          storageSections[requestedView]!
        );
        if (isCurrentRequest())
          storage.value = {
            accounts: [],
            spaces: [],
            routes: [],
            purposes: [],
            ...result,
          };
      } else if (requestedView === platformOperatorsPage.view) {
        const result = await api.operators(operatorPage.value);
        if (isCurrentRequest()) {
          operators.value = result.lists;
          operatorTotal.value = result.count;
        }
      } else if (requestedView === platformRolesPage.view) {
        const result = await api.roles(rolePage.value);
        if (isCurrentRequest()) {
          roles.value = result.lists;
          roleTotal.value = result.count;
        }
      } else if (requestedView === platformAuditPage.view) {
        const requestedPage = auditPage.value;
        const result = await api.audit(requestedPage, auditPageSize, auditFilters.value);
        if (!isCurrentRequest() || requestedPage !== auditPage.value) return;
        const lastPage = Math.max(1, Math.ceil(result.count / auditPageSize));
        if (requestedPage > lastPage) {
          auditPage.value = lastPage;
          await loadView();
          return;
        }
        audits.value = result.lists;
        auditTotal.value = result.count;
        auditLoadState.value = 'ready';
      }
    } catch (cause) {
      if (isCurrentRequest()) {
        if (!hasPlatformSession()) {
          authenticated.value = false;
          error.value = '';
          return;
        }
        error.value = message(cause);
        if (requestedView === platformTenantEntryBindingsPage.view)
          bindingLoadState.value = 'error';
        if (requestedView === platformAuditPage.view)
          auditLoadState.value = 'error';
      }
    } finally {
      if (request === viewRequest) loading.value = false;
    }
  }
  async function refreshCache() {
    const result = await runCacheRefresh(({ signal }) => api.refreshCache(signal));
    if (result.status === 'completed') window.location.reload();
    if (result.status === 'failed') ElMessage.error(result.error);
  }
  async function refreshView() {
    if (navigationChecking.value || navigationError.value) {
      await selectView(view.value);
      return;
    }
    try {
      await loadSessionInfo();
      await loadView();
    } catch (cause) {
      if (hasPlatformSession()) error.value = message(cause);
    }
  }
  async function downloadDiagnosticBundle() {
    if (
      !canApi(...platformOpsDiagnosticsDownload.endpoints[0]) ||
      diagnosticLoading.value
    )
      return;
    diagnosticLoading.value = true;
    error.value = '';
    try {
      const artifact = await api.downloadDiagnostics(60);
      const url = URL.createObjectURL(
        new Blob([artifact.bytes], { type: 'application/json' })
      );
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = artifact.filename;
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(url);
      ElMessage.success(
        `诊断包已校验并下载（SHA-256 ${artifact.sha256.slice(0, 12)}…）`
      );
    } catch (cause) {
      error.value = message(cause);
    } finally {
      diagnosticLoading.value = false;
    }
  }
  async function executeUpgrade() {
    if (
      !canUseEndpoints(platformOpsUpgradeExecute.endpoints) ||
      upgradeSubmitting.value ||
      activeUpgrade.value ||
      upgradeReadiness.value?.preflight.state !== 'ready' ||
      !upgradeReadiness.value?.target
    )
      return;
    try {
      await ElMessageBox.confirm(
        `将提交升级到 ${upgradeReadiness.value.target.release_key}。控制 worker 会先创建新备份并完成隔离恢复验证，再进入维护和部署。`,
        '确认执行固定升级',
        { type: 'warning' }
      );
      if (
        view.value !== platformOpsUpgradesPage.view ||
        !canApi(...platformOpsUpgradeExecute.endpoints[0])
      )
        return;
      upgradeSubmitting.value = true;
      error.value = '';
      await api.submitUpgrade();
      ElMessage.success('升级任务已提交，等待登记的 deployment-control worker');
      await loadOpsView(platformOpsUpgradesPage.view);
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    } finally {
      upgradeSubmitting.value = false;
    }
  }
  async function selectNavigation(next: string) {
    const link = platformNavigationLinks.value.get(next);
    if (!link || link.navigation_mode === 'iframe') {
      await selectView(next);
      return;
    }

    platformMenu.value?.updateActiveIndex(view.value);
    const newWindow = link.navigation_mode === 'external-new-window';
    const popup = newWindow ? window.open('', '_blank') : null;
    if (newWindow && !popup) {
      error.value = '浏览器阻止了新窗口，请允许弹出窗口后重试';
      return;
    }
    if (popup) popup.opener = null;

    let opened = false;
    try {
      await loadSessionInfo();
      const current = platformNavigationLinks.value.get(next);
      if (!current || current.navigation_mode !== link.navigation_mode) {
        error.value = '当前账号无权访问此链接，或打开方式已更改';
        return;
      }
      closeNavigation();
      if (popup) popup.location.replace(current.route_path);
      else window.location.assign(current.route_path);
      opened = true;
    } catch (cause) {
      if (hasPlatformSession()) error.value = message(cause);
    } finally {
      if (!opened) popup?.close();
    }
  }
  function showView(next: string) {
    if (next === platformAuditPage.view && view.value !== next) auditPage.value = 1;
    if (view.value !== next) {
      storageOptionsLoading.value = false;
      if (opsSections[view.value] || opsSections[next]) opsRuntime.dispose();
    }
    view.value = next;
    const hash = platformViewHash(next);
    if (window.location.hash !== hash) window.history.pushState({}, '', hash);
    closeNavigation();
  }
  async function selectView(requested: string, afterOfficialPreview = false) {
    navigationSession?.abort();
    const session = new AbortController();
    navigationSession = session;
    const request = ++navigationRequest;
    const isCurrent = () => request === navigationRequest && !session.signal.aborted;
    const next = redirectLegacyDeveloper(requested);
    const official = platformDeveloperPages.official.view;
    const hadProvisionalView = navigationChecking.value || !!navigationError.value;
    const canSwitchImmediately = !afterOfficialPreview && hasPlatformSession() && canView(next)
      && (hadProvisionalView || view.value === official || next === official);
    navigationError.value = '';
    error.value = '';
    if (canSwitchImmediately) {
      navigationChecking.value = true;
      replaceLegacyDeveloperUrl(requested, next);
      showView(next);
    }
    try {
      await loadSessionInfo(isCurrent, session.signal);
      if (!isCurrent()) return;
      navigationChecking.value = false;
      const allowedView = redirectLegacyDeveloper(requested);
      if (!canView(allowedView)) {
        window.history.replaceState({}, '', platformViewHash(view.value));
        error.value = '当前账号无权访问此页面';
        return;
      }
      if (!canSwitchImmediately || view.value !== allowedView) {
        replaceLegacyDeveloperUrl(requested, allowedView);
        showView(allowedView);
      }
      await loadView();
    } catch (cause) {
      if (!isCurrent() || !hasPlatformSession()) return;
      navigationChecking.value = false;
      if (canSwitchImmediately || hadProvisionalView) {
        window.history.replaceState({}, '', platformViewHash(view.value));
        navigationError.value = message(cause);
      } else {
        error.value = message(cause);
      }
    } finally {
      if (navigationSession === session) navigationSession = undefined;
    }
  }
  function navigateFromLocation() {
    void selectView(locationView());
  }
  function changeTenantPage(page: number) {
    tenantPage.value = page;
    void loadView();
  }
  function changeOperatorPage(page: number) {
    operatorPage.value = page;
    void loadView();
  }
  function changeRolePage(page: number) {
    rolePage.value = page;
    void loadView();
  }
  function changeAuditPage(page: number) {
    if (page === auditPage.value || auditLoadState.value === 'loading') return;
    auditPage.value = page;
    void loadView();
  }
  function selectInitialView() {
    const requestedView = locationView();
    const destination = redirectLegacyDeveloper(requestedView);
    view.value = canView(destination) ? destination : 'overview';
    replaceLegacyDeveloperUrl(requestedView, view.value);
  }
  async function login() {
    if (loading.value) return;
    loading.value = true;
    error.value = '';
    try {
      await api.login(credentials.email.trim(), credentials.password);
      credentials.password = '';
      await loadSessionInfo();
      selectInitialView();
      authenticated.value = true;
      ElMessage.success('登录成功');
      await loadView();
    } catch (cause) {
      error.value = message(cause);
    } finally {
      loading.value = false;
    }
  }
  async function logout() {
    const cleared = await api.logout();
    if (!cleared || !isPlatformSessionCurrent(cleared)) return;
    opsRuntime.dispose();
    authenticated.value = false;
    platformPermissions.value = [];
    platformAuthorizationSource.value = 'legacy';
    apiAccess.value = [];
    clearProtectedData();
    accessRevision.value += 1;
    tenants.value = [];
    backupCenter.value = null;
    upgradeReadiness.value = null;
    upgradeCenter.value = null;
    providerQualifications.value = null;
    view.value = 'overview';
  }
  async function inspectInvitation() {
    if (!invitationToken.value) return;
    loading.value = true;
    error.value = '';
    try {
      invitation.value = await api.inspectInvitation(invitationToken.value);
    } catch (cause) {
      error.value = message(cause);
    } finally {
      loading.value = false;
    }
  }
  async function acceptInvitation() {
    if (loading.value || !invitation.value || !invitationToken.value) return;
    loading.value = true;
    error.value = '';
    try {
      if (invitation.value.requires_password)
        await validateNewPassword(acceptPassword.value);
      await api.acceptInvitation(invitationToken.value, acceptPassword.value);
      invitation.value = null;
      invitationToken.value = '';
      window.history.replaceState({}, '', window.location.pathname);
      ElMessage.success('邀请已接受，请使用账户登录 Tenant');
    } catch (cause) {
      error.value = message(cause) || '接受邀请失败，请稍后重试';
    } finally {
      loading.value = false;
    }
  }
  function goToTenantLogin() {
    window.location.replace('/admin/');
  }
  function openProvisionDialog() {
    if (!can(platformTenantCreate.key)) return;
    provisionError.value = '';
    provisionFormRef.value?.clearValidate();
    provisionDialog.value = true;
  }
  async function createTenant() {
    if (loading.value || !can(platformTenantCreate.key)) return;
    provisionError.value = '';
    const valid = await provisionFormRef.value?.validate().catch(() => false);
    if (!valid) return;
    loading.value = true;
    let result: Invitation | null = null;
    try {
      result = await api.provision({ ...provision });
    } catch (cause) {
      provisionError.value = message(cause);
    } finally {
      loading.value = false;
    }
    if (!result) return;
    provisionDialog.value = false;
    Object.assign(provision, {
      tenant_code: '',
      tenant_name: '',
      owner_email: '',
      owner_display_name: '',
      expires_in_hours: 72,
    });
    try {
      await showManualInvitation(result);
      ElMessage.success('租户已创建，所有者邀请已生成');
      await loadView();
    } catch (cause) {
      error.value = message(cause);
    }
  }
  async function changeTenant(
    tenant: Tenant,
    action: keyof typeof platformTenantTransitions
  ) {
    const transition = platformTenantTransitions[action];
    const [method, path] = transition.endpoints[0];
    if (!canApi(method, path) || loading.value) return;
    try {
      await ElMessageBox.confirm(
        `确认${transition.label} ${tenant.display_name}？`,
        '确认生命周期变更',
        { type: 'warning' }
      );
      const result = await ElMessageBox.prompt('填写变更原因', '变更原因', {
        inputPattern: /\S+/,
        inputErrorMessage: '必须填写原因',
      });
      await run(
        () => api.transition(action, tenant, result.value),
        '租户状态已更新'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function showTenant(tenant: Tenant) {
    if (!canApi(...platformTenantDetail.endpoints[0])) return;
    const request = viewRequest;
    error.value = '';
    loading.value = true;
    tenantDetail.value = null;
    try {
      const detail = await api.tenantDetail(tenant.id);
      if (
        request !== viewRequest ||
        !canApi(...platformTenantDetail.endpoints[0])
      )
        return;
      tenantDetail.value = detail;
      tenantDetailVisible.value = true;
    } catch (cause) {
      if (request === viewRequest && hasPlatformSession()) error.value = message(cause);
    } finally {
      if (request === viewRequest) loading.value = false;
    }
  }
  function refreshSavedTenant(detail: TenantProfile) {
    if (!tenantDetailVisible.value || tenantDetail.value?.id !== detail.id) return;
    tenantDetail.value = detail;
    void loadView();
  }
  function takeManualInvitationLink(result: Invitation): string {
    if (!result.accept_token) return '';
    const url = new URL(import.meta.env.BASE_URL, window.location.origin);
    url.searchParams.set('invitation', result.accept_token);
    result.accept_token = undefined;
    return url.toString();
  }
  function selectInvitationLink(event: Event) {
    if (event.target instanceof HTMLInputElement) event.target.select();
  }
  async function copyInvitationLink(url: string) {
    if (!url) return;
    try {
      if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
      await navigator.clipboard.writeText(url);
      ElMessage.success('邀请链接已复制');
    } catch {
      ElMessage.error('复制失败，请选中链接手动复制');
    }
  }
  async function showManualInvitation(result: Invitation) {
    let url = takeManualInvitationLink(result);
    if (!url) return;
    try {
      await ElMessageBox.alert(
        h('div', [
          h(
            'p',
            '当前实例使用人工交付模式。该链接只显示一次，请交给租户所有者：'
          ),
          h(ElInput, {
            'modelValue': url,
            'readonly': true,
            'aria-label': '一次性邀请链接',
            'onFocus': selectInvitationLink,
            'onClick': selectInvitationLink,
          }),
          h(
            'div',
            {
              style: {
                display: 'flex',
                alignItems: 'center',
                gap: '12px',
                marginTop: '12px',
              },
            },
            [
              h(ElButton, { onClick: () => copyInvitationLink(url) }, () => '复制链接'),
              h(
                'a',
                {
                  href: url,
                  target: '_blank',
                  rel: 'noopener noreferrer',
                },
                '打开接受页面'
              ),
            ]
          ),
        ]),
        '一次性邀请链接',
        { confirmButtonText: '已记录', closeOnPressEscape: true }
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') throw cause;
    } finally {
      url = '';
    }
  }
  function canOpenInvitations() {
    return canApi(...platformTenantOwnerInvitationsPage.endpoints[1])
      || canApi(...platformTenantOwnerRead.endpoints[0])
      || canApi(...platformTenantOwnerInvitationActions.create.endpoints[0]);
  }
  function clearInvitations() {
    invitationDrawer.value = false;
    invitationTenant.value = null;
    invitationLoading.value = false;
    invitationBusy.value = false;
    invitationError.value = '';
    invitationManualLink.value = '';
    Object.assign(inviteForm, { owner_email: '', owner_display_name: '', expires_in_hours: 72 });
    invitations.value = [];
    owner.value = null;
  }
  function openInvitations(tenant: Tenant) {
    clearInvitations();
    invitationTenant.value = { ...tenant };
    invitationDrawer.value = true;
    void loadInvitations(invitationTenant.value);
  }
  async function loadInvitations(tenant: Tenant) {
    invitationLoading.value = true;
    invitationError.value = '';
    const [records, currentOwner] = await Promise.allSettled([
      canApi(...platformTenantOwnerInvitationsPage.endpoints[1])
        ? api.invitations(tenant.id).then(({ lists }) => lists)
        : Promise.resolve([]),
      canApi(...platformTenantOwnerRead.endpoints[0])
        ? api.tenantOwner(tenant.id)
        : Promise.resolve(null),
    ]);
    if (invitationTenant.value !== tenant) return;
    if (records.status === 'fulfilled')
      invitations.value = records.value.filter(({ tenant_id }) => tenant_id === tenant.id);
    if (currentOwner.status === 'fulfilled') owner.value = currentOwner.value;
    const failures = [records, currentOwner].flatMap((result) =>
      result.status === 'rejected' ? [message(result.reason)] : []
    );
    invitationError.value = [...new Set(failures)].join('；');
    invitationLoading.value = false;
  }
  async function updateInvitation(
    action: keyof typeof platformTenantOwnerInvitationActions,
    update: (tenant: Tenant) => Promise<void>
  ) {
    const tenant = invitationTenant.value;
    if (!tenant || invitationBusy.value || invitationLoading.value || invitationManualLink.value
        || !canUseEndpoints(platformTenantOwnerInvitationActions[action].endpoints)) return;

    invitationBusy.value = true;
    invitationError.value = '';
    try {
      await update(tenant);
      if (invitationTenant.value === tenant) await loadInvitations(tenant);
    } catch (cause) {
      if (invitationTenant.value === tenant && cause !== 'cancel' && cause !== 'close')
        invitationError.value = message(cause);
    } finally {
      if (invitationTenant.value === tenant) invitationBusy.value = false;
    }
  }
  async function sendInvitation() {
    await updateInvitation('create', async (tenant) => {
      const result = await api.inviteOwner({ tenant_id: tenant.id, ...inviteForm });
      if (invitationTenant.value !== tenant) return;
      Object.assign(inviteForm, { owner_email: '', owner_display_name: '', expires_in_hours: 72 });
      invitationManualLink.value = takeManualInvitationLink(result);
      ElMessage.success('租户所有者邀请已创建');
    });
  }
  async function resendInvitation(item: Invitation) {
    await updateInvitation('resend', async (tenant) => {
      if (item.tenant_id !== tenant.id) return;
      const result = await api.resendInvitation(item.id);
      if (invitationTenant.value !== tenant) return;
      invitationManualLink.value = takeManualInvitationLink(result);
      ElMessage.success('邀请已重新生成');
    });
  }
  async function revokeInvitation(item: Invitation) {
    await updateInvitation('revoke', async (tenant) => {
      if (item.tenant_id !== tenant.id) return;
      await ElMessageBox.confirm(`撤销 ${item.email} 的邀请？`, '确认撤销', {
        type: 'warning',
      });
      if (invitationTenant.value !== tenant) return;
      await api.revokeInvitation(item.id);
      if (invitationTenant.value === tenant) ElMessage.success('邀请已撤销');
    });
  }
  async function enableBinding() {
    if (
      !canApi(...platformTenantEntryBindingActions.enable.endpoints[0]) ||
      loading.value
    )
      return;
    const tenantId = bindingTenantId.value;
    if (!tenantId) return;
    await run(
      async () => {
        await api.enableEntryBinding({
          tenant_id: tenantId,
          ...bindingForm,
        }, bindingTenant.value?.status);
        bindingDialog.value = false;
      },
      '入口绑定已启用'
    );
  }
  async function disableBinding(item: EntryBinding) {
    if (
      !canApi(...platformTenantEntryBindingActions.disable.endpoints[0]) ||
      loading.value
    )
      return;
    try {
      const result = await ElMessageBox.prompt(
        '填写停用原因',
        `停用 ${item.host}`,
        { inputPattern: /\S+/, inputErrorMessage: '必须填写原因' }
      );
      await run(
        () => api.disableEntryBinding(item.id, result.value),
        '入口绑定已停用'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function createStorageAccount() {
    if (
      !canApi(...platformStorageAccountCreate.endpoints[0]) ||
      loading.value
    )
      return;
    try {
      const key = await ElMessageBox.prompt(
        '账号标识（如 qiniu-main）',
        '新增存储账号',
        {
          inputPattern: /^[a-z][a-z0-9._-]{2,63}$/,
          inputErrorMessage:
            '账号标识须为 3–64 位小写字母、数字、点、下划线或连字符，且以字母开头',
        }
      );
      const driver = await ElMessageBox.prompt(
        '供应商：local / qiniu / aliyun / qcloud',
        '供应商',
        {
          inputPattern: /^(local|qiniu|aliyun|qcloud)$/,
          inputErrorMessage: '请选择 local、qiniu、aliyun 或 qcloud',
        }
      );
      const name = await ElMessageBox.prompt('显示名称', '账号名称', {
        inputValidator: (value: string) => {
          const length = Array.from(value.trim()).length;
          return length > 0 && length <= 128;
        },
        inputErrorMessage: '显示名称不能为空且最多 128 个字',
      });
      let credentials: Record<string, string> = {};
      if (driver.value !== 'local') {
        const access = await ElMessageBox.prompt('Access Key', '存储凭据', {
          inputPattern: /\S+/,
          inputErrorMessage: '必须填写 Access Key',
        });
        const secret = await ElMessageBox.prompt('Secret Key', '存储凭据', {
          inputType: 'password',
          inputPattern: /\S+/,
          inputErrorMessage: '必须填写 Secret Key',
        });
        credentials = { access_key: access.value, secret_key: secret.value };
      }
      await run(
        () =>
          api.createStorageAccount({
            account_key: key.value,
            driver: driver.value,
            name: name.value,
            credentials,
          }),
        '存储账号已创建'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function createStorageSpace() {
    if (
      !canCreateStorageSpace() ||
      loading.value ||
      storageOptionsLoading.value
    )
      return;
    const request = viewRequest;
    try {
      storageOptionsLoading.value = true;
      const result = await readStorageSection('accounts');
      if (request !== viewRequest || !canReadStorage('accounts')) return;
      storage.value.accounts = result.accounts || [];
      storageOptionsLoading.value = false;
      const account = await ElMessageBox.prompt(
        '账号标识（见存储账号列表）',
        '新增存储空间',
        {
          inputValidator: (value: string) =>
            storage.value.accounts.some((a) => a.account_key === value.trim()),
          inputErrorMessage: '请输入存储账号列表中存在的账号标识',
        }
      );
      const accountRecord = storage.value.accounts.find(
        (a) => a.account_key === account.value.trim()
      );
      if (!accountRecord) throw new Error('存储账号已变化，请重新加载后重试');
      const key = await ElMessageBox.prompt('Space 标识', '新增存储空间', {
        inputPattern: /^[a-z][a-z0-9._-]{2,63}$/,
        inputErrorMessage:
          'Space 标识须为 3–64 位小写字母、数字、点、下划线或连字符，且以字母开头',
      });
      const name = await ElMessageBox.prompt('显示名称', '新增存储空间', {
        inputValidator: (value: string) => {
          const length = Array.from(value.trim()).length;
          return length > 0 && length <= 128;
        },
        inputErrorMessage: '显示名称不能为空且最多 128 个字',
      });
      const access = await ElMessageBox.prompt(
        '公开属性：public / private',
        '新增存储空间',
        {
          inputPattern: /^(public|private)$/,
          inputErrorMessage: '请选择 public 或 private',
        }
      );
      const accountId = accountRecord.id;
      const isLocal = accountRecord.driver === 'local';
      const bucket = await ElMessageBox.prompt(
        'Bucket；本地账号填写 storage/public 或 storage/private',
        '物理位置',
        {
          inputPattern: isLocal
            ? new RegExp(`^storage/${access.value}$`)
            : /\S+/,
          inputErrorMessage: isLocal
            ? `本地账号须填写 storage/${access.value}`
            : '必须填写 Bucket',
        }
      );
      const region = await ElMessageBox.prompt(
        'Region（不适用可留空）',
        '物理位置'
      );
      const endpoint = await ElMessageBox.prompt(
        'Endpoint（不适用可留空）',
        '物理位置'
      );
      const domain = await ElMessageBox.prompt(
        '访问域名（不适用可留空）',
        '交付地址'
      );
      if (
        request !== viewRequest ||
        !canCreateStorageSpace()
      )
        return;
      await run(
        () =>
          api.createStorageSpace({
            account_id: accountId,
            space_key: key.value,
            name: name.value,
            access_type: access.value,
            bucket: isLocal ? '' : bucket.value,
            local_path: isLocal ? bucket.value : '',
            region: region.value,
            endpoint: endpoint.value,
            access_domain: domain.value,
          }),
        'Space 已创建'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    } finally {
      storageOptionsLoading.value = false;
    }
  }
  async function changeStorageRoute(route: StorageRoute, spaceId: number) {
    if (
      !canChangeStorageRoute() ||
      loading.value ||
      storageOptionsLoading.value
    )
      return;
    const space = storage.value.spaces.find(
      (item) =>
        item.id === spaceId &&
        item.status === 'active' &&
        item.access_type === route.access_type
    );
    if (!space || space.id === route.space_id) return;
    try {
      await ElMessageBox.confirm(
        '将 ' +
          route.route_key +
          ' 的新上传文件保存到“' +
          space.name +
          '”？已有文件保持原存储位置。',
        '调整上传路由'
      );
      if (
        view.value !== platformStoragePages.routes.view ||
        !canChangeStorageRoute()
      )
        return;
      await run(
        () =>
          api.setStorageRoute({
            route_key: route.route_key,
            access_type: route.access_type,
            space_id: space.id,
          }),
        '上传路由已更新'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function createOperator() {
    if (!can(platformOperatorCreate.key) || loading.value) return;
    await run(async () => {
      if (operatorForm.initial_password)
        await validateNewPassword(operatorForm.initial_password);
      await api.createOperator({ ...operatorForm });
      operatorDialog.value = false;
      Object.assign(operatorForm, {
        email: '',
        display_name: '',
        initial_password: '',
      });
    }, '平台操作员已创建');
  }
  async function editOperator(item: Operator) {
    if (!can(platformOperatorUpdate.key) || loading.value) return;
    try {
      const name = await ElMessageBox.prompt(
        '显示名',
        `编辑 ${item.display_name}`,
        {
          inputValue: item.display_name,
          inputPattern: /\S+/,
          inputErrorMessage: '必须填写显示名',
        }
      );
      const reason = await ElMessageBox.prompt('变更原因', '变更原因', {
        inputPattern: /\S+/,
        inputErrorMessage: '必须填写原因',
      });
      await run(
        () => api.updateOperator(item, name.value, reason.value),
        '操作员已更新'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function assignOperatorRoles(item: Operator) {
    if (!canAssignOperatorRoles() || loading.value) return;
    const request = viewRequest;
    loading.value = true;
    error.value = '';
    try {
      const availableRoles = await readSelectionPages((page) =>
        api.roles(page)
      );
      if (request !== viewRequest) return;
      if (
        item.role_keys.some(
          (key) =>
            !availableRoles.some(
              (role) => role.key === key && role.status === 'active'
            )
        )
      )
        throw new Error('当前角色未完整包含于目录，已停止编辑；请刷新后重试');
      roles.value = availableRoles;
      assigningOperator.value = item;
      operatorRoleSelection.value = availableRoles
        .filter((role) => item.role_keys.includes(role.key))
        .map((role) => role.id);
      operatorRoleReason.value = '';
      operatorRoleDialog.value = true;
    } catch (cause) {
      if (request === viewRequest && hasPlatformSession()) error.value = message(cause);
    } finally {
      if (request === viewRequest) loading.value = false;
    }
  }
  async function saveOperatorRoles() {
    const item = assigningOperator.value;
    if (
      !item ||
      !can(platformOperatorRolesAssign.key) ||
      !operatorRoleReason.value.trim() ||
      loading.value
    )
      return;
    const selected = [...operatorRoleSelection.value];
    const reason = operatorRoleReason.value.trim();
    await run(async () => {
      await api.replaceOperatorRoles(item, selected, reason);
      operatorRoleDialog.value = false;
      assigningOperator.value = null;
    }, '角色分配已更新');
  }
  async function transitionOperator(
    item: Operator,
    action: keyof typeof platformOperatorTransitions
  ) {
    const transition = platformOperatorTransitions[action];
    const [method, path] = transition.endpoints[0];
    if (!canApi(method, path) || loading.value) return;
    try {
      const reason = await ElMessageBox.prompt(
        '变更原因',
        `${transition.label} ${item.display_name}`,
        { inputPattern: /\S+/, inputErrorMessage: '必须填写原因' }
      );
      await run(
        () => api.transitionOperator(action, item, reason.value),
        '操作员状态已更新'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function createRole() {
    if (!can(platformRoleCreate.key) || loading.value) return;
    await run(async () => {
      await api.createRole({ ...roleForm });
      roleDialog.value = false;
      Object.assign(roleForm, { key: '', name: '', description: '' });
    }, '平台角色已创建');
  }
  async function editRole(item: PlatformRole) {
    if (
      !can(platformRoleUpdate.key) ||
      roles.value.find((role) => role.id === item.id)?.status !== 'active'
    ) {
      error.value = '角色已归档、不可用或缺少编辑权限，不能编辑。';
      return;
    }
    try {
      const name = await ElMessageBox.prompt('角色名称', `编辑 ${item.key}`, {
        inputValue: item.name,
        inputPattern: /\S+/,
        inputErrorMessage: '必须填写名称',
      });
      const description = await ElMessageBox.prompt('说明', '角色说明', {
        inputValue: item.description || '',
      });
      const reason = await ElMessageBox.prompt('变更原因', '变更原因', {
        inputPattern: /\S+/,
        inputErrorMessage: '必须填写原因',
      });
      if (
        !can(platformRoleUpdate.key) ||
        roles.value.find((role) => role.id === item.id)?.status !== 'active'
      ) {
        error.value = '角色状态或编辑权限已变化，请刷新后重试。';
        return;
      }
      await run(
        () => api.updateRole(item, name.value, description.value, reason.value),
        '平台角色已更新'
      );
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  async function openRolePermissions(item: PlatformRole) {
    if (!canView(platformRoleAuthorizationPage.view)) return;
    initialAuthorizationRoleId.value = item.id;
    await selectView(platformRoleAuthorizationPage.view);
  }

  async function refreshRoleAuthorization() {
    try {
      await loadSessionInfo();
    } catch (cause) {
      error.value = message(cause);
    }
  }
  async function archiveRole(item: PlatformRole) {
    if (
      !can(platformRoleArchive.key) ||
      item.is_builtin ||
      item.status !== 'active' ||
      loading.value
    )
      return;
    try {
      await ElMessageBox.confirm(`归档 ${item.name}？`, '确认归档', {
        type: 'warning',
      });
      const reason = await ElMessageBox.prompt('变更原因', '变更原因', {
        inputPattern: /\S+/,
        inputErrorMessage: '必须填写原因',
      });
      await run(() => api.archiveRole(item, reason.value), '平台角色已归档');
    } catch (cause) {
      if (cause !== 'cancel' && cause !== 'close') error.value = message(cause);
    }
  }
  onMounted(async () => {
    window.addEventListener('hashchange', navigateFromLocation);
    navigationViewport.addEventListener(
      'change',
      handleNavigationViewportChange
    );
    try {
      if (invitationToken.value) await inspectInvitation();
      else if (authenticated.value) {
        await loadSessionInfo();
        selectInitialView();
        await loadView();
      }
    } catch (cause) {
      error.value = message(cause);
    }
  });
  onUnmounted(() => {
    window.removeEventListener('hashchange', navigateFromLocation);
    navigationViewport.removeEventListener(
      'change',
      handleNavigationViewportChange
    );
    stopPlatformSessionSync();
    navigationSession?.abort();
    opsRuntime.dispose();
  });
</script>
