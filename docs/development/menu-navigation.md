# 默认导航分类与菜单定制

多租户管理员从「组织与权限 → 菜单管理」查看当前租户共享的菜单目录。该目录只读，按租户的可用范围取数；个人侧栏另按成员角色和权限过滤。平台后台的「API 目录」用于检索已登记的接口和访问条件。「平台后台菜单」和「租户后台菜单」是两个独立入口，系统菜单表按 `scope` 区分。两页均展示目录、页面、受控按钮、操作和已配置的图标。

平台后台菜单可配置受管节点的名称、图标、顺序和显示状态，并创建和管理可分配给平台角色的链接。租户后台菜单编辑实例默认配置，租户已有的展示设置优先。选择一个启用租户可预览其已开通模块和展示设置，成员实际导航还受角色约束。平台操作员具备对应菜单及 API 管理权限时，可以按业务范围为菜单绑定已登记的接口。平台在旧授权模式中保存的是待启用的直接授权配置。平台维护的租户默认 API 绑定优先于模块声明。租户管理员可为本租户角色选择菜单与操作，并在本租户分配成员角色。

菜单表格显示登记的所属标识，并区分系统内置、模块贡献和实例自建。API 目录和菜单绑定共用「业务范围 → 模块 → 控制器 → 接口」树。控制器与 Action 取自实际路由注册，接口说明取自负责人维护的 OpenAPI `summary` 或 `description`。登记接口时应写明接口在业务上读取或修改的对象，方便管理人员选择正确的接口。

## 菜单节点与打开方式

分组、页面、按钮和其他操作表达菜单节点的职责。页面才配置导航打开方式。已审定的直接授权方向允许各类节点独立关联已登记的 API。导航目的地与 API 目录是不同字段，多个菜单节点可指向同一地址，也可分别关联同一个 API。节点关系和角色授权均使用稳定菜单标识，页面、按钮或分组之间的父子关系不隐式转授 API。

Scaffold 当前开发源码为 Standalone 的自建页面菜单提供以下打开方式。编辑入口沿现有菜单管理；自建链接在当前旧授权模型下仍须选择菜单权限，才会投影给相应管理员。受管模块页面仍由模块声明，租户多租户模式下的菜单管理保持只读。

| 打开方式 | 保存值 | 地址和行为 |
| --- | --- | --- |
| 注册页面 | `route` | 默认值，匹配后台已注册的 Vue Router 页面。缺少该字段的既有菜单仍按此方式渲染。 |
| 站内链接 | `internal` | 以单个 `/` 开头的站内目标，可包含参数实值、查询和锚点。Vue Router 解析目标，继续检查目标页面本身的访问权限。 |
| 外链 | `external` | 浏览器在当前窗口打开 HTTP(S) 地址。 |
| 外链（新窗口） | `external-new-window` | 浏览器打开新的标签或窗口，当前后台保留。宿主不向新窗口提供 opener 或来源页地址。 |
| 内嵌页面 | `iframe` | 后台在 `/menu-frame/:menuKey` 内展示同站根路径或 HTTPS 页面。站外目标使用 HTTPS；同站根路径以单个 `/` 开头并使用当前后台的源。加载前检查具体菜单权限，使用 sandbox 和不发送来源页地址的策略。目标需要允许后台嵌入。 |

菜单保存将打开方式写入 `navigation_mode`、将地址写入 `paths`。Web 的会话菜单从 `POST /adminapi/v1/auth/tenant-session/menu` 读取，侧栏与菜单搜索使用同一打开逻辑。打开方式和地址从数据中读取，页面组件从宿主的静态注册入口加载。偏好里的 `tree/grouped/top` 控制外壳布局。

这是 Scaffold 开发态能力。完整采用需要相容的 Identity 菜单迁移、宿主编译和部署。平台后台仍使用其既有静态导航及访问检查，双端直接授权切换和旧权限包清理由对应迁移交付。模块开发实例 5020 的启用情况以实际采用和请求验收记录为准。

