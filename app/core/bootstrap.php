<?php
declare(strict_types=1);

/**
 * 应用启动引导。每个可访问的 PHP 页面在最顶部 require 本文件：
 *   require __DIR__ . '/app/core/bootstrap.php';   // 根目录页面
 *   require __DIR__ . '/../app/core/bootstrap.php'; // admin/ 子目录页面
 *
 * 职责：错误控制、加载辅助函数、时区、安全 session、类自动加载。
 * 注意：本文件不自动做 CSRF 校验，需在处理 POST 的页面自行调用 Csrf::guard()。
 */

/* 1. 错误显示（先读配置判断 debug，避免 functions 未加载时调用 config） */
$debug = false;
$cfgFile = __DIR__ . '/../config/config.php';
if (is_file($cfgFile)) {
    $cfg = require $cfgFile;
    $debug = (bool) ($cfg['app']['debug'] ?? false);
}
if ($debug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

/* 2. 加载全局辅助函数 */
require_once __DIR__ . '/functions.php';

/* 3. 时区 */
date_default_timezone_set((string) config('app.timezone', 'Asia/Shanghai'));

/* 4. 安全的 Session */
if (session_status() === PHP_SESSION_NONE) {
    $sec = config('security', []);
    session_name((string) ($sec['session_name'] ?? 'APPSESSID'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => (bool) ($sec['session_cookie_secure'] ?? false),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* 5. 类自动加载（App\Core -> app/core，App\Models -> app/models，文件名小写） */
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/../' . strtolower(str_replace('\\', '/', $relative)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
