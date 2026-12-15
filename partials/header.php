<?php
/** 公共头部：在每个页面 require 前设置 $pageTitle。 */
if (!isset($pageTitle)) {
    $pageTitle = config('app.name', '网站');
}
$currentUser = \App\Core\Auth::user();
$displayName = $currentUser['nickname'] ?? $currentUser['username'] ?? '';
$selfUrl     = $currentUser ? url('user.php?uid=' . (int) $currentUser['id']) : url('');
$isReadOnly  = $currentUser ? \App\Core\Auth::isReadOnly() : false;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e(config('app.name', '网站')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>

<header class="site-header">
    <div class="container header-inner">
        <a href="<?= e(url('')) ?>" class="brand">
            <span class="brand-mark" aria-hidden="true"></span>
            <span class="brand-name"><?= e(config('app.name', '网站')) ?></span>
        </a>

        <nav class="header-nav">
            <a href="<?= e(url('')) ?>" class="header-link">首页</a>
            <a href="<?= e(url('downloads.php')) ?>" class="header-link">程序下载</a>
            <?php if ($currentUser): ?>
                <a href="<?= e($selfUrl) ?>" class="header-link">我的主页</a>
                <?php if (\App\Core\Auth::isAdmin()): ?>
                    <a href="<?= e(url('admin.php')) ?>" class="header-link">管理后台</a>
                <?php elseif (\App\Core\Auth::isCreator()): ?>
                    <a href="<?= e(url('creator.php')) ?>" class="header-link">创作中心</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <div class="header-actions">
            <?php if ($currentUser): ?>
                <details class="user-menu">
                    <summary class="user-menu-trigger">
                        <img class="avatar avatar-sm" src="<?= e(user_avatar_url($currentUser)) ?>" alt="<?= e($displayName) ?>">
                        <span class="user-menu-name"><?= e($displayName) ?></span>
                        <?php if ($isReadOnly): ?>
                            <span class="badge badge-muted" style="font-size:10px;padding:1px 6px;">只读</span>
                        <?php endif; ?>
                        <span class="caret" aria-hidden="true"></span>
                    </summary>
                    <div class="user-dropdown">
                        <div class="dropdown-head">
                            <strong><?= e($displayName) ?></strong>
                            <span class="text-muted">@<?= e($currentUser['username']) ?></span>
                        </div>
                        <a href="<?= e($selfUrl) ?>">我的主页</a>
                        <a href="<?= e(url('profile.php')) ?>">账号设置</a>
                        <a href="<?= e(url('account.php')) ?>"><?= $isReadOnly ? '恢复申请' : '账号注销' ?></a>
                        <?php if ($isReadOnly): ?>
                            <div class="dropdown-note">当前为只读模式</div>
                        <?php elseif (\App\Core\Auth::isAdmin()): ?>
                            <a href="<?= e(url('admin.php')) ?>">管理后台</a>
                        <?php elseif (\App\Core\Auth::isCreator()): ?>
                            <a href="<?= e(url('creator.php')) ?>">创作中心</a>
                            <a href="<?= e(url('creator_api_key.php')) ?>">API Key</a>
                        <?php else: ?>
                            <a href="<?= e(url('creator.php')) ?>">申请成为创作者</a>
                        <?php endif; ?>
                        <div class="dropdown-divider"></div>
                        <a href="<?= e(url('logout.php')) ?>">退出登录</a>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>" class="btn btn-ghost btn-sm">登录</a>
                <?php if (setting('register_mode', 'open') !== 'closed'): ?>
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-sm">注册</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="container<?= isset($adminActive) ? ' has-sidebar' : '' ?>">
    <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success"><?= e($msg) ?></div>
    <?php endif; ?>
    <?php if ($msg = flash('error')): ?>
        <div class="alert alert-error"><?= e($msg) ?></div>
    <?php endif; ?>
    <?php if ($msg = flash('info')): ?>
        <div class="alert alert-info"><?= e($msg) ?></div>
    <?php endif; ?>
