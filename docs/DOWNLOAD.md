# 下载仓库接口

本功能不保存文件，也不代理大文件流量。管理员登记外部下载仓库基础地址；GitHub 仓库地址会被自动解析，首次访问时将仓库信息、Release、平台下载项同步并保存到 SQL（`programs` / `program_versions` / `program_assets`）。前台展示 GitHub 风格的程序列表和版本下载页。

## 自动同步规则

- 仓库地址是 GitHub 仓库根地址时（例如 `https://github.com/kongxia114/MCLauncher/`）自动同步。
- 同步内容包括：仓库名称、介绍、语言、发布者、每个 Release、Release 说明、标签、发布日期、资源文件。
- Release 资源按名称识别平台：Windows x64、Windows ARM64、Linux x64、Linux ARM64；`Source code` 自动跳过。
- 资源地址使用「仓库基础地址 + `releases/download/<tag>/<asset>`」拼接，不复制文件到本站。
- 30 分钟内不重复自动拉取；管理员可在「下载仓库」点「同步」强制刷新。
- 同步失败会记录到仓库的 `last_sync_error`，管理员页面可见。可设置服务器环境变量 `GITHUB_TOKEN` 提高 GitHub API 限额。
- 程序发布者使用添加仓库的管理员网站账号；旧仓库会自动归到最早的管理员账号。

## 前台流程

版本更新内容按 Markdown 渲染，支持标题、列表、粗体、行内代码、代码块、链接、自动链接、删除线和分隔线；原始 HTML 会被转义。API 中的 `notes` 仍返回原始 Markdown 文本。

```text
主页（入口）
  ↓ 浏览程序下载
/downloads.php（程序列表，显示发布者账号）
  ↓ 点击程序
/program.php?slug=...（版本列表 + 平台下载按钮）
  ↓ 点击平台按钮
/download.php?asset=ID（302 跳转外部仓库，并计数）
```

- 主页只负责入口，不直接列出下载项。
- 程序列表显示程序名、介绍、语言、发布者 `@username`、最新版本、更新时间和下载次数。
- 程序详情显示发布者、版本列表、更新内容，以及固定的平台按钮。
- 平台按钮固定为 Windows x64、Windows ARM64、Linux x64、Linux ARM64；没有配置或仓库被禁用的平台显示为灰色禁用按钮。

## 管理员后台

### 程序管理

```text
/admin/programs.php
```

- 添加/编辑/删除程序
- 程序名称、URL 标识（例如 `mclauncher`）、介绍、语言/分类、排序、是否发布
- 程序创建时会记录当前管理员账号，前台显示为发布者
- 点击「版本管理」进入版本列表

### 版本管理

```text
/admin/versions.php?program=ID
```

- 添加/编辑/删除版本
- 版本号、标题、更新内容、渠道（正式/测试）、发布日期、是否发布
- 点击「下载项」进入平台的下载配置

### 下载项管理

```text
/admin/assets.php?version=ID
```

- 为版本选择平台
- 选择管理员登记的下载仓库
- 填写仓库内相对路径
- 可选填写按钮文字、文件名、大小、SHA-256
- 缺少某个平台时，前台详情页仍会显示该平台按钮，只是置灰

### 下载仓库

```text
/admin/downloads.php
```

- 添加/编辑外部仓库基础地址
- 名称可留空，留空时自动使用域名
- 设置排序、启用/禁用
- 填 GitHub 仓库地址时，前台首次访问自动同步仓库和 Release；也可手动点「同步」
- 查看最后同步时间和同步错误
- 查看下载跳转次数
- 删除前会检查是否已被程序下载项使用

仓库地址示例：

```text
https://bmclapi2.bangbang93.com/
https://github.com/kongxia114/MCLauncher/
https://example.com/downloads/
```

地址必须是 `http` 或 `https`，不能包含账号密码、查询参数或锚点；保存时会统一补上结尾 `/`。

## 公共接口

### 获取启用仓库

```http
GET /api/repositories.php
```

返回启用仓库列表。

### 解析下载地址

```http
GET /api/download.php?repo=1&path=version/1.20.1/json
```

返回解析后的完整地址；`path` 只能是仓库下的相对路径，不能带协议、`..`、反斜杠、查询串或锚点。

### 程序列表 JSON

```http
GET /api/programs.php
```

返回已发布程序、发布者、最新版本和下载次数。

### 程序详情 JSON

```http
GET /api/program.php?slug=mclauncher
```

返回程序资料、`latest`（优先最新正式版，否则最新版本）和全部版本。每个版本包含固定平台数组：

