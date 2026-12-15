import axios from 'axios';
import type { AxiosRequestConfig, AxiosResponse } from 'axios';
import {
  createMemoryRefreshCoordinator,
  createPlatformSession,
  formatRequestError,
  type PlatformSessionSnapshot,
} from '@peanut-admin/client';

const sessionState = createPlatformSession(() => window.location.reload());
import.meta.hot?.dispose(sessionState.dispose);
const platformRefreshCoordinator = createMemoryRefreshCoordinator();
type SessionConfig = AxiosRequestConfig & {
  platformSession?: PlatformSessionSnapshot;
  platformRefreshRetried?: boolean;
};

interface Envelope<T> {
  code: number;
  msg: string;
  data: T;
}

export interface ModuleDependencyState {
  module_key: string;
  version: string;
  satisfied: boolean;
  unavailable_reason: string | null;
}

export interface ModuleRuntimeRow {
  module_key: string;
  name: string;
  version: string;
  manifest_digest: string;
  package_key: string;
  package_version: string;
  package_modules: string[];
  status: string;
  dependencies: ModuleDependencyState[];
  optional_dependencies: ModuleDependencyState[];
  pending_actions: string[];
  dependents: string[];
  plan_reference_count: number;
  blockers: string[];
  lifecycle_protected: boolean;
}

export interface ModuleOperationTask {
  task_key: string;
  status: string;
  current_step: string;
  operation: 'install' | 'update' | 'retire' | 'purge';
  package_key: string;
  last_error_code: string | null;
  result: Record<string, unknown> | null;
  recovery_pointer: Record<string, unknown> | null;
}

export interface UninstallPlanEntry {
  scope: string;
  table: string;
  action: string;
  count: number;
  identifiers: string[];
}

export interface UninstallPreview {
  operation: 'preview';
  plan_digest: string;
  confirm_plan: Record<string, unknown>;
  affected_modules: Array<{ module_key: string }>;
  preserved: UninstallPlanEntry[];
  removed: UninstallPlanEntry[];
  blockers: Array<{
    code: string;
    kind?:
      | 'product_policy'
      | 'business_dependency'
      | 'plan_reference'
      | 'lifecycle'
      | 'data_integrity';
    identifiers: string[];
  }>;
}

const client = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || undefined,
  withCredentials: true,
  timeout: 15_000,
});

