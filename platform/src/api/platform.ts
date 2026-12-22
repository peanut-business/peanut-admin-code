import type {
  components as GeneratedPlatformSchemas,
  operations as GeneratedPlatformOperations,
} from '../../../web/src/generated/openapi';

export type TenantProfile = GeneratedPlatformSchemas['schemas']['PlatformTenant'];
export type TenantProfileInput = GeneratedPlatformSchemas['schemas']['PlatformTenantProfileRequest'];
export type PlatformRoleNodeSelection = GeneratedPlatformSchemas['schemas']['PlatformRoleNodeSelection'];
export type PlatformRoleNodeWrite = GeneratedPlatformSchemas['schemas']['PlatformRoleNodeSaveRequest'];
export type PlatformRoleAuthorizationRow = GeneratedPlatformSchemas['schemas']['PlatformRoleAuthorizationRow'];
export type PlatformPublicMemberRoleNodes = GeneratedPlatformSchemas['schemas']['PlatformPublicMemberRoleNodes'];
type PlatformPublicMemberRoleNodesWrite = GeneratedPlatformSchemas['schemas']['PlatformPublicMemberRoleNodesReplaceRequest'];
export type PlatformTenantRoleNodes = GeneratedPlatformSchemas['schemas']['AdminRoleNodeGrants'];
export type PlatformNavigationLink = GeneratedPlatformSchemas['schemas']['PlatformNavigationLink'];
export type PlanMenuEntitlements = GeneratedPlatformSchemas['schemas']['TenantPlanMenus'];
type PlanMenuEntitlementsWrite = GeneratedPlatformSchemas['schemas']['TenantPlanMenusWrite'];

import axios from 'axios';
import { createMemoryRefreshCoordinator } from '@peanut-admin/vue';
import { formatRequestError } from '@peanut-admin/client';
import {
  createPlatformSession,
  type PlatformSessionSnapshot,
} from '@peanut-admin/client';
import type { PlatformApiAccess } from '../core/platform-access';
import {
  platformAuditPage,
  platformDeveloperOfficialActions,
  platformDeveloperOfficialUpdatesRead,
  platformDeveloperPage,
  platformDeveloperRuntimeRead,
  platformDeveloperUploadActions,
  platformModuleTaskRead,
  platformOperatorCreate,
  platformOperatorRolesReplace,
  platformOperatorsPage,
  platformOperatorTransitions,
  platformOperatorUpdate,
  platformOpsBackupsPage,
  platformOpsBackupCreate,
  platformOpsDiagnosticsDownload,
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
  platformPermissionApisPage,
  platformPermissionApiBindingRead,
  platformPermissionApiBindingUpdate,
  platformPermissionBundleCreate,
  platformPermissionBundlesPage,
  platformPermissionBundleUpdate,
  platformPermissionCatalogRead,
  platformPermissionMenusPage,
  platformMenuDirectApiBindingRead,
  platformMenuDirectApiBindingWrite,
  platformMenuNavigationUpdate,
  platformTenantMenusPage,
  platformTenantMenuNavigationUpdate,
  platformTenantMenuBindingRead,
  platformTenantMenuBindingWrite,
  platformPermissionMenuBindingUpdate,
  platformPlanActions,
  platformPlansPage,
  platformRoleArchive,
  platformRoleAuthorizationPreview,
  platformRoleAuthorizationCatalogAudit,
  platformRoleCreate,
  platformRoleAuthorizationPage,
  platformRoleNodesRead,
  platformTenantRoleNodesRead,
  platformTenantPublicRoleNodesRead,
  platformTenantPublicRoleNodesSave,
  platformRoleNodeSave,
  platformRolePermissionAssign,
  platformRolesPage,
  platformRoleUpdate,
  platformStorageLegacyRead,
  platformStorageAccountCreate,
  platformStoragePages,
  platformStorageRouteUpdateActions,
  platformStorageSpaceCreateActions,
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
} from '../core/platform-shell-definitions';
import {
  readPlan,
  readPlanPage,
  readTenantLicense,
  readTenantLicensePage,
  type PlanCreate,
  type PlanUpdate,
  type LicenseInput,
} from './tenant-license';
import {
  readPermissionApi,
  readPermissionBundle,
  readPermissionMenuBinding,
  readPermissionPage,
  type PermissionAudience,
} from './permission-bundles';
import type { AxiosRequestConfig, AxiosResponse } from 'axios';
import {
  readRoleAuthorizationPreview,
  readRoleAuthorizationCatalogAudit,
  type RoleAuthorizationCatalogCandidate,
  type RoleAuthorizationCandidate,
} from './role-authorization-preview';
import type {
  MaintenanceScheduleInput,
  OpsConsoleTransport,
  OpsTransportResult,
} from '../modules/peanut-ops/contribution';

interface Envelope<T> {
  code: number;
  msg: string;
  data: T;
}

export interface Page<T> {
  lists: T[];
  count: number;
}

export interface OfficialModuleUpdate {
  key: string;
  source_version: string;
  available_version: string | null;
  sha256: string | null;
  catalog_tag: string | null;
  status:
    | 'update_available'
    | 'current'
    | 'source_newer'
    | 'no_published_candidate';
  compatibility: 'native_preflight_required';
}

export interface OfficialModuleCatalogEntry {
  key: string;
  version: string;
  sha256: string;
  catalog_tag: string;
  channel: 'stable' | 'prerelease';
  editions: Array<'standalone' | 'multi-tenant'>;
  dependencies: Array<{ module_key: string; version: string }>;
  kernel_constraint: string;
  source_version: string | null;
  availability: 'available' | 'incompatible' | 'withdrawn';
  reason: string | null;
}

export interface OfficialModuleSelection {
  module_key: string;
  version: string;
  sha256: string;
  catalog_tag: string;
  channel: 'stable' | 'prerelease';
}

export interface OfficialUpdateSnapshot {
  schema_version: 1;
  channel: 'stable' | 'prerelease';
  edition: 'standalone' | 'multi-tenant';
  modules: OfficialModuleUpdate[];
  catalog: OfficialModuleCatalogEntry[];
  withdrawal_policy: 'verified-current' | 'legacy-index';
  scaffold: {
    current_version: string;
    available_version: string | null;
    status: string;
    upgrade_method: 'native_cli_plan';
  };
  changed: false;
  scope: string;
}

export interface OfficialUpdatePreview {
  dry_run: true;
  operation: 'install' | 'update';
  plan: Record<string, unknown>;
  selection_sha256: string;
}

export interface RuntimeModuleDependency {
  module_key: string;
  version: string;
  satisfied: boolean;
  unavailable_reason: string | null;
}

export interface RuntimeModuleStatus {
  module_key: string;
  name: string;
  version: string;
  status: string;
  plan_reference_count: number;
  dependencies: RuntimeModuleDependency[];
  optional_dependencies: RuntimeModuleDependency[];
  pending_actions: string[];
}

export interface ModuleOperationTask {
  task_key: string;
  status: string;
  current_step: string;
  operation: string;
  package_key: string;
  last_error_code: string | null;
  result: Record<string, unknown> | null;
  recovery_pointer: Record<string, unknown> | null;
}

export interface Session {
  access_token: string;
  expires_in: number;
}

export type PlatformMenuPresentation = NonNullable<
  GeneratedPlatformSchemas['schemas']['PlatformSessionInfo']['menu_presentation']
>[number];

export interface SessionInfo {
  audience: 'platform';
  account_id: string;
  account_email?: string | null;
  platform_operator_id: string;
  authorization_source: GeneratedPlatformSchemas['schemas']['PlatformSessionInfo']['authorization_source'];
  permissions: string[];
  navigation: string[];
  navigation_links: PlatformNavigationLink[];
  menu_presentation: PlatformMenuPresentation[];
  api_access: PlatformApiAccess[];
}

