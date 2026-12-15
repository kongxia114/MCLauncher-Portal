<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;
use PDO;

/**
 * 认证与授权：注册 / 登录 / 登出 / 当前用户 / 权限校验 / 登录限速。
 */
class Auth
{
    /** 最近一次登录失败原因（仅用于在密码正确时展示封禁信息，避免账号枚举）。 */
    private static $failureReason = null;

    public static function failureReason(): ?string
    {
        return self::$failureReason !== null ? (string) self::$failureReason : null;
    }

    /** 尝试登录（含暴力破解防护）。成功写入 session 并返回 true。 */
    public static function attempt(string $username, string $password): bool
    {
        self::$failureReason = null;
        $ip = self::clientIp();
        if (self::isLocked($username, $ip)) {
            self::$failureReason = '登录尝试次数过多，请稍后再试。';
            return false;
        }
        User::ensureSchema();
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            self::recordFailedAttempt($username, $ip);
            self::$failureReason = '用户名或密码错误，多次失败将被临时锁定。';
            return false;
        }
        if ((int) $user['status'] !== 1) {
            // 临时封禁到期后自动解除，允许重新登录。
            $banUntil = !empty($user['ban_until']) ? strtotime((string) $user['ban_until']) : false;
            if ($banUntil !== false && $banUntil <= time()) {
                User::unban((int) $user['id']);
                $user['status'] = 1;
                $user['ban_until'] = null;
                $user['ban_reason'] = null;
            } else {
                // 只有密码校验通过后才展示封禁原因，避免向陌生人泄露账号状态。
                self::$failureReason = self::banFailureMessage($user);
                return false;
            }
        }
        self::clearAttempts($username, $ip);
        self::login($user);
        return true;
    }

    /** 写入登录态。 */
    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['account_readonly'] = !empty($user['cancelled_at']) ? 1 : 0;
    }

    /** 根据用户状态生成封禁登录提示。 */
    private static function banFailureMessage(array $user): string
    {
        $reason = trim((string) ($user['ban_reason'] ?? ''));
        $banUntil = !empty($user['ban_until']) ? strtotime((string) $user['ban_until']) : false;
        $message = '账号已被封禁';
        if ($banUntil !== false) {
            $message .= '，解封时间：' . date('Y-m-d H:i', $banUntil);
        }
        if ($reason !== '') {
            $message .= '。原因：' . $reason;
        }
        $message .= '。如有疑问请联系管理员。';
        return $message;
    }

    /** 注册普通用户，返回新用户 ID。 */
    public static function register(array $data): int
    {
        $pdo = Database::connection();
        $password = password_hash(
            $data['password'],
            PASSWORD_BCRYPT,
            ['cost' => (int) config('security.password_cost', 12)]
        );
        $nickname = $data['nickname'] ?? $data['username'];
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, email, password, nickname, role, status, created_at)
             VALUES (?, ?, ?, ?, "user", 1, NOW())'
        );
        $stmt->execute([$data['username'], $data['email'], $password, $nickname]);
        return (int) $pdo->lastInsertId();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function check(): bool
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        User::ensureSchema();
        // 每次校验账号状态，后台封禁后已登录会话也会立即失效。
        $stmt = Database::connection()->prepare('SELECT status, role, cancelled_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['status'] !== 1) {
            self::logout();
            return false;
        }
        $_SESSION['user_role'] = $row['role'];
        $_SESSION['account_readonly'] = !empty($row['cancelled_at']) ? 1 : 0;
        return true;
    }

    public static function id(): ?int
    {
        return self::check() ? (int) $_SESSION['user_id'] : null;
    }

    /** 当前登录用户完整信息（缓存于当前请求）。 */
    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }
        static $cached = null;
        if ($cached !== null && (int) $cached['id'] === self::id()) {
            return $cached;
        }
        $pdo = Database::connection();
        User::ensureSchema();
        $stmt = $pdo->prepare(
            'SELECT id, username, email, nickname, bio, avatar, role, status,
                    ban_until, ban_reason, cancelled_at,
                    recovery_requested_at, recovery_reason, recovery_reviewed_at,
                    recovery_reviewed_by, recovery_admin_note, created_at
             FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([self::id()]);
        $cached = $stmt->fetch() ?: null;
        return $cached;
    }

    public static function isAdmin(): bool
    {
        return self::check()
            && empty($_SESSION['account_readonly'])
            && ($_SESSION['user_role'] ?? '') === 'admin';
    }

    public static function isCreator(): bool
    {
        return self::check()
            && empty($_SESSION['account_readonly'])
            && ($_SESSION['user_role'] ?? '') === 'creator';
    }

    /** 账号已注销：仍然可以登录查看，但整站只读。 */
    public static function isReadOnly(): bool
    {
        return self::check() && !empty($_SESSION['account_readonly']);
    }

    /** 未登录则跳转登录页。 */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            flash('error', '请先登录');
            redirect(url('login.php'));
        }
    }

    /** 只读账号（已注销）不能执行写操作。 */
    public static function requireWritable(): void
    {
        self::requireLogin();
        if (self::isReadOnly()) {
            flash('info', '账号已注销，当前为只读模式，无法修改内容。');
            redirect(url('account.php'));
        }
    }

    /** 非管理员则跳转。 */
    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (self::isReadOnly()) {
            flash('info', '账号已注销，当前为只读模式，无法访问管理后台。');
            redirect(url('account.php'));
        }
        if (!self::isAdmin()) {
            flash('error', '权限不足');
            redirect(url(''));
        }
    }

    /** 仅管理员或创作者可进入（作品、版本、下载项管理）。 */
    public static function requireCreator(): void
    {
        self::requireLogin();
        if (self::isReadOnly()) {
            flash('info', '账号已注销，当前为只读模式，无法访问创作和作品管理。');
            redirect(url('account.php'));
        }
        if (!self::isAdmin() && !self::isCreator()) {
            flash('error', '权限不足，请先申请成为创作者');
            redirect(url('creator.php'));
        }
    }

    /* ---------------- 登录限速（防暴力破解） ---------------- */

    public static function isLocked(string $username, string $ip): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT attempts, locked_until FROM login_attempts
             WHERE username = ? AND ip = ? LIMIT 1'
        );
        $stmt->execute([$username, $ip]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        if (!empty($row['locked_until']) && strtotime($row['locked_until']) > time()) {
            return true;
        }
        return false;
    }

    public static function recordFailedAttempt(string $username, string $ip): void
    {
        $max = (int) config('security.login_max_attempts', 5);
        $lockout = (int) config('security.login_lockout_seconds', 900);
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id, attempts FROM login_attempts WHERE username = ? AND ip = ? LIMIT 1');
        $stmt->execute([$username, $ip]);
        $row = $stmt->fetch();
        if ($row) {
            $attempts = (int) $row['attempts'] + 1;
            $lockedUntil = $attempts >= $max ? date('Y-m-d H:i:s', time() + $lockout) : null;
            $pdo->prepare('UPDATE login_attempts SET attempts = ?, locked_until = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$attempts, $lockedUntil, $row['id']]);
        } else {
            $attempts = 1;
            $lockedUntil = $attempts >= $max ? date('Y-m-d H:i:s', time() + $lockout) : null;
            $pdo->prepare(
                'INSERT INTO login_attempts (username, ip, attempts, locked_until, updated_at)
                 VALUES (?, ?, ?, ?, NOW())'
            )->execute([$username, $ip, $attempts, $lockedUntil]);
        }
    }

    public static function clearAttempts(string $username, string $ip): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM login_attempts WHERE username = ? AND ip = ?')->execute([$username, $ip]);
    }

    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        // 只有请求来自 config('security.trusted_proxies') 列出的可信代理时，
        // 才读取 X-Forwarded-For，并从右往左取第一个非可信代理地址。
        // 默认列表为空，因此默认只使用 REMOTE_ADDR，不能伪造。
        $trusted = config('security.trusted_proxies', []);
        if (is_string($trusted)) {
            $trusted = array_map('trim', explode(',', $trusted));
        }
        if (!is_array($trusted) || !$trusted || !self::ipInList($remote, $trusted)) {
            return $remote;
        }

        $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff === '') {
            return $remote;
        }
        $ips = array_map('trim', explode(',', $xff));
        for ($i = count($ips) - 1; $i >= 0; $i--) {
            $ip = $ips[$i];
            if (filter_var($ip, FILTER_VALIDATE_IP) && !self::ipInList($ip, $trusted)) {
                return $ip;
            }
        }
        return $remote;
    }

    /** IP 是否命中列表（支持单个 IP 和 IPv4/IPv6 CIDR）。 */
    private static function ipInList(string $ip, array $list): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        $bin = inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($list as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            if (strpos($entry, '/') === false) {
                if (filter_var($entry, FILTER_VALIDATE_IP) && $entry === $ip) {
                    return true;
                }
                continue;
            }
            [$subnet, $bits] = explode('/', $entry, 2);
            if (!filter_var($subnet, FILTER_VALIDATE_IP) || !preg_match('/^\d+$/', $bits)) {
                continue;
            }
            $subnetBin = inet_pton($subnet);
            $bits = (int) $bits;
            $maxBits = strlen($bin) * 8;
            if ($subnetBin === false || strlen($subnetBin) !== strlen($bin)
                || $bits < 0 || $bits > $maxBits) {
                continue;
            }
            $fullBytes = intdiv($bits, 8);
            if ($fullBytes > 0 && substr($bin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                continue;
            }
            $remain = $bits % 8;
            if ($remain > 0) {
                $mask = (0xFF << (8 - $remain)) & 0xFF;
                if ((ord($bin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                    continue;
                }
            }
            return true;
        }
        return false;
    }

    /* ---------------- 注册频率限制（防同 IP 批量注册） ---------------- */

    /**
     * 限流用的客户端 IP。
     * 只取 REMOTE_ADDR（TCP 对端地址），不信任可伪造的 X-Forwarded-For，
     * 否则攻击者每次换一个 XFF 头就能绕过注册限制。
     */
    private static function limitIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * 当前 IP 是否已达注册上限。
     * 窗口与上限由 config('security.register_max_per_ip' / 'register_window_minutes') 控制，
     * 把上限设为 0 或负数即可关闭该限制。
     */
    public static function registrationRateLimited(): bool
    {
        $max = (int) config('security.register_max_per_ip', 3);
        if ($max <= 0) {
            return false;
        }
        $window = max(1, (int) config('security.register_window_minutes', 60)) * 60;
        try {
            self::ensureRegisterLogTable();
            $stmt = Database::connection()->prepare(
                'SELECT COUNT(*) FROM register_log WHERE ip = ? AND created_at > ?'
            );
            $stmt->execute([self::limitIp(), date('Y-m-d H:i:s', time() - $window)]);
            return (int) $stmt->fetchColumn() >= $max;
        } catch (\Throwable $e) {
            // 限流组件异常时不影响正常注册，仅记录日志
            logger('error', '注册频率检查失败', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /** 注册成功后记录一次 IP，供后续频率判断。 */
    public static function recordRegistration(string $username): void
    {
        try {
            self::ensureRegisterLogTable();
            $stmt = Database::connection()->prepare(
                'INSERT INTO register_log (ip, username, created_at) VALUES (?, ?, NOW())'
            );
            $stmt->execute([self::limitIp(), $username]);
        } catch (\Throwable $e) {
            logger('error', '记录注册 IP 失败', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 懒建表：已部署的站点在覆盖代码后无需手动执行 SQL，
     * 首次走到注册流程时自动创建 register_log（IF NOT EXISTS，幂等）。
     */
    private static function ensureRegisterLogTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS `register_log` (
                `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `ip`         VARCHAR(45)  NOT NULL,
                `username`   VARCHAR(50)  NOT NULL DEFAULT '',
                `created_at` DATETIME     NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_register_ip_time` (`ip`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }
}
