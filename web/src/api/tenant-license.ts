import axios, { type AxiosRequestConfig } from 'axios';
import type { components } from '@/generated/openapi';
import { useUserStore } from '@/store';
import { getSessionSnapshot } from '@/utils/auth';
import type { TenantSessionSnapshot } from './tenant-session-refresh';

export type TenantLicenseState =
  components['schemas']['TenantAdminLicenseData'];
export async function getTenantLicense(
  signal?: AbortSignal
): Promise<TenantLicenseState | undefined> {
  if (!useUserStore().canReadTenantLicense()) return undefined;
  const config: AxiosRequestConfig & { tenantSession: TenantSessionSnapshot } = {
    signal,
    tenantSession: getSessionSnapshot(),
  };
  const { data } = await axios.get<TenantLicenseState>(
    '/adminapi/v1/auth/tenant-license/detail',
    config
  );
  return data;
}
