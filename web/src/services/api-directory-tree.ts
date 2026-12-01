import { rowsToTree } from './tree-data';

export type ApiScope = 'tenant' | 'platform';

interface ApiDirectoryEntry {
  id: string;
  method: string;
  path: string;
  module_key?: string;
  controller?: string | null;
  action?: string | null;
  summary?: string | null;
  description?: string | null;
}

interface ApiTreeItem<T> {
  key: string;
  parentKey: string | null;
  label: string;
  api?: T;
}

export const apiScopeLabels: Record<ApiScope, string> = {
  tenant: '租户',
  platform: '平台',
};

export function matchesApiDirectoryEntry(api: ApiDirectoryEntry, keyword: string): boolean {
  return [api.method, api.path, api.module_key, api.controller, api.action, api.summary, api.description, api.id]
    .some((value) => value?.toLowerCase().includes(keyword));
}

export function apiDirectoryTree<T extends ApiDirectoryEntry>(
  entries: readonly T[],
  scopeOf: (entry: T) => ApiScope,
) {
  const rows = new Map<string, ApiTreeItem<T>>();
  entries.forEach((api) => {
    const scope = scopeOf(api);
    const scopeKey = `scope:${scope}`;
    const moduleKey = `module:${scope}:${api.module_key ?? ''}`;
    const apiKey = `api:${scope}:${api.id}`;
    rows.set(scopeKey, { key: scopeKey, parentKey: null, label: apiScopeLabels[scope] });
    rows.set(moduleKey, { key: moduleKey, parentKey: scopeKey, label: api.module_key || '未分类' });
    const { controller } = api;
    const controllerKey = `controller:${moduleKey}:${controller ?? ''}`;
    rows.set(controllerKey, {
      key: controllerKey,
      parentKey: moduleKey,
      label: controller?.split('\\').pop() || '未登记控制器',
    });
    rows.set(apiKey, { key: apiKey, parentKey: controllerKey, label: api.path || api.id, api });
  });
  return rowsToTree([...rows.values()]);
}