多租户管理员从「角色管理 → 菜单管理」查看当前租户的菜单分组、页面和按钮。列表沿用租户授权目录，编辑由部署模式和服务端权限控制。平台后台的「API 目录」用于检索已登记的接口和访问条件，「菜单管理」展示部署实例登记的租户菜单。

## 菜单节点与打开方式

分组、页面、按钮和其他操作表达菜单节点的职责。页面才配置导航打开方式。已审定的直接授权方向允许各类节点独立关联已登记的 API。导航目的地与 API 目录是不同字段，多个菜单节点可指向同一地址，也可分别关联同一个 API。节点关系和角色授权均使用稳定菜单标识，页面、按钮或分组之间的父子关系不隐式转授 API。

Scaffold 当前开发源码为 Standalone 的自建页面菜单提供以下打开方式。编辑入口沿现有菜单管理；自建链接在当前旧授权模型下仍须选择菜单权限，才会投影给相应管理员。受管模块页面仍由模块声明，租户多租户模式下的菜单管理保持只读。

| 打开方式 | 保存值 | 地址和行为 |
| --- | --- | --- |
| 注册页面 | `route` | 默认值，匹配后台已注册的 Vue Router 页面。缺少该字段的既有菜单仍按此方式渲染。 |
| 站内链接 | `internal` | 以单个 `/` 开头的站内目标，可包含参数实值、查询和锚点。Vue Router 解析目标，继续检查目标页面本身的访问权限。 |
| 外链 | `external` | 浏览器在当前窗口打开 HTTP(S) 地址。 |
| 外链（新窗口） | `external-new-window` | 浏览器打开新的标签或窗口，当前后台保留。宿主不向新窗口提供 opener 或来源页地址。 |
| 内嵌页面 | `iframe` | 后台在 `/menu-frame/:menuKey` 内展示同站根路径或 HTTPS 页面。站外目标使用 HTTPS；同站根路径以单个 `/` 开头并使用当前后台的源。加载前检查具体菜单权限，使用 sandbox 和不发送来源页地址的策略。目标需要允许后台嵌入。 |

菜单保存将打开方式写入 `navigation_mode`、将地址写入 `paths`。Web 的会话菜单从 `POST /adminapi/user/menu` 读取，侧栏与菜单搜索使用同一打开逻辑。打开方式和地址从数据中读取，页面组件从宿主的静态注册入口加载。偏好里的 `tree/grouped/top` 控制外壳布局。

这是 Scaffold 开发态能力。完整采用需要相容的 Identity 菜单迁移、宿主编译和部署。平台后台仍使用其既有静态导航及访问检查，双端直接授权切换和旧权限包清理由对应迁移交付。模块开发实例 5020 的启用情况以实际采用和请求验收记录为准。

## 宿主预设、主题与替换

`web/src/peanut.overrides.ts` 是应用前端覆盖入口。`shellPresentation` 只定义外观，默认使用 `shellPresets.admin`；应用可选择同文件导入的 `shellPresets.workspace` 并组合自有值：

```ts
export const shellPresentation: ShellPresentation = {
  ...shellPresets.workspace,
  navigationMode: 'grouped',
  brand: { name: '我的工作区', logo: '/brand/logo.svg' },
  theme: {
    density: 'compact',
    colors: { primary: '#24785d', background: '#f5f7f6', text: '#1f2d29' },
    tokens: { '--pa-shell-sidebar-width': '246px', '--pa-shell-header-height': '58px' },
  },
};
```

`layout` 的 `admin/workspace`、`navigationMode` 的 `tree/grouped/top` 和 `theme` 相互独立。tree 保留分层折叠菜单；grouped 将每层分类标题和后代平铺显示，不按组折叠。两种侧栏模式都可用原收起/展开按钮切换整个侧栏宽度；grouped 收起时使用 Element Plus 原生 SubMenu 图标入口及悬停浮层，展开恢复分组标题和组内缩进，导航方式仍为 grouped。展开专属缩进不作用于根级入口、顶部菜单或折叠浮层。top 沿原页头菜单呈现，品牌区沿侧栏宽度限宽并省略长名称，保留面包屑与导航空间。导航只消费 `AppSettings.shellNavigationMode`，原 `topMenu` 独立开关已经移除，避免双轨偏好冲突。`themeColor`、`menuWidth`、`tabBar`、`navbar/menu/footer` 保留独立语义。主题变量只应用于本宿主，不保存身份或发起业务请求。默认品牌沿 Brand store 及租户信息，应用指定 brand 时只替换展示。

