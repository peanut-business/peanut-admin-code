# Core 能力、应用复用与实现替换

Core 的价值是稳定、可复用的技术能力和可直接使用的默认实现。应用持有业务语义、数据、渠道与装配，并能通过配置或原生服务绑定改变技术实现。能力归属按真实消费者和不变量判断，不按目录大小或是否“通用业务”判断。

Provider、事件/命令、套餐与许可证、HTTP/CLI/Task 上下文及安装升级的完整时序和失败责任见 [框架扩展与生命周期](framework-extension-and-lifecycle.md)。

PHP 与前端宿主统一通过原生锁中的 Core PHP、Core Web 包消费公共能力。宿主直接使用包的公开导出。包缺少所需能力时，更新 Core 固定制品与消费者锁，禁止引入或保留同源源码副本及旧锁兼容壳。显式本地 Core 链接仅用于源码联调。

## 1. 成熟框架依据

本设计参考以下官方机制，复用当前锁定 ThinkPHP 的能力，不引入 Laravel/Symfony 运行依赖：

| 参考 | 可复用的提取逻辑 | Peanut 的采用方式 |
| --- | --- | --- |
| [Laravel Container](https://laravel.com/framework/docs/container)、[Providers](https://github.com/laravel/docs/blob/13.x/providers.md) | Provider 注册构造方式，消费者接收注入对象，绑定负责替换 | ThinkPHP `app/provider.php` / Service / ModuleProvider；服务不自行重建被替换的依赖 |
| [Symfony Container](https://symfony.com/doc/current/service_container.html)、[Decoration](https://symfony.com/doc/current/service_container/decoration.html) | 参数配置与服务实现是不同维度；实现可替换或装饰 | 配置传入默认服务；行为差异通过原生容器绑定应用类。仅有真实装饰需求时才增加装饰对象 |
| [Laravel Hashing](https://laravel.com/framework/docs/hashing)、[Password validation](https://laravel.com/framework/docs/11.x/validation#validating-passwords)、[Symfony PasswordHasher](https://symfony.com/doc/current/security/passwords.html) | 密码散列与新密码输入要求分别负责；既有凭据验证/重算不受注册策略误伤 | Core `PasswordHasher` 与 `PasswordPolicy` 分开，应用写用例先校验新密码再散列 |
| ThinkPHP 锁定源码 `topthink/framework 8.1.4`、`think-container 3.0.2`、`think-orm 4.0.51` | 原生配置、`bind/bound/make`、Validator、Model/Scope、事务、Cache/Log | 优先原生能力；Core 只补真实技术协议、可信上下文和安全不变量 |

这不是把三个框架的结构复制到 Peanut。对照结果用于判断职责和扩展方式；具体实现以 `server/composer.lock` 对应源码为准。

## 2. 归属与复用表

| 能力 | Core 保留/提供 | 应用层持有 | 复用与重写方式、真实入口 |
| --- | --- | --- | --- |
| 配置、容器、生命周期 | 模块 Provider 协议和绑定合同校验 | 宿主装配、模块实现及启用来源 | ThinkPHP 原生配置/容器；`app/provider.php`、`AppService`、`common/composition/ModuleComposition` |
| 密码 | `Identity/PasswordPolicy` 默认 6～32 UTF-8 字节，四项复杂度要求默认关闭；`PasswordHasher` 的 Argon2id hash/verify/needsRehash | 创建/改密/重置的身份业务与事务；演示账号的固定/锁定规则 | `peanut.password` 配置新密码上下限和复杂度；分别绑定策略和散列实现；安装、Identity、Member 共用注入服务 |
| 时钟、令牌 | `Auth/Clock`、UTC 默认 `SystemClock`、安全 `TokenIssuer` | 认证安全域、会话记录、撤销、TTL 业务 | 原生绑定；Tenant/Platform Auth、EffectiveAccessPreview、EntitlementQuota 消费注入对象；替换保持时间/令牌合同 |
| 身份/权限 | 可信类型、授权原语、revision cache、Scope | 账号/组织/角色/凭据/会话完整业务 | Identity ModuleProvider；可替换实现不能取消租户、权限、撤销和拒绝优先语义 |
| ORM、事务 | `TenantModel`、租户持久化/Scope 原语 | 业务 Model、表、迁移和最外层用例事务 | Think ORM 原生 Model/query/transaction；不提取逐表 CRUD Repository 到 Core |
| 输入校验 | 无第二套通用 Validator | 输入合同、可写字段、业务限制 | Think Validate；`common/validation/InputValidator` 保留字段写权限/可信上下文，不能用可配置化取消保护字段 |
| 缓存 | revision、授权命名空间/失效语义 | 业务缓存内容和有效期 | Think Cache；`RevisionPermissionCache`、`PolicyCache` 保留安全语义，普通 Cache API 不再包一层 |
| 锁、幂等 | 租户锁协议/适配、防重复原语、可信消息协议 | 动作幂等结果、业务补偿及投递流程 | `ThinkPhpTenantLockStore`；Task 调度直接复用 Core 租户锁，调度窗口与业务事务仍由 Task 模块拥有 |
| 审计与日志 | 审计写合同及通用技术支持 | 审计记录、业务事件、脱敏和执行上下文 | Think Log；Identity `AuditService`、`common/logging/OperationalLog` 各守职责 |
| 设置与秘密 | `SecretProtector`、Sodium 默认实现 | 设置目录、租户配置、密钥引用/生命周期 | Settings ModuleProvider；写服务注入已登记的 Resolver，Resolver 必需注入租户查询；配置缺失仍 fail closed，不把秘密保护降为普通 config |
| 外部集成 | Webhook 目的地/秘密安全协议、OAuth transport 合同 | 租户渠道、商户/回调绑定、供应商实现与业务 | Integration/OAuth ModuleProvider；支付/回调认证保留独立安全合同 |
| 文件/媒体 | `StorageDriver`、图片元数据、变体定义及交付安全协议 | 文件账本、变体处理、引用、存储配置、授权和物理回收 | Think filesystem/供应商 SDK；File ModuleProvider；完整文件业务不搬入 Core |
| 任务/通知/工作流 | 可信执行、幂等和安全技术协议 | 表、任务状态、消息用途、投递和业务编排 | Code 官方/Peanut 模块；Task 执行时模块授权复核由自身 `ModuleAwareTaskHandler` 完成、复用宿主执行上下文和 Core 授权；已有框架/队列能力优先，不造另一套通用调度框架 |
| 客户端 | Web Core 的 transport、Vue/UI/Nuxt/UniApp 环境适配 | 业务 SDK、页面、身份状态、输入提示 | Code 各端消费公共包；密码有效策略来自 HTTP，业务 API 不进入 Web Core |

普通缓存直接使用 Think Cache；旧 Core `TenantCache` / `TenantCacheStore` 和未采用的通用 key builders 已退出。旧 StorageProvider、上传策略与图片 planner 同样退出，File 实际采用 StorageDriver 与自身 FileDerivativeService。已有旧业务目录的 LICENSE 不代表其中仍有业务源码；不据目录名迁移、删除或重新实现业务。

## 3. 配置与实现替换

ThinkPHP 加载脚手架受管的 `server/config/peanut.php`。宿主先建立通用默认值，并用原生 `env()` 读取该部署声明的环境值，再逐键叠加应用自有的 `server/config/peanut.local.php`。应用文件可省略，存在时只声明需要覆盖的键。未声明的同级和嵌套键继续继承新模板的默认值。环境私有数据使用部署提供的进程环境或对应的私有 dotenv 文件。配置缓存和常驻进程按[实例配置](../public/installation.md)刷新。

覆盖范围为 `password`、`bindings`、`services`、`overrides`、`settings`、`module_author_generator` 和 `demo.preset`。映射按键合并，服务列表整体替换。应用可提交此文件，环境凭据保留在实例中。仅 `peanut` 组支持这种配对。运行时通过框架读取有效配置，直接引用默认文件只能得到宿主值。

应用密码策略可只覆盖一个键，其他规则继续继承宿主。

```php
'password' => [
    'minimum_length' => 10,
],
```

边界必须是整数，最小值至少 1，最大值不能小于最小值或超过散列技术输入上限 4096 字节；无效配置报错，不静默改回默认值。脚手架默认最大长度为 32 字节。技术输入上限用于限制散列/验证输入成本，独立于新密码策略，参考 Symfony PasswordHasher 的输入长度保护。单位是 UTF-8 字节，PHP 使用 `strlen`，客户端使用 UTF-8 编码后的字节数。中文/emoji 的字符数不能代替字节数。

应用可在 `server/config/peanut.local.php` 中声明实现和原生服务类：

```php
'bindings' => [
    \PeanutAdmin\Kernel\Identity\PasswordPolicy::class => \app\security\ApplicationPasswordPolicy::class,
    \PeanutAdmin\Kernel\Identity\PasswordHasher::class => \app\security\ApplicationPasswordHasher::class,
    \PeanutAdmin\Kernel\Auth\Clock::class => \app\runtime\ApplicationClock::class,
],
'services' => [
    \app\ApplicationService::class,
],
```

两项默认均为空数组。绑定键为契约或基类，值为可实例化的兼容实现类，构造注入由 ThinkPHP 容器完成。宿主在登记默认绑定后通过原生工厂闭包替换指定键，保留直接解析默认实现类的行为。服务按配置顺序由 ThinkPHP 执行 `register()`，此时应用绑定已生效。框架随后触发 `AppInit` 并执行 `boot()`。配置类型或类合同无效会中止启动。生产配置类来自受信应用源码。宿主继续管理 `server/app/provider.php` 和 `server/app/service.php`。

自定义策略同时维护 `assertValid()`、`minimumLength()` 与 `maximumLength()` 的一致合同。自定义散列维护安全生成、既有摘要验证与 `needsRehash()` 合同。消费者通过容器注入。已有版本化权限 slot 继续校验白名单和合同版本。

## 4. Web 界面组件、Shell 与主题

通用Vue组件、Shell、导航、主题token、slot和应用覆盖的类型合同由 Web Core 的 [UI/Vue扩展文档](https://github.com/peanut-business/peanut-admin-core-web/blob/dev/packages/ui-vue/README.md)维护；Code只维护宿主接线与应用所有权，不复制一份组件API说明。应用自己的 `web/src/peanut.overrides.ts` 已由模板inventory标为 `app-owned`，上游更新按既有inventory/baseline保护和冲突审阅处理。

| 组件覆写 key | 渲染位置 |
| --- | --- |
| `peanut.shell.component.login-extra` | 登录表单下方 |
| `peanut.shell.component.navbar-actions` | 顶栏右侧工具区 |
| `peanut.shell.component.workbench-extra` | 工作台标题下方 |
| `peanut.shell.component.footer` | 登录页脚和侧栏页脚，替换原页脚组件 |

四个槽位均使用 `kind: 'component'` 和 `contractVersion: '1.0.0'`。默认值为 `null`，沿用宿主原界面。应用和预设可传入 Vue 组件，应用也可用 `null` 清除预设提供的组件。


Web Core 包有公开合同不等于每个产品宿主都已接入；确认某应用已采用时，应核对该应用的实际宿主消费者。界面配置不能改变既有路由、权限和业务数据合同，后端服务实现替换继续按[服务绑定](service-bindings.md)执行。

## 5. 完整消费与升级

新凭据写入（安装 CLI/guided、管理员/Platform 操作员/租户 owner、邀请接受、会员注册/重置/改密）执行同一个有效策略，再用注入散列服务生成摘要。登录和既有摘要重算只消费散列服务；提高最小长度不能把已有凭据变成无法验证。身份、权限、会话撤销、事务及完整性保护仍由原业务合同负责。

`GET /installapi/v1/installation/password-policy` 在安装前后返回当前注入策略的 `minimum_length`、`maximum_length`、`length_unit: utf8_bytes` 和四个 `require_*` 布尔开关，只暴露公开要求。上下限可按应用配置覆盖（最大不超过散列实现允许的输入字节数）；全部开关关闭时，6～32 字节内的纯数字密码可用。开启对应开关后才要求至少一个 ASCII 大写字母 A-Z、小写字母 a-z、数字 0-9 或可打印 ASCII 标点（U+0021–002F、U+003A–0040、U+005B–0060、U+007B–007E；不含空格）。其他字符仍可使用，但不满足这些 ASCII 类别。Web/PC/UniApp 新密码表单使用有效策略；读取失败显示错误并阻止提交，没有写死的备用上下限。既有密码的登录验证不受新密码策略影响。HTTP/SDK metadata 不用 JSON Schema 的字符长度宣称运行时字节限制。自定义策略同时通过 `requirements()` 暴露实际复杂度要求。

应用自有绑定、类及配置处于应用仓，Core 升级不直接改这些源码。若官方应用更新也触及自定义文件，沿既有基线摘要/冲突审阅流程处理，不能用升级覆盖定制。新依赖以 Composer manifest/lock 的固定源码提交为准；开发 `dev-dev#<commit>` 不是正式包发布。PHP 固定开发源码与 Web 已锁定 registry 制品可以独立组合，公开发行打包通过现行发布编排要求精确已发布 PHP 版本。历史发行快照与已安装实例不会因 dev 修改自动更新。

## 6. 抽取准入

新增能力先回答：原生框架是否已有；真实消费者是否跨模块且没有业务/渠道依赖；需要保留的安全/租户不变量是什么；默认实现能否直接用；配置与实现替换是否贯穿所有消费者。只有真实合同或多实现需要才新增接口，普通可替换服务可以用公开类及原生绑定。完整业务继续作为可复用 Code 模块分发，复用不要求进入 Core。

该表是职责和扩展合同。运行验证只证明实际检查过的路径；全量资格、公开发布、生产/已安装 APP 升级分别按其明确授权执行。


## 宿主 CRUD 扩展

- 字段审计由服务的 `diffFields()` 显式开启，声明允许留存历史的字段。通用编辑和状态更新在原事务写入 Identity 租户审计，跳过无变化。读取复用对象详情权限及其查询范围，只返回当前详情允许且无字段遮罩的最近 30 条事件。沿用 `detail()` 的页面把 `detail.audit_history` 传给 `CrudDetailDrawer` 的 `audit-history`。若服务重命名，覆盖 `auditResourceType()` 保留旧的审计资源标识。页面采用时更新本资源详情的 OpenAPI schema 并重新生成 SDK。

非 CRUD 写入也使用同一条历史链。先校验当前对象权限，在业务事务中锁定旧值、保存，再调用宿主（注入 `AuditContractHost $audit`）：

```php
$resource = new \app\common\contract\audit\AuditResource('purchase.order', (string) $id);
$audit->recordBusinessChange($context, $resource, ['status' => $old], ['status' => $new]);
// 或只传显式差异：$audit->recordBusinessChange($context, $resource, ['status' => ['before' => $old, 'after' => $new]]);
```

只传允许留存的字段，凭据等按 RedactionPolicy 递归脱敏，业务隐私字段应先排除。无可见变化不写入。详情接口先按权限和数据范围取到对象，再调用 `$audit->businessFieldHistory($context, $resource, ['status' => true])`，返回为 `audit_history`，复用上面的抽屉。不要将客户端传入的资源类型、ID 和字段直接转发到审计查询。
- 标准列表从宿主 `useCrudTable` 解构 `pageBindings`，调用一次 `fetchList()`，模板用 `<CrudPage v-bind="pageBindings" :fields="columns" :filters="filters" :actions="actions" />`。分页、筛选、重置和重试已接好；服务端分页的 load 应透传 signal。列用 key/label/width，复杂内容用 `#cell-字段名="{ row }"` 或原有 columns 插槽。
- 筛选项用 key/label/placeholder，kind 支持 text、select（提供 options）或 datetimerange。弹窗内复用 `<CrudFields :fields="controls" :model="form" />`，放入绑定 useCrudModal.formRef 和 rules 的 el-form，字段同名插槽可替换为字典或部门选择器。行操作用 key/label/visible/run，可加 confirm、disabled；visible 绑定既有权限判断，服务端仍须鉴权。
- `CrudPage.savedViews` 接收 `pageKey`、可信会话的稳定 `tenantId` 和 `userId`，以及可 JSON 序列化的 `filters` 与 `applyFilters`。可直接传入 `useCrudTable` 的查询表单，由回调按本页字段接收筛选并执行 `handleSearch()`。预设保存在本浏览器，覆盖 `fields` 声明的列显隐，插槽列由页面管理。筛选快照应排除凭据等敏感内容。
- `CrudPage` 的行内编辑仅对 `fields[].editable`、`canEdit(row)` 和 `saveEdit(row, changedValues, signal)` 同时配置的行开放。回调负责调用已有写接口和按页面合同校验文本值，提交失败显示原有错误提示，成功后通过 `edited` 刷新页面。


### CRUD 源码生成与请求盘点

在开发及调试 CLI 中执行 `php think module:generate-crud <module_key> <table_name>`，预览 14 个文件的新增或合并操作。表名使用数据库的物理表名，且表需有单主键及 `tenant_id`。确认后加 `--write` 写入模块目录。生成结果改变模块清单、权限及 API 元数据，随后沿用模块作者的制品和锁更新流程，并通过 API 生成入口更新 Web 类型。

`PEANUT_TRACE_SLOW_REQUEST_MS` 和 `PEANUT_TRACE_MAX_SQL_COUNT` 分别设置单次 HTTP 请求耗时及 SQL 条数阈值。默认值为 0。超过任一已启用阈值时，请求结束会记录 `http.request.threshold_exceeded`，字段包括耗时、SQL 条数、阈值、请求 ID 和已验证的租户 ID。

在已配置的实例执行 `php think tenant:data-inventory <tenant_id>`，可取得当前库中含 `tenant_id` 的物理表及指定租户的逐表和总记录数。输出为 JSON。命令逐表查询，结果反映每张表查询时读到的记录数。
