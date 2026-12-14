<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 图形验证码（基于 PHP GD 扩展）。
 *
 * 后台「站点设置 → 验证码」可配置（均存于 settings 表，无需改文件）：
 *   captcha_enabled     1/0    总开关
 *   captcha_type        math / alnum   数学题 或 数字+英文
 *   captcha_length      3-6    字符数（仅 alnum 生效）
 *   captcha_distortion  0-3    干扰/扭曲强度：0 关闭 1 低 2 中 3 高（含波形扭曲）
 *   captcha_on_login    1/0    登录页是否要求
 *   captcha_on_register 1/0    注册页是否要求
 *
 * 安全要点：
 *   - 答案存于 session，校验一次后立即销毁，防止重放。
 *   - 字母数字不区分大小写；数学题按数值比较。
 *   - 服务器未安装 GD 扩展时自动失效（不阻断登录/注册），避免把自己锁在外面。
 *
 * 使用：
 *   <img src="<?= url('captcha.php') ?>">
 *   if (Captcha::enabled('login') && !Captcha::verify($_POST['captcha'] ?? '')) { ... }
 */
class Captcha
{
    /** 真实校验用的 session 槽位（一次性）。 */
    private const SESSION_KEY = '_captcha_code';

    /** 后台预览/测试用的 session 槽位（与真实校验隔离，避免管理员测试影响登录态）。 */
    private const PREVIEW_KEY = '_captcha_preview';

