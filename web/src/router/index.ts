import { createRouter, createWebHistory } from 'vue-router';
import NProgress from 'nprogress'; // progress bar
import 'nprogress/nprogress.css';

import { appRoutes } from './routes';
import { DEFAULT_LAYOUT, REDIRECT_MAIN, NOT_FOUND_ROUTE } from './routes/base';
import { MENU_FRAME_ROUTE } from './menu-link';
import { DEFAULT_ROUTE_NAME } from './constants';
import createRouteGuard from './guard';

NProgress.configure({ showSpinner: false }); // NProgress Configuration

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      redirect: { name: DEFAULT_ROUTE_NAME },
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/login/index.vue'),
      meta: {
        requiresAuth: false,
      },
    },
    {
      path: '/install',
      name: 'install',
      component: () => import('@/views/install/index.vue'),
      meta: {
        requiresAuth: false,
        hideInMenu: true,
        ignoreCache: true,
      },
    },
    ...appRoutes,
    {
      path: '/menu-frame',
      component: DEFAULT_LAYOUT,
      children: [
        {
          path: ':menuKey',
          name: MENU_FRAME_ROUTE,
          component: () => import('@/components/menu/MenuFrame.vue'),
          meta: { requiresAuth: true, hideInMenu: true, ignoreCache: true },
        },
      ],
    },
    REDIRECT_MAIN,
    NOT_FOUND_ROUTE,
  ],
  scrollBehavior() {
    return { top: 0 };
  },
});

createRouteGuard(router);

export default router;
