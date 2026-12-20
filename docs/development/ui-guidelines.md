# 管理界面设计与开发准则

查找组件、可定制插槽和完整列表组合示例，参见[管理端组件](ui-components.md)。

本准则适用于管理端及模块页面，也是 Agent 修改 UI 前的必读入口。目标是清晰、舒展、克制的企业界面：用信息顺序、对齐、留白和规律的颜色建立层次。

## 设计参考与组件边界

管理端 Web 的 Vue 模板由 Vite 按需引入 Element Plus 组件，宿主保留全局样式和 `v-loading`。动态组件、渲染函数和服务调用应显式导入所需组件或服务，不依赖全量注册。

参考蚂蚁集团 Ant Design 的[价值观](https://ant.design/docs/spec/values)、[布局](https://ant.design/docs/spec/layout)、[色彩](https://ant.design/docs/spec/colors)、[字体](https://ant.design/docs/spec/font)（查阅：2026-11-08；参考项目 MIT 许可）。借鉴空间节奏、语义色和排版原则；下述参数属于 Peanut 项目约定，不是 Ant 原文。

管理框架配置另参考 [Vue Vben Admin 的 preferences](https://github.com/vbenjs/vue-vben-admin/blob/main/packages/%40core/preferences/src/config.ts)（2026-11-08 查阅，MIT）：布局、导航、主题和标签缓存分别配置。采用其职责分离思路，不复制整套配置、组件、状态管理或依赖；Peanut 的实际入口仍是下文现有 Shell、Page 和 Element Plus 合同。折叠图标栏与子菜单浮层沿用 [Element Plus Menu](https://element-plus.org/en-US/component/menu.html) 的 collapse / SubMenu 能力；不为收缩模式重建菜单数据或独立Popover导航。

内容区域参考 MIT 许可的 ng-alain／Delon：[Page Header](https://github.com/ng-alain/delon/blob/master/packages/abc/page-header/index.zh-CN.md)、[页头组合源码](https://github.com/ng-alain/delon/blob/master/packages/abc/page-header/page-header.component.ts)、[页头表面和响应式样式](https://github.com/ng-alain/delon/blob/master/packages/abc/page-header/style/index.less)、[查询表格示例](https://github.com/ng-alain/ng-alain/blob/master/src/app/routes/pro/list/table-list/table-list.component.html)、[ST表格](https://github.com/ng-alain/delon/blob/master/packages/abc/st/index.zh-CN.md)、[Schema表单](https://github.com/ng-alain/delon/blob/master/packages/form/docs/schema.zh-CN.md)（2026-11-08查阅）。借鉴区域组合及数据规则与呈现配置分离，不引入Angular、Delon、Ant组件或通用页面引擎。ng-alain允许Page Header包含面包屑；Peanut已由Shell顶栏提供，因此内容页不重复采用该部分。

**继续使用 Vue、Element Plus 和现有 PageContent / PageHeader / PageToolbar。** 不引入 Ant 组件、CSS reset、第二套主题或 Schema 页面引擎。Element Plus 拥有控件交互、尺寸及状态；Web Core 拥有无业务组件和 Shell 主题合同；Code 拥有应用视觉装配与官方业务样板；模块拥有业务内容及局部样式。

管理端默认样式在 `web/src/assets/style/global.less`，Platform 默认在 `platform/src/style.css`。只给明确采用 Page 类的区域和已有 `.general-card` 设置公共样式。两个客户端分别在默认样式后加载应用自有的 `web/src/assets/style/application.less` 和 `platform/src/application.css`，原生模板升级保留应用修改。页面用业务 class 标记需要的局部覆盖，统一写入应用样式文件。通过 `--pa-table-header-bg`、`--pa-table-row-hover-bg` 和 `--pa-table-section-border` 覆盖表头、悬停和分隔线。沿用界面主题变量，避免全局覆盖 `.el-*` 或用 `!important` 抢占定制。旧默认中与 Shell 冲突的固定位置及重复内边距在原处修正。

公共视觉规则集中维护在本准则及既有公共装配入口，不散落复制到业务页面或模块。页面样式只表达业务结构和必要的局部布局，不重复定义公共颜色、标题、间距或卡片规则；新模块优先采用现有 Page 组件，并沿用 Element Plus 语义 tokens。应用品牌与主题 override 保留，由原生三方审阅处理。

应用品牌输入保留在应用自有 `server/config/brand.json`，派生客户端品牌及公共可选默认值统一由现有 `scripts/sync-brand-assets.mjs` 生成。Web构建和类型检查先调用该入口；不在页面Store复制默认值、不要求覆盖应用品牌文件来补新字段。更改生成链后，须在真实生成应用中运行受影响入口，不能只用Code自带品牌配置的构建代替。

参考 [ng-alain 样式工具类](https://ng-alain.com/theme/tools/zh)与[全局参数](https://ng-alain.com/theme/global/zh)，两个后台从同一份 `web/src/assets/style/admin-foundation.css` 加载字号、行高、页面圆角及六档间距。xs / sm / md / lg / xl / xxl 对应 4 / 8 / 16 / 24 / 32 / 48px。使用 `p-*`、`m-*`、`gap-*`，横向和纵向可用 `px-*`、`py-*`、`mx-*`、`my-*`；`p-page` 使用 Shell 的页面留白，`text-secondary` 使用主题的次要文字色。共享规则适用于页头、表格和分页器。后台原有样式与应用覆盖入口可以继续用 Less 或 CSS 编写各自的规则。

`admin-palette.ts` 提供共享配色，平台与管理员后台默认使用企业配色。默认布局由同一个 WorkspaceShell 负责，顶栏和侧栏分别使用 `header` 与 `sidebar` 插槽，主区按密度控制留白与滚动。平台顶栏深蓝是实例平台的辨识标记，可在平台应用样式中覆盖 `--pa-platform-header-bg`。登录、租户邀请和无导航的结果页面使用 `pa-blank-layout`；居中页面可组合 `pa-blank-layout--centered`，登录表单使用 `pa-auth-card`。

页面相邻卡片由 `pa-page-stack` 或 `pa-list-page` 的 gap 排列。查询分隔线的上下各留 16px，结果工具栏最小高 40px，提示与操作均垂直居中。表格分页在页面内容区默认靠右，窄屏允许换行。页面设置的页签与内容共用一张卡片，位于独立页头下方。

## 前端复用与组合边界

业务模块、UI 组件和 Composable 可以组合使用：模块负责业务交付与启停，组件负责呈现，Composable 负责可复用状态和交互。一个业务模块可提供多个页面和组件，不因复用一个表格或请求状态就创建新的业务模块。

| 能力 | 现有归属与入口 | 采用方式 |
| --- | --- | --- |
| 框架中立 HTTP / 会话 / 错误合同 | Web Core `@peanut-admin/client` | 传入应用配置和平台 transport，不引用业务 SDK |
| 异步列表、CRUD 表单、取消与活动域 | Web Core `@peanut-admin/vue`；宿主 `web/src/hooks/useCrudTable/useCrudModal` | 宿主薄封装注入标签活动域；业务提供 loader/save 与类型 |
| 无业务状态、Page / Shell、主题合同 | Web Core `@peanut-admin/ui-vue` | 用 props、slots 和主题输入组合；应用保留品牌覆盖 |
| 表格、列设置、常用视图与应用呈现 | Code `web/src/components/crud/`、`web/src/core/runtime.ts`、Platform presentation | 复用共享组件；复杂树形或编辑工作区保留领域交互，不强套普通 CRUD |
| 业务页面、业务组件及模块 SDK | 所属模块声明的前端贡献根 | 与模块内容、版本、依赖及权限一起发行；共享底层能力来自固定 Core 包 |
| Web / PC / UniApp 组装 | `modules.lock`、模块 frontend entry 与各端原生 adapter | Web 使用显式贡献；PC 接 Nuxt module；UniApp 在构建时生成受保护页面，入口冲突明确拒绝 |

列表消费者同时接入 loading、数据、分页与 error。`CrudPage` 的可选 error 和 retry 复用原有列表状态：初次失败显示失败与重试，刷新失败保留旧行并说明数据未刷新，成功空结果才显示空态。重试沿原 loader 和当前查询/页码，不另建请求或缓存机制；全局错误提示仍按原拦截器处理，取消请求不显示失败。

本轮固定源码对照为 [Vben v5.7.0](https://github.com/vbenjs/vue-vben-admin/tree/63a38dce49ba109f61607994e21ba921d8e970e9) 的 Core / effects / app adapter 分层、[vue-pure-admin v7.0.0](https://github.com/pure-admin/vue-pure-admin/tree/b8177a202dceb1412d3bf56f3d15483dc1606c9c) 的业务 hook 与表格工具组合，以及 [Nuxt v4.6.4](https://github.com/nuxt/nuxt/tree/b9a6b687018a87db72832620beec55bf46abd623) 的组件 / Composable / layer 扩展。可复用包与应用适配分开、扩展优先级明确、有状态逻辑可单独验证，是采用的原则；实际运行栈和权限继续由上述既有入口负责。Nuxt Layers 的覆盖规则适用于 Nuxt 应用，不替代所有端的模块锁或原生三方模板升级。

## 色彩与主题

| 用途 | 唯一现有入口 | 使用约定 |
| --- | --- | --- |
| 品牌、链接、主操作 | `--el-color-primary`，来自 Shell theme / 应用 themeColor | 沿用应用品牌蓝色或自定义品牌；每个操作区域一个视觉主操作 |
| 成功、警告、危险、信息 | `--el-color-success/warning/danger/info` | 只表达对应含义，状态配文字或图标，不只靠颜色 |
| 页面、面板、浮层 | `--el-bg-color-page`、`--el-bg-color`、`--el-bg-color-overlay` | 中性背景与内容表面区分；普通卡片不用常驻重投影 |
| 标题、正文、说明 | `--el-text-color-primary/regular/secondary` | 标题最强，正文清楚，说明低一级；禁用色不作正文 |
| 分隔、悬停 | `--el-border-color-lighter`、`--el-fill-color-light` | 优先横向分隔与留白，不在每层重复边框 |

不得硬编码白色背景、灰色正文或状态色。深色模式与品牌覆盖复用 `ShellThemeInput.colors/tokens` 及应用原有配置，不另存一份颜色真值。弹窗、下拉等 Teleport 内容须核实际主题作用域，不能只检查 Shell 内的样式。不得为统一视觉重置应用主题、菜单或权限。

应用装配的配色预设集中在现有 `layout/shell-presets.ts`：通用商务蓝、科技协作靛、绿色运营绿。每套同时定义五种语义色及浅／深色中性表面；它们是 Peanut 的场景选择，不宣称是第三方官方色表。页面设置可切换应用允许的预设并调整主色、成功、警告、危险、信息色；中性色由预设或应用主题统一拥有，页面不另设颜色。切换预设清除个人手动颜色，恢复颜色则回到当前预设／应用默认；选择与手动语义色沿现有 localStorage 合同保存，不写入角色或业务设置。

应用 `shellPresentation.theme.colors/tokens` 的固定覆盖优先，设置页对固定语义色只读；`shellUserOptions.colorPresets` 限制可选预设。复制设置输出可用于原有应用设置入口的预设与语义色值。既有应用未显式选择配色预设时保留原主色；默认设置、个人选择、固定应用品牌的职责不能混用。不要把颜色选择当成无障碍资格，状态必须保留文字／图标，定制后应核实际可读性。

## 空间与排版

- 采用 4px 基础间距。桌面分区和面板内边距沿 Shell spacing（紧凑12px、舒适20px、宽松28px），字段/操作组沿 Shell gap（8/12/16px）；390px下分区12–16px、面板14–16px。不叠加 Shell 与整页 padding。采用 `.pa-page-stack` 时由其 gap 统一分区间距，直接子区域不再叠加旧上下 margin；修正限定在实际采用的结构，保留其他业务布局。
- 密度分为紧凑、舒适、宽松，由 Web Core 的同一 Shell theme 计算控件高度与空间变量，顶栏依次48／56／64px；页面消费变量，不自建密度开关。应用可限制允许选项；用户选择不改应用自有主题或权限。查询区独立保持紧凑28px控件，编辑表单继续沿所选密度。
- Element Plus当前编译样式的默认button／select高度不随`--el-component-size`变化；Page页头操作、筛选及分组表单在global.less集中适配默认尺寸，保留显式small／large与link／text行为。依据[官方主题说明](https://element-plus.org/en-US/guide/theming)，只在已采用的Page区域覆盖所需BEM样式，不扩大到全局控件，不以新主题库或逐页补丁处理错位。
- 页面标题20px/30px、600字重，窄屏18px/27px；分组标题16–18px；正文沿用系统字体14px/22px，说明13px/22px。标题与说明组成一个文本组，主操作与该组垂直居中；页面名称、创建和筛选文案使用同一业务称谓。通常保留三个文本层级，数字按列对齐。
- 单一 h1，标题左对齐，主操作在右侧且可换行。独立内容卡片圆角8px、轻边框和统一轻投影，卡片标题区沿主题extra-light填充；嵌套字段或分组不叠投影。浮层保留 Element Plus 默认投影。
- “大气”来自层次、对齐和内容节奏；不靠巨型按钮、装饰图标或虚构数据填满面板。密集页可用既有 compact 密度，画布/编辑器保留实际任务空间。

## 五类页面模式

| 模式 | 必需结构 | 重点 |
| --- | --- | --- |
| 列表 | PageContent → PageHeader标题/主操作 → PageToolbar筛选 → 数据 → 分页 | 默认横向分隔；核心列足够宽，次要长值可省略并提供完整查看；多列表格内部横滚，页面整体不横滚 |
| 详情 | 标题/状态 → 摘要 → 字段分组 → 关联信息/历史 | 业务字段可扫描，不能默认退化为JSON；任务诊断可展示技术明细 |
| 表单 | 标题 → 字段分组 → 校验 → 取消/保存 | 标签、必填、只读和错误清楚；普通编辑宽约640–800px，复杂任务另定；保留 pending 与权限 |
| 工作台 | 标题/刷新 → 关键状态 → 指标/待办 → 入口 | 仅展示真实数据；演示或不可用状态明确标识 |
| 复杂工作区 | 标题/工具 → 画布/编辑区 → 属性/检查 | 保留独立分栏与滚动；窄屏工具换行、侧栏按真实能力切换；不强套列表卡片 |

PageHeader 标题插槽包含 h1；PageToolbar 使用准确的本地化 label。Shell 面包屑从带图标的首页开始，手机端显示在内容区上方。业务页复用现有导航；移除旧面包屑时须核对页面仍有可见标题，不能用隐藏路径代替页头。优先用 Element Plus 表格、表单、描述、空态、弹窗及已有领域组件。

面包屑优先使用当前可见菜单的层级与名称；菜单是授权后的导航来源，路由元数据是无菜单页面的回退。面包屑放在桌面顶栏折叠按钮之后，说明当前位置；内容区不再占一行重复路径。多页签是独立的工作区导航，位于顶栏之下、内容标题之前，启用时独占44px表面，保留横向滚动与明确活动态。窄屏隐藏顶栏路径，用页面单h1保留当前任务名称；菜单使用触控抽屉。列表按下文固定区域组织，查询标签与控件行内对齐，查询/重置属于筛选，导出属于结果操作；通用排版集中在 `global.less`，不复制到各模块。分组平铺菜单保留清楚的组标题、条目缩进和选中状态，不把多级条目挤成连续文字。

导航外观只在公共 menu/tab-bar 组件维护：分组标题为12px次级文字、不显示入口图标；根级直达入口与组内入口按层级对齐，宽松模式统一44px行高、组间16px，活动项使用主色浅底。尊重应用菜单数据及顺序，不靠改菜单或权限实现视觉排序。桌面Logo区宽度与侧栏共用同一宽度变量，折叠为图标时两者同时收缩；折叠按钮紧跟Logo区，不放侧栏底部。收缩的分组使用Element Plus原生SubMenu浮层，支持悬停二级菜单，不将分组标题简单隐藏后丢失入口。多页签采用轻量下划线与浅主色活动态，独立导航条不套额外卡片；内容区单h1及主操作对齐，普通宽松页保留28px四周留白。

租户套餐摘要仅在工作台展示，不在 Shell 或普通内容页重复挂载。展示位置和授权执行相互独立，移除摘要不改变许可证、模块权益与接口鉴权。

标签栏分为固定首项、中间工作项滚动区、右侧固定管理按钮。首项沿已有工作台路由且不可关闭；中间独立横滚，左右两端不随滚动消失。右侧使用明确的菜单图标，提供可点击／键盘可达的Element Plus下拉菜单，列出全部已打开页面并标识当前页，桌面可从中切换滚动区外的页面；列表过长在浮层内滚动。管理动作复用各标签右键菜单的同一处理器；首项仍不能关闭。

标签身份参考MIT许可的[Vben tabbar](https://github.com/vbenjs/vue-vben-admin/blob/main/packages/stores/src/modules/tabbar.ts)与[Soybean tab shared](https://github.com/soybeanjs/soybean-admin/blob/main/src/store/modules/tab/shared.ts)（2026-11-08查阅）。两者都将工作项身份与实际导航URL分开；Vben支持`meta.fullPathKey: false`按路径复用，Soybean默认按路径、显式multiTab才按参数多开。Peanut采用Vben这项配置，内置工作台及成员／部门／角色／岗位列表设`fullPathKey: false`，query或hash变化更新原标签的完整URL，不再创建同名标签，也不加序号掩盖问题。自定义业务页不配置时继续按fullPath多开，避免升级时合并应用原有参数工作区；确需多开的业务应提供有意义的页面标题。

滚动及工具入口另核对[Vben固定源码的标签栏](https://github.com/vbenjs/vue-vben-admin/blob/53b47f8ce99ecea11aa04c9c876a2f18c479838f/packages/%40core/ui-kit/layout-ui/src/components/layout-tabbar.vue)和[Soybean固定源码的标签栏](https://github.com/soybeanjs/soybean-admin/blob/d2dfefd757e37d8d6077ea1cea6181fb628d6097/src/layouts/modules/global-tab/index.vue)。借鉴活动项定位、横向滚动和工具入口的职责，不引入其布局包、BetterScroll或整套状态体系。

公开`getTabKey`由Web Core提供，去重、活动态、KeepAlive、关闭与重新加载共用同一键，实际跳转始终使用完整URL。Code现有TabBar负责固定区和滚动，TabItem负责标签呈现，TabBarMenu共用右键／右侧菜单及关闭、刷新处理器，关闭图标通过其slot调用同一动作；页面不复制标签状态或菜单实现。溢出时提供左右滚动按钮，边界禁用，同时保留原生横滚；右侧使用更多操作图标，其下拉仍列出已打开页面。标签图标取同一授权菜单条目，缺省时使用路由元数据；解析由菜单和标签共用的menu-icons维护，不复制映射。不要把图标或标题当作标签身份。不得删除业务参数来消除标签。菜单激活跟随实际路由而非点击事件。切换保留已缓存页面的本地状态；关闭标签清除对应工作项的缓存，不连带清除其他工作项。浏览器刷新、退出及业务编辑器的未保存恢复另按各自合同处理，不能把KeepAlive宣称为持久草稿。

## 整体区域与设置职责

| 区域 | 固定职责 | 禁止混入 |
| --- | --- | --- |
| 品牌区 | 应用Logo与名称；宽度和侧栏同步 | 页面标题、业务操作 |
| 顶部工具区 | Logo后折叠控制、桌面面包屑、搜索与全局设置、用户入口 | 查询条件、页面创建／保存按钮 |
| 侧栏主导航 | 授权后的真实菜单，分组弱化；子项相对根入口轻缩进 | 套餐、重复账户入口、页面说明 |
| 侧栏辅助区 | 固定底部辅助菜单：页面设置、授权信息、最后关于应用；已有贡献槽 | 第二套主导航或无实际目标的帮助链接 |
| 标签区 | 已打开页面与工作项切换、溢出滚动、统一管理菜单 | 筛选值、重复页面标题说明 |
| 页头区 | 独立主题表面、底部分隔；单 h1、标题下一句任务说明、右侧页面主操作 | 再放面包屑、查询控件或嵌套卡片 |
| 内容区 | 下文九类职责按实际页面组合；统一内边距和面板节奏 | 再叠整页padding或额外导航壳 |
| 浮层区 | Element Plus的弹窗／抽屉／下拉；继承应用主题，正文有界滚动 | 另一套颜色、遮挡操作区的整窗滚动 |

根 PageContent 的第一个 PageHeader 沿用同一组件。普通列表使用 `pa-list-page`，独立页头下方放内容卡片。属于同一结果集的查询、操作、表格和分页放在同一张卡片内。具有独立职责的内容可分卡。页头与卡片的间距桌面 16px、窄屏 12px，内部共用 Shell 的 `--pa-page-inset`。主标题桌面 20px、窄屏 18px，行高为字号的 1.5 倍。结果标题 16px，正文以 14px / 22px 为基准。

顶栏、根页头、侧栏、独立内容面板的轻阴影分别消费 Web Core `--pa-shell-header-shadow`、`--pa-shell-page-header-shadow`、`--pa-shell-sidebar-shadow`、`--pa-shell-panel-shadow`，由当前主题生成并允许应用 token 覆盖。根页头使用主题表面色。标题与说明放左侧，操作与标题顶部对齐，设置页签与正文共用页头下方的内容卡片。分隔沿 Element Plus extra-light 边框；不在嵌套卡片、每层菜单和每个字段重复投影。层次由背景、独立表面、轻投影和留白共同表达。

页面配置复用既有Block分组组件：外观负责预设／主题／品牌色／密度；布局与导航负责布局／导航方式／既有菜单来源及宽度；区域显示负责顶栏／侧栏／页脚／标签；辅助功能保留已有色弱选项。统一使用应用允许选项与固定品牌优先级，不新增一套配置存储。抽屉桌面400px、窄屏不超过100vw，主体滚动、关闭和复制操作固定在底部；哪些选项持久化仍按原状态合同说明，不宣称所有选项都会跨会话保存。

## 内容区域合同

### Shell 与滚动边界

管理 Shell 占当前动态视口高度，顶栏和标签栏保留自然高度；workspace、main 与内容容器沿 flex 链显式允许收缩（`min-height: 0`）。侧栏菜单独立纵滚，普通页面由 `main.tenant-content` 纵滚，长内容不能撑高主文档或带走导航。顶部导航、隐藏顶栏、标签栏开关和窄屏抽屉沿同一高度链，不用固定减去某一套顶栏高度。切换路由时内容回到顶部；键盘可以聚焦主内容滚动区。

列表表格仍只用 Element Plus 内部横滚；长表按实际空间预算使用其 `max-height`，不能把整页和表格绑定同一个横滚容器。普通详情随主内容纵滚；编辑器／画布已有独立滚动合同继续保留。弹窗 Teleport 到原有浮层层级，不以 Shell 的 overflow 裁掉浮层。应用已有 sticky 导航与品牌定制由原生三方采用审阅保留，不复制覆盖。

使用已有 PageContent、PageHeader、PageToolbar 和 Element Plus，按页面实际需要组合。普通列表以成员页或字典页为样板，在现有 PageContent 上使用 `pa-list-page`。标题使用独立表面。筛选、结果和分页使用内容卡片，公共样式由 global.less 维护。

| 区域 | 内容与交互 | 现有承载及样式 |
| --- | --- | --- |
| 页面容器 | 继承Shell内容宽度；workspace仅限制内容容器最大宽度，标签栏占主区域全宽；统一纵向节奏，页面不再叠padding | PageContent、`pa-page-stack` |
| 页头 | 单 h1，下一行保留一句具体任务说明。创建等页面级主操作靠右，窄屏可另起一行；外边缘与内容面板对齐，保留Shell上方留白，不用负margin扩宽 | PageHeader、`pa-page-header__description`、actions插槽 |
| 查询 | 筛选区只保留下分隔线，与标题文字共用横向内边距，查询控件与线之间至少留 16px。控件水平排列，空间不足时换行，查询／重置保持同行，Enter 提交 | PageToolbar、el-form、`pa-page-query` 或 `pa-page-filter-panel`、`pa-page-filters`、`pa-page-filters__actions` |
| 结果工具栏 | 左侧保留提示位置，可为空。右侧以功能菜单汇集现有导入、导出、回收站等结果集操作。创建归页头，空间不足时工具栏可换行 | CrudPage `toolbar-left`／`toolbar` 插槽，或 `pa-page-results-toolbar` 搭配 `pa-page-results-actions pa-page-results-actions--right` |
| 数据主体 | 表格默认使用浅底表头、轻量的横向行分隔和悬停反馈。默认行高优先由内容和统一内边距决定，长名称优先使用完整内容提示。有明确列对照需求时使用边框。保留加载、空态和失败状态 | CrudPage 或 el-table `pa-page-table`。由 Element Plus 负责表内滚动 |
| 行内操作 | 固定列内低权重编辑等高频动作；危险动作有名称与原确认流程 | el-button link、el-popconfirm；超过合理宽度才使用已有el-dropdown |
| 分页 | 独立于表格横滚；总数、页码和每页数对应同一真实查询 | el-pagination、nav及`pa-page-pagination` |
| 反馈 | 加载、失败、无权限、空数据区分；通知靠近操作，原错误拦截继续工作 | Element Plus既有loading、empty、alert、message；保留有效数据 |
| 编辑／详情 | 表单按业务分组；页级或弹窗底部只有一处提交操作；只读详情使用字段组而非伪表单 | el-form、el-descriptions、el-dialog；下述表单合同 |

筛选和结果按职责分区，普通列表共用卡片表面。无筛选的列表直接开始结果面板；复杂工作区不强加查询、表格或分页。普通内容标题 20px／窄屏 18px，结果标题16px，任务说明13px次级色；不能把结果总数或提示提升为第二个页面标题。

### 样式层与内容页签

- 脚手架 Web 的 `web/src/assets/style/global.less` 定义页头、查询、结果、分页等公共类。使用现有 Less 编译器、主题变量与 Shell 内边距。Platform 同类约定由 `platform/src/style.css` 维护。优先在类上调整多页共用规则。
- 应用自有覆盖分别从 `web/src/assets/style/application.less` 和 `platform/src/application.css` 在基础样式之后加载。应用在业务作用域内覆盖主题参数或公共类。单页表单、画布和预览的特有样式留在组件内。
- 多组可独立浏览或保存的设置可以用页内标签页切换，例如默认头像与密码策略。各标签保留原表单状态、权限和独立保存。使用 `pa-page-tabs` 将标签和对应正文放进页头下方的同一张内容卡片。
- 回收站只在页面已有原生软删除数据入口时出现在结果菜单。开启后从该入口读取已软删除记录，分页、恢复及权限沿其既有合同。停用或归档列表仍按领域自身生命周期展示。

### 查询与结果状态

- 桌面常用条件一行，容器变窄时两列／单列；查询表单使用左标签及明确标签宽度，输入与标签保持同行，操作项标签宽度为0。查询区统一28px高度，字段宽度不挤到难以阅读，查询／重置相邻。超过首屏合理容量的高级条件才提供显式展开，不能默认藏住生效条件；编辑表单的分组与置顶标签不因此改变。
- 查询或重置回第一页；改每页数量按业务已有合同重取数据。输入中的条件、已生效条件、URL持久化分别由原页面状态拥有；不为样式修改暗改它们的含义。新页应明确定义何时提交，不能一半即时查询、一半按钮查询。
- 总数来自当前响应，不用当前页length冒充总数；权限不足的字段、按钮沿原判断。选择与批量操作若确有需求，必须说明当前页／跨页范围以及查询变化时如何处理，不能悄悄把当前页选择变成全量操作。
- 加载使用el-table所在区域的v-loading；重复请求、错误、权限及并发处理继续遵守原API合同，不能因UI统一改业务接口或数据结构。

### 表格、固定区域与分页

- 列宽按内容分配：标识／状态／数字显式width，长名称用min-width或有依据的width与show-overflow-tooltip；状态配文字。不要把所有列平均分，也不要用整表min-width把右侧操作推到视口之外。
- 表格宽度为容器100%。横滚只由Element Plus原生scrollbar承担；页头、查询、结果工具栏和分页不随表格横滚。左右固定列必须位于对应连续边界并给宽度。
- 宽屏可固定左侧必要标识和右侧操作；390px默认释放左侧固定，右侧操作缩到实际动作所需宽度，确保中间仍能读取与横滚。没有必要固定的表格不强制固定列；不新增另一套表格组件。
- 长结果用Element Plus height／max-height及内部纵滚保留表头。样板max-height为`max(320px, calc(100dvh - 440px))`；这是本样板的可视窗口预算，不是所有页面硬编码标准。其他查询区高度不同须按实际布局选择；不以CSS sticky叠加原生固定表头。
- 分页和表格以留白区分，桌面右对齐；窄屏保留总数、前后页和有限页码，省略拥挤的每页数选择。仍能换行，不要求用户横滚才能翻页。当前数据不足时明确不宣称已验多页／长表纵滚。
- 行操作使用真实权限，编辑与删除保持原确认／loading。固定列与表头继承主题背景和Element Plus阴影，不用硬编码白底掩盖重叠；需实际横滚核对左右固定和操作点击。

### 常用列表扩展的采用边界

ProComponents 的[工具栏、筛选与列设置](https://next-procomponents.ant.design/en-US/components/table/)和[Vben 搜索／表格分区](https://doc.vben.pro/components/common-ui/vben-vxe-table.html)作为结构参考（2026-11-16查阅；[ProComponents](https://github.com/ant-design/pro-components)与[Vben](https://github.com/vbenjs/vue-vben-admin)均为MIT）。前者基于React，后者封装VXE；本项目继续使用Page组件及[Element Plus原生固定列／高度](https://element-plus.org/en-US/component/table)，不新增表格库或Schema页面引擎。

- 列设置使用已有Element Plus复选／下拉控件，只管理可选展示列；必要标识、选择和操作列不能被隐藏。密度沿Shell现有设置，不在每个表格新增第二份状态。高级条件确实超过常用一行时才折叠；重置恢复页面定义的默认查询并回第一页。
- 批量动作明确限当前页选择，切换查询、分页或回收站时清空选择；结果逐项呈现已有后端成功／失败，不把局部失败提示为全部成功。
- 导入导出复用`peanut.import-export`的provider、Task及File合同：真实支持导入的业务才显示导入入口，保留映射校验、失败行文件、异步进度、取消与到期语义。既有文章的`export=1/2`协议继续走原SDK；导出当前筛选结果，不自行拼浏览器CSV绕过字段授权或另建任务引擎。
- 回收站仅适用于已有软删除及恢复合同的数据。文章沿`peanut.article.recycle.list`、`restore`、`force-delete`独立权限，保留关联文档与引用保护；永久删除明确确认对象及不可恢复含义。未实现合同的列表不显示伪恢复／永久删除按钮，不建立跨业务全表垃圾桶。

### 表单、动态字段与详情

- 普通表单先分基本信息、业务关系、状态／安全等有含义的fieldset／legend，避免无意义编号。已有`pa-page-form-section`／`pa-page-form-grid`提供两列／窄屏单列；长输入和角色等多选占整行，提示使用`pa-page-form-help`。
- 标签置顶、必填与校验由el-form拥有；占位符不能替代标签。只读／禁用原因清楚，提交保持原loading与权限。错误保留用户输入，字段显隐不等于后端授权。
- 编辑弹窗宽度不超过视口减24px，长表单只滚动body，标题和取消／保存保持可见；使用`pa-page-form-dialog`。复杂编辑器按自身工作区合同，不套表单滚动。独立长表单只设一处操作区；需要吸底时占位并避免遮挡最后字段。
- ng-alain动态表单的可借鉴点是分离：数据定义负责类型、required、范围与后端校验；UI定义负责label、widget、布局、help、顺序；选项／依赖负责加载、联动、错误。不能把UI schema当作任意代码执行、权限或数据库定义。
- Peanut现有配置驱动表单包括网站配置的本地fields清单，以及peanut-settings运行时对布尔、枚举、数字、文本、密钥的受限schema编辑；复合schema仍按其原合同只读。模块设置继续采用它，不把单一业务设置runtime冒充通用表单引擎。
- 查询字段较多时可用 TypeScript 字段清单驱动同一组 Element Plus 控件。通知日志采用文本、选择和日期区间三种字段，字段定义负责顺序、文案和选项来源，页面保留提交、重置和接口参数转换。`DynamicFormList` 用于可增删的重复表单行。需要复杂联动或通用 Schema 时，再按实际需求比较 [Vben Form](https://doc.vben.pro/components/common-ui/vben-form.html) 与 [FormCreate](https://www.form-create.com/en/v3/guide/)。
- 详情按el-descriptions或实际字段分组呈现，摘要、状态、关联数据和历史各有含义；页头动作与内容动作分开。复杂工作区保留画布／正文／属性区域和自身滚动，不强制套上述列表布局。

## 侧栏区域与辅助入口

品牌／折叠控制在现有顶栏，主导航独立滚动，底部辅助区域不随菜单长度被挤出；复用现有`sidebar-footer`贡献槽和Footer，不创建另一套导航。分组标题从侧栏24px开始，组内活动背景从16px开始、内部16px；组内文字相对根入口轻缩进8px，避免侧栏空白过宽。根入口保持原层级，折叠后恢复64px图标栏，不把展开缩进带入浮层。

官方[Vben侧栏](https://github.com/vbenjs/vue-vben-admin/blob/main/packages/%40core/ui-kit/layout-ui/src/components/layout-sidebar.vue)将菜单、底部折叠和品牌分区，[Ant Design Pro布局](https://github.com/ant-design/ant-design-pro/blob/master/src/app.tsx)把账号放顶栏、版权放Footer。这些不是统一行业强制标准。Peanut已在Logo旁提供折叠，顶栏已有用户／租户入口，因此侧栏不重复头像、退出、套餐或组织切换。侧栏顶部用户区只适用于它确实承担独立工作空间切换的应用定制。

默认底部是点击展开的低权重辅助菜单，复用 Footer 与 Element Plus Dropdown：文字在左、水平三点在最右，折叠时图标居中；桌面浮层在侧栏右侧、窄屏向上展开，点击状态不因鼠标跨越浮层间距而关闭。页面设置打开现有设置面板；授权信息仅点击后打开现有只读许可证组件；关于应用始终排最后，显示应用自身品牌、真实客户端package版本与版权，开发构建明确DEV。普通页面不常驻套餐摘要，package版本不代表模板已经正式发布。折叠时图标带可访问名称，手机选择后关闭导航抽屉再呈现目标浮层。

后台网站设置沿已有 tenant website JSON 配置 `sidebar_footer_enabled/title/settings/license/about`，不新增表或菜单权限。总开关、标题及三个入口开关通过既有Host绑定品牌配置下发，空标题采用本地化默认；未配置的应用沿生成品牌默认。后台保存仍需原设置管理权限，显示开关不授予访问权限，许可证仍由原租户接口授权。不得让普通成员为取得外观配置而读取受限网站管理接口。帮助／反馈由应用通过既有贡献槽接入真实入口；原footer开关只控制内置区，不能隐藏模块贡献。顶部导航模式保留原页面版权Footer。

## 状态与真实验收

区分加载、空结果、失败和无权限。失败不静默清空已有数据，不制造假成功。保留键盘焦点、标签、禁用说明、错误提示和后端授权；隐藏按钮不能代替接口鉴权。窄屏弹窗宽度不超过 `calc(100vw - 24px)`。

受影响页面在1440px和390px真实浏览器截图并实际操作搜索、表单、保存、详情或画布工具；检查 Console、Network、整体溢出、内部横滚，以及浅色/深色与品牌覆盖。明确来源、操作、PASS/FAIL/NOT_RUN和限制。类型、构建、HTTP200不能代替视觉和业务验收。

## Agent 与升级

1. 先读本准则、直接消费者、组件实现、主题来源与升级归属，区分已有未用、环境问题和真实缺口。
2. 按实际页面模式定义最小写集，复用现有组件；只修已观察问题，不创建竞争基础设施。
3. 保留接口、结构、租户隔离、菜单及权限语义；菜单调整同时遵守[菜单与导航](menu-navigation.md)的安全域与实例引用边界，图表退出先按[图表能力](charts.md#独立交付与退出)核实际消费者。模块 UI 改动计入模块内容身份，核对声明的完整前端根，包括可选运行目录与各客户端；内容变化须同步模块声明、Composer 和所属前端包版本，再由原生工具生成锁。已有内容一致的版本直接复用，不为标记同步空升版本，也不保留同版本异内容。同步公开入口与生成 AGENTS，AGENTS 只指向本文。
4. 用原生生成器更新模板 inventory。正式模板形成后，各应用分别通过 baseline 三方计划采用；不能复制覆盖目录、重设baseline或把整个客户端标为自有来跳过保护。采用时按原生记录核实升级前后完整来源，逐项审阅两版本之间的 UI 差异及直接消费链（设置、主题、导航、标签、语言、页面、品牌生成及各客户端依赖），记录已采用、有效定制、遗漏或未知；不能只核最新补丁或代表页面。应用覆盖中的单选允许列表会隐藏设置项，固定尺寸会覆盖密度或宽度，须核实际效果并保留有效品牌约束。
5. 应用自有 AGENTS、页面、主题、菜单、角色、权限、业务数据和秘密继续受原生归属保护。同文件双方修改可能产生需要审阅的真实冲突，不能承诺任意二开零冲突，也不能靠覆盖消除冲突。

开发提交与本文不构成正式版本、业务应用升级或生产部署。
