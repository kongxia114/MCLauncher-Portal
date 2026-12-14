<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 版本下载项：关联到管理员登记的下载仓库和相对路径。
 */
class ProgramAsset
{
    /** 详情页固定展示这些平台，缺少的显示为禁用按钮。 */
    public const PLATFORMS = [
        'windows-x64'   => 'Windows x64',
        'windows-arm64' => 'Windows ARM64',
        'linux-x64'     => 'Linux x64',
        'linux-arm64'   => 'Linux ARM64',
    ];

    public static function platforms(): array
    {
        return self::PLATFORMS;
    }

    public static function platformLabel(string $platform): string
    {
        return self::PLATFORMS[$platform] ?? $platform;
    }

    public static function byVersion(int $versionId, bool $publishedOnly = false): array
    {
        self::ensureTable();
        $sql = 'SELECT id, version_id, platform, label, repository_id, relative_path, file_name, file_size,
                       sha256, is_published, download_count, created_at, updated_at
                FROM program_assets WHERE version_id = ?';
        if ($publishedOnly) {
            $sql .= ' AND is_published = 1';
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([$versionId]);
        $rows = $stmt->fetchAll();
        usort($rows, function (array $a, array $b): int {
            $order = array_flip(array_keys(self::PLATFORMS));
            $ai = $order[$a['platform']] ?? 999;
            $bi = $order[$b['platform']] ?? 999;
            return $ai <=> $bi;
        });
        return $rows;
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, version_id, platform, label, repository_id, relative_path, file_name, file_size,
                    sha256, is_published, download_count, created_at, updated_at
             FROM program_assets WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** 带版本、程序与发布状态的下载项，供下载入口校验。 */
    public static function findWithDetails(int $id): ?array
    {
        self::ensureTable();
        ProgramVersion::ensureTable();
        Program::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT a.id, a.version_id, a.platform, a.label, a.repository_id, a.relative_path, a.file_name,
                    a.file_size, a.sha256, a.is_published AS asset_published,
                    v.version, v.is_published AS version_published, v.program_id,
                    p.slug, p.name AS program_name, p.is_published AS program_published
             FROM program_assets a
             JOIN program_versions v ON v.id = a.version_id
             JOIN programs p ON p.id = v.program_id
             WHERE a.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findDuplicate(int $versionId, string $platform, int $excludeId = 0): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id FROM program_assets WHERE version_id = ? AND platform = ? AND id <> ? LIMIT 1'
        );
        $stmt->execute([$versionId, $platform, $excludeId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** 同步时按平台找已有行，以便更新并保留下载次数。 */
    public static function findByVersionPlatform(int $versionId, string $platform): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT * FROM program_assets WHERE version_id = ? AND platform = ? LIMIT 1'
        );
        $stmt->execute([$versionId, $platform]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** 同步前先全部下线，随后把当前仓库存在的平台重新置为发布。 */
    public static function disableForVersion(int $versionId): void
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE program_assets SET is_published = 0 WHERE version_id = ?'
        );
        $stmt->execute([$versionId]);
    }

    public static function save(?int $id, int $versionId, string $platform, string $label, int $repositoryId,
                                string $relativePath, string $fileName, int $fileSize, string $sha256,
                                bool $published): int
    {
        self::ensureTable();
        $pdo = Database::connection();
        $sha256 = $sha256 === '' ? null : $sha256;
        if ($id !== null && $id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE program_assets
                 SET platform = ?, label = ?, repository_id = ?, relative_path = ?, file_name = ?,
                     file_size = ?, sha256 = ?, is_published = ?
                 WHERE id = ? AND version_id = ?'
            );
            $stmt->execute([$platform, $label, $repositoryId, $relativePath, $fileName, $fileSize,
                            $sha256, $published ? 1 : 0, $id, $versionId]);
            return $id;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO program_assets
                (version_id, platform, label, repository_id, relative_path, file_name, file_size, sha256,
                 is_published, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$versionId, $platform, $label, $repositoryId, $relativePath, $fileName, $fileSize,
                        $sha256, $published ? 1 : 0]);
        return (int) $pdo->lastInsertId();
    }

    public static function delete(int $id): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare('DELETE FROM program_assets WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public static function incrementDownload(int $id): void
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE program_assets SET download_count = download_count + 1 WHERE id = ?'
        );
        $stmt->execute([$id]);
    }

    public static function countByRepository(int $repositoryId): int
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM program_assets WHERE repository_id = ?'
        );
        $stmt->execute([$repositoryId]);
        return (int) $stmt->fetchColumn();
    }

    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `program_assets` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `version_id`     INT UNSIGNED NOT NULL,
                `platform`       VARCHAR(30)  NOT NULL,
                `label`          VARCHAR(100) DEFAULT NULL,
                `repository_id`  INT UNSIGNED NOT NULL,
                `relative_path`  VARCHAR(500) NOT NULL,
                `file_name`      VARCHAR(255) DEFAULT NULL,
                `file_size`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `sha256`         CHAR(64)     DEFAULT NULL,
                `is_published`   TINYINT(1)   NOT NULL DEFAULT 1,
                `download_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `created_at`     DATETIME     NOT NULL,
                `updated_at`     DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_version_platform` (`version_id`, `platform`),
                KEY `idx_program_assets_repository` (`repository_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }
}
