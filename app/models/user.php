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
    /** 按 ID 查找，返回数组或 null。 */
    public static function find(int $id): ?array
    {
        self::ensureSchema();
        $stmt = Database::connection()->prepare(
            'SELECT id, username, email, nickname, bio, avatar, role, status, created_at, updated_at
             FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** 分页列表（管理员后台用）。返回 [行数组, 总数]。 */
    public static function paginate(int $page = 1, int $perPage = 20): array
    {
        self::ensureSchema();
        $pdo = Database::connection();
        $total = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $pdo->prepare(
            'SELECT id, username, email, nickname, bio, avatar, role, status, created_at
             FROM users ORDER BY id ASC LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return [$stmt->fetchAll(), $total];
    }

    /** 切换用户启用/禁用状态。 */
    public static function toggleStatus(int $id): bool
    {
        $pdo = Database::connection();
        $user = self::find($id);
        if (!$user) {
            return false;
        }
        $new = (int) $user['status'] === 1 ? 0 : 1;
        $stmt = $pdo->prepare('UPDATE users SET status = ? WHERE id = ?');
        return $stmt->execute([$new, $id]);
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

    /** 管理后台编辑账号。 */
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

    /** 统计仍可用的管理员数量（可按用户排除，用于防止自锁）。 */
    public static function countActiveAdmins(int $excludeId = 0): int
    {
        self::ensureSchema();
        $sql = "SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 1";
        $params = [];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** 老站点自动补齐个人介绍字段和创作者角色。 */
    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute(['users', 'bio']);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec(
                "ALTER TABLE `users` ADD COLUMN `bio` VARCHAR(500) DEFAULT NULL COMMENT '个人介绍'"
            );
        }

        // 角色字段升级：老站点的 ENUM 只有 admin/user，自动补上 creator。
        $stmt = $pdo->prepare(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute(['users', 'role']);
        $roleType = (string) $stmt->fetchColumn();
        if ($roleType !== '' && stripos($roleType, "'creator'") === false) {
            $pdo->exec(
                "ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','creator','user') NOT NULL DEFAULT 'user'"
            );
        }
        $done = true;
    }
}
