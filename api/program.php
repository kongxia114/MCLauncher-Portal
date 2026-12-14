<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\ApiAuth;
use App\Core\GitHubSync;
use App\Models\DownloadRepository;
use App\Models\Program;
use App\Models\ProgramAsset;
use App\Models\ProgramVersion;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=60');
header('X-Content-Type-Options: nosniff');
ApiAuth::guard();

function program_api_error(string $message, int $status): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    echo json_encode([
        'ok' => false,
        'error' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $slug = isset($_GET['slug']) && is_string($_GET['slug']) ? trim($_GET['slug']) : '';
    if ($slug === '') {
        program_api_error('缺少 slug 参数', 400);
    }
    try {
        GitHubSync::syncEnabledRepositories(false);
    } catch (Throwable $e) {
        logger('error', '程序详情 API 同步失败：' . $e->getMessage());
    }
    $program = Program::findBySlug($slug);
    if (!$program || (int) $program['is_published'] !== 1) {
        program_api_error('程序不存在或尚未发布', 404);
    }

    $repositories = [];
    foreach (DownloadRepository::all(false) as $repository) {
        $repositories[(int) $repository['id']] = $repository;
    }

    $platforms = ProgramAsset::platforms();
    $versions = [];
    foreach (ProgramVersion::byProgram((int) $program['id'], true) as $version) {
        $assetMap = [];
        foreach (ProgramAsset::byVersion((int) $version['id'], true) as $asset) {
            $assetMap[$asset['platform']] = $asset;
        }

        $platformItems = [];
        foreach ($platforms as $platformKey => $platformLabel) {
            $asset = $assetMap[$platformKey] ?? null;
            $item = [
                'platform' => $platformKey,
                'label' => $platformLabel,
                'available' => false,
            ];
            if ($asset !== null) {
                $repository = $repositories[(int) $asset['repository_id']] ?? null;
                $directUrl = null;
                if ($repository && (int) $repository['enabled'] === 1) {
                    $directUrl = DownloadRepository::resolveUrl($repository, (string) $asset['relative_path']);
                }
                if ($directUrl !== null) {
                    $item['available'] = true;
                    $item['asset'] = [
                        'id' => (int) $asset['id'],
                        'platform' => (string) $asset['platform'],
                        'label' => trim((string) ($asset['label'] ?? '')) !== ''
                            ? (string) $asset['label']
                            : $platformLabel,
                        'file_name' => (string) ($asset['file_name'] ?? ''),
                        'size' => (int) ($asset['file_size'] ?? 0),
                        'sha256' => !empty($asset['sha256']) ? (string) $asset['sha256'] : null,
                        'url' => $directUrl,
                        'download_url' => url('download.php?asset=' . (int) $asset['id']),
                    ];
                }
            }
            $platformItems[] = $item;
        }

        $versions[] = [
            'id' => (int) $version['id'],
            'version' => (string) $version['version'],
            'title' => (string) ($version['title'] ?? ''),
            'channel' => (string) $version['channel'],
            'released_at' => $version['released_at'] !== null ? (string) $version['released_at'] : null,
            'notes' => (string) ($version['notes'] ?? ''),
            'platforms' => $platformItems,
        ];
    }

    $latestStable = null;
    foreach ($versions as $versionItem) {
        if ($versionItem['channel'] === 'stable') {
            $latestStable = $versionItem;
            break;
        }
    }
    if ($latestStable === null && $versions) {
        $latestStable = $versions[0];
    }

    echo json_encode([
        'ok' => true,
        'program' => [
            'id' => (int) $program['id'],
            'slug' => (string) $program['slug'],
            'name' => (string) $program['name'],
            'description' => (string) ($program['description'] ?? ''),
            'language' => (string) ($program['language'] ?? ''),
            'publisher' => [
                'username' => (string) ($program['publisher_username'] ?? ''),
                'nickname' => (string) ($program['publisher_nickname'] ?? ''),
            ],
            'page_url' => url('program.php?slug=' . rawurlencode((string) $program['slug'])),
        ],
        'latest' => $latestStable,
        'versions' => $versions,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    logger('error', '读取程序 JSON 详情失败：' . $e->getMessage());
    program_api_error('程序详情暂时不可用', 503);
}
