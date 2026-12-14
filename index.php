<?php
require __DIR__ . '/app/core/bootstrap.php';
$pageTitle = '首页';
require __DIR__ . '/partials/header.php';
?>

<section class="hero">
    <h1 class="hero-title"><?= e(config('app.name', '网站')) ?></h1>
    <p class="hero-sub">浏览已发布的程序，查看版本记录，并按平台选择下载。</p>
    <div class="hero-actions">
        <a href="<?= e(url('downloads.php')) ?>" class="btn btn-primary">浏览程序下载</a>
        <?php if (\App\Core\Auth::check()): ?>
            <a href="<?= e(url('profile.php')) ?>" class="btn btn-ghost">进入个人中心</a>
        <?php else: ?>
            <?php if (setting('register_mode', 'open') !== 'closed'): ?>
                <a href="<?= e(url('register.php')) ?>" class="btn btn-ghost">注册账号</a>
            <?php endif; ?>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-ghost">登录</a>
        <?php endif; ?>
    </div>
</section>

<section class="download-steps">
    <div class="card download-step">
        <span class="step-number">1</span>
        <h3>选择程序</h3>
        <p>打开程序下载列表，查看程序介绍和发布者。</p>
    </div>
    <div class="card download-step">
        <span class="step-number">2</span>
        <h3>查看版本</h3>
        <p>进入程序详情，查看每个版本的更新内容与发布日期。</p>
    </div>
    <div class="card download-step">
        <span class="step-number">3</span>
        <h3>按平台下载</h3>
        <p>版本页会固定展示 Windows x64、Windows ARM64、Linux x64、Linux ARM64；没有提供的平台按钮会置灰。</p>
    </div>
</section>

<?php require __DIR__ . '/partials/footer.php'; ?>
