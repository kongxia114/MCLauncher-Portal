<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\ApiAuth;
use App\Models\DownloadRepository;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ApiAuth::guard();

try {
    $repositories = DownloadRepository::all(true);
    $items = [];
    foreach ($repositories as $repo) {
        $items[] = [
            'id' => (int) $repo['id'],
            'name' => (string) $repo['name'],
            'base_url' => (string) $repo['base_url'],
            'sort_order' => (int) $repo['sort_order'],
            'download_count' => (int) $repo['download_count'],
        ];
    }
    echo json_encode([
        'ok' => true,
        'repositories' => $items,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    logger('error', '读取下载仓库失败：' . $e->getMessage());
    http_response_code(503);
    echo json_encode([
        'ok' => false,
        'error' => '下载仓库暂时不可用',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