function readSessionInfo(value: unknown): SessionInfo {
  if (typeof value !== 'object' || value === null || Array.isArray(value))
    throw new Error('平台会话信息格式异常');
  const row = value as Record<string, unknown>;
  const strings = (items: unknown): items is string[] =>
    Array.isArray(items) && items.every((item) => typeof item === 'string');
  if (
    row.audience !== 'platform' ||
    typeof row.account_id !== 'string' ||
    typeof row.platform_operator_id !== 'string' ||
    !strings(row.permissions) ||
    !strings(row.navigation) ||
    !Array.isArray(row.navigation_links) ||
    !Array.isArray(row.api_access)
  )
    throw new Error('平台会话授权信息不完整，请刷新后重试');
  const access = row.api_access.map((item: unknown): PlatformApiAccess => {
    if (typeof item !== 'object' || item === null || Array.isArray(item))
      throw new Error('平台 API 授权信息格式异常');
    const endpoint = item as Record<string, unknown>;
    if (
      typeof endpoint.method !== 'string' ||
      typeof endpoint.path !== 'string'
    )
      throw new Error('平台 API 授权信息格式异常');
    return { method: endpoint.method.toUpperCase(), path: endpoint.path };
  });
  const links = row.navigation_links.map((item: unknown): PlatformNavigationLink => {
    if (typeof item !== 'object' || item === null || Array.isArray(item))
      throw new Error('平台导航信息格式异常');
    const { key, parent_key, name, icon, route_path, navigation_mode } = item as Record<string, unknown>;
    if (
      typeof key !== 'string' ||
      (parent_key !== null && typeof parent_key !== 'string') ||
      typeof name !== 'string' ||
      typeof route_path !== 'string' ||
      (navigation_mode !== 'internal' && navigation_mode !== 'external' &&
        navigation_mode !== 'external-new-window' && navigation_mode !== 'iframe')
    )
      throw new Error('平台导航信息格式异常');
    return { key, parent_key, name, icon: typeof icon === 'string' ? icon : '', route_path, navigation_mode };
  });
  const presentation = Array.isArray(row.menu_presentation)
    ? row.menu_presentation.map((item: unknown): PlatformMenuPresentation => {
        if (typeof item !== 'object' || item === null || Array.isArray(item))
          throw new Error('平台菜单展示信息格式异常');
        const { key, route_path, name, icon, sort_order, is_show } = item as Record<string, unknown>;
        if (
          typeof key !== 'string' ||
          (route_path !== null && typeof route_path !== 'string') ||
          (name !== null && typeof name !== 'string') ||
          typeof sort_order !== 'number' || !Number.isInteger(sort_order) ||
          typeof is_show !== 'boolean'
        )
          throw new Error('平台菜单展示信息格式异常');
        return { key, route_path, name, icon: typeof icon === 'string' ? icon : '', sort_order, is_show };
      })
    : [];
  return {
    audience: 'platform',
    account_id: row.account_id,
    account_email: typeof row.account_email === 'string' ? row.account_email : null,
    platform_operator_id: row.platform_operator_id,
    authorization_source: row.authorization_source === 'direct' ? 'direct' : 'legacy',
    permissions: row.permissions,
    navigation: row.navigation,
    navigation_links: links,
    menu_presentation: presentation,
    api_access: access,
  };
}

export interface Tenant {
  id: number;
  code: string;
  display_name: string;
  status: 'provisioning' | 'active' | 'suspended' | 'closed';
  revision: number;
}

export interface Invitation {
  id: number;
  tenant_id: number;
  email: string;
  display_name: string;
  status: 'pending' | 'accepted' | 'revoked' | 'expired';
  delivery_status: 'pending_delivery' | 'sent' | 'failed';
  generation: number;
  expires_at: string;
  accept_token?: string;
}

export interface EntryBinding {
  id: number;
  tenant_id: number;
  tenant_code: string;
  tenant_name: string;
  host: string;
  client_key: 'admin-web' | 'member-api';
  status: 'active' | 'disabled';
}

export interface Operator {
  id: number;
  account_id: number;
  display_name: string;
  email: string;
  status: 'active' | 'suspended' | 'closed';
  security_revision: number;
  role_keys: string[];
}

export interface PlatformRole {
  id: number;
  key: string;
  name: string;
  description: string | null;
  is_builtin: boolean | number;
  status: 'active' | 'archived';
  revision: number;
  permission_count: number;
  permission_keys: string[];
}

export interface Permission {
  id: number;
  key: string;
  name: string;
  description: string | null;
  risk_level: string;
}

export interface TenantOwner {
  member_id: number;
  tenant_id: number;
  display_name: string;
  email: string | null;
  member_status: string;
  role_key: string;
}

export interface AuditEvent {
  id: number;
  event_type: string;
  action: string;
  outcome: string;
  operator_id: number | null;
  target_type: string | null;
  target_id: string | null;
  request_id: string;
  occurred_at: string;
}

export interface InvitationInspection {
  tenant_name: string;
  display_name: string;
  email_hint: string;
  status: string;
  expires_at: string;
  requires_password: boolean;
}

export interface StorageAccount {
  id: number;
  account_key: string;
  driver: 'local' | 'qiniu' | 'aliyun' | 'qcloud';
  name: string;
  credentials: Record<string, string>;
  status: string;
}
export interface StorageSpace {
  id: number;
  space_key: string;
  account_id: number;
  account_key: string;
  driver: string;
  name: string;
  access_type: 'public' | 'private';
  bucket?: string;
  region?: string;
  endpoint?: string;
  access_domain?: string;
  local_path?: string;
  status: string;
}
export interface StorageRoute {
  route_key: string;
  access_type: 'public' | 'private';
  space_id: number;
  space_key: string;
  space_name: string;
  driver: string;
}
export interface StorageSnapshot {
  accounts: StorageAccount[];
  spaces: StorageSpace[];
  routes: StorageRoute[];
  purposes: string[];
}
export interface DiagnosticDownload {
  bytes: ArrayBuffer;
  filename: string;
  sha256: string;
}

export interface OpsBackupProvider {
  key: 'peanut.paired-db-files';
}

export interface OpsBackupTask {
  task_key: string;
  task_type: 'ops.backup.create' | 'ops.restore.verify';
  status: 'queued' | 'running' | 'succeeded' | 'dead' | 'cancelled';
  attempt_count: number;
  max_attempts: number;
  revision: number;
  last_error_code: string | null;
  available_at: string;
  created_at: string;
  updated_at: string;
  completed_at: string | null;
}

export interface OpsLatestVerifiedBackup {
  backup_reference_key: string;
  task_key: string;
  provider_key: 'peanut.paired-db-files';
  manifest_sha256: string;
  source_commit: string;
  source_tree: string;
  source_release_key: string | null;
  consistency_started_at: string;
  consistency_completed_at: string;
  verified_at: string;
  age_seconds: number;
  source_matches_runtime: boolean | null;
}

export interface OpsLatestRestoreVerified {
  backup_reference_key: string;
  target_key: 'isolated-new-target';
  verified_at: string;
  verification_sha256: string;
  table_count: number;
  migration_count: number;
  tenant_count: number;
  account_count: number;
  tenant_member_count: number;
  file_count: number;
}

export interface OpsBackupCenterSnapshot {
  provider: OpsBackupProvider;
  latest_verified: OpsLatestVerifiedBackup | null;
  latest_restore_verified: OpsLatestRestoreVerified | null;
  backup_contract_status?: 'missing' | 'current' | 'unsupported_schema';
  restore_contract_status?: 'missing' | 'current' | 'unsupported_schema';
  new_paired_backup_required?: boolean;
  tasks: OpsBackupTask[];
  source_identity_known: boolean;
  page: number;
  page_size: number;
  total: number;
}

export interface ProviderQualificationItem {
  provider_key: string;
  category: 'payment' | 'notification' | 'oauth' | 'storage';
  scope: { type: 'tenant' | 'instance'; key: string };
  configured: boolean;
  connected: boolean;
  callback_verified: boolean;
  credential_rotated_at: string | null;
  observed_at: string | null;
  expires_at: string | null;
  qualified: boolean;
  status_code: string;
  recent_failure: { code: string; observed_at: string } | null;
  evidence_digest: string;
}

export interface ProviderQualificationSnapshot {
  schema_version: 1;
  generated_at: string;
  providers: ProviderQualificationItem[];
  page: number;
  page_size: number;
  total: number;
}

export interface DeveloperCatalogEvidence {
  status: string;
  code: string;
  reason: string;
  revision?: string | null;
}

export interface DeveloperModuleCatalog {
  key: string;
  name: string;
  description: string;
  version: string | null;
  source: {
    manifest: string;
    manifest_sha256: string;
    backend_root: string;
    frontend_entry: string | null;
    frontend_clients: Array<{
      client_key: string;
      entry: string;
      root: string;
    }>;
  };
  evidence: Record<string, DeveloperCatalogEvidence>;
  dependencies: Array<Record<string, unknown>>;
  dependants: Array<Record<string, unknown>>;
  routes: Array<Record<string, unknown>>;
  generated_api: Array<Record<string, unknown>>;
  permissions: Array<Record<string, unknown>>;
  public_services: Array<Record<string, unknown>>;
  provider: Record<string, unknown>;
  middleware: Array<Record<string, unknown>>;
  lifecycle: Record<string, unknown>;
  events: unknown[];
  tasks: { commands: string[]; public_contracts: string[] };
  migrations: {
    declared_path: string | null;
    files: Array<Record<string, unknown>>;
  };
  documentation: { status: string; files: string[] };
  package_preview: Record<string, unknown> & {
    status: string;
    file_count?: number;
    total_bytes?: number;
    inventory_sha256?: string;
    files?: Array<{ path: string; size: number; sha256: string }>;
  };
}

