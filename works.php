<?php
/**
 * 公开作品页：works.php?uid=1
 * 展示某个用户已发布的公开作品，并链接到每个程序的版本页。
 */
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Models\Program;
use App\Models\User;

$uid = (int) ($_GET['uid'] ?? 0);
$user = $uid > 0 ? User::find($uid) : null;

$isSelf  = Auth::check() && Auth::id() === $uid;
$isAdmin = Auth::isAdmin();

if ($user && (int) $user['status'] !== 1 && empty($user['cancelled_at']) && !$isSelf && !$isAdmin) {
    $user = null;
}

$works = $user ? Program::allPublishedWithStats((int) $user['id']) : [];
$pageTitle = $user ? (($user['nickname'] ?: $user['username']) . ' 的作品') : '用户不存在';
require __DIR__ . '/partials/header.php';
?>

<?php if (!$user): ?>
    <div class="card empty-state">
        <h1 class="empty-title">用户不存在</h1>
        <p class="text-muted">该账号可能已被删除，或未公开显示。</p>
        <a href="<?= e(url('')) ?>" class="btn btn-primary">返回首页</a>
    </div>
<?php else: ?>
    <div class="repo-page-head">
        <div style="display:flex;align-items:center;gap:16px;min-width:0;">
            <img class="avatar" style="width:56px;height:56px;" src="<?= e(user_avatar_url($user)) ?>" alt="<?= e($user['nickname'] ?: $user['username']) ?>">
            <div style="min-width:0;">
                <h1 class="page-title" style="margin:0;"><?= e($user['nickname'] ?: $user['username']) ?> 的作品</h1>
                <div class="repo-meta">
                    <a href="<?= e(url('user.php?uid=' . (int) $user['id'])) ?>">@<?= e($user['username']) ?></a>
                    <span class="badge <?= e(role_badge_class($user['role'])) ?>"><?= e(role_label($user['role'])) ?></span>
                    <?php if (!empty($user['cancelled_at'])): ?>
                        <span class="badge badge-muted">已注销</span>
                    <?php endif; ?>
                    <span><?= count($works) ?> 个公开作品</span>
                </div>
            </div>
        </div>
        <a href="<?= e(url('user.php?uid=' . (int) $user['id'])) ?>" class="btn btn-ghost btn-sm">← 返回主页</a>
    </div>

    <?php if (!$works): ?>
        <div class="card empty-state">
            <p class="text-muted">该用户还没有发布公开作品。</p>
            <a href="<?= e(url('user.php?uid=' . (int) $user['id'])) ?>" class="btn btn-ghost">返回主页</a>
        </div>
    <?php else: ?>
        <div class="repo-list">
            <?php foreach ($works as $work): ?>
                <article class="repo-row">
                    <div class="repo-row-main">
                        <h2 class="repo-name">
                            <a href="<?= e(url('program.php?slug=' . rawurlencode((string) $work['slug']))) ?>"><?= e($work['name']) ?></a>
                            <span class="badge badge-success">可下载</span>
                        </h2>
                        <p class="repo-desc"><?= e($work['description'] ?: '暂无介绍') ?></p>
                        <div class="repo-meta">
                            <?php if (!empty($work['language'])): ?>
                                <span class="repo-language"><span class="language-dot"></span><?= e($work['language']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($work['latest_version'])): ?>
                                <span>最新版本 <?= e($work['latest_version']) ?></span>
                            <?php else: ?>
                                <span>暂无版本</span>
                            <?php endif; ?>
                            <?php if (!empty($work['latest_date'])): ?>
                                <span>更新于 <?= e($work['latest_date']) ?></span>
                            <?php endif; ?>
                            <span><?= (int) $work['download_count'] ?> 次下载</span>
                        </div>
                    </div>
                    <div class="repo-row-action">
                        <a href="<?= e(url('program.php?slug=' . rawurlencode((string) $work['slug']))) ?>" class="btn btn-ghost btn-sm">查看版本</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
