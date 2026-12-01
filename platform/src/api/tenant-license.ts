import type { components } from '../../../web/src/generated/openapi';

type PlanSchemas = components['schemas'];
export type Plan = PlanSchemas['TenantPlan'];
export type PlanCreate = PlanSchemas['TenantPlanCreate'];
export type PlanUpdate = PlanSchemas['TenantPlanUpdate'];

export type TenantLicense = PlanSchemas['TenantLicense'];
export type LicenseInput = PlanSchemas['TenantLicenseWrite'];

function record(value: unknown): Record<string, unknown> {
  if (!value || typeof value !== 'object' || Array.isArray(value))
    throw new Error('套餐或许可证响应格式异常');
  return value as Record<string, unknown>;
}
function text(value: unknown): string {
  if (typeof value !== 'string') throw new Error('套餐或许可证字段格式异常');
  return value;
}
function number(value: unknown): number {
  if (typeof value !== 'number' || !Number.isSafeInteger(value))
    throw new Error('套餐或许可证编号格式异常');
  return value;
}
export function readPlan(value: unknown): Plan {
  const row = record(value);
  if (row.status !== 'active' && row.status !== 'inactive')
    throw new Error('套餐状态异常');
  return {
    id: number(row.id),
    code: text(row.code),
    name: text(row.name),
    status: row.status as Plan['status'],
    revision: number(row.revision),
    ...(row.menu_count === undefined ? {} : { menu_count: number(row.menu_count) }),
  };
}
export function readPlanPage(value: unknown): {
  lists: ReturnType<typeof readPlan>[];
  count: number;
} {
  const page = record(value);
  if (!Array.isArray(page.lists)) throw new Error('套餐分页格式异常');
  return { lists: page.lists.map(readPlan), count: number(page.count) };
}

function readLicense(value: unknown, tenantId: number): TenantLicense {
  const row = record(value);
  if (row.tenant_id !== tenantId) throw new Error('许可证所属租户异常');
  if (row.status !== 'active' && row.status !== 'suspended')
    throw new Error('许可证状态异常');
  if (
    row.state !== 'active' &&
    row.state !== 'suspended' &&
    row.state !== 'upcoming' &&
    row.state !== 'expired'
  )
    throw new Error('许可证有效状态异常');
  if (typeof row.effective !== 'boolean') throw new Error('许可证生效字段异常');
  return {
    id: number(row.id),
    tenant_id: number(row.tenant_id),
    plan_id: number(row.plan_id),
    plan_code: text(row.plan_code),
    plan_name: text(row.plan_name),
    status: row.status,
    effective_at: text(row.effective_at),
    expires_at: row.expires_at === null ? null : text(row.expires_at),
    revision: number(row.revision),
    effective: row.effective,
    state: row.state,
  };
}

export function readTenantLicense(value: unknown, tenantId: number) {
  const data = record(value);
  if (data.tenant_id !== tenantId) throw new Error('许可证响应的租户异常');
  if (!Array.isArray(data.licenses) || !Array.isArray(data.menus) || !Array.isArray(data.plan_menu_ids))
    throw new Error('套餐授权明细格式异常');
  return {
    tenant_id: tenantId,
    license: data.license === null ? null : readLicense(data.license, tenantId),
    licenses: data.licenses.map((item) => readLicense(item, tenantId)),
    menus: data.menus.map((item) => {
      const row = record(item);
      return {
        id: number(row.id), key: text(row.key), name: text(row.name),
        parent_key: row.parent_key === null ? null : text(row.parent_key),
      };
    }),
    plan_menu_ids: data.plan_menu_ids.map((item) => {
      const row = record(item);
      if (!Array.isArray(row.menu_ids)) throw new Error('套餐菜单授权格式异常');
      return { plan_id: number(row.plan_id), menu_ids: row.menu_ids.map(number) };
    }),
  };
}

export function readTenantLicensePage(value: unknown) {
  const page = record(value);
  if (!Array.isArray(page.lists)) throw new Error('套餐授权分页格式异常');
  const lists = page.lists.map((item) => {
    const row = record(item);
    const tenant_id = number(row.tenant_id);
    return {
      tenant_id,
      license: row.license === null ? null : readLicense(row.license, tenant_id),
      license_count: number(row.license_count),
      tenant_name: text(row.tenant_name),
      tenant_code: text(row.tenant_code),
      opened_at: row.opened_at === null ? null : text(row.opened_at),
    };
  });
  return { lists, count: number(page.count) };
}
