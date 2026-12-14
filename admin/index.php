<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Models\User;

Auth::requireAdmin();

$totalUsers = User::count();
$pageTitle = '管理后台';
require __DIR__ . '/../partials/header.php';
?>

<h1 class="page-title">管理后台</h1>

<div class="stats-grid">
    <div class="card stat-card">
        <div class="stat-value"><?= (int) $totalUsers ?></div>
        <div class="stat-label">注册用户总数</div>
    </div>
    <div class="card stat-card">
        <div class="stat-value"><?= e(config('app.name', '')) ?></div>
        <div class="stat-label">当前站点</div>
    </div>
</div>

<div class="admin-actions" style="margin-top:32px;">
    <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-primary">用户管理</a>
    <a href="<?= e(url('admin/programs.php')) ?>" class="btn btn-primary">程序管理</a>
    <a href="<?= e(url('admin/downloads.php')) ?>" class="btn btn-primary">下载仓库</a>
    <a href="<?= e(url('admin/settings.php')) ?>" class="btn btn-ghost">站点设置</a>
    <a href="<?= e(url('')) ?>" class="btn btn-ghost">返回前台</a>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
