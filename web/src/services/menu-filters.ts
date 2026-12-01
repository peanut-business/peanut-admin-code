import { menuSourceKind } from './menu-source';

export const menuTypeLabels = {
  group: '分组',
  page: '页面',
  action: '按钮',
  operation: '操作',
  link: '链接',
};

export interface MenuFilterCriteria {
  source: string;
  moduleKey: string;
  type: string;
  keyword: string;
}

interface MenuFilterNode<T> {
  menu_key: string;
  name: string;
  children?: T[];
}

export interface MenuFilterMetadata {
  source?: string;
  moduleKey?: string;
  type: keyof typeof menuTypeLabels;
}

export function emptyMenuFilterCriteria(): MenuFilterCriteria {
  return { source: '', moduleKey: '', type: '', keyword: '' };
}

export function menuFilterModuleKeys<T extends MenuFilterNode<T>>(
  nodes: T[],
  describe: (node: T) => MenuFilterMetadata
) {
  const keys = new Set<string>();
  const visit = (rows: T[]) => {
    rows.forEach((row) => {
      const { moduleKey } = describe(row);
      if (moduleKey) keys.add(moduleKey);
      if (row.children) visit(row.children);
    });
  };
  visit(nodes);
  return [...keys].sort();
}

export function filterMenus<T extends MenuFilterNode<T>>(
  nodes: T[],
  describe: (node: T) => MenuFilterMetadata,
  { source, moduleKey, type, keyword }: MenuFilterCriteria
) {
  const query = keyword.trim().toLowerCase();
  const contextKeys = new Set<string>();
  if (!source && !moduleKey && !type && !query) {
    return { rows: nodes, contextKeys, filtered: false, count: 0 };
  }

  let count = 0;
  const filter = (rows: T[]): T[] =>
    rows.flatMap((row) => {
      const meta = describe(row);
      const matches =
        (!source ||
          (meta.source &&
            menuSourceKind(meta.source, meta.moduleKey ?? '') === source)) &&
        (!moduleKey || meta.moduleKey === moduleKey) &&
        (!type || meta.type === type) &&
        (!query ||
          row.name.toLowerCase().includes(query) ||
          row.menu_key.toLowerCase().includes(query));
      const children = filter(row.children ?? []);
      if (!matches && !children.length) return [];
      if (matches) count += 1;
      else contextKeys.add(row.menu_key);
      return [{ ...row, children }];
    });
  const rows = filter(nodes);
  return { rows, contextKeys, filtered: true, count };
}