普通用户从原 Navbar 的“页面配置”打开 GlobalSetting，选择已登记的管理台/工作台预设，再调整应用允许的布局、导航、密度和主题模式。选择写入原 AppSettings：`shellPreset/shellLayout/shellNavigationMode/shellDensity`，主题仍使用 `theme` 与已有 `element-theme` 偏好键；其余展示项沿原临时设置/复制配置方式保存，没有新增服务端设置、存储账本或业务请求。更换预设只修改同一 Shell 的展示 props，不切换业务组件身份或重建 runtime。

应用在同一 `peanut.overrides.ts` 中导出精确允许项（类型 `ShellUserOptions` 来自 `layout/shell-presets.ts`）。零项表示禁止用户调整并保留应用默认，单项表示固定值且不显示选择器，多项才显示选项。旧偏好超出允许值时不生效。媒体类应用可固定工作台和平铺导航，同时允许主题和密度：

```ts
export const shellUserOptions: ShellUserOptions = {
  presets: ['workspace'],
  layouts: ['workspace'],
  navigationModes: ['grouped'],
  densities: ['comfortable', 'compact'],
  modes: ['light', 'dark'],
};
```

`shellPresentation` 定义应用默认品牌、颜色、token 和初始布局等；选择预设提供其内置展示默认，独立参数只在允许集合内覆盖。应用的明确单项限制始终优先于用户偏好。固定源码颜色/token 不由这个普通用户界面编辑，普通用户不能提交组件名、任意 CSS 或覆盖类名。

主题应用于 `.tenant-shell` 根，侧栏使用 `--pa-shell-surface-color`，菜单继承 Element Plus 变量。仅需深色侧栏、浅色内容时，应用自有样式可在 `.tenant-shell .tenant-sidebar` 局部设置背景及 `--el-menu-bg-color/text-color/active-color/hover-bg-color`；不要为局部外观把整个 theme.mode 改为 dark。样式不替换菜单数据或账号动作。

宿主使用原 `useMenuTree` 已授权菜单、原图标映射、`activeMenu` 与 route name 跳转；分类/预设不新增、删除或重新授予权限。外链继续交给浏览器并保留 `_self/_blank` 目标；内部跳转不另建 URL 映射。原账号、租户切换、退出和 action binding 的消费者不变。面包屑优先使用已授权可见菜单的层级与名称，无菜单页面再回退已匹配路由；标签栏复用既有 TabBar 及缓存合同。标签及切换列表优先使用授权菜单的显示名称，再取路由 `meta.title`、翻译后的 `meta.locale` 或路由名称；字面标题不作为翻译表达式执行。图标使用菜单、路由声明及现有默认菜单图标，展示投影不改变标签身份、缓存、关闭或导航地址。

要替换整个外壳，在现有 `PEANUT_ADMIN_PRESETS` 或默认导出的应用 overrides 中登记 Core 的 `WORKSPACE_SHELL_OVERRIDE_KEY`（`peanut.shell.service.workspace-component`，kind=`service`，contractVersion=`1.0.0`），值为 `(audience) => Component`。`web/src/core/runtime.ts` 将现有 permission slot 和 `ADMIN_SHELL_OVERRIDE_SLOTS` 交给同一个 registry，按 default → preset → application 解析，不使用另一套扫描器。组件接收同一 theme/layout/navigation-mode 属性及 header/sidebar/breadcrumb/tabs/default slots，必须保留宿主传来的账号动作、授权菜单和页面内容；未知 key、合同或错误组件仍报错。

