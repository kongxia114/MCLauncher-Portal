<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 创作者申请：普通用户提交申请，管理员审核通过后自动升级为 creator 角色。
 * 每个用户只保留一条最新申请记录，被拒绝或角色被降级后可以重新提交。
 */
class CreatorApplication
{
    public static function findByUser(int $userId): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, user_id, reason, portfolio_url, status, admin_note, reviewed_by, reviewed_at,
                    created_at, updated_at
             FROM creator_applications WHERE user_id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, user_id, reason, portfolio_url, status, admin_note, reviewed_by, reviewed_at,
                    created_at, updated_at
             FROM creator_applications WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** 带申请人、审核人信息的完整列表（后台用）。 */
    public static function allWithUsers(): array
    {
        self::ensureTable();
        $sql = 'SELECT a.id, a.user_id, a.reason, a.portfolio_url, a.status, a.admin_note,
                       a.reviewed_by, a.reviewed_at, a.created_at, a.updated_at,
                       u.username, u.nickname, u.role AS account_role, u.status AS account_status,
                       r.username AS reviewer_username
                FROM creator_applications a
                JOIN users u ON u.id = a.user_id
                LEFT JOIN users r ON r.id = a.reviewed_by
                ORDER BY CASE a.status WHEN \'pending\' THEN 0 WHEN \'rejected\' THEN 1 ELSE 2 END,
                         a.updated_at DESC, a.id DESC';
        return Database::connection()->query($sql)->fetchAll();
    }

    /**
     * 提交或重新提交申请。存在待审核申请时返回 false，避免重复提交。
     */
    public static function submit(int $userId, string $reason, ?string $portfolioUrl = null): bool
    {
        self::ensureTable();
        $existing = self::findByUser($userId);
        if ($existing && $existing['status'] === 'pending') {
            return false;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO creator_applications (user_id, reason, portfolio_url, status, created_at)
             VALUES (?, ?, ?, \'pending\', NOW())
             ON DUPLICATE KEY UPDATE
                reason = VALUES(reason),
                portfolio_url = VALUES(portfolio_url),
                status = \'pending\',
                admin_note = NULL,
                reviewed_by = NULL,
                reviewed_at = NULL,
                created_at = NOW(),
                updated_at = NOW()'
        );
        return $stmt->execute([$userId, $reason, $portfolioUrl]);
    }

    /** 审核通过：把普通用户自动升级为创作者。 */
    public static function approve(int $id, int $adminId, ?string $note = null): bool
    {
        self::ensureTable();
        User::ensureSchema();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, status FROM creator_applications WHERE id = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$id]);
            $application = $stmt->fetch();
            if (!$application || $application['status'] !== 'pending') {
                $pdo->rollBack();
                return false;
            }

            $userId = (int) $application['user_id'];
            $user = User::find($userId);
            if (!$user) {
                $pdo->rollBack();
                return false;
            }
            if (!empty($user['cancelled_at'])) {
                throw new \RuntimeException('该用户账号已注销，请先恢复账号后再审核创作者申请');
            }
            if ($user['role'] === 'user') {
                User::setRole($userId, 'creator');
            }

            $stmt = $pdo->prepare(
                'UPDATE creator_applications
                 SET status = \'approved\', admin_note = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW()
                 WHERE id = ? AND status = \'pending\''
            );
            $stmt->execute([$note, $adminId, $id]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function reject(int $id, int $adminId, ?string $note = null): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE creator_applications
             SET status = \'rejected\', admin_note = ?, reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW()
             WHERE id = ? AND status = \'pending\''
        );
        $stmt->execute([$note, $adminId, $id]);
        return $stmt->rowCount() > 0;
    }

    public static function countPending(): int
    {
        self::ensureTable();
        return (int) Database::connection()
            ->query("SELECT COUNT(*) FROM creator_applications WHERE status = 'pending'")
            ->fetchColumn();
    }

    public static function countAll(): int
    {
        self::ensureTable();
        return (int) Database::connection()->query('SELECT COUNT(*) FROM creator_applications')->fetchColumn();
    }

    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `creator_applications` (
                `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id`       INT UNSIGNED NOT NULL,
                `reason`        TEXT         NOT NULL,
                `portfolio_url` VARCHAR(255) DEFAULT NULL,
                `status`        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                `admin_note`    VARCHAR(500) DEFAULT NULL,
                `reviewed_by`   INT UNSIGNED DEFAULT NULL,
                `reviewed_at`   DATETIME     DEFAULT NULL,
                `created_at`    DATETIME     NOT NULL,
                `updated_at`    DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_creator_applications_user` (`user_id`),
                KEY `idx_creator_applications_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }
}
