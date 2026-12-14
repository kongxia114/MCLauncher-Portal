<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Csrf;
use App\Core\Validator;
use App\Models\InviteCode;
use App\Models\User;

if (Auth::check()) {
    redirect(url(''));
}

// 注册模式：open=开放 / invite=邀请制 / closed=关闭（后台「站点设置」可改）
$regMode = setting('register_mode', 'open');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();

    if ($regMode === 'closed') {
        flash('error', '本站已关闭注册');
        redirect(url('login.php'));
    }

    // 验证码（若后台启用）
    if (Captcha::enabled('register') && !Captcha::verify((string) ($_POST['captcha'] ?? ''))) {
        flash('error', '验证码错误，请重新输入');
        with_input();
        redirect(url('register.php'));
    }

    // 邀请制：先校验邀请码是否有效且未被使用
    $invite = null;
    if ($regMode === 'invite') {
        $invite = InviteCode::findUnused((string) ($_POST['invite_code'] ?? ''));
        if ($invite === null) {
            flash('error', '邀请码无效或已被使用');
            with_input();
            redirect(url('register.php'));
        }
    } elseif (Auth::registrationRateLimited()) {
        // 开放注册时才做同 IP 频率限制（邀请制本身已限次）
        flash('error', '同一 IP 注册过于频繁，请稍后再试。');
        with_input();
        redirect(url('register.php'));
    }

    $v = new Validator($_POST);
    $v->required('username', '用户名')->min('username', 3, '用户名')->max('username', 20, '用户名')
      ->unique('username', 'users', 'username', '用户名');
    $v->required('email', '邮箱')->email('email', '邮箱')
      ->unique('email', 'users', 'email', '邮箱');
    $v->required('password', '密码')->min('password', 6, '密码');
    $v->required('password_confirm', '确认密码')
      ->match('password_confirm', 'password', '确认密码', '密码');

    if ($v->fails()) {
        foreach ($v->errors() as $field => $errs) {
            foreach ($errs as $err) {
                flash('error', $err);
            }
        }
        with_input();
        redirect(url('register.php'));
    }

    $userId = Auth::register([
        'username' => trim($_POST['username']),
        'email'    => trim($_POST['email']),
        'password' => (string) $_POST['password'],
    ]);

    // 邀请制：核销邀请码（原子更新，防止并发重复使用）
    if ($invite !== null && !InviteCode::consume((int) $invite['id'], $userId)) {
        User::delete($userId); // 极端并发下码被抢用，回滚刚创建的账号
        flash('error', '邀请码已被使用，请换一个');
        with_input();
        redirect(url('register.php'));
    }

    // 记录本次注册的 IP，供频率限制统计
    Auth::recordRegistration(trim($_POST['username']));

    // 注册成功后自动登录
    $user = User::find($userId);
    if ($user) {
        Auth::login($user);
    }
    flash('success', '注册成功，欢迎加入！');
    redirect(url(''));
}

$pageTitle = '注册';
require __DIR__ . '/partials/header.php';
?>

<?php if ($regMode === 'closed'): ?>
    <div class="auth-wrap">
        <div class="card auth-card">
            <h1 class="auth-title">暂未开放注册</h1>
            <p class="text-muted" style="text-align:center;margin-bottom:20px;">
                本站目前不开放新账号注册，请稍后再来。
            </p>
            <a class="btn btn-ghost btn-block" href="<?= e(url('login.php')) ?>">去登录</a>
        </div>
    </div>
<?php else: ?>
    <div class="auth-wrap">
        <div class="card auth-card">
            <h1 class="auth-title">创建账号</h1>
            <form method="post" action="register.php" class="form">
                <?= csrf_field() ?>

                <?php if ($regMode === 'invite'): ?>
                    <div class="form-row">
                        <label class="form-label">邀请码</label>
                        <input class="input" type="text" name="invite_code" value="<?= e(old('invite_code')) ?>"
                               placeholder="请输入管理员提供的邀请码" autocomplete="off" required>
                        <span class="help-text">本站为邀请制，必须填写有效邀请码才能注册。</span>
                    </div>
                <?php endif; ?>

                <div class="form-row">
                    <label class="form-label">用户名（3-20 字符）</label>
                    <input class="input" type="text" name="username" value="<?= e(old('username')) ?>" required>
                </div>
                <div class="form-row">
                    <label class="form-label">邮箱</label>
                    <input class="input" type="email" name="email" value="<?= e(old('email')) ?>" required>
                </div>
                <div class="form-grid">
                    <div class="form-row">
                        <label class="form-label">密码（至少 6 位）</label>
                        <input class="input" type="password" name="password" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">确认密码</label>
                        <input class="input" type="password" name="password_confirm" required>
                    </div>
                </div>
                <?php if (Captcha::enabled('register')): ?>
                    <div class="form-row">
                        <label class="form-label">验证码</label>
                        <div class="captcha-row">
                            <img class="captcha-img" src="<?= e(url('captcha.php')) ?>" alt="验证码" title="点击刷新" data-captcha>
                            <input class="input captcha-input" type="text" name="captcha" autocomplete="off" required placeholder="图中内容">
                        </div>
                        <span class="help-text">看不清？点击图片可换一张。</span>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-block">注册</button>
            </form>
            <p class="auth-foot">已有账号？<a href="<?= e(url('login.php')) ?>">去登录</a></p>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
