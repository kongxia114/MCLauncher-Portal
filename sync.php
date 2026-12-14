<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\ApiAuth;
use App\Core\GitHubSync;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode([
        'ok' => false,
        'error' => '该接口只接受 POST',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$configuredKey = trim((string) setting('sync_api_key', ''));
if ($configuredKey === '') {
    http_response_code(503);
    echo json_encode([
        'ok' => false,
        'error' => '站点尚未配置同步密钥，已禁用同步触发',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 同步触发使用独立的同步密钥；支持 X-Sync-Key / Bearer / ?key=。
ApiAuth::guardSync();

$now = time();
$lastTrigger = (int) setting('last_sync_trigger_at', '0');
if ($lastTrigger > 0 && ($now - $lastTrigger) < 300) {
    http_response_code(429);
    header('Retry-After: 300');
    echo json_encode([
        'ok' => false,
        'error' => '同步触发过于频繁，请稍后再试',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
set_setting('last_sync_trigger_at', (string) $now);

try {
    $results = GitHubSync::syncEnabledRepositories(true);
    $allOk = true;
    foreach ($results as $result) {
        if (empty($result['ok'])) {
            $allOk = false;
            break;
        }
    }
    echo json_encode([
        'ok' => $allOk,
        'count' => count($results),
        'results' => $results,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    logger('error', 'sync.php 触发同步失败：' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => '同步触发失败',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
