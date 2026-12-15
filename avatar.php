<?php
declare(strict_types=1);

/**
 * 默认头像：根据用户 ID 生成确定性的 GitHub 风格 identicon。
 * 同一 uid 永远得到同一个图案/颜色；用户上传头像后前台会优先使用上传文件。
 * 该端点不依赖数据库和 Session，便于浏览器长期缓存。
 */
$uid = isset($_GET['uid']) ? (int) $_GET['uid'] : 0;
$uid = max(0, min(999999999, $uid));

$hash = hash('sha256', 'mclauncher-portal-avatar|' . $uid);
$hue = (int) (hexdec(substr($hash, 0, 4)) % 360);
$bits = (int) hexdec(substr($hash, 4, 8));
if ($bits === 0) {
    $bits = 1;
}
$saturation = 46 + (int) (hexdec(substr($hash, 12, 2)) % 18);
$lightness = 40 + (int) (hexdec(substr($hash, 14, 2)) % 12);
$foreground = 'hsl(' . $hue . ', ' . $saturation . '%, ' . $lightness . '%)';
$background = 'hsl(' . $hue . ', ' . min(70, $saturation) . '%, 93%)';

$margin = 60;
$cell = 60;
$cells = [];
for ($col = 0; $col < 3; $col++) {
    for ($row = 0; $row < 5; $row++) {
        $bit = ($bits >> ($col * 5 + $row)) & 1;
        if ($bit !== 1) {
            continue;
        }
        $cells[] = [$margin + $col * $cell, $margin + $row * $cell];
        $mirrorCol = 4 - $col;
        if ($mirrorCol !== $col) {
            $cells[] = [$margin + $mirrorCol * $cell, $margin + $row * $cell];
        }
    }
}

header('Content-Type: image/svg+xml; charset=UTF-8');
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 420" width="420" height="420" role="img" aria-label="Default avatar">' . "\n";
echo '  <rect width="420" height="420" fill="' . $background . '"/>' . "\n";
echo '  <g fill="' . $foreground . '" shape-rendering="crispEdges">' . "\n";
foreach ($cells as $cellPoint) {
    echo '    <rect x="' . $cellPoint[0] . '" y="' . $cellPoint[1] . '" width="60" height="60"/>' . "\n";
}
echo '  </g>' . "\n";
echo '</svg>' . "\n";
