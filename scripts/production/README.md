# 应用生产整包

仅在构建机准备应用。必须从已完成底座与模块采用的真实应用目录直接打包，禁止在临时目录手工拼凑上游未采用源码冒充正式应用版本。从该应用根目录按锁生成生产 vendor，禁止更新依赖或从其他目录复制。

    composer --working-dir=server install --no-dev --prefer-dist --no-scripts --optimize-autoloader
    php server/docker/scripts/prepare-vendor.php
    peanut module compile

保留优化后的类映射。制包前使用实际 autoload 引导生产应用、解析模块注册表和品牌配置。发布各端构建结果到
`server/public/`。从本目录用 Python 3.11 以上执行以下命令。

```sh
./pack.py /path/to/application v1 /path/to/output
```

把整包和 .sha256 一同交付。首次在空站点目录执行以下命令。摘要来自可信交付渠道。
多租户用实际平台域名替换示例，单租户省略 --host。

```sh
sha256sum -c server-v1.zip.sha256 &&
unzip server-v1.zip deploy.sh deploy.py &&
chmod +x deploy.sh &&
./deploy.sh server-v1.zip v1 --host platform.example.org --port 18092
```

Docker 使用 Compose、Linux 和 Python 3。宝塔将已配置 HTTPS 的域名反代到
127.0.0.1 的应用端口，保留 Host 并覆盖 X-Forwarded-Proto。打开 /install/
完成应用原生首装。MySQL 数据位于 docker/mysql。站点目录与容器内路径一致。
程序在 releases/版本/server，四个版本文件保留应用原生相对位置。
docker/ 独立维护，切换应用版本不会重建容器。

裸机使用 --native --fpm 127.0.0.1:9000，标准输入从受保护文件读取 JSON，
字段为 database_host、database_port、database_name、database_user、database_password。
安装同版本 PHP CLI、FPM 和与数据库匹配的 MySQL 客户端工具。将 docker/default.conf
交由 Nginx 加载，确保 FPM 用户可读配置并写入 shared。升级进程须有权重载 FPM，
设置 FPM_SERVICE 和指向本站 /production-health.php 的 HEALTH_URL。

在交付中心登记实例，安全写入 shared/private/delivery.json，仅允许应用用户读取，
字段为 url（HTTPS 根地址）和 token（一次签发的实例令牌）。在站点根目录按需或
由现有调度周期执行以下命令，空闲时只上报版本并退出。

```sh
docker compose --project-directory "$PWD/docker" -f docker/compose.yaml exec -T php \
  php "$PWD/current/server/app/modules/peanut/ops/upgrade.php"
```

裸机直接使用上面的 PHP 命令。管理员在应用后台确认后，下次调用领取任务。
pack.py 只生成本地整包。正式发布时在交付中心仓库执行以下命令，使用已登记的运营租户和目标实例。

    php scripts/publish-package.php 运营租户ID 实例UUID /path/to/server-v2.zip "更新说明"

命令仅发布并回读稳定版、托管摘要和目标实例在线状态、推荐版本、下发权限。仅“发布完成”表示已就绪。
出现 upgrade_hint 先核对台账，已登记的发行无需重复上传。由管理员手动下发。

迁移由目标实例实时计算，旧参数 --migrations 仅兼容。旧实例首次仍运行旧脚本，应先采用无待执行迁移的过渡版。
已有站点的 docker/default.conf 不随整包替换。启用新版部署脚本前，同步 nginx.conf.template 的维护映射和检查，
保留原站点路径和 FPM 地址，校验并重载 Nginx。维护期间只放行精确的匿名品牌 GET 和原有健康接口。
多租户探测使用首个有效的 admin-web 绑定，须有活跃租户。
手动升级可在站点根目录执行 `./deploy.sh server-v2.zip v2`。
每次使用新版本号。禁止在已发布目录内替换代码。

有迁移时先阻断动态入口，单库备份存入 backups/。维护窗口期间也应暂停外部写库作业。
失败后自动切回并恢复。若恢复失败，保留维护标记、旧版和 SQL，人工恢复并验证
数据库、current 及健康接口版本后才可撤销维护。不要直接重复迁移。
