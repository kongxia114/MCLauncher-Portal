<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * 用户模型：封装对 users 表的常用读写。
 * 后续新增功能时，可在本类追加方法，或参照本类新建其它模型。
 */
class User
{
    private const COLUMNS = 'id, username, email, nickname, bio, avatar, role, status,
        ban_until, ban_reason, cancelled_at,
        recovery_requested_at, recovery_reason, recovery_reviewed_at, recovery_reviewed_by, recovery_admin_note,
        created_at, updated_at';

    /** 按 ID 查找，返回数组或 null。临时封禁过期会自动解除。 */
    public static function find(int $id): ?array
    {
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $user = $stmt->fetch() ?: null;
        if (!$user) {
            return null;
        }
        if ((int) $user['status'] !== 1 && !empty($user['ban_until'])) {
            $banUntil = strtotime((string) $user['ban_until']);
            if ($banUntil !== false && $banUntil <= time()) {
                self::unban($id);
                $user['status'] = 1;
                $user['ban_until'] = null;
                $user['ban_reason'] = null;
            }
        }
        return $user;
    }

    /** 分页列表（管理员后台用）。返回 [行数组, 总数]。 */
    public static function paginate(int $page = 1, int $perPage = 20): array
    {
        self::ensureSchema();
        self::releaseExpiredBans();
        $pdo = Database::connection();
        $total = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM users ORDER BY id ASC LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return [$stmt->fetchAll(), $total];
    }

    /** 分页列出有待审核恢复申请的注销账号。 */
    public static function paginatePendingRecoveries(int $page = 1, int $perPage = 20): array
    {
        self::ensureSchema();
        self::releaseExpiredBans();
        $pdo = Database::connection();
        $where = 'cancelled_at IS NOT NULL AND recovery_requested_at IS NOT NULL AND recovery_reviewed_at IS NULL';
        $total = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE {$where}")->fetchColumn();
        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . " FROM users WHERE {$where}
             ORDER BY recovery_requested_at ASC, id ASC LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return [$stmt->fetchAll(), $total];
    }

    /** 待审核的账号恢复申请数量。 */
    public static function countPendingRecoveries(): int
    {
        self::ensureSchema();
        return (int) Database::connection()
            ->query('SELECT COUNT(*) FROM users
                     WHERE cancelled_at IS NOT NULL
                       AND recovery_requested_at IS NOT NULL
                       AND recovery_reviewed_at IS NULL')
            ->fetchColumn();
    }

    /** 切换用户启用/禁用状态（兼容旧调用；封禁请优先用 ban()）。 */
    public static function toggleStatus(int $id): bool
    {
        $user = self::find($id);
        if (!$user) {
            return false;
        }
        if ((int) $user['status'] === 1) {
            return self::ban($id, null, null);
        }
        return self::unban($id);
    }

    /** 封禁账号。$banUntil 为 null 表示永久封禁；临时封禁传入到期时间。 */
    public static function ban(int $id, ?string $banUntil, ?string $reason): bool
    {
        self::ensureSchema();
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET status = 0, ban_until = ?, ban_reason = ?, updated_at = NOW()
             WHERE id = ?'
        );
        return $stmt->execute([$banUntil, $reason, $id]);
    }

