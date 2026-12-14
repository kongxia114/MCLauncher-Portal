<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Models\DownloadRepository;
use App\Models\ProgramAsset;

$assetId = isset($_GET['asset']) && is_string($_GET['asset']) ? (int) $_GET['asset'] : 0;
if ($assetId > 0) {
    $asset = ProgramAsset::findWithDetails($assetId);
    if (!$asset || (int) $asset['asset_published'] !== 1 ||
        (int) $asset['version_published'] !== 1 || (int) $asset['program_published'] !== 1) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo '下载项不存在或尚未发布';
        exit;
    }
    $repository = DownloadRepository::find((int) $asset['repository_id']);
    if (!$repository || (int) $repository['enabled'] !== 1) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo '下载仓库不存在或已禁用';
        exit;
    }
    $url = DownloadRepository::resolveUrl($repository, (string) $asset['relative_path']);
    if ($url === null) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo '下载路径无效';
        exit;
    }
    ProgramAsset::incrementDownload($assetId);
    DownloadRepository::incrementDownload((int) $repository['id']);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('Location: ' . $url, true, 302);
    exit;
}

$repoId = isset($_GET['repo']) && is_string($_GET['repo']) ? (int) $_GET['repo'] : 0;
$path = isset($_GET['path']) && is_string($_GET['path']) ? $_GET['path'] : '';

if ($repoId <= 0 || $path === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo '下载地址无效';
    exit;
}

$repository = DownloadRepository::find($repoId);
if (!$repository || (int) $repository['enabled'] !== 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '下载仓库不存在或已禁用';
    exit;
}

$url = DownloadRepository::resolveUrl($repository, $path);
if ($url === null) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo '下载路径无效';
    exit;
}

DownloadRepository::incrementDownload($repoId);

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Location: ' . $url, true, 302);
exit;
