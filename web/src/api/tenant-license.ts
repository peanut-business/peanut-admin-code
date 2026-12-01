import axios from 'axios';
import type { components } from '@/generated/openapi';

export type TenantLicenseState =
  components['schemas']['TenantAdminLicenseData'];
export async function getTenantLicense(
  signal?: AbortSignal
): Promise<TenantLicenseState> {
  const { data } = await axios.get<TenantLicenseState>(
    '/adminapi/v1/auth/tenant-license/detail',
    { signal }
  );
  return data;
}
