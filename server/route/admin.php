<?php

declare(strict_types=1);

use app\adminapi\controller\auth\AdminController;
use app\adminapi\controller\auth\TenantSessionController;
use app\adminapi\controller\auth\LoginController;
use app\adminapi\controller\auth\MenuController;
use app\adminapi\controller\auth\RoleController;
use app\adminapi\controller\WorkbenchController;
use app\adminapi\controller\config\ConfigController;
use app\adminapi\controller\config\HostBrandController;
use app\adminapi\controller\config\ReadinessController;
use app\adminapi\controller\dept\DeptController;
use app\adminapi\controller\dept\JobsController;
use PeanutAdmin\Modules\ReferenceCodes\Controller\DictTypeController;
use PeanutAdmin\Modules\ReferenceCodes\Controller\DictDataController;
use app\adminapi\controller\generator\GeneratorController;
use app\adminapi\controller\system\SystemController;
use app\adminapi\controller\setting\HotSearchController;
use app\adminapi\controller\decoration\DecorationPageController;
use app\adminapi\controller\decoration\DecorationTabbarController;
use app\adminapi\controller\log\OperationLogController;
use app\adminapi\http\middleware\AuthMiddleware;
use app\adminapi\http\middleware\LoginMiddleware;
use app\adminapi\http\middleware\OperationLogMiddleware;
use think\facade\Route;

if (($peanutRouteApplication ?? null) !== 'adminapi') {
    return;
}

// Anonymous Admin branding uses its own Host boundary, separate from Member APIs.
if (!isset($peanutRouteModules['peanut.identity'])) {
    Route::get('v1/config/config/brand', [HostBrandController::class, 'brand']);
} else {
    Route::get('v1/config/config/brand', [ConfigController::class, 'brand']);
}

// ─── 管理端会话与菜单路由（仅需登录，不做 RBAC） ───────────────────────────
Route::group(function () {
    Route::post('v1/auth/tenant-session/info', [TenantSessionController::class, 'info']);
    Route::post('v1/auth/tenant-session/menu', [TenantSessionController::class, 'menu']);
})->middleware(LoginMiddleware::class);

