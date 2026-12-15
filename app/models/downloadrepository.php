<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * 外部下载仓库：管理员只需要登记仓库基础地址，实际文件由仓库域名提供。
 * 本站只保存仓库信息和下载计数，不保存大文件。
 */
class DownloadRepository
{
    public static function all(bool $onlyEnabled = false): array
    {
        self::ensureTable();
        $sql = 'SELECT id, name, base_url, enabled, sort_order, download_count, created_by,
                       last_synced_at, last_sync_error, created_at, updated_at
                FROM download_repositories';
        if ($onlyEnabled) {
            $sql .= ' WHERE enabled = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return Database::connection()->query($sql)->fetchAll();
    }

    public static function count(): int
    {
        self::ensureTable();
        return (int) Database::connection()->query('SELECT COUNT(*) FROM download_repositories')->fetchColumn();
    }

    /** 按登记地址查找仓库（GitHub 关联时可用大小写不敏感匹配）。 */
    public static function findByBaseUrl(string $baseUrl, bool $caseInsensitive = false): ?array
    {
        self::ensureTable();
        $sql = 'SELECT id, name, base_url, enabled, sort_order, download_count, created_by,
                       last_synced_at, last_sync_error, created_at, updated_at
                FROM download_repositories
                WHERE ' . ($caseInsensitive ? 'LOWER(base_url) = LOWER(?)' : 'base_url = ?') . '
                ORDER BY id ASC LIMIT 1';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([$baseUrl]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'SELECT id, name, base_url, enabled, sort_order, download_count, created_by,
                    last_synced_at, last_sync_error, created_at, updated_at
             FROM download_repositories WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * 新增或更新仓库。
     * $baseUrl 必须已经通过 normalizeBaseUrl()。
     */
    public static function save(?int $id, string $name, string $baseUrl, bool $enabled, int $sortOrder,
                                ?int $createdBy = null): int
    {
        self::ensureTable();
        $pdo = Database::connection();
        $name = trim($name);
        $sortOrder = max(-99999, min(99999, $sortOrder));

        if ($id !== null && $id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE download_repositories
                 SET name = ?, base_url = ?, enabled = ?, sort_order = ?,
                     created_by = COALESCE(created_by, ?)
                 WHERE id = ?'
            );
            $stmt->execute([$name, $baseUrl, $enabled ? 1 : 0, $sortOrder, $createdBy, $id]);
            return $id;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO download_repositories (name, base_url, enabled, sort_order, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$name, $baseUrl, $enabled ? 1 : 0, $sortOrder, $createdBy]);
        return (int) $pdo->lastInsertId();
    }

    public static function delete(int $id): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare('DELETE FROM download_repositories WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public static function toggle(int $id): bool
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE download_repositories SET enabled = IF(enabled = 1, 0, 1) WHERE id = ?'
        );
        return $stmt->execute([$id]);
    }

    public static function incrementDownload(int $id): void
    {
        self::ensureTable();
        $stmt = Database::connection()->prepare(
            'UPDATE download_repositories SET download_count = download_count + 1 WHERE id = ?'
        );
        $stmt->execute([$id]);
    }

    public static function markSync(int $id, ?string $error): void
    {
        self::ensureTable();
        $error = $error === null ? null : mb_substr($error, 0, 500);
        $stmt = Database::connection()->prepare(
            'UPDATE download_repositories SET last_synced_at = NOW(), last_sync_error = ? WHERE id = ?'
        );
        $stmt->execute([$error, $id]);
    }

    /**
     * 规范化仓库基础地址：只接受 http/https，不允许账号密码、查询串和锚点。
     * 统一保留结尾的 /，方便后续拼接相对路径。
     */
    public static function normalizeBaseUrl(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $input)) {
            $input = 'https://' . $input;
        }
        if (strlen($input) > 500) {
            return null;
        }
        $parts = parse_url($input);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        if (strpos($host, ':') !== false && substr($host, 0, 1) !== '[') {
            $host = '[' . $host . ']';
        }
        $port = '';
        if (isset($parts['port']) && (int) $parts['port'] > 0) {
            $port = ':' . (int) $parts['port'];
        }
        $path = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
        if (substr($path, -1) !== '/') {
            $path .= '/';
        }
        return $scheme . '://' . $host . $port . $path;
    }

    /**
     * 把客户端提供的相对路径安全地拼到仓库基础地址后面。
     * 不接受协议、查询串、反斜杠、空路径或目录穿越。
     */
    public static function resolveUrl(array $repository, string $relativePath): ?string
    {
        $base = (string) ($repository['base_url'] ?? '');
        if ($base === '') {
            return null;
        }

        $path = trim($relativePath);
        if ($path === '') {
            return null;
        }
        if (strpos($path, '\\') !== false || preg_match('~[\x00-\x1F\x7F]~', $path)) {
            return null;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $path) || strpos($path, '//') !== false) {
            return null;
        }
        if (strpos($path, '?') !== false || strpos($path, '#') !== false) {
            return null;
        }

        $decoded = $path;
        for ($i = 0; $i < 3; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }
        $decoded = ltrim($decoded, '/');
        if ($decoded === '') {
            return null;
        }

        $segments = explode('/', $decoded);
        $encoded = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
            if (strpos($segment, '\\') !== false || strpos($segment, "\0") !== false) {
                return null;
            }
            $encoded[] = rawurlencode($segment);
        }

        return rtrim($base, '/') . '/' . implode('/', $encoded);
    }

    /** 懒建表：老站点覆盖代码后无需手动执行 SQL。 */
    private static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `download_repositories` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name`           VARCHAR(100) NOT NULL,
                `base_url`       VARCHAR(500) NOT NULL,
                `enabled`        TINYINT(1)   NOT NULL DEFAULT 1,
                `sort_order`     INT          NOT NULL DEFAULT 0,
                `download_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `created_by`     INT UNSIGNED DEFAULT NULL,
                `last_synced_at` DATETIME     DEFAULT NULL,
                `last_sync_error` VARCHAR(500) DEFAULT NULL,
                `created_at`     DATETIME     NOT NULL,
                `updated_at`     DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_download_repositories_enabled` (`enabled`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::ensureColumn('download_repositories', 'created_by',
            'INT UNSIGNED DEFAULT NULL');
        self::ensureColumn('download_repositories', 'last_synced_at',
            'DATETIME DEFAULT NULL');
        self::ensureColumn('download_repositories', 'last_sync_error',
            'VARCHAR(500) DEFAULT NULL');
        // 老数据没有发布者时，归到最早的站点管理员，前台就能显示网站账号名。
        Database::connection()->exec(
            "UPDATE download_repositories
             SET created_by = (SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1)
             WHERE created_by IS NULL"
        );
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
