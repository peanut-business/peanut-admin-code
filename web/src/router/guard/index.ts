import { loadRouteLocation, type Router } from 'vue-router';
import { useBrandStore } from '@/store';
import { isLogin } from '@/utils/auth';
import { setRouteEmitter } from '@/utils/route-listener';
import { DEFAULT_ROUTE_NAME } from '../constants';
import setupInstallationGuard from './install';
import setupUserLoginInfoGuard from './userLoginInfo';
import setupPermissionGuard from './permission';

function setupPageGuard(router: Router) {
  router.beforeEach(async (to) => {
    if (!router.currentRoute.value.matched.length) {
      // Warm public brand config in parallel with installation status check.
      void useBrandStore().load();
      // Warm only the default shell and workplace while the guards run.
      // Vue Router still controls admission, mounting and any retry on failure.
      if (to.name === DEFAULT_ROUTE_NAME && isLogin()) {
        loadRouteLocation(to).catch((error) => window.reportError(error));
      }
    }
    setRouteEmitter(to);
  });
}

export default function createRouteGuard(router: Router) {
  setupPageGuard(router);
  setupInstallationGuard(router);
  setupUserLoginInfoGuard(router);
  setupPermissionGuard(router);
}
