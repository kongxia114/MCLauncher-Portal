<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\ApiAuth;
use App\Models\DownloadRepository;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ApiAuth::guard();

function download_api_error(string $message, int $status): void
{
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $repoId = isset($_GET['repo']) && is_string($_GET['repo']) ? (int) $_GET['repo'] : 0;
    $path = isset($_GET['path']) && is_string($_GET['path']) ? $_GET['path'] : '';
    if ($repoId <= 0) {
        download_api_error('缺少 repo 参数', 400);
    }

    $repository = DownloadRepository::find($repoId);
    if (!$repository || (int) $repository['enabled'] !== 1) {
        download_api_error('下载仓库不存在或已禁用', 404);
    }

    $url = DownloadRepository::resolveUrl($repository, $path);
    if ($url === null) {
        download_api_error('下载路径无效或包含不安全的字符', 400);
    }

    echo json_encode([
        'ok' => true,
        'repository' => [
            'id' => (int) $repository['id'],
            'name' => (string) $repository['name'],
        ],
        'url' => $url,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    logger('error', '解析下载仓库地址失败：' . $e->getMessage());
    download_api_error('下载服务暂时不可用', 500);
}
