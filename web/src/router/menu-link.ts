import type { Router, RouteRecordRaw } from 'vue-router';
import { openWindow } from '@/utils';
import { NOT_FOUND } from './constants';

export type MenuNavigationMode =
  | 'route'
  | 'internal'
  | 'external'
  | 'external-new-window'
  | 'iframe';

export type MenuTarget =
  | { kind: 'internal' | 'iframe'; url: string }
  | { kind: 'external'; url: string; target: '_self' | '_blank' };

export const MENU_FRAME_ROUTE = 'PeanutMenuFrame';

export function serverMenuLinkName(key: string): string {
  return `menu-link-${key}`;
}

export function menuFramePath(key: string): string {
  return `/menu-frame/${encodeURIComponent(key)}`;
}

export function menuWebUrl(value: string): URL | null {
  if (!/^https?:\/\/[^/\s\\]/i.test(value) || /[\s\\]/.test(value)) return null;
  try {
    const url = new URL(value);
    return url.username || url.password ? null : url;
  } catch {
    return null;
  }
}

function hasControlCharacter(value: string): boolean {
  return [...value].some((character) => {
    const code = character.charCodeAt(0);
    return code < 0x20 || code === 0x7f;
  });
}

export function menuTarget(
  mode: MenuNavigationMode,
  value: string
): MenuTarget | null {
  const sameSite =
    /^\/(?!\/)/.test(value) && !/[\s\\]/.test(value) && !hasControlCharacter(value);
  if (mode === 'internal') {
    return sameSite ? { kind: 'internal', url: value } : null;
  }
  if (mode === 'iframe' && sameSite) {
    return { kind: 'iframe', url: value };
  }
  const url = menuWebUrl(value);
  if (!url) return null;
  if (mode === 'iframe' && url.protocol === 'https:') {
    return { kind: 'iframe', url: url.href };
  }
  if (mode === 'external' || mode === 'external-new-window') {
    return {
      kind: 'external',
      url: url.href,
      target: mode === 'external' ? '_self' : '_blank',
    };
  }
  return null;
}

export function openMenuItem(router: Router, item: RouteRecordRaw) {
  const destination = item.meta?.menuTarget;
  if (destination?.kind === 'internal') {
    const resolved = router.resolve(destination.url);
    return router.push(
      resolved.name && resolved.name !== NOT_FOUND.name
        ? resolved.fullPath
        : NOT_FOUND
    );
  }
  if (destination?.kind === 'iframe') return router.push(item.path);

  const url =
    destination?.kind === 'external'
      ? destination.url
      : menuWebUrl(item.path)?.href;
  if (url) {
    let target: '_self' | '_blank' = '_blank';
    if (destination?.kind === 'external') {
      target = destination.target;
    } else if (item.meta?.target === '_self') {
      target = '_self';
    }
    openWindow(url, {
      target,
      noopener: true,
      noreferrer: true,
    });
    return undefined;
  }
  return router.push({ name: item.name });
}
