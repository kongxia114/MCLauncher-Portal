# 构建、发布与手动部署

本项目的正式流程是：

```text
源码 → 构建 → 发布包（GitHub Release）→ 手动部署
```

GitHub 仓库只保存源码、构建脚本和文档；`dist/` 构建产物不提交，通过 GitHub Releases 分发。当前**不自动部署到服务器**，部署由维护者从 Release 下载 ZIP 后在主机面板手动完成。

## 流程概览

```text
push main / 创建 PR
  └─ CI：PHP 语法检查 + 构建 + 冒烟测试（不发布）

推送 v1.0.0 tag / 手动触发 Build and Release
  └─ Build Job：构建 ZIP、SHA-256、构建清单
       └─ Release Job：创建或更新 GitHub Release

GitHub Release
  └─ 手动下载 ZIP → 主机面板覆盖上传 → 上线检查
```

## 本地构建

要求：

- PHP CLI 7.4+（推荐 8.x）
- 打包能力：PHP `zip` 扩展，或者系统可用的 `zip`（Linux）/`tar.exe`（Windows）
- 不需要 Composer 或 npm

在仓库根目录执行：

```bash
php tools/build.php --version 1.0.0
php tests/smoke.php
```

Windows 本地 PHP 如果没有启用 `zip` 扩展，构建脚本会自动回退到 `tar.exe`；GitHub Actions 使用 ZipArchive 打包。推荐本地直接启用 PHP 的 `zip` 扩展。

构建产物：

```text
dist/site/                                       干净的可部署站点目录
dist/MCLauncher-Portal-1.0.0.zip                 发布包（根目录直接是站点文件）
dist/MCLauncher-Portal-1.0.0.zip.sha256          SHA-256 校验和
dist/build-manifest.json                         版本、提交、文件清单与哈希
```

`php tests/smoke.php` 不连接真实数据库，会验证：

- 发布包内容和构建清单
- `install.php` 已安装时 GET/POST 均返回 403
- 安全响应头和 HTTPS 下的 Secure Cookie / HSTS
- 默认不信任 `X-Forwarded-For`
- `with_input()` 不把密码等敏感字段写入 Session
- `database/schema.php` 不会通过 Web 泄露原始 SQL 内容

## 构建包里有什么

采用白名单复制，只包含运行时文件：

- 根目录 PHP 页面、`admin/`、`api/`、`app/`、`assets/`、`partials/`
- `.htaccess` 文件（Apache 用）
- `app/config/config.example.php`
- `database/.htaccess` 和构建生成的 `database/schema.php`
- `uploads/.htaccess`、`storage/.htaccess`、`storage/logs/.gitkeep`
- `install.php`（安装后会自动锁定，仍建议删除）
- `LICENSE`

以下内容不会进入发布包：

```text
app/config/config.php         线上配置（数据库密码）
install.lock                  线上安装锁
uploads/ 中的用户头像
storage/logs/*.log            运行日志
docs/ tools/ tests/           开发文档与工具
README.md HANDOVER.md         项目说明/内部交接文档
database/schema.sql           原始 SQL（构建时生成 schema.php 代替）
MCLauncherUpdated.zip         旧包
.git/ .github/                Git 与 CI 配置
dist/                         构建输出
```

> `database/schema.php` 是 PHP 文件，直接通过 Web 访问时不会输出原始 SQL。安装向导会优先读取它；源码仓库中没有它时会回退读取 `database/schema.sql`。

## GitHub Actions

### CI

`.github/workflows/ci.yml`

- 触发：push 到 `main`、创建 PR
- 执行：`php tools/build.php` + `php tests/smoke.php`
- 上传 CI artifact，不创建 Release，不部署

### Release

`.github/workflows/release.yml`

- 触发方式一：推送 `v*` tag，例如 `v1.0.0`
- 触发方式二：Actions → **Build and Release** → Run workflow，填写版本号（不带 v，例如 `1.0.0`）
- Build Job 只构建一次，Release Job 使用同一个构建产物创建 Release
- Release 附件：ZIP、`.sha256`、`build-manifest.json`
- 同一个 tag 再次运行会更新已有 Release 的附件