    /** 解除封禁并清空封禁信息。 */
    public static function unban(int $id): bool
    {
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET status = 1, ban_until = NULL, ban_reason = NULL, updated_at = NOW()
             WHERE id = ?'
        );
        return $stmt->execute([$id]);
    }

    /** 自动解除已经到期的临时封禁（后台列表、管理员数量等读取前调用）。 */
    public static function releaseExpiredBans(): void
    {
        self::ensureSchema();
        Database::connection()->exec(
            'UPDATE users
             SET status = 1, ban_until = NULL, ban_reason = NULL, updated_at = NOW()
             WHERE status = 0 AND ban_until IS NOT NULL AND ban_until <= NOW()'
        );
    }

    /** 用户自助注销账号：进入只读模式，保留 UID、资料和作品。 */
    public static function cancelAccount(int $id): bool
    {
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET cancelled_at = NOW(),
                 recovery_requested_at = NULL,
                 recovery_reason = NULL,
                 recovery_reviewed_at = NULL,
                 recovery_reviewed_by = NULL,
                 recovery_admin_note = NULL,
                 updated_at = NOW()
             WHERE id = ? AND cancelled_at IS NULL'
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** 注销用户在 30 天内提交恢复申请。 */
    public static function requestRecovery(int $id, ?string $reason): bool
    {
        self::ensureSchema();
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET recovery_requested_at = NOW(),
                 recovery_reason = ?,
                 recovery_reviewed_at = NULL,
                 recovery_reviewed_by = NULL,
                 recovery_admin_note = NULL,
                 updated_at = NOW()
             WHERE id = ?
               AND cancelled_at IS NOT NULL
               AND (recovery_requested_at IS NULL OR recovery_reviewed_at IS NOT NULL)'
        );
        $stmt->execute([$reason, $id]);
        return $stmt->rowCount() > 0;
    }

    /** 管理员审核通过恢复申请：解除注销和恢复申请状态。 */
    public static function approveRecovery(int $id, int $adminId, ?string $note = null): bool
    {
        self::ensureSchema();
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET cancelled_at = NULL,
                 recovery_requested_at = NULL,
                 recovery_reason = NULL,
                 recovery_reviewed_at = NOW(),
                 recovery_reviewed_by = ?,
                 recovery_admin_note = ?,
                 updated_at = NOW()
             WHERE id = ?
               AND cancelled_at IS NOT NULL
               AND recovery_requested_at IS NOT NULL
               AND recovery_reviewed_at IS NULL'
        );
        $stmt->execute([$adminId, $note, $id]);
        return $stmt->rowCount() > 0;
    }

    /** 管理员拒绝恢复申请；账号继续保持已注销和只读状态。 */
    public static function rejectRecovery(int $id, int $adminId, ?string $note = null): bool
    {
        self::ensureSchema();
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET recovery_reviewed_at = NOW(),
                 recovery_reviewed_by = ?,
                 recovery_admin_note = ?,
                 updated_at = NOW()
             WHERE id = ?
               AND cancelled_at IS NOT NULL
               AND recovery_requested_at IS NOT NULL
               AND recovery_reviewed_at IS NULL'
        );
        $stmt->execute([$adminId, $note, $id]);
        return $stmt->rowCount() > 0;
    }

    /** 注销后的恢复申请截止时间（注销时间 + 30 天）。 */
    public static function recoveryDeadline(array $user): ?\DateTimeImmutable
    {
        if (empty($user['cancelled_at'])) {
            return null;
        }
        try {
            return (new \DateTimeImmutable((string) $user['cancelled_at']))->modify('+30 days');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** 当前是否仍处于注销后 30 天可恢复窗口内。 */
    public static function recoveryWindowOpen(array $user): bool
    {
        $deadline = self::recoveryDeadline($user);
        return $deadline !== null && new \DateTimeImmutable('now') <= $deadline;
    }

    /** 是否已有等待管理员审核的恢复申请。 */
    public static function recoveryPending(array $user): bool
    {
        return !empty($user['cancelled_at'])
            && !empty($user['recovery_requested_at'])
            && empty($user['recovery_reviewed_at']);
    }

    /** 删除用户（不能删除自己，不能删除唯一管理员由调用方判断）。 */
    public static function delete(int $id): bool
    {
        self::ensureSchema();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            // 清理创作者申请和 API Key 记录，避免留下孤儿数据。
            foreach (['creator_applications', 'creator_api_keys'] as $table) {
                try {
                    $pdo->prepare("DELETE FROM `{$table}` WHERE user_id = ?")->execute([$id]);
                } catch (\Throwable $e) {
                    // 老站点首次升级时表可能还没创建，忽略即可。
                }
            }
            $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $ok = $stmt->execute([$id]);
            $pdo->commit();
            return $ok;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** 更新基本资料。 */
    public static function updateProfile(int $id, string $nickname, string $email, string $bio = ''): bool
    {
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'UPDATE users SET nickname = ?, email = ?, bio = ?, updated_at = NOW() WHERE id = ?'
        );
        return $stmt->execute([$nickname, $email, $bio, $id]);
    }

    /** 管理后台编辑账号资料/角色。状态与封禁信息由 ban()/unban() 单独维护。 */
    public static function updateByAdmin(int $id, string $username, string $nickname, string $email,
                                         string $bio, string $role, int $status): bool
    {
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'UPDATE users
             SET username = ?, nickname = ?, email = ?, bio = ?, role = ?, status = ?, updated_at = NOW()
             WHERE id = ?'
        );
        return $stmt->execute([$username, $nickname, $email, $bio, $role, $status, $id]);
    }

    /** 更新头像路径。 */
    public static function updateAvatar(int $id, string $avatar): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET avatar = ?, updated_at = NOW() WHERE id = ?'
        );
        return $stmt->execute([$avatar, $id]);
    }

    /** 更新密码（传入已 bcrypt 的哈希）。 */
    public static function updatePassword(int $id, string $hash): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?'
        );
        return $stmt->execute([$hash, $id]);
    }

    /** 统计用户总数。 */
    public static function count(): int
    {
        self::ensureSchema();
        return (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    /** 按角色统计用户数量。 */
    public static function countByRole(string $role): int
    {
        if (!in_array($role, ['admin', 'creator', 'user'], true)) {
            return 0;
        }
        self::ensureSchema();
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $stmt->execute([$role]);
        return (int) $stmt->fetchColumn();
    }

    /** 设置用户角色（仅接受合法角色值）。 */
    public static function setRole(int $id, string $role): bool
    {
        if (!in_array($role, ['admin', 'creator', 'user'], true)) {
            return false;
        }
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'UPDATE users SET role = ?, updated_at = NOW() WHERE id = ?'
        );
        return $stmt->execute([$role, $id]);
    }

    /** 统计仍可用的管理员数量（可按用户排除，用于防止自锁；注销账号不算可用管理员）。 */
    public static function countActiveAdmins(int $excludeId = 0): int
    {
        self::ensureSchema();
        self::releaseExpiredBans();
        $sql = "SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 1 AND cancelled_at IS NULL";
        $params = [];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** 老站点自动补齐个人介绍、封禁、注销与恢复申请字段以及创作者角色。 */
    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $pdo = Database::connection();
        $stmt = $pdo->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
        );
        $existingColumns = [];
        $roleType = '';
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $columnRow) {
            $existingColumns[(string) $columnRow['COLUMN_NAME']] = true;
            if ($columnRow['COLUMN_NAME'] === 'role') {
                $roleType = (string) $columnRow['COLUMN_TYPE'];
            }
        }

        $columns = [
            'bio' => "ALTER TABLE `users` ADD COLUMN `bio` VARCHAR(500) DEFAULT NULL COMMENT '个人介绍'",
            'ban_until' => "ALTER TABLE `users` ADD COLUMN `ban_until` DATETIME DEFAULT NULL COMMENT '临时封禁到期时间'",
            'ban_reason' => "ALTER TABLE `users` ADD COLUMN `ban_reason` VARCHAR(500) DEFAULT NULL COMMENT '封禁原因'",
            'cancelled_at' => "ALTER TABLE `users` ADD COLUMN `cancelled_at` DATETIME DEFAULT NULL COMMENT '账号注销时间'",
            'recovery_requested_at' => "ALTER TABLE `users` ADD COLUMN `recovery_requested_at` DATETIME DEFAULT NULL COMMENT '恢复申请时间'",
            'recovery_reason' => "ALTER TABLE `users` ADD COLUMN `recovery_reason` VARCHAR(500) DEFAULT NULL COMMENT '恢复申请说明'",
            'recovery_reviewed_at' => "ALTER TABLE `users` ADD COLUMN `recovery_reviewed_at` DATETIME DEFAULT NULL COMMENT '恢复申请审核时间'",
            'recovery_reviewed_by' => "ALTER TABLE `users` ADD COLUMN `recovery_reviewed_by` INT UNSIGNED DEFAULT NULL COMMENT '恢复申请审核管理员'",
            'recovery_admin_note' => "ALTER TABLE `users` ADD COLUMN `recovery_admin_note` VARCHAR(500) DEFAULT NULL COMMENT '恢复申请审核备注'",
        ];
        foreach ($columns as $column => $sql) {
            if (empty($existingColumns[$column])) {
                $pdo->exec($sql);
            }
        }

        // 角色字段升级：老站点的 ENUM 只有 admin/user，自动补上 creator。
        if ($roleType !== '' && stripos($roleType, "'creator'") === false) {
            $pdo->exec(
                "ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','creator','user') NOT NULL DEFAULT 'user'"
            );
        }
        $done = true;
    }
}
