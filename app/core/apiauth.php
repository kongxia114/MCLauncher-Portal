<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\CreatorApiKey;

/**
 * API 密钥校验：
 * - guard()     保护 /api/*.php，允许站点总 API Key 或创作者个人 API Key
 * - guardSync() 保护 /sync.php，读取独立的 settings.sync_api_key
 * 网页和 download.php 不受影响。
 */
class ApiAuth
{
    public static function guard(): void
    {
        $required = trim((string) \setting('api_key', ''));
        if ($required === '') {
            // 站点没有启用总 Key 时沿用旧行为：JSON API 公开。
            return;
        }
        $provided = self::providedKey('X-API-Key');
        if ($provided !== '' && hash_equals($required, $provided)) {
            return;
        }
        if ($provided !== '' && CreatorApiKey::isValidKey($provided)) {
            return;
        }
        self::deny(401, '缺少或无效的API Key');
    }

    public static function guardSync(): void
    {
        self::guardKey('sync_api_key', 'X-Sync-Key', '同步密钥', true);
    }

    private static function guardKey(string $settingKey, string $headerName, string $label, bool $requireConfigured): void
    {
        $required = trim((string) \setting($settingKey, ''));
        if ($required === '') {
            if ($requireConfigured) {
                self::deny(503, '站点尚未配置' . $label . '，接口已禁用');
            }
            return;
        }
        $provided = self::providedKey($headerName);
        if ($provided !== '' && hash_equals($required, $provided)) {
            return;
        }
        self::deny(401, '缺少或无效的' . $label);
    }

    private static function deny(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($status === 401) {
            header('WWW-Authenticate: Bearer realm="api"');
        }
        echo json_encode([
            'ok' => false,
            'error' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function providedKey(string $headerName): string
    {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $headerName));
        if (!empty($_SERVER[$serverKey]) && is_string($_SERVER[$serverKey])) {
            return trim($_SERVER[$serverKey]);
        }
        $authorization = '';
        if (!empty($_SERVER['HTTP_AUTHORIZATION']) && is_string($_SERVER['HTTP_AUTHORIZATION'])) {
            $authorization = $_SERVER['HTTP_AUTHORIZATION'];
        } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && is_string($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $authorization = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        if ($authorization !== '' && preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches)) {
            return trim($matches[1]);
        }
        if (isset($_GET['key']) && is_string($_GET['key'])) {
            return trim($_GET['key']);
        }
        if (isset($_GET['api_key']) && is_string($_GET['api_key'])) {
            return trim($_GET['api_key']);
        }
        return '';
    }
}
