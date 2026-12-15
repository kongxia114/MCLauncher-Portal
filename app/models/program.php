<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * 可下载程序。程序本身不保存文件，版本和下载项关联到外部下载仓库。
 */
class Program
{
    public static function all(bool $publishedOnly = false, ?int $createdBy = null): array
    {
        self::ensureTable();
        $sql = 'SELECT p.id, p.slug, p.name, p.description, p.language, p.sort_order, p.is_published,
                       p.created_by, p.source_repository_id, p.created_at, p.updated_at,
                       (SELECT u.username FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_username,
                       (SELECT u.nickname FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_nickname
                FROM programs p';
        $where = [];
        $params = [];
        if ($publishedOnly) {
            $where[] = 'p.is_published = 1';
        }
        if ($createdBy !== null) {
            $where[] = 'p.created_by = ?';
            $params[] = $createdBy;
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY p.sort_order ASC, p.id ASC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function allPublishedWithStats(?int $createdBy = null): array
    {
        self::ensureTable();
        ProgramVersion::ensureTable();
        ProgramAsset::ensureTable();
        $sql = 'SELECT p.id, p.slug, p.name, p.description, p.language, p.sort_order,
                       p.is_published, p.created_by, p.source_repository_id, p.created_at, p.updated_at,
                       (SELECT u.username FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_username,
                       (SELECT u.nickname FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_nickname,
                       (SELECT v.version FROM program_versions v
                         WHERE v.program_id = p.id AND v.is_published = 1
                         ORDER BY v.released_at DESC, v.id DESC LIMIT 1) AS latest_version,
                       (SELECT MAX(v.released_at) FROM program_versions v
                         WHERE v.program_id = p.id AND v.is_published = 1) AS latest_date,
                       (SELECT COALESCE(SUM(a.download_count), 0)
                          FROM program_assets a
                          JOIN program_versions v2 ON v2.id = a.version_id
                         WHERE v2.program_id = p.id AND v2.is_published = 1 AND a.is_published = 1) AS download_count
                FROM programs p
                WHERE p.is_published = 1';
        $params = [];
        if ($createdBy !== null) {
            $sql .= ' AND p.created_by = ?';
            $params[] = $createdBy;
        }
        $sql .= ' ORDER BY p.sort_order ASC, p.id ASC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        $programs = $stmt->fetchAll();
        // 同一日期的版本靠 publish 顺序的 id 会颠倒，统一用版本号排序后回填最新版本。
        foreach ($programs as $index => $program) {
            $versions = ProgramVersion::byProgram((int) $program['id'], true);
            if ($versions) {
                $programs[$index]['latest_version'] = (string) $versions[0]['version'];
                $programs[$index]['latest_date'] = $versions[0]['released_at'] !== null
                    ? (string) $versions[0]['released_at']
                    : null;
            } else {
                $programs[$index]['latest_version'] = null;
                $programs[$index]['latest_date'] = null;
            }
        }
        return $programs;
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.slug, p.name, p.description, p.language, p.sort_order, p.is_published,
                    p.created_by, p.source_repository_id, p.created_at, p.updated_at,
                    (SELECT u.username FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_username,
                    (SELECT u.nickname FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_nickname
             FROM programs p WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findBySlug(string $slug): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.slug, p.name, p.description, p.language, p.sort_order, p.is_published,
                    p.created_by, p.source_repository_id, p.created_at, p.updated_at,
                    (SELECT u.username FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_username,
                    (SELECT u.nickname FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_nickname
             FROM programs p WHERE p.slug = ? LIMIT 1'
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByRepositoryId(int $repositoryId): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.slug, p.name, p.description, p.language, p.sort_order, p.is_published,
                    p.created_by, p.source_repository_id, p.created_at, p.updated_at,
                    (SELECT u.username FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_username,
                    (SELECT u.nickname FROM users u WHERE u.id = p.created_by LIMIT 1) AS publisher_nickname
             FROM programs p WHERE p.source_repository_id = ? LIMIT 1'
        );
        $stmt->execute([$repositoryId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function save(?int $id, string $name, string $slug, string $description, string $language,
                                int $sortOrder, bool $published, ?int $createdBy = null,
                                ?int $sourceRepositoryId = null): int
    {
        self::ensureTable();
        $pdo = Database::connection();
        $sortOrder = max(-99999, min(99999, $sortOrder));
        if ($id !== null && $id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE programs
                 SET name = ?, slug = ?, description = ?, language = ?, sort_order = ?, is_published = ?,
                     created_by = COALESCE(created_by, ?), source_repository_id = COALESCE(source_repository_id, ?)
                 WHERE id = ?'
            );
            $stmt->execute([$name, $slug, $description, $language, $sortOrder, $published ? 1 : 0,
                            $createdBy, $sourceRepositoryId, $id]);
            return $id;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO programs
                (name, slug, description, language, sort_order, is_published, created_by, source_repository_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$name, $slug, $description, $language, $sortOrder, $published ? 1 : 0,
                        $createdBy, $sourceRepositoryId]);
        return (int) $pdo->lastInsertId();
    }

    /** 设置/清除作品关联的源仓库（GitHub 下载仓库）。 */
    public static function setSourceRepositoryId(int $id, ?int $repositoryId): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE programs SET source_repository_id = ?, updated_at = NOW() WHERE id = ?'
        );
        return $stmt->execute([$repositoryId, $id]);
    }

    public static function countAll(bool $publishedOnly = false, ?int $createdBy = null): int
    {
        self::ensureTable();
        $sql = 'SELECT COUNT(*) FROM programs p';
        $where = [];
        $params = [];
        if ($publishedOnly) {
            $where[] = 'p.is_published = 1';
        }
        if ($createdBy !== null) {
            $where[] = 'p.created_by = ?';
            $params[] = $createdBy;
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function delete(int $id): bool
    {
        self::ensureTable();
        ProgramVersion::ensureTable();
        ProgramAsset::ensureTable();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'DELETE a FROM program_assets a
                 JOIN program_versions v ON v.id = a.version_id
                 WHERE v.program_id = ?'
            );
            $stmt->execute([$id]);
            $stmt = $pdo->prepare('DELETE FROM program_versions WHERE program_id = ?');
            $stmt->execute([$id]);
            $stmt = $pdo->prepare('DELETE FROM programs WHERE id = ?');
            $stmt->execute([$id]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `programs` (
                `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug`         VARCHAR(80)  NOT NULL,
                `name`         VARCHAR(100) NOT NULL,
                `description`  TEXT,
                `language`     VARCHAR(60)  DEFAULT NULL,
                `sort_order`   INT          NOT NULL DEFAULT 0,
                `is_published` TINYINT(1)   NOT NULL DEFAULT 1,
                `created_by`   INT UNSIGNED DEFAULT NULL,
                `source_repository_id` INT UNSIGNED DEFAULT NULL,
                `created_at`   DATETIME     NOT NULL,
                `updated_at`   DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_programs_slug` (`slug`),
                KEY `idx_programs_created_by` (`created_by`),
                KEY `idx_programs_source_repository` (`source_repository_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::ensureColumn('programs', 'created_by', 'INT UNSIGNED DEFAULT NULL');
        self::ensureColumn('programs', 'source_repository_id', 'INT UNSIGNED DEFAULT NULL');
        $done = true;
    }

    private static function ensureColumn(string $table, string $column, string $definition): void
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        if ((int) $stmt->fetchColumn() > 0) {
            return;
        }
        Database::connection()->exec(
            "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}"
        );
    }
}
