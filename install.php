<?php
declare(strict_types=1);

/**
 * 安装向导：首次访问时配置数据库 + 管理员账号。
 *
 * 流程：
 *   1. 若已存在 app/config/config.php 或 install.lock → 视为已安装，永久锁定本文件。
 *   2. 收集数据库信息与管理员账号。
 *   3. 测试连接 → 必要时创建库 → 生成 app/config/config.php → 建表（优先 schema.php，源码环境回退 schema.sql）→ 创建管理员。
 *   4. 写入 install.lock，提示删除本文件。
 *
 * 幂等：建表用 IF NOT EXISTS；创建管理员前先查询是否存在。
 */

// 最小启动：本文件不能走 bootstrap（bootstrap 的 config() 在未安装时会跳回这里造成循环）
$requestIsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') == 443)
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

require __DIR__ . '/app/core/functions.php';   // 提供 e() / base_path() / logger() 等，但不调用 config()
require __DIR__ . '/app/core/csrf.php';
require __DIR__ . '/app/core/database.php';

use App\Core\Csrf;
use App\Core\Database;

// 资源路径前缀：根目录部署为 ''，子目录部署为 '/xxx'。
// 用绝对路径，避免 /install.php/（带尾斜杠）时相对路径被解析成 /install.php/assets/...
$assetBase = web_base_path();
$homeUrl   = $assetBase . '/index.php';

const LOCK_FILE = __DIR__ . '/install.lock';
const CONFIG_FILE = __DIR__ . '/app/config/config.php';
const SCHEMA_FILE = __DIR__ . '/database/schema.sql';
const SCHEMA_PHP_FILE = __DIR__ . '/database/schema.php';

/* 只要出现配置文件或锁文件，就视为已安装并永久锁定安装向导（与 Discuz! 的 install.lock 类似）。
   不能通过任何 URL 参数绕过；重新安装必须手动删除这两个文件。 */
$isInstalled = is_file(CONFIG_FILE) || is_file(LOCK_FILE);
$errors = [];
$success = false;
$step = $_GET['step'] ?? 'form';

/* ---------- 已安装：安装向导永久锁定 ---------- */
if ($isInstalled) {
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>安装向导已锁定</title></head>'
        . '<body><h1>站点已安装</h1>'
        . '<p>安装向导已锁定。如需重新安装，请先在服务器上删除 <code>app/config/config.php</code> 和 <code>install.lock</code>。</p>'
        . '<p><a href="' . e($homeUrl) . '">返回首页</a></p></body></html>';
    exit;
}

