# 部署指南

> 构建与发包流程见 [RELEASE.md](RELEASE.md)。生产环境请使用 GitHub Release 中的发布包，而不是把源码仓库完整上传。

## 一、环境要求

| 组件 | 版本要求 | 备注 |
|---|---|---|
| PHP | ≥ 7.4（推荐 8.0+） | 需开启扩展：`pdo_mysql`、`mbstring`、`fileinfo`、`gd`（图形验证码依赖，缺失时验证码自动失效） |
| 数据库 | MySQL ≥ 5.7 / MariaDB ≥ 10.3 | 需 `utf8mb4` 支持 |
| Web 服务器 | Apache 2.4+ 或 Nginx | Apache 需开启 `mod_rewrite` / `.htaccess` |

### 检查 PHP 扩展

在服务器创建一个临时文件 `phpinfo.php`：
```php
<?php phpinfo();
```
访问后确认 `pdo_mysql`、`mbstring`、`fileinfo`、`gd` 已启用，用完删除该文件。

## 二、上传文件

1. 从 GitHub Release 下载 `MCLauncher-Portal-<版本号>.zip`，解压到服务器 Web 根目录（常见路径：`public_html/`、`www/`、`htdocs/`）
   - 发布包已包含 `.htaccess` 等隐藏文件；如果使用 FTP 手动上传，请开启「显示隐藏文件」选项
   - **不要把源码仓库的 `docs/`、`tools/`、`tests/`、`README.md` 上传到生产环境**
2. 确保目录结构完整，不要遗漏 `app/`、`partials/` 等子目录

## 三、设置目录权限

以下目录需要 PHP 可写（通常 755 即可，不行则 775）：

```
app/config/    安装向导写入 config.php
uploads/       头像上传目录
storage/logs/  日志目录
```

Linux 命令示例：
```bash
chmod -R 755 app/config uploads storage/logs
# 若属主不是 Web 进程用户，可能需要：
chown -R www-data:www-data app/config uploads storage/logs
```

## 四、运行安装向导

1. 浏览器访问 `http://你的域名/install.php`（也可用 `https://`）
2. 填写：
   - **站点名称**：随便填，显示在顶部栏
   - **站点 URL**：**建议留空**，框架会自动识别当前域名、协议与子目录；如需填写则以 `http://` 或 `https://` 开头、结尾不加 `/`
   - **数据库**：主机、端口、库名、账号、密码（库不存在时向导会尝试自动创建）
   - **管理员账号**：用户名、邮箱、密码
3. 点击「开始安装」，成功后页面会自动跳转首页，同时提示删除 `install.php`

> 如果安装失败，常见原因：数据库账号无 CREATE 权限。请先在主机面板手动创建数据库，再填写已有库名重试（向导支持「库已存在」的情况）。

## 五、安装完成后

1. **删除 `install.php`**（强烈推荐）。新版安装向导在检测到 `app/config/config.php` 或 `install.lock` 后会自动锁定并返回 403，不会再次进入安装流程。
2. 访问首页，用管理员账号登录，测试注册 / 登录 / 后台功能
3. 登录后进入「管理后台 → 用户管理」可管理用户
4. 清理或禁止访问非运行文件：删除旧服务器上可能残留的 `HANDOVER.md`、`README.md`、`docs/`、`tools/`、旧的 `database/schema.sql`；禁止 Web 访问 `storage/logs/`。新发布包中的 `database/schema.php` 只用于安装，请用 Nginx 规则禁止访问 `database/`，不要把它当作文档下载。Nginx 必须按第六节配置访问限制。

## 六、Nginx 配置参考

本项目的 `.htaccess` 仅对 Apache 生效。**若使用 Nginx / OpenLiteSpeed 等不读取 `.htaccess` 的环境，以下规则必须配置**，否则 `storage/logs/`、`database/`，以及旧服务器上残留的 `HANDOVER.md`、`docs/`、`tools/` 等仍可能被直接下载：

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root  /path/to/project;       # 项目根目录
    index index.php index.html;

    # 禁止访问敏感目录与安装向导（Nginx 不读取 .htaccess）
    location = /install.php { deny all; }       # 更推荐安装完成后直接删除
    location = /HANDOVER.md { deny all; }
    location = /README.md { deny all; }
    location ~ ^/(app|storage|database|docs|partials|tools|tests)/ { deny all; }
    location ~ /\.(?!well-known) { deny all; }

    # 上传目录禁止执行 PHP
    location ^~ /uploads/ {
        location ~ \.php$ { deny all; }
    }

    # 标准 PHP 转发
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;  # 按实际版本调整
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