export interface DeveloperCenterCatalogSnapshot {
  schema_version: 1;
  generated_at: string;
  read_only: true;
  sources: Record<string, string>;
  status: Record<string, DeveloperCatalogEvidence>;
  summary: {
    modules: number;
    discovered: number;
    registered: number;
    routes: number;
    generated_api_operations: number;
  };
  modules: DeveloperModuleCatalog[];
}

export type OpsUpgradeReadinessState =
  | 'configuration_required'
  | 'blocked'
  | 'ready';

export interface OpsUpgradeReadinessCheck {
  key: string;
  status: OpsUpgradeReadinessState;
  code: string;
}

export interface OpsUpgradeReadinessSnapshot {
  schema_version: 1;
  state: OpsUpgradeReadinessState;
  code: string;
  preflight: { state: OpsUpgradeReadinessState; code: string };
  checks: OpsUpgradeReadinessCheck[];
  source: {
    runtime: {
      commit: string | null;
      tree: string | null;
      release_key: string | null;
      repository_clean: boolean | null;
    };
    application: null | {
      application_version: string;
      template_version: string;
      template_source_commit: string;
      template_source_tree: string;
      template_inventory_sha256: string;
      application_manifest_sha256: string;
    };
  };
  target: null | {
    release_key: string;
    commit: string;
    tree: string;
    descriptor_sha256: string;
    scaffold: {
      from_version: string;
      to_version: string;
      source_commit: string;
      source_tree: string;
      inventory_sha256: string;
      manifest_sha256: string;
    };
  };
  migrations: {
    current: {
      applied: number;
      target: number;
      pending: number;
      inventory_sha256: string;
      drift: boolean;
    };
    release: null | {
      from_count: number;
      to_count: number;
      pending_count: number | null;
    };
    blockers: string[];
  };
  modules: {
    status: OpsUpgradeReadinessState;
    installed_count: number;
    compatible_count: number;
    target_count: number;
    lock_sha256: string | null;
    target_kernel_version: string | null;
    blockers: string[];
  };
  scaffold: {
    status: OpsUpgradeReadinessState;
    code: string;
    candidate: string | null;
    automatic: number;
    preserved: number;
    conflicts: number;
    app_owned_count: number;
    conflict_reasons: Record<string, number>;
  };
  backup: {
    latest_verified: OpsLatestVerifiedBackup | null;
    latest_restore_verified: OpsLatestRestoreVerified | null;
  };
  maintenance: null | {
    maintenance_key: string;
    state: string;
    reason_key: string;
    starts_at: string;
    ends_at: string;
    revision: number;
  };
  recovery_pointer: null | {
    provider_key: string;
    backup_reference_key: string;
    manifest_sha256: string;
    restore_target_key: string;
    restore_verification_sha256: string;
    restore_verified_at: string;
  };
}

export type OpsUpgradeStepKey =
  | 'preflight'
  | 'backup'
  | 'restore_verification'
  | 'maintenance'
  | 'deployment'
  | 'smoke'
  | 'recovery_pointer';

export interface OpsUpgradeStep {
  step_key: OpsUpgradeStepKey;
  step_order: number;
  status: 'pending' | 'running' | 'succeeded' | 'failed';
  input_sha256: string;
  output_sha256: string | null;
  last_error_code: string | null;
  started_at: string | null;
  completed_at: string | null;
}

export interface OpsUpgradeTask {
  task_key: string;
  task_type: 'ops.upgrade.execute';
  status: 'queued' | 'running' | 'succeeded' | 'dead' | 'cancelled';
  attempt_count: number;
  max_attempts: number;
  revision: number;
  last_error_code: string | null;
  current_step: OpsUpgradeStepKey | 'completed';
  source: {
    commit: string;
    tree: string;
    release_key: string | null;
    application_manifest_sha256: string;
  };
  target: {
    release_key: string;
    commit: string;
    tree: string;
    descriptor_sha256: string;
  };
  backup_reference_key: string | null;
  restore_evidence_sha256: string | null;
  maintenance_key: string | null;
  recovery_pointer: Record<string, string> | null;
  recovery_pointer_sha256: string | null;
  steps: OpsUpgradeStep[];
  created_at: string;
  updated_at: string;
  completed_at: string | null;
}

export interface OpsUpgradeCenterSnapshot {
  tasks: OpsUpgradeTask[];
}

const platformSession = createPlatformSession(() => window.location.reload());
import.meta.hot?.dispose(platformSession.dispose);

export type { PlatformSessionSnapshot } from '@peanut-admin/client';
export const getPlatformSessionSnapshot = platformSession.current;
export const isPlatformSessionCurrent = platformSession.matches;
const isPlatformIdentityCurrent = platformSession.sameIdentity;
const queueSessionCookieRequest = platformSession.withCookieLock;

type PlatformSessionListener = (authenticated: boolean) => void;
const platformSessionListeners = new Set<PlatformSessionListener>();

/** Persists the bearer token and notifies UI owners only when authentication presence changes. */
function setPlatformSessionToken(
  token: string | null,
  transition = true
): void {
  const wasAuthenticated = hasPlatformSession();
  platformSession.setToken(token, transition);
  const authenticated = hasPlatformSession();
  if (transition || authenticated !== wasAuthenticated) {
    platformSessionListeners.forEach((listener) => listener(authenticated));
  }
}

/** Subscribes to same-tab session transitions emitted by the platform transport. */
export function onPlatformSessionChange(
  listener: PlatformSessionListener
): () => void {
  platformSessionListeners.add(listener);
  return () => platformSessionListeners.delete(listener);
}

// Allow time for upstream discovery and verification on each read-only request.
const OFFICIAL_MODULE_READ_TIMEOUT_MS = 60_000;

const client = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || undefined,
  withCredentials: true,
  timeout: 15_000,
});

