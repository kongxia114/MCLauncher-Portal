<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 站点运行时设置（存于 settings 表，后台可改，无需改文件）。
 *
 * 目前使用到的键：
 *   register_mode  open=开放注册  invite=邀请制  closed=关闭注册
 *
 * 读取有请求级缓存，一页只查一次库；表不存在时自动创建（兼容老站点覆盖代码）。
 */
class Settings
{
    /** @var array<string,string>|null */
    private static ?array $cache = null;

    /** 取全部设置。 */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $rows = Database::connection()->query('SELECT `key`, `value` FROM settings')->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $out[$row['key']] = $row['value'];
            }
            return self::$cache = $out;
        } catch (\Throwable $e) {
            // 表不存在（老站点首次运行）：建表后返回空设置
            self::createTable();
            return self::$cache = [];
        }
    }

    /** 读单个设置。 */
    public static function get(string $key, $default = null)
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** 写单个设置（存在则更新）。 */
    public static function set(string $key, string $value): bool
    {
        try {
            $stmt = Database::connection()->prepare(
                'INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
            );
            $ok = $stmt->execute([$key, $value]);
        } catch (\Throwable $e) {
            self::createTable();
            $stmt = Database::connection()->prepare(
                'INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
            );
            $ok = $stmt->execute([$key, $value]);
        }
        self::$cache = null;
        return $ok;
    }

    /** 注册模式：open / invite / closed。 */
    public static function registerMode(): string
    {
        $mode = (string) self::get('register_mode', 'open');
        return in_array($mode, ['open', 'invite', 'closed'], true) ? $mode : 'open';
    }

    private static function createTable(): void
    {
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `settings` (
                `key`   VARCHAR(64) NOT NULL,
                `value` TEXT,
                PRIMARY KEY (`key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }
}