// 只有未安装时才需要 Session；锁定判断放在 Session 之前，避免会话异常影响 403 响应。
session_name('APPSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $requestIsHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

/* ---------- 处理表单提交 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        $errors[] = '页面已过期，请刷新后重试。';
    } else {
        // 收集输入
        $db = [
            'host'    => trim($_POST['db_host'] ?? '127.0.0.1'),
            'port'    => (int) ($_POST['db_port'] ?? 3306),
            'name'    => trim($_POST['db_name'] ?? ''),
            'user'    => trim($_POST['db_user'] ?? ''),
            'pass'    => (string) ($_POST['db_pass'] ?? ''),
            'charset' => 'utf8mb4',
        ];
        $admin = [
            'username' => trim($_POST['admin_user'] ?? ''),
            'email'    => trim($_POST['admin_email'] ?? ''),
            'password' => (string) ($_POST['admin_pass'] ?? ''),
        ];
        $siteName = trim($_POST['site_name'] ?? 'My Website');
        $siteUrl  = rtrim(trim($_POST['site_url'] ?? ''), '/');
        // 防止把安装页地址误填进配置：去掉结尾的 /install.php
        $siteUrl  = rtrim((string) preg_replace('~/install\.php$~i', '', $siteUrl), '/');

        // 基础校验
        if ($db['name'] === '') $errors[] = '请填写数据库名';
        if ($db['user'] === '') $errors[] = '请填写数据库账号';
        if ($admin['username'] === '') $errors[] = '请填写管理员用户名';
        if ($admin['email'] === '' || !filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) $errors[] = '请填写正确的管理员邮箱';
        if (strlen($admin['password']) < 6) $errors[] = '管理员密码至少 6 位';

        if (!$errors) {
            // 1. 测试连接（不选库）
            $connErr = Database::testConnection($db);
            if ($connErr !== null) {
                $errors[] = '数据库连接失败：' . $connErr;
            }
        }

        if (!$errors) {
            // 2. 尝试创建库（若不存在）；库已存在则忽略报错
            try {
                $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], $db['port'], $db['charset']);
                $pdo = new PDO($dsn, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (\Throwable $e) {
                // 可能用户只有已有库的权限，没有 CREATE 权限——继续尝试连指定库
            }

            // 3. 生成 config.php
            $config = [
                'app' => [
                    'name'     => $siteName,
                    'url'      => $siteUrl, // 留空则由 base_url() 自动探测域名/协议/子目录
                    'timezone' => 'Asia/Shanghai',
                    'debug'    => false,
                ],
                'db' => $db,
                'security' => [
                    'password_cost'         => 12,
                    'login_max_attempts'    => 5,
                    'login_lockout_seconds' => 900,
                    'register_max_per_ip'   => 3,   // 同 IP 在窗口期内的注册次数上限，0=关闭
                    'register_window_minutes' => 60, // 统计窗口（分钟）
                    'session_name'          => 'APPSESSID',
                    'session_cookie_secure' => $requestIsHttps,
                    'trusted_proxies'       => [],
                ],
                'upload' => [
                    // 用占位符，稍后替换为 __DIR__ 表达式，保证站点迁移目录后仍有效
                    'dir'          => '__PORTABLE_UPLOAD_DIR__',
                    'max_size'     => 2 * 1024 * 1024,
                    'allowed_mime' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
                ],
            ];
            $content = "<?php\nreturn " . var_export($config, true) . ";\n";
            // config.php 位于 app/config/，uploads 在根目录，故为 __DIR__ . '/../../uploads'
            $content = str_replace("'__PORTABLE_UPLOAD_DIR__'", "__DIR__ . '/../../uploads'", $content);
            if (@file_put_contents(CONFIG_FILE, $content) === false) {
                $errors[] = '无法写入 app/config/config.php，请检查目录是否可写。';
            }
        }

        if (!$errors) {
            // 4. 建表。发布包中由构建脚本生成 database/schema.php；
            //    源码仓库中没有 schema.php 时回退读取 database/schema.sql。
            try {
                if (is_file(SCHEMA_PHP_FILE)) {
                    $schema = require SCHEMA_PHP_FILE;
                } else {
                    $schema = file_get_contents(SCHEMA_FILE);
                }
                if (!is_string($schema) || trim($schema) === '') {
                    throw new \RuntimeException('无法读取数据库结构文件（database/schema.php 或 database/schema.sql）');
                }
                Database::execScript($schema); // 内部会读取刚写入的 config.php
            } catch (\Throwable $e) {
                $errors[] = '建表失败：' . $e->getMessage();
            }
        }

        if (!$errors) {
            // 5. 创建管理员（幂等：存在则跳过）
            try {
                $pdo = Database::connection();
                $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR role = "admin" LIMIT 1');
                $stmt->execute([$admin['username']]);
                if (!$stmt->fetch()) {
                    $hash = password_hash($admin['password'], PASSWORD_BCRYPT, ['cost' => 12]);
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (username, email, password, nickname, role, status, created_at)
                         VALUES (?, ?, ?, ?, "admin", 1, NOW())'
                    );
                    $stmt->execute([$admin['username'], $admin['email'], $hash, $admin['username']]);
                }
            } catch (\Throwable $e) {
                $errors[] = '创建管理员失败：' . $e->getMessage();
            }
        }

        if (!$errors) {
            // 6. 写入锁文件 + 确保 uploads/storage 可写
            @file_put_contents(LOCK_FILE, date('Y-m-d H:i:s') . ' installed');
            // uploads 目录保护：禁止执行 PHP
            $uploadsHtaccess = __DIR__ . '/uploads/.htaccess';
            if (!is_file($uploadsHtaccess)) {
                @file_put_contents($uploadsHtaccess, "php_flag engine off\nRemoveHandler .php .phtml .php3\nRemoveType .php .phtml .php3\n");
            }
            $success = true;
            $step = 'finished';
        }
    }
}

/* ---------- 渲染页面 ---------- */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>安装向导 - 网站框架</title>
    <link rel="stylesheet" href="<?= e($assetBase) ?>/assets/css/style.css">
</head>
<body class="install-body">
<div class="install-wrap">
    <div class="card install-card">
        <h1 class="install-title">网站框架安装向导</h1>
        <p class="install-sub">首次部署请填写数据库与管理员信息，完成后即可使用。</p>

        <?php if ($success): ?>
            <div class="alert alert-success" style="margin:24px 0;">
                安装成功！请牢记管理员账号密码。
            </div>
            <div class="alert alert-warning" style="margin-bottom:24px;">
                安全提示：请立即删除根目录下的 <code>install.php</code> 文件，避免被他人重新配置。
            </div>
            <p class="text-muted" style="margin-bottom:12px;">6 秒后自动进入首页……</p>
            <a class="btn btn-primary" style="display:block;text-align:center;" href="<?= e($homeUrl) ?>">立即进入首页</a>
            <script>setTimeout(function () { location.href = <?= json_encode($homeUrl) ?>; }, 6000);</script>
        <?php else: ?>

            <?php if ($errors): ?>
                <div class="alert alert-error" style="margin-bottom:20px;">
                    <?php foreach ($errors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="install.php" class="form">
                <?= csrf_field() ?>

                <h2 class="form-section-title">站点信息</h2>
                <div class="form-row">
                    <label class="form-label">站点名称</label>
                    <input class="input" type="text" name="site_name" value="<?= e($_POST['site_name'] ?? 'My Website') ?>" required>
                </div>
                <div class="form-row">
                    <label class="form-label">站点 URL（可留空自动识别；如填写则如 https://example.com，结尾不要斜杠）</label>
                    <input class="input" type="text" name="site_url" value="<?= e($_POST['site_url'] ?? '') ?>" placeholder="留空自动识别，或填 https://example.com">
                </div>

                <h2 class="form-section-title">数据库（MySQL / MariaDB）</h2>
                <div class="form-grid">
                    <div class="form-row">
                        <label class="form-label">主机</label>
                        <input class="input" type="text" name="db_host" value="<?= e($_POST['db_host'] ?? '127.0.0.1') ?>" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">端口</label>
                        <input class="input" type="number" name="db_port" value="<?= e($_POST['db_port'] ?? '3306') ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <label class="form-label">数据库名（不存在会尝试自动创建）</label>
                    <input class="input" type="text" name="db_name" value="<?= e($_POST['db_name'] ?? 'my_website') ?>" required>
                </div>
                <div class="form-grid">
                    <div class="form-row">
                        <label class="form-label">账号</label>
                        <input class="input" type="text" name="db_user" value="<?= e($_POST['db_user'] ?? 'root') ?>" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">密码</label>
                        <input class="input" type="password" name="db_pass" value="<?= e($_POST['db_pass'] ?? '') ?>">
                    </div>
                </div>

                <h2 class="form-section-title">管理员账号</h2>
                <div class="form-grid">
                    <div class="form-row">
                        <label class="form-label">用户名</label>
                        <input class="input" type="text" name="admin_user" value="<?= e($_POST['admin_user'] ?? 'admin') ?>" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">邮箱</label>
                        <input class="input" type="email" name="admin_email" value="<?= e($_POST['admin_email'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <label class="form-label">密码（至少 6 位）</label>
                    <input class="input" type="password" name="admin_pass" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">开始安装</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<script src="<?= e($assetBase) ?>/assets/js/main.js"></script>
</body>
</html>
