<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * 程序版本，例如 5.2.5 或 v2.16.0。
 */
class ProgramVersion
{
    public static function byProgram(int $programId, bool $publishedOnly = false): array
    {
        self::ensureTable();
        $sql = 'SELECT id, program_id, version, title, notes, channel, is_published, released_at, created_at, updated_at
                FROM program_versions WHERE program_id = ?';
        if ($publishedOnly) {
            $sql .= ' AND is_published = 1';
        }
        $sql .= ' ORDER BY released_at DESC, id DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([$programId]);
        $rows = $stmt->fetchAll();
        usort($rows, static function (array $a, array $b): int {
            $aDate = (string) ($a['released_at'] ?? '');
            $bDate = (string) ($b['released_at'] ?? '');
            if ($aDate !== $bDate) {
                return $aDate < $bDate ? 1 : -1;
            }
            $aVersion = ltrim(trim((string) $a['version']), 'vV');
            $bVersion = ltrim(trim((string) $b['version']), 'vV');
            if (preg_match('/^\d/', $aVersion) && preg_match('/^\d/', $bVersion)) {
                $cmp = version_compare($bVersion, $aVersion);
                if ($cmp !== 0) {
                    return $cmp;
                }
            } else {
                $cmp = strnatcasecmp($bVersion, $aVersion);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }
            return (int) $b['id'] <=> (int) $a['id'];
        });
        return $rows;
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, program_id, version, title, notes, channel, is_published, released_at, created_at, updated_at
             FROM program_versions WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findDuplicate(int $programId, string $version, int $excludeId = 0): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id FROM program_versions WHERE program_id = ? AND version = ? AND id <> ? LIMIT 1'
        );
        $stmt->execute([$programId, $version, $excludeId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function save(?int $id, int $programId, string $version, string $title, string $notes,
                                string $channel, ?string $releasedAt, bool $published): int
    {
        self::ensureTable();
        $pdo = Database::connection();
        $releasedAt = ($releasedAt === null || trim($releasedAt) === '') ? null : trim($releasedAt);
        if ($id !== null && $id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE program_versions
                 SET version = ?, title = ?, notes = ?, channel = ?, released_at = ?, is_published = ?
                 WHERE id = ? AND program_id = ?'
            );
            $stmt->execute([$version, $title, $notes, $channel, $releasedAt, $published ? 1 : 0, $id, $programId]);
            return $id;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO program_versions
                (program_id, version, title, notes, channel, released_at, is_published, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$programId, $version, $title, $notes, $channel, $releasedAt, $published ? 1 : 0]);
        return (int) $pdo->lastInsertId();
    }

    public static function delete(int $id): bool
    {
        self::ensureTable();
        ProgramAsset::ensureTable();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('DELETE FROM program_assets WHERE version_id = ?');
            $stmt->execute([$id]);
            $stmt = $pdo->prepare('DELETE FROM program_versions WHERE id = ?');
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
            "CREATE TABLE IF NOT EXISTS `program_versions` (
                `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `program_id`   INT UNSIGNED NOT NULL,
                `version`      VARCHAR(80)  NOT NULL,
                `title`        VARCHAR(150) DEFAULT NULL,
                `notes`        TEXT,
                `channel`      VARCHAR(20)  NOT NULL DEFAULT 'stable',
                `is_published` TINYINT(1)   NOT NULL DEFAULT 1,
                `released_at`  DATE         DEFAULT NULL,
                `created_at`   DATETIME     NOT NULL,
                `updated_at`   DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_program_version` (`program_id`, `version`),
                KEY `idx_program_versions_published` (`program_id`, `is_published`, `released_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }
}
