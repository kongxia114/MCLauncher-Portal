<?php
declare(strict_types=1);

/**
 * 全局辅助函数。
 * 由 bootstrap.php 引入，全站可用。
 */

if (!function_exists('e')) {
    /** HTML 转义，防止 XSS。所有输出到页面的用户输入都应经过它。 */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('user_avatar_url')) {
    /** 用户头像地址：有上传头像用上传文件，否则使用本地生成的 GitHub 风格 identicon。 */
    function user_avatar_url(array $user): string
    {
        if (!empty($user['avatar'])) {
            return url((string) $user['avatar']);
        }
        return url('avatar.php?uid=' . (int) ($user['id'] ?? 0));
    }
}

if (!function_exists('role_label')) {
    /** 角色中文名称。 */
    function role_label(string $role): string
    {
        $labels = [
            'admin' => '管理员',
            'creator' => '创作者',
            'user' => '普通用户',
        ];
        return $labels[$role] ?? '普通用户';
    }
}

if (!function_exists('role_badge_class')) {
    function role_badge_class(string $role): string
    {
        $classes = [
            'admin' => 'badge-purple',
            'creator' => 'badge-amber',
            'user' => 'badge-muted',
        ];
        return $classes[$role] ?? 'badge-muted';
    }
}

if (!function_exists('creator_application_status_label')) {
    function creator_application_status_label(string $status): string
    {
        $labels = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '未通过'];
        return $labels[$status] ?? '未知';
    }
}

if (!function_exists('creator_application_status_badge')) {
    function creator_application_status_badge(string $status): string
    {
        $classes = ['pending' => 'badge-amber', 'approved' => 'badge-success', 'rejected' => 'badge-danger'];
        return $classes[$status] ?? 'badge-muted';
    }
}

if (!function_exists('creator_api_key_status_label')) {
    function creator_api_key_status_label(string $status): string
    {
        $labels = ['pending' => '待审核', 'active' => '已生效', 'rejected' => '已拒绝', 'revoked' => '已吊销'];
        return $labels[$status] ?? '未知';
    }
}

if (!function_exists('creator_api_key_status_badge')) {
    function creator_api_key_status_badge(string $status): string
    {
        $classes = [
            'pending' => 'badge-amber',
            'active' => 'badge-success',
            'rejected' => 'badge-danger',
            'revoked' => 'badge-muted',
        ];
        return $classes[$status] ?? 'badge-muted';
    }
}

if (!function_exists('config')) {
    /** 读取配置项，支持点号分隔，如 config('db.host')。 */
    function config(string $key, $default = null)
    {
        static $config = null;
        if ($config === null) {
            $file = __DIR__ . '/../config/config.php';
            if (!is_file($file)) {
                // 未安装：引导到安装向导
                header('Location: /install.php');
                exit;
            }
            $config = require $file;
        }
        $value = $config;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

if (!function_exists('base_path')) {
    /** 项目根目录的绝对路径。 */
    function base_path(string $path = ''): string
    {
        $root = rtrim(__DIR__ . '/../..', '/\\');
        return $path === '' ? $root : $root . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}

if (!function_exists('web_base_path')) {
    /**
     * 站点在 Web 根目录下的路径前缀。
     * 根目录部署返回 ''；子目录部署（如 /account）返回 '/account'。
     *
     * 依据「项目实际所在磁盘目录」与 DOCUMENT_ROOT 计算，
     * 因此对任意页面（含 admin/ 子目录下的页面）、任意访问方式
     * （含 /install.php/ 这类带 PATH_INFO 的地址）都成立。
     */
    function web_base_path(): string
    {
        $root = str_replace('\\', '/', dirname(__DIR__, 2)); // app/core -> 项目根目录
        $docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
        if ($docRoot !== '' && strpos($root . '/', $docRoot . '/') === 0) {
            return rtrim(substr($root, strlen($docRoot)), '/');
        }
        // 兜底：取当前脚本所在目录
        $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
        return ($dir === '.' || $dir === '/') ? '' : $dir;
    }
}

if (!function_exists('base_url')) {
    /**
     * 站点基础 URL（协议 + 域名 + 子目录，不含结尾斜杠）。
     *
     * 始终以「当前请求」的协议与域名为准：这样即使 config 里 app.url
     * 填错（例如误填成 .../install.php）、或站点换域名/换目录，
     * 静态资源与站内链接也不会 404，更不会出现 https 页面加载 http 资源。
     * 只有没有 HTTP 上下文（如 CLI 脚本）时才回退到 config('app.url')。
     */
    function base_url(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host !== '') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? '') == 443)
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            return ($https ? 'https' : 'http') . '://' . $host . web_base_path();
        }
        if (!is_file(base_path('app/config/config.php'))) {
            return '';
        }
        return rtrim((string) config('app.url', ''), '/');
    }
}