// ─── 管理后台完整 API（Login → Auth 两层中间件） ─────────────────────────────
Route::group(function () use ($peanutRouteModules) {
    Route::get('v1/auth/tenant-license/detail', [\app\adminapi\controller\auth\TenantLicenseController::class, 'detail'])
        ->completeMatch();
    Route::get('v1/auth/login/info', [LoginController::class, 'info']);

    // 工作台
    Route::get('v1/workbench/index', [WorkbenchController::class, 'index']);

    // 菜单
    Route::get('v1/auth/menu/route', [MenuController::class, 'route']);
    Route::get('v1/auth/menu/lists', [MenuController::class, 'lists'])->option(['peanut_permission' => 'core.menu.read']);
    Route::get('v1/auth/menu/all', [MenuController::class, 'all'])->option(['peanut_permission' => 'core.menu.read']);
    Route::get('v1/auth/menu/detail', [MenuController::class, 'detail'])->option(['peanut_permission' => 'core.menu.read']);
    Route::post('v1/auth/menu/add', [MenuController::class, 'add'])->option(['peanut_permission' => 'core.menu.manage']);
    Route::post('v1/auth/menu/edit', [MenuController::class, 'edit'])->option(['peanut_permission' => 'core.menu.manage']);
    Route::post('v1/auth/menu/delete', [MenuController::class, 'delete'])->option(['peanut_permission' => 'core.menu.manage']);
    Route::post('v1/auth/menu/update-status', [MenuController::class, 'updateStatus'])->option(['peanut_permission' => 'core.menu.manage']);

    // 角色
    Route::get('v1/auth/role/lists', [RoleController::class, 'lists'])->option(['peanut_permission' => 'core.role.read']);
    Route::get('v1/auth/role/all', [RoleController::class, 'all'])->option(['peanut_permission' => 'core.role.read']);
    Route::get('v1/auth/role/detail', [RoleController::class, 'detail'])->option(['peanut_permission' => 'core.role.read']);
    Route::post('v1/auth/role/add', [RoleController::class, 'add'])->option(['peanut_permission' => 'core.role.create']);
    Route::post('v1/auth/role/edit', [RoleController::class, 'edit'])->option(['peanut_permission' => 'core.role.update']);
    Route::post('v1/auth/role/delete', [RoleController::class, 'delete'])->option(['peanut_permission' => 'core.role.archive']);
    Route::get('v1/auth/role-permission/detail', [\app\adminapi\controller\auth\RolePermissionController::class, 'detail'])
        ->completeMatch()->option(['peanut_permission' => 'core.role.read']);
    Route::put('v1/auth/role-permission/replace', [\app\adminapi\controller\auth\RolePermissionController::class, 'replace'])
        ->completeMatch()->option(['peanut_permission' => 'core.role.permission.assign']);
    Route::get('v1/auth/role-permission/catalog', [\app\adminapi\controller\auth\RolePermissionController::class, 'catalog'])
        ->completeMatch()->option(['peanut_permission' => 'core.permission.read']);
    Route::get('v1/auth/role-permission/apis', [\app\adminapi\controller\auth\RolePermissionController::class, 'apis'])
        ->completeMatch()->option(['peanut_permission' => 'core.permission.read']);
    Route::get('v1/auth/data-policy/detail', [\app\adminapi\controller\auth\DataPolicyController::class, 'detail'])
        ->completeMatch()->option(['peanut_permission' => 'core.role.data-policy.read']);
    Route::put('v1/auth/data-policy/replace', [\app\adminapi\controller\auth\DataPolicyController::class, 'replace'])
        ->completeMatch()->option(['peanut_permission' => 'core.role.data-policy.manage']);
    Route::get('v1/auth/data-policy/catalog', [\app\adminapi\controller\auth\DataPolicyController::class, 'catalog'])
        ->completeMatch()->option(['peanut_permission' => 'core.role.data-policy.read']);

    // 管理员
    Route::get('v1/auth/admin/lists', [AdminController::class, 'lists'])->option(['peanut_permission' => 'core.member.read']);
    Route::get('v1/auth/admin/detail', [AdminController::class, 'detail'])->option(['peanut_permission' => 'core.member.read']);
    Route::get('v1/auth/admin/self', [AdminController::class, 'self']);
    Route::post('v1/auth/admin/edit-self', [AdminController::class, 'editSelf']);
    Route::get('v1/auth/admin/super-admin-recovery-candidates', [AdminController::class, 'superAdminRecoveryCandidates'])
        ->completeMatch()->option(['peanut_permission' => 'core.member.super-admin.recover']);
    Route::post('v1/auth/admin/recover-super-admin', [AdminController::class, 'recoverSuperAdmin'])
        ->completeMatch()->option(['peanut_permission' => 'core.member.super-admin.recover']);
    Route::post('v1/auth/admin/add', [AdminController::class, 'add'])->option(['peanut_permission' => 'core.member.create']);
    Route::post('v1/auth/admin/edit', [AdminController::class, 'edit'])->option(['peanut_permission' => 'core.member.update']);
    Route::post('v1/auth/admin/delete', [AdminController::class, 'delete'])->option(['peanut_permission' => 'core.member.leave']);
    Route::post('v1/auth/admin/update-status', [AdminController::class, 'updateStatus'])->option(['peanut_permission' => 'core.member.update']);

    // 部门
    Route::get('v1/dept/dept/lists', [DeptController::class, 'lists'])->option(['peanut_permission' => 'core.department.read']);
    Route::get('v1/dept/dept/all', [DeptController::class, 'all'])->option(['peanut_permission' => 'core.department.read']);
    Route::get('v1/dept/dept/leader-dept', [DeptController::class, 'leaderDept'])->option(['peanut_permission' => 'core.department.read']);
    Route::get('v1/dept/dept/leader-candidates', [DeptController::class, 'leaderCandidates'])->completeMatch()->option(['peanut_permission' => 'core.department.update']);
    Route::get('v1/dept/dept/detail', [DeptController::class, 'detail'])->option(['peanut_permission' => 'core.department.read']);
    Route::post('v1/dept/dept/add', [DeptController::class, 'add'])->option(['peanut_permission' => 'core.department.create']);
    Route::post('v1/dept/dept/edit', [DeptController::class, 'edit'])->option(['peanut_permission' => 'core.department.update']);
    Route::post('v1/dept/dept/delete', [DeptController::class, 'delete'])->option(['peanut_permission' => 'core.department.archive']);
    Route::post('v1/dept/dept/update-status', [DeptController::class, 'updateStatus'])->option(['peanut_permission' => 'core.department.update']);

    // 岗位
    Route::get('v1/dept/jobs/lists', [JobsController::class, 'lists'])->option(['peanut_permission' => 'core.job.read']);
    Route::get('v1/dept/jobs/all', [JobsController::class, 'all'])->option(['peanut_permission' => 'core.job.read']);
    Route::get('v1/dept/jobs/detail', [JobsController::class, 'detail'])->option(['peanut_permission' => 'core.job.read']);
    Route::post('v1/dept/jobs/add', [JobsController::class, 'add'])->option(['peanut_permission' => 'core.job.create']);
    Route::post('v1/dept/jobs/edit', [JobsController::class, 'edit'])->option(['peanut_permission' => 'core.job.update']);
    Route::post('v1/dept/jobs/delete', [JobsController::class, 'delete'])->option(['peanut_permission' => 'core.job.archive']);
    Route::post('v1/dept/jobs/update-status', [JobsController::class, 'updateStatus'])->option(['peanut_permission' => 'core.job.update']);

    // 字典类型
    Route::get('v1/reference-codes/dict-type/lists', [DictTypeController::class, 'lists'])->option(['peanut_permission' => 'peanut.reference-codes.read']);
    Route::get('v1/reference-codes/dict-type/all', [DictTypeController::class, 'all'])->option(['peanut_permission' => 'peanut.reference-codes.read']);
    Route::get('v1/reference-codes/dict-type/detail', [DictTypeController::class, 'detail'])->option(['peanut_permission' => 'peanut.reference-codes.read']);
    Route::post('v1/reference-codes/dict-type/add', [DictTypeController::class, 'add'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);
    Route::post('v1/reference-codes/dict-type/edit', [DictTypeController::class, 'edit'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);
    Route::post('v1/reference-codes/dict-type/delete', [DictTypeController::class, 'delete'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);
    Route::post('v1/reference-codes/dict-type/update-status', [DictTypeController::class, 'updateStatus'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);

    // 字典数据
    Route::get('v1/reference-codes/dict-data/lists', [DictDataController::class, 'lists'])->option(['peanut_permission' => 'peanut.reference-codes.read']);
    Route::get('v1/reference-codes/dict-data/by-type', [DictDataController::class, 'byType'])->option(['peanut_permission' => 'peanut.reference-codes.read']);
    Route::get('v1/reference-codes/dict-data/detail', [DictDataController::class, 'detail'])->option(['peanut_permission' => 'peanut.reference-codes.read']);
    Route::post('v1/reference-codes/dict-data/add', [DictDataController::class, 'add'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);
    Route::post('v1/reference-codes/dict-data/edit', [DictDataController::class, 'edit'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);
    Route::post('v1/reference-codes/dict-data/delete', [DictDataController::class, 'delete'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);
    Route::post('v1/reference-codes/dict-data/update-status', [DictDataController::class, 'updateStatus'])->option(['peanut_permission' => 'peanut.reference-codes.manage']);

    // 开发工具 - 安全代码生成器
    Route::get('v1/generator/generator/source-tables', [GeneratorController::class, 'sourceTables'])->option(['peanut_permission' => 'core.generator.read']);
    Route::get('v1/generator/generator/lists', [GeneratorController::class, 'lists'])->option(['peanut_permission' => 'core.generator.read']);
    Route::get('v1/generator/generator/detail', [GeneratorController::class, 'detail'])->option(['peanut_permission' => 'core.generator.read']);
    Route::post('v1/generator/generator/import', [GeneratorController::class, 'import'])->option(['peanut_permission' => 'core.generator.manage']);
    Route::post('v1/generator/generator/sync', [GeneratorController::class, 'sync'])->option(['peanut_permission' => 'core.generator.manage']);
    Route::post('v1/generator/generator/update', [GeneratorController::class, 'update'])->option(['peanut_permission' => 'core.generator.manage']);
    Route::post('v1/generator/generator/delete', [GeneratorController::class, 'delete'])->option(['peanut_permission' => 'core.generator.manage']);
    Route::post('v1/generator/generator/preview', [GeneratorController::class, 'preview'])->option(['peanut_permission' => 'core.generator.read']);
    Route::post('v1/generator/generator/generate', [GeneratorController::class, 'generate'])->option(['peanut_permission' => 'core.generator.generate']);
    Route::get('v1/generator/generator/download', [GeneratorController::class, 'download'])->option(['peanut_permission' => 'core.generator.generate']);
    Route::get('v1/generator/generator/models', [GeneratorController::class, 'models'])->option(['peanut_permission' => 'core.generator.read']);

    // 系统维护
    Route::get('v1/system/system/info', [SystemController::class, 'info'])->option(['peanut_permission' => 'core.system.read']);
    Route::post('v1/system/system/clear-cache', [SystemController::class, 'clearCache'])->option(['peanut_permission' => 'core.system.cache.clear']);

    // 操作日志
    Route::get('v1/log/operation-log/lists', [OperationLogController::class, 'lists'])->option(['peanut_permission' => 'core.audit.read']);
    Route::post('v1/log/operation-log/clear', [OperationLogController::class, 'clear'])->option(['peanut_permission' => 'core.audit.clear']);
    // 系统配置 - 网站设置
    Route::get('v1/config/config/get-website', [ConfigController::class, 'getWebsite'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/config/config/save-website', [ConfigController::class, 'saveWebsite'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/config/config/get-copyright', [ConfigController::class, 'getCopyright'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/config/config/save-copyright', [ConfigController::class, 'saveCopyright'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/config/config/get-agreement', [ConfigController::class, 'getAgreement'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/config/config/save-agreement', [ConfigController::class, 'saveAgreement'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/config/config/get-statistics', [ConfigController::class, 'getStatistics'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/config/config/save-statistics', [ConfigController::class, 'saveStatistics'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/config/config/get-user', [ConfigController::class, 'getUser'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/config/config/save-user', [ConfigController::class, 'saveUser'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/config/config/get-login', [ConfigController::class, 'getLogin'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/config/config/save-login', [ConfigController::class, 'saveLogin'])->option(['peanut_permission' => 'peanut.settings.manage']);

    // 应用设置 - 首次运行生产准备清单（只读，不执行外部探测）
    Route::get('v1/config/readiness/checklist', [ReadinessController::class, 'checklist'])->option(['peanut_permission' => 'peanut.settings.read']);

    // 应用设置 - 热门搜索
    Route::get('v1/setting/hot-search/get-config', [HotSearchController::class, 'getConfig'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/setting/hot-search/set-config', [HotSearchController::class, 'setConfig'])->option(['peanut_permission' => 'peanut.settings.manage']);

    // 装修管理：移动端、Tabbar 与 PC 权限域严格分离
    Route::get('v1/decoration/decoration-page/mobile-lists', [DecorationPageController::class, 'mobileLists'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::get('v1/decoration/decoration-page/mobile-detail', [DecorationPageController::class, 'mobileDetail'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/decoration/decoration-page/mobile-save', [DecorationPageController::class, 'mobileSave'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/decoration/decoration-tabbar/detail', [DecorationTabbarController::class, 'detail'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/decoration/decoration-tabbar/save', [DecorationTabbarController::class, 'save'])->option(['peanut_permission' => 'peanut.settings.manage']);
    Route::get('v1/decoration/decoration-page/pc-lists', [DecorationPageController::class, 'pcLists'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::get('v1/decoration/decoration-page/pc-detail', [DecorationPageController::class, 'pcDetail'])->option(['peanut_permission' => 'peanut.settings.read']);
    Route::post('v1/decoration/decoration-page/pc-save', [DecorationPageController::class, 'pcSave'])->option(['peanut_permission' => 'peanut.settings.manage']);
    if (isset($peanutRouteModules['peanut.article'])) {
        Route::get('v1/decoration/decoration-page/article-options', [DecorationPageController::class, 'articleOptions'])->option(['peanut_permission' => 'peanut.article.detail']);
    }

})->middleware([LoginMiddleware::class, AuthMiddleware::class, OperationLogMiddleware::class]);
