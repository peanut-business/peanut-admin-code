# 移动端

本工程使用 uni-app x，App 端由根目录的 `manifest.json` 启用蒸汽模式。开发环境使用 Node 22 和 pnpm 9.15.6。

- `pnpm install --frozen-lockfile` 安装工具链。
- `pnpm run dev:h5` 启动 H5 开发环境。需要代理时，在 `.env.local` 写入本应用已登记的 `VITE_API_PROXY_TARGET`。
- `pnpm run build:h5` 生成 `dist/build/h5`，并支持 `--outDir`。部署入口为 `/mobile/`。H5 可使用同源后端。
- `pnpm run build:mp-weixin` 生成微信开发者工具可导入的目录 `dist/build/mp-weixin`。
- App 端先配置本应用的 `VITE_APP_BASE_URL` 和 AppID，再运行 `pnpm run prepare:pages`，用 HBuilder V 5.38 打开工程并选择目标设备。模块作者可传 `--development` 读取本地模块声明。微信登录和原生支付需要本应用对应的平台参数。

宿主页面在 `pages.base.json` 中维护，模块页面由 `src/modules/<模块>/contribution.ts` 声明。在模块贡献的页面中使用 `@/` 开头的应用根路径导入源码，以便编译时保留公共页面地址。编译前会按选择的模块生成 `pages.json`、页面源码和插槽，H5 与小程序发行构建在独立编译目录内完成装配。

同一底座可连接不同后端。底层请求复用 Peanut Client，`network/client.ts` 接收响应解析器和会话来源。`network/peanut.ts` 定义本应用的 API 地址和 Peanut 响应格式。站点接口与模块接口各自调用这个接入层。