    /** GD 扩展是否可用。 */
    public static function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatetruecolor');
    }

    /**
     * 当前上下文是否需要验证码。
     * $context: 'login' | 'register'。
     */
    public static function enabled(string $context): bool
    {
        if (!self::available()) {
            return false;
        }
        if (setting('captcha_enabled', '1') !== '1') {
            return false;
        }
        return setting('captcha_on_' . $context, '1') === '1';
    }

    /**
     * 生成验证码并直接输出 PNG 图像。
     * $preview=true 时把答案存入预览槽位（后台预览/测试用），
     * 且允许通过 URL 参数 type / length / distortion 临时覆盖配置，
     * 用于后台「改设置即看预览」，无需先保存。
     */
    public static function output(bool $preview = false): void
    {
        if (!self::available()) {
            self::outputPlaceholder();
            return;
        }

        // 预览模式下，URL 参数优先（实时反映未保存的设置）
        $type = setting('captcha_type', 'alnum') === 'math' ? 'math' : 'alnum';
        $lengthOverride = null;
        $distortionOverride = null;
        if ($preview) {
            if (isset($_GET['type']) && in_array($_GET['type'], ['math', 'alnum'], true)) {
                $type = $_GET['type'];
            }
            if (isset($_GET['length'])) {
                $lengthOverride = (int) $_GET['length'];
            }
            if (isset($_GET['distortion'])) {
                $distortionOverride = (int) $_GET['distortion'];
            }
        }

        if ($type === 'math') {
            [$text, $answer] = self::makeMath();
        } else {
            $text = self::makeAlnum($lengthOverride);
            $answer = $text;
        }

        $key = $preview ? self::PREVIEW_KEY : self::SESSION_KEY;
        $_SESSION[$key] = (string) $answer;

        $distortion = self::clampDistortion($distortionOverride ?? (int) setting('captcha_distortion', '2'));

        $image = self::render($text, $distortion);

        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        imagepng($image);
        imagedestroy($image);
    }

    /**
     * 校验后台预览验证码（供「测试验证」AJAX 调用）。
     * 与 verify() 不同：不销毁答案，允许管理员反复测试同一张图。
     */
    public static function verifyPreview(string $input): bool
    {
        $stored = $_SESSION[self::PREVIEW_KEY] ?? null;
        if ($stored === null || $stored === '') {
            return false;
        }
        $input = trim($input);
        if ($input === '') {
            return false;
        }
        return hash_equals(strtolower((string) $stored), strtolower($input));
    }

    /**
     * 校验用户输入。一次性：无论对错都会销毁答案，防止重放。
     */
    public static function verify(string $input): bool
    {
        $stored = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);
        if ($stored === null || $stored === '') {
            return false;
        }
        $input = trim($input);
        if ($input === '') {
            return false;
        }
        return hash_equals(strtolower((string) $stored), strtolower($input));
    }

    /* ---------------- 生成题目 ---------------- */

    /**
     * 生成数学题：单数字 加减乘除 单数字，结果整洁不混乱。
     * 用 ASCII 运算符（+ - x /），兼容 imagestring 内建字体。
     * @return array{0:string,1:string} [题目文本, 答案]
     */
    private static function makeMath(): array
    {
        $op = ['+', '-', 'x', '/'][random_int(0, 3)];
        if ($op === '+') {
            $a = random_int(1, 9);
            $b = random_int(1, 9);
            $answer = $a + $b;
        } elseif ($op === '-') {
            $a = random_int(2, 9);
            $b = random_int(1, $a); // 保证结果非负
            $answer = $a - $b;
        } elseif ($op === 'x') {
            $a = random_int(2, 9);
            $b = random_int(2, 9);
            $answer = $a * $b;
        } else {
            // 除法：保证整除，且 a/b 均为单数字
            $b = random_int(2, 9);
            $maxR = (int) floor(9 / $b);
            $r = random_int(1, max(1, $maxR));
            $a = $b * $r;
            $answer = $r;
        }
        // 不加空格：紧凑写法如 3-1=?，与常见验证码风格一致
        return ["$a$op$b=?", (string) $answer];
    }

    private static function makeAlnum(?int $lengthOverride = null): string
    {
        $len = self::clampLength($lengthOverride ?? (int) setting('captcha_length', '4'));
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // 去掉易混淆的 0/O/1/I
        $max = strlen($chars) - 1;
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }

    /* ---------------- 渲染 ---------------- */

    /**
     * 渲染验证码图片。
     * 采用「按字符实际宽度紧密累加」的排布方式：先逐个字符生成旋转后的图块，
     * 再把图块首尾相接贴到画布上，画布宽度由内容决定——因此整体紧凑，不会出现大片留白。
     *
     * @param string $text        要绘制的文本（ASCII）
     * @param int    $distortion  0-3
     */
    private static function render(string $text, int $distortion)
    {
        $scale = 2;      // 字符放大倍数：内建字体画完小图后放大，字更大更清晰
        $font  = 5;      // 内建最大字体，无需 TTF 文件，最小环境即可用
        $pad   = 1;      // 字符图块内的留白（越小越紧凑）
        $gap   = 2;      // 字符之间的间隙（裁边后保留少量间隙，避免粘连）
        $bgRGB = [246, 248, 250]; // #f6f8fa

        // 深色字符配色，保证在浅底上的辨识度
        $colors = [
            [9, 105, 218],   // 蓝
            [31, 136, 61],   // 绿
            [130, 80, 223],  // 紫
            [154, 103, 0],   // 棕
            [207, 34, 46],   // 红
        ];
        $maxAngle = [0, 6, 11, 18][$distortion]; // 旋转幅度随扭曲度增加，但保持端正可读

        $fw = imagefontwidth($font);
        $fh = imagefontheight($font);

        // 1) 逐字符生成旋转后的图块
        $tiles = [];
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch  = $text[$i];
            $rgb = $colors[random_int(0, count($colors) - 1)];

            // 内建字体画小字
            $small = imagecreatetruecolor($fw + $pad * 2, $fh + $pad * 2);
            $bgS = imagecolorallocate($small, ...$bgRGB);
            imagefilledrectangle($small, 0, 0, imagesx($small), imagesy($small), $bgS);
            $color = imagecolorallocate($small, ...$rgb);
            imagestring($small, $font, $pad, $pad, $ch, $color);

            // 放大（最近邻，字符边缘清晰不糊）
            $big = imagecreatetruecolor(imagesx($small) * $scale, imagesy($small) * $scale);
            $bgB = imagecolorallocate($big, ...$bgRGB);
            imagefilledrectangle($big, 0, 0, imagesx($big), imagesy($big), $bgB);
            imagecopyresized(
                $big, $small,
                0, 0, 0, 0,
                imagesx($big), imagesy($big),
                imagesx($small), imagesy($small)
            );
            imagedestroy($small);

            // 旋转
            $angle = $maxAngle > 0 ? random_int(-$maxAngle, $maxAngle) : 0;
            if ($angle !== 0) {
                $rotBg = imagecolorallocate($big, ...$bgRGB);
                $big = imagerotate($big, $angle, $rotBg);
            }

            // 裁掉四周纯背景色，只保留字符墨迹 —— 大幅压缩图块宽度，整体更紧凑
            $big = self::trimTile($big, $bgRGB);

            $tiles[] = $big;
        }

        // 2) 按图块实际宽度算出紧凑的画布尺寸
        $contentW = 0;
        foreach ($tiles as $t) {
            $contentW += imagesx($t);
        }
        $contentW += $gap * max(0, count($tiles) - 1);

        $paddingX = 10;
        $width  = max(90, $contentW + $paddingX * 2); // 最窄 90px，避免字符少时过于窄小
        $height = 48; // 固定高度，与前端 CSS 一致（1:1 显示，不缩放不模糊）

        // 3) 创建主画布
        $img = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($img, ...$bgRGB);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);
        $border = imagecolorallocate($img, 208, 215, 222);
        imagerectangle($img, 0, 0, $width - 1, $height - 1, $border);

        // 4) 首尾相接贴图（整体水平居中、垂直居中 + 轻微抖动）
        $x = (int) (($width - $contentW) / 2);
        foreach ($tiles as $t) {
            $tw = imagesx($t);
            $th = imagesy($t);
            $y  = (int) (($height - $th) / 2) + random_int(-2, 2);
            imagecopy($img, $t, $x, $y, 0, 0, $tw, $th);
            imagedestroy($t);
            $x += $tw + $gap;
        }

        // 5) 噪点 + 干扰线
        $palette = [];
        foreach ($colors as $rgb) {
            $palette[] = imagecolorallocate($img, ...$rgb);
        }
        self::addNoise($img, $distortion, $palette, $width, $height);

        if ($distortion >= 3) {
            $img = self::waveDistort($img, $bg);
        }

        return $img;
    }

    /**
     * 裁剪图块四周的纯背景色，只保留字符墨迹范围。
     * 旋转会让图块四周填满背景色，裁掉后字符才能首尾紧密相接。
     *
     * @param resource|\GdImage $im    图块
     * @param int[]             $bgRGB 背景色 [r,g,b]
     */
    private static function trimTile($im, array $bgRGB)
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($im, $x, $y);
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                // 与背景色差异超过阈值即视为墨迹（含旋转产生的抗锯齿边缘）
                if (abs($r - $bgRGB[0]) > 6 || abs($g - $bgRGB[1]) > 6 || abs($b - $bgRGB[2]) > 6) {
                    if ($x < $minX) { $minX = $x; }
                    if ($x > $maxX) { $maxX = $x; }
                    if ($y < $minY) { $minY = $y; }
                    if ($y > $maxY) { $maxY = $y; }
                }
            }
        }

        // 整块都是背景（理论上不会发生），原样返回
        if ($maxX < 0) {
            return $im;
        }

        $nw = $maxX - $minX + 1;
        $nh = $maxY - $minY + 1;
        if ($nw === $w && $nh === $h) {
            return $im;
        }

        $out = imagecreatetruecolor($nw, $nh);
        $bg = imagecolorallocate($out, ...$bgRGB);
        imagefilledrectangle($out, 0, 0, $nw, $nh, $bg);
        imagecopy($out, $im, 0, 0, $minX, $minY, $nw, $nh);
        imagedestroy($im);

        return $out;
    }

    /** 噪点 + 干扰线，数量随扭曲度递增。 */
    private static function addNoise($img, int $level, array $palette, int $w, int $h): void
    {
        $dotCounts  = [0, 30, 80, 160];
        $lineCounts = [0, 1, 3, 6];
        $dots  = $dotCounts[$level];
        $lines = $lineCounts[$level];
        $pMax  = count($palette) - 1;

        for ($i = 0; $i < $dots; $i++) {
            imagesetpixel(
                $img,
                random_int(2, $w - 3),
                random_int(2, $h - 3),
                $palette[random_int(0, $pMax)]
            );
        }
        for ($i = 0; $i < $lines; $i++) {
            imageline(
                $img,
                random_int(0, $w),
                random_int(0, $h),
                random_int(0, $w),
                random_int(0, $h),
                $palette[random_int(0, $pMax)]
            );
        }
    }

    /** 整体水平波形扭曲（仅最高档使用），让字符呈现波浪形变。 */
    private static function waveDistort($img, int $bg)
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        imagefilledrectangle($out, 0, 0, $w, $h, $bg);

        $amp = 2.6;             // 波幅（像素），保持可读
        $period = 14.0;         // 波长
        for ($y = 0; $y < $h; $y++) {
            $offset = (int) round(sin($y / $period * 2 * M_PI) * $amp);
            if ($offset >= 0) {
                imagecopy($out, $img, $offset, $y, 0, $y, $w - $offset, 1);
            } else {
                imagecopy($out, $img, 0, $y, -$offset, $y, $w + $offset, 1);
            }
        }
        imagedestroy($img);
        return $out;
    }

    /** GD 缺失时输出 1x1 透明 PNG，避免 <img> 出现破图。 */
    private static function outputPlaceholder(): void
    {
        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
        );
    }

    /* ---------------- 配置边界 ---------------- */

    private static function clampLength(int $v): int
    {
        return max(3, min(6, $v));
    }

    private static function clampDistortion(int $v): int
    {
        return max(0, min(3, $v));
    }
}
