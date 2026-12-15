<?php
declare(strict_types=1);

/**
 * 构建可部署的 MCLauncher-Portal 站点包。
 *
 * 用法：
 *   php tools/build.php [--version <版本号>] [--skip-lint]
 *
 * 输出：
 *   dist/site/                                     干净的可部署站点目录
 *   dist/MCLauncher-Portal-<版本号>.zip            打包产物，ZIP 内直接是站点根文件
 *   dist/MCLauncher-Portal-<版本号>.zip.sha256     校验和
 *   dist/build-manifest.json                       构建清单
 *
 * 发布包采用白名单复制：只带运行时文件，不带配置文件、安装锁、日志、
 * 用户上传内容、docs、tools、tests、README、HANDOVER、旧压缩包和原始 SQL。
 * 数据库结构由 database/schema.sql 生成 database/schema.php 后发布。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
$dist = $root . '/dist';
$siteDir = $dist . '/site';
$version = getenv('BUILD_VERSION') ?: 'dev';
$skipLint = false;

$args = array_slice($argv, 1);
for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];
    if ($arg === '--version') {
        if (!isset($args[$i + 1])) {
            fail('--version 需要一个版本号');
        }
        $version = $args[++$i];
    } elseif (strpos($arg, '--version=') === 0) {
        $version = substr($arg, strlen('--version='));
    } elseif ($arg === '--skip-lint') {
        $skipLint = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo usage();
        exit(0);
    } else {
        fail('未知参数：' . $arg);
    }
}

$version = trim($version);
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/', $version)) {
    fail('版本号格式无效：' . $version);
}

try {
    if (!is_file($root . '/install.php') || !is_dir($root . '/app') || !is_dir($root . '/assets')) {
        throw new RuntimeException('在 ' . $root . ' 中找不到站点源码，请在项目根目录运行。');
    }
    if (is_link($dist)) {
        throw new RuntimeException('dist 不能是符号链接：' . $dist);
    }
    if (file_exists($dist)) {
        deleteTree($dist);
    }
    ensureDir($siteDir);

    // 1) 根目录运行时文件
    $rootFiles = [
        '.htaccess',
        'account.php',
        'admin.php',
        'avatar.php',
        'captcha.php',
        'creator.php',
        'creator_api_key.php',
        'download.php',
        'downloads.php',
        'index.php',
        'install.php',
        'LICENSE',
        'login.php',
        'logout.php',
        'profile.php',
        'program.php',
        'register.php',
        'sync.php',
        'user.php',
        'works.php',
    ];
    foreach ($rootFiles as $file) {
        $src = $root . '/' . $file;
        if (!is_file($src)) {
            throw new RuntimeException('缺少运行时文件：' . $file);
        }
        copyFile($src, $siteDir . '/' . $file);
    }

    // 2) 运行时目录（递归复制，同时过滤敏感文件）
    foreach (['admin', 'api', 'app', 'assets', 'partials'] as $dir) {
        $src = $root . '/' . $dir;
        if (!is_dir($src)) {
            throw new RuntimeException('缺少运行时目录：' . $dir);
        }
        copyDir($src, $siteDir . '/' . $dir, $root);
    }

    // 3) 目录占位与 Apache 保护文件
    $specialFiles = [
        'database/.htaccess',
        'uploads/.htaccess',
        'storage/.htaccess',
        'storage/logs/.gitkeep',
    ];
    foreach ($specialFiles as $rel) {
        $src = $root . '/' . $rel;
        if (is_file($src)) {
            copyFile($src, $siteDir . '/' . $rel);
        }
    }

    // 4) 数据库结构：从 schema.sql 生成 schema.php
    //    发布包中不带原始 schema.sql，避免被 Web 直接下载。
    $schemaSql = file_get_contents($root . '/database/schema.sql');
    if ($schemaSql === false || trim($schemaSql) === '') {
        throw new RuntimeException('无法读取 database/schema.sql');
    }
    $schemaPhp = "<?php\n\n"
        . "// 由 tools/build.php 从 database/schema.sql 生成，请勿手动修改。\n"
        . 'return ' . var_export($schemaSql, true) . ";\n";
    $schemaPath = $siteDir . '/database/schema.php';
    ensureDir(dirname($schemaPath));
    if (file_put_contents($schemaPath, $schemaPhp) === false) {
        throw new RuntimeException('无法生成 database/schema.php');
    }
    $loadedSchema = require $schemaPath;
    if ($loadedSchema !== $schemaSql) {
        throw new RuntimeException('生成的 database/schema.php 内容校验失败');
    }

    // 5) PHP 语法检查（针对发布包内容）
    if (!$skipLint) {
        lintTree($siteDir);
    }

    // 6) 包内容安全检查
    $files = collectFiles($siteDir);
    assertPackageSafe($files);

    // 7) 打包
    $zipName = 'MCLauncher-Portal-' . $version . '.zip';
    $zipPath = $dist . '/' . $zipName;
    createZip($siteDir, $files, $zipPath);

    if (!is_file($zipPath) || filesize($zipPath) === 0) {
        throw new RuntimeException('没有生成有效的 ZIP 文件：' . $zipPath);
    }
    $handle = fopen($zipPath, 'rb');
    $magic = $handle === false ? '' : (string) fread($handle, 2);
    if ($handle !== false) {
        fclose($handle);
    }
    if ($magic !== 'PK') {
        throw new RuntimeException('生成的文件不是有效 ZIP：' . $zipPath);
    }

    // 8) 校验和
    $sha256 = hash_file('sha256', $zipPath);
    if ($sha256 === false) {
        throw new RuntimeException('无法计算 ZIP 的 SHA-256');
    }
    if (file_put_contents($zipPath . '.sha256', $sha256 . '  ' . $zipName . "\n") === false) {
        throw new RuntimeException('无法写入 SHA-256 文件');
    }

    // 9) 构建清单
    $manifestFiles = [];
    $totalSize = 0;
    foreach ($files as $rel => $abs) {
        $size = filesize($abs);
        $hash = hash_file('sha256', $abs);
        if ($size === false || $hash === false) {
            throw new RuntimeException('无法生成文件清单：' . $rel);
        }
        $totalSize += $size;
        $manifestFiles[] = [
            'path' => $rel,
            'size' => $size,
            'sha256' => $hash,
        ];
    }
    $manifest = [
        'name' => 'MCLauncher-Portal',
        'version' => $version,
        'commit' => gitCommit($root),
        'built_at' => gmdate('c'),
        'php' => PHP_VERSION,
        'artifact' => $zipName,
        'artifact_sha256' => $sha256,
        'file_count' => count($manifestFiles),
        'total_size' => $totalSize,
        'files' => $manifestFiles,
    ];
    $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($manifestJson === false) {
        throw new RuntimeException('无法生成 build-manifest.json');
    }
    if (file_put_contents($dist . '/build-manifest.json', $manifestJson . "\n") === false) {
        throw new RuntimeException('无法写入 build-manifest.json');
    }

    echo "构建完成\n";
    echo '  版本：' . $version . "\n";
    echo '  文件：' . count($manifestFiles) . " 个\n";
    echo '  压缩包：' . $zipPath . "\n";
    echo '  SHA-256：' . $sha256 . "\n";
    echo '  站点目录：' . $siteDir . "\n";
} catch (Throwable $e) {
    fail($e->getMessage());
}

function fail(string $message): void
{
    fwrite(STDERR, '[build] ERROR: ' . $message . PHP_EOL);
    exit(1);
}

function usage(): string
{
    return <<<'TEXT'
用法：
  php tools/build.php [--version <版本号>] [--skip-lint]

示例：
  php tools/build.php --version 1.0.0
  php tools/build.php --version ci-abc1234 --skip-lint

输出：
  dist/site/
  dist/MCLauncher-Portal-<版本号>.zip
  dist/MCLauncher-Portal-<版本号>.zip.sha256
  dist/build-manifest.json

TEXT;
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
        if (!@unlink($path)) {
            throw new RuntimeException('无法删除文件：' . $path);
        }
        return;
    }
    $items = scandir($path);
    if ($items === false) {
        throw new RuntimeException('无法读取目录：' . $path);
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        deleteTree($path . DIRECTORY_SEPARATOR . $item);
    }
    if (!@rmdir($path)) {
        throw new RuntimeException('无法删除目录：' . $path);
    }
}

function copyFile(string $from, string $to): void
{
    ensureDir(dirname($to));
    if (!copy($from, $to)) {
        throw new RuntimeException('复制失败：' . $from);
    }
}

function relativePath(string $path, string $root): string
{
    $path = str_replace('\\', '/', $path);
    $root = rtrim(str_replace('\\', '/', $root), '/');
    if (strpos($path, $root . '/') === 0) {
        return substr($path, strlen($root) + 1);
    }
    return basename($path);
}

function shouldSkipFile(string $relative, string $name): bool
{
    if ($relative === 'app/config/config.php') {
        return true;
    }
    $lower = strtolower($name);
    if (in_array($lower, ['.ds_store', 'thumbs.db', '.env', '.gitignore', '.gitattributes', '.gitmodules'], true)) {
        return true;
    }
    return (bool) preg_match('/\.(zip|log|bak|old|sql|md|py)$/i', $lower);
}

function copyDir(string $from, string $to, string $root): void
{
    $items = scandir($from);
    if ($items === false) {
        throw new RuntimeException('无法读取目录：' . $from);
    }
    ensureDir($to);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $abs = $from . DIRECTORY_SEPARATOR . $item;
        if (is_dir($abs)) {
            if ($item === '.git' || $item === 'node_modules') {
                continue;
            }
            copyDir($abs, $to . DIRECTORY_SEPARATOR . $item, $root);
            continue;
        }
        if (!is_file($abs)) {
            continue;
        }
        $relative = relativePath($abs, $root);
        if (shouldSkipFile($relative, $item)) {
            continue;
        }
        copyFile($abs, $to . DIRECTORY_SEPARATOR . $item);
    }
}

function collectFiles(string $dir): array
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
    if ($relative === 'app/config/config.php' || $relative === 'install.lock' || $relative === 'database/schema.sql') {
        return true;
    }
    if ($lower === 'readme.md' || $lower === 'handover.md') {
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

function assertPackageSafe(array $files): void
{
    $forbidden = [];
    foreach (array_keys($files) as $rel) {
        if (isForbiddenPath($rel)) {
            $forbidden[] = $rel;
        }
    }
    if ($forbidden) {
        throw new RuntimeException("发布包中包含禁止发布的文件：\n - " . implode("\n - ", $forbidden));
    }
}

function lintTree(string $dir): void
{
    if (!function_exists('exec')) {
        throw new RuntimeException('PHP exec() 被禁用，无法运行 php -l；请使用 --skip-lint');
    }
    $errors = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        $output = [];
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $output, $code);
        if ($code !== 0) {
            $errors[] = $path . "\n" . implode("\n", $output);
        }
    }
    if ($errors) {
        throw new RuntimeException("PHP 语法检查失败：\n" . implode("\n", $errors));
    }
}

function createZip(string $siteDir, array $files, string $zipPath): void
{
    if (file_exists($zipPath) && !@unlink($zipPath)) {
        throw new RuntimeException('无法删除旧压缩包：' . $zipPath);
    }
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $result = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($result !== true) {
            throw new RuntimeException('无法创建 ZIP（ZipArchive 返回 ' . $result . '）');
        }
        foreach ($files as $rel => $abs) {
            if (!$zip->addFile($abs, $rel)) {
                $zip->close();
                throw new RuntimeException('无法写入 ZIP 文件：' . $rel);
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('关闭 ZIP 失败：' . $zipPath);
        }
        return;
    }

    if (!function_exists('exec')) {
        throw new RuntimeException('缺少 ZipArchive 扩展，且 PHP exec() 被禁用，无法打包。请启用 zip 扩展。');
    }

    $entries = scandir($siteDir);
    if ($entries === false) {
        throw new RuntimeException('无法读取站点目录，不能打包：' . $siteDir);
    }
    $entries = array_values(array_filter($entries, function (string $item): bool {
        return $item !== '.' && $item !== '..';
    }));
    if (!$entries) {
        throw new RuntimeException('站点目录为空，不能打包：' . $siteDir);
    }
    // 显式传入顶层条目，避免 tar/zip 生成带 "./" 前缀的条目；
    // 目录会被递归包含，点文件（.htaccess）也会被包含。
    $entryArgs = implode(' ', array_map('escapeshellarg', $entries));

    $output = [];
    $code = 0;
    if (PHP_OS_FAMILY === 'Windows') {
        // Windows 自带的 bsdtar 可按扩展名创建 zip。
        exec('tar.exe -a -c -f ' . escapeshellarg($zipPath)
            . ' -C ' . escapeshellarg($siteDir) . ' ' . $entryArgs . ' 2>&1', $output, $code);
    } else {
        exec('cd ' . escapeshellarg($siteDir) . ' && zip -qr '
            . escapeshellarg($zipPath) . ' ' . $entryArgs . ' 2>&1', $output, $code);
    }
    if ($code !== 0) {
        throw new RuntimeException("打包失败（退出码 {$code}）：\n" . implode("\n", $output));
    }
    if (!is_file($zipPath) || filesize($zipPath) === 0) {
        throw new RuntimeException('打包命令没有生成有效 ZIP：' . $zipPath);
    }
}

function gitCommit(string $root): string
{
    $sha = getenv('GITHUB_SHA');
    if (is_string($sha) && trim($sha) !== '') {
        return trim($sha);
    }
    if (is_dir($root . '/.git') && function_exists('exec')) {
        $output = [];
        $code = 0;
        exec('git -C ' . escapeshellarg($root) . ' rev-parse HEAD 2>&1', $output, $code);
        if ($code === 0 && isset($output[0])) {
            return trim($output[0]);
        }
    }
    return 'unknown';
}