type SessionRequestConfig = AxiosRequestConfig & {
  platformRefreshRetried?: boolean;
  platformSkipSessionRecovery?: boolean;
  platformSession?: PlatformSessionSnapshot;
};
const platformRefreshCoordinator = createMemoryRefreshCoordinator();
client.interceptors.request.use((config) => {
  const request = config as SessionRequestConfig;
  const snapshot = request.platformSession || getPlatformSessionSnapshot();
  if (!isPlatformIdentityCurrent(snapshot))
    throw new Error('The platform session has changed.');
  const token = getPlatformSessionSnapshot().token;
  request.platformSession = { ...snapshot, token };
  if (token) {
    config.headers = config.headers || {};
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

const isSessionEndpoint = (url = '') => url.startsWith('/platformapi/v1/session/');

function isPlatformResponseCurrent(
  config: SessionRequestConfig,
  code: number
): boolean {
  const snapshot = config.platformSession;
  if (!snapshot || isPlatformSessionCurrent(snapshot)) return true;
  return code === 20000 && !isSessionEndpoint(config.url) &&
    !config.platformSkipSessionRecovery && !!snapshot.generation && !!snapshot.token &&
    isPlatformIdentityCurrent(snapshot) && !!getPlatformSessionSnapshot().token;
}

const accessChangeReasons = new Set([
  'API_PERMISSION_DENIED',
  'PLATFORM_AUTHORIZATION_CHANGED',
  'PLATFORM_DIRECT_CATALOG_STALE',
  'PLATFORM_DIRECT_API_CATALOG_DRIFT',
  'PLATFORM_ROLE_API_CATALOG_DRIFT',
  'PLATFORM_ROLE_MENU_CATALOG_DRIFT',
]);
const accessDeniedListeners = new Set<() => void>();

export function onPlatformAccessDenied(listener: () => void): () => void {
  accessDeniedListeners.add(listener);
  return () => accessDeniedListeners.delete(listener);
}

function notifyAccessDenied(response: AxiosResponse<Envelope<unknown>>) {
  const config = response.config as SessionRequestConfig;
  const snapshot = config.platformSession;
  // Never retry a write or recursively refresh a denied session/info request.
  if (isSessionEndpoint(config.url) || !snapshot?.token || !isPlatformSessionCurrent(snapshot)) return;
  const reason = (response.data?.data as { error_code?: string } | null)?.error_code;
  if (response.status === 403 || response.data?.code === 40300 ||
      (reason && accessChangeReasons.has(reason))) {
    accessDeniedListeners.forEach((listener) => listener());
  }
}

const handleResponse = async (response: AxiosResponse<Envelope<unknown>>) => {
  const envelope = response.data as Envelope<unknown>;
  const config = response.config as SessionRequestConfig;
  const snapshot = config.platformSession || getPlatformSessionSnapshot();
  const sessionEndpoint = [
    '/platformapi/v1/session/login',
    '/platformapi/v1/session/refresh',
    '/platformapi/v1/session/logout',
  ].includes(config.url || '');
  const recoverableUnauthorized =
    envelope?.code === 40100 &&
    snapshot.token !== null &&
    !config.platformSkipSessionRecovery &&
    !sessionEndpoint;
  const canRefresh =
    recoverableUnauthorized &&
    !config.platformRefreshRetried &&
    typeof navigator !== 'undefined' &&
    !!navigator.locks;
  if (
    !isPlatformIdentityCurrent(snapshot) ||
    (!canRefresh && !isPlatformResponseCurrent(config, envelope?.code))
  )
    throw new Error('The platform session has changed.');
  notifyAccessDenied(response);
  if (canRefresh) {
    config.platformRefreshRetried = true;
    const refreshedToken = await platformRefreshCoordinator.coordinate({
      scope: JSON.stringify([snapshot.generation, snapshot.token]),
      failedToken: snapshot.token,
      getAccessToken: () =>
        isPlatformIdentityCurrent(snapshot)
          ? getPlatformSessionSnapshot().token
          : null,
      refresh: () =>
        queueSessionCookieRequest(
          async () => {
            const activeToken = getPlatformSessionSnapshot().token;
            if (activeToken && activeToken !== snapshot.token)
              return activeToken;
            const result = await client.post<Envelope<Session>>(
              '/platformapi/v1/session/refresh',
              {},
              {
                platformSession: snapshot,
              } as SessionRequestConfig
            );
            if (!isPlatformSessionCurrent(snapshot))
              throw new Error('The platform session has changed.');
            if (result.data.code === 40100) setPlatformSessionToken(null);
            if (result.data.code !== 20000) {
              throw new Error(
                formatRequestError(
                  '平台请求失败',
                  result,
                  localizePlatformError
                )
              );
            }
            setPlatformSessionToken(result.data.data.access_token, false);
            return result.data.data.access_token;
          },
          snapshot,
          true
        ),
    });
    if (!isPlatformIdentityCurrent(snapshot) || !refreshedToken)
      throw new Error('The platform session has changed.');
    config.platformSession = {
      generation: snapshot.generation,
      token: refreshedToken,
    };
    config.headers = config.headers || {};
    config.headers.Authorization = `Bearer ${refreshedToken}`;
    return client.request(config);
  }
  if (recoverableUnauthorized) {
    await queueSessionCookieRequest(async () => {
      if (!isPlatformSessionCurrent(snapshot))
        throw new Error('The platform session has changed.');
      setPlatformSessionToken(null);
      config.platformSession = getPlatformSessionSnapshot();
    }, snapshot);
  }
  return response;
};

client.interceptors.response.use(handleResponse, (error) => {
  const response = axios.isAxiosError(error)
    ? (error.response as AxiosResponse<Envelope<unknown>> | undefined)
    : undefined;
  if (axios.isCancel(error)) return Promise.reject(error);
  if (response?.data && typeof response.data.code === 'number')
    return handleResponse(response);
  if (response?.status === 403) notifyAccessDenied(response);
  if (axios.isAxiosError(error)) {
    let message = '平台请求失败，请稍后重试';
    if (!response) {
      const timedOut =
        error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT';
      message = timedOut
        ? '请求超时，请稍后重试'
        : '网络请求失败，请检查网络连接后重试';
    }
    error.message = formatRequestError(message, response);
  }
  return Promise.reject(error);
});

const moduleOperationErrors = new Map([
  [
    'MODULE_RELEASE_WITHDRAWN',
    '所选模块版本已撤回，请刷新官方目录并选择其他版本。',
  ],
  [
    'MODULE_RELEASE_SELECTION_CHANGED',
    '所选模块版本或归档已变化，请重新预检。',
  ],
  [
    'MODULE_RELEASE_PRERELEASE_OPT_IN_REQUIRED',
    '所选版本是预发行版，请切换到允许预发行版的渠道后重新预检。',
  ],
  ['MODULE_EDITION_UNSUPPORTED', '所选模块版本不支持当前应用形态。'],
  [
    'MODULE_KERNEL_INCOMPATIBLE',
    '所选模块版本与当前应用的 Kernel 版本不兼容。',
  ],
  [
    'MODULE_PACKAGE_DEPENDENCY_MISSING',
    '所选模块版本缺少必需的前置模块，请核对模块依赖。',
  ],
  [
    'MODULE_PACKAGE_DEPENDENCY_INCOMPATIBLE',
    '前置模块的当前版本不满足所选模块版本的要求。',
  ],
  ['MODULE_PACKAGE_DEPENDENCY_CYCLE', '所选模块版本的依赖存在循环，无法继续。'],
]);

const platformLocalizedErrors: Record<string, string> = {
  OWNER_INVITATION_DELIVERY_UNAVAILABLE:
    '尚未配置租户所有者邀请邮件服务，当前不能创建或发送邀请。',
  PLATFORM_AUTHENTICATION_INVALID: '平台登录凭据无效，请重新登录。',
  PLATFORM_REFRESH_CREDENTIAL_INVALID: '平台登录状态已过期，请重新登录。',
  PLATFORM_SESSION_INVALID: '平台会话已失效，请重新登录。',
  TENANT_CODE_CONFLICT: '租户编码已被使用。',
  TENANT_OWNER_INVITATION_PENDING: '该租户已有待接受的所有者邀请。',
  TENANT_ENTRY_TENANT_UNAVAILABLE: '该租户当前不可绑定域名。请确认租户存在且已激活。',
  TENANT_ENTRY_BINDING_CONFLICT: '该域名和客户端已绑定其他租户。',
  TENANT_ENTRY_HOST_INVALID: '请输入有效的域名，不要包含协议、路径或查询参数。',
  TENANT_ENTRY_CLIENT_INVALID: '请选择有效的客户端（管理端网页或会员接口）。',
  TENANT_ENTRY_INPUT_INVALID: '请检查租户、域名、客户端及变更原因是否填写完整且格式正确。',
  TENANT_ENTRY_BINDING_NOT_FOUND: '该域名绑定已不存在，请刷新列表后重试。',
  SOURCE_IDENTITY_UNKNOWN: '当前源码身份未知，此操作需要可验证发行身份。',
  OPS_STATUS_UNAVAILABLE: '该运维区域暂时无法读取，请稍后重试。',
  OPS_PROVIDER_UNAVAILABLE: '所选运维服务当前不可用。',
};

const platformLocalizedMessages: Record<string, string> = {
  'Operations request was rejected.':
    '该操作当前无法执行，请检查本区域的配置与资格说明。',
  'Platform authentication credential is invalid.':
    '平台登录凭据无效，请重新登录。',
  'Platform refresh credential is invalid.':
    '平台登录状态已过期，请重新登录。',
  'Owner invitation delivery is not configured.':
    '尚未配置租户所有者邀请邮件服务，当前不能创建或发送邀请。',
};

function localizePlatformError(
  errorCode: string,
  fallback: string,
  operationErrors?: ReadonlyMap<string, string>
): string {
  return (
    operationErrors?.get(errorCode) ||
    (Object.hasOwn(platformLocalizedErrors, errorCode) ? platformLocalizedErrors[errorCode] : undefined) ||
    (Object.hasOwn(platformLocalizedMessages, fallback) ? platformLocalizedMessages[fallback] : undefined) ||
    fallback
  );
}

async function unwrap<T>(
  request: Promise<AxiosResponse<Envelope<T>>>,
  operationErrors?: ReadonlyMap<string, string>
): Promise<T> {
  const result = await request;
  if (!isPlatformResponseCurrent(result.config as SessionRequestConfig, result.data.code))
    throw new Error('The platform session has changed.');
  if (result.data.code !== 20000) {
    throw new Error(
      formatRequestError(
        '平台接口拒绝请求',
        result,
        (errorCode, fallback) => localizePlatformError(errorCode, fallback, operationErrors)
      )
    );
  }
  return result.data.data;
}

export function hasPlatformSession(): boolean {
  return !!getPlatformSessionSnapshot().token;
}

function requestEndpoint(
  [method, url]: readonly [string, string],
  config: AxiosRequestConfig = {}
) {
  return client.request({ ...config, method, url });
}

type PlatformMenuApiCatalogQuery = GeneratedPlatformOperations['getPlatformMenuApiChoices']['parameters']['query'];
type PlatformMenuApiBinding = GeneratedPlatformSchemas['schemas']['MenuApiBinding'];
type PlatformMenuApiChoices = GeneratedPlatformSchemas['schemas']['MenuApiChoices'];
export type PlatformNavigationMenuWrite = GeneratedPlatformSchemas['schemas']['PlatformNavigationMenuWrite'];
type PlatformMenuApiNode = GeneratedPlatformSchemas['schemas']['PlatformMenuApiNode'];

export const platformMenuApiBindings = {
  tree: async (signal: AbortSignal, includeRoleLinks = false) =>
    unwrap<PlatformMenuApiNode[]>(requestEndpoint(platformPermissionMenusPage.endpoints[0], {
      signal, params: includeRoleLinks ? { include_role_links: '1' } : undefined,
    })),
  saveNavigation: (data: PlatformNavigationMenuWrite, signal: AbortSignal) =>
    unwrap<GeneratedPlatformSchemas['schemas']['PlatformNavigationMenuConfig']>(
      requestEndpoint(platformMenuNavigationUpdate.endpoints[0], { data, signal })
    ),
  detail: async (menuKey: string, signal: AbortSignal) =>
    unwrap<PlatformMenuApiBinding>(requestEndpoint(platformMenuDirectApiBindingRead.endpoints[0], {
      params: { menu_key: menuKey }, signal,
    })),
  replace: (data: GeneratedPlatformSchemas['schemas']['MenuApiBindingWrite'], signal: AbortSignal) =>
    unwrap<PlatformMenuApiBinding>(requestEndpoint(platformMenuDirectApiBindingWrite.endpoints[0], { data, signal })),
  catalog: async (params: PlatformMenuApiCatalogQuery, signal: AbortSignal) =>
    unwrap<PlatformMenuApiChoices>(requestEndpoint(platformMenuDirectApiBindingRead.endpoints[1], {
      params, signal,
    })),
};

export const platformTenantMenus = {
  tree: (signal: AbortSignal, tenantId?: string) =>
    unwrap<PlatformMenuApiNode[]>(requestEndpoint(platformTenantMenusPage.endpoints[0], {
      signal, params: tenantId ? { tenant_id: tenantId } : undefined,
    })),
  saveNavigation: (data: PlatformNavigationMenuWrite, signal: AbortSignal) =>
    unwrap<GeneratedPlatformSchemas['schemas']['PlatformNavigationMenuConfig']>(
      requestEndpoint(platformTenantMenuNavigationUpdate.endpoints[0], { data, signal })
    ),
  detail: (menuKey: string, signal: AbortSignal) =>
    unwrap<PlatformMenuApiBinding>(requestEndpoint(platformTenantMenuBindingRead.endpoints[0], {
      params: { menu_key: menuKey }, signal,
    })),
  replace: (data: GeneratedPlatformSchemas['schemas']['MenuApiBindingWrite'], signal: AbortSignal) =>
    unwrap<PlatformMenuApiBinding>(requestEndpoint(platformTenantMenuBindingWrite.endpoints[0], { data, signal })),
  catalog: (params: PlatformMenuApiCatalogQuery, signal: AbortSignal) =>
    unwrap<PlatformMenuApiChoices>(requestEndpoint(platformTenantMenuBindingRead.endpoints[1], {
      params, signal,
    })),
};

export const api = {
  refreshCache: (signal: AbortSignal) =>
    unwrap<unknown>(requestEndpoint(platformRefreshCache.endpoints[0], { signal })),
  plans: async (page = 1) =>
    readPlanPage(
      await unwrap<unknown>(
        requestEndpoint(platformPlansPage.endpoints[0], { params: { page, page_size: 100 } })
      )
    ),
  planMenus: (planId: number, signal: AbortSignal) =>
    unwrap<PlanMenuEntitlements>(
      requestEndpoint(platformPlansPage.endpoints[0], {
        params: { menu_plan_id: planId }, signal,
      })
    ),
  replacePlanMenus: (data: PlanMenuEntitlementsWrite, signal: AbortSignal) =>
    unwrap<PlanMenuEntitlements>(
      requestEndpoint(platformPlanActions.update.endpoints[0], { data, signal })
    ),
  createPlan: async (data: PlanCreate) =>
    readPlan(await unwrap<unknown>(
      requestEndpoint(platformPlanActions.create.endpoints[0], { data })
    )),
  updatePlan: async (data: PlanUpdate) => readPlan(await unwrap<unknown>(
    requestEndpoint(platformPlanActions.update.endpoints[0], { data })
  )),
  tenantLicenses: async (page: number, signal: AbortSignal) =>
    readTenantLicensePage(await unwrap<unknown>(
      requestEndpoint(platformTenantEntitlementsPage.endpoints[1], { params: { page }, signal })
    )),
  tenantLicense: async (tenantId: number, signal?: AbortSignal) =>
    readTenantLicense(
      await unwrap<unknown>(
        requestEndpoint(platformTenantEntitlementsPage.endpoints[1], {
          params: { tenant_id: tenantId }, signal,
        })
      ), tenantId
    ),
  saveTenantLicense: async (data: LicenseInput) =>
    readTenantLicense(
      await unwrap<unknown>(requestEndpoint(platformTenantLicenseUpdate.endpoints[0], { data })), data.tenant_id
    ),
  permissionMenus: async () =>
    readPermissionPage(
      await unwrap<unknown>(
        requestEndpoint(['GET', '/platformapi/v1/permission-api/menus'])
      ),
      readPermissionMenuBinding
    ),
  replacePermissionMenuBinding: async (data: {
    menu_key: string;
    permission_key: string | null;
    action_key: string | null;
    expected_revision: string;
  }) =>
    readPermissionMenuBinding(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionMenuBindingUpdate.endpoints[0], { data })
      )
    ),
  createPermissionBundle: async (data: {
    key: string;
    name: string;
    audience: PermissionAudience;
  }) =>
    readPermissionBundle(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionBundleCreate.endpoints[0], { data })
      )
    ),
  updatePermissionBundle: async (data: {
    permission_key: string;
    name: string;
    status: 'active' | 'retired';
    expected_revision: string;
  }) =>
    readPermissionBundle(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionBundleUpdate.endpoints[0], { data })
      )
    ),
  permissionBundles: async (audience: PermissionAudience, page: number) =>
    readPermissionPage(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionBundlesPage.endpoints[0], {
          params: { audience, page_no: page, page_size: 100 },
        })
      ),
      readPermissionBundle
    ),
  permissionApis: async (
    audience: PermissionAudience,
    page: number,
    signal?: AbortSignal
  ) =>
    readPermissionPage(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionApisPage.endpoints[0], {
          params: { audience, page_no: page, page_size: 100 },
          signal,
        })
      ),
      readPermissionApi
    ),
  permissionBindings: async (permissionKey: string) =>
    readPermissionBundle(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionApiBindingRead.endpoints[0], {
          params: { permission_key: permissionKey },
        })
      )
    ),
  replacePermissionBindings: async (
    permissionKey: string,
    revision: string,
    apiIds: string[]
  ) =>
    readPermissionBundle(
      await unwrap<unknown>(
        requestEndpoint(platformPermissionApiBindingUpdate.endpoints[0], {
          data: {
            permission_key: permissionKey,
            expected_revision: revision,
            api_ids: apiIds,
          },
        })
      )
    ),
  login(email: string, password: string) {
    return queueSessionCookieRequest(async () => {
      const snapshot = getPlatformSessionSnapshot();
      const session = await unwrap<Session>(
        client.post('/platformapi/v1/session/login', { email, password }, {
          platformSession: snapshot,
        } as SessionRequestConfig)
      );
      if (!isPlatformSessionCurrent(snapshot))
        throw new Error('The platform session has changed.');
      setPlatformSessionToken(session.access_token);
      return session;
    }, getPlatformSessionSnapshot());
  },
  logout() {
    return queueSessionCookieRequest(async () => {
      const snapshot = getPlatformSessionSnapshot();
      let cleared: PlatformSessionSnapshot | null = null;
      try {
        await unwrap(
          client.post('/platformapi/v1/session/logout', {}, {
            platformSession: snapshot,
          } as SessionRequestConfig)
        );
      } finally {
        if (isPlatformSessionCurrent(snapshot)) {
          setPlatformSessionToken(null);
          cleared = getPlatformSessionSnapshot();
        }
      }
      return cleared;
    }, getPlatformSessionSnapshot());
  },
  sessionInfo: async (signal?: AbortSignal) =>
    readSessionInfo(
      await unwrap<unknown>(client.get('/platformapi/v1/session/info', { signal }))
    ),
  tenants: (page = 1, pageSize = 100, signal?: AbortSignal) =>
    unwrap<Page<Tenant>>(
      requestEndpoint(platformTenantsPage.endpoints[0], {
        params: { page, page_size: pageSize }, signal,
      })
    ),
  tenantDetail: (id: number) =>
    unwrap<TenantProfile>(
      requestEndpoint(platformTenantDetail.endpoints[0], { params: { id } })
    ),
  updateTenantProfile: (data: TenantProfileInput, signal: AbortSignal) =>
    unwrap<TenantProfile>(
      requestEndpoint(platformTenantProfileUpdate.endpoints[0], { data, signal }),
      new Map([
        ['REVISION_MISMATCH', '租户资料已被更新，请重新打开详情后再编辑。'],
        ['TENANT_CLOSED', '已关闭的租户无法编辑资料。'],
        ['TENANT_LOCALE_INVALID', '请输入有效的语言代码，例如 zh-CN。'],
        ['TENANT_TIMEZONE_INVALID', '请输入有效的时区，例如 Asia/Shanghai。'],
      ])
    ),
  tenantOwner: (tenantId: number) =>
    unwrap<TenantOwner>(
      requestEndpoint(platformTenantOwnerRead.endpoints[0], {
        params: { tenant_id: tenantId },
      })
    ),
  provision: (payload: Record<string, string | number>) =>
    unwrap<Invitation>(
      requestEndpoint(platformTenantCreate.endpoints[0], { data: payload })
    ),
  transition: (
    action: keyof typeof platformTenantTransitions,
    tenant: Tenant,
    changeReason: string
  ) =>
    unwrap(
      requestEndpoint(platformTenantTransitions[action].endpoints[0], {
        data: {
          tenant_id: tenant.id,
          expected_revision: tenant.revision,
          change_reason: changeReason,
        },
      })
    ),
  invitations: (tenantId: number) =>
    unwrap<Page<Invitation>>(
      requestEndpoint(platformTenantOwnerInvitationsPage.endpoints[1], {
        params: { tenant_id: tenantId, page: 1, page_size: 100 },
      })
    ),
  inviteOwner: (payload: Record<string, string | number>) =>
    unwrap<Invitation>(
      requestEndpoint(platformTenantOwnerInvitationActions.create.endpoints[0], { data: payload })
    ),
  resendInvitation: (invitationId: number) =>
    unwrap<Invitation>(
      requestEndpoint(platformTenantOwnerInvitationActions.resend.endpoints[0], {
        data: { invitation_id: invitationId, expires_in_hours: 72 },
      })
    ),
  revokeInvitation: (invitationId: number) =>
    unwrap(
      requestEndpoint(platformTenantOwnerInvitationActions.revoke.endpoints[0], {
        data: { invitation_id: invitationId },
      })
    ),
  inspectInvitation: (token: string) =>
    unwrap<InvitationInspection>(
      client.get('/adminapi/v1/tenant-owner-invitation-public/inspect', {
        params: { token },
      })
    ),
  acceptInvitation: (token: string, newAccountPassword?: string) =>
    unwrap<Record<string, unknown>>(
      client.post('/adminapi/v1/tenant-owner-invitation-public/accept', {
        token,
        new_account_password: newAccountPassword || '',
      })
    ),
  entryBindings: (tenantId?: number) =>
    unwrap<EntryBinding[]>(
      requestEndpoint(platformTenantEntryBindingsPage.endpoints[1], {
        params: tenantId ? { tenant_id: tenantId } : {},
      })
    ),
  enableEntryBinding: (payload: Record<string, string | number>, tenantStatus?: Tenant['status']) =>
    unwrap<EntryBinding>(
      requestEndpoint(platformTenantEntryBindingActions.enable.endpoints[0], { data: payload }),
      tenantStatus === 'provisioning'
        ? new Map([['TENANT_ENTRY_TENANT_UNAVAILABLE', '该租户尚未激活。请先在租户管理中完成配置并激活，再绑定域名。']])
        : undefined
    ),
  disableEntryBinding: (bindingId: number, changeReason: string) =>
    unwrap(
      requestEndpoint(platformTenantEntryBindingActions.disable.endpoints[0], {
        data: { binding_id: bindingId, change_reason: changeReason },
      })
    ),
  operators: (page = 1, pageSize = 100, signal?: AbortSignal) =>
    unwrap<Page<Operator>>(
      requestEndpoint(platformOperatorsPage.endpoints[0], {
        params: { page, page_size: pageSize },
        signal,
      })
    ),
  createOperator: (payload: Record<string, string>) =>
    unwrap(requestEndpoint(platformOperatorCreate.endpoints[0], { data: payload })),
  updateOperator: (
    operator: Operator,
    displayName: string,
    changeReason: string
  ) =>
    unwrap(
      requestEndpoint(platformOperatorUpdate.endpoints[0], {
        data: {
          operator_id: operator.id,
          expected_revision: operator.security_revision,
          display_name: displayName,
          change_reason: changeReason,
        },
      })
    ),
  transitionOperator: (
    action: keyof typeof platformOperatorTransitions,
    operator: Operator,
    changeReason: string
  ) =>
    unwrap(
      requestEndpoint(platformOperatorTransitions[action].endpoints[0], {
        data: {
          operator_id: operator.id,
          expected_revision: operator.security_revision,
          change_reason: changeReason,
        },
      })
    ),
  replaceOperatorRoles: (
    operator: Operator,
    roleIds: number[],
    changeReason: string
  ) =>
    unwrap(
      requestEndpoint(platformOperatorRolesReplace, {
        data: {
          operator_id: operator.id,
          role_ids: roleIds,
          expected_revision: operator.security_revision,
          change_reason: changeReason,
        },
      })
    ),
  roles: (page = 1, pageSize = 100, signal?: AbortSignal) =>
    unwrap<Page<PlatformRole>>(
      requestEndpoint(platformRolesPage.endpoints[0], {
        params: { page, page_size: pageSize },
        signal,
      })
    ),
  permissions: (page = 1, pageSize = 100) =>
    unwrap<Page<Permission>>(
      requestEndpoint(platformPermissionCatalogRead, {
        params: { page, page_size: pageSize },
      })
    ),
  createRole: (payload: Record<string, string>) =>
    unwrap(requestEndpoint(platformRoleCreate.endpoints[0], { data: payload })),
  updateRole: (
    role: PlatformRole,
    name: string,
    description: string,
    changeReason: string
  ) =>
    unwrap(
      requestEndpoint(platformRoleUpdate.endpoints[0], {
        data: {
          role_id: role.id,
          expected_revision: role.revision,
          name,
          description,
          change_reason: changeReason,
        },
      })
    ),
  archiveRole: (role: PlatformRole, changeReason: string) =>
    unwrap(
      requestEndpoint(platformRoleArchive.endpoints[0], {
        data: {
          role_id: role.id,
          expected_revision: role.revision,
          change_reason: changeReason,
        },
      })
    ),
  previewRoleAuthorization: async (
    candidate: RoleAuthorizationCandidate,
    signal: AbortSignal
  ) =>
    readRoleAuthorizationPreview(
      await unwrap<unknown>(
        requestEndpoint(platformRoleAuthorizationPreview.endpoints[0], {
          data: candidate,
          signal,
          // This preview runs once per explicit action, including on 401.
          platformSkipSessionRecovery: true,
        } as SessionRequestConfig)
      ),
      candidate.operator_id
    ),
  auditRoleAuthorizationCatalog: async (
    candidate: RoleAuthorizationCatalogCandidate,
    signal: AbortSignal
  ) =>
    readRoleAuthorizationCatalogAudit(
      await unwrap<unknown>(
        requestEndpoint(platformRoleAuthorizationCatalogAudit.endpoints[0], {
          data: candidate,
          signal,
          platformSkipSessionRecovery: true,
        } as SessionRequestConfig)
      )
    ),
  roleAuthorizationRows: (
    params: GeneratedPlatformOperations['listPlatformRoleAuthorizationRows']['parameters']['query'], signal: AbortSignal
  ) => unwrap<GeneratedPlatformSchemas['schemas']['PlatformRoleAuthorizationRows']>(
    requestEndpoint(platformRoleAuthorizationPage.endpoints[0], { params, signal })
  ),
  roleNodes: (roleId: string, signal: AbortSignal) =>
    unwrap<PlatformRoleNodeSelection>(requestEndpoint(platformRoleNodesRead.endpoints[0], {
      params: { role_id: roleId }, signal,
    })),
  replaceRoleNodes: (data: PlatformRoleNodeWrite, signal: AbortSignal) =>
    unwrap<GeneratedPlatformSchemas['schemas']['PlatformRoleNodeSaved']>(
      requestEndpoint(platformRoleNodeSave.endpoints[0], { data, signal })
    ),
  tenantRoleNodes: (tenantId: string, roleId: string, signal: AbortSignal) =>
    unwrap<PlatformTenantRoleNodes>(requestEndpoint(platformTenantRoleNodesRead.endpoints[0], {
      params: { tenant_id: tenantId, role_id: roleId }, signal,
    })),
  publicMemberRoleNodes: (signal: AbortSignal) =>
    unwrap<PlatformPublicMemberRoleNodes>(requestEndpoint(platformTenantPublicRoleNodesRead.endpoints[0], { signal })),
  replacePublicMemberRoleNodes: (data: PlatformPublicMemberRoleNodesWrite, signal: AbortSignal) =>
    unwrap<PlatformPublicMemberRoleNodes>(requestEndpoint(platformTenantPublicRoleNodesSave.endpoints[0], { data, signal })),
  replaceRolePermissions: (
    role: PlatformRole,
    permissionKeys: string[],
    changeReason: string
  ) =>
    unwrap(
      requestEndpoint(platformRolePermissionAssign.endpoints[0], {
        data: {
          role_id: role.id,
          permission_keys: permissionKeys,
          expected_revision: role.revision,
          change_reason: changeReason,
        },
      })
    ),
  storageSnapshot: () =>
    unwrap<StorageSnapshot>(requestEndpoint(platformStorageLegacyRead)),
  storageAccounts: () =>
    unwrap<{ accounts: StorageAccount[] }>(
      requestEndpoint(platformStoragePages.accounts.endpoints[0])
    ),
  storageSpaces: () =>
    unwrap<{ spaces: StorageSpace[] }>(
      requestEndpoint(platformStoragePages.spaces.endpoints[0])
    ),
  storageRoutes: () =>
    unwrap<{ routes: StorageRoute[] }>(
      requestEndpoint(platformStoragePages.routes.endpoints[0])
    ),
  createStorageAccount: (payload: Record<string, unknown>) =>
    unwrap(requestEndpoint(platformStorageAccountCreate.endpoints[0], { data: payload })),
  updateStorageAccount: (payload: Record<string, unknown>) =>
    unwrap(
      client.post('/platformapi/v1/file/platform-storage/update-account', payload)
    ),
  createStorageSpace: (payload: Record<string, unknown>) =>
    unwrap(requestEndpoint(platformStorageSpaceCreateActions.fine.endpoints[0], { data: payload })),
  updateStorageSpace: (payload: Record<string, unknown>) =>
    unwrap(
      client.post('/platformapi/v1/file/platform-storage/update-space', payload)
    ),
  setStorageRoute: (payload: Record<string, unknown>) =>
    unwrap(requestEndpoint(platformStorageRouteUpdateActions.fine.endpoints[0], { data: payload })),
  audit: (page = 1, pageSize = 20, filters: Omit<NonNullable<GeneratedPlatformOperations['listPlatformAuditEvents']['parameters']['query']>, 'page' | 'page_size'> = {}) =>
    unwrap<Page<AuditEvent>>(
      requestEndpoint(platformAuditPage.endpoints[0], {
        params: { ...filters, page, page_size: pageSize },
      })
    ),
  backupCenter: (page = 1) =>
    unwrap<OpsBackupCenterSnapshot>(
      requestEndpoint(platformOpsBackupsPage.endpoints[0], {
        params: { page, page_size: 20 },
      })
    ),
  upgradeReadiness: () =>
    unwrap<OpsUpgradeReadinessSnapshot>(
      requestEndpoint(platformOpsUpgradeReadiness.endpoints[0])
    ),
  upgradeCenter: () =>
    unwrap<OpsUpgradeCenterSnapshot>(
      requestEndpoint(platformOpsUpgradeHistory.endpoints[0])
    ),
  submitUpgrade: () =>
    unwrap<OpsUpgradeTask>(
      requestEndpoint(platformOpsUpgradeExecute.endpoints[0], {
          data: {},
          headers: {
            'Idempotency-Key': `platform-upgrade-${Array.from(
              crypto.getRandomValues(new Uint32Array(4)),
              (value) => value.toString(16)
            ).join('-')}`,
          },
      })
    ),
  providerQualifications: (page = 1) =>
    unwrap<ProviderQualificationSnapshot>(
      requestEndpoint(platformOpsProvidersPage.endpoints[0], {
        params: { page, page_size: 20 },
      })
    ),
  developerCatalog: (moduleKey = '', signal?: AbortSignal) =>
    unwrap<DeveloperCenterCatalogSnapshot>(
      requestEndpoint(platformDeveloperPage.endpoints[0], {
        params: moduleKey ? { module_key: moduleKey } : {},
        signal,
      })
    ),
  developerCacheCatalog: (signal?: AbortSignal) =>
    unwrap<GeneratedPlatformSchemas['schemas']['PlatformDeveloperCacheCatalog']>(
      requestEndpoint(platformDeveloperPage.endpoints[0], {
        params: { section: 'cache' },
        signal,
      })
    ),
  officialModuleUpdates: (channel: 'stable' | 'prerelease', signal?: AbortSignal) =>
    unwrap<OfficialUpdateSnapshot>(
      requestEndpoint(platformDeveloperOfficialUpdatesRead.endpoints[0], {
        params: { channel },
        signal,
      })
    ),
  previewOfficialModule: (
    selection: OfficialModuleSelection,
    operation: 'install' | 'update' = 'update',
    signal?: AbortSignal
  ) =>
    unwrap<OfficialUpdatePreview>(
      requestEndpoint(platformDeveloperOfficialActions[operation].endpoints[0], {
        data: { ...selection, dry_run: true },
        timeout: OFFICIAL_MODULE_READ_TIMEOUT_MS,
        signal,
      }),
      moduleOperationErrors
    ),
  applyOfficialModule: (
    selection: OfficialModuleSelection,
    selectionSha: string,
    idempotencyKey: string,
    operation: 'install' | 'update' = 'update'
  ) =>
    unwrap<ModuleOperationTask>(
      requestEndpoint(platformDeveloperOfficialActions[operation].endpoints[0], {
        data: {
          ...selection,
          dry_run: false,
          confirm_selection_sha256: selectionSha,
        },
        headers: { 'Idempotency-Key': idempotencyKey },
      }),
      moduleOperationErrors
    ),
  submitModulePackage: (
    operation: 'install' | 'update',
    form: FormData,
    idempotencyKey: string
  ) =>
    unwrap<ModuleOperationTask>(
      requestEndpoint(platformDeveloperUploadActions[operation].endpoints[0], {
        data: form,
        headers: { 'Idempotency-Key': idempotencyKey },
      }),
      moduleOperationErrors
    ),
  moduleOperationTask: (taskKey: string) =>
    unwrap<ModuleOperationTask>(
      client.request({
        method: platformModuleTaskRead.endpoints[0][0],
        url: platformModuleTaskRead.endpoints[0][1].replace(
          '{task_key}',
          encodeURIComponent(taskKey)
        ),
      })
    ),
  async runtimeModules(
    moduleKey = '',
    page = 1
  ): Promise<Page<RuntimeModuleStatus>> {
    const result = await unwrap<unknown>(
      requestEndpoint(platformDeveloperRuntimeRead.endpoints[0], {
        params: { module_key: moduleKey, page, page_size: 20 },
      })
    );
    if (
      !result ||
      typeof result !== 'object' ||
      !('lists' in result) ||
      !Array.isArray(result.lists) ||
      !('count' in result) ||
      typeof result.count !== 'number'
    ) {
      throw new Error('Invalid Module installation response');
    }
    const lists = result.lists.map((item: unknown): RuntimeModuleStatus => {
      if (
        !item ||
        typeof item !== 'object' ||
        !('module_key' in item) ||
        typeof item.module_key !== 'string' ||
        !('name' in item) ||
        typeof item.name !== 'string' ||
        !('version' in item) ||
        typeof item.version !== 'string' ||
        !('status' in item) ||
        typeof item.status !== 'string' ||
        !('plan_reference_count' in item) ||
        typeof item.plan_reference_count !== 'number' ||
        !('dependencies' in item) ||
        !Array.isArray(item.dependencies) ||
        !('optional_dependencies' in item) ||
        !Array.isArray(item.optional_dependencies) ||
        !('pending_actions' in item) ||
        !Array.isArray(item.pending_actions) ||
        !item.pending_actions.every(
          (value: unknown): value is string => typeof value === 'string'
        )
      ) {
        throw new Error('Invalid Module installation row');
      }
      return {
        module_key: item.module_key,
        name: item.name,
        version: item.version,
        status: item.status,
        plan_reference_count: item.plan_reference_count,
        dependencies: item.dependencies,
        optional_dependencies: item.optional_dependencies,
        pending_actions: item.pending_actions,
      };
    });
    return { lists, count: result.count };
  },
  async downloadDiagnostics(
    windowMinutes: 60 | 360 | 1440 = 60
  ): Promise<DiagnosticDownload> {
    const [method, url] = platformOpsDiagnosticsDownload.endpoints[0];
    const result = await client.request<ArrayBuffer>({
      method,
      url,
      params: { window_minutes: windowMinutes },
      responseType: 'arraybuffer',
    });
    const sha256 = String(result.headers['x-diagnostic-sha256'] || '');
    if (!/^[0-9a-f]{64}$/.test(sha256)) {
      let message = '诊断包生成失败';
      try {
        const envelope = JSON.parse(
          new TextDecoder().decode(result.data)
        ) as Envelope<unknown>;
        message = envelope.msg || message;
      } catch {
        // A response without the checksum header is never accepted as an artifact.
      }
      throw new Error(message);
    }
    if (!window.isSecureContext || !window.crypto?.subtle) {
      throw new Error(
        '当前页面不支持安全下载，请通过 HTTPS 平台入口下载诊断包。'
      );
    }
    const actual = Array.from(
      new Uint8Array(await window.crypto.subtle.digest('SHA-256', result.data)),
      (byte) => byte.toString(16).padStart(2, '0')
    ).join('');
    if (actual !== sha256) throw new Error('诊断包完整性校验失败');
    const disposition = String(result.headers['content-disposition'] || '');
    const candidate =
      disposition.match(/filename="([A-Za-z0-9._-]+)"/)?.[1] || '';
    const filename =
      /^peanut-admin-diagnostics-[0-9]{8}-[0-9]{6}-[0-9a-f]{12}\.json$/.test(
        candidate
      )
        ? candidate
        : `peanut-admin-diagnostics-${sha256.slice(0, 12)}.json`;
    return { bytes: result.data, filename, sha256 };
  },
};