Web 的锁定模块贡献入口支持既有 Core `AdminModuleShellSlotContribution` 的 `shellSlots`：`header-context`、`header-actions`、`sidebar-footer`、`page-tools`。在模块自己的 contribution 对象中声明 `name`、懒加载 `component` 及可选 `access: { moduleKey, permissionKeys }`。宿主先检查当前启用模块，再按所属模块和已有权限 evaluator 过滤，未获准的组件不加载；退出/权限变化后随组件卸载，模块仍负责自己的订阅和请求释放。不要把贡献位的可见性当作后端授权。

Platform 的真实应用入口是 `platform/src/App.vue`，受管宿主实现为 `platform/src/core/presentation.ts`，可选的应用自有覆盖入口为 `platform/src/peanut.overrides.ts`。`platformPresets` 定义管理台/工作台展示值，`platformUserOptions` 用上述五组精确允许项约束页头“展示设置”，每组首项为初始值；`platformPresentation` 是本页面的原生 reactive 展示状态，选择只作用于当前页面，不创建用户配置数据库或新的持久记录。应用导出的 `PLATFORM_PRESETS/PLATFORM_OVERRIDES` 继续使用同一 Core shell slot；已有入口的 `platformShell`、展示状态与预设选择仍被保留。平台账号、导航可见性及 `selectView`/刷新/退出仍由原平台宿主处理。OpsConsolePage 保留原 `refresh/upgrade` slots、runtime 和 providers，不引入租户 Web runtime。自定义平台外壳须透传宿主内容，不能据布局选择改变平台身份或操作权限。

应用明确导出的允许项、展示值及组件覆盖属于应用源码定制，升级继续按原 ownership/baseline 保留。宿主默认行为由受管代码维护：旧 Web 入口可以仍只导出原 overrides，缺少的 `shellPresentation`、`shellUserOptions`、`PEANUT_ADMIN_PRESETS` 使用默认值；旧应用没有 Platform 覆盖文件时也可直接采用宿主。需要限制展示选项时再显式导出对应配置，不为升级覆盖应用入口或复制宿主实现。修改不等于已发布 Core 包或已完成发行资格。

Web 的静态模块和插件路由在 `router/routes/index.ts` 装配时递归校验 meta，非法源码配置在注册前报错；插件 meta 不先做布尔强转来掩盖非法输入。服务端菜单在 `server-menu.ts` 将 `route` 映射到已知静态路由，将显式链接映射到各自的菜单标识，再验证投影并丢弃非法节点。导航和菜单匹配直接使用已采用的记录，继续按当前成员角色、套餐范围、节点/API 关联和租户模块门槛投影，不逐次重验不变的 meta 结构。

租户后台保留工作台独立入口，其余默认入口按真实用途进入六类：组织与权限、会员与财务、内容与资源、应用与集成、系统设置、运维与审计。平台后台保留总览，按租户运营、组织与权限、存储管理、运维与审计组织独立操作页面。分类只是导航节点，不产生业务权限；页面的 URL、route name、组件注册和权限码保持原身份。

模块继续通过原有 `module.json` 引用的 `resources/menus.json` 声明菜单。租户 page 必须明确写 `parent_key`，选择产品装配提供的 `core.organization`、`core.business`、`core.content`、`core.applications`、`core.system`、`core.operations`，或本模块声明的同 scope 分类。确有高频独立入口时显式写 `parent_key: null`；遗漏字段会被同步器拒绝。禁止另建分类 manifest。实例展示定制使用菜单管理入口，不直接改库。通常采用分类和页面两层；分类必须有可见页面才显示。

首次安装在正式应用迁移完成后，由 Identity 的 `MenuCatalogSynchronizer` 同步分类与模块贡献。正式模块目录同步复用运行入口已编译、准入的 registry，不扫描未登记源码目录来加入贡献。现行安装和升级由 Identity 的版本化原生迁移与正常 `peanut module reconcile --release-locked` 完成；历史 `20261004-group-default-navigation.sql`、`20261004-menu-stable-identities.sql` 属于既有升级记录，不在新实例重放。无需重新初始化权限或删除菜单。迁移保留旧菜单 ID、目录 key 和角色权限绑定；重复同步不会重复创建分类。

