<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/**
 * PDO 数据库连接单例。
 * 选择数据库固化在 DSN 层（dbname），业务代码不再手动 USE。
 */
class Database
{
    private static ?PDO $instance = null;

    /** 获取主连接（单例）。 */
    public static function connection(): PDO
    {
        if (self::$instance === null) {
            $cfg = config('db');
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'],
                (int) $cfg['port'],
                $cfg['name'],
                $cfg['charset']
            );
            try {
                self::$instance = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false, // 关闭模拟预处理，真正防注入
                ]);
            } catch (PDOException $e) {
                logger('error', '数据库连接失败', ['message' => $e->getMessage()]);
                if (config('app.debug', false)) {
                    throw $e;
                }
                http_response_code(500);
                exit('数据库连接失败，请检查配置或稍后再试。');
            }
        }
        return self::$instance;
    }

    /** 仅测试连接（不选择库），供安装向导使用。返回错误字符串或 null。 */
    public static function testConnection(array $cfg): ?string
    {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;charset=%s',
                $cfg['host'],
                (int) $cfg['port'],
                $cfg['charset']
            );
            new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            return null;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    /** 执行一段 SQL 脚本（用 ; 拆分，忽略注释行），供安装向导建表。 */
    public static function execScript(string $sql): void
    {
        $pdo = self::connection();
        // 移除 /* */ 与 -- 单行注释，再按分号拆分
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
        $statements = array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql)));
        foreach ($statements as $stmt) {
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
    }
}
