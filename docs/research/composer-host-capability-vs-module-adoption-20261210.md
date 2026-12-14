# Peanut Admin 调研｜虚拟宿主能力通过，不等于模块已经采用

2026-12-10。仅核既有文档和已读版本声明。[模块开发与交付](../public/module-development.md)的例子写宿主提供 `peanut-admin/module-composition-host` 1.0.0；本轮读 `server/composer.json`，当前这份宿主声明提供 1.2.0，PHP Core 依赖另为 5.1.4。1.0.0 可是历史装配能力例，不据此判产品版本或宿主出错；评估要以实际目标对应的 Composer 声明为准。

[Composer 运行时文档](https://getcomposer.org/doc/07-runtime.md#installed-versions)明确：`isInstalled` 和 `satisfies` 对虚拟提供/替换可返回真，`getVersion` 或 `getReference` 对仅被提供或替换的名字可为 null。因此，能力门禁通过但没有同名实体包不是遗失，不能伪造安装路径、另加依赖或误判为装配完成。

在既有资格验收内增加纸面校验：A 宿主宣称 1.2.0，先检查模块的能力显式版本是否满足（版本范围与真实采用版本分开）；再核来源固定的模块包、原生锁、目标 Edition 和 Provider 实际已被激活并消费。这是三个不同证据。B 宿主较旧且缺能力，应由现有原生预检拒绝，不因业务应用版本相同直接通过。仅记录旁路审计建议；不改宿主源码、正式文档、发行或在途工作。

## 12 月 11 日补证｜缓存锁相同，不等于目标 PHP 真能启用模块

[Composer 官方缓存说明](https://getcomposer.org/doc/articles/caching.md)区分下载缓存与实际装配的 vendor；若保留 vendor，建议键绑定锁摘要、安装选项、PHP 和已启用扩展，不允许回退到仅按锁匹配的其他环境缓存。[CLI 检查](https://getcomposer.org/doc/03-cli.md#check-platform-reqs)明确排除 config.platform 模拟，默认核已安装包；--lock 只读锁依赖，在缺安装内容时不能用来证明已采用。两类证据还都不证明 Web/FPM 实际与构建 CLI 使用同一套扩展。

作为现有原生采用/恢复的候选验收：A、B 锁摘要相同，A 预热环境具有所需扩展，B 的实际 Web 运行进程没有。A 的缓存命中、锁检查通过不授予 B 已就绪；记录受检进程/运行身份和实有条件，只在原生消费入口确认 B 的能力与实际功能，失败时现有版本不被误报升级成功。不复制旧 vendor、不运行升级、不另造检查脚本。

## 12 月 11 日补证｜自动加载通过，也可能没检查扩展

[Composer platform-check 配置](https://getcomposer.org/doc/06-config.md#platform-check)默认 php-only，只核 PHP 版本；设为 true 也只验证扩展是否存在，不能证明版本符合，[运行时官方说明](https://getcomposer.org/doc/07-runtime.md#platform-check)对此有明确区分。false 时不生成并引入 platform check。健康页能带起 autoloader 和消费宿主真正满足模块所需扩展不是同一个验收结论。

纸面用例：新宿主 PHP 能加载 vendor，健康入口正常，但 Web/FPM 扩展版本不符或扩展缺失，原生功能没有通过。保存证据覆盖范围，区分仅启动、实际进程依赖、模块 Provider/功能消费；用对应正式运行入口查证，不把选项改为忽略、不重复装包掩盖。此次不改全局配置或升级现有实例。

## 12 月 11 日 07:00 勘误｜check-platform-reqs 的锁文件选项是 --lock

[Composer 官方 CLI](https://getcomposer.org/doc/03-cli.md#check-platform-reqs)：`check-platform-reqs --lock` 查锁文件，`--no-dev` 跳过开发包要求，和默认检查已安装包不同；不能把别的子命令使用的 `--locked` 搬到这里。纸面验收保留 `开发环境全部` 与 `生产制品仅运行依赖` 两套结论：若仅开发包要求的扩展不在交付宿主，确认实际部署不含该开发包才可用 `--no-dev`；若运行包也要求同一扩展，不能用此选项转绿。锁预检通过、安装目录与实际 Web/FPM 运行期另验，未执行现网升级。

## 12 月 11 日补证｜模块显示同版本，现场加载来源仍可能不同

[Composer 运行时文档](https://getcomposer.org/doc/07-runtime.md#installed-versions)在实际进程中区分 getPrettyVersion、getReference 和 getInstallPath；reference 可能无可取值，只描述包的源码或发布引用，不等于对磁盘内容验完整性。声明版本或锁一致不能证明实际去读了同一个目录，也不能证明业务模块已启用。

候选用例：两个 vendor 的模块都显示1.0.5-rc.1，A按锁为当前参考，B从另一运行根加载旧参考或没有参考。先从已登记的实际执行进程只读核根、加载路径、版本/参考，能核时再对制品摘要、安装后的原生模块状态及业务读回；没有 reference 就标不可用，不按同版本补成一致。不得将实际本地变更默认为官方发行，也不自动覆写 vendor。此次无运行变更。

## 12 月 11 日补证｜清单校验不证明制品或功能通过

[Composer validate 官方说明](https://getcomposer.org/doc/03-cli.md#validate)：若存在锁且未略过锁校验，validate 会检查锁与清单的一致性；`--check-lock` 可在 `config.lock` 关闭时仍检查锁是否最新。它并不把缺失的锁变成已交付的锁，也不证明压缩包或实际安装根正确。纸面用例：导出只含 composer.json 却漏了约定必须交付的 lock；即使清单语法无误，制品检查仍应按文件清单认定未达标。复用现有制品清单与原生采用回执，分记清单、锁、制品、实际消费；不新增脚本或运行升级。

## 12 月 11 日补证｜权威类表不自动发现构建后新类

[Composer 官方自动加载优化](https://getcomposer.org/doc/articles/autoloader-optimization.md#optimization-level-2-a-authoritative-class-maps)区分普通优化与 authoritative 模式：后者一旦类名不在类表里就不再按 PSR-4 查找。只在部署后生成且依赖 Composer 发现的新类存在这个边界；框架显式加载的类、普通类表优化不应据此误判。它与 Composer 锁确有同名软件包、模块能安装是独立问题。

现有生成器/模块的候选原生验收：以两个公开业务动作分别加载制品内已生成类、采用后首次创建的业务类，在与交付目标一致的自动加载配置下观察。首页正常或前者通过不能代替后者。若真有差异，先查写入时序、实际加载路径及正式生成入口，记录已打包与运行生成需要的策略；不建议全局关闭优化掩盖问题。未读取或修改环境配置，未执行采用或生成。

## 12月11日 20:00｜共用库的锁不能替代应用发行包里的锁

复读[Composer 库发布指南](https://getcomposer.org/doc/02-libraries.md)：库自己的 lock 可用于库开发时的可复现工作，对依赖该库的下游不生效；作为项目根安装时才以该根锁为依据。因此依赖库压缩包排除 lock 和应用运行制品漏锁是两类问题，不用相同规则判断。仅用日志或源码目录看到 lock，不能代替检查最终发行包。

纸面验收：同一官方模块被两个宿主消费。模块代码版本相同，但应用版本允许的依赖范围或根锁不同。各自读取正式包内根 lock、实际解析和消费回执；禁止借另一个应用的锁代替，也不要求 Core/官方库单靠自身 lock 固定所有下游。未改配置或发行包，无真实安装试跑。

## 12月11日 22:30｜应用根包缺少 Git 历史，版本推断不等于发行身份

复读 [Composer 根包依赖排障](https://getcomposer.org/doc/articles/troubleshooting.md#dependencies-on-the-root-package) 与 [版本和约束](https://getcomposer.org/doc/articles/versions.md)：当依赖反向要求根包版本时，浅克隆或归档没有足够Git信息，Composer 可能无法正确推断版本。别名是开发版本表达，不是正式 tag；即使一次环境下依赖能解析，也不证明该制品来源或正式发布。

纸面验收：同一预期标签的两个输入，一个在完整签发仓库，另一个是无 .git 的归档。若涉及根包反向约束，记录官方制品版本、真实构建输入和解析结果；只用原生定义并核对真实版本，不以任意覆盖变量伪造更高根版本让依赖过关。未改配置、未执行包构建。

## 12月12日01:00｜锁定制品可复现，不等于依赖合规已经检查

[Composer CLI](https://getcomposer.org/doc/03-cli.md#audit)区分审计已安装依赖与用 --locked 审计锁文件；[策略文档](https://getcomposer.org/doc/06-config.md#policy)区分解析时拦截、审计时如何报告和策略被禁用。新候选依赖在解算时受限，不证明旧锁已重新审核；即使审计进程返回0，也须看自身实际工具版本、策略和报告是否真的执行，而非只读退出码。

纸面验收：应用 A、B 使用相同模块版本但各自的锁不同；只在 A 的开发树做过检查，不能代替 B 的正式制品。各自按原生发行流程保留最终根锁与检查范围、有效策略和报告（含未执行原因），发现缺证先标待核，不改锁、不修改规则让门槛消失。没有运行审计、安装、发布或真实环境检查。

## 12月12日03:30｜锁定了依赖版本，不等于允许该安装行为或已完成初始化

[Composer 配置](https://getcomposer.org/doc/06-config.md#allow-plugins)的 allow-plugins 管的是获准运行的 Composer 插件；[Scripts 文档](https://getcomposer.org/doc/articles/scripts.md)说明 Maven 式的依赖自定义脚本并不自动随包递归执行，Composer 执行的是根包定义的脚本。根包脚本还可能调用依赖提供的代码，不能仅凭插件名单判断整个生命周期的运行内容。既有产品层级不变：底座合成、模块被宿主采用、模块在目标实例开通有分别的证据。

纸面验收：A 和 B 使用同一锁，但 A 允许指定插件且注册了宿主初始化脚本，B 只有依赖包到位；B 不可继承 A 的采用或初始化回执。独立记录预期插件/根脚本、触发时机、是否被跳过、目标宿主结果；不放开全局许可，不以仅下载成功判断应用初始化。未核真实配置、未运行脚本、未安装或发布。

## 12月12日06:30｜开发环境能自动加载，不等于正式制品包含该依赖

[Composer CLI](https://getcomposer.org/doc/03-cli.md#install-i)的 --no-dev 同时省略根 require-dev 依赖与 autoload-dev 规则；[Scripts 说明](https://getcomposer.org/doc/articles/scripts.md)还分别定义同次安装的 COMPOSER_DEV_MODE。正式制品是否加载必要代码，不能借开发目录 vendor、测试自加载或依赖模块本身的开发列表证明。

纸面验收：宿主开发环境的正式模块可加载，但清单中一个正式请求会调用的辅助类只在 autoload-dev。应在原生制品、目标 Edition 最小合法组合下按实际运行入口取证，分别记录发行依赖、生产自动加载与模块激活/消费；不要把测试工具一并塞进正式制品让绿灯。若确属生产依赖，用既有归属规则判断由 Core、Scaffold、Module 或业务应用声明；不在本次研究改代码、锁文件、构建或安装。

## 12月12日补证｜Web Core 正式发行后，脚手架 5.1.30 的模板也已单独发布

[正式 Release v5.1.30](https://github.com/peanut-business/peanut-admin-code/releases/tag/v5.1.30)于北京时间12月12日09:09发布，标签源码为 75fdc971c2ffe0062e3abe759e1fc6c42e6a6351。六个正式 Web Core 包锁定 5.1.4，PHP Core 保持 5.1.4；Release 分列单租户、多租户模板、清单与 SHA-256。两个 5.1.4 属于不同的包与发行记录；5.1.30 是 Scaffold 版本，不是业务应用版本。

[模板资格运行](https://github.com/peanut-business/peanut-admin-code/actions/runs/48815466203)与[发布运行](https://github.com/peanut-business/peanut-admin-code/actions/runs/48910795488/job/150425347351)分立。发布 job 已核为成功：读取原资格产物，校验候选及模板原字节，不重建，发布原生模板；该发布运行的 templates 和 Full CI job 明确跳过，不能合计成全套 CI 已通过。只确认正式发布及该次校验，不代替业务应用锁和运行版本回读；空库首装、现有应用采用及生产升级本次均未验证或执行。

## 12月12日18:00｜GitHub 自动源码包不是已资格审查的脚手架模板

[GitHub 发布完整性文档](https://docs.github.com/en/code-security/how-tos/secure-your-supply-chain/secure-your-dependencies/verify-release-integrity)区分发布标记、发布所附文件与按请求生成的源码 ZIP/TAR；后者不适用其发布附件核对方法。[v5.1.30 发布页](https://github.com/peanut-business/peanut-admin-code/releases/tag/v5.1.30)本身也分列自动源码包与上传的 ST/MT 模板及清单。这不证明项目已经启用 GitHub 发布不可变设置，也不替代模板自己的摘要、资格回执与业务运行验收。

纸面验收：下载自同一个发布页的文件，标签相同但实际拿到的是源码快照或另一租户版模板；即使可解压，交付预检也应根据 Edition、正式附件、独立清单及摘要拒绝错包，不在现有应用试装来猜版本。若正式附件缺失，保留阻塞，不用重打包替代已核资格的字节。未改发布设置、未重建、未验证实际安装。

## 12月13日05:30｜正式 Scaffold v5.1.35 已有 ST/MT 制品，采用状态另核

[正式发布页](https://github.com/peanut-business/peanut-admin-code/releases/tag/v5.1.35)列注释标签指向 fc11d7c1c254957923b071741165cad04fc1479c、独立 ST/MT 模板、各模板摘要和发布清单；[实际附件列表](https://github.com/peanut-business/peanut-admin-code/releases/expanded_assets/v5.1.35)另列 SBOM、许可及第三方声明。正式附件已列出，不代表现有固定 MT 或 Module 已采用；采用时按目标登记的 Edition、制品摘要及主机实际版本确认。本批未下载验字节、未复跑资格、未安装或测试。
