<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Csrf;

if (Auth::check()) {
    if (Auth::isReadOnly()) {
        redirect(url('account.php'));
    }
    if (Auth::isAdmin()) {
        redirect(url('admin.php'));
    }
    if (Auth::isCreator()) {
        redirect(url('creator.php'));
    }
    redirect(url(''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        flash('error', '请填写用户名和密码');
    } elseif (Captcha::enabled('login') && !Captcha::verify((string) ($_POST['captcha'] ?? ''))) {
        flash('error', '验证码错误，请重新输入');
    } elseif (Auth::attempt($username, $password)) {
        flash('success', '登录成功，欢迎回来！');
        if (Auth::isReadOnly()) {
            flash('info', '账号已注销，当前为只读模式。');
            redirect(url('account.php'));
        }
        // 管理员进入管理后台，创作者进入创作中心，普通用户回首页
        if (Auth::isAdmin()) {
            redirect(url('admin.php'));
        }
        if (Auth::isCreator()) {
            redirect(url('creator.php'));
        }
        redirect(url(''));
    } else {
        flash('error', Auth::failureReason() ?: '用户名或密码错误，多次失败将被临时锁定。');
    }
    with_input();
    redirect(url('login.php'));
}

$pageTitle = '登录';
require __DIR__ . '/partials/header.php';
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <h1 class="auth-title">登录</h1>
        <form method="post" action="login.php" class="form">
            <?= csrf_field() ?>
            <div class="form-row">
                <label class="form-label">用户名 / 邮箱</label>
                <input class="input" type="text" name="username" value="<?= e(old('username')) ?>" required autofocus>
            </div>
            <div class="form-row">
                <label class="form-label">密码</label>
                <input class="input" type="password" name="password" required>
            </div>
            <?php if (Captcha::enabled('login')): ?>
                <div class="form-row">
                    <label class="form-label">验证码</label>
                    <div class="captcha-row">
                        <img class="captcha-img" src="<?= e(url('captcha.php')) ?>" alt="验证码" title="点击刷新" data-captcha>
                        <input class="input captcha-input" type="text" name="captcha" autocomplete="off" required placeholder="图中内容">
                    </div>
                    <span class="help-text">看不清？点击图片可换一张。</span>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-block">登录</button>
        </form>
        <p class="auth-foot">还没有账号？<a href="<?= e(url('register.php')) ?>">立即注册</a></p>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
