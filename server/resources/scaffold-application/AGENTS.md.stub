# Agent working agreement

**层级定位（业务应用层）**：本应用基于固定 Peanut Scaffold 创建，按需安装官方或自有 Module 并在应用自有模块中实现业务。Core 与 Scaffold 的通用改动归上游源码仓，共用 Module 的正式作者源码归 `peanut-module-code`；仅 Module 变更不要求重发 Core 或 Scaffold。

## 应用边界

- **Edition、首装前置与原生入口**：首装前按 [安装规范](docs/public/installation.md) 完成固定模块组合与源码采用，保持模板、staged APP 与模块声明的 Composer editions 一致，拒绝不兼容模块；缺少必选模块源码时先补齐安装前置条件，不直接执行数据库安装，不从其他应用拷贝作者源码树或 `vendor/`。首次安装准备使用原生入口 `scripts/deploy-update.sh --prepare-first-install`（无需 Git），数据库安装与运行验收分开处理。
- **变更、升级与失败恢复**：跨层修改仅在真实变化层按 Core → Scaffold → Module → 应用顺序推进；显式源码链接仅用于开发联调，不代表正式包采用，不覆盖已发行版本内容。安装、升级或生成部分失败时，先核对已完成写入与原生恢复入口，保留可恢复的应用定制，不盲目重跑或覆盖。
- **最小验证**：优先使用原生入口完成依赖、API 生成与构建，不重复执行原生入口已包含的步骤；普通代码修改只验证受影响范围。
- **开发期后台任务**：按[后台任务消费](docs/public/module-development.md#开发期后台任务消费)运行实例级调度，先核对影响范围，避免重复启动。
- **开发与测试凭据**：仅在实例维护者需要保留开发或测试登录凭据时，按 [安装规范](docs/public/installation.md) 使用 `server/private/credentials/initial-administrators.json`（权限 `0600`，排除 Git）；生产凭据按部署环境管理，模板与发行物不携带秘密。

## 项目文档入口

动手前先按需阅读 [项目文档索引](docs/README.md) 及（如存在）[应用自有规则](docs/project-rules.md)，只加载与当前任务相关的主题。文档入口不授予测试、发行、部署或数据操作权限。
