<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Models\CreatorApiKey;
use App\Models\CreatorApplication;
use App\Models\DownloadRepository;
use App\Models\InviteCode;
use App\Models\Program;
use App\Models\User;

Auth::requireAdmin();

$totalUsers = User::count();
$totalCreators = User::countByRole('creator');
$totalMembers = User::countByRole('user');
$totalWorks = Program::countAll();
$totalRepositories = DownloadRepository::count();
$pendingApplications = CreatorApplication::countPending();
$pendingRecoveries = User::countPendingRecoveries();
$pendingCreatorKeys = CreatorApiKey::countPending();
$activeCreatorKeys = CreatorApiKey::countActive();
$unusedInvites = InviteCode::countUnused();
$registerMode = (string) setting('register_mode', 'open');
$registerLabels = ['open' => '开放注册', 'invite' => '邀请制', 'closed' => '关闭注册'];
$registerLabel = $registerLabels[$registerMode] ?? '开放注册';
$apiKeyOn = trim((string) setting('api_key', '')) !== '';
$syncKeyOn = trim((string) setting('sync_api_key', '')) !== '';

$adminActive = 'index';
$pageTitle = '管理后台';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">管理后台</h1>
    <a href="<?= e(url('')) ?>" class="btn btn-ghost btn-sm">返回前台</a>
</div>

<div class="stats-grid" style="margin-top:12px;">
    <div class="card stat-card">
        <div class="stat-value"><?= $totalUsers ?></div>
        <div class="stat-label">注册用户总数</div>
    </div>
    <div class="card stat-card">
        <div class="stat-value"><?= $totalCreators ?></div>
        <div class="stat-label">创作者</div>
    </div>
    <div class="card stat-card">
        <div class="stat-value"><?= $totalWorks ?></div>
        <div class="stat-label">作品总数</div>
    </div>
    <div class="card stat-card">
        <div class="stat-value"><?= $pendingApplications ?></div>
        <div class="stat-label">待审核创作者申请</div>
    </div>
</div>

<div class="dashboard-grid" style="margin-top:24px;">
    <div class="card">
        <h2 class="card-title" style="margin-top:0;">基本功能</h2>
        <p class="text-muted" style="margin:0 0 6px;">账号注册：<strong><?= e($registerLabel) ?></strong></p>
        <p class="text-muted" style="margin:0 0 16px;">未使用邀请码：<strong><?= $unusedInvites ?></strong> 个</p>
        <div class="admin-actions">
            <a href="<?= e(url('admin/basic.php')) ?>" class="btn btn-ghost btn-sm">进入基本功能</a>
        </div>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-top:0;">内容管理</h2>
        <p class="text-muted" style="margin:0 0 6px;">作品总数：<strong><?= $totalWorks ?></strong> 个</p>
        <p class="text-muted" style="margin:0 0 16px;">下载仓库：<strong><?= $totalRepositories ?></strong> 个</p>
        <div class="admin-actions">
            <a href="<?= e(url('admin/programs.php')) ?>" class="btn btn-ghost btn-sm">程序 / 作品</a>
            <a href="<?= e(url('admin/downloads.php')) ?>" class="btn btn-ghost btn-sm">下载仓库</a>
        </div>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-top:0;">用户数据</h2>
        <p class="text-muted" style="margin:0 0 6px;">注册用户：<?= $totalMembers ?> 人 · 创作者：<?= $totalCreators ?> 人</p>
        <p class="text-muted" style="margin:0 0 6px;">待审核创作者申请：<strong><?= $pendingApplications ?></strong> 条</p>
        <p class="text-muted" style="margin:0 0 16px;">待审核账号恢复申请：<strong><?= $pendingRecoveries ?></strong> 条</p>
        <div class="admin-actions">
            <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-ghost btn-sm">用户列表</a>
            <a href="<?= e(url('admin/creator_applications.php')) ?>" class="btn btn-ghost btn-sm">创作者申请</a>
            <a href="<?= e(url('admin/users.php?filter=recovery')) ?>" class="btn btn-ghost btn-sm">恢复申请</a>
        </div>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-top:0;">安全设置</h2>
        <p class="text-muted" style="margin:0 0 6px;">JSON API Key：<strong><?= $apiKeyOn ? '已启用' : '未启用' ?></strong> · 同步密钥：<strong><?= $syncKeyOn ? '已配置' : '未配置' ?></strong></p>
        <p class="text-muted" style="margin:0 0 16px;">创作者 API Key：待审核 <?= $pendingCreatorKeys ?> · 已生效 <?= $activeCreatorKeys ?></p>
        <div class="admin-actions">
            <a href="<?= e(url('admin/security.php')) ?>" class="btn btn-ghost btn-sm">验证码与接口密钥</a>
            <a href="<?= e(url('admin/creator_api_keys.php')) ?>" class="btn btn-ghost btn-sm">创作者 API Key</a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
