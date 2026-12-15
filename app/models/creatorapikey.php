<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 创作者 API Key：每个创作者最多一条记录（一人一码），由管理员签发。
 * 状态：pending（待审核）/ active（已签发）/ rejected（已拒绝）/ revoked（已吊销）。
 */
class CreatorApiKey
{
    public static function findByUser(int $userId): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, user_id, api_key, status, reason, admin_note, reviewed_by, reviewed_at,
                    last_used_at, created_at, updated_at
             FROM creator_api_keys WHERE user_id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, user_id, api_key, status, reason, admin_note, reviewed_by, reviewed_at,
                    last_used_at, created_at, updated_at
             FROM creator_api_keys WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** 带用户、审核人信息的全部记录（后台用）。 */
    public static function allWithUsers(): array
    {
        self::ensureTable();
        $sql = 'SELECT k.id, k.user_id, k.api_key, k.status, k.reason, k.admin_note,
                       k.reviewed_by, k.reviewed_at, k.last_used_at, k.created_at, k.updated_at,
                       u.username, u.nickname, u.role AS account_role, u.status AS account_status,
                       r.username AS reviewer_username
                FROM creator_api_keys k
                JOIN users u ON u.id = k.user_id
                LEFT JOIN users r ON r.id = k.reviewed_by
                ORDER BY CASE k.status WHEN \'pending\' THEN 0 WHEN \'active\' THEN 1 WHEN \'rejected\' THEN 2 ELSE 3 END,
                         k.updated_at DESC, k.id DESC';
        return Database::connection()->query($sql)->fetchAll();
    }

    /**
     * 创作者提交 API Key 申请；已有待审核或已激活的 Key 时不允许重复申请。
     */
    public static function request(int $userId, string $reason): bool
    {
        self::ensureTable();
        $existing = self::findByUser($userId);
        if ($existing && in_array($existing['status'], ['pending', 'active'], true)) {
            return false;
        }
        $stmt = Database::connection()->prepare(
            'INSERT INTO creator_api_keys (user_id, reason, status, created_at)
             VALUES (?, ?, \'pending\', NOW())
             ON DUPLICATE KEY UPDATE
                api_key = NULL,
                status = \'pending\',
                reason = VALUES(reason),
                admin_note = NULL,
                reviewed_by = NULL,
                reviewed_at = NULL,
                last_used_at = NULL,
                created_at = NOW(),
                updated_at = NOW()'
        );
        return $stmt->execute([$userId, $reason]);
    }

    /**
     * 管理员审核通过并签发唯一 API Key。
     * @throws \RuntimeException 用户不符合签发条件时抛出，消息可直接展示给管理员。
     */
    public static function approve(int $userId, int $adminId, ?string $note = null): string
    {
        self::ensureTable();
        User::ensureSchema();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, status FROM creator_api_keys WHERE user_id = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$userId]);
            $request = $stmt->fetch();
            if (!$request || $request['status'] !== 'pending') {
                throw new \RuntimeException('该申请不存在或已处理');
            }

            $user = User::find($userId);
            if (!$user) {
                throw new \RuntimeException('用户不存在');
            }
            if (!in_array($user['role'], ['creator', 'admin'], true)) {
                throw new \RuntimeException('该用户当前不是创作者，不能签发 API Key');
            }
            if ((int) $user['status'] !== 1) {
                throw new \RuntimeException('该用户账号已被禁用，请先解封');
            }
            if (!empty($user['cancelled_at'])) {
                throw new \RuntimeException('该用户账号已注销，请先恢复账号后再签发 API Key');
            }

            do {
                $key = bin2hex(random_bytes(24));
                $check = $pdo->prepare('SELECT COUNT(*) FROM creator_api_keys WHERE api_key = ?');
                $check->execute([$key]);
                $exists = (int) $check->fetchColumn() > 0;
            } while ($exists);