if (!function_exists('url')) {
    /** 生成站内 URL（带站点前缀）。 */
    function url(string $path = ''): string
    {
        return base_url() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /**
     * 生成静态资源 URL，并附加文件修改时间作为版本号。
     * 修改 CSS/JS 后浏览器会请求新的 URL，避免继续使用缓存的旧样式。
     */
    function asset(string $path): string
    {
        $cleanPath = ltrim($path, '/');
        $url = base_url() . '/assets/' . $cleanPath;
        $file = base_path('assets/' . $cleanPath);
        if (is_file($file)) {
            $mtime = @filemtime($file);
            if ($mtime !== false) {
                $url .= '?v=' . $mtime;
            }
        }
        return $url;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('back')) {
    /** 跳回来源页，没有来源则回首页。 */
    function back(): void
    {
        redirect($_SERVER['HTTP_REFERER'] ?? url(''));
    }
}

if (!function_exists('flash')) {
    /**
     * 一次性闪存消息。
     * 传两个参数 = 写入；传一个参数 = 读取并清除。
     */
    function flash(string $key, $value = null)
    {
        if ($value === null) {
            $val = $_SESSION['_flash'][$key] ?? null;
            unset($_SESSION['_flash'][$key]);
            return $val;
        }
        $_SESSION['_flash'][$key] = $value;
    }
}

if (!function_exists('old')) {
    /** 读取表单回填数据（校验失败后保留上次输入）。 */
    function old(string $key, $default = '')
    {
        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('with_input')) {
    /** 把当前 POST 输入存入 session，供跳转后 old() 回填。 */
    function with_input(): void
    {
        $data = $_POST;
        // 不把密码、验证码、CSRF token 等敏感字段写进 Session。
        foreach (array_keys($data) as $key) {
            if (preg_match('/pass(word|wd)?|token|captcha|secret/i', (string) $key)) {
                unset($data[$key]);
            }
        }
        $_SESSION['_old'] = $data;
    }
}

if (!function_exists('csrf_field')) {
    /** 输出隐藏的 CSRF token 输入框，用于表单。 */
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(\App\Core\Csrf::token()) . '">';
    }
}

if (!function_exists('setting')) {
    /**
     * 读取站点运行时设置（存于 settings 表，后台可改）。
     * 例如 setting('register_mode', 'open') 取注册模式。
     * 数据库不可用时返回默认值，不影响页面渲染。
     */
    function setting(string $key, $default = null)
    {
        try {
            return \App\Core\Settings::get($key, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }
}

if (!function_exists('set_setting')) {
    /** 写入站点运行时设置。 */
    function set_setting(string $key, string $value): bool
    {
        try {
            return \App\Core\Settings::set($key, $value);
        } catch (\Throwable $e) {
            logger('error', '写入设置失败', ['key' => $key, 'error' => $e->getMessage()]);
            return false;
        }
    }
}

if (!function_exists('logger')) {
    /** 写入日志到 storage/logs/app-YYYY-MM-DD.log。 */
    function logger(string $level, string $message, array $context = []): void
    {
        try {
            $dir = base_path('storage/logs');
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $line = sprintf(
                "[%s] %s: %s %s\n",
                date('Y-m-d H:i:s'),
                strtoupper($level),
                $message,
                $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : ''
            );
            @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // 日志失败不影响主流程
        }
    }
}
