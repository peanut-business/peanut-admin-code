export interface TreeItem {
  key: string;
  parentKey: string | null;
}

export type TreeNode<T> = T & { children?: TreeNode<T>[] };

/** Converts ordered parent-key rows into a tree without mutating the API data. */
export function rowsToTree<T extends TreeItem>(rows: readonly T[]): TreeNode<T>[] {
  const nodes = new Map(rows.map((row) => [row.key, { ...row } as TreeNode<T>]));
  const roots: TreeNode<T>[] = [];
  nodes.forEach((node) => {
    const parent = node.parentKey === null ? undefined : nodes.get(node.parentKey);
    if (parent) (parent.children ??= []).push(node);
    else roots.push(node);
  });
  return roots;
}