function opsStatus(code: number): number {
  if (code === 20000) return 200;
  if (code === 40100) return 401;
  if (code === 40300) return 403;
  if (code >= 40000 && code < 60000) return Math.floor(code / 100);
  return 500;
}

function opsRequestId(headers: Record<string, unknown>): string {
  const value = headers['x-request-id'];
  return typeof value === 'string' && value.length > 0
    ? value
    : `platform-${Array.from(
        crypto.getRandomValues(new Uint32Array(4)),
        (value) => value.toString(16)
      ).join('-')}`;
}

async function opsRead(
  [method, url]: readonly ['GET', string],
  signal: AbortSignal
): Promise<OpsTransportResult> {
  const result = await client.request<Envelope<unknown>>({ method, url, signal });
  const requestId = opsRequestId(result.headers as Record<string, unknown>);
  if (result.data.code === 20000) {
    return {
      status: 200,
      headers: new Headers({ 'X-Request-Id': requestId }),
      body: { data: result.data.data, meta: { request_id: requestId } },
    };
  }

  const details = result.data.data as { error_code?: string } | null;
  return {
    status: opsStatus(result.data.code),
    headers: new Headers({ 'X-Request-Id': requestId }),
    body: {
      code: details?.error_code || 'OPS_INTERNAL_ERROR',
      request_id: requestId,
    },
  };
}

