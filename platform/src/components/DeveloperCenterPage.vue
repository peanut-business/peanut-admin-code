<template>
  <section class="pa-page-stack platform-developer-page" v-loading="(section === 'modules' || section === 'diagnostics') && loading">
    <el-alert v-if="(section === 'modules' || section === 'diagnostics') && error" :title="error" type="error" show-icon />
    <el-alert v-if="section === 'installations' && runtimeError" :title="runtimeError" type="error" show-icon />
    <section v-if="section === 'official' && canReadUpdates" class="platform-list-panel">
      <div class="pa-page-toolbar pa-page-query developer-toolbar">
        <el-select
          v-model="releaseChannel"
          :disabled="officialBusy"
          aria-label="官方发行渠道"
          @change="changeReleaseChannel"
        >
          <el-option label="仅稳定版" value="stable" />
          <el-option label="允许预发行版（RC）" value="prerelease" />
        </el-select>
        <el-button
          :loading="updatesLoading"
          :disabled="officialBusy"
          @click="checkOfficialUpdates"
          >{{ platformDeveloperOfficialUpdatesRead.label }}</el-button
        >
        <el-button
          v-if="canInstall || canUpdate"
          @click="operationsDrawer = true"
          >离线包安装 / 升级</el-button
        >
        <el-button
          v-if="canReadTasks"
          @click="operationsDrawer = true"
          >查询模块任务</el-button
        >
      </div>
      <el-skeleton v-if="updatesLoading && !officialUpdates" :rows="4" animated aria-label="正在读取官方模块目录" />
      <template v-if="officialUpdates">
        <p class="text-secondary"
          >脚手架：{{
            officialUpdates.scaffold.current_version
          }}；当前渠道可用版本：{{
            officialUpdates.scaffold.available_version || '暂无'
          }}。</p
        >
        <p v-if="readOnlyCatalog">当前目录仅供查看。生产实例请通过应用整包升级更新模块。</p>
        <p v-else
          >脚手架升级使用
          <code>peanut upgrade --check</code>
          和原生升级计划；模块升级不会替换应用自有代码。</p
        >
        <p class="text-secondary" v-if="officialUpdates.withdrawal_policy === 'legacy-index'">
          此官方目录未提供撤回名单，不能据此确认版本尚未撤回。
        </p>
        <el-tabs class="platform-page-tabs">
          <el-tab-pane :label="readOnlyCatalog ? '官方目录' : '可安装目录'">
            <div class="pa-page-toolbar pa-page-query developer-toolbar">
              <el-input
                v-model="catalogSearch"
                clearable
                aria-label="筛选官方模块"
                placeholder="按模块中文名称或标识筛选"
              />
            </div>
            <section class="platform-result-block">
              <div class="pa-page-results-toolbar">{{ visibleOfficialCatalog.length }} 个匹配模块</div>
              <el-table class="pa-page-table"
          :data="visibleOfficialCatalog"
          empty-text="当前渠道没有匹配模块"
        >
          <el-table-column label="模块名称 / 标识" min-width="260">
            <template #default="{ row }">{{ moduleLabel(row.key) }}</template>
          </el-table-column>
          <el-table-column prop="version" label="发行版本" min-width="140" />
          <el-table-column label="本地源码" min-width="150">
            <template #default="{ row }">{{
              row.source_version || '未采用'
            }}</template>
          </el-table-column>
          <el-table-column label="兼容性" min-width="190">
            <template #default="{ row }">
              {{ catalogAvailability(row) }}
              <div>Kernel {{ row.kernel_constraint }}</div>
            </template>
          </el-table-column>
          <el-table-column label="前置模块" min-width="240">
            <template #default="{ row }">{{
              catalogDependencies(row)
            }}</template>
          </el-table-column>
          <el-table-column v-if="canInstallOfficial" label="操作" width="120" fixed="right">
            <template #default="{ row }">
              <el-button
                v-if="canInstallOfficial"
                :disabled="row.availability !== 'available'"
                :loading="officialBusy"
                @click="previewCatalog(row)"
                >预检安装</el-button
              >
            </template>
          </el-table-column>
          <template #empty><el-empty :image-size="64" description="当前渠道没有匹配模块" /></template>
              </el-table>
            </section>
          </el-tab-pane>
          <el-tab-pane label="已采用模块的更新">
            <section class="platform-result-block">
              <div class="pa-page-results-toolbar">{{ officialUpdates.modules.length }} 个已采用模块</div>
              <el-table class="pa-page-table" :data="officialUpdates.modules">
          <el-table-column label="模块名称 / 标识" min-width="260">
            <template #default="{ row }">{{ moduleLabel(row.key) }}</template>
          </el-table-column>
          <el-table-column
            prop="source_version"
            label="当前源码锁版本"
            min-width="160"
          />
          <el-table-column
            prop="available_version"
            label="可用版本"
            min-width="140"
          />
          <el-table-column label="状态" min-width="160">
            <template #default="{ row }">{{
              updateLabels[row.status] || row.status
            }}</template>
          </el-table-column>
          <el-table-column v-if="canUpdateOfficial" label="操作" width="120" fixed="right">
            <template #default="{ row }">
              <el-button
                v-if="canUpdateOfficial && row.status === 'update_available'"
                :loading="officialBusy"
                @click="previewOfficial(row)"
                >预检升级</el-button
              >
            </template>
          </el-table-column>
          <template #empty><el-empty :image-size="64" /></template>
              </el-table>
            </section>
          </el-tab-pane>
        </el-tabs>
        <p v-if="!readOnlyCatalog" class="text-secondary"
          >发现新版不代表已兼容或已安装。已采用源码的模块仍可预检安装；预检核对源码、依赖、Edition
          和迁移计划，任务执行时再次核对安装状态。版本及 SHA-256 始终固定。</p
        >
      </template>
    </section>
    <el-alert
      v-if="section === 'official' && updatesError"
      :title="updatesError"
      type="error"
      show-icon
    />
    <el-card
      v-if="section === 'operations' && (officialSelection || officialPreview)"
      class="backup-center-card"
    >
      <template #header>官方模块预检与确认提交</template>
      <template v-if="officialSelection && (officialPreview || updatesError)">
        <h3
          >{{ officialSelection.module_key }} →
          {{ officialSelection.version }}</h3
        >
        <p
          >发行目录：{{ officialSelection.catalog_tag }}；包 SHA-256：<code>{{
            officialSelection.sha256
          }}</code></p
        >
        <el-alert
          v-if="updatesError"
          :title="updatesError"
          type="error"
          show-icon
        />
        <StructuredDetails
          v-if="officialPreview"
          :value="officialPreview.plan"
        />
        <el-button
          v-if="officialPreview && canSubmitOfficial"
          type="primary"
          :disabled="packageLoading"
          :loading="officialBusy"
          @click="applyOfficial"
          >确认所选版本并提交{{
            officialOperation === 'install' ? '安装' : '升级'
          }}任务</el-button
        >
      </template>
    </el-card>
    <el-card
      v-if="section === 'operations' && (canInstall || canUpdate || packageTask)"
      class="backup-center-card"
    >
      <template #header>上传固定模块包安装或升级</template>
      <el-form
        v-if="canInstall || canUpdate"
        label-position="top"
        @submit.prevent="submitPackage"
      >
        <el-form-item label="操作">
          <el-select
            v-model="packageOperation"
            @change="packageIdempotency = ''"
          >
            <el-option v-if="canInstall" label="安装" value="install" />
            <el-option v-if="canUpdate" label="升级" value="update" />
          </el-select>
        </el-form-item>
        <el-form-item label=".tar 文件">
          <input
            type="file"
            accept=".tar,application/x-tar"
            @change="selectPackage"
          />
        </el-form-item>
        <el-form-item label="期望 SHA-256"
          ><el-input
            v-model="packageSha"
            maxlength="64"
            @input="packageIdempotency = ''"
        /></el-form-item>
        <el-form-item label="签名 key id（可选）"
          ><el-input
            v-model="packageSignature"
            @input="packageIdempotency = ''"
        /></el-form-item>
        <el-button
          type="primary"
          :loading="packageLoading"
          :disabled="officialBusy"
          @click="submitPackage"
          >校验并提交任务</el-button
        >
      </el-form>
      <el-alert
        v-if="packageError"
        :title="packageError"
        type="error"
        show-icon
      />
      <template v-if="packageTask">
        <p
          >{{ packageTask.task_key }} · {{ packageTask.status }} ·
          {{ packageTask.current_step }}</p
        >
        <p v-if="packageTask.status === 'queued'"
          >任务已排队，等待当前应用的模块任务处理。</p
        >
        <p v-if="packageTask.status === 'succeeded'"
          >依赖、模块生命周期及当前支持的客户端采用已完成。</p
        >
        <el-button
          v-if="canReadTasks"
          :loading="packageLoading"
          :disabled="officialBusy"
          @click="refreshPackageTask"
          >刷新任务状态</el-button
        >
        <el-alert
          v-if="packageTask.last_error_code"
          :title="packageTask.last_error_code"
          type="error"
        />
        <StructuredDetails
          v-if="packageTask.result"
          :value="packageTask.result"
        />
        <StructuredDetails
          v-if="packageTask.recovery_pointer"
          :value="packageTask.recovery_pointer"
        />
      </template>
    </el-card>
    <el-card v-if="section === 'operations' && canReadTasks" class="backup-center-card">
      <template #header>按任务编号查询安装 / 升级结果</template>
      <div class="toolbar developer-toolbar">
        <el-input
          v-model="taskLookupKey"
          aria-label="模块任务编号"
          clearable
          placeholder="输入当前实例的 task_key 查询既有任务"
          @keyup.enter="lookupTask"
        />
        <el-button :loading="packageLoading" :disabled="!taskLookupKey.trim()" @click="lookupTask">
          查询任务
        </el-button>
      </div>
      <el-alert v-if="packageError && !packageTask" :title="packageError" type="error" show-icon />
      <StructuredDetails v-if="lookedUpTask" :value="lookedUpTask" />
    </el-card>
    <el-drawer
      v-if="section === 'official'"
      v-model="operationsDrawer"
      :title="readOnlyCatalog ? '查询模块任务' : '模块预检、离线包与任务'"
      direction="rtl"
      size="min(680px, 94vw)"
    >
      <div class="pa-page-stack">
        <el-card
          v-if="officialSelection || officialPreview"
          class="backup-center-card"
        >
          <template #header>官方模块预检与确认提交</template>
          <template v-if="officialSelection && (officialPreview || updatesError)">
            <h3
              >{{ officialSelection.module_key }} →
              {{ officialSelection.version }}</h3
            >
            <p
              >发行目录：{{ officialSelection.catalog_tag }}；包 SHA-256：<code>{{
                officialSelection.sha256
              }}</code></p
            >
            <el-alert
              v-if="updatesError"
              :title="updatesError"
              type="error"
              show-icon
            />
            <StructuredDetails
              v-if="officialPreview"
              :value="officialPreview.plan"
            />
            <el-button
              v-if="officialPreview && canSubmitOfficial"
              type="primary"
              :disabled="packageLoading"
              :loading="officialBusy"
              @click="applyOfficial"
              >确认所选版本并提交{{
                officialOperation === 'install' ? '安装' : '升级'
              }}任务</el-button
            >
          </template>
        </el-card>
        <el-card
          v-if="canInstall || canUpdate || packageTask"
          class="backup-center-card"
        >
          <template #header>上传固定模块包安装或升级</template>
          <el-form
            v-if="canInstall || canUpdate"
            label-position="top"
            @submit.prevent="submitPackage"
          >
            <el-form-item label="操作">
              <el-select
                v-model="packageOperation"
                @change="packageIdempotency = ''"
              >
                <el-option v-if="canInstall" label="安装" value="install" />
                <el-option v-if="canUpdate" label="升级" value="update" />
              </el-select>
            </el-form-item>
            <el-form-item label=".tar 文件">
              <input
                type="file"
                accept=".tar,application/x-tar"
                @change="selectPackage"
              />
            </el-form-item>
            <el-form-item label="期望 SHA-256"
              ><el-input
                v-model="packageSha"
                maxlength="64"
                @input="packageIdempotency = ''"
            /></el-form-item>
            <el-form-item label="签名 key id（可选）"
              ><el-input
                v-model="packageSignature"
                @input="packageIdempotency = ''"
            /></el-form-item>
            <el-button
              type="primary"
              :loading="packageLoading"
              :disabled="officialBusy"
              @click="submitPackage"
              >校验并提交任务</el-button
            >
          </el-form>
          <el-alert
            v-if="packageError"
            :title="packageError"
            type="error"
            show-icon
          />
          <template v-if="packageTask">
            <p
              >{{ packageTask.task_key }} · {{ packageTask.status }} ·
              {{ packageTask.current_step }}</p
            >
            <p v-if="packageTask.status === 'queued'"
              >任务已排队，等待当前应用的模块任务处理。</p
            >
            <p v-if="packageTask.status === 'succeeded'"
              >依赖、模块生命周期及当前支持的客户端采用已完成。</p
            >
            <el-button
              v-if="canReadTasks"
              :loading="packageLoading"
              :disabled="officialBusy"
              @click="refreshPackageTask"
              >刷新任务状态</el-button
            >
            <el-alert
              v-if="packageTask.last_error_code"
              :title="packageTask.last_error_code"
              type="error"
            />
            <StructuredDetails
              v-if="packageTask.result"
              :value="packageTask.result"
            />
            <StructuredDetails
              v-if="packageTask.recovery_pointer"
              :value="packageTask.recovery_pointer"
            />
          </template>
        </el-card>
        <el-card v-if="canReadTasks" class="backup-center-card">
          <template #header>按任务编号查询安装 / 升级结果</template>
          <div class="toolbar developer-toolbar">
            <el-input
              v-model="taskLookupKey"
              aria-label="模块任务编号"
              clearable
              placeholder="输入当前实例的 task_key 查询既有任务"
              @keyup.enter="lookupTask"
            />
            <el-button :loading="packageLoading" :disabled="!taskLookupKey.trim()" @click="lookupTask">
              查询任务
            </el-button>
          </div>
          <el-alert v-if="packageError && !packageTask" :title="packageError" type="error" show-icon />
          <StructuredDetails v-if="lookedUpTask" :value="lookedUpTask" />
        </el-card>
      </div>
    </el-drawer>
    <el-alert
      v-if="section === 'installations'"
      type="info"
      :closable="false"
      show-icon
      title="在套餐管理中勾选已安装模块提供的菜单，再为租户签发许可证。成员可使用其角色获准的套餐菜单。"
    >
      <el-button v-if="canViewPlans" link type="primary" @click="emit('navigate', 'plans')">前往套餐管理</el-button>
      <el-button v-if="canViewEntitlements" link type="primary" @click="emit('navigate', 'modules')">前往租户套餐授权</el-button>
    </el-alert>
    <section v-if="section === 'installations'" class="platform-list-panel" v-loading="runtimeLoading">
    <div class="pa-page-toolbar pa-page-query developer-toolbar">
      <el-input
        v-model="selected"
        clearable
        aria-label="安装状态模块标识"
        placeholder="按 Module key 筛选，留空展示全部安装模块"
        @keyup.enter="loadRuntime(1)"
      />
      <el-button :loading="runtimeLoading" @click="loadRuntime(1)">刷新安装状态</el-button>
    </div>
      <template v-if="runtimeLoaded">
        <div class="pa-page-results-toolbar">已安装模块及依赖</div>
        <el-table class="pa-page-table" :data="runtimeRows">
        <el-table-column label="模块名称 / 标识" min-width="260">
          <template #default="{ row }">{{
            moduleLabel(row.module_key, row.name)
          }}</template>
        </el-table-column>
        <el-table-column prop="version" label="源码版本" width="135" show-overflow-tooltip />
        <el-table-column prop="status" label="安装状态" width="108" show-overflow-tooltip>
          <template #default="{ row }">
            <el-tag v-if="row.status === 'failed'" type="danger" size="small">安装失败</el-tag>
            <template v-else>{{ installationStatusLabel(row) }}</template>
          </template>
        </el-table-column>
        <el-table-column prop="plan_reference_count" label="引用套餐数" width="104" />
        <el-table-column label="依赖" min-width="210">
          <template #default="{ row }">
            <span class="text-secondary">必需 {{ row.dependencies.length }} · 可选 {{ row.optional_dependencies.length }}</span>
            <el-button
              v-if="row.dependencies.length || row.optional_dependencies.length"
              type="primary"
              link
              @click="selectedRuntimeModule = row"
            >查看依赖</el-button>
          </template>
        </el-table-column>
        <el-table-column label="失败待办" min-width="160" show-overflow-tooltip>
          <template #default="{ row }">{{
            row.pending_actions.join('；') || '—'
          }}</template>
        </el-table-column>
        <template #empty><el-empty :image-size="64" /></template>
        </el-table>
      <el-pagination
        :current-page="runtimePage"
        :page-size="20"
        :total="runtimeTotal"
        layout="prev, pager, next, total"
        @current-change="loadRuntime"
      />
      </template>
    </section>
    <el-dialog
      :model-value="selectedRuntimeModule !== null"
      :title="selectedRuntimeModule?.name + ' · 模块依赖'"
      width="min(720px, 94vw)"
      class="platform-dialog"
      @close="selectedRuntimeModule = null"
    >
      <el-table :data="selectedRuntimeDependencies" class="pa-page-table">
        <el-table-column prop="module_key" label="模块" min-width="180" />
        <el-table-column prop="kind" label="类型" width="76" />
        <el-table-column prop="version" label="版本要求" min-width="105" />
        <el-table-column label="状态" min-width="180">
          <template #default="{ row }">
            <el-tag :type="row.satisfied ? 'success' : 'warning'">
              {{ row.satisfied ? '已满足' : (dependencyReasons[row.unavailable_reason] ?? row.unavailable_reason) }}
            </el-tag>
          </template>
        </el-table-column>
        <template #empty><el-empty :image-size="64" /></template>
      </el-table>
    </el-dialog>
    <template v-if="(section === 'diagnostics' || (section === 'modules' && authorView === 'diagnostics')) && snapshot">
      <div class="metric-grid">
        <el-card
          ><span>声明模块</span
          ><strong>{{ snapshot.summary.modules }}</strong></el-card
        >
        <el-card
          ><span>严格发现</span
          ><strong>{{ snapshot.summary.discovered }}</strong></el-card
        >
        <el-card
          ><span>已编译注册</span
          ><strong>{{ snapshot.summary.registered }}</strong></el-card
        >
        <el-card
          ><span>生成 API</span
          ><strong>{{
            snapshot.summary.generated_api_operations
          }}</strong></el-card
        >
      </div>
      <section class="platform-list-panel">
        <div v-if="section === 'modules'" class="pa-page-toolbar pa-page-query developer-toolbar">
          <el-radio-group v-model="authorView" aria-label="研发检查视角">
            <el-radio-button value="catalog">本机模块源码合同</el-radio-button>
            <el-radio-button value="diagnostics">编译与注册诊断</el-radio-button>
          </el-radio-group>
          <el-button :loading="loading" @click="load">刷新目录</el-button>
        </div>
        <div class="pa-page-results-toolbar">源码、注册与运行证据</div>
        <el-table class="pa-page-table" :data="statusRows">
          <el-table-column prop="label" label="阶段" width="120" />
          <el-table-column label="状态" width="130">
            <template #default="{ row }"
              ><el-tag :type="tagType(row.status)">{{
                row.statusLabel
              }}</el-tag></template
            >
          </el-table-column>
          <el-table-column prop="code" label="原因码" min-width="260" show-overflow-tooltip />
          <el-table-column prop="reason" label="证据说明" min-width="320" />
          <template #empty><el-empty :image-size="64" /></template>
        </el-table>
      </section>
    </template>
    <section v-if="(section === 'modules' && authorView === 'catalog') || (section === 'diagnostics' && !snapshot)" class="platform-list-panel">
    <div class="pa-page-toolbar pa-page-query developer-toolbar">
      <el-radio-group v-if="section === 'modules'" v-model="authorView" aria-label="研发检查视角">
        <el-radio-button value="catalog">本机模块源码合同</el-radio-button>
        <el-radio-button value="diagnostics">编译与注册诊断</el-radio-button>
      </el-radio-group>
      <el-select
        v-if="section === 'modules'"
        v-model="selected"
        aria-label="模块目录筛选"
        clearable
        filterable
        placeholder="全部模块"
      >
        <el-option
          v-for="item in moduleChoices"
          :key="item.key"
          :label="moduleLabel(item.key, item.name)"
          :value="item.key"
        />
      </el-select>
      <el-button :loading="loading" @click="load">刷新目录</el-button>
    </div>
      <el-empty v-if="!loading && !error && !snapshot" description="暂无模块目录" />
      <el-collapse v-if="section === 'modules' && authorView === 'catalog' && snapshot" v-model="activeModules" class="platform-module-catalog">
        <el-collapse-item
          v-for="module in filteredModules"
          :key="module.key"
          :name="module.key"
        >
          <template #title
            >
              <span class="platform-module-title">
                <strong>{{ module.name }}</strong>
                <small>{{ module.key }}</small>
              </span>
              <el-tag size="small" type="info">{{ module.version || '版本未声明' }}</el-tag>
            </template
          >
          <template v-if="activeModules.includes(module.key)">
          <el-descriptions :column="2" border label-width="130px">
            <el-descriptions-item label="职责">{{
              module.description || '未说明'
            }}</el-descriptions-item>
            <el-descriptions-item label="源码">{{
              module.source.backend_root
            }}</el-descriptions-item>
            <el-descriptions-item label="Provider">{{
              module.provider.class || '未声明'
            }}</el-descriptions-item>
            <el-descriptions-item label="前端入口">{{
              frontendEntries(module)
            }}</el-descriptions-item>
            <el-descriptions-item label="路由 / 生成 API"
              >{{ module.routes.length }} /
              {{ module.generated_api.length }}</el-descriptions-item
            >
            <el-descriptions-item label="权限 / 公开服务"
              >{{ module.permissions.length }} /
              {{ module.public_services.length }}</el-descriptions-item
            >
            <el-descriptions-item label="迁移 / 文档"
              >{{ module.migrations.files.length }} /
              {{ module.documentation.files.length }}</el-descriptions-item
            >
            <el-descriptions-item label="打包预览"
              >{{ packagePreviewLabel(module)
              }}<template v-if="packagePreview(module).file_count">
                · {{ packagePreview(module).file_count }} 个文件</template
              ></el-descriptions-item
            >
          </el-descriptions>
          <el-table class="pa-page-table" :data="evidenceRows(module)" size="small">
            <el-table-column prop="label" label="阶段" width="120" />
            <el-table-column prop="statusLabel" label="状态" width="130" />
            <el-table-column prop="code" label="原因码" min-width="260" show-overflow-tooltip />
            <el-table-column prop="reason" label="说明" min-width="320" />
            <template #empty><el-empty :image-size="64" /></template>
          </el-table>
          <el-tabs>
            <el-tab-pane lazy label="依赖">
              <StructuredDetails
                :value="{
                  dependencies: module.dependencies,
                  dependants: module.dependants,
                }"
              />
            </el-tab-pane>
            <el-tab-pane lazy label="路由与权限">
              <StructuredDetails
                :value="{
                  routes: module.generated_api.length
                    ? module.generated_api
                    : module.routes,
                  permissions: module.permissions,
                  middleware: module.middleware,
                }"
              />
            </el-tab-pane>
            <el-tab-pane lazy label="服务与 Provider">
              <StructuredDetails
                :value="{
                  provider: module.provider,
                  public_services: module.public_services,
                }"
              />
            </el-tab-pane>
            <el-tab-pane lazy label="生命周期">
              <StructuredDetails :value="module.lifecycle" />
            </el-tab-pane>
            <el-tab-pane lazy label="事件任务">
              <StructuredDetails
                :value="{ events: module.events, tasks: module.tasks }"
              />
            </el-tab-pane>
            <el-tab-pane lazy label="迁移文档">
              <StructuredDetails
                :value="{
                  migrations: module.migrations,
                  documentation: module.documentation,
                }"
              />
            </el-tab-pane>
            <el-tab-pane lazy label="打包预览">
              <el-button
                v-if="packagePreview(module).status === 'not_checked'"
                :loading="previewLoading.has(module.key)"
                @click="loadPackagePreview(module.key)"
              >计算打包预览</el-button>
              <el-alert
                v-if="previewErrors[module.key]"
                :title="previewErrors[module.key]"
                type="error"
                :closable="false"
              />
              <StructuredDetails
                v-if="packagePreview(module).status !== 'not_checked'"
                :value="packagePreview(module)"
              />
            </el-tab-pane>
          </el-tabs>
          </template>
        </el-collapse-item>
      </el-collapse>
    </section>
  </section>
