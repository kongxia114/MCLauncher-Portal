<?php
/**
 * 公开个人主页：user.php?uid=1
 * 展示头像、昵称、用户名、角色、注册时间等账号信息。
 * 邮箱等敏感字段仅本人或管理员可见。
 */
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Models\User;

$uid = (int) ($_GET['uid'] ?? 0);
$user = $uid > 0 ? User::find($uid) : null;

$isSelf  = Auth::check() && Auth::id() === $uid;
$isAdmin = Auth::isAdmin();

// 被禁用的账号不对外公开（本人与管理员仍可查看）
if ($user && (int) $user['status'] !== 1 && !$isSelf && !$isAdmin) {
    $user = null;
}

if (!$user) {
    // 不发送 404 状态码：部分主机会把 404 响应替换成站点自己的错误页，导致本页看不到
    $pageTitle = '用户不存在';
} else {
    $pageTitle = $user['nickname'] ?: $user['username'];
}

require __DIR__ . '/partials/header.php';
?>

<?php if (!$user): ?>
    <div class="card empty-state">
        <h1 class="empty-title">用户不存在</h1>
        <p class="text-muted">该账号可能已被删除，或未公开显示。</p>
        <a href="<?= e(url('')) ?>" class="btn btn-primary">返回首页</a>
    </div>
<?php else: ?>
    <div class="card profile-hero">
        <div class="profile-hero-avatar">
            <?php if (!empty($user['avatar'])): ?>
                <img class="avatar avatar-lg" src="<?= e(url($user['avatar'])) ?>" alt="<?= e($user['nickname'] ?: $user['username']) ?>">
            <?php else: ?>
                <span class="avatar avatar-lg avatar-initial"><?= e(mb_substr($user['nickname'] ?: $user['username'], 0, 1)) ?></span>
            <?php endif; ?>
        </div>
        <div class="profile-hero-info">
            <h1 class="profile-hero-name"><?= e($user['nickname'] ?: $user['username']) ?></h1>
            <p class="profile-hero-login">@<?= e($user['username']) ?></p>
            <div class="profile-badges">
                <span class="badge <?= $user['role'] === 'admin' ? 'badge-purple' : 'badge-muted' ?>">
                    <?= $user['role'] === 'admin' ? '管理员' : '普通用户' ?>
                </span>
                <?php if ((int) $user['status'] === 1): ?>
                    <span class="badge badge-success">正常</span>
                <?php else: ?>
                    <span class="badge badge-danger">已禁用</span>
                <?php endif; ?>
                <span class="badge badge-muted">#<?= (int) $user['id'] ?></span>
            </div>
        </div>
        <?php if ($isSelf): ?>
            <div class="profile-hero-actions">
                <a href="<?= e(url('profile.php')) ?>" class="btn btn-ghost">编辑资料</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($user['bio'])): ?>
        <div class="card" style="margin-bottom:24px;">
            <h2 class="card-title">个人介绍</h2>
            <div class="profile-bio"><?= nl2br(e($user['bio'])) ?></div>
        </div>
    <?php endif; ?>

    <div class="card">
        <h2 class="card-title">账号信息</h2>
        <dl class="meta-list">
            <div class="meta-row">
                <dt>用户名</dt>
                <dd>@<?= e($user['username']) ?></dd>
            </div>
            <div class="meta-row">
                <dt>角色</dt>
                <dd><?= $user['role'] === 'admin' ? '管理员' : '普通用户' ?></dd>
            </div>
            <div class="meta-row">
                <dt>注册时间</dt>
                <dd><?= e($user['created_at']) ?></dd>
            </div>
            <?php if ($isSelf || $isAdmin): ?>
                <div class="meta-row">
                    <dt>邮箱</dt>
                    <dd><?= e($user['email']) ?></dd>
                </div>
            <?php endif; ?>
        </dl>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
