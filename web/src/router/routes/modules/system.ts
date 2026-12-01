import type { RouteRecordRaw } from 'vue-router';
import { DEFAULT_LAYOUT } from '../base';
import { AppRouteRecordRaw } from '../types';

export const tenantMenuCatalogRoute = {
  path: '/app/menus',
  name: 'TenantMenuCatalog',
  component: () => import('@/views/system/menu/index.vue'),
  props: { readOnly: true },
  meta: {
    locale: 'menu.system.menu',
    requiresAuth: true,
    requiredPermissions: ['core.menu.read'],
    hideInMenu: true,
    activeMenu: 'tenant.roles.list',
  },
} satisfies RouteRecordRaw;

const SYSTEM: AppRouteRecordRaw = {
  path: '/system',
  name: 'system',
  component: DEFAULT_LAYOUT,
  meta: {
    locale: 'menu.system',
    requiresAuth: true,
    icon: 'icon-settings',
    order: 1,
  },
  children: [
    {
      path: 'menu',
      name: 'SystemMenu',
      component: () => import('@/views/system/menu/index.vue'),
      props: { readOnly: import.meta.env.VITE_DEPLOYMENT_MODE === 'multi-tenant' },
      meta: {
        locale: 'menu.system.menu',
        requiresAuth: true,
        requiredPermissions: ['core.menu.read'],
      },
    },
    tenantMenuCatalogRoute,
    {
      path: '/app/roles',
      name: 'tenant.roles.list',
      component: () => import('@/views/system/role/index.vue'),
      meta: {
        locale: 'menu.system.role',
        fullPathKey: false,
        requiresAuth: true,
        requiredPermissions: 'core.role.read',
      },
    },
    {
      path: '/app/members',
      name: 'tenant.members.list',
      component: () => import('@/views/system/admin/index.vue'),
      meta: {
        locale: 'menu.system.admin',
        fullPathKey: false,
        requiresAuth: true,
        requiredPermissions: 'core.member.read',
      },
    },
    {
      path: '/app/departments',
      name: 'tenant.departments.list',
      component: () => import('@/views/system/dept/index.vue'),
      meta: {
        locale: 'menu.system.dept',
        fullPathKey: false,
        requiresAuth: true,
        requiredPermissions: 'core.department.read',
      },
    },
    {
      path: 'jobs',
      name: 'SystemJobs',
      component: () => import('@/views/system/jobs/index.vue'),
      meta: {
        locale: 'menu.system.jobs',
        fullPathKey: false,
        requiresAuth: true,
        requiredPermissions: ['core.job.read'],
      },
    },
    {
      path: 'dict',
      name: 'SystemDict',
      component: () => import('@/views/system/dict/index.vue'),
      meta: {
        locale: 'menu.system.dict',
        requiresAuth: true,
        tenantModuleKey: 'peanut.reference-codes',
        requiredPermissions: ['peanut.reference-codes.read'],
      },
    },
    {
      path: 'log',
      name: 'SystemLog',
      component: () => import('@/views/system/log/index.vue'),
      meta: {
        locale: 'menu.system.log',
        requiresAuth: true,
        requiredPermissions: ['core.audit.read'],
      },
    },
    {
      path: 'maintenance',
      name: 'SystemMaintenance',
      component: () => import('@/views/system/maintenance/index.vue'),
      meta: {
        locale: 'menu.system.maintenance',
        requiresAuth: true,
        requiredPermissions: ['core.system.read'],
        instanceTool: true,
      },
    },
  ],
};

export default SYSTEM;
