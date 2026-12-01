import type {
  ShellLayout,
  ShellNavigationMode,
  ShellThemeInput,
} from '@peanut-admin/ui-vue';
import type { ThemeColorPresetName } from '../assets/style/admin-palette';

export { themeColorPresets, themeTones } from '../assets/style/admin-palette';
export type {
  ThemeColorPresetName,
  ThemeTone,
} from '../assets/style/admin-palette';


/** Presentation only; menus, action bindings and identity remain host-owned. */
export interface ShellPresentation {
  preset: 'admin' | 'workspace';
  layout: ShellLayout;
  navigationMode: ShellNavigationMode;
  theme: ShellThemeInput;
  colorPreset?: ThemeColorPresetName;
  brand?: { name?: string; logo?: string };
  breadcrumb: boolean;
}

export const shellPresets = {
  admin: {
    preset: 'admin',
    layout: 'admin',
    navigationMode: 'tree',
    theme: {},
    breadcrumb: true,
  },
  workspace: {
    preset: 'workspace',
    layout: 'workspace',
    navigationMode: 'grouped',
    theme: { density: 'compact', colors: { primary: '#5367d8' } },
    breadcrumb: true,
  },
} satisfies Record<string, ShellPresentation>;

/** Exact application-approved choices; a single value is fixed and has no selector. */
export interface ShellUserOptions {
  colorPresets?: readonly ThemeColorPresetName[];
  presets: readonly ('admin' | 'workspace')[];
  layouts: readonly ShellLayout[];
  navigationModes: readonly ShellNavigationMode[];
  densities: readonly ('comfortable' | 'compact' | 'spacious')[];
  modes: readonly ('light' | 'dark')[];
}

export const defaultShellUserOptions = {
  colorPresets: ['enterprise', 'technology', 'operations'],
  presets: ['admin', 'workspace'],
  layouts: ['admin', 'workspace'],
  navigationModes: ['tree', 'grouped', 'top'],
  densities: ['comfortable', 'compact', 'spacious'],
  modes: ['light', 'dark'],
} satisfies ShellUserOptions;