</template>

<script setup lang="ts">
  import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
  import { ElMessageBox } from 'element-plus';
  import { api } from '../api/platform';
  import StructuredDetails from './StructuredDetails.vue';
  import type {
    DeveloperCenterCatalogSnapshot,
    DeveloperModuleCatalog,
    RuntimeModuleStatus,
    ModuleOperationTask,
    OfficialModuleUpdate,
    OfficialModuleCatalogEntry,
    OfficialModuleSelection,
    OfficialUpdateSnapshot,
    OfficialUpdatePreview,
  } from '../api/platform';

  import { platformDeveloperOfficialUpdatesRead } from '../core/platform-shell-definitions';

  type DeveloperSection = 'modules' | 'installations' | 'official' | 'operations' | 'diagnostics';
  const props = defineProps<{
    section: DeveloperSection;
    canViewPlans: boolean;
    canViewEntitlements: boolean;
    canReadCatalog: boolean;
    canReadUpdates: boolean;
    canInstallOfficial: boolean;
    canUpdateOfficial: boolean;
    canReadRuntime: boolean;
    canInstall: boolean;
    canUpdate: boolean;
    canReadTasks: boolean;
  }>();
  const emit = defineEmits<{ 'open-operations': []; 'modules-changed': []; navigate: [view: string] }>();
  const readOnlyCatalog = computed(() =>
    !props.canInstall && !props.canUpdate && !props.canInstallOfficial && !props.canUpdateOfficial
  );
  const operationsDrawer = ref(false);
  const authorView = ref<'catalog' | 'diagnostics'>(
    props.section === 'diagnostics' ? 'diagnostics' : 'catalog'
  );
  const canRunOperations = computed(
    () => props.section === 'operations' || (props.section === 'official' && operationsDrawer.value)
  );
  const loading = ref(false);
  const error = ref('');
  const runtimeLoading = ref(false);
  const runtimeLoaded = ref(false);
  const runtimeError = ref('');
  const runtimeRows = ref<RuntimeModuleStatus[]>([]);
  const selectedRuntimeModule = ref<RuntimeModuleStatus | null>(null);
  const selectedRuntimeDependencies = computed(() => {
    const module = selectedRuntimeModule.value;
    return module ? [
      ...module.dependencies.map((dependency) => ({ ...dependency, kind: '必需' })),
      ...module.optional_dependencies.map((dependency) => ({ ...dependency, kind: '可选' })),
    ] : [];
  });
  const dependencyReasons: Record<string, string> = {
    MODULE_NOT_INSTALLED: '未安装',
    MODULE_NOT_ACTIVE: '未启用',
    MODULE_VERSION_UNSATISFIED: '版本不满足',
  };
  const installationStatusLabels = new Map([
    ['active', '正常'],
    ['clean', '已卸载'],
    ['uninstalled', '已卸载'],
    ['locked', '未安装'],
    ['disabled', '已停用'],
    ['installing', '安装中'],
    ['upgrading', '升级中'],
  ]);

  function installationStatusLabel(row: RuntimeModuleStatus): string {
    if (row.status === 'maintenance') {
      if (row.pending_actions.includes('MODULE_PURGE_IN_PROGRESS')) return '清理中';
      if (row.pending_actions.includes('MODULE_RETIRE_IN_PROGRESS')) return '卸载中';
      // Dependency messages include a module key. An unqualified action comes from the lifecycle error code.
      return row.pending_actions.some((action) => !action.includes(': '))
        ? '维护中'
        : '已停用';
    }
    return installationStatusLabels.get(row.status) ?? row.status;
  }
  const runtimePage = ref(1);
  const runtimeTotal = ref(0);
  const packageOperation = ref<'install' | 'update'>(
    props.canInstall ? 'install' : 'update'
  );
  const packageFile = ref<File | null>(null);
  const packageSha = ref('');
  const packageSignature = ref('');
  const packageLoading = ref(false);
  const packageError = ref('');
  const packageTask = ref<ModuleOperationTask | null>(null);
  watch(packageTask, (task, previous) => {
    if (task?.status === 'succeeded' &&
        (previous?.task_key !== task.task_key || previous.status !== 'succeeded'))
      emit('modules-changed');
  });
  const taskLookupKey = ref('');
  const lookedUpTask = ref<ModuleOperationTask | null>(null);
  let packageIdempotency = '';
  const releaseChannel = ref<'stable' | 'prerelease'>('stable');
  const updatesLoading = ref(false);
  const updatesError = ref('');
  const officialBusy = ref(false);
  const officialUpdates = ref<OfficialUpdateSnapshot | null>(null);
  const officialSelection = ref<OfficialModuleSelection | null>(null);
  const officialPreview = ref<OfficialUpdatePreview | null>(null);
  const officialOperation = ref<'install' | 'update'>('update');
  const canSubmitOfficial = computed(() =>
    officialOperation.value === 'install'
      ? props.canInstallOfficial
      : props.canUpdateOfficial
  );
  const catalogSearch = ref('');
  const visibleOfficialCatalog = computed(() =>
    (officialUpdates.value?.catalog || []).filter((row) =>
      moduleLabel(row.key).toLowerCase().includes(catalogSearch.value.trim().toLowerCase())
    )
  );
  let officialIdempotency = '';
  const updateLabels: Record<string, string> = {
    update_available: '有更新，需原生预检',
    current: '源码版本已最新',
    source_newer: '本地源码版本较新',
    no_published_candidate: '当前渠道无发行候选',
  };

  let officialCatalogRequest: AbortController | undefined;
  let officialPreviewRequest: AbortController | undefined;
  let sectionActivation = 0;
  let runtimeGeneration = 0;
  let runtimeRequestScope = '';

  function cancelOfficialCatalog(): void {
    officialCatalogRequest?.abort();
    officialCatalogRequest = undefined;
    updatesLoading.value = false;
  }

  function changeReleaseChannel(): Promise<void> {
    cancelOfficialReads();
    officialUpdates.value = null;
    officialSelection.value = null;
    officialPreview.value = null;
    officialIdempotency = '';
    return checkOfficialUpdates();
  }

  async function checkOfficialUpdates(): Promise<void> {
    if (props.section !== 'official' || !props.canReadUpdates || officialCatalogRequest) return;
    const request = new AbortController();
    officialCatalogRequest = request;
    officialSelection.value = null;
    officialPreview.value = null;
    officialIdempotency = '';
    updatesError.value = '';
    updatesLoading.value = true;
    try {
      const results = await api.officialModuleUpdates(releaseChannel.value, request.signal);
      if (request.signal.aborted) return;
      officialUpdates.value = results;
    } catch (cause) {
      if (!request.signal.aborted)
        updatesError.value = cause instanceof Error ? '读取官方目录失败。' + cause.message : '读取官方目录失败，请重试。';
    } finally {
      if (officialCatalogRequest === request) updatesLoading.value = false;
    }
    if (!request.signal.aborted && officialUpdates.value && moduleChoices.value.length === 0)
      await loadOfficialAuthorNames(request.signal);
    if (officialCatalogRequest === request) officialCatalogRequest = undefined;
  }

  function catalogAvailability(row: OfficialModuleCatalogEntry): string {
    if (row.availability === 'withdrawn') return '此版本已撤回';
    if (row.reason === 'EDITION_UNSUPPORTED') return '不支持当前应用形态';
    return row.availability === 'available' ? '可选，需原生预检' : '当前不可用';
  }

  function catalogDependencies(row: OfficialModuleCatalogEntry): string {
    return (
      row.dependencies
        .map((item) => item.module_key + ' ' + item.version)
        .join('；') || '无'
    );
  }

  async function previewOfficial(row: OfficialModuleUpdate): Promise<void> {
    if (
      !props.canUpdateOfficial ||
      !row.available_version ||
      !row.sha256 ||
      !row.catalog_tag
    )
      return;
    await previewOfficialCandidate(
      {
        module_key: row.key,
        version: row.available_version,
        sha256: row.sha256,
        catalog_tag: row.catalog_tag,
        channel: releaseChannel.value,
      },
      'update'
    );
  }

  async function previewCatalog(
    row: OfficialModuleCatalogEntry
  ): Promise<void> {
    if (!props.canInstallOfficial || row.availability !== 'available') return;
    await previewOfficialCandidate(
      {
        module_key: row.key,
        version: row.version,
        sha256: row.sha256,
        catalog_tag: row.catalog_tag,
        channel: row.channel,
      },
      'install'
    );
  }

  async function previewOfficialCandidate(
    selection: OfficialModuleSelection,
    operation: 'install' | 'update'
  ): Promise<void> {
    if (props.section !== 'official' || officialBusy.value || updatesLoading.value) return;
    const request = new AbortController();
    officialPreviewRequest = request;
    officialOperation.value = operation;
    officialBusy.value = true;
    updatesError.value = '';
    officialPreview.value = null;
    officialIdempotency = '';
    officialSelection.value = selection;
    try {
      const preview = await api.previewOfficialModule(selection, operation, request.signal);
      if (request.signal.aborted) return;
      officialPreview.value = preview;
      operationsDrawer.value = true;
      emit('open-operations');
    } catch (cause) {
      if (!request.signal.aborted)
        updatesError.value = cause instanceof Error ? cause.message : '模块预检未通过';
    } finally {
      if (officialPreviewRequest === request) {
        officialPreviewRequest = undefined;
        officialBusy.value = false;
      }
    }
  }

  async function applyOfficial(): Promise<void> {
    if (
      !canRunOperations.value ||
      officialBusy.value ||
      packageLoading.value ||
      !canSubmitOfficial.value ||
      !officialSelection.value ||
      !officialPreview.value
    )
      return;
    const activation = sectionActivation;
    const selection = { ...officialSelection.value };
    const operation = officialOperation.value;
    const action = operation === 'install' ? '安装' : '升级';
    const digest = officialPreview.value.selection_sha256;
    officialBusy.value = true;
    try {
      const confirmed = await ElMessageBox.confirm(
        '将' +
          action +
          ' ' +
          selection.module_key +
          ' ' +
          selection.version +
          '，可能执行迁移并使相关模块短暂不可用。任务执行时会重新核对权限、依赖和迁移状态。确认提交？',
        '确认模块' + action,
        { type: 'warning' }
      ).catch(() => false);
      if (!confirmed || activation !== sectionActivation || !canSubmitOfficial.value) return;
      updatesError.value = '';
      officialIdempotency ||=
        'official-module-' +
        Array.from(crypto.getRandomValues(new Uint8Array(16)), (value) =>
          value.toString(16).padStart(2, '0')
        ).join('');
      packageTask.value = await api.applyOfficialModule(
        selection,
        digest,
        officialIdempotency,
        operation
      );
      officialPreview.value = null;
      officialSelection.value = null;
    } catch (cause) {
      updatesError.value =
        cause instanceof Error ? cause.message : '模块任务提交失败';
    } finally {
      officialBusy.value = false;
    }
  }
  const activeModules = ref<string[]>([]);
  const previews = ref<Record<string, DeveloperModuleCatalog['package_preview']>>({});
  const previewLoading = ref(new Set<string>());
  const previewErrors = ref<Record<string, string>>({});
  function packagePreview(module: DeveloperModuleCatalog) {
    return previews.value[module.key] ?? module.package_preview;
  }
  function packagePreviewLabel(module: DeveloperModuleCatalog): string {
    const status = packagePreview(module).status;
    if (status === 'not_checked') return '待计算';
    if (status === 'ready') return '就绪';
    return '受阻';
  }
  async function loadPackagePreview(key: string): Promise<void> {
    if (previewLoading.value.has(key)) return;
    const request = catalogRequest;
    previewLoading.value.add(key);
    delete previewErrors.value[key];
    try {
      const result = await api.developerCatalog(key);
      if (request !== catalogRequest || props.section !== 'modules') return;
      const preview = result.modules.find((module) => module.key === key)?.package_preview;
      if (!preview) throw new Error('目录中已找不到此模块');
      previews.value[key] = preview;
    } catch (cause) {
      if (request === catalogRequest && props.section === 'modules')
        previewErrors.value[key] = cause instanceof Error ? cause.message : '打包预览加载失败';
    } finally {
      previewLoading.value.delete(key);
    }
  }
  const selected = ref('');
  const snapshot = ref<DeveloperCenterCatalogSnapshot | null>(null);
  const filteredModules = computed(() =>
    (snapshot.value?.modules ?? []).filter((module) => !selected.value || module.key === selected.value)
  );
  const moduleChoices = ref<Array<{ key: string; name: string }>>([]);
  const localModuleNames = computed(
    () => new Map(moduleChoices.value.map(({ key, name }) => [key, name]))
  );
  function moduleLabel(key: string, name = localModuleNames.value.get(key)): string {
    return name && name !== key ? `${name}（${key}）` : key;
  }

  const labels: Record<string, string> = {
    declaration: '声明',
    discovery: '发现',
    registration: '注册',
    runtime_effective: '运行有效',
    tests: '测试',
    api_catalog: 'API 目录',
  };
  const evidenceStatusLabels: Record<string, string> = {
    available: '可用',
    declared: '已声明',
    discovered: '已发现',
    registered: '已注册',
    not_checked: '未探测',
    not_recorded: '无记录',
    blocked: '受阻',
    stale: '已过期',
    unavailable: '不可用',
  };
  function evidenceText(key: string, code: string, status: string): string {
    const summary = snapshot.value?.summary;
    switch (code) {
      case 'MODULE_DECLARATIONS_READ': return '已读取 ' + (summary?.modules ?? 0) + ' 个模块声明。';
      case 'MODULE_DECLARATION_FOUND': return '已读取此模块的声明文件。';
      case 'MODULE_DISCOVERY_READY': return '有 ' + (summary?.discovered ?? 0) + ' 个模块通过严格发现检查。';
      case 'MODULE_DISCOVERED': return '此模块通过了严格发现检查。';
      case 'MODULE_REGISTRY_READY': return '有 ' + (summary?.registered ?? 0) + ' 个锁定模块已编译并注册。';
      case 'MODULE_REGISTERED': return '此模块已编译并加入模块注册表。';
      case 'MODULE_RUNTIME_NOT_PROBED': return '本次只读取诊断目录，未探测模块业务功能是否正常运行。';
      case 'MODULE_TEST_EVIDENCE_NOT_RECORDED': return '当前没有登记与此源码版本对应的测试结果。';
      case 'API_CATALOG_AVAILABLE': return '已加载 ' + (summary?.routes ?? 0) + ' 条 API 目录记录。';
      case 'API_CATALOG_UNAVAILABLE': return '找不到当前源码版本的生成目录，请运行 API 目录生成命令。';
      case 'API_CATALOG_STALE': return '生成目录与当前源码版本不一致，请重新生成 API 目录。';
      case 'API_CATALOG_INVALID': return '无法读取生成的 API 目录，请检查目录文件和原因码。';
      default:
        if (status === 'blocked') return `${labels[key] ?? '当前阶段'}检查受阻，可用原因码定位问题。`;
        return '暂时无法确认当前阶段的结果，可用原因码定位问题。';
    }
  }
  function diagnosticRows(items: DeveloperCenterCatalogSnapshot['status'], aggregate = false) {
    return Object.entries(items).map(([key, item]) => {
      const status = !aggregate && item.code === 'MODULE_DISCOVERY_READY' ? 'unavailable'
        : !aggregate && item.code === 'MODULE_REGISTRY_READY' ? 'unavailable'
        : item.status;
      return {
        label: labels[key] ?? key,
        code: item.code,
        status,
        statusLabel: evidenceStatusLabels[status] ?? '未知',
        reason: !aggregate && item.code === 'MODULE_DISCOVERY_READY' ? '发现检查已运行，未找到此模块。'
          : !aggregate && item.code === 'MODULE_REGISTRY_READY' ? '注册检查已运行，此模块未加入注册表。'
          : evidenceText(key, item.code, status),
      };
    });
  }
  const statusRows = computed(() => diagnosticRows(snapshot.value?.status ?? {}, true));

  let catalogRequest = 0;
  async function load(): Promise<void> {
    const section = props.section;
    if (!props.canReadCatalog || (section !== 'modules' && section !== 'diagnostics'))
      return;
    const request = ++catalogRequest;
    activeModules.value = [];
    previews.value = {};
    previewErrors.value = {};
    loading.value = true;
    error.value = '';
    try {
      const next = await api.developerCatalog();
      if (request !== catalogRequest || section !== props.section) return;
      snapshot.value = next;
      if (section === 'modules')
        moduleChoices.value = next.modules.map(({ key, name }) => ({ key, name }));
    } catch (cause) {
      if (request === catalogRequest && section === props.section)
        error.value = cause instanceof Error ? cause.message : '开发者目录加载失败';
    } finally {
      if (request === catalogRequest) loading.value = false;
    }
  }

  async function loadRuntime(page = 1): Promise<void> {
    if (props.section !== 'installations' || !props.canReadRuntime) return;
    const moduleKey = selected.value;
    const scope = moduleKey + ':' + page;
    if (runtimeLoading.value && runtimeRequestScope === scope) return;
    const generation = ++runtimeGeneration;
    runtimeRequestScope = scope;
    runtimeLoading.value = true;
    runtimeError.value = '';
    const stillCurrent = () =>
      generation === runtimeGeneration &&
      props.section === 'installations' && props.canReadRuntime &&
      selected.value === moduleKey;
    try {
      const result = await api.runtimeModules(moduleKey, page);
      if (!stillCurrent()) return;
      runtimeRows.value = result.lists;
      runtimeTotal.value = result.count;
      runtimePage.value = page;
      runtimeLoaded.value = true;
    } catch (cause) {
      if (stillCurrent()) {
        // A transient refresh failure is not an empty installation inventory.
        // Keep the confirmed rows and the page/counter until a good response.
        runtimeError.value =
          cause instanceof Error ? cause.message : '安装状态读取失败';
      }
    } finally {
      if (generation === runtimeGeneration) {
        runtimeLoading.value = false;
        runtimeRequestScope = '';
      }
    }
  }

  function selectPackage(event: Event): void {
    packageFile.value = (event.target as HTMLInputElement).files?.[0] || null;
    packageIdempotency = '';
  }

  async function submitPackage(): Promise<void> {
    if (
      !canRunOperations.value ||
      officialBusy.value ||
      packageLoading.value ||
      (packageOperation.value === 'install'
        ? !props.canInstall
        : !props.canUpdate)
    )
      return;
    if (!packageFile.value || !/^[a-f0-9]{64}$/.test(packageSha.value)) {
      packageError.value = '请选择 .tar 文件并填写 64 位小写 SHA-256';
      return;
    }
    const form = new FormData();
    form.append('package', packageFile.value);
    form.append('expected_sha256', packageSha.value);
    if (packageSignature.value)
      form.append('signature_key_id', packageSignature.value);
    packageIdempotency ||= `module-${Array.from(
      crypto.getRandomValues(new Uint8Array(16)),
      (byte) => byte.toString(16).padStart(2, '0')
    ).join('')}`;
    packageLoading.value = true;
    packageError.value = '';
    try {
      packageTask.value = await api.submitModulePackage(
        packageOperation.value,
        form,
        packageIdempotency
      );
    } catch (cause) {
      packageError.value =
        cause instanceof Error ? cause.message : '模块任务提交失败';
    } finally {
      packageLoading.value = false;
    }
  }

  async function lookupTask(): Promise<void> {
    if (!canRunOperations.value || !props.canReadTasks ||
        packageLoading.value || !taskLookupKey.value.trim()) return;
    packageLoading.value = true;
    packageError.value = '';
    lookedUpTask.value = null;
    const key = taskLookupKey.value.trim();
    try {
      const task = await api.moduleOperationTask(key);
      if (!canRunOperations.value || taskLookupKey.value.trim() !== key) return;
      if (task.task_key !== key) throw new Error('返回任务标识与查询不一致');
      lookedUpTask.value = task;
    } catch (cause) {
      if (canRunOperations.value)
        packageError.value = cause instanceof Error ? cause.message : '查询模块任务失败';
    } finally {
      packageLoading.value = false;
    }
  }

  async function refreshPackageTask(): Promise<void> {
    if (
      !canRunOperations.value ||
      !props.canReadTasks ||
      !packageTask.value ||
      packageLoading.value ||
      officialBusy.value
    )
      return;
    const taskKey = packageTask.value.task_key;
    packageLoading.value = true;
    packageError.value = '';
    try {
      const task = await api.moduleOperationTask(taskKey);
      if (packageTask.value?.task_key !== taskKey) return;
      if (task.task_key !== taskKey)
        throw new Error('返回的任务与当前回执不一致，请重新刷新。');
      packageTask.value = task;
      // The operations page never loads the installation list implicitly.
      // Navigate to 安装与依赖 to read the updated state, if authorized.
    } catch (cause) {
      packageError.value =
        cause instanceof Error ? cause.message : '模块任务状态读取失败';
    } finally {
      packageLoading.value = false;
    }
  }

  function evidenceRows(module: DeveloperModuleCatalog) {
    return diagnosticRows(module.evidence);
  }
  function frontendEntries(module: DeveloperModuleCatalog): string {
    if (module.source.frontend_clients.length === 0) return '后端模块';
    return module.source.frontend_clients
      .map(({ client_key: client, entry }) => `${client}: ${entry}`)
      .join('；');
  }
  function tagType(status: string): '' | 'success' | 'warning' | 'danger' {
    if (
      ['available', 'declared', 'discovered', 'registered', 'ready'].includes(
        status
      )
    )
      return 'success';
    if (status === 'blocked') return 'danger';
    return 'warning';
  }

  async function loadOfficialAuthorNames(signal: AbortSignal): Promise<void> {
    if (!props.canReadCatalog) return;
    try {
      const catalog = await api.developerCatalog('', signal);
      if (!signal.aborted)
        moduleChoices.value = catalog.modules.map(({ key, name }) => ({ key, name }));
    } catch {
      // The official release index remains usable with module keys.
    }
  }

  function cancelOfficialReads(): void {
    cancelOfficialCatalog();
    if (officialPreviewRequest) {
      officialPreviewRequest.abort();
      officialPreviewRequest = undefined;
      officialSelection.value = null;
      officialPreview.value = null;
      officialBusy.value = false;
    }
  }
  function activateSection(section: DeveloperSection) {
    sectionActivation += 1;
    if (section !== 'installations') {
      runtimeGeneration += 1;
      runtimeRequestScope = '';
      runtimeLoading.value = false;
    }
    selected.value = '';
    if (section !== 'official') {
      operationsDrawer.value = false;
      cancelOfficialReads();
    }
    if (section === 'diagnostics') authorView.value = 'diagnostics';
    else if (section === 'modules' && authorView.value !== 'diagnostics') authorView.value = 'catalog';
    if (section === 'modules' || section === 'diagnostics') void load();
    else if (section === 'installations') void loadRuntime(1);
    else if (section === 'official') void checkOfficialUpdates();
  }
  onMounted(() => activateSection(props.section));
  watch(() => props.section, (section) => activateSection(section));
  onBeforeUnmount(() => {
    runtimeGeneration += 1;
    sectionActivation += 1;
    cancelOfficialReads();
  });
</script>

<style scoped>
  .backup-center-card {
    margin-bottom: 16px;
  }
  .pa-page-query.developer-toolbar {
    margin-block-end: var(--pa-shell-gap);
  }
  .developer-toolbar .el-select,
  .developer-toolbar .el-input {
    width: min(320px, 100%);
  }
  @media (max-width: 760px) {
    .developer-toolbar {
      justify-content: flex-start;
      flex-wrap: wrap;
    }
    .developer-toolbar .el-button {
      flex: 1 1 0;
      min-width: 0;
    }
  }
</style>
