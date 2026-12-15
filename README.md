# MCLauncher Portal（实验性）

一个用**原生 PHP + MySQL** 编写的程序下载站 / 账号管理后台，站点界面名称可自行配置（当前示例为「文件中转站」）。  
用于展示程序列表、版本记录和按平台分类的下载入口，并在后台同步 GitHub Release 的元数据。

> ⚠️ **实验性质项目**
>
> 本项目目前处于实验阶段，接口、数据库结构和页面行为仍可能变化，**不保证稳定性、安全性或数据兼容性**。
> 不建议直接用于关键生产环境。界面视觉参考 GitHub 的 Primer 设计语言，但与 GitHub, Inc. 无关联。

## 功能

- 账号系统：注册 / 登录 / 登出、邀请码、注册开关、登录失败限速
- 时间封禁：管理员可设置临时封禁到期时间和原因，或永久封禁；临时封禁到期自动解除，封禁账号输入正确密码登录时会看到原因和解封时间
- 账号注销与只读模式：用户可注销账号，UID、主页和作品保留；注销后仍可只读登录，30 天内可提交恢复申请，管理员审核通过后恢复；超过 30 天不能恢复
- 个人资料：昵称、邮箱、密码、头像、个人介绍；未上传头像时按用户 ID 生成固定模式的 GitHub 风格默认 identicon 头像
- 角色系统：管理员 / 创作者 / 普通用户；角色隔离后台页面和作品管理权限
- 创作者中心：普通用户提交申请 → 管理员审核 → 自动升级为创作者；创作者可管理自己的作品、版本和各平台下载项；作品表单支持填写 GitHub 仓库地址（也可把仓库地址直接粘贴到 URL 标识），自动提取 slug、关联仓库并同步 Release
- 公开作品页：`works.php?uid=1` 展示用户已发布作品，个人主页同时提供作品预览和入口
- 创作者 API Key：创作者可申请、管理员审核签发，一人一码；可在 `admin/creator_api_keys.php` 单独管理
- 管理员后台：按「基本功能 / 内容管理 / 用户数据 / 安全设置」分组导航；用户列表 + 统一账号编辑页（资料与角色、临时/永久封禁、撤销创作者身份、注销恢复审核、重置密码、删除）、创作者申请与 API Key 审核
- 程序目录：程序列表、版本列表、更新说明
- 平台下载按钮：Windows x64 / Windows ARM64 / Linux x64 / Linux ARM64
- 缺失平台自动置灰；管理员或作品创建者可在后台配置真实仓库和相对路径
- GitHub 仓库同步：读取仓库信息、Release 和平台资源，保存到 MySQL
- Release Notes 使用安全的 Markdown 渲染
- 下载采用外部仓库 302 跳转，不存储、不代理大文件
- JSON API：程序列表、程序详情、仓库列表、下载地址解析
- 可选站点 API Key；创作者个人 API Key；发布同步接口使用独立同步密钥
- `sync.php`：GitHub Release 发布后触发站点刷新，带 300 秒节流
- 下载、仓库、GitHub 同步、后台管理均按管理员 / 创作者 / 普通用户角色隔离

## 环境要求

- PHP 7.4 及以上（推荐 PHP 8.x）
- MySQL 5.7+ / MariaDB 10.3+
- 扩展：`pdo_mysql`、`mbstring`、`fileinfo`
- 可选扩展：
  - `curl`：GitHub 仓库/Release 同步
  - `gd`：图形验证码
- 不需要 Composer，也没有构建步骤
- Apache（支持 `.htaccess`）或 Nginx（**Nginx 不读取 `.htaccess`，必须按 `docs/DEPLOY.md` 配置访问限制**）

## 快速开始

1. 将**发布包 ZIP** 解压到网站根目录（不要直接上传源码仓库里的 `docs/`、`tools/`、`tests/`；本地验证也可以用源码，但生产环境请使用构建产物）
2. 确保以下目录可写：
   - `app/config/`：安装向导写入 `config.php`
   - `uploads/`：用户头像
   - `storage/logs/`：日志
3. 浏览器访问 `install.php`，填写数据库连接和管理员账号
4. 安装成功后安装向导会自动锁定（再次访问返回 403）；**仍建议删除 `install.php`**
5. 进入首页；管理员可访问 `admin.php` 进入后台
6. 在后台「下载仓库」中添加 GitHub 仓库地址
7. 在后台「程序 / 作品」中查看同步结果、版本和平台下载项
8. 普通用户可在右上角菜单或个人主页提交「申请成为创作者」；管理员在「用户数据 → 创作者申请」审核，通过后自动成为创作者
9. 创作者从右上角「创作中心」进入作品管理；作品表单可填写 GitHub 仓库地址自动同步版本，也可直接粘贴 GitHub 链接到「URL 标识」；创作者的 API Key 申请在「安全设置 → 创作者 API Key」审核签发（一人一码）

> 对外发布时请确保站点使用 HTTPS，并确认 `app/config/config.php` 永远不会提交到仓库。

## 构建与发布

正式发布流程是“源码 → 构建 → 发布包 → 手动部署”：

```bash
php tools/build.php --version 1.2.0
php tests/smoke.php
```

构建产物在 `dist/`：

