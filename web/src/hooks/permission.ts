import { RouteLocationNormalized, RouteRecordRaw } from 'vue-router';
import { useAppStore, useUserStore } from '@/store';
import { REDIRECT_ROUTE_NAME } from '@/router/constants';
import { MENU_FRAME_ROUTE, menuWebUrl, serverMenuLinkName } from '@/router/menu-link';
import { validRouteMeta } from '@/router/route-meta';
import { permissionEvaluator } from '@/core/runtime';
import { evaluateRequiredPermissions } from '@peanut-admin/vue';

const nonemptyString = (value: unknown): value is string =>
  typeof value === 'string' && value.trim() !== '';
const stringList = (value: unknown): value is string[] =>
  Array.isArray(value) && value.every(nonemptyString);
const permissionRequirement = (value: unknown): value is string | string[] =>
  nonemptyString(value) || (stringList(value) && value.length > 0);
const moduleKey = (value: unknown): value is string =>
  nonemptyString(value) && /^[a-z][a-z0-9-]*\.[a-z][a-z0-9-]*$/.test(value);
export function hasPermission(
  requiredPermissions: string | string[],
  pagePath: string | undefined,
  grantedPermissions?: string[]
): boolean {
  if (!permissionRequirement(requiredPermissions)) return false;
  const permissions = grantedPermissions ?? useUserStore().permissions;
  if (!stringList(permissions)) return false;
  if (grantedPermissions === undefined) {
    if (!nonemptyString(pagePath)) return false;
    const userStore = useUserStore();
    const bindings = userStore.action_bindings.filter(
      (item) => item.page_path === pagePath
    );
    const required = Array.isArray(requiredPermissions)
      ? requiredPermissions
      : [requiredPermissions];
    return required.some((key) => {
      const matches = bindings.filter((item) => item.action_key === key);
      const nodes = matches.length > 0
        ? matches
        : bindings.filter((item) => item.permission_key === key);
      if (nodes.some((item) => typeof item.granted === 'boolean')
          || (nodes.length > 0 && userStore.authorization_source === 'direct')) {
        return nodes.length === 1 && nodes[0].granted === true;
      }
      const binding = matches[0];
      if (
        matches.some((item) => item.permission_key !== binding.permission_key)
      )
        return false;
      return evaluateRequiredPermissions(
        binding ? binding.permission_key : key,
        permissions,
        permissionEvaluator
      );
    });
  }
  return evaluateRequiredPermissions(
    requiredPermissions,
    permissions,
    permissionEvaluator
  );
}
export function hasMenuAction(
  actionKey: string,
  pagePath: string,
  legacyPermission: string
): boolean {
  const user = useUserStore();
  const matches = user.action_bindings.filter(
    (item) => item.page_path === pagePath && item.action_key === actionKey
  );
  if (
    user.authorization_source === 'direct' ||
    matches.some((item) => typeof item.granted === 'boolean')
  )
    return matches.length === 1 && matches[0].granted === true;
  if (pagePath === '') {
    const permission = matches[0]?.permission_key ?? legacyPermission;
    if (matches.some((item) => item.permission_key !== permission)) return false;
    return hasPermission(permission, undefined, user.permissions);
  }
  return hasPermission(matches.length ? actionKey : legacyPermission, pagePath);
}

const canonicalTenantApiPath = (path: string) =>
  path.replace(/[A-Z]/g, (letter) => letter.toLowerCase());

export function hasDirectTenantApiAccess(
  method: string,
  path: string,
  generation?: number
): boolean {
  const user = useUserStore();
  const normalizedMethod = method.toUpperCase();
  // Match Identity's lowercase route template without changing the request URL.
  const normalizedPath = canonicalTenantApiPath(path);
  return (
    user.authorization_source === 'direct' &&
    (generation === undefined || user.apiAccessGeneration === generation) &&
    Array.isArray(user.api_access) &&
    user.api_access.some(
      (entry) =>
        entry.method.toUpperCase() === normalizedMethod &&
        canonicalTenantApiPath(entry.path) === normalizedPath
    )
  );
}

export function hasApiAccess(
  method: string,
  path: string,
  legacyPermission: string,
  pagePath?: string
): boolean {
  const user = useUserStore();
  if (user.authorization_source === 'direct')
    return hasDirectTenantApiAccess(method, path);
  return pagePath !== undefined
    ? hasPermission(legacyPermission, pagePath)
    : hasPermission(legacyPermission, undefined, user.permissions);
}

export function canClearSystemCache(): boolean {
  const key = 'core.system.cache.clear';
  return useUserStore().authorization_source === 'direct'
    ? hasApiAccess('POST', '/adminapi/v1/system/system/clear-cache', key)
    : hasMenuAction(key, '', key);
}

