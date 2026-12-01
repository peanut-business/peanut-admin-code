import localeLogin from '@/views/login/locale/zh-CN';
import localeInstallation from '@/views/install/locale/zh-CN';

import localeWorkplace from '@/views/dashboard/workplace/locale/zh-CN';
import localeUserSetting from '@/views/user/setting/locale/zh-CN';

import localeSystemMenu from '@/views/system/menu/locale/zh-CN';
import localeSystemRole from '@/views/system/role/locale/zh-CN';
import localeSystemAdmin from '@/views/system/admin/locale/zh-CN';
import localeSystemDept from '@/views/system/dept/locale/zh-CN';
import localeSystemJobs from '@/views/system/jobs/locale/zh-CN';
import localeSystemDict from '@/views/system/dict/locale/zh-CN';
import localeSystemMaintenance from '@/views/system/maintenance/locale/zh-CN';
import localeSystemLog from '@/views/system/log/locale/zh-CN';
import localeSystemConfig from '@/views/system/config/locale/zh-CN';
import localeAppHotSearch from '@/views/app-setting/hot-search/locale/zh-CN';
import localeAppReadiness from '@/views/app-setting/readiness/locale/zh-CN';
import localeSettings from './zh-CN/settings';

export default {
  'menu.frame.title': '嵌入页面',
  'menu.frame.unavailable': '此嵌入页面不可用',
  'page.save': '保存',
  'page.reset': '重置',
  'page.tableActions': '表格操作',
  'page.breadcrumb': '面包屑',
  'page.home': '首页',
  'appUserSettings.profile': '默认用户资料',
  'appUserSettings.login': '登录配置',
  'appUserSettings.saveProfile': '保存用户配置',
  'appUserSettings.saveLogin': '保存登录配置',
  'systemDept.results.hint': '按层展开，每次最多 20 项',
  'appUserSettings.description': '管理默认用户资料及应用的登录方式与规则。',
  'decoration.mobile.description':
    '编辑不同移动端页面的布局和组件，并查看实时预览。',
  'decoration.pc.description':
    '配置 PC 首页横幅内容和展示样式，并查看实时预览。',
  'decoration.tabbar.description':
    '配置移动端底部导航的菜单项、显示规则和外观。',
  'codeGenerator.description': '配置数据表对应的代码模板，并生成可下载的源码。',
  'page.listError': '结果加载失败',
  'page.retry': '重试',
  'page.notFound.title': '404 · 页面不存在',
  'page.notFound.description': '请检查网址，或返回工作台继续。',
  'page.notFound.back': '返回工作台',
  'page.pagination': '分页',
  'menu.dashboard': '仪表盘',
  'menu.user': '个人中心',
  'menu.appSetting.website': '网站设置',
  'menu.appSetting.user': '用户设置',
  'menu.decoration': '装修管理',
  'menu.decoration.mobile': '移动端装修',
  'menu.decoration.tabbar': 'Tabbar 装修',
  'menu.decoration.pc': 'PC 装修',
  'menu.devTools': '本地实例开发工具',
  'menu.devTools.code': '代码生成器',
  'menu.devTools.modules': '模块治理',
  'navbar.action.locale': '切换为中文',
  'navbar.copyAccount': '复制账号',
  'navbar.copyAccountFailed': '复制失败，请手动复制',
  'navbar.currentTenant': '当前租户',
  'navbar.userMenu': '打开用户菜单',
  'navbar.userSettings': '用户设置',
  'navbar.refreshCache': '更新缓存',
  'navbar.refreshCacheFailed': '缓存更新失败',
  'navbar.logout': '退出登录',
  'navbar.tenantSwitch': '切换租户',
  'navbar.tenantSelect': '请选择租户',
  'navbar.cancel': '取消',
  'navbar.confirm': '确认',
  'footer.about': '关于应用',
  'footer.tools': '应用工具',
  'footer.license': '授权信息',
  'footer.license.description':
    '当前租户的许可证摘要。后台操作由套餐菜单、接口和成员角色共同授权。',
  'footer.brand': '品牌',
  'footer.version': '客户端版本',
  'footer.development': '开发环境',
  'footer.copyright': '版权',
  'tenantSession.networkError': '网络连接失败，请检查网络后重试',
  'tenantSession.requestTimeout': '请求超时，请稍后重试',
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