- `dist/site/`：干净的站点目录
- `dist/MCLauncher-Portal-1.2.0.zip`：可直接解压到站点根目录的发布包
- `dist/MCLauncher-Portal-1.2.0.zip.sha256`：校验和
- `dist/build-manifest.json`：文件清单

发布包不包含 `app/config/config.php`、`install.lock`、用户上传文件、日志、`docs/`、`tools/`、`tests/`、原始 `database/schema.sql` 等内容；数据库结构会在构建时从 `database/schema.sql` 生成 `database/schema.php`。

GitHub Actions 流程：

- push 到 `main` 或创建 PR：只跑 CI（PHP 语法检查 + 构建 + 冒烟测试），不发布
- 推送 `v*` tag 或手动触发 `Build and Release`：构建并创建 GitHub Release，附件为 ZIP、校验和、构建清单
- 当前采用**手动部署**：从 Release 下载 ZIP，通过主机面板上传；不要覆盖线上 `app/config/config.php` 和 `install.lock`

详细步骤见 [docs/RELEASE.md](docs/RELEASE.md) 和 [docs/DEPLOY.md](docs/DEPLOY.md)。

## 数据与下载

程序文件不保存在本站。管理员只维护下载仓库基础地址，客户端或前台下载按钮会通过 `download.php` 做 302 跳转。

程序版本来自 GitHub Release 同步；同步失败或仓库被禁用时，对应平台按钮会显示为不可用。版本更新说明在前台按 Markdown 渲染。

## API 与 Key

公共 JSON 接口位于 `api/`：

```text
GET /api/programs.php
GET /api/program.php?slug=mclauncher
GET /api/repositories.php
GET /api/download.php?repo=1&path=...
```

可选的 JSON API Key 在后台「安全设置」中生成。请求可用：

```http
X-API-Key: <key>
```

或：

```http
Authorization: Bearer <key>
```

发布同步接口：

```http
POST /sync.php
X-Sync-Key: <同步密钥>
```

同步密钥与 JSON API Key **分开生成**，并在服务端做 300 秒节流。

创作者个人 API Key 由创作者在「创作中心 → API Key」申请，管理员在「安全设置 → 创作者 API Key」审核签发或吊销。每人最多一条记录（一人一码），生效后同样可以调用 `/api/*.php`。

更多说明见 [docs/DOWNLOAD.md](docs/DOWNLOAD.md)。

## 与 MCLauncher 的发布流程配合

外部发布工作流（例如 MCLauncher 仓库的 GitHub Actions）可以在创建/更新 Release 后调用：

```text
POST https://你的站点/sync.php
X-Sync-Key: <同步密钥>
```

建议使用两个独立 Secret：

```text
PHP_API_KEY   -> 启动器内置的 JSON API Key
SYNC_API_KEY  -> 仅用于发布后触发 /sync.php
```

这样启动器客户端里的 Key 不会拿到触发同步的权限。

## 安全说明

- API Key / 同步密钥由 24 字节随机数生成（48 位十六进制）
- 服务端比较使用 `hash_equals()`
- 项目默认不提交 `app/config/config.php`、数据库导出、运行日志和用户上传内容
- 站点数据库内当前以明文保存站点 API Key / 同步密钥 / 创作者个人 API Key；数据库或面板被入侵时可能泄露
- 启动器内置的 JSON API Key 可以被从客户端包中提取，只能作为防爬虫/防误用门槛
- 同步密钥不进入启动器，风险范围更小，但仍应视为共享密钥
- 建议强制 HTTPS、定期轮换密钥、限制数据库权限
- 安装后安装向导自动锁定；发布包已排除 `docs/`、`tools/`、`tests/`、原始 `database/schema.sql` 等内容，但仍应禁止 Web 访问 `storage/logs/`，并在旧服务器上清理残留的 `HANDOVER.md`、`docs/`、`tools/`、`database/schema.sql`（Nginx 必须配置访问规则，见 `docs/DEPLOY.md`）

## 本地测试工具

仓库附带可选的本地工具（都不需要上传服务器）：

- `tools/build.php`：构建发布包（需要 PHP CLI）
- `tests/smoke.php`：对构建产物做冒烟测试
- `tools/api_probe.py`：命令行测试程序列表、版本和平台资源
- `tools/api_probe_qt.py`：PyQt6 图形化测试界面

图形工具需要本地安装 PyQt6（可选）。

## 文档

- [docs/README.md](docs/README.md) — 项目总览
- [docs/DEPLOY.md](docs/DEPLOY.md) — 部署说明
- [docs/STRUCTURE.md](docs/STRUCTURE.md) — 目录结构
- [docs/EXTEND.md](docs/EXTEND.md) — 扩展开发
- [docs/DOWNLOAD.md](docs/DOWNLOAD.md) — GitHub 同步、下载 API 和 Key 说明
- [docs/DESIGN.md](docs/DESIGN.md) — UI 设计规范
- [CHANGELOG.md](CHANGELOG.md) — 版本更新记录

## 界面与致谢

界面采用 GitHub 风格的浅色设计：白底、细灰边框、绿色主按钮、蓝色链接和紧凑列表。设计语言参考 GitHub Primer，不代表与 GitHub 有任何官方关联。

## License

[MIT](LICENSE)
