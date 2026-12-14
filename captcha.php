<?php
/**
 * 验证码端点。
 *   GET  captcha.php            → 输出真实验证码 PNG（答案存入登录/注册校验 session）
 *   GET  captcha.php?preview=1  → 输出预览图 PNG（答案存入后台测试 session，不影响登录）
 *        预览还支持 &type= &length= &distortion= 临时覆盖配置，用于实时预览未保存设置
 *   POST captcha.php?verify=1   → 校验后台预览输入，返回 JSON {ok: bool}（AJAX，不刷新页面）
 *
 * 直接输出，不经过页面模板。
 */
require __DIR__ . '/app/core/bootstrap.php';

// AJAX 测试验证：返回 JSON，不刷新页面
if (isset($_GET['verify']) && $_GET['verify'] === '1'
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $ok = \App\Core\Captcha::verifyPreview((string) ($_POST['captcha_test'] ?? ''));
    echo json_encode(['ok' => $ok], JSON_UNESCAPED_UNICODE);
    exit;
}

\App\Core\Captcha::output(
    isset($_GET['preview']) && $_GET['preview'] === '1'
);