client.interceptors.request.use((config) => {
  const request = config as SessionConfig;
  const snapshot = request.platformSession || sessionState.current();
  if (!sessionState.sameIdentity(snapshot))
    throw new Error('The platform session has changed.');
  const { token } = sessionState.current();
  request.platformSession = { ...snapshot, token };
  if (token) {
    config.headers = config.headers || {};
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

const isSessionEndpoint = (url = '') =>
  [
    '/platformapi/v1/session/login',
    '/platformapi/v1/session/refresh',
    '/platformapi/v1/session/logout',
  ].includes(url);

const handleResponse = async (response: AxiosResponse<Envelope<unknown>>) => {
  const envelope = response.data as Envelope<unknown>;
  const config = response.config as SessionConfig;
  const snapshot = config.platformSession || sessionState.current();
  const recoverableUnauthorized =
    envelope?.code === 40100 &&
    snapshot.token !== null &&
    !isSessionEndpoint(config.url);
  const canRefresh =
    recoverableUnauthorized &&
    !config.platformRefreshRetried &&
    typeof navigator !== 'undefined' &&
    !!navigator.locks;
  if (canRefresh) {
    config.platformRefreshRetried = true;
    const refreshedToken = await platformRefreshCoordinator.coordinate({
      scope: JSON.stringify([snapshot.generation, snapshot.token]),
      failedToken: snapshot.token,
      getAccessToken: () =>
        sessionState.sameIdentity(snapshot)
          ? sessionState.current().token
          : null,
      refresh: () =>
        sessionState.withCookieLock(
          async () => {
            const activeToken = sessionState.current().token;
            if (activeToken && activeToken !== snapshot.token)
              return activeToken;
            const result = await client.post<Envelope<{ access_token: string }>>(
              '/platformapi/v1/session/refresh',
              {},
              { platformSession: snapshot } as SessionConfig
            );
            if (!sessionState.matches(snapshot))
              throw new Error('The platform session has changed.');
            if (result.data.code === 40100) sessionState.setToken(null);
            if (result.data.code !== 20000) {
              const details = result.data.data as { error_code?: string } | null;
              const code = details?.error_code;
              const message =
                code && MODULE_ERROR_MESSAGES[code]
                  ? `${MODULE_ERROR_MESSAGES[code]}（${code}）`
                  : result.data.msg || '模块治理请求失败';
              throw new Error(formatRequestError(message, result));
            }
            sessionState.setToken(result.data.data.access_token, false);
            return result.data.data.access_token;
          },
          snapshot,
          true
        ),
    });
    if (!sessionState.sameIdentity(snapshot) || !refreshedToken)
      throw new Error('The platform session has changed.');
    config.platformSession = {
      generation: snapshot.generation,
      token: refreshedToken,
    };
    config.headers = config.headers || {};
    config.headers.Authorization = `Bearer ${refreshedToken}`;
    return client.request(config);
  }
  return response;
};

client.interceptors.response.use(handleResponse, (error) => {
  if (axios.isCancel(error)) return Promise.reject(error);
  const response = axios.isAxiosError(error)
    ? (error.response as AxiosResponse<Envelope<unknown>> | undefined)
    : undefined;
  if (response?.data && typeof response.data.code === 'number')
    return handleResponse(response);
  return Promise.reject(error);
});

const MODULE_ERROR_MESSAGES: Record<string, string> = {
  MODULE_RUNTIME_MUTATION_DISABLED: '当前环境未开放实例模块治理',
  MODULE_PACKAGE_REQUEST_INVALID: '模块包、SHA-256 或签名参数无效',
  OPS_MODULE_LOCAL_WORKER_UNAVAILABLE: '当前应用尚未配置开发模块任务执行器',
  OPS_MODULE_RESOURCE_NOT_REGISTERED: '模块任务执行器或目标未在当前应用登记',
  OPS_MODULE_RESOURCE_BOUNDARY_INVALID: '模块任务执行器与当前应用登记不匹配',
  OPS_MODULE_RESOURCE_REGISTRY_PATH_INVALID: '当前应用的资源登记文件不可用',
  OPS_MODULE_REQUEST_DIRECTORY_INVALID: '模块任务的已登记收件目录不可用',
  MODULE_REGISTRY_UNAVAILABLE: '模块注册表当前不可用',
  PLUGIN_LOCK_INVALID: '生产模块锁无效，请先修复发布工程输入',
  PLUGIN_ARTIFACT_MISMATCH: '模块包内容与已登记摘要不一致',
  MODULE_UNINSTALL_PLAN_CHANGED: '卸载计划已变化，请重新预览后确认',
  MODULE_UNINSTALL_BLOCKED: '当前状态不允许卸载该模块',
  MODULE_DISABLE_REQUIRED:
    '请先停用目标模块，排空在途请求、任务和回调，完成必要的人工数据处理后再预览卸载',
  WORKFLOW_LIFECYCLE_ACTIVE: '工作流实例或业务副作用尚未结束，暂不能卸载',
  MODULE_DEPENDENT_INSTALLED: '仍有已安装模块依赖该模块',
  PLUGIN_TENANT_MODULE_ACTIVE: '请先移除套餐对该模块的引用',
  MODULE_OWNED_TABLE_EXTERNAL_REFERENCE:
    '模块业务表仍被 Bundle 外部数据引用，不能执行 Purge',
  MODULE_OWNED_TABLE_FK_CYCLE: '模块业务表存在无法安全拆除的外键环',
  MODULE_LIFECYCLE_BUSY: '该模块包正在执行其他治理操作，请稍后重试',
  MODULE_STATE_INVALID: '模块当前状态不允许执行该操作',
  MODULE_CHANGE_REASON_INVALID: '变更原因需为 3 至 500 个字符',
  MODULE_LIFECYCLE_PROTECTED: '该模块属于实例核心能力，不允许停用、退役或清除',
  PLUGIN_INSTALL_RECOVERY_IDENTITY_MISMATCH:
    '安装恢复包身份不一致，必须重试原包或使用更高版本修复包',
  MODULE_MIGRATION_REPAIR_REQUIRED:
    '数据库迁移处于不确定状态，需要追加幂等修复 migration 后前滚',
  MODULE_MIGRATION_REPAIR_INVALID: '修复 migration 的前驱声明无效',
  MODULE_CREATE_KEY_INVALID: 'Module key 格式无效',
  MODULE_CREATE_VENDOR_INVALID: 'Module vendor 格式无效',
  MODULE_CREATE_VENDOR_MISMATCH: 'Module vendor 必须由 Module key 的首段派生',
  MODULE_CREATE_TARGET_EXISTS: '该 Module 的前端或后端目录已经存在',
  MODULE_CREATE_TEMPLATE_INVALID: '统一 Module 脚手架模板不可用',
  MODULE_CREATE_FAILED: 'Module 脚手架生成失败',
  PLATFORM_REFRESH_CREDENTIAL_INVALID: '平台登录状态已过期，请重新登录',
};

async function unwrap<T>(
  request: Promise<AxiosResponse<Envelope<T>>>
): Promise<T> {
  let response: AxiosResponse<Envelope<T>>;
  try {
    response = await request;
  } catch (cause) {
    if (axios.isCancel(cause)) throw cause;
    if (!axios.isAxiosError(cause)) throw cause;
    const errorResponse = cause.response as
      | AxiosResponse<Envelope<T>>
      | undefined;
    if (!errorResponse) throw new Error('网络请求失败，请检查网络连接后重试');
    if (!errorResponse.data || typeof errorResponse.data.code !== 'number') {
      throw new Error(formatRequestError('模块治理请求失败', errorResponse));
    }
    response = errorResponse;
  }
  const snapshot = (response.config as SessionConfig).platformSession;
  if (snapshot && !sessionState.matches(snapshot) && !(
    response.data.code === 20000 && snapshot.generation && snapshot.token &&
    sessionState.sameIdentity(snapshot) && sessionState.current().token &&
    !response.config.url?.startsWith('/platformapi/v1/session/')
  ))
    throw new Error('The platform session has changed.');
  if (response.data.code !== 20000) {
    if (
      snapshot?.token &&
      response.data.code === 40100 &&
      response.config.url !== '/platformapi/v1/session/login'
    ) {
      await sessionState.withCookieLock(async () => {
        if (sessionState.matches(snapshot)) sessionState.setToken(null);
      }, snapshot);
    }
    const details = response.data.data as { error_code?: string } | null;
    const code = details?.error_code;
    const message =
      code && MODULE_ERROR_MESSAGES[code]
        ? `${MODULE_ERROR_MESSAGES[code]}（${code}）`
        : code || response.data.msg || '模块治理请求失败';
    throw new Error(formatRequestError(message, response));
  }
  return response.data.data;
}

export function moduleErrorMessage(cause: unknown): string {
  const code = cause instanceof Error ? cause.message : '';
  const message = MODULE_ERROR_MESSAGES[code];
  if (message) return `${message}（${code}）`;
  return code || '模块治理请求失败';
}

export function hasPlatformSession(): boolean {
  return sessionState.current().token !== null;
}

export async function loginPlatform(
  email: string,
  password: string
): Promise<void> {
  const snapshot = sessionState.current();
  await sessionState.withCookieLock(async () => {
    const session = await unwrap<{ access_token: string }>(
      client.post('/platformapi/v1/session/login', { email, password })
    );
    if (!sessionState.sameIdentity(snapshot))
      throw new Error('The platform session has changed.');
    sessionState.setToken(session.access_token);
  }, snapshot);
}

export function listModules(params: {
  page: number;
  page_size: number;
  module_key?: string;
}) {
  return unwrap<{
    lists: ModuleRuntimeRow[];
    count: number;
    pageNo: number;
    pageSize: number;
  }>(client.get('/platformapi/v1/platform-module-lifecycle/lists', { params }));
}

export function installPackage(
  form: FormData,
  idempotencyKey: string,
  operation: 'install' | 'update' = 'install'
) {
  return unwrap<ModuleOperationTask>(
    client.post(`/platformapi/v1/platform-module-lifecycle/${operation}`, form, {
      headers: { 'Idempotency-Key': idempotencyKey },
    })
  );
}

export function moduleOperationTask(taskKey: string) {
  return unwrap<ModuleOperationTask>(
    client.get(
      `/platformapi/v1/platform-module-lifecycle/task/${encodeURIComponent(taskKey)}`
    )
  );
}

export function createModule(
  moduleKey: string,
  targetClient: 'none' | 'admin-web' = 'none'
) {
  return unwrap<{
    operation: 'created';
    module_key: string;
    backend_path: string;
    frontend_path: string | null;
  }>(
    client.post('/platformapi/v1/platform-module-lifecycle/create', {
      module_key: moduleKey,
      client: targetClient,
    })
  );
}

export function previewUninstall(moduleKey: string, purge: boolean) {
  return unwrap<UninstallPreview>(
    client.post('/platformapi/v1/platform-module-lifecycle/uninstall', {
      module_key: moduleKey,
      purge,
      preview: true,
    })
  );
}

export function executeUninstall(
  moduleKey: string,
  purge: boolean,
  preview: UninstallPreview,
  changeReason: string,
  idempotencyKey: string
) {
  return unwrap<ModuleOperationTask>(
    client.post(
      '/platformapi/v1/platform-module-lifecycle/uninstall',
      {
        module_key: moduleKey,
        purge,
        preview: false,
        confirm_package_key: preview.confirm_plan.package_key,
        confirm_plan_digest: preview.plan_digest,
        confirm_plan: preview.confirm_plan,
        change_reason: changeReason,
      },
      { headers: { 'Idempotency-Key': idempotencyKey } }
    )
  );
}

export function disableModule(moduleKey: string, changeReason: string) {
  return unwrap<Record<string, unknown>>(
    client.post('/platformapi/v1/platform-module-lifecycle/disable', {
      module_key: moduleKey,
      change_reason: changeReason,
    })
  );
}

export function syncModules(moduleKey?: string) {
  return unwrap<Record<string, unknown>>(
    client.post('/platformapi/v1/platform-module-lifecycle/sync', {
      module_key: moduleKey || '',
    })
  );
}