### 现行直接关联规则

模块菜单声明或平台实例配置维护“节点 → 已登记 API”的关系；分组、页面、按钮和其他操作都可独立关联，多个节点可复用同一 API。平台配置套餐可用菜单、平台角色和商业许可证开通；租户只能把当前套餐范围内的节点授权给本租户角色，再由成员内部 ID 关联这些角色。显示/隐藏、父子关系和导航地址不产生 API 授权；运行时仍复核模块开通、认证、租户、对象与数据 Scope。

### 未迁移实例的历史字段兼容

以下 `required_permission_id`、`instance_permission_id`、`perms`、`permission_keys` 及权限包相关说明只适用于仍在旧鉴权链的部署实例，用于保留其升级比较、等价迁移和回退依据。新模块声明、平台配置、套餐和角色授权不得再新增或依赖这些字段；实例切换必须以实际迁移和请求验收为准。

菜单表中的 `upstream_defaults_json` 保存上游默认比较值，`menu_conflict_json` 保存冲突原因。历史记录使用提交中固定的旧默认快照比较，不把现场值当作默认。原生 `menu_definition` 按字段进行三方比较：现场值仍等于上一版默认时采用新默认；现场已等于新默认时确认采用；现场独立修改的名称、父级、排序、图标、地址、隐藏、缓存、禁用或默认权限字段继续保留。修改显示名称不会使未修改的路由、组件等修正停在旧版本。记录最新源码默认，并在 `menu_conflict_json` 列明保留的字段；没有可信旧默认且内容不一致的记录整体保留。`instance_permission_id` 独立保留，永不从源码默认重置。旧 `system_menu` 的管理列表、权限引用目录和最终租户导航共用逐字段投影：有已登记旧默认时，仅实质偏离该字段默认的值覆盖原生目录，父级按稳定 key 或可确定的旧 pid 关系比较，祖先改名不会冻结子页未修改的地址或权限。没有旧默认的历史行继续完整保留，并在管理投影标记 `unknown_defaults`，不把现场值猜作源码默认。原有祖先停用和权限限制继续核验。不同模块或安全域不能认领同一个原生菜单 key。用户新增菜单不因目录发现消失而被删除或退役；受管菜单通过隐藏/禁用或所属模块生命周期退出，不能以普通删除按钮移除。

`is_show` 控制导航显示；菜单禁用及定制限制影响菜单投影。菜单管理的“所需权限包”从已登记业务权限包中选择，单个菜单或按钮的 `perms` 只引用一个权限包 key，可跨菜单、按钮及客户端复用，不在菜单中创建 API 或权限包。目录包含系统、模块及平台创建的实例自建包；定义维护与 API 关联仍使用 Identity 的平台入口。受管菜单保留模块声明的默认权限包，也允许显式选择同域启用的已有权限包作为实例引用，来源可为 system、module 或 custom；有实例引用时，以它替代默认菜单门槛，不把两个包同时要求，清空则恢复源码默认。API 源码前置权限仍须全部满足，模块部署、租户开通和 Scope 也继续独立校验。菜单编辑本身不会赋予或撤销角色权限。前端只映射已注册的静态页面，绝不执行数据库中的任意组件路径。尚未交付静态页面的目录声明不会生成可点击入口。

固定业务入口也可通过自建 `C` 类型菜单引用已登记的静态页面，并选择所需权限包。自建 `A` 类型按钮挂在页面菜单下，按钮 `paths` 保存页面已有的动作标识，父级 `C.paths` 确定该动作所在页面，`perms` 保存所需权限包。动作标识必须与页面代码调用一致，不是 API 路径。`/adminapi/v1/auth/tenant-session/info` 的 `action_bindings` 返回 `{page_path, action_key, permission_key}` 列表，包括已配置但当前用户未获授权的项；前端在当前路由页面选择配置，再用实际授予的权限包判断。未配置的动作沿页面已有权限判断，配置不会为用户补发源码默认动作权限，其他页面的同名动作也不会被一起替换。

