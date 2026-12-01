<?php

declare(strict_types=1);

namespace app\platform\services\developer;

use think\App;

/** Source declarations for the developer view. Reading the catalogue does not access the cache store. */
final class DeveloperCacheCatalog
{
    public static function available(App $app): bool
    {
        return $app->config->get('peanut.environment') === 'development' && $app->isDebug();
    }

    public static function snapshot(App $app): array
    {
        $fields = ['key_template', 'name', 'owner', 'scope', 'storage', 'ttl', 'dependencies', 'invalidation', 'read_entry'];
        return [
            'default_store' => (string) $app->config->get('cache.default'),
            'items' => array_map(static fn(array $row): array => array_combine($fields, $row), [
                ['identity:tenant-entry:v2:revision', '入口映射版本', 'peanut.identity', '实例', '默认存储', '无固定期限',
                    '入口绑定、租户状态', '域名或客户端绑定变更、租户状态变更提交后生成新版本。', 'ThinkPhpTenantEntryBindingLookup::invalidate'],
                ['identity:tenant-entry:v2:{entryRevision}:{hostClientHash}', '入口域名到租户的映射', 'peanut.identity', '入口', '默认存储', '300 秒',
                    '入口版本、规范化域名、客户端', '版本变更后读取新键；缺失时查询生效绑定。', 'ThinkPhpTenantEntryBindingLookup::binding'],
                ['identity:admin-principal:v1:{tenantId}:{memberId}:{memberAuthRevision}:{tenantAuthRevision}:{tenantRevision}:{profileRevision}', '成员身份资料', '宿主 / Identity', '成员', '默认存储', '300 秒',
                    '成员与租户授权版本、租户资料版本、账号及成员资料更新时间', '任一版本变化后重读当前成员身份资料。', 'AdminAuthorizationService::principalForRequest'],
                ['admin:user-access:v1:{tenantId}:{memberId}:{memberAuthRevision}:{tenantAuthRevision}:{licenseState}:{licenseRevision}', '旧模式的成员菜单和权限', '宿主', '成员', '默认存储', '300 秒',
                    '角色权限、菜单登记、模块部署、租户权益、许可证时间状态', '授权版本、许可版本或许可状态变化后重算。租户菜单展示设置在读取后叠加。', 'CoreTenantModuleAdminBridge::userAccessData'],
                ['identity:permission-snapshot:v1:{tenantId}:{memberId}:{memberAuthRevision}:{tenantAuthRevision}:{licenseState}', '成员有效权限快照', 'peanut.identity', '成员', '默认存储', '300 秒',
                    '成员角色、角色权限、许可状态', '成员或租户授权版本变化、许可证状态变化后重算。', 'CoreTenantModuleAdminBridge::permissionInputs'],
                ['peanut:authz:{audiencePrincipalRevisionHash}', '平台成员的有效权限', 'Core PHP', '平台操作员', '默认存储', '300 秒',
                    '操作员、角色权限和授权版本', '授权版本变化后重新计算有效权限集合。', 'PlatformAuthorizationEvaluator / RevisionPermissionCache'],
                ['identity:api-endpoint:v1:{tenantId}:{tenantAuthRevision}:{methodPathHash}', '租户接口登记查询', 'peanut.identity', '租户 / 接口', '默认存储', '300 秒',
                    '接口目录、租户授权版本、方法及路径', '目录变更推进授权版本；缺失时查询接口。', 'ApiPermissionCatalog::endpoint'],
                ['identity:api-admission:v1:{tenantId}:{tenantAuthRevision}:{methodPathHash}', '租户接口及权限绑定', 'peanut.identity', '租户 / 接口', '默认存储', '300 秒',
                    '接口登记、启用的权限绑定、租户授权版本', '目录或绑定变更推进授权版本；缺失时重读接口和绑定。', 'ApiPermissionCatalog::tenantEndpointWithPermissions'],
                ['identity:api-permissions:v1:{tenantId}:{tenantAuthRevision}:{apiId}', '接口对应的权限键', 'peanut.identity', '租户 / 接口', '默认存储', '300 秒',
                    '接口标识、有效权限绑定、租户授权版本', '绑定变更推进授权版本；缺失时重读权限关联。', 'ApiPermissionCatalog::permissionKeys'],
                ['identity:installed-modules:v1:{tenantId}:{tenantAuthRevision}', '已安装模块字典', 'peanut.identity', '租户版本下复用实例数据', '默认存储', '300 秒',
                    '模块安装状态、租户授权版本', '模块目录和安装生命周期变更推进租户授权版本。', 'TenantModuleStateQueries::installationRecord'],
                ['identity:licenses:v2:{tenantId}:{tenantAuthRevision}', '租户许可证', 'peanut.identity', '租户', '默认存储', '300 秒',
                    '租户许可、套餐修订、租户授权版本', '许可或套餐变更推进授权版本；每次读取另按当前时间判断是否生效。', 'TenantEntitlementService::licenses'],
                ['identity:tenant-profile:v1:{tenantId}:{tenantRevision}', '租户公共资料', 'peanut.identity', '租户', '默认存储', '300 秒',
                    '租户资料和状态版本', '租户资料或状态变更后读取新版本。', 'AdminDirectoryQuery::tenantProfile'],
                ['identity:member-names:v1:{tenantId}:{tenantAuthRevision}:{sortedMemberIdsHash}', '当前批次成员显示名称', 'peanut.identity', '租户 / 成员批次', '默认存储', '300 秒',
                    '去重排序后的成员 ID、租户授权版本', '成员写入和自助改名推进租户授权版本；缺失时按批次读取。', 'AdminDirectoryQuery::memberDisplayNames'],
                ['settings:v1:{resolutionHash}', '设置解析结果', 'peanut.settings', '设置 / 租户 / 目标', '应用内存', '实例生命周期',
                    '设置定义版本、部署/租户/目标配置版本及生效阶段、项目覆盖', '输入摘要变化后重新解析；内存实例结束时释放。', 'SettingResolver'],
                ['application:v1:admin-login:{ipHash}', '管理员登录失败计数', '宿主', '来源 IP', '默认存储', '按登录策略',
                    '来源 IP、登录失败限制策略', '成功登录会清零，计数按配置的锁定时间到期。', 'AdminLoginAttemptService'],
                ['application:v1:verification-entry:{subjectHash}', '验证码提交失败计数', 'peanut.member', '租户 / 场景 / 手机号 / 来源', '默认存储', '按验证策略',
                    '租户、验证场景、手机号、来源、失败窗口', '失败窗口到期后清理，下一次验证失败时重建。', 'VerificationAttemptRateLimiter'],
                ['peanut:oauth:oa:msgid:{tenantId}:{messageId}', '公众号消息去重', 'peanut.oauth', '租户 / 消息', '默认存储', '300 秒',
                    '当前租户、公众号消息标识', '消息首次处理时登记，去重窗口到期后可重新登记。', 'OfficialAccountApplicationService'],
                ['limiter.{limiterIdHash}', '接口限流与重复提交窗口', '宿主', '租户 / 成员 / 操作', '请求防护策略指定', '按策略窗口',
                    '限流策略、租户、成员、路由和提交标识；使用与存储对应的锁', '随策略窗口到期，下一次请求重建状态。', 'RequestGuardMiddleware / ThinkCacheLimiterStorage'],
            ]),
        ];
    }
}
