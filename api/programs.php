<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\ApiAuth;
use App\Core\GitHubSync;
use App\Models\Program;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=60');
header('X-Content-Type-Options: nosniff');
ApiAuth::guard();

try {
    try {
        GitHubSync::syncEnabledRepositories(false);
    } catch (Throwable $e) {
        logger('error', '程序列表 API 同步失败：' . $e->getMessage());
    }
    $programs = Program::allPublishedWithStats();
    $items = [];
    foreach ($programs as $program) {
        $items[] = [
            'id' => (int) $program['id'],
            'slug' => (string) $program['slug'],
            'name' => (string) $program['name'],
            'description' => (string) ($program['description'] ?? ''),
            'language' => (string) ($program['language'] ?? ''),
            'publisher' => [
                'username' => (string) ($program['publisher_username'] ?? ''),
                'nickname' => (string) ($program['publisher_nickname'] ?? ''),
            ],
            'latest_version' => $program['latest_version'] !== null ? (string) $program['latest_version'] : null,
            'latest_date' => $program['latest_date'] !== null ? (string) $program['latest_date'] : null,
            'download_count' => (int) $program['download_count'],
            'page_url' => url('program.php?slug=' . rawurlencode((string) $program['slug'])),
        ];
    }
    echo json_encode([
        'ok' => true,
        'count' => count($items),
        'programs' => $items,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    logger('error', '读取程序 JSON 列表失败：' . $e->getMessage());
    http_response_code(503);
    header('Cache-Control: no-store');
    echo json_encode([
        'ok' => false,
        'error' => '程序列表暂时不可用',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