async function opsSubmitBackup(
  providerKey: string,
  idempotencyKey: string,
  signal: AbortSignal
): Promise<OpsTransportResult> {
  const [method, url] = platformOpsBackupCreate.endpoints[0];
  const result = await client.request<Envelope<unknown>>({
    method,
    url,
    data: { provider_key: providerKey },
    headers: { 'Idempotency-Key': idempotencyKey },
    signal,
  });
  const requestId = opsRequestId(result.headers as Record<string, unknown>);
  if (result.data.code === 20000) {
    return {
      status: result.status,
      headers: new Headers({ 'X-Request-Id': requestId }),
      body: { data: result.data.data, meta: { request_id: requestId } },
    };
  }

  const details = result.data.data as { error_code?: string } | null;
  return {
    status: opsStatus(result.data.code),
    headers: new Headers({ 'X-Request-Id': requestId }),
    body: {
      code: details?.error_code || 'OPS_INTERNAL_ERROR',
      request_id: requestId,
    },
  };
}

async function opsSubmitRestore(
  providerKey: string,
  backupReferenceKey: string,
  targetKey: string,
  idempotencyKey: string,
  signal: AbortSignal
): Promise<OpsTransportResult> {
  const [method, url] = platformOpsRestoreVerify.endpoints[0];
  const result = await client.request<Envelope<unknown>>({
    method,
    url,
    data: {
      provider_key: providerKey,
      backup_reference_key: backupReferenceKey,
      target_key: targetKey,
    },
    headers: { 'Idempotency-Key': idempotencyKey },
    signal,
  });
  const requestId = opsRequestId(result.headers as Record<string, unknown>);
  if (result.data.code === 20000) {
    return {
      status: result.status,
      headers: new Headers({ 'X-Request-Id': requestId }),
      body: { data: result.data.data, meta: { request_id: requestId } },
    };
  }

  const details = result.data.data as { error_code?: string } | null;
  return {
    status: opsStatus(result.data.code),
    headers: new Headers({ 'X-Request-Id': requestId }),
    body: {
      code: details?.error_code || 'OPS_INTERNAL_ERROR',
      request_id: requestId,
    },
  };
}

