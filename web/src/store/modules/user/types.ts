import type { components } from '@/generated/openapi';
import type { ServerMenuRecord } from '../app/types';

export type RoleType = '' | '*' | 'admin' | 'user';
export type ActionPermissionBinding =
  components['schemas']['AdminInfo']['action_bindings'][number];
export type ApiAccessEntry =
  NonNullable<components['schemas']['AdminInfo']['api_access']>[number];
export interface UserState {
  id?: number;
  root?: number;
  profileSessionGeneration?: number;
  username?: components['schemas']['AdminInfo']['username'];
  name?: string;
  avatar?: string;
  job?: string;
  organization?: string;
  location?: string;
  email?: string;
  introduction?: string;
  personalWebsite?: string;
  jobName?: string;
  organizationName?: string;
  locationName?: string;
  phone?: string;
  registrationDate?: string;
  accountId?: components['schemas']['AdminInfo']['accountId'];
  tenantId?: components['schemas']['AdminInfo']['tenantId'];
  authorization_source?: components['schemas']['AdminInfo']['authorization_source'];
  certification?: number;
  role: RoleType;
  permissions: string[];
  action_bindings: ActionPermissionBinding[];
  api_access?: ApiAccessEntry[];
  apiAccessGeneration?: number;
  menu: ServerMenuRecord[];
  canSwitchTenant?: boolean;
  tenantName: string;
  demoMode: boolean;
}