修改后执行 `nginx -t` 测试，再 `systemctl reload nginx`。

## 七、启用 HTTPS 后的配置

编辑 `app/config/config.php`，把 Session Cookie 标记为仅 HTTPS 传输：
```php
'security' => [
    'session_cookie_secure' => true,   // 改为 true
],
```

`app.url` **无需修改**：框架始终以当前请求的协议与域名为准生成链接与静态资源地址，
因此无论 `http` / `https`、换域名、换子目录，CSS 与页面链接都不会失效。

## 八、常见问题

**Q: 访问页面空白 / 500 错误？**
A: 把 `app/config/config.php` 中 `app.debug` 临时改为 `true`，刷新页面查看具体错误，排查后改回 `false`。同时查看 `storage/logs/app-*.log`。

**Q: 提示「数据库连接失败」？**
A: 检查数据库主机、端口、账号、密码是否正确；确认数据库已创建或账号有 CREATE 权限；部分主机需用 `localhost` 而非 `127.0.0.1`。

**Q: 头像上传失败？**
A: 确认 `uploads/` 目录可写，且 PHP 已开启 `fileinfo` 扩展；图片大小不超过 2MB。

**Q: 登录后立即被踢出 / Session 丢失？**
A: 检查 `session.save_path` 是否可写；确认站点 URL 配置正确（cookie 作用域）。

**Q: CSS 不生效 / 样式丢失（页面只剩浏览器默认样式）？**
A: 按顺序排查：
1. 直接访问 `你的站点/assets/css/style.css`，看是否 200。若 404，说明 `assets/` 目录没上传完整或放错层级（必须与 `index.php` 同级）。
2. 打开页面源码看 `<link rel="stylesheet" href="...">` 的值：路径是否指向了 `.../install.php/assets/...` 这类错误地址。框架已改为按当前请求自动识别域名与子目录，**若仍出现错误路径，说明服务器上还是旧版代码，重新上传 `app/core/functions.php` 即可**。
3. 若 `https` 页面里加载的是 `http://` 资源，浏览器会按混合内容拦截——同样用新版 `functions.php` 解决（会自动跟随当前协议）。

**Q: 访问 `/install.php/`（带尾斜杠）后样式丢失？**
A: 已修复。安装页现在使用基于站点根目录的绝对资源路径，带不带尾斜杠都能正常加载 CSS。

**Q: 注册时提示「同一 IP 注册过于频繁」？**
A: 这是防批量注册的限制：同一 IP 默认 60 分钟内最多注册 3 个账号。可在 `app/config/config.php` 调整：

```php
'security' => [
    'register_max_per_ip'      => 3,   // 上限，设为 0 即关闭该限制
    'register_window_minutes'  => 60,  // 统计窗口（分钟）
],
```

统计记录保存在 `register_log` 表（覆盖新版代码后首次注册时自动创建，无需手动建表）。
若想立即解封某个 IP，删除该表中对应 `ip` 的记录即可。

**Q: 如何重新安装？**
A: 删除根目录下的 `install.lock` 和 `app/config/config.php`，再访问 `install.php`。注意：这会重新创建配置，但**不会清空已有数据**（建表用的是 IF NOT EXISTS）。

**Q: 登录/注册页没有出现验证码，或验证码图片显示为空白/破图？**
A: 图形验证码依赖 PHP 的 `gd` 扩展。先在后台「安全设置 → 验证码」看是否有黄色提示「未启用 gd 扩展」。若有，到主机面板的 PHP 管理里勾选启用 `gd` 扩展并保存，再刷新页面。确认 gd 已启用后，直接访问 `你的站点/captcha.php`，应能看到一张验证码图片。

**Q: 验证码配置（类型/扭曲度/长度）改了不生效？**
A: 验证码图片由 `captcha.php` 实时读取 `settings` 表生成。保存设置后刷新页面即生效；若浏览器缓存了旧图，点击验证码图片可强制刷新（已自动加时间戳）。

**Q: 启用验证码后自己被挡在登录页外、进不了后台怎么办？**
A: 在 phpMyAdmin（或主机面板的数据库管理）执行以下 SQL 临时关闭验证码，刷新登录页即可登录：
```sql
UPDATE settings SET value='0' WHERE `key`='captcha_enabled';
```
登录后到「安全设置 → 验证码」检查配置（建议先用「实时预览与测试」确认能正常识别，再决定是否重新开启）。
