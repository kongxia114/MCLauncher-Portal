<?php
declare(strict_types=1);

/**
 * 构建产物冒烟测试。
 *
 * 运行前先执行：php tools/build.php --version <版本号>
 * 然后执行：php tests/smoke.php
 *
 * 不连接真实数据库；只验证：
 *   - 发布包内容与清单
 *   - install.php 安装后锁定（GET/POST 均 403）
 *   - 安全响应头与 HTTPS Secure Cookie
 *   - X-Forwarded-For 默认不被信任
 *   - with_input() 不保存密码等敏感字段
 *   - schema.php 不通过 Web 泄露原始 SQL
 */

$root = dirname(__DIR__);
$site = $root . '/dist/site';
$manifestPath = $root . '/dist/build-manifest.json';
$failures = [];

if (!is_dir($site)) {
    fwrite(STDERR, "找不到 dist/site，请先运行 php tools/build.php。\n");
    exit(1);
}
if (!is_file($manifestPath)) {
    fwrite(STDERR, "找不到 dist/build-manifest.json，请先运行 php tools/build.php。\n");
    exit(1);
}

function check(bool $condition, string $message): void
{
    global $failures;
    if ($condition) {
        echo "PASS  {$message}\n";
    } else {
        echo "FAIL  {$message}\n";
        $failures[] = $message;
    }
}

function ensureDir(string $dir): void
{
    if (is_dir($dir)) {
        return;
    }
    if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('无法创建目录：' . $dir);
    }
}

function deleteTree(string $path): void
{
    if (!file_exists($path) && !is_link($path)) {
        return;
    }
    if (is_file($path) || is_link($path)) {
        @unlink($path);
        return;
    }
    $items = scandir($path);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        deleteTree($path . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($path);
}

function copyTree(string $from, string $to): void
{
    ensureDir($to);
    $items = scandir($from);
    if ($items === false) {
        throw new RuntimeException('无法读取目录：' . $from);
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $src = $from . DIRECTORY_SEPARATOR . $item;
        $dst = $to . DIRECTORY_SEPARATOR . $item;
        if (is_dir($src)) {
            copyTree($src, $dst);
            continue;
        }
        if (is_file($src) && !copy($src, $dst)) {
            throw new RuntimeException('复制失败：' . $src);
        }
    }
}

function scanFiles(string $dir): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $abs = $file->getPathname();
        $rel = str_replace('\\', '/', substr($abs, strlen($dir) + 1));
        $files[$rel] = $abs;
    }
    ksort($files);
    return $files;
}

function isForbiddenPath(string $relative): bool
{
    $relative = str_replace('\\', '/', $relative);
    $lower = strtolower($relative);
    if (in_array($relative, ['app/config/config.php', 'install.lock', 'database/schema.sql'], true)) {
        return true;
    }
    if (in_array($lower, ['readme.md', 'handover.md'], true)) {
        return true;
    }
    foreach (['docs/', 'tools/', 'tests/', '.github/', '.git/'] as $prefix) {
        if (strpos($lower, $prefix) === 0) {
            return true;
        }
    }
    if (preg_match('/\.(zip|log|bak|old|sql|md|py)$/i', $lower)) {
        return true;
    }
    if (in_array(basename($lower), ['.env', '.ds_store', 'thumbs.db'], true)) {
        return true;
    }
    if (strpos($lower, 'uploads/') === 0 && !in_array($lower, ['uploads/.htaccess', 'uploads/.gitkeep'], true)) {
        return true;
    }
    if (strpos($lower, 'storage/logs/') === 0 && $lower !== 'storage/logs/.gitkeep') {
        return true;
    }
    return false;
}