上述完整菜单编辑能力仍属于 ST 管理入口。MT 使用平台权限面板配置已有租户页面和按钮的引用：读取 `GET /platformapi/v1/permission-api/menus`，保存 `PUT /platformapi/v1/permission-api/replace-menu-binding`。平台可为菜单选择同域有效包或清空恢复已知默认；按钮动作标识为空时可首次填写，已有标识不可改，同页同动作不能引用不同包。此入口不新增或删除菜单，不编辑 `C` 页面路径、父子关系、组件或模块身份，普通租户不能修改这些实例全局引用。保存必须携带读取所得的不透明 `revision`；精确字段及错误见 [API 合同](../public/api-and-sdk.md#实例菜单与按钮引用)。

正式停用/卸载和重新安装沿原模块生命周期执行；其受管状态同时更新默认比较值，以免重新安装被误判为人工定制。发布与实际下游升级仍由正常产品流程完成，源码合入不代表实例已升级。

直接验证入口：`php server/tests/Productization/MenuGroupingTest.php`（必须提供已登记、已租约授权的三个空 MySQL 8.4 schema）；`node --test scripts/tests/menu-grouping-navigation-test.mjs`。数据库入口使用现有 `RegisteredMysqlTestResource`，拒绝未知、非空或其他任务的资源，仅清理本次拥有的合成数据。

菜单管理与父子关系使用 `menu_key` / `parent_key` 字符串标识；角色的独立权限包授权使用 `permission_keys`，不从菜单树反推授权。菜单标识来自模块声明（例如 `peanut.file.library`）、固定系统种子声明（例如 `system.menu.lists`）或自建菜单创建时生成的 `custom.<随机标识>`；不是路径或数字哈希。数据库仍有自增 `id`，只用于存储关联及记录定位，不作为跨目录、模块或前端的菜单身份。两张既有表的数字 ID 可以相同；合并及树节点始终按标识区分。权限包与 API 的实例关联及角色授权边界见[身份与授权](../architecture/identity-organization-access.md#3-部门岗位角色和数据范围)。

`pa_system_menu` 的编号 1–999,999,999 预留给上游系统种子，新自建记录从 1,000,000,000 开始。原生迁移 `20261107010000_reserve_custom_menu_ids.php` 只在当前自增起点更低时向上调整，修复初始建表遗漏；已经更高的起点保持不变。MySQL 的这个 DDL 独立提交，与角色权限 DML 迁移分开，不声称可一并回滚。已有记录不重编号，即使历史自建记录处于预留段也保留。新增系统种子应显式指定预留段编号，并给出永久、唯一的语义标识；编号不能用来判断模块、授权或合并菜单。身份迁移按旧默认中的路径/权限语义识别历史种子；无法唯一识别的记录保留内容并获得独立自建标识。

管理列表同时显示系统、自建及模块贡献菜单的稳定标识和 `module_key`。模块菜单允许实例调整名称、图标、父分类、排序、显示、缓存、禁用状态及权限包实例引用；源码默认权限、路由、组件、所属模块及生命周期身份继续由模块声明控制。原生模块菜单在同一 `menu_definition` 记录的 `instance_permission_id` 保存实例引用，保留原 `required_permission_id`、`menu_key` 和模块归属；正常模块同步不修改该实例字段，它不参与源码默认字段比较。原生模块菜单的父分类只能选择原生分类，历史展示记录保留已有定制。模块菜单不能由普通删除按钮移除，停用/卸载仍由模块生命周期执行。当同一稳定 key 已有历史表和原生表记录时，普通编辑及停用在事务内同步它们各自支持的字段，不创建额外镜像。只能由历史表表达的自建父分类继续作为该字段的实例覆盖，不能强行写为原生父级。编辑后仅在两侧已有可信基线时，用原生源码默认重记本次保存字段的比较值，避免把界面复制的新默认误当成下一次升级的定制；无基线行不自动认领。正常界面不允许物理删除受管菜单或源码权限定义，权限包定义只有实例自建项可改名或退役；也没有将任意直接 SQL 删除转为永久 tombstone 的机制，绕过界面删除来源记录后仍可能在源码同步时重新创建。