async function opsScheduleMaintenance(
  input: MaintenanceScheduleInput,
  expectedRevision: number,
  idempotencyKey: string,
  signal: AbortSignal
): Promise<OpsTransportResult> {
  const [method, url] = platformOpsMaintenanceSchedule.endpoints[0];
  const result = await client.request<Envelope<unknown>>({
    method,
    url,
    data: {
      reason_key: input.reasonKey,
      starts_at: input.startsAt,
      ends_at: input.endsAt,
    },
    headers: {
      'If-Match': `"rev-${expectedRevision}"`,
      'Idempotency-Key': idempotencyKey,
    },
    signal,
  });
  return opsMutationResult(result);
}

async function opsCloseMaintenance(
  maintenanceKey: string,
  expectedRevision: number,
  idempotencyKey: string,
  signal: AbortSignal
): Promise<OpsTransportResult> {
  const [method, path] = platformOpsMaintenanceClose.endpoints[0];
  const result = await client.request<Envelope<unknown>>({
    method,
    url: path.replace('{maintenance_key}', encodeURIComponent(maintenanceKey)),
    data: {},
    headers: {
      'If-Match': `"rev-${expectedRevision}"`,
      'Idempotency-Key': idempotencyKey,
    },
    signal,
  });
  return opsMutationResult(result);
}