            $stmt = $pdo->prepare(
                'UPDATE creator_api_keys
                 SET api_key = ?, status = \'active\', admin_note = ?, reviewed_by = ?, reviewed_at = NOW(),
                     last_used_at = NULL, updated_at = NOW()
                 WHERE user_id = ? AND status = \'pending\''
            );
            $stmt->execute([$key, $note, $adminId, $userId]);
            $pdo->commit();
            return $key;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function reject(int $userId, int $adminId, ?string $note = null): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE creator_api_keys
             SET status = \'rejected\', api_key = NULL, admin_note = ?, reviewed_by = ?, reviewed_at = NOW(),
                 updated_at = NOW()
             WHERE user_id = ? AND status = \'pending\''
        );
        $stmt->execute([$note, $adminId, $userId]);
        return $stmt->rowCount() > 0;
    }

    /** 管理员吊销已激活的 Key（旧 Key 立即失效）。 */
    public static function revoke(int $userId, int $adminId, ?string $note = null): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE creator_api_keys
             SET status = \'revoked\', api_key = NULL, admin_note = ?, reviewed_by = ?, reviewed_at = NOW(),
                 updated_at = NOW()
             WHERE user_id = ? AND status = \'active\''
        );
        $stmt->execute([$note, $adminId, $userId]);
        return $stmt->rowCount() > 0;
    }

    /** 用户被降级为普通用户时，自动终止其待审核申请并吊销已签发 Key。 */
    public static function revokeForUser(int $userId, int $adminId, string $note): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE creator_api_keys
             SET status = CASE status WHEN \'pending\' THEN \'rejected\' WHEN \'active\' THEN \'revoked\' ELSE status END,
                 api_key = NULL, admin_note = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW()
             WHERE user_id = ? AND status IN (\'pending\', \'active\')'
        );
        $stmt->execute([$note, $adminId, $userId]);
        return $stmt->rowCount() > 0;
    }

    /** 校验一个密钥是否属于仍然有效的创作者（供 /api/*.php 使用）。 */
    public static function isValidKey(string $provided): bool
    {
        $provided = trim($provided);
        if ($provided === '') {
            return false;
        }
        try {
            self::ensureTable();
            User::ensureSchema();
            $pdo = Database::connection();
            $stmt = $pdo->prepare(
                'SELECT k.id, k.user_id, u.role, u.status, u.cancelled_at
                 FROM creator_api_keys k
                 JOIN users u ON u.id = k.user_id
                 WHERE k.api_key = ? AND k.status = \'active\' LIMIT 1'
            );
            $stmt->execute([$provided]);
            $row = $stmt->fetch();
            if (!$row || (int) $row['status'] !== 1 || !empty($row['cancelled_at'])
                || !in_array($row['role'], ['creator', 'admin'], true)) {
                return false;
            }
            // 记录最近使用时间，最多每 5 分钟写一次，避免每个 API 请求都产生更新。
            $pdo->prepare(
                'UPDATE creator_api_keys SET last_used_at = NOW()
                 WHERE id = ? AND (last_used_at IS NULL OR last_used_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE))'
            )->execute([(int) $row['id']]);
            return true;
        } catch (\Throwable $e) {
            logger('error', '校验创作者 API Key 失败', ['error' => $e->getMessage()]);
            return false;
        }
    }

    public static function countPending(): int
    {
        self::ensureTable();
        return (int) Database::connection()
            ->query("SELECT COUNT(*) FROM creator_api_keys WHERE status = 'pending'")
            ->fetchColumn();
    }

    public static function countActive(): int
    {
        self::ensureTable();
        return (int) Database::connection()
            ->query("SELECT COUNT(*) FROM creator_api_keys WHERE status = 'active'")
            ->fetchColumn();
    }

    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `creator_api_keys` (
                `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id`       INT UNSIGNED NOT NULL,
                `api_key`       CHAR(48)     DEFAULT NULL,
                `status`        ENUM('pending','active','rejected','revoked') NOT NULL DEFAULT 'pending',
                `reason`        VARCHAR(500) DEFAULT NULL,
                `admin_note`    VARCHAR(500) DEFAULT NULL,
                `reviewed_by`   INT UNSIGNED DEFAULT NULL,
                `reviewed_at`   DATETIME     DEFAULT NULL,
                `last_used_at`  DATETIME     DEFAULT NULL,
                `created_at`    DATETIME     NOT NULL,
                `updated_at`    DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_creator_api_keys_user` (`user_id`),
                UNIQUE KEY `uk_creator_api_keys_key` (`api_key`),
                KEY `idx_creator_api_keys_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }
}
