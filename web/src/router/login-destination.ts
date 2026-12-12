import type { Router } from 'vue-router';
import { DEFAULT_ROUTE_NAME, REDIRECT_ROUTE_NAME } from './constants';

// Both login entry and login completion consume the full path saved by the guard.
// eslint-disable-next-line import/prefer-default-export
export function loginDestination(
  router: Router,
  redirect: unknown,
  previousPath?: string
) {
  const destination = (path: unknown) => {
    if (
      typeof path !== 'string' ||
      !path.startsWith('/') ||
      path.startsWith('//') ||
      path.includes('\\')
    ) {
      return null;
    }
    const route = router.resolve(path);
    if (
      route.meta.requiresAuth &&
      route.name !== REDIRECT_ROUTE_NAME &&
      route.name !== 'redirectWrapper'
    ) {
      return {
        path: route.path,
        query: route.query,
        hash: route.hash,
        replace: true,
      };
    }
    return null;
  };
  return (
    destination(redirect) ??
    destination(previousPath) ?? { name: DEFAULT_ROUTE_NAME, replace: true }
  );
}
