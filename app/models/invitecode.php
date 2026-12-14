<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * 邀请码：每个码只能使用一次。
 *
 * 字段：code（唯一）、created_by（创建者）、used_by（使用者，NULL=未使用）、used_at、created_at。
 */
class InviteCode
{
    /** 随机字符集：去掉易混淆的 0/O/1/I。 */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** 码长度。 */
    private const LENGTH = 12;

    /**
     * 批量生成邀请码，返回生成的码数组。
     * 用 random_int（CSPRNG）逐位取样，纯随机、不可预测。
     */
    public static function createMany(int $count, ?int $createdBy = null): array
    {
        self::ensureTable();
        $count = max(1, min(50, $count)); // 单次最多 50 个，防止误操作生成过多
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO invite_codes (code, created_by, created_at) VALUES (?, ?, NOW())'
        );

        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            // 极小概率碰撞（UNIQUE 约束会抛异常）：重试若干次
            for ($try = 0; $try < 5; $try++) {
                $code = self::randomCode();
                try {
                    $stmt->execute([$code, $createdBy]);
                    $codes[] = $code;
                    break;
                } catch (\PDOException $e) {
                    if ($try === 4) {
                        throw $e;
                    }
                }
            }
        }
        return $codes;
    }

    /** 全部邀请码，新的在前。 */
    public static function all(int $limit = 200): array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, code, created_by, used_by, used_at, created_at
             FROM invite_codes ORDER BY id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** 按码查找「未使用」的邀请码，返回行或 null。 */
    public static function findUnused(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, code FROM invite_codes WHERE code = ? AND used_by IS NULL LIMIT 1'
        );
        $stmt->execute([$code]);
        return $stmt->fetch() ?: null;
    }

    /**
     * 核销邀请码（原子操作）：只有未使用时才会成功。
     * 返回 false 表示已被别人抢先使用。
     */
    public static function consume(int $id, int $userId): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE invite_codes SET used_by = ?, used_at = NOW() WHERE id = ? AND used_by IS NULL'
        );
        $stmt->execute([$userId, $id]);
        return $stmt->rowCount() === 1;
    }

    /** 删除邀请码。 */
    public static function delete(int $id): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare('DELETE FROM invite_codes WHERE id = ?');
        return $stmt->execute([$id]);
    }

    /** 统计未使用数量。 */
    public static function countUnused(): int
    {
        self::ensureTable();
        return (int) Database::connection()
            ->query('SELECT COUNT(*) FROM invite_codes WHERE used_by IS NULL')
            ->fetchColumn();
    }

    private static function randomCode(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }
        return $code;
    }

    /** 懒建表：老站点覆盖代码后无需手动执行 SQL。 */
    private static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `invite_codes` (
                `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `code`       VARCHAR(32)  NOT NULL,
                `created_by` INT UNSIGNED DEFAULT NULL,
                `used_by`    INT UNSIGNED DEFAULT NULL,
                `used_at`    DATETIME     DEFAULT NULL,
                `created_at` DATETIME     NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_invite_code` (`code`),
                KEY `idx_invite_used` (`used_by`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }
}
