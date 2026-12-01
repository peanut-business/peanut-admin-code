import localeLogin from '@/views/login/locale/en-US';
import localeInstallation from '@/views/install/locale/en-US';

import localeWorkplace from '@/views/dashboard/workplace/locale/en-US';
import localeUserSetting from '@/views/user/setting/locale/en-US';

import localeSystemMenu from '@/views/system/menu/locale/en-US';
import localeSystemRole from '@/views/system/role/locale/en-US';
import localeSystemAdmin from '@/views/system/admin/locale/en-US';
import localeSystemDept from '@/views/system/dept/locale/en-US';
import localeSystemJobs from '@/views/system/jobs/locale/en-US';
import localeSystemDict from '@/views/system/dict/locale/en-US';
import localeSystemMaintenance from '@/views/system/maintenance/locale/en-US';
import localeSystemLog from '@/views/system/log/locale/en-US';
import localeSystemConfig from '@/views/system/config/locale/en-US';
import localeAppHotSearch from '@/views/app-setting/hot-search/locale/en-US';
import localeAppReadiness from '@/views/app-setting/readiness/locale/en-US';
import localeSettings from './en-US/settings';

export default {
  'menu.frame.title': 'Embedded page',
  'menu.frame.unavailable': 'This embedded page is unavailable',
  'page.save': 'Save',
  'page.reset': 'Reset',
  'page.tableActions': 'Table actions',
  'page.breadcrumb': 'Breadcrumb',
  'page.home': 'Home',
  'appUserSettings.profile': 'Default user profile',
  'appUserSettings.login': 'Sign-in settings',
  'appUserSettings.saveProfile': 'Save user settings',
  'appUserSettings.saveLogin': 'Save sign-in settings',
  'systemDept.results.hint':
    'Expand one level at a time, up to 20 entries per batch',
  'appUserSettings.description':
    'Manage default user details and the application’s sign-in options and rules.',
  'decoration.mobile.description':
    'Edit the layout and components of mobile pages and preview your changes.',
  'decoration.pc.description':
    'Configure the desktop home page banner and preview its content and appearance.',
  'decoration.tabbar.description':
    'Configure the items, visibility, and appearance of the mobile bottom navigation.',
  'codeGenerator.description':
    'Configure code templates for database tables and generate source files for download.',
  'page.listError': 'Could not load results',
  'page.retry': 'Retry',
  'page.notFound.title': '404 · Page not found',
  'page.notFound.description': 'Check the address or return to the dashboard.',
  'page.notFound.back': 'Return to dashboard',
  'page.pagination': 'Pagination',
  'menu.dashboard': 'Dashboard',
  'menu.user': 'User Center',
  'menu.appSetting.website': 'Website Settings',
  'menu.appSetting.user': 'User Settings',
  'menu.decoration': 'Decoration',
  'menu.decoration.mobile': 'Mobile Decoration',
  'menu.decoration.tabbar': 'Tabbar Decoration',
  'menu.decoration.pc': 'PC Decoration',
  'menu.devTools': 'Local Instance Tools',
  'menu.devTools.code': 'Code Generator',
  'menu.devTools.modules': 'Module Governance',
  'navbar.action.locale': 'Switch to English',
  'navbar.copyAccount': 'Copy account',
  'navbar.copyAccountFailed': 'Could not copy the account. Please copy it manually.',
  'navbar.currentTenant': 'Current tenant',
  'navbar.userMenu': 'Open user menu',
  'navbar.userSettings': 'User Settings',
  'navbar.refreshCache': 'Refresh Cache',
  'navbar.refreshCacheFailed': 'Failed to refresh the cache',
  'navbar.logout': 'Logout',
  'navbar.tenantSwitch': 'Switch Tenant',
  'navbar.tenantSelect': 'Select a Tenant',
  'navbar.cancel': 'Cancel',
  'navbar.confirm': 'Confirm',
  'footer.about': 'About this application',
  'footer.tools': 'Application tools',
  'footer.license': 'License information',
  'footer.license.description':
    'The current tenant license summary. Admin actions depend on plan menus, API grants and member roles.',
  'footer.brand': 'Brand',
  'footer.version': 'Client version',
  'footer.development': 'Development environment',
  'footer.copyright': 'Copyright',
  'tenantSession.networkError':
    'Network connection failed. Check your connection and try again.',
  'tenantSession.requestTimeout': 'The request timed out. Please try again.',
  ...localeSettings,
  ...localeLogin,
  ...localeInstallation,
  ...localeWorkplace,
  ...localeUserSetting,
  ...localeSystemMenu,
  ...localeSystemRole,
  ...localeSystemAdmin,
  ...localeSystemDept,
  ...localeSystemJobs,
  ...localeSystemDict,
  ...localeSystemMaintenance,
  ...localeSystemLog,
  ...localeSystemConfig,
  ...localeAppHotSearch,
  ...localeAppReadiness,
};
