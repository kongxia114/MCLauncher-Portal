<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CSRF 防护：生成 / 校验 token。
 * 所有 POST 表单都应包含 csrf_field()，并在 bootstrap 中调用 guard()。
 */
class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function verify(?string $token): bool
    {
        if (empty($token) || empty($_SESSION['_csrf_token'])) {
            return false;
        }
        return hash_equals($_SESSION['_csrf_token'], $token);
    }

    /** 在入口处统一校验 POST 请求的 token。 */
    public static function guard(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $token = $_POST['_token'] ?? '';
            if (!self::verify($token)) {
                logger('warning', 'CSRF 校验失败', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
                http_response_code(419);
                exit('页面已过期，请刷新后重试。');
            }
        }
    }
}
