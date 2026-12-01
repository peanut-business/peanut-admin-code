# ThinkPHP 原生迁移合同

宿主结构入口为 `server/database/migrations`，模块结构由各模块 manifest 声明的 `database/migrations` 提供；均使用锁定的 topthink/think-migration 官方 Service、Migrator 和 Seeder。命令为 `php server/think migrate:create <Name>`、`migrate:run`、`migrate:status`、`migrate:rollback`、`seed:create`、`seed:run`；不传旧租约/基线劫持参数。实际操作数据库前仍须核对目标实例、资源准入及恢复边界。

当前宿主初始结构为 `20261101020000_initial_scaffold_baseline.php` 和 `schema/baseline-schema.sql`；基础模块自己的初始迁移先于宿主基线运行。宿主结构只含宿主表定义，不带开发库记录、历史自研账本和 fixture 表；既有表结构采用已核实的原生 `SHOW CREATE TABLE`，去掉随数据变化的表级 AUTO_INCREMENT 计数。官方账本默认 `pa_migrations`，记录 timestamp version/name/时间，不提供旧自研 checksum/coverage 状态。初始基线不可逆，rollback 明确失败；重装只能由 owner 另行指定空库，代码不自动清库。后续结构变更新增原生 PHP 迁移。

应用首装要求空库。安装器把所选模块迁移与宿主基线交给同一原生执行器，按版本执行。Identity 创建宿主外键引用的表后，宿主基线由 MySQL 创建并校验这些外键。在未采用模块的隔离验收库单独执行宿主迁移时，只创建宿主表，并省略指向尚未采用的模块表的约束。正式应用先采用模块源码，再用空库完成首装。

安装器创建实例专属管理员、平台账号与默认租户，再经 `seed:run --seed=InitialSeeder` 将应用品牌配置写入 `pa_config`。Settings 首次激活向实际默认租户写入中性设置。File 首次激活建立中性本地存储配置。Identity 激活时同步权限和菜单目录。安装器验证目录、动态身份和迁移账本后写安装完成回执。

APP 默认 `--demo=none`。显式 `--demo=workbench` 由同一安装入口写入实际默认租户设置。开发库备份只用于恢复。新建应用的管理员、平台账号、凭据、域名和业务数据来自当次安装或业务操作。数据归属和示例用法见[安装说明](../public/installation.md#5-初始数据与可选示例)。

官方 Seeder 无独立版本记录，首装完成以安装回执为准。后续结构与初始系统数据变化随所属层新增原生 Migration。可选工作台示例通过首次安装选择，`scripts/seed-demo-data --plan` 可以查看种子计划。

模块安装/升级发现 manifest 中声明的 `backend.migrations`，复用原生 pending 迁移并验证自有表存在；不满足结构则拒绝，不能仅复制模块目录后成功。卸载保留全局原生版本历史；清除表后重新启用须通过未执行过的原生迁移提供结构，不能伪填账本。

模块 `backend.seeds` 使用既有 canonical `database/seeds` 目录和 ThinkPHP 原生 Seeder。沿官方全局类名合同，Seeder 使用含模块前缀的唯一 PascalCase 类名。正式安装在结构确认后、目录登记和激活前执行；已激活的模块、升级和目录重同步不会重跑初始种子。不新增 seed 账本；失败发生在种子提交后时，沿原失败安装入口恢复，模块种子必须幂等且保留现有值，不能清业务数据或覆盖实例配置。后续必要数据变化仍新增原生 Migration，不靠重跑初始种子升级。Task 的定时计划初始为空；Host `generator:cleanup` 未登记为租户定时执行命令，不自动预置其计划。种子只提供该模块自有的必需中性默认，不创建租户、成员、角色授权、许可证或样例业务。

迁移历史以原生账本为准。源码升级三方 baseline、安装身份和业务幂等各自独立。符合特定初装失败条件的既有开发实例使用[冻结安装现场恢复](retained-installation-recovery.md)。
