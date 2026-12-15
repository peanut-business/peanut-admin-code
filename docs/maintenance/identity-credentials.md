# 本地身份凭据维护

先查当前实例的受保护凭据引用。数据库密码不是管理员密码；不得重装已有实例或伪造初始 grant binding。密码值不进入 argv、环境文件、Git、计划、结果或日志。

`identity:credential-recover` 默认 `--mode=initial`，仍只消费真实初始 binding、run-id 和 approved plan；原两个账号互异、从未登录及无历史会话等条件不变。

源码维护的 `--mode=current-existing-shared` 处理另一种明确状态：一个现存 active account/email credential 同时属于指定租户的唯一 active 内置 `core.tenant-owner` 和唯一 active `platform.bootstrap-owner`。它允许既往登录及额外租户 membership，保留账号、成员、角色、安装身份和 last_login_at。全部 membership、所涉租户和角色关系必须作为恢复目标明示绑定，不因指定一个租户而忽略同账号的其他身份。非共享、失活、锁定、过期或角色不明的目标仍拒绝，不隐式激活、解锁或另建账号。

未锁定账号的非负失败计数不阻止正常维护恢复；失败计数进入计划及业务审计前像。计数只在实际修改密码的同一事务内归零，不能先清除计数以取得准入，原失败安全事件保留。

此模式仅在干净、固定的源码运行环境使用正常原生 source admission。必须先正常采用当前 Identity canonical 内容；同一未发行开发版本的新内容通过原生 plugin upgrade/reconcile 接收，全部已 applied SQL 不重放。不得改写已发布版本。

预检绑定本机 principal、操作者登记、源码、资源登记及数据库 endpoint/schema/UUID。执行时通过同一数据库连接获取账号级 MySQL advisory lock。共享和独立模式在同一应用表命名空间与账号上互斥。锁从写入 attempt 前持有至事务结束，并在事务内复核锁归属。抢锁失败时不写 attempt，也不修改凭据。

维护的资源、部署目标、consumer 和可选的 endpoint 断言从独立进程环境读取。登记检查见[数据库维护输入](release-producers.md#数据库维护输入)。普通 `server/.env` 提供应用配置。缺少维护选择时拒绝执行。initial 模式仍要求真实初始 grant binding 和 approved plan。

在 `server/private/credentials/` 准备实例 owner 所有、0600、普通单链接的单行密码文件。先不加 `--execute`：

```sh
php server/think identity:credential-recover --mode=current-existing-shared \
  --owner=<actual-owner> --thread=<actual-thread> --session=<actual-session> \
  --gate=<registered-gate> --operation-id=<new-fixed-operation> \
  --tenant-code=<verified-code> --account-id=<verified-account> --credential-id=<verified-credential> \
  --approval-ref=<actual-current-authorization> \
  --password-file=server/private/credentials/<protected-file>
```

预检生成独占创建的 0600 `<operation>.plan.json`，绑定全部 membership、租户及角色的稳定 ID、状态和修订，以及平台 operator 和角色、当前 credential/security revision、失败计数、密码文件摘要及一小时内的有效期。各关系按稳定 ID 排序，`affected_tenant_ids` 明示全部受影响租户。operation 只接受 1—64 个小写 ASCII 字母、数字、点、下划线或连字符，首位为字母或数字，不截断审计身份。账号和凭据 ID 来自当前实例核对，不能默认使用 1。指定租户仍须恰有一个 active owner membership，额外 membership 既不授予新权限，也不被删除或修改。实际执行保持同一参数、来源和窗口，增加 `--execute --plan-sha256=<returned-sha256>`；逐字节重验计划、凭据文件及原生准入，在事务锁定后复核完整目标，提交前再次重验。任何 membership、租户、角色、修订或失败计数变化都使原计划失效，不能缩小快照后沿用批准。

一次操作只改一个 credential：正常密码策略与 hash、credential/security revision 各递增一次，失败计数归零，撤销该账号全部租户及平台 session/token 和 challenge，追加两个 audience 的安全事件及指定租户和平台两端业务审计。业务审计前像保留全部身份及原失败计数，元数据和结果明示全部受影响租户；不会为其他租户伪造登录 actor。额外租户既有 membership 和角色不变。成功不等于两端登录已经验证。

写入前先持久化独占 attempt，成功后持久化 result。已有 operation 文件拒绝覆盖。事务异常不手工更新 credential；提交、输出或文件写入 UNKNOWN 时停止重试，按同一 operation_id、计划 SHA、两个审计流及实际 revision 对账，再确认当前密码可用。保留私有计划、attempt、结果和必要前态；不自动回灌旧凭据、复活会话、恢复整库或启动第二次 reset。

## 已安装开发应用的独立管理员账号

使用 `--mode=current-existing-distinct` 单独恢复默认租户 Owner 或平台 bootstrap Operator。该模式接受既往登录及会话，仅处理指定管理员主体对应的 active、未锁定 email/password credential。租户目标必须只有指定租户的 membership 且没有平台 operator 关联。平台目标必须只有指定 operator 关联且没有租户 membership。保留账号、角色、租户和上次登录记录。

对由 Scaffold 生成的应用显式传入 `--scope=generated-app-development`，并用应用源码所有者身份运行。应用须已正常采用当前 Identity 制品和 native module lock，并处于干净的 Git 检出。保留应用清单与 release-versions，由原生应用身份读取器核对应用 slug、Edition 和版本。该准入要求启用 `PEANUT_INSTALLATION_SOURCE_MODE=development`，并通过应用自己的资源登记解析 `APP_ENV=development`、`PEANUT_DEPLOYMENT_TARGET=local-development` 和 `PEANUT_DATABASE_CONSUMER=host` 的已登记数据库。服务器发行版、开发运行投影和生产目标被拒绝。

以下命令为租户 Owner 预检。平台使用 `--target=platform-operator` 和该 operator 的 ID，并省略 `--tenant-code`。两个角色各自使用独立的 operation ID 和私有密码文件。

~~~sh
php server/think identity:credential-recover --mode=current-existing-distinct \
  --scope=generated-app-development \
  --owner=<actual-owner> --thread=<actual-thread> --session=<actual-session> \
  --gate=<registered-gate> --operation-id=<new-fixed-operation> \
  --target=tenant-owner --tenant-code=<verified-code> --subject-id=<verified-member> \
  --account-id=<verified-account> --credential-id=<verified-credential> \
  --resource-id=<registered-database> --endpoint-id=<registered-endpoint> \
  --approval-ref=<actual-current-authorization> \
  --password-file=server/private/credentials/<protected-file>
~~~

预检生成 `status=prepared` 的计划，绑定应用身份和 HEAD、资源登记、数据库 UUID 与 schema、Identity 采用状态及单一角色目标。调用者须先在 PHP 命令之外取得本次恢复授权。`--approval-ref` 由调用者传入，仅用于审计追溯。PHP 核对应用源码的操作系统所有者、已登记的本地开发资源和执行时的数据库账号锁。

按预检的同一参数加 `--execute --plan-sha256=<returned-sha256>` 执行。事务内按正常密码策略更新所选凭据，撤销其账号的会话、令牌和挑战，并记录所选角色对应的安全和业务审计。遇到未知结果按同一 operation ID、结果文件和该安全域的审计对账。通过正常登录确认该角色后更新应用本机的凭据引用。
