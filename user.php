<?php
/**
 * 公开个人主页：user.php?uid=1
 * 展示头像、昵称、用户名、角色、注册时间等账号信息。
 * 邮箱等敏感字段仅本人或管理员可见。
 */
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Models\Program;
use App\Models\User;

$uid = (int) ($_GET['uid'] ?? 0);
$user = $uid > 0 ? User::find($uid) : null;

$isSelf  = Auth::check() && Auth::id() === $uid;
$isAdmin = Auth::isAdmin();
$isReadOnly = Auth::isReadOnly();

// 已注销账号保留 UID 和只读主页；仅被禁用（未注销）的账号不对外公开。
if ($user && (int) $user['status'] !== 1 && empty($user['cancelled_at']) && !$isSelf && !$isAdmin) {
    $user = null;
}

$works = $user ? Program::allPublishedWithStats((int) $user['id']) : [];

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
            <img class="avatar avatar-lg" src="<?= e(user_avatar_url($user)) ?>" alt="<?= e($user['nickname'] ?: $user['username']) ?>">
        </div>
        <div class="profile-hero-info">
            <h1 class="profile-hero-name"><?= e($user['nickname'] ?: $user['username']) ?></h1>
            <p class="profile-hero-login">@<?= e($user['username']) ?></p>
            <div class="profile-badges">
                <span class="badge <?= e(role_badge_class($user['role'])) ?>"><?= e(role_label($user['role'])) ?></span>
                <?php if (!empty($user['cancelled_at'])): ?>
                    <span class="badge badge-muted">已注销</span>
                    <?php if ((int) $user['status'] !== 1): ?>
                        <span class="badge badge-danger">已封禁</span>
                    <?php endif; ?>
                <?php elseif ((int) $user['status'] === 1): ?>
                    <span class="badge badge-success">正常</span>
                <?php else: ?>
                    <span class="badge badge-danger">已封禁</span>
                <?php endif; ?>
                <span class="badge badge-muted">#<?= (int) $user['id'] ?></span>
            </div>
        </div>
        <div class="profile-hero-actions" style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">
            <a href="<?= e(url('works.php?uid=' . (int) $user['id'])) ?>" class="btn btn-ghost">作品 (<?= count($works) ?>)</a>
            <?php if ($isSelf): ?>
                <?php if ($isReadOnly || !empty($user['cancelled_at'])): ?>
                    <a href="<?= e(url('account.php')) ?>" class="btn btn-primary">恢复申请 / 注销状态</a>
                <?php else: ?>
                    <?php if ($user['role'] === 'admin'): ?>
                        <a href="<?= e(url('admin.php')) ?>" class="btn btn-ghost">管理后台</a>
                    <?php elseif ($user['role'] === 'creator'): ?>
                        <a href="<?= e(url('creator.php')) ?>" class="btn btn-ghost">创作中心</a>
                    <?php else: ?>
                        <a href="<?= e(url('creator.php')) ?>" class="btn btn-ghost">申请成为创作者</a>
                    <?php endif; ?>
                    <a href="<?= e(url('profile.php')) ?>" class="btn btn-ghost">编辑资料</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($user['bio'])): ?>
        <div class="card" style="margin-bottom:24px;">
            <h2 class="card-title">个人介绍</h2>
            <div class="profile-bio"><?= nl2br(e($user['bio'])) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($works): ?>
        <div class="card" style="margin-bottom:24px;">
            <div class="card-head-row">
                <h2 class="card-title" style="margin:0;padding:0;border:0;">作品</h2>
                <a href="<?= e(url('works.php?uid=' . (int) $user['id'])) ?>">查看作品页 →</a>
            </div>
            <div class="works-preview">
                <?php foreach (array_slice($works, 0, 3) as $work): ?>
                    <div class="works-preview-row">
                        <div class="works-preview-main">
                            <a class="works-preview-title" href="<?= e(url('program.php?slug=' . rawurlencode((string) $work['slug']))) ?>"><?= e($work['name']) ?></a>
                            <p class="works-preview-desc"><?= e($work['description'] ?: '暂无介绍') ?></p>
                            <div class="repo-meta">
                                <?php if (!empty($work['language'])): ?>
                                    <span class="repo-language"><span class="language-dot"></span><?= e($work['language']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($work['latest_version'])): ?>
                                    <span>最新版本 <?= e($work['latest_version']) ?></span>
                                <?php else: ?>
                                    <span>暂无版本</span>
                                <?php endif; ?>
                                <span><?= (int) $work['download_count'] ?> 次下载</span>
                            </div>
                        </div>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('program.php?slug=' . rawurlencode((string) $work['slug']))) ?>">查看版本</a>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($works) > 3): ?>
                <p class="text-muted" style="margin:14px 0 0;font-size:13px;">还有 <?= count($works) - 3 ?> 个作品，请到作品页查看。</p>
            <?php endif; ?>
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
                <dd><?= e(role_label($user['role'])) ?></dd>
            </div>
            <div class="meta-row">
                <dt>作品</dt>
                <dd><a href="<?= e(url('works.php?uid=' . (int) $user['id'])) ?>"><?= count($works) ?> 个公开作品</a></dd>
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