```json
{
  "platform": "windows-x64",
  "label": "Windows x64",
  "available": true,
  "asset": {
    "id": 1,
    "file_name": "MCLauncher-5.2.5-win-x64.zip",
    "size": 46456154,
    "sha256": "...",
    "url": "https://github.com/.../releases/download/...",
    "download_url": "https://站点/download.php?asset=1"
  }
}
```

没有对应资源或仓库被禁用时 `available` 为 `false`，不返回 `asset`。这两个接口只读数据库并把数据 JSON 化，不保存、不代理二进制文件；会按仓库同步 TTL 触发 GitHub 元数据刷新。文件本体始终是外部仓库地址。

### API Key（可选）

后台「安全设置 → JSON API 访问密钥」可以生成密钥：

- 生成后，所有 `/api/*.php` 请求必须携带密钥
- 支持请求头：

```http
X-API-Key: <key>
```

或：

```http
Authorization: Bearer <key>
```

- 支持临时测试参数 `?key=<key>`，但更容易进入访问日志，建议使用请求头
- 不带密钥或密钥错误返回 401 JSON
- **网页、`program.php` 和 `download.php` 不受影响**，前台下载按钮不需要 key
- 关闭校验：后台点「关闭校验」，接口恢复公开
- 重新生成会让旧 key 立即失效

API Key 只能挡住普通爬虫和随机脚本；公开网页本身仍可被浏览。启动器里携带的 key 也可能被提取，因此它不是强安全机制。

### 创作者个人 API Key（一人一码）

- 只有创作者（或管理员）可以在「创作中心 → API Key」提交申请；普通用户不能直接申请
- 每个创作者最多一条 API Key 记录，管理员在「安全设置 → 创作者 API Key」审核签发或吊销
- 个人 Key 与站点总 Key 都是 `/api/*.php` 的可接受凭据；站点总 Key 仍用于启动器内置密钥
- 吊销后旧 Key 立即失效，创作者可以重新申请；账号被管理员改为普通用户时其个人 Key 会自动吊销

### 发布后同步接口

GitHub Actions 发布工作流创建 Release 后会请求：

```http
POST /sync.php
X-Sync-Key: <同步密钥>
```

- 使用后台「安全设置 → 发布同步密钥」单独生成的密钥，不再复用启动器 JSON API 的 `api_key`
- GitHub 仓库需要配置 Secret **`SYNC_API_KEY`**
- 需要站点先启用同步密钥，否则 `/sync.php` 返回 503，避免公开触发同步
- 只接受 POST；返回 JSON 同步结果
- 同一站点 300 秒内最多强制同步一次，超过返回 429，避免密钥被滥用
- 不抓文件，只刷新 GitHub 仓库/Release 元数据到 SQL

### 密钥安全说明

- JSON API Key、同步密钥和创作者个人 API Key 都是 `random_bytes(24)` 生成的 48 位十六进制字符串（192 位随机熵）
- 站点总 Key 和同步密钥比较使用 `hash_equals()`；创作者个人 Key 通过数据库唯一索引匹配，并校验对应用户仍是启用状态的创作者/管理员
- 站点总 Key、同步密钥保存在 MySQL `settings` 表的明文字段中；创作者个人 Key 保存在 `creator_api_keys` 表中（当前也为明文，需在页面上展示给创作者）；数据库或面板被攻破时可能泄露
- 创作者个人 Key 每个用户最多一条记录，吊销/降级时旧 Key 失效
- GitHub Actions Secret 由 GitHub 加密保存，只在 workflow 中注入
- JSON API Key 会编译进启动器客户端，任何人都可能从发布包中提取；它只能作为防爬虫/防误用的门槛，不是强安全凭据
- 同步密钥只用于 `/sync.php`，不进入启动器客户端；但仍应视为共享密钥
- 优先使用请求头，不建议把密钥放在 URL 查询参数里（会进访问日志）
- 建议站点强制 HTTPS 并开启 HSTS，定期轮换两份密钥；如需更低风险，可进一步改为数据库只存哈希

### 下载入口

```http
GET /download.php?asset=ASSET_ID
```

用于程序版本页的下载按钮：校验程序、版本、下载项和仓库均处于发布/启用状态，增加下载计数后 302 跳转到外部仓库。

原有的：

```http
GET /download.php?repo=REPOSITORY_ID&path=RELATIVE_PATH
```

仍然保留，用于按仓库直接跳转。

## 限制

- 本站不存储文件，上传/更新文件请到真实仓库域名维护。
- PHP 不转发文件内容，只返回地址或 302 跳转；大文件不会占用本站 4Mbps 带宽。
- 仓库地址由管理员填写，客户端只能提供相对路径，不能切换到其他域名。
- 仓库管理和程序管理需要管理员会话 + CSRF 校验。
- 建议在 HTTPS 下使用；如果仓库本身是 HTTP，跳转目标仍由仓库自己负责。