如果 Release Job 报权限错误，请在仓库的 **Settings → Actions → General → Workflow permissions** 中允许 **Read and write permissions**。

## 手动部署

1. 在 GitHub Release 中下载 `MCLauncher-Portal-<版本号>.zip`，并保存对应的 `.sha256`。
2. 备份线上 `app/config/config.php` 和数据库。
3. 解压 ZIP 到站点 Web 根目录，覆盖同名的运行时文件。
4. **保留线上运行数据**，不要在服务器上删除或覆盖：
   - `app/config/config.php`
   - `install.lock`
   - `uploads/` 中的用户头像
   - `storage/logs/` 中的日志
5. 发布包本身不包含上面这些文件，正常覆盖上传不会动到它们；但不要用“先删除整个目录再上传”的方式。
6. 登录后台，确认首页、登录、程序列表、下载跳转正常。
7. v1.1.0 起，首次访问会自动给 `users.role` 补充 `creator` 枚举值，并懒创建 `creator_applications`、`creator_api_keys` 表（不需要手动执行 SQL）。v1.2.0 起还会自动为 `users` 补充 `ban_until`、`ban_reason`、`cancelled_at` 以及 `recovery_*` 字段。如果数据库账号缺少 `ALTER`/`CREATE` 权限，请先在数据库面板执行等价的 `ALTER TABLE users MODIFY COLUMN role ENUM('admin','creator','user') NOT NULL DEFAULT 'user'`，并给应用数据库账号补齐建表权限。
8. 登录后台检查「基本功能 → 注册与邀请」「安全设置 → 验证码与接口密钥」「用户数据 → 创作者申请」「安全设置 → 创作者 API Key」页面是否正常；再检查「程序 / 作品」和前台公开作品页。

## 上线前的一次性清理

如果服务器以前直接上传过源码，下面这些旧文件不会因为覆盖发布包而自动消失，需要手动删除或禁止访问：

```text
HANDOVER.md
README.md
docs/
tools/
tests/
database/schema.sql
storage/logs/ 里的旧日志
MCLauncherUpdated.zip
```

并把 `docs/DEPLOY.md` 中的 Nginx 访问限制规则配置到站点，重点禁止：

```text
/app/
/storage/
/database/
/docs/
/partials/
/tools/
/tests/
/install.php
```

`uploads/` 需要禁止执行 PHP。Nginx 配置示例见 [DEPLOY.md](DEPLOY.md)。

## 上线后检查

```bash
SITE=https://你的域名

curl -s -o /dev/null -w 'home=%{http_code}\n' "$SITE/"
curl -s -o /dev/null -w 'install=%{http_code}\n' "$SITE/install.php?step=finished"
curl -s -o /dev/null -w 'schema=%{http_code}\n' "$SITE/database/schema.sql"
curl -sI "$SITE/" | grep -Ei 'x-frame-options|strict-transport-security|content-security-policy|referrer-policy'
```

预期：

- 首页 200
- `install.php?step=finished` 403（如果已删除则为 404）
- 旧 `database/schema.sql`、`HANDOVER.md` 等敏感文件 403/404，不能返回 200 内容
- 响应头包含 `X-Frame-Options`、`Content-Security-Policy`、`Referrer-Policy` 等；HTTPS 下包含 `Strict-Transport-Security`

## 版本与回滚

- 发布版本使用 `v1.0.0` 形式的 tag；每个 tag 对应一个 Release 和固定 ZIP。
- 出问题时从 GitHub Release 下载上一个版本的 ZIP，按同样步骤覆盖上传即可回滚。
- 回滚不会自动恢复数据库结构，涉及表结构变更时需要另外处理。

## 后续自动化部署

当前为手动部署。后续如果主机支持 **SFTP/SSH**（优先）或 **FTPS**，可以再新增 Deploy Job：

- 通过 GitHub Secrets 保存主机、账号、密码或 SSH Key
- 使用 GitHub Environment（如 `production`）开启人工批准
- 只上传构建产物，不删除 `app/config/config.php`、`install.lock`、`uploads/`、`storage/logs/`
- 上传后自动执行一次上线检查

在主机确认支持上述协议之前，不添加自动部署 Job，避免误删线上运行数据。
