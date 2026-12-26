<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派智储（WPSSS）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# 文派智储（WPSSS）

文派智储（WPSSS）是一款面向 WordPress 的媒体库对象存储卸载与静态加速插件（当前版本 `0.9.3`），原生支持阿里云 OSS、腾讯云 COS、七牛云 KODO、华为云 OBS 四大国内云厂商，同时兼容火山引擎 TOS 与 Amazon S3 协议，支持绑定自定义 CDN 域名加速媒体访问。插件仅将媒体库附件托管至对象存储桶，网页正文仍由您的源站服务器提供。

## 核心功能

- **四大国内云厂商原生驱动**：内置阿里云 OSS、腾讯云 COS、七牛云 KODO、华为云 OBS 轻量原生驱动，并支持火山引擎 TOS 与 Amazon S3 兼容存储，无需引入庞大第三方 SDK。
- **公开读与私有签名 URL**：支持公开读直链、自定义 CDN 访问域名、云端图片处理样式与原图保护，并支持私有存储桶临时签名 URL 访问。
- **队列上传与大文件分片**：支持新上传附件同步入桶、已有媒体后台队列批量补传与失败自动重试；阿里云 OSS 与 S3 兼容驱动支持大文件分片上传。
- **WooCommerce 私有下载兼容**：自动适配 WooCommerce 虚拟与可下载商品文件路径，结合对象存储签名地址保护付费数字资源。
- **一键拉回本地与安全卸载**：默认保留本地文件副本，支持随时将云端媒体拉回本地服务器、解除附件远端标记与安全卸载清理。
- **WP-CLI 运维命令**：内置完整的 `wp sss` 命令行工具（`status`、`probe`、`doctor`、`offload`、`pull`、`scan`、`rewrite` 等），便于批量迁移、连通性检测与自动化巡检。
- **单站点与兼容边界**：单站点开箱即用，多站点环境支持 `sites/{blog_id}/` 路径隔离与网络级默认配置；腾讯云 COS、华为云 OBS 与七牛云 KODO 的大文件上传目前采用单请求方式，百兆以上大文件建议优先使用阿里云 OSS 或 S3 兼容存储。

## 界面预览

![文派智储概览工作台](.wordpress-org/screenshot-1.png)

## 运行要求

- WordPress 6.2 及以上（已测试至 7.2）
- PHP 7.4 及以上

## 安装与快速开始

1. 下载最新安装包，在 WordPress 后台进入「插件 → 安装插件 → 上传插件」并激活，或将 `wpsss` 目录上传至 `/wp-content/plugins/` 后激活。
2. 激活后进入后台「文派智储」设置页，选择云服务商并填写存储桶名称、所在区域与访问密钥（默认保留本地副本，降低切换风险）。
3. 在「工具」页点击「测试连通」（或在服务器运行 `wp sss probe` 与 `wp sss doctor`）确认读写权限正常。
4. 测试通过后上传新媒体，附件访问地址会自动切换为存储桶域名或自定义 CDN 域名；插件通过 `https://updates.wenpai.net` 提供版本更新检查。

## 在线试用

无需本地部署，直接在浏览器中通过文派体验场（WordPress Playground）打开预装环境试用：

- [在文派体验场试用文派智储](https://play.wenpai.net/playground.html?blueprint-url=https://play.wenpai.net/blueprints/wpsss.json&brand=wenpai)

## 相关链接

- 产品主页：https://wpcy.com/wpsss
- 使用文档：https://wpcy.com/document
- 更新日志：https://wpcy.com/changelog/wpsss
- 社区支持：https://meta.cyberforums.com/c/wenpai-org/2

## 本地验证

```bash
bash scripts/gate.sh verify-all
```

## 开源许可与致谢

本项目基于 [GPLv2 or later](LICENSE) 开源许可发布。另请参阅 [`NOTICE`](NOTICE) 文件：本项目在驱动设计上参考了 `sy-records` 基于 Apache-2.0 协议发布的 WordPress 对象存储插件，未内嵌其源码。
