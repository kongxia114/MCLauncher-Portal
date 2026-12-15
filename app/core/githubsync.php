<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\DownloadRepository;
use App\Models\Program;
use App\Models\ProgramAsset;
use App\Models\ProgramVersion;

/**
 * 从管理员登记的 GitHub 仓库同步程序、Release 和平台下载项到本地数据库。
 * 只在需要时调用；结果保存在 programs / program_versions / program_assets。
 */
class GitHubSync
{
    private const SYNC_TTL = 1800;

    public static function isGitHubRepositoryUrl(string $url): bool
    {
        return self::parseRepositoryUrl($url) !== null;
    }

    /**
     * 把 GitHub 仓库链接规范化成 https://github.com/owner/repo/。
     * 仅接受 http/https 的 github.com 链接。
     */
    public static function normalizeRepositoryUrl(string $url): ?string
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme'])) {
            return null;
        }
        if (!in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $parsed = self::parseRepositoryUrl($url);
        if ($parsed === null) {
            return null;
        }
        return 'https://github.com/' . $parsed['owner'] . '/' . $parsed['repo'] . '/';
    }

    /**
     * 从 GitHub 仓库链接提取一个纯小写 slug，供作品 URL 标识使用。
     */
    public static function repositorySlug(string $url): ?string
    {
        $parsed = self::parseRepositoryUrl(trim($url));
        if ($parsed === null) {
            return null;
        }
        $slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $parsed['repo']));
        $slug = trim($slug, '-');
        if (strlen($slug) > 80) {
            $slug = rtrim(substr($slug, 0, 80), '-');
        }
        if (strlen($slug) < 2) {
            $slug = 'work-' . substr(sha1($parsed['owner'] . '/' . $parsed['repo']), 0, 8);
        }
        return $slug;
    }

    /**
     * 同步所有启用的 GitHub 仓库。非 GitHub 仓库直接跳过。
     * @return array<int, array<string, mixed>>
     */
    public static function syncEnabledRepositories(bool $force = false): array
    {
        $results = [];
        foreach (DownloadRepository::all(true) as $repository) {
            if (!self::isGitHubRepositoryUrl((string) $repository['base_url'])) {
                continue;
            }
            $results[] = self::syncRepository($repository, $force);
        }
        return $results;
    }

    public static function syncRepositoryById(int $id, bool $force = true): array
    {
        $repository = DownloadRepository::find($id);
        if (!$repository) {
            return ['ok' => false, 'message' => '找不到下载仓库'];
        }
        return self::syncRepository($repository, $force);
    }

    /**
     * @return array{ok:bool, skipped?:bool, message:string}
     */
    public static function syncRepository(array $repository, bool $force = false): array
    {
        $repositoryId = (int) ($repository['id'] ?? 0);
        $url = (string) ($repository['base_url'] ?? '');
        $parsed = self::parseRepositoryUrl($url);
        if ($parsed === null) {
            return ['ok' => true, 'skipped' => true, 'message' => '非 GitHub 仓库，不需要自动同步'];
        }
        if (!$force && self::isFresh($repository)) {
            return ['ok' => true, 'skipped' => true, 'message' => '最近已同步，稍后自动刷新'];
        }

        try {
            $data = self::fetchRepositoryData($parsed['owner'], $parsed['repo']);
            self::syncIntoDatabase($repository, $data['repo'], $data['releases']);
            DownloadRepository::markSync($repositoryId, null);
            return ['ok' => true, 'message' => '同步成功'];
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            logger('error', 'GitHub 仓库同步失败：' . $message, ['repository_id' => $repositoryId]);
            try {
                DownloadRepository::markSync($repositoryId, $message);
            } catch (\Throwable $ignored) {
                // 同步状态写回失败不影响页面
            }
            return ['ok' => false, 'message' => '同步失败：' . $message];
        }
    }

    private static function isFresh(array $repository): bool
    {
        $last = (string) ($repository['last_synced_at'] ?? '');
        if ($last === '') {
            return false;
        }
        $timestamp = strtotime($last);
        return $timestamp !== false && (time() - $timestamp) < self::SYNC_TTL;
    }

    /**
     * @return array{owner:string, repo:string}|null
     */
    private static function parseRepositoryUrl(string $url): ?array
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }
        $host = strtolower((string) $parts['host']);
        if ($host !== 'github.com' && $host !== 'www.github.com') {
            return null;
        }
        $segments = array_values(array_filter(explode('/', trim((string) ($parts['path'] ?? ''), '/')), 'strlen'));
        if (count($segments) < 2) {
            return null;
        }
        $owner = $segments[0];
        $repo = $segments[1];
        if (substr($repo, -4) === '.git') {
            $repo = substr($repo, 0, -4);
        }
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $owner) || !preg_match('/^[A-Za-z0-9_.-]+$/', $repo)) {
            return null;
        }
        return ['owner' => $owner, 'repo' => $repo];
    }

    /**
     * @return array{repo:array, releases:array}
     */
    private static function fetchRepositoryData(string $owner, string $repo): array
    {
        $base = 'https://api.github.com/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo);
        $repoInfo = self::requestJson($base);
        $releases = self::requestJson($base . '/releases?per_page=20');
        if (!is_array($repoInfo) || array_keys($repoInfo) === range(0, count($repoInfo) - 1)) {
            throw new \RuntimeException('GitHub 返回的仓库数据格式不正确');
        }
        if (isset($repoInfo['message'])) {
            throw new \RuntimeException((string) $repoInfo['message']);
        }
        if (!is_array($releases) || isset($releases['message'])) {
            $message = is_array($releases) && isset($releases['message'])
                ? (string) $releases['message']
                : 'GitHub 返回的 Release 数据格式不正确';
            throw new \RuntimeException($message);
        }
        return ['repo' => $repoInfo, 'releases' => $releases];
    }

    private static function requestJson(string $url): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('服务器未启用 PHP cURL 扩展');
        }
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        $token = getenv('GITHUB_TOKEN');
        if (!$token) {
            $token = (string) config('github.token', '');
        }
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'MCLauncherDownloadCenter/1.0',
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new \RuntimeException('无法连接 GitHub：' . ($error !== '' ? $error : '网络错误'));
        }
        if ($status !== 200) {
            $decoded = json_decode((string) $body, true);
            $message = is_array($decoded) && isset($decoded['message']) ? (string) $decoded['message'] : ('HTTP ' . $status);
            throw new \RuntimeException('GitHub API 请求失败：' . $message);
        }
        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('GitHub 返回了无法解析的 JSON');
        }
        return $decoded;
    }

    private static function syncIntoDatabase(array $repository, array $repoInfo, array $releases): void
    {
        $repositoryId = (int) $repository['id'];
        $program = Program::findByRepositoryId($repositoryId);
        $publisherId = self::resolvePublisherId($repository);
        $name = trim((string) ($repoInfo['name'] ?? ''));
        if ($name === '') {
            $name = (string) ($repository['name'] ?? ('program-' . $repositoryId));
        }
        $description = trim((string) ($repoInfo['description'] ?? ''));
        $language = trim((string) ($repoInfo['language'] ?? ''));
        $sortOrder = (int) ($repository['sort_order'] ?? 0);

        if ($program === null) {
            $slug = self::makeSlug($name, $repositoryId);
            $programId = Program::save(null, $name, $slug, $description, $language, $sortOrder, true, $publisherId, $repositoryId);
        } else {
            $programId = (int) $program['id'];
            Program::save($programId, $name, (string) $program['slug'], $description, $language, $sortOrder, true, $publisherId, $repositoryId);
        }

        $versionIds = [];
        foreach ($releases as $release) {
            if (!is_array($release) || !empty($release['draft'])) {
                continue;
            }
            $tag = trim((string) ($release['tag_name'] ?? ''));
            if ($tag === '') {
                continue;
            }
            $title = trim((string) ($release['name'] ?? ''));
            if ($title === '') {
                $title = $tag;
            }
            $notes = (string) ($release['body'] ?? '');
            $channel = !empty($release['prerelease']) ? 'beta' : 'stable';
            $releasedAt = null;
            $publishedAt = (string) ($release['published_at'] ?? '');
            if ($publishedAt !== '') {
                $date = substr($publishedAt, 0, 10);
                $parsedDate = \DateTime::createFromFormat('Y-m-d', $date);
                if ($parsedDate && $parsedDate->format('Y-m-d') === $date) {
                    $releasedAt = $date;
                }
            }
            $existing = ProgramVersion::findDuplicate($programId, $tag);
            $versionId = ProgramVersion::save(
                $existing ? (int) $existing['id'] : null,
                $programId,
                $tag,
                $title,
                $notes,
                $channel,
                $releasedAt,
                true
            );
            $versionIds[] = $versionId;
            ProgramAsset::disableForVersion($versionId);

            $chosen = [];
            $assets = isset($release['assets']) && is_array($release['assets']) ? $release['assets'] : [];
            foreach ($assets as $asset) {
                if (!is_array($asset)) {
                    continue;
                }
                $assetName = trim((string) ($asset['name'] ?? ''));
                if ($assetName === '') {
                    continue;
                }
                $platform = self::detectPlatform($assetName);
                if ($platform === null || isset($chosen[$platform])) {
                    continue;
                }
                $chosen[$platform] = $asset;
            }

            foreach ($chosen as $platform => $asset) {
                $assetName = (string) $asset['name'];
                $relativePath = 'releases/download/' . rawurlencode($tag) . '/' . rawurlencode($assetName);
                $sha256 = '';
                $digest = (string) ($asset['digest'] ?? '');
                if (preg_match('/^sha256:([a-f0-9]{64})$/i', $digest, $matches)) {
                    $sha256 = strtolower($matches[1]);
                }
                $existingAsset = ProgramAsset::findByVersionPlatform($versionId, (string) $platform);
                ProgramAsset::save(
                    $existingAsset ? (int) $existingAsset['id'] : null,
                    $versionId,
                    (string) $platform,
                    '',
                    $repositoryId,
                    $relativePath,
                    $assetName,
                    (int) ($asset['size'] ?? 0),
                    $sha256,
                    true
                );
            }
        }

        if ($versionIds) {
            $placeholders = implode(',', array_fill(0, count($versionIds), '?'));
            $stmt = \App\Core\Database::connection()->prepare(
                "UPDATE program_versions SET is_published = 0
                 WHERE program_id = ? AND id NOT IN ({$placeholders})"
            );
            $stmt->execute(array_merge([$programId], $versionIds));
        } else {
            $stmt = \App\Core\Database::connection()->prepare(
                'UPDATE program_versions SET is_published = 0 WHERE program_id = ?'
            );
            $stmt->execute([$programId]);
        }
    }

    private static function resolvePublisherId(array $repository): ?int
    {
        $createdBy = (int) ($repository['created_by'] ?? 0);
        if ($createdBy > 0) {
            return $createdBy;
        }
        $parsed = self::parseRepositoryUrl((string) ($repository['base_url'] ?? ''));
        if ($parsed !== null) {
            $stmt = \App\Core\Database::connection()->prepare(
                'SELECT id FROM users WHERE username = ? LIMIT 1'
            );
            $stmt->execute([$parsed['owner']]);
            $row = $stmt->fetch();
            if ($row) {
                return (int) $row['id'];
            }
        }
        $row = \App\Core\Database::connection()->query(
            'SELECT id FROM users WHERE role = \'admin\' ORDER BY id ASC LIMIT 1'
        )->fetch();
        return $row ? (int) $row['id'] : null;
    }

    private static function makeSlug(string $name, int $repositoryId): string
    {
        $slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $name));
        $slug = trim($slug, '-');
        if (strlen($slug) < 2) {
            $slug = 'program-' . $repositoryId;
        }
        $slug = substr($slug, 0, 60);
        if (Program::findBySlug($slug) !== null) {
            $slug = substr($slug, 0, 50) . '-' . $repositoryId;
            $counter = 2;
            while (Program::findBySlug($slug) !== null) {
                $slug = substr($slug, 0, 50) . '-' . $repositoryId . '-' . $counter;
                $counter++;
            }
        }
        return $slug;
    }

    private static function detectPlatform(string $name): ?string
    {
        $lower = strtolower($name);
        if (preg_match('/source\s*code/i', $lower)) {
            return null;
        }
        if (preg_match('/\.(sha(1|224|256|384|512)|md5|sig|asc)$/', $lower)) {
            return null;
        }
        $isLinux = preg_match('/(^|[-_.])linux(64)?([-_.]|$)/', $lower)
            || preg_match('/\.(deb|rpm|appimage)$/', $lower);
        $isWindows = preg_match('/(^|[-_.])(win|windows)(64|32)?([-_.]|$)/', $lower)
            || preg_match('/\.(exe|msi)$/', $lower);
        $isArm = preg_match('/(arm64|aarch64|armv8)/', $lower);
        $isX64 = preg_match('/(x64|amd64|x86_64|x86-64|win64)/', $lower);

        if ($isLinux && $isArm) {
            return 'linux-arm64';
        }
        if ($isLinux && $isX64) {
            return 'linux-x64';
        }
        if ($isWindows && $isArm) {
            return 'windows-arm64';
        }
        if ($isWindows && $isX64) {
            return 'windows-x64';
        }
        if ($isLinux && !$isArm) {
            return 'linux-x64';
        }
        if ($isWindows && !$isArm) {
            return 'windows-x64';
        }
        return null;
    }
}