function matchingRoutes(
  routes: RouteRecordRaw[],
  routeName: string,
  tenantModuleKey?: string
): RouteRecordRaw[] {
  const pending = [...routes];
  const matches: RouteRecordRaw[] = [];
  while (pending.length) {
    const route = pending.shift();
    if (
      route &&
      String(route.name || '') === routeName &&
      (tenantModuleKey === undefined ||
        route.meta?.tenantModuleKey === tenantModuleKey)
    )
      matches.push(route);
    if (route?.children?.length) pending.push(...route.children);
  }
  return matches;
}
export default function usePermission() {
  const userStore = useUserStore();
  const appStore = useAppStore();
  const authorizedMenuFrame = (key: unknown): RouteRecordRaw | undefined => {
    if (!appStore.menuFromServer || !nonemptyString(key)) return undefined;
    return matchingRoutes(appStore.appAsyncMenus, serverMenuLinkName(key)).find(
      (menu) => {
        const required = menu.meta?.requiredPermissions;
        return menu.meta?.menuTarget?.kind === 'iframe' && (
          required === undefined || hasPermission(required, menu.path, userStore.permissions)
        );
      }
    );
  };
  const accessRouter = (
    route: RouteLocationNormalized | RouteRecordRaw
  ): boolean => {
    // A malformed runtime route must never default to an unprotected page.
    if (!validRouteMeta(route as RouteRecordRaw)) return false;
    if (route.name === MENU_FRAME_ROUTE && 'params' in route) {
      return Boolean(authorizedMenuFrame(route.params.menuKey));
    }
    const required = route.meta?.requiredPermissions;
    const tenant = route.meta?.tenantModuleKey;
    if (
      tenant !== undefined &&
      (!moduleKey(tenant) || route.meta?.requiresAuth !== true)
    )
      return false;
    if (!route.meta?.requiresAuth) return true;
    const routeName = String(route.name || '');
    if (appStore.menuFromServer && userStore.authorization_source === 'direct') {
      const actions = route.meta.requiredMenuActions;
      if (actions !== undefined) {
        const activeMenu = route.meta.activeMenu;
        return activeMenu !== undefined && tenant !== undefined &&
          matchingRoutes(appStore.appAsyncMenus, activeMenu, tenant).some(
            (menu) => actions.every((key) => hasMenuAction(key, menu.path, key))
          );
      }
      const selected = matchingRoutes(appStore.appAsyncMenus, routeName, tenant);
      if (selected.length > 0) return true;
      if (routeName === 'DevToolsCode') {
        return hasApiAccess(
          'GET',
          '/adminapi/v1/generator/generator/lists',
          'core.generator.read',
          route.path
        );
      }
      if (routeName === 'TenantMenuCatalog') return false;
    }
    if (tenant !== undefined && !permissionRequirement(required)) return false;
    // Menu admission and the route's own permission are cumulative, never substitutes.
    if (
      required !== undefined &&
      !hasPermission(required, route.path, userStore.permissions)
    )
      return false;
    if (appStore.menuFromServer) {
      if (
        routeName === REDIRECT_ROUTE_NAME ||
        routeName === 'redirectWrapper' ||
        routeName === 'Setting'
      )
        return true;
      const active = route.meta.activeMenu;
      const authorizedName =
        route.meta.hideInMenu && active !== undefined ? active : routeName;
      if (!nonemptyString(authorizedName)) return false;
      return matchingRoutes(
        appStore.appAsyncMenus,
        authorizedName,
        moduleKey(tenant) ? tenant : undefined
      ).some((menu) => {
        const gate = menu.meta?.requiredPermissions;
        return (
          gate === undefined ||
          hasPermission(gate, route.path, userStore.permissions)
        );
      });
    }
    const { roles } = route.meta;
    return (
      roles === undefined ||
      (stringList(roles) &&
        (roles.includes('*') || roles.includes(userStore.role)))
    );
  };
  return {
    accessRouter,
    authorizedMenuFrame,
    findFirstPermissionRoute(routers: RouteRecordRaw[], role = 'admin') {
      const pending = [...routers];
      while (pending.length) {
        const route = pending.shift();
        if (route) {
          if (route.children?.length) pending.unshift(...route.children);
          else {
            const roles = route.meta?.roles;
            const roleAllowed =
              roles === undefined ||
              (stringList(roles) &&
                (roles.includes('*') || roles.includes(role)));
            if (
              roleAllowed && !route.meta?.menuTarget && !menuWebUrl(route.path) &&
              accessRouter(route) && route.name
            ) return { name: route.name };
          }
        }
      }
      return null;
    },
    hasPermission,
  };
}