function httpRequest(string $url, string $method = 'GET', array $headers = [], string $body = ''): array
{
    $http = [
        'method' => $method,
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 5,
        'protocol_version' => 1.1,
    ];
    $headerLines = $headers;
    if ($method === 'POST') {
        $headerLines[] = 'Content-Type: application/x-www-form-urlencoded';
        $http['content'] = $body;
    }
    if ($headerLines) {
        $http['header'] = implode("\r\n", $headerLines) . "\r\n";
    }
    $context = stream_context_create(['http' => $http]);
    $responseBody = @file_get_contents($url, false, $context);
    $responseHeaders = isset($http_response_header) ? $http_response_header : [];
    $status = 0;
    if (isset($responseHeaders[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $responseHeaders[0], $matches)) {
        $status = (int) $matches[1];
    }
    return [
        'status' => $status,
        'headers' => $responseHeaders,
        'body' => $responseBody === false ? '' : $responseBody,
    ];
}

function configPhp(): string
{
    return <<<'PHP'
<?php
return [
    'app' => ['name' => 'smoke-test', 'url' => '', 'timezone' => 'Asia/Shanghai', 'debug' => false],
    'db' => ['host' => '127.0.0.1', 'port' => 1, 'name' => 'smoke', 'user' => 'smoke', 'pass' => 'smoke-test-password', 'charset' => 'utf8mb4'],
    'security' => ['password_cost' => 12, 'login_max_attempts' => 5, 'login_lockout_seconds' => 900, 'register_max_per_ip' => 3, 'register_window_minutes' => 60, 'session_name' => 'APPSESSID', 'session_cookie_secure' => false, 'trusted_proxies' => []],
    'upload' => ['dir' => __DIR__ . '/../../uploads', 'max_size' => 2097152, 'allowed_mime' => ['image/png']],
];
PHP;
}

$server = null;
$workRoot = null;
$distSite = $site;

try {
    // ---------- 发布包检查 ----------
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    if (!is_array($manifest)) {
        throw new RuntimeException('build-manifest.json 无法解析');
    }

    $files = scanFiles($distSite);
    $forbidden = [];
    foreach (array_keys($files) as $relative) {
        if (isForbiddenPath($relative)) {
            $forbidden[] = $relative;
        }
    }
    check($forbidden === [], '发布包不含禁止发布的文件' . ($forbidden ? '：' . implode(', ', $forbidden) : ''));

    check(isset($files['database/schema.php']), '发布包包含 database/schema.php');
    check(!isset($files['database/schema.sql']), '发布包不包含原始 database/schema.sql');
    check(!isset($files['app/config/config.php']), '发布包不包含 app/config/config.php');
    check(!isset($files['install.lock']), '发布包不包含 install.lock');
    foreach (['account.php', 'avatar.php', 'creator.php', 'creator_api_key.php', 'works.php', 'admin/basic.php', 'admin/security.php', 'admin/creator_applications.php', 'admin/creator_api_keys.php'] as $newFile) {
        check(isset($files[$newFile]), '发布包包含新增页面：' . $newFile);
    }

    $artifactName = (string) ($manifest['artifact'] ?? '');
    $artifactPath = $root . '/dist/' . $artifactName;
    check($artifactName !== '' && is_file($artifactPath), '发布 ZIP 存在：' . $artifactName);
    if (is_file($artifactPath)) {
        $sha256 = hash_file('sha256', $artifactPath);
        $shaFile = $artifactPath . '.sha256';
        check($sha256 !== false && isset($manifest['artifact_sha256']) && hash_equals((string) $manifest['artifact_sha256'], (string) $sha256), 'ZIP 的 SHA-256 与构建清单一致');
        check(is_file($shaFile), '存在 .sha256 校验文件');
        if (is_file($shaFile)) {
            $shaLine = trim((string) file_get_contents($shaFile));
            check($shaLine !== '' && strpos($shaLine, (string) $sha256) === 0, '.sha256 文件内容正确');
        }
    }

    $manifestFiles = [];
    if (isset($manifest['files']) && is_array($manifest['files'])) {
        foreach ($manifest['files'] as $entry) {
            if (is_array($entry) && isset($entry['path'])) {
                $manifestFiles[] = (string) $entry['path'];
            }
        }
    }
    sort($manifestFiles);
    $actualFiles = array_keys($files);
    sort($actualFiles);
    check($manifestFiles === $actualFiles, '构建清单与 dist/site 实际文件一致');
    check((int) ($manifest['file_count'] ?? -1) === count($actualFiles), '构建清单文件数量一致');

    $hashOk = true;
    foreach ($manifest['files'] as $entry) {
        if (!is_array($entry) || !isset($entry['path'], $entry['sha256'])) {
            $hashOk = false;
            break;
        }
        $path = $distSite . '/' . $entry['path'];
        if (!is_file($path) || hash_file('sha256', $path) !== $entry['sha256']) {
            $hashOk = false;
            break;
        }
    }
    check($hashOk, '构建清单中每个文件的 SHA-256 与内容一致');

    $schemaPhp = $distSite . '/database/schema.php';
    $schemaSqlFile = $root . '/database/schema.sql';
    if (is_file($schemaPhp) && is_file($schemaSqlFile)) {
        $generated = require $schemaPhp;
        $source = file_get_contents($schemaSqlFile);
        check(is_string($generated) && $generated === $source, 'schema.php 内容与原始 schema.sql 一致');
        check(is_string($generated) && strpos($generated, 'creator_applications') !== false && strpos($generated, 'creator_api_keys') !== false, 'schema.php 包含创作者申请和 API Key 表');
        check(is_string($generated) && strpos($generated, 'cancelled_at') !== false
              && strpos($generated, 'recovery_requested_at') !== false && strpos($generated, 'ban_until') !== false,
              'schema.php 包含封禁、注销与恢复申请字段');
    } else {
        check(false, 'schema.php 或源 schema.sql 缺失');
    }

    // ---------- 隔离测试目录 ----------
    $workRoot = $root . '/tests/.tmp/smoke-' . bin2hex(random_bytes(4));
    $workSite = $workRoot . '/site';
    $sessions = $workRoot . '/sessions';
    ensureDir($sessions);
    copyTree($distSite, $workSite);

    $configPath = $workSite . '/app/config/config.php';
    $lockPath = $workSite . '/install.lock';
    if (file_put_contents($configPath, configPhp()) === false) {
        throw new RuntimeException('无法写入测试配置');
    }
    if (file_put_contents($lockPath, 'smoke test installed') === false) {
        throw new RuntimeException('无法写入测试安装锁');
    }

    // ---------- 单元检查 ----------
    require $workSite . '/app/core/functions.php';
    require $workSite . '/app/core/auth.php';
    require $workSite . '/app/core/githubsync.php';

    $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '8.8.8.8';
    check(App\Core\Auth::clientIp() === '203.0.113.10', '未配置可信代理时忽略 X-Forwarded-For');

    $ipInList = new ReflectionMethod('App\\Core\\Auth', 'ipInList');
    $ipInList->setAccessible(true);
    check($ipInList->invoke(null, '10.1.2.3', ['10.0.0.0/8']) === true, 'CIDR IPv4 命中');
    check($ipInList->invoke(null, '11.0.0.1', ['10.0.0.0/8']) === false, 'CIDR IPv4 未命中');
    check($ipInList->invoke(null, '2001:db8::1', ['2001:db8::/32']) === true, 'CIDR IPv6 命中');
    check($ipInList->invoke(null, '2001:db9::1', ['2001:db8::/32']) === false, 'CIDR IPv6 未命中');
    check($ipInList->invoke(null, '192.0.2.5', ['192.0.2.5']) === true, '单个 IP 命中');

    $_SESSION = [];
    $_POST = [
        'username' => 'alice',
        'email' => 'alice@example.com',
        'password' => 'secret',
        'password_confirm' => 'secret',
        'current_password' => 'old-secret',
        'new_password' => 'new-secret',
        'new_password_confirm' => 'new-secret',
        'db_pass' => 'db-secret',
        'admin_pass' => 'admin-secret',
        '_token' => 'csrf-token',
        'captcha' => 'ABCD',
        'captcha_test' => 'ABCD',
        'invite_code' => 'KEEP-INVITE',
        'site_name' => 'SITE',
    ];
    with_input();
    $old = isset($_SESSION['_old']) && is_array($_SESSION['_old']) ? $_SESSION['_old'] : [];
    $keptOk = isset($old['username'], $old['email'], $old['invite_code'], $old['site_name']);
    $secretKeys = ['password', 'password_confirm', 'current_password', 'new_password', 'new_password_confirm', 'db_pass', 'admin_pass', '_token', 'captcha', 'captcha_test'];
    $noSecrets = true;
    foreach ($secretKeys as $key) {
        if (array_key_exists($key, $old)) {
            $noSecrets = false;
            break;
        }
    }
    check($keptOk && $noSecrets, 'with_input() 保留普通字段且不保存密码/令牌/验证码');
    $_SESSION = [];

    check(role_label('admin') === '管理员' && role_label('creator') === '创作者' && role_label('user') === '普通用户', '角色中文名称映射正确');
    check(user_avatar_url(['id' => 42, 'avatar' => '']) === '/avatar.php?uid=42', '无上传头像时使用本地默认头像端点');
    check(user_avatar_url(['id' => 42, 'avatar' => 'uploads/a.png']) === '/uploads/a.png', '有上传头像时优先使用上传头像');
    check(strpos(asset('css/style.css'), '/assets/css/style.css?v=') !== false, 'asset() 为 CSS 附加文件版本号，避免旧样式缓存');
    check(App\Core\GitHubSync::normalizeRepositoryUrl('https://github.com/kongxia114/death-Swap') === 'https://github.com/kongxia114/death-Swap/',
          'GitHub 仓库地址可以自动规范化');
    check(App\Core\GitHubSync::repositorySlug('https://github.com/kongxia114/death-Swap') === 'death-swap',
          'GitHub 仓库名可以自动提取作品 slug');
    check(App\Core\GitHubSync::normalizeRepositoryUrl('https://example.com/owner/repo') === null,
          '非 GitHub 仓库不会误识别');

    // ---------- HTTP 检查（PHP 内置服务器） ----------
    if (!function_exists('proc_open')) {
        throw new RuntimeException('PHP proc_open() 被禁用，无法启动测试 HTTP 服务器');
    }

    $port = random_int(20000, 45000);
    $base = 'http://127.0.0.1:' . $port;
    $logFile = $workRoot . '/server.log';
    $command = [
        PHP_BINARY,
        '-d',
        'session.save_path=' . $sessions,
        '-S',
        '127.0.0.1:' . $port,
        '-t',
        $workSite,
    ];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $logFile, 'a'],
        2 => ['file', $logFile, 'a'],
    ];
    $server = proc_open($command, $descriptors, $pipes, $workSite);
    if (!is_resource($server)) {
        throw new RuntimeException('无法启动 PHP 内置服务器');
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }

    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        $tail = is_file($logFile) ? (string) file_get_contents($logFile) : '';
        throw new RuntimeException('测试服务器没有启动：' . $tail);
    }

    // 已安装：GET 和 POST 都必须被锁定
    $response = httpRequest($base . '/install.php?step=finished');
    check($response['status'] === 403, '已安装：GET install.php?step=finished 返回 403');
    check(strpos($response['body'], '安装向导已锁定') !== false, '已安装：返回锁定页面');

    $response = httpRequest($base . '/install.php?step=finished', 'POST', [], 'x=1');
    check($response['status'] === 403, '已安装：POST install.php?step=finished 返回 403');

    // 直接访问配置文件不应泄露源码/密码
    $response = httpRequest($base . '/app/config/config.php');
    check(strpos($response['body'], 'smoke-test-password') === false, '直接访问 app/config/config.php 不泄露密码');

    // schema.php 直接访问不应输出原始 SQL
    $response = httpRequest($base . '/database/schema.php');
    check(strpos($response['body'], 'CREATE TABLE') === false, '直接访问 database/schema.php 不泄露原始 SQL');

    // 未安装时安装表单仍可用
    @unlink($configPath);
    @unlink($lockPath);
    $response = httpRequest($base . '/install.php?step=finished');
    check($response['status'] === 200, '未安装：install.php?step=finished 返回 200');
    check(strpos($response['body'], 'name="db_host"') !== false, '未安装：安装表单正常显示');

    // 安全响应头 + HTTPS 下 Secure Cookie / HSTS
    if (file_put_contents($configPath, configPhp()) === false) {
        throw new RuntimeException('无法重新写入测试配置');
    }
    $response = httpRequest($base . '/captcha.php', 'GET', ['X-Forwarded-Proto: https']);
    $headers = implode("\n", $response['headers']);
    check((bool) preg_match('/^X-Content-Type-Options:\s*nosniff/im', $headers), '响应头含 X-Content-Type-Options: nosniff');
    check((bool) preg_match('/^X-Frame-Options:\s*DENY/im', $headers), '响应头含 X-Frame-Options: DENY');
    check((bool) preg_match('/^Referrer-Policy:\s*strict-origin-when-cross-origin/im', $headers), '响应头含 Referrer-Policy');
    check((bool) preg_match('/^Content-Security-Policy:.*frame-ancestors/im', $headers), '响应头含 CSP frame-ancestors');
    check((bool) preg_match('/^Strict-Transport-Security:\s*max-age=31536000/im', $headers), 'HTTPS 响应含 HSTS');
    check((bool) preg_match('/^Set-Cookie:.*;\s*secure/im', $headers), 'HTTPS 下 Session Cookie 带 Secure');
    check((bool) preg_match('/^Set-Cookie:.*HttpOnly/im', $headers), 'Session Cookie 带 HttpOnly');

    // 默认头像：确定性 SVG，且与 uid 绑定
    $avatarA = httpRequest($base . '/avatar.php?uid=42');
    $avatarB = httpRequest($base . '/avatar.php?uid=42');
    $avatarC = httpRequest($base . '/avatar.php?uid=43');
    check($avatarA['status'] === 200 && stripos(implode("\n", $avatarA['headers']), 'Content-Type: image/svg+xml') !== false, 'avatar.php 返回 SVG 图片');
    check(strpos($avatarA['body'], '<svg') !== false && $avatarA['body'] === $avatarB['body'], '相同 uid 的默认头像稳定一致');
    check($avatarA['body'] !== $avatarC['body'], '不同 uid 的默认头像不同');

    // 未登录访问创作中心/创作者 API Key 页面应回到登录页
    $response = httpRequest($base . '/creator.php');
    check($response['status'] === 302 && stripos(implode("\n", $response['headers']), 'login.php') !== false, '未登录访问 creator.php 跳转登录');
    $response = httpRequest($base . '/creator_api_key.php');
    check($response['status'] === 302 && stripos(implode("\n", $response['headers']), 'login.php') !== false, '未登录访问 creator_api_key.php 跳转登录');
    $response = httpRequest($base . '/account.php');
    check($response['status'] === 302 && stripos(implode("\n", $response['headers']), 'login.php') !== false, '未登录访问 account.php 跳转登录');
    $response = httpRequest($base . '/admin/creator_applications.php');
    check($response['status'] === 302 && stripos(implode("\n", $response['headers']), 'login.php') !== false, '未登录访问创作者审核页跳转登录');
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    $failures[] = 'exception: ' . $e->getMessage();
} finally {
    if (is_resource($server)) {
        @proc_terminate($server, 9);
        @proc_close($server);
    }
    if ($workRoot !== null && is_dir($workRoot)) {
        deleteTree($workRoot);
    }
}

if ($failures) {
    fwrite(STDERR, "\n失败：" . count($failures) . " 项\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}

echo "\nAll smoke tests passed.\n";
exit(0);
