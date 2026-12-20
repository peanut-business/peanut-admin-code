# 应用生产交付

生产仅接受交付中心生产整包或 Docker 镜像。前端静态文件不进入 Git。源代码定版与生产发布分别审核。

在已完成脚手架和模块采用的应用根目录运行 scripts/deploy-update.sh --prepare-release，按锁构建 Admin、多租户 Platform 和项目包含的 PC、H5。检查构建成功后，按 scripts/production/README.md 准备生产依赖、编译模块并使用 scripts/production/pack.py 生成整包。Docker 多阶段构建使用相同源码和依赖锁。

通过交付中心登记整包并核对目标实例、版本、备份和维护窗口。首次安装与后续升级使用随包 deploy.sh 和部署说明。不得通过服务器拉取 Git 提交更新。Docker 宿主机轮询须确认 Nginx 刷新成功，刷新失败时检查配置并使用 --sync-nginx 重试，勿重复执行迁移。

新增模块迁移使用生成时的 UTC 秒级时间戳 YYYYMMDDHHMMSS。禁止跨仓从 000001 人工编排，保留既有合法编号。发布前按实际模块组合预检编号和类名。
