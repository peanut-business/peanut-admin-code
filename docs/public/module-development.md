# 模块开发与交付

模块 HTTP 地址按[控制器目录、作者与模块前缀规则](../development/controller-access-and-namespaces.md#http-路由与控制器对应关系)登记。

可选 CLI 由模块自己的 `backend.provider` 承担：Provider 在实现 `ModuleProvider` 的同时继承 `think\Service`，在原生 `register()` 中调用 `ModuleConsoleCommands::register($this->app, $this->moduleKey(), ['vendor:action' => Command::class])`。宿主仅为已选模块执行该生命周期；登记拒绝命令类型和名称不符，控制台完成原生装配后再拒绝与框架、宿主或 Service 的重名；装配不执行业务。命令实现放在模块自己的 `src/Console`，支持无参数构造以供控制台读取元数据，运行时身份和依赖仍由正常入口建立。CLI 登记不授予租户调度权限；当前仅 `peanut.payment` 的 `refund:reconcile` 获准，Workflow 安装仍要求当前人工会话，导入导出清理仍要求顶层平台维护 CLI。

使用新版宿主装配（模块命令及自有绑定迁移）的模块，在自己的 Composer require 中声明 `peanut-admin/module-composition-host`。具备该装配的宿主提供 `1.0.0`；模板计划按实际采用的宿主 Composer 声明校验，运行编译在加载 Provider 前拒绝缺失或不兼容的能力。采用新版模块前先更新宿主，或在同一源码计划中更新两者；旧计划工具须先更新，不能依据相同的产品版本推断兼容。

模块是交付单元。后端实现、各客户端贡献、权限、事件、迁移和公开合同可以位于不同源码目录，但由同一个稳定模块 key 和版本汇集。跨模块写入由所属模块的公开 Command、Event 或 Job 合同承担；只读查询优先使用公开 Query/DTO。当前同库模块按[模块调用规则](../architecture/module-development-delivery.md#3-模块之间怎样调用)允许有租户隔离、最小字段的模型关联、预加载和 JOIN，不把来源模块的可写 ORM 对象或敏感字段作为公开能力，也不调用内部 Controller。

模块包至少应声明负责人、版本、依赖、兼容产品范围、迁移、权限、菜单与客户端贡献。安装前核验可信来源、许可、归档摘要及逐文件清单。当前实现允许可信外部SHA-256作为来源证明；签名是另一个可选的可信证明分支，不要求每个模块作者配置私钥。没有可信摘要或有效签名时拒绝。PHP模块在应用进程内运行，不是安全沙箱；普通租户不能上传任意PHP、Shell、类名或路径执行。

模块自己的 `composer.json` 依赖也必须与目标应用相容；宿主的 Composer 安装成功，不代表其未参与依赖解析的模块声明已经验证。`module.json` 与 Composer 的版本约束使用 Composer SemVer 语义，按实际使用的公开 API 声明最低所需版本与兼容范围。稳定 `1.x` 合同可用 `^1.0.1` 表达至少 `1.0.1`、小于 `2.0.0` 的兼容版本，不逐个枚举补丁；真实不兼容的公开 API 变更须升 major，再由消费者适配约束，不能把所有依赖无条件改成 caret。约束声明兼容范围，实际采用仍由审阅的固定归档、`modules.lock` 与 `composer.lock` 锁定。源码联合开发可沿用当前开发 Core，发行构建则需在隔离副本中同步宿主和模块的实际发布依赖，再用原生包管理器验证。源码接收返回 `source_declarations`、`dependencies_installed=false` 和后续待办，只表示源码已采用。完整安装/升级共用原生依赖执行：Composer 将模块作为 path 包参与宿主求解，模块开发依赖由原生开发 metapackage 参与；各客户端使用自己的 pnpm workspace 和原生锁，保留各依赖类别。原生失败阻止整体可用并保留原因、退出码及恢复状态。

打包收集模块后端及已声明客户端的完整源码与资源，包括生成的 API 声明；递归前跳过 `vendor`、`node_modules`、`.cache`、`.vite`、`.nuxt`、`.output`、`.next`、`.turbo`、`.parcel-cache`、`coverage`、`tmp`、`temp` 和 `unpackage` 目录。普通 `build`、`dist` 目录可能被源码、包入口或资源引用，因此保留。作者无需为打包删除本地依赖；路径越界、符号链接、环境配置和凭据仍拒绝交付。


模块适用 Edition 声明在已有 `composer.json` 的 `extra.peanut.editions`，值为 `multi-tenant` 或 `standalone` 的非空列表，不新增另一份清单。默认组合由[应用默认模块组合](../architecture/module-composition.md)的唯一清单和 Module 依赖闭包确定；当前闭包八模块声明支持 `multi-tenant` 与 `standalone`，两种 Edition 均使用真实租户身份和原有权限隔离；检查、采用、安装及运行按宿主 Edition 拒绝不匹配或缺声明。平台入口仍受宿主 Edition 约束，模块声明不开放平台能力。模块版本与 Composer 版本保持同一来源，模块各自独立升版。

存在 Web／Platform 贡献时，模块安装、升级、卸载及发版准备在原生依赖完成后、受影响客户端构建前，调用同一 `scripts/generate-api-contracts.php` 刷新宿主 API 类型和输出。CLI 模板 source apply 只采用源码，不代表已完成这些运行准备；更新后须让生成的 API 目录匹配应用最终的品牌化声明、锁和源码。仅 PHP/API 输入改变且客户端未变时，可在 APP 根通过原生 project-env 执行 `php scripts/generate-api-contracts.php --check --catalog-output="$PWD/server/generated/api-catalog.json"`，只刷新目录，无须重建客户端；有客户端/API 类型变化时仍按受影响客户端完成原生准备。纯后端模块没有前端消费者时不因此要求 Node。

多个已安装包需要联立更新原生依赖图时，原生 `reconcile` 调用可重复指定 `--selected-installed=<package_key>`，选择包含其必要依赖的已安装锁定图。该调用按真实 Module 节点准备一次 Composer／workspace 依赖和客户端输出，在同一依赖锁内按依赖顺序恢复选中包的 active／failed 安装状态；同批生命周期消费这次已经完成的准备结果，客户端各构建一次。

产品 Git 更新已按锁准备 PHP 依赖并采用静态文件后，使用 `reconcile --release-locked --prepared-release`：复用运行依赖与客户端入口校验，通过原生生命周期采用已有 active 包，不调用依赖解析或客户端构建。开发时已完成必要准备且只采用部分模块，可重复指定 `reconcile --selected-installed=<package_key> --prepared-release`；选中模块须全部已安装且 active，按依赖顺序采用，其他模块不进入生命周期操作。声明变化先走 `module lock --write` 刷新原生锁和编译目录，API metadata变化走原生生成，前端变化才运行对应客户端构建；普通PHP方法修改不要求反复执行这些步骤。未准备的依赖或静态入口仍明确拒绝，原生迁移、状态、租户及权限校验继续生效。

同一 prepared 入口也支持曾成功激活、随后升级失败的已安装模块：先修复原失败原因，再由原生升级恢复；`reconcile --release-locked --prepared-release --plan-only` 使用相同选择范围，并复用实际升级的只读恢复判定，包括同版本内容变化，不套用首次安装的身份规则。首次安装失败、停用及卸载状态不会因此自动进入发行采用。锁更新后须先通过 API 生成入口刷新目录的来源摘要，再执行采用。

完整调用是 `peanut module reconcile --release-locked --plan-only`，审阅后再按实际准备状态采用。该命令由 CLI 经 `server/module` 桥接，不登记为 `php think module:reconcile`；`ops-module:request` / `ops-module:task` 管理制品交付任务，不代替锁定源码采用。源码更新后须先按应用原生锁准备实际依赖，再编译声明并完成已安装模块采用；仅更新 Git 或运行 compile 不会更新数据库安装身份。具体 Git 更新顺序见[产品更新入口](application-release.md)。

### Admin Web 模块静态资源

- 页面使用的图片、字体和样式放在模块的 Admin Web 贡献目录内，由 TypeScript、Vue 或 CSS 引入。Vite 按构建配置内联小文件或生成带内容摘要的文件名，并处理 `/admin/` 子路径。
- 需要保留文件名和路径的随包资源放在 `web/src/modules/<vendor>-<module>/public/`。Vite 开发服务和生产构建读取 `modules.lock` 所选的 Admin Web 贡献，在 `/admin/module-assets/<vendor>.<module>/<relative-path>` 提供文件原始字节，例如通过 `${import.meta.env.BASE_URL}module-assets/acme.delivery-record/catalog.json` 引用。文件名和目录名使用字母、数字、下划线、点或连字符，首字符使用字母、数字或下划线。两种入口都拒绝链接、重名路径和 PHP 文件。
- `module-assets/` 由锁定模块拥有。应用自己的 `web/public/` 文件仍走宿主发布路径，新模块资源不得覆盖应用已拥有的路径。开发服务和部署配置对该命名空间返回 `Cache-Control: no-store`，缺失文件返回 404。升级替换同一 URL 的字节，从组合移除模块后通过完整重建移除其文件。模块实例或租户的启用状态控制业务访问，已交付静态文件是公开内容。
- 用户上传、租户私有附件和历史文件引用继续通过 File 模块、对象存储和访问授权管理。不要把用户数据放进模块源树或这条公开发布路径。

## 可用的开发与交付入口

日常开发先判断哪些输入发生变化，只执行对应行；同一原生入口已完成的准备不再手工重复。正式候选先固定实际模块组合、原生依赖和模块锁，再生成受影响的 API、inventory 等派生结果；核对最终版本及来源摘要，不在后续源码或锁变化后沿用旧结果。下表不授权自动测试、公开发行或生产部署。

| 本次变化 | 最小必要动作 |
| --- | --- |
| 普通 PHP 方法、查询、缓存实现 | 受影响语法检查和实际业务路径；声明、依赖和前端未变时直接使用当前开发运行时 |
| API metadata、路由或权限目录 | 原生 API 生成；同包同版本的目录变化使用 `module sync --module=<key>`，不重装模块 |
| module.json/包版本/依赖或迁移 | `module lock --write`；仅准备变化的原生依赖，再 `reconcile --selected-installed=<key>` 采用受影响的已安装图。准备已完成时加 `--prepared-release` |
| Web 或其他客户端源码/API 类型 | 只构建有实际变化的客户端；后端采用复用该次准备，不在每个模块生命周期重复构建 |
| Core 变更交付 | 相关修改收敛并通过 Core 自身验证后，用既有冻结入口发行一个固定本地开发版本；脚手架通过归档和原生锁采用，再进行必要消费者验证。Core 未变时复用原包 |
| 显式 Core 源码联调 | 用既有 `core-dev` 选择并链接实际修改的 Core，仅用于同批定位；跨层交付恢复固定发行包，不把源码链接结果作为包验收 |
| 模块 PHP 源码独立联调 | `module-dev link <module-key>` 使用已安装的固定 Composer 路径包，只将该包的 `src/` 接到作者源码；无需重装 Core、改正式锁或反复制模块包 |
| 本地模板供其他应用升级 | 汇总通用修改后一次 `peanut release`；其内部已准备锁、依赖、API、inventory 和双 Edition，不先手工重跑相同步骤 |
| 已有应用采用模板 | 完整保全已有 WIP；当前模块源码与锁有差异时，先用 `module lock --write` 固定实际源码，再 `peanut upgrade --plan` 审阅精确写集并决定真实冲突，最后 `--apply-plan`；CLI 已执行 verify。仅按采用后的实际变化补依赖、模块或客户端准备 |

模块作者在原有 `resources/menus.json` 中登记租户按钮（`action`）或操作（`operation`），指定稳定 `key`、`parent_key` 和 `api_bindings`。每条关联写为 `["方法", "/adminapi/v1/路径模板"]`，引用同一模块已登记的受控租户 API。设置 `api_bindings: []` 可清除作者默认。同步保留各租户的显式关联及显式清空。按钮和操作进入菜单管理目录，侧栏仅展示可导航节点。

开发实例已采用对应 Core 和 Identity 菜单迁移后，可先执行 `peanut module sync --module=<key> --menu-step=menus` 登记菜单。核实菜单并确认 API 已登记后，执行 `peanut module sync --module=<key> --menu-step=api-defaults` 采用作者默认关联。两个步骤都沿用已安装包身份校验，角色授权由角色管理处理。普通 `peanut module sync` 及安装、升级继续完整同步。

模块作者在原有 `resources/menus.json` 中登记租户按钮（`action`）或操作（`operation`），指定稳定 `key`、`parent_key` 和 `api_bindings`。每条关联写为 `["方法", "/adminapi/路径模板"]`，引用同一模块已登记的受控租户 API。设置 `api_bindings: []` 可清除作者默认。同步保留各租户的显式关联及显式清空。按钮和操作进入菜单管理目录，侧栏仅展示可导航节点。

开发实例已采用对应 Core 和 Identity 菜单迁移后，可先执行 `peanut module sync --module=<key> --menu-step=menus` 登记菜单。核实菜单并确认 API 已登记后，执行 `peanut module sync --module=<key> --menu-step=api-defaults` 采用作者默认关联。两个步骤都沿用已安装包身份校验，角色授权由角色管理处理。普通 `peanut module sync` 及安装、升级继续完整同步。

**仅在 Scaffold 底座或兼容合同实际变化时**，模块作者应用才先按原生计划升级脚手架；共用 Module 功能/组件的日常增量直接在 `peanut-module-code` 作者源维护、收敛受影响模块版本/依赖/派生结果，按授权通过 `peanut module pack <module-key>` 独立交付。消费业务 APP 只有在需采用新版 Scaffold 时先走模板三方升级，之后按业务实际需要安装或升级其选择的 Module 与依赖闭包，在自身业务模块实现行业需求，最后按真实变化执行迁移、客户端构建和业务验收。仅 Module 变化不得强制重发 Core/Scaffold 或升级所有应用；脚手架升级与模块升级、实例激活与租户授权各自独立。非业务能力优先引用 Core／脚手架标准实现及既有扩展点，保留应用真实业务定制；三方 baseline 冲突沿原计划审阅，不覆盖定制或伪造摘要。

### 本地模块候选

本地开发累积功能和修复，使用独立 RC，收敛后再按授权发行正式 patch。沿原有 pack 入口显式准备选中模块的候选声明：

```sh
peanut module pack custom.example --prepare-candidate --plan-only
peanut module pack custom.example --prepare-candidate
```

使用上述 `peanut module pack` 入口，由应用自己的原生模块命令执行候选准备。只读计划返回旧版、下一版和精确文件清单；不写源码、锁或归档。执行准备要求原有 development/debug 本地 CLI 身份，将 `module.json`、同模块 `composer.json` 和各已声明客户端 `package.json` 同步到下一待发 patch 的 `rc.1`：例如 `1.2.3` → `1.2.4-rc.1`，已有 `1.2.4-rc.1` → `1.2.4-rc.2`。三类声明须事先同号；其他预发行格式须由作者先明确目标，不猜正式版本。准备不接受归档或签名参数，不生成归档；普通 pack 不修改源码或升版。

准备后审阅差异，沿 `peanut module lock --write` 刷新原生模块锁，再准备下一个模块候选。所有候选声明就绪后，用应用已有 Composer/workspace 入口统一准备受影响依赖；若本次使用 `scripts/deploy-update.sh --prepare-release`，由它统一更新宿主精确依赖、原生锁和客户端产物，无需提前重复执行单包依赖准备。例如宿主确实消费该 path 包时，在 `server` 目录执行 `composer update <计划返回的composer_package> --no-scripts --no-plugins`，审阅原生锁差异；宿主精确约束若仍指旧版，先按候选选择更新对应声明。workspace 依赖声明变化时用其原生包管理器更新锁；仅包自身版本变化且锁不编码该版本时无需空跑。不得手改锁摘要，也不把尚未完成的锁/依赖准备称为候选可采用。

最终固定源码与原生锁后执行普通 `peanut module pack custom.example`，使用版本派生的默认输出路径；再按原生只读安装计划验证固定归档和 SHA。同版本内容不可变，修改来源后重新准备下一个 N，不换目录或文件名复用已占版本；同号同内容可复用原件，不能只改 tar 名或加 `+local` 掩盖变化。已经使用稳定号的本地包继续保留，后续不同内容使用更高 patch。正式发布不得覆盖本地已占用的稳定号。`custom.*` 本地候选不进入官方 `peanut.*` 发行索引；本地 RC、官方 prerelease、正式 published 和应用 adopted 分别记录。

源码功能完成时向实际依赖消费者说明固定来源、变化范围和当前状态；候选可用后补充版本、归档 SHA、采用入口及验证限制，源码通知不表示已可安装。正式渠道核验为 published 后再通知相关消费者升级，各应用 owner 审阅并记录 adopted 或延期原因；不自动强升，未受影响者明确无需升级。

失败后保留原计划和恢复句柄，修复直接原因，只重做受影响步骤；已知问题集中闭合，不以每次修复重新制包试错。源码采用、运行可用和发行资格分别报告；fail-fast 未执行部分不算通过，环境失败与业务断言失败分记。版本或依赖身份真的变化时由原生入口重新准入，不能用关闭 HTTP 校验替代准备。

跨模板版本升级时，原生 `apply` 将旧应用清单声明的受管基线文件纳入同一份源码恢复备份。`verify` 验证目标受管文件及其当前基线后，仅退役已由该备份保全且内容、权限均未变化的旧基线文件，并返回 `baseline_cleanup`；若另一原生恢复记录仍依赖相同版本基线而未独立保全，也必须保留。缺少备份、内容不符或清理失败时保留文件与原恢复句柄，可用同一计划再次验证。原生 `recover` 恢复旧清单时也恢复这些基线字节。同版本采用不退役基线，不删除未知文件、历史记录或其他备份；原有未被这一机制保全的历史基线不得据此自动删除。

研发源码升级批次：确定性的 `plan_sha256` 只标识变更内容，不是执行授权。支持批次合同的原生引擎可在独立、干净的 dev Git 工作区，基于已完成的 ready 预检及显式授权执行 `php scripts/scaffold-upgrade authorize --project-root=<APP> --plan=<ready-plan> --execution-id=exec_<32位小写hex> --confirm-plan-sha256=<sha256:...>`。原生入口在同一物理工作区锁内重新检查源内容、目标与冲突决议，固定 Git HEAD，并返回该批次不可覆盖的 `plan_path`；后续 apply、verify、recover 必须使用这一返回路径。批次号不进入 `plan_sha256`；原执行批次不得重放。仅上一相同计划已恢复、原备份内容和实际前镜像一致且重新取得授权时，才允许新批次执行。未知、失败未恢复或仍在执行的批次拒绝新授权。备份按 `backups/<candidate>/<execution_id>/` 独立保存，账本只追加；旧平铺备份仍可读取。源码恢复不等于运行实例或数据库恢复。只使用目标正式制品自带且支持本合同的原生引擎；旧制品不得手工覆盖脚本或通过清理账本实现重新执行。

### 模块 PHP 源码桥（本地开发）

在已安装依赖的开发 APP 源码根，通过 `python3 scripts/project-env --tools php run -- php scripts/module-dev link <module-key> [.env.name]` 启用一个模块的源码桥；默认使用 `server/.env`，必须是 development/debug 环境。`status` 只读，`reset` 恢复原 Composer 镜像，使用相同模块 key。切换时停止使用该包的长驻 PHP Worker，不与 Composer、模块采用或宿主升级并行；切换后新 PHP 请求/进程使用实际作者 PHP 源码，长驻进程按需刷新。前端继续使用已有 Vite 开发入口。

该入口只支持已登记、已锁、已安装且使用 `src/` PSR-4 的物理路径包，不接受包版本、依赖、autoload 声明或正式锁变化。原镜像暂存于同一 vendor 包的 `.peanut-module-dev/`，遇中断可由同一 key 的 `status`、`reset` 恢复；不覆盖未知路径。正式准备或采用前先 reset，按实际源变化走原生模块准备和发行链，现有 prepared-release 镜像验证仍拒绝链接或陈旧镜像。reset 不是发行，不撤销作者源码修改，不把旧镜像称为新版已采用。禁止在正式部署中使用源码桥。

### 业务模块 PHP 热联调

例如模块键 `custom.stock-entry`、源码目录 `server/app/modules/custom/stock_entry`、Composer 包 `custom/custom-stock-entry`。以实际锁中的键执行，路径和包名由脚本解析。以下命令在已安装的开发应用根目录运行（使用项目 PHP 环境）。

```sh
php scripts/module-dev status custom.stock-entry
php scripts/module-dev link custom.stock-entry
php scripts/module-dev status custom.stock-entry
# 修改该模块 src/ 的方法，用新请求验证
php scripts/module-dev reset custom.stock-entry
php scripts/module-dev status custom.stock-entry
```

预期依次看到 mirror、src_linked、mirror。若 Composer 开发依赖已把整个包链接到锁定源码，status 返回 package_linked，link 不叠加源码桥；reset 明确拒绝接管整包软链，应使用原 Composer 开发依赖流程恢复。reset 只恢复自身管理的原镜像，源码仍有改动时正式镜像检查应拒绝。脚手架维护者可运行 `python3 scripts/tests/module-dev-contract-test.py` 离线复现。

### 开发期复用最小授权

建议在 development 且 debug 开启的专用开发租户一次性准备测试套餐、测试角色和普通测试成员，复用已启用模块及既有数据范围。每次新增功能只处理变化项。先对照模块目录检查安装与租户启用情况，再由平台维护测试套餐的新增权益，由租户管理员给测试角色补对应功能和数据规则。用该成员重新进入页面，同时验证允许和拒绝样本。记录变更前的授权，验后撤回临时增量。禁止给生产环境加调试放行、直接写授权表或把新权限自动授予所有角色。

差量授权辅助默认关闭。仅在本地开发环境设置 `APP_ENV=development`、`APP_DEBUG=true`、`PEANUT_DEV_GRANT_ASSIST=enabled`，并显式配置 `PEANUT_DEV_GRANT_TENANT_ID`、`PEANUT_DEV_GRANT_PLAN_ID`、`PEANUT_DEV_GRANT_PLAN_CODE`、`PEANUT_DEV_GRANT_ROLE_ID`、`PEANUT_DEV_GRANT_ROLE_KEY` 为实际测试目标。套餐必须为已配置的有效套餐且仅关联该测试租户；角色必须为该租户的有效非内置角色。

使用现有平台套餐更新与租户角色授权 PUT 接口，保留正式登录及权限检查：请求带 `development_delta: true`，套餐提交 `id`、`tenant_id`、`menu_ids`，角色提交 `role_id` 和直接授权模式的 `node_keys` / `api_ids` 或旧模式的 `permission_keys`。只列本次需要的具体标识，不使用通配符。首次不带确认摘要，只返回 `missing`、`unavailable`、`next` 及 `confirm_sha256`；检查差量后提交相同请求并附该摘要与 `change_reason` 才会执行。授权快照变化时重新预览；不可分配项拒绝执行；无缺项不写入。套餐辅助仅处理现有套餐菜单权益，不替代其他许可维护；数据范围规则仍使用正式授权入口。验收后关闭开关，不提交环境配置。

### 按仓库限制库存单列表

以已依赖 Identity 的 `custom.stock-entry` 为例，先声明单据读取、仓库选择两项功能权限。以下对象的两个数组分别放入模块对应的目标类型、受保护资源目录文件，按模块现有 catalog 引用方式加载。

```json
{
  "target_types": [{
    "key": "custom.warehouse", "name": "仓库", "id_format": "integer-string",
    "resolver": "Custom\\Modules\\StockEntry\\WarehouseResolver",
    "catalog_provider": "Custom\\Modules\\StockEntry\\WarehouseCatalog"
  }],
  "protected_resources": [{
    "key": "custom.stock-entry", "name": "库存单", "ownership": "tenant_owned",
    "provider": "Custom\\Modules\\StockEntry\\WarehousePolicyProvider",
    "operations": [{
      "key": "list", "access_mode": "rule_filtered", "target_cardinality": "many_readable",
      "permission_match": "all", "audit_level": "deny",
      "permissions": ["custom.stock-entry.read"],
      "target_types": [{
        "target_role": "primary", "target_resource_key": "custom.warehouse",
        "input_mode": "explicit", "policy_selection_permission": "custom.warehouse.select"
      }],
      "conditions": [{"key": "core.specified_objects", "selector_resource_key": "custom.warehouse"}]
    }]
  }]
}
```

模块 Provider 实现 `DataPermissionModuleProvider`。下例使用 Core 的 Constraint、Provider、Runtime 命名空间。WarehouseResolver 实现 `ResourceTargetResolver`，按当前租户批量验证全部 ID 有效且可选，缺失或越权即拒绝。WarehouseCatalog 实现 `ResourceTargetCatalogProvider`，按当前租户和可见范围分页返回选项。两个类由仓库模块实现并导入。

```php
public function registerDataPermission(DataPermissionRuntimeRegistry $registry): void
{
    $registry->registerTargetResolver(WarehouseResolver::class, app(WarehouseResolver::class));
    $registry->registerTargetCatalogProvider(WarehouseCatalog::class, app(WarehouseCatalog::class));
    $registry->registerResourceProvider(WarehousePolicyProvider::class,
        new WarehousePolicyProvider(
            app(DepartmentHierarchyProvider::class),
            app(TargetSetMembershipProvider::class),
        ));
}

final readonly class WarehousePolicyProvider implements ResourcePolicyProvider
{
    private StandardResourcePolicyProvider $native;

    public function __construct(DepartmentHierarchyProvider $departments, TargetSetMembershipProvider $targetSets)
    {
        $this->native = new StandardResourcePolicyProvider(
            new ProviderColumnMap(new ColumnReference('s.tenant_id'),
                targetColumns: ['custom.warehouse' => new ColumnReference('s.warehouse_id')]),
            $departments,
            $targetSets,
        );
    }

    public function tenantConstraint(AuthorizationContext $context, ResourceOperation $operation): QueryConstraint
    {
        return $this->native->tenantConstraint($context, $operation);
    }

    public function requestedTargetConstraint(AuthorizationContext $context, ResourceOperation $operation, TypedResourceTargetCollection $targets): QueryConstraint
    {
        return $this->native->requestedTargetConstraint($context, $operation, $targets);
    }

    public function compilePredicate(AuthorizationContext $context, ResourceOperation $operation, EffectivePolicySet $policies): QueryConstraint
    {
        return $this->native->compilePredicate($context, $operation, $policies);
    }

    public function assertTargetsAllowed(AuthorizationContext $context, ResourceOperation $operation, TypedResourceTargetCollection $targets, EffectivePolicySet $policies): AuthorizationDecision
    {
        return $this->native->assertTargetsAllowed($context, $operation, $targets, $policies);
    }

    public function assertCreateAllowed(AuthorizationContext $context, ResourceOperation $operation, TypedResourceTargetCollection $targets, EffectivePolicySet $policies): AuthorizationDecision
    {
        return $this->native->assertCreateAllowed($context, $operation, $targets, $policies);
    }
}
```

将 WarehousePolicyProvider 放在模块独立类文件中；上述方法仅委托 Core，不重写授权语义。类型来自 DataPermission 的 Catalog、Context、Constraint、Decision、Policy、Provider、Target 命名空间。注册表按 provider 键共享，切勿用 StandardResourcePolicyProvider::class 作为多个资源的注册键。门店资源使用独立 StorePolicyProvider::class、custom.store 目标类型与 s.store_id 列映射，清单与注册键保持一致；两者可以在同一运行实例同时使用，不能相互覆盖。

策略管理员需要 `core.role.data-policy.manage`、读取和选择权限。通过正常角色数据策略入口配置 rules，条件组示例如下。

```json
[{"name":"华东仓","conditions":[{"condition_key":"core.specified_objects","target_set":{
  "name":"允许仓库","target_resource_key":"custom.warehouse","targets":[{"target_id":"101"}]
}}]}]
```

在业务服务中使用当前已验证的租户上下文、宿主的 DataPermissionEngine 和 ThinkPhpQueryConstraintApplier。保持别名一致，列表、总数、详情、导出都从带约束的查询派生。

```php
$query = Db::name('stock_entry')->alias('s');
$applier->apply($query, $engine->queryConstraint($tenant, 'custom.stock-entry', 'list'));
$total = (clone $query)->count();
$rows = $query->page($page, $pageSize)->select();
```

验收时同时注册仓库与门店，仅授予仓库 101、门店 202，分别确认本租户其他目标与其他租户相同编号目标均不可见；撤回其中一个资源规则不影响另一个资源。写操作需单独授权并验证目标。


### 重复提交与并发编辑

幂等与乐观锁是不同的契约。涉及资金、库存等不可重复业务命令时，由前端在一次逻辑提交开始生成幂等键；超时或网络失败重试须复用原键及原请求内容，明确的新操作使用新键。服务端通过 IdempotentCommandExecutor 在可信租户、操作类型和请求摘要下领取执行权，在同一业务事务内保存结果并完成；已完成请求重放结果，处理中或同键不同内容拒绝，不要仅依赖按钮 loading。保留业务唯一索引；不自动为所有 CRUD 写接口加幂等。

需要防止陈旧编辑覆盖时，为资源建立非负整数 revision 列，服务的 versionField() 返回该列；列表或详情投影、编辑请求验证与表单必须保留读取时的 revision。AbstractCrudService::edit 在同一事务内锁定已授权记录、核对旧版本并递增；收到 CRUD_VERSION_CONFLICT（409）时提示刷新并让用户确认，不自动用最新版本覆盖。状态、批量、删除等命令须单独定义是否要求调用方版本，不能将普通 edit 的版本契约视作其默认保护；其他写入该资源的路径也须维护相同 revision。未声明 versionField 的资源不具备该保护。

### 开发期后台任务消费

已安装并启用 `peanut.task` 的开发实例，在应用根目录执行 `php server/think crontab` 消费一轮。需要持续联调时，确认没有其他调度器，在单独终端运行（Ctrl+C 停止）：

```sh
sh scripts/serve-task-scheduler
```

此入口可以作为开发实例现有进程管理器的前台命令。单轮命令失败时会记录退出码，60 秒后自动再试。进程退出后可通过进程管理器重新启动。任务仍保存在数据库，过期租约到期后由后续轮次恢复。

此命令会调度整个实例，不只处理当前账号或租户。启动前核对开发库和任务副作用。即使租户没有定时任务，也会消费其已到执行时间的排队任务（含退避结束的重试），并恢复过期租约。无需逐条指定 `--job-key`。按租户在任务记录中核对状态、尝试次数和失败原因。

容器入口要区分：`deploy/docker/php-entrypoint.sh cron` 显式启用每 60 秒一轮的循环；当前根 Compose 引用的 `server/docker/compose.yaml` 使用另一套入口，默认不启用业务调度。不要重复启动消费者，也不要在安装或维护期间运行。

### MT 模块作者 Web 生成器

默认关闭。在已登记的专用源码开发 APP 中，操作者须明确确认数据库属于该开发 APP；生成器读取的是实例级表结构，不是普通租户级工具。仅在 `APP_ENV=development`、debug 开启、原生生成 APP 身份有效且无 server release identity 时，可通过 `server/config/peanut.local.php` 的 `module_author_generator` 配置显式选择一个受信任的开发身份：`enabled` 为布尔 true，`tenant_id`、`member_id`、`account_id` 为真实登录身份的三个正整数。不得把普通业务租户授权作为实例级开发授权。前端开发配置另须 `VITE_MODULE_AUTHOR_GENERATOR=true`，仅 Vite development serve 投影 `/dev-tools/code`；正式 build 和其他实例工具不受影响。原有 `core.generator.*` 接口授权继续生效，不自动授予套餐、角色或权限，不通过此入口恢复凭据。使用结束关闭显式配置；认证异常使用原有受控身份维护入口。

正式版应用也可明确选择本地快照模板做开发升级：CLI与原生引擎核对原正式来源及目标快照、Edition、profile和Workflow后，按同一三方计划采用。采用后来源如实记录为development；不手改旧baseline、不伪造Git祖先、不先重建应用。目标版本不得降低，模板载荷、文件冲突和恢复校验保留。

以下命令在完整产品 APP 根执行；先用 `peanut config` 选择已有本机工具，再通过 `scripts/project-env` 运行项目原生 Composer、pnpm/npm。源码生成不执行需要运行环境的 Composer hooks。`peanut module create` 是仅生成源码的入口，不要求 `.env`、数据库或已安装实例，也不启动运行服务。它使用 ThinkPHP 原生参数解析和同一个模块生成器，默认仅生成后端骨架；有管理端贡献时显式选择 `--client=admin-web`。`peanut module create --help` 可在配置运行环境前查看参数。检查、打包、安装等其他命令仍使用应用自己的运行环境和模块信任配置。命令存在不表示模块业务、迁移或客户端已验收。

```sh
peanut module create <vendor.module> --vendor=<vendor>
peanut module check <vendor.module>
peanut module compile
peanut module pack <vendor.module> --output=<absolute-release-path>/<name>.tar
```

迁移编号和迁移类名在同一应用组合内唯一。制包时检查待交付模块与作者工作区其他模块之间的冲突。安装和升级包在写入前还会对照目标应用的模块、宿主迁移和已执行账本；升级预案会提前报告冲突。已执行迁移保留原编号和类名，后续变化以新迁移交付。

源码 HTTP 请求只读取已编译模块注册表，不逐请求校验插件目录、编译声明或扫描 PHP 源码边界。`peanut module compile` 在 CLI 中校验锁定声明和后端模块并写入 ThinkPHP 原生 File 缓存，不运行迁移或访问业务数据库；缓存只含模块声明，不含租户、用户或权限快照。`think run` 启动前自动生成，直接使用 `php -S` 的调用方须先执行该命令。`peanut module lock --write` 同步刷新编译结果；锁文件、依赖身份或编译配置改变后，其他采用入口须重新执行 `peanut module compile`。缺失或输入不匹配时 HTTP 返回 503，不在请求中自动重编译。编译结果位于 `runtime/module-registry`，普通业务缓存清理不删除它；清空整个 runtime 后须重新编译。

Identity 升级若变更核心权限目录，升级完成后须在新的 CLI 进程执行 `peanut module sync --module=peanut.identity`，再执行 `peanut module compile`。PHP 已加载的类不能在同一进程内由新源码替换；升级进程中的目录同步可能仍读取旧权限目录。新进程同步通过原有目录生产链采用新定义；目录生成不授予成员或角色权限，已有租户权益仍由套餐/许可控制。

后端启动、安装和已锁模块治理使用同一解析器的 `forRuntime()`，仍核验锁结构、manifest 摘要与声明一致性、模块 key/路径/命名空间归属、PHP 包身份和后端模块合同；前端贡献保留声明及 npm 归属核对，不读取 web/platform 源码或 Node。完整源码的 canonical 摘要包含前端文件，只在源码创建、升级、锁生成及包采用等源码操作校验；普通构造解析器和 `forSourceUpgrade()` 保留完整文件核验，后端投影仍校验自身完整内容。不要为后端运行补挂前端目录，也不要将运行期模块编译当作前端构建或完整源码资格。

生成产品的 HTTP 版本展示只读取 development-runtime 的版本声明，不借展示入口重新校验整个源码与 vendor。该版本值不能作为安装、升级或部署准入证明；这些维护入口继续校验完整身份。配置了 `project.version` 时不再读取默认版本。

普通平台、租户 access token 认证从主库无锁读取当前会话及身份状态，不为正常读取锁住租户、账号和会话行。失效会话的撤销先在事务中加锁复核；刷新、登出、切换租户等写操作及既有事务内的认证继续使用加锁路径。租户后台 Login 与 Auth 中间件通过 ThinkPHP Request 内部存储传递一次已装载的身份，权限中间件消费后清除；身份不进入跨请求缓存。业务用例的 `decide()` 和授权操作仍重新核对当前身份，不复用这一中间件传递记录。

包作者通过可信渠道交付archive和SHA-256，不能把未知包旁自行计算的摘要当作可信来源。当消费者业务代码已经引用新版官方模块接口、旧版模块装配无法启动时，可先由应用部署 owner 使用 `peanut module adopt <archive> --sha256=<从官方可信渠道独立核实的SHA-256> --official-key=peanut.identity`（按真实模块 key 替换示例）执行无数据库源码采用。该显式身份绑定只接受 `peanut.*`／`official.*` 的 canonical repository-contents 制品；不能以包内自报的摘要、随意计算的摘要或 `--official-key` 本身证明官方发行来源。对于同版官方制品，原生采用器同时核对已有源码事务回执固定的发行包 SHA；即使源码内容相同，重新签名导致归档 SHA 不同仍拒绝。既有源码来自脚手架但尚无官方归档回执时，不将同版本归档标为已采用，应等正式下一版本或按官方生命周期选择正确路径。私有模块保留原 `adopt` 用法，官方来源必须由操作员另行核对发行渠道与固定SHA。采用只更新经过验证的模块源码与 `modules.lock`，保留事务恢复句柄，返回 `runtime_activation=not-verified`、`reconciliation_status=pending`，不声称数据库已迁移、已激活或租户获得授权。后续按原生 `module lock --write`（仅在声明确实需要重新派生时）、依赖准备、API生成／编译及 `reconcile --selected-installed=<key>` 的现行步骤完成生命周期；错误恢复使用原生 `peanut module adopt --recover`，不能重新下载并重放不明事务。

单包 `adopt` 用现有运行时声明解析旧锁，仍核对模块声明与 Composer 身份；锁内 npm／frontend 身份保持关联校验，但不重新验证未选模块的前端文件或整棵源码摘要。它允许未选模块保留已审开发修复，不证明这些旧文件仍等于原归档，也不重写它们的锁身份。入包始终执行完整归档、inventory、源码及 npm／frontend 字节验证。

选中模块仍默认核对其实际源码；存在本地差异时拒绝替换。只有操作者已审阅选中模块的完整写集、确认目标归档包含应保留的定制，或明确决定替换这些差异后，才在该次单包 `adopt` 增加 `--replace-local-source`。此选项不接受 composition 或 recovery，不绕过声明、Composer、来源 SHA、官方身份或同版本归档限制；它授权用已验证归档替换选中源码，不执行三方合并。原生事务保存实际旧目录的 before-image、锁前后摘要与 next.lock，支持原事务前向恢复；备份不代表定制仍在当前源码中。未选模块保持原样；恢复继续使用原事务的 `adopt --recover`，不重复选择替换。

`peanut module install <archive> --sha256=<trusted-64-hex>`是已知Standalone / multi-tenant实例的本地开发或调试Runtime安装入口；它不创建租户、开通TenantModule或授予RBAC。确需签名时，打包同时提供`--signing-key-id`和`--signing-secret-key-file`，安装可显式要求`--signature-key-id`；既有签名不被无条件忽略。生产模块交付仍走该版本支持的受控入口，不允许普通租户自行上传和运行PHP。

首次安装前可在应用的 `server` 目录执行原生只读预检：

```sh
php think module:install-package /absolute/module.tar --sha256=<trusted-64-hex> --dry-run
```

此入口沿用本地开发维护权限和实际安装器的归档、摘要、manifest、Edition、依赖图及源码校验，不要求应用数据库已经安装。解包使用进程临时目录并在成功或拒绝后清理，不创建模块源码、`modules.lock`、源码写锁、恢复 journal、运行目录或数据库记录，不同步目录、不执行 Provider、依赖安装或迁移。输出 JSON 固定归档/源码 SHA、模块版本与依赖顺序、目标文件清单、源码路径动作、锁当前摘要、迁移身份及 Kernel/Core 要求。缺依赖、错误 Edition、Kernel/Core/宿主能力不兼容、迁移来源冲突和未归属的不同目标内容均在产品状态写入前拒绝。安装执行在原有锁内重新使用相同源码预检规则，继续执行原生 Runtime 检查。

`source-preflight-ready` 只证明源码预检：`runtime.status=not-checked` 明确保留安装表、依赖 active/disabled 状态、迁移账本和备份的执行期检查。已锁源码不等于已安装或 active；需要替换旧源码的安装恢复返回 `runtime-recovery-check-required`，仅既有 failed/installing 恢复规则可在执行时批准。普通已安装模块应使用原生升级入口。首次应用建库、准备依赖/前端/API、执行迁移、激活和租户授权仍由各原生入口分别承担。CLI 对该新预检参数的转发与线上模块选择需由相应 CLI 版本提供，不能用旧版 CLI 的升级失败替代安装计划。

平台在套餐中勾选租户菜单，通过许可证为租户开通套餐。每张许可证有独立的生效时间、到期时间和状态，同一租户可同时持有多个套餐或同一套餐的多张许可证。普通成员可以使用的商业菜单取其角色菜单与租户所有有效许可证菜单并集的交集，同时受模块安装状态、菜单启用状态和接口绑定约束。平台可在租户套餐授权抽屉查看每张许可证的菜单树和合并结果。

Standalone 实例的部署 owner（应用 server 目录的本地系统 owner 或 root）通过 Identity 包内原生 CLI 维护其唯一 default 租户现有 application-default 套餐：

```sh
php server/app/modules/peanut/identity/bin/standalone-entitlements --application=<native-app-slug> --selection-file=/absolute/selection.json
```

selection.json 显式提供 `expected_plan_revision`、`expected_license_revision`、`api_ids`、`capability_keys` 和 `change_reason`。所选后台接口与独立操作须属于已部署并启用的模块，接口所需的独立操作也须在选择中。命令校验当前原生应用身份为 standalone，只替换该默认套餐的选择并推进授权 revision，保留现有许可证的 status、effective_at 和 expires_at，不创建或激活许可、不授予成员角色。多租户实例、其他租户、共享给其他租户的套餐和嵌套任务调用均拒绝。系统审计使用已有 nullable operator/account 投影，记录真实 local CLI uid、username、host、原因及前后值，不构造平台操作员身份。

以下动作彼此独立：

1. 发现源码不代表已经安装。
2. 安装模块包不代表给所有租户开通。
3. 给租户开通不代表给所有人员授权。
4. 人员授权不能绕过模块状态、Tenant Scope 或对象状态。
5. 停用默认保留数据，并分别处理新入口、在途任务和客户端贡献。
6. 升级不得覆盖实例秘密、自有模块或应用自定义区。

对外模块包应带版本化说明，至少覆盖输入输出、权限、正常与失败例子、迁移、重试、停用和升级边界。API metadata 与实现同批刷新，并运行 `./scripts/check-openapi`，确保删除接口时不残留旧 SDK 或文档条目。

PC 的 `pc/modules/<slug>/contribution.ts` 使用 Nuxt 原生页面、组件和 layout 注册；UniApp 的 `uniapp/src/modules/<slug>/contribution.ts` 由 Vite 构建入口生成正式 pages.json 与必要页面入口，业务源码只保留在模块中。Web 沿用既有 contribution 入口。各端依赖写在模块自己的 package.json，由原生 workspace 求解；宿主只保留自身依赖。默认生产锁不自动加入开发用 fixture。

## 作者与资格样本

`fixture.delivery-record` 与 `fixture.workflow-business` 是源码仓库的作者、生命周期、HTTP 边界、Generator 与 Workflow transport 资格样本。后端位于 `server/fixtures/modules/`，Web 位于 `web/tests/fixtures/modules/`；它们不属于默认生产模块，生产 Composer autoload、Web workspace 与模板发行不挂载这些目录。PHP 资格通过 `autoload-dev` 加载样本命名空间。

需要原生模块目录的作者或生命周期资格，应在其自有临时 APP 中把样本复制到对应 key 的 `server/app/modules/fixture/<name>` 和 `web/src/modules/fixture-<name>`，再调用既有原生入口；不要把样本放回 Code 源码的生产目录。样本清单中的前端入口保留这个原生目标布局。Generator 的资格输入同样位于独立临时 APP，显式传给 `GeneratorRenderService::render` 的 `sourceRoot`；正常 HTTP 与业务调用继续使用默认应用根，不能从表配置或请求参数提供根目录。预览仍仅返回 create/merge 结果，由资格调用者清理自己的临时 APP。

## 普通管理动作的写法

简单列表、详情和增删改可参考 `ArticleCateController`：声明 `$crudClass` 指向当前 App 已绑定的业务用例，`CRUD_VALIDATE` 指向校验器，再按动作声明 `CRUD_INPUT_FIELDS`。新增、修改和状态变更还必须分别声明 `CRUD_WRITABLE_FIELDS`；`id` 等定位字段是控制参数，不应作为可持久化字段。已接入字段声明的 Controller 漏写场景或可写声明会报配置错误，额外请求字段会被拒绝；未接入声明的旧 Controller 仍按受控迁移保留旧路径，不能把本约束视作全站写入保护。服务仍负责 Tenant Scope、对象归属、业务不变量和事务，不能只靠 Controller 字段投影保护内部调用。

分类模块的最小声明形态如下；实际字段、校验规则和授权由各模块决定：

```php
protected string $crudClass = ArticleCategoryAdministration::class;
protected const CRUD_VALIDATE = ArticleCateValidate::class;
protected const CRUD_INPUT_FIELDS = [
    'add' => ['name', 'is_show', 'sort'],
    'edit' => ['id', 'name', 'is_show', 'sort'],
];
protected const CRUD_WRITABLE_FIELDS = [
    'add' => ['name', 'is_show', 'sort'],
    'edit' => ['name', 'is_show', 'sort'],
];
```

需要软删除时，只有模块明确启用并登记回收、恢复、永久删除路由和权限后才开放相应动作；恢复要先检查冲突及关联，普通查询和导出仍保持租户过滤。订单、账本、支付等具有独立状态和补偿规则的操作应写明确业务用例，不套普通删除。

## 单模块交付与应用模块组合变化

`peanut module pack <module-key>` 生成该 Module 的独立制品，制品 key/版本与 Module 相同。`peanut module make` 的底层作者入口、清单与锁也只接受一个对应 Module；多功能产品通过原有 Module 依赖和应用选择组合，不再有物理多 Module Bundle。Core 仍为外部技术依赖，Code 根目录不保存 Core ZIP/TGZ；最终 APP 安装所需固定归档由独立发行输入生成。

发布前应先完成依赖准备，再使用既有 `reconcile --release-locked`：它以**已有 active 安装与目标锁的交集**选择采用范围，不限于初始基础模块；已有 Module 按版本和摘要保持或升级。目标锁中新出现或首装未选择、没有安装记录的 Module 不进入普通更新，也不进入 `--plan-only` 的安装计划；新增模块须显式使用原有 install，并先安装声明的必要依赖。已有 Module 更新所需的依赖若未安装或已停用，原依赖校验会拒绝，不能隐式补装或启用。已停用 Module 不会被发布自动启用；明确卸载后的记录在 `preserved_uninstalled` 返回，需要恢复时显式执行原有 install。仍安装的 Module 若被直接从目标锁删除，发布会报错，开发者须先通过正常退役流程确认依赖、数据和在途工作，不能以删除源码代替卸载。

此处只定义正常操作合同，不把只读计划、源码采用或页面200当作真实首次安装、迁移恢复及业务验收。模块专用应用和具体业务APP各自按实际使用范围验证。

## 数据库结构交付

删除自有表时，从 database.owned_tables 移出并声明 database.retired_tables，保留其原生历史迁移和删除迁移的归属。退役声明只允许所属模块的正式原生迁移文件引用，不要求该表存在，也不给业务代码或其他模块访问权；不能与当前表或其他模块的声明重复。

平台 HTTP 卸载沿已有 Ops 队列交给 CLI，提交后按任务状态确认结果。正常退役先将目标后端和客户端源码移入现有 quarantine，再撤销目标自己引入的 Composer require/path repository、开发 metapackage 及精确 workspace 路径；宿主依赖、其他模块节点和共享 workspace glob 保留，目标源码已不再被 glob 匹配。原生 Composer、pnpm/npm 更新锁和安装结果，重建受影响客户端并刷新编译登记后才完成退役。失败保留原确认计划和 quarantine 声明，沿同一入口继续，不重建业务数据。锁外但已有安装记录的旧模块，可从原 canonical 插件与模块声明停用、退役；不为清理而加入当前运行锁或激活其旧依赖。

模块在 module.json 的 `database.owned_tables` 声明自有表，以 `backend.migrations: "database/migrations"` 声明自己的 ThinkPHP 原生迁移。安装和升级按目标模块及其强依赖收集迁移，沿用原生数字顺序、执行器和单一账本；宿主尚未应用的迁移先由宿主原生入口处理。薄模板首次创建时不携带官方模块作者源码且 `modules.lock` 为空；应用按宿主版本化组合清单选择 mandatory/default/optional 根模块，由 CLI 与原生入口准备源码和依赖闭包后再安装迁移。已有表由其初始迁移核对并保留数据，不通过补写账本伪造执行。停用、卸载保留表、设置值、附件及迁移历史；清除业务数据需要单独明确授权。模块声明目录与必需静态默认由所属模块安装处理，租户级必需数据由真实租户初始化处理；应用组合初始化基础套餐与当前许可证，不以包安装成功代替租户权益或成员角色授权。

### 已准备的开发模块采用（无新增迁移）

在登记的 development/debug 本机维护入口，先按正式组合准备源码、Composer/workspace 依赖及生成 API 目录。显式选择现有资源登记的 `PEANUT_DEPLOYMENT_TARGET=local-development`、`PEANUT_DATABASE_CONSUMER=host`、`PEANUT_DATABASE_RESOURCE_ID`，运行 `peanut module reconcile --release-locked --prepared-release --development-prepared --plan-only`。只读计划的 `development_plan_sha256` 绑定登记数据库身份、源码依赖锁、API 目录与当前/目标模块身份。确有待采用组件时，先由维护者核对配对备份、恢复可行性和依赖，再以同一命令去掉 `--plan-only` 并传入 `--confirm-development-plan <digest>`。计划变化、非健康 active 状态、待执行宿主或模块迁移及缺表均拒绝该入口；不能替代完整升级、迁移或数据库恢复。无变更返回 unchanged，不写安装记录。写入异常应保留原回执并核对实际状态，不自动重试。
