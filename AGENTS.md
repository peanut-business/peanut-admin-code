# peanut-admin-code

**层级定位（Scaffold 底座层）**：本仓只负责通用宿主与应用创建、装配、安装、升级及公共壳；PHP/Web 技术内核归 Core，官方共用业务模块作者源码与独立版本归 `peanut-module-code`，行业业务归各自业务应用。仅在 Scaffold 真实变化时发新版模板，不因单个 Module 改动重发 Core/Scaffold。

## 维护与联调边界

- 本仓用于维护和发行 Scaffold 模板：发行前核对 Packagist（PHP Core）与 npm（Web Core）最新稳定版并固定版本与锁；不引入私有 Project 依赖或重复内核。
- 归属明确的共用宿主修复直接在本仓完成；日常宿主联调在 `peanut-module-code` 中以固定发行版 Core 验证（改 Core 时按批显式链接源码）。双向试接口产生的临时宿主补丁须当批回流本仓，并在正式采用后核销受管清单变更与新增补丁；发行模板通过固定测试应用 `peanut-test-mt` 验收。

## 公开规范与本地工具

- 修改前按需读取公开开发规范：[开发标准](docs/development/standard.md)、[文档目录](docs/README.md)、[请求缓存合同](docs/development/request-cache-contract.md)（请求链改动）、[模块开发与升级步骤](docs/public/module-development.md)（普通 PHP 修改不触发全量制包/API 生成/前端构建）、[UI 指南](docs/development/ui-guidelines.md)（复用 Element Plus 与现有 Page 组件，Ant Design 仅作设计参考）。
- 本仓是公开开发合同的唯一维护者，产品用户与下游应用不依赖私有 `peanut-admin-project`。更新公开执行指引时同步更新应用模板 [AGENTS.md.stub](server/resources/scaffold-application/AGENTS.md.stub)。
- 本地工具链通过 `python3 scripts/project-env` 读取 `tools/toolchain.json`（见 [project-toolchain.md](docs/development/project-toolchain.md)）；`doctor` 只读探测，`run -- ...` 按需准备派生入口。本地联调 PHP/Web Core 时，在 `.local/toolchain/cores/<php|web>/` 维护独立缓存与 shims，保持 Core 源码只读；不修改全局默认、不复制依赖目录。

- 开发管理员凭据和一次性首装输入按[安装规范](docs/public/installation.md)分开管理。模板、技术依赖和公开制品不含实例凭据。

## 维护者治理与资源边界

- 维护者任务按需直接查阅私有 `peanut-admin-project/AGENTS.md` 与 `project-rules/README.md` 中的对应规则文档（不假设外部用户存在该项目目录）；按 `APP-R01~R17` 检索或校验索引时可选用 `scripts/docs-governance`。检查使用 [tools/quality/README.md](tools/quality/README.md) 及原生命令。
- 本仓 `resources/project-resources.json` 保持未分配的应用模板状态，不含维护者环境；维护者操作通过绝对路径 `PEANUT_RESOURCE_REGISTRY` 读取私有登记并核实目标健康。
- 日常串行修改直接在主目录 `dev` 完成，仅真实并发写冲突时建 worktree（正式发行资格如有独立的原生隔离要求，按对应发行合同执行）；不向公开仓写入私有规则、凭据或客户数据。`main`、公开发行、部署、真实数据与许可证变更须相应授权。
