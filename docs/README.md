# PHP 网站框架（含账号系统）

一个开箱即用的基础 PHP 网站框架，自带**完整账号系统**与**管理员后台**，采用 GitHub（Primer）风格的浅色 UI。代码为纯原生 PHP 直访文件结构，无需 Composer，发布包解压到服务器即可运行。

## ✨ 功能特性

- **账号系统**：注册 / 登录 / 登出，密码 `bcrypt` 加密存储；管理员 / 创作者 / 普通用户三种角色；支持临时/永久封禁、封禁登录提示、账号注销与只读模式、30 天内恢复申请
- **个人资料**：修改昵称、邮箱、密码，上传头像；未上传头像时按用户 ID 生成固定的 GitHub 风格 identicon 默认头像
- **公开个人主页**：`user.php?uid=1` 展示默认/上传头像、昵称、用户名、角色、注册时间和个人介绍（邮箱仅本人/管理员可见）
- **公开作品页**：`works.php?uid=1` 展示用户已发布作品；个人主页有作品预览和入口
- **创作者中心**：普通用户提交创作者申请，管理员审核通过后自动升级；创作者在创作中心管理自己的作品、版本和下载项；作品表单支持填写 GitHub 仓库地址，自动提取 slug、关联 GitHub 下载仓库并同步 Release
- **创作者 API Key**：创作者可申请、管理员审核签发，一人一码；`admin/creator_api_keys.php` 是独立管理页
- **管理后台账号编辑**：用户列表只保留编辑入口，所有账号操作集中在编辑页：资料、角色、临时/永久封禁（含原因和到期自动解除）、撤销创作者身份、注销恢复审核、重置密码和删除；封禁后已登录会话立即失效
- **管理员后台**：按「基本功能 / 内容管理 / 用户数据 / 安全设置」分组；仪表盘统计、用户列表及恢复申请筛选、创作者申请审核、创作者 API Key 管理；管理员登录后直接进入后台
- **下载仓库**：管理员登记外部仓库基础地址，提供启用仓库列表、下载地址解析和 302 跳转接口，不保存文件、不代理大文件流量
- **程序下载中心**：主页入口 → 程序列表（显示发布者账号）→ 版本列表；Windows x64 / ARM64 / Linux x64 / ARM64 平台按钮固定展示，未提供的平台自动置灰
- **GitHub 自动同步**：管理员登记 GitHub 仓库地址后，首次访问自动拉取仓库信息、Release 和平台资源并保存到 SQL；带 30 分钟缓存、手动同步和错误提示
- **程序 JSON API**：`api/programs.php` 返回程序列表，`api/program.php?slug=...` 返回版本、平台可用性和外部下载地址，不代理二进制文件
- **Release Notes**：前台按 Markdown 渲染标题、列表、粗体、代码和链接；API 仍返回原始 Markdown
- **JSON API Key**：后台可生成/轮换/关闭站点 API Key；开启后 `/api/*.php` 需要 `X-API-Key` 或 `Authorization: Bearer`，站点 API Key 与创作者个人 API Key 都可使用；网页和下载跳转不受影响
- **发布后同步**：GitHub Actions 创建 Release 后调用 `POST /sync.php`（使用独立的 `SYNC_API_KEY`，300 秒节流），立即刷新站点版本数据
- **注册开关**：后台「基本功能」可切换注册模式——开放注册 / 邀请制（凭邀请码） / 关闭注册；邀请码 12 位纯随机、一次性使用
- **顶部栏用户菜单**：右上角显示头像与用户名，下拉可进入我的主页 / 账号设置 / 账号注销或恢复申请 / 管理后台（管理员）、创作中心（创作者）、申请成为创作者（普通用户）/ 退出
- **一键安装向导**：首次访问自动引导配置数据库与管理员账号，幂等可重复执行；安装完成后自动进入首页
- **自动识别部署环境**：站点域名、协议、子目录均从当前请求自动推导，`app.url` 留空即可，换域名不会导致 CSS / 链接失效
- **安全防护**：PDO 预处理防 SQL 注入、CSRF Token、XSS 转义、登录失败限速防暴力破解、同 IP 注册频率限制（默认 1 小时 3 个，防批量注册）、Session 安全加固
- **目录保护**：`.htaccess` 禁止访问 `app/`、`storage/`、`database/` 等敏感目录，`uploads/` 禁止执行 PHP；Nginx 环境需按 [DEPLOY.md](DEPLOY.md) 配置等效规则
- **易于扩展**：清晰的目录结构 + 详细文档，新增页面 / 模型 / 数据表都有章可循

## 🚀 快速开始

### 环境要求

- PHP 7.4 及以上（推荐 8.0+），需开启 `pdo_mysql`、`mbstring`、`fileinfo` 扩展
- MySQL 5.7+ 或 MariaDB 10.3+
- Apache（支持 `.htaccess`）或 Nginx（需自行配置规则，见 [DEPLOY.md](DEPLOY.md)）

### 安装步骤

1. 从 GitHub Release 下载发布包 ZIP，解压到服务器 Web 根目录（如 `public_html` 或 `www`）；不要把源码仓库的 `docs/`、`tools/`、`tests/` 上传到生产环境
2. 确保以下目录可写（权限 755 或 775）：
   - `app/config/`（安装向导要写入 `config.php`）
   - `uploads/`（头像上传）
   - `storage/logs/`（日志）
3. 浏览器访问 `http://你的域名/install.php`
4. 按向导填写站点信息、数据库连接、管理员账号，点击「开始安装」
5. 安装成功后安装向导会自动锁定（返回 403）；仍建议删除根目录下的 `install.php`
6. 访问首页即可开始使用

## 📁 文档导航

| 文档 | 说明 |
|---|---|
| [RELEASE.md](RELEASE.md) | 构建、GitHub Release 与手动部署流程 |
| [DEPLOY.md](DEPLOY.md) | 部署指南：上传、权限、Nginx 配置、常见问题 |
| [STRUCTURE.md](STRUCTURE.md) | 目录结构与各文件职责说明 |
| [EXTEND.md](EXTEND.md) | **扩展开发指南：如何新增页面、模型、数据表、后台菜单** |
| [DOWNLOAD.md](DOWNLOAD.md) | 下载仓库、管理员后台和公共下载 API |
| [DESIGN.md](DESIGN.md) | UI 设计规范（GitHub 风格） |
| [../database/schema.sql](../database/schema.sql) | 数据库表结构源文件（构建时生成 `schema.php`） |

## 🔒 安全提醒

- 生产环境请将 `app/config/config.php` 中 `app.debug` 设为 `false`
- 启用 HTTPS 后，将 `security.session_cookie_secure` 改为 `true`（HTTPS 请求下代码也会自动强制 Secure）
- 安装完成后安装向导会自动锁定（返回 403）；仍建议删除 `install.php`
- 发布包不包含原始 `database/schema.sql`，而使用构建时生成的 `database/schema.php`
- `config.php` 含数据库密码，已在 `.gitignore` 中排除，切勿提交到公开仓库
