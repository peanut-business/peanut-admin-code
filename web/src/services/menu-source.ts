export const menuSourceLabels = {
  system: '系统内置',
  module: '模块贡献',
  custom: '实例自建',
};

export function menuSourceKind(
  source: string,
  moduleKey: string
): keyof typeof menuSourceLabels {
  if (source === 'custom') return 'custom';
  if (
    source === 'system' ||
    ['core', 'platform', 'peanut.admin'].includes(moduleKey)
  ) {
    return 'system';
  }
  return 'module';
}

export default function menuSourceLabel(
  source: string,
  moduleKey: string
): string {
  return menuSourceLabels[menuSourceKind(source, moduleKey)];
}