function opsMutationResult(result: {
  status: number;
  data: Envelope<unknown>;
  headers: Record<string, unknown>;
}): OpsTransportResult {
  const requestId = opsRequestId(result.headers);
  if (result.data.code === 20000) {
    return {
      status: result.status,
      headers: new Headers({ 'X-Request-Id': requestId }),
      body: { data: result.data.data, meta: { request_id: requestId } },
    };
  }

  const details = result.data.data as { error_code?: string } | null;
  return {
    status: opsStatus(result.data.code),
    headers: new Headers({ 'X-Request-Id': requestId }),
    body: {
      code: details?.error_code || 'OPS_INTERNAL_ERROR',
      request_id: requestId,
    },
  };
}

/** Platform Ops transport: maintenance state and its control writes share one Host. */
export function createPlatformOpsTransport(): OpsConsoleTransport {
  return {
    overview: (signal) => opsRead(platformOpsOverviewPage.endpoints[0], signal),
    maintenance: (signal) =>
      opsRead(platformOpsMaintenancePage.endpoints[0], signal),
    submitBackup: (providerKey, idempotencyKey, signal) =>
      opsSubmitBackup(providerKey, idempotencyKey, signal),
    submitRestore: (
      providerKey,
      backupReferenceKey,
      targetKey,
      idempotencyKey,
      signal
    ) =>
      opsSubmitRestore(
        providerKey,
        backupReferenceKey,
        targetKey,
        idempotencyKey,
        signal
      ),
    task: (taskKey, signal) => {
      const [method, path] = platformOpsTaskRead.endpoints[0];
      return opsRead(
        [method, path.replace('{task_key}', encodeURIComponent(taskKey))],
        signal
      );
    },
    scheduleMaintenance: opsScheduleMaintenance,
    closeMaintenance: opsCloseMaintenance,
    logs: (sourceKey, severity, cursor, pageSize, signal) => {
      const query = new URLSearchParams({
        source: sourceKey,
        severity,
        page_size: String(pageSize),
      });
      if (cursor !== null) query.set('cursor', cursor);
      const [method, path] = platformOpsLogs.endpoints[0];
      return opsRead([method, `${path}?${query}`], signal);
    },
  };
}
