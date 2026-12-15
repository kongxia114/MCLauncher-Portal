<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\GitHubSync;
use App\Models\Program;

try {
    GitHubSync::syncEnabledRepositories(false);
} catch (Throwable $e) {
    logger('error', '下载列表自动同步失败：' . $e->getMessage());
}

$programs = Program::allPublishedWithStats();
$pageTitle = '程序下载';
require __DIR__ . '/partials/header.php';
?>

<div class="repo-page-head">
    <div>
        <h1 class="page-title" style="margin:0;">程序下载</h1>
        <p class="text-muted" style="margin:6px 0 0;">选择程序后进入版本列表，下载项按平台分类。</p>
    </div>
    <span class="text-muted"><?= count($programs) ?> 个程序</span>
</div>

<div class="repo-list">
    <?php if (!$programs): ?>
        <div class="card empty-state">
            <p>还没有发布任何程序。</p>
        </div>
    <?php endif; ?>
    <?php foreach ($programs as $p): ?>
        <?php
        $publisher = $p['publisher_username'] ?? '';
        ?>
        <article class="repo-row">
            <div class="repo-row-main">
                <h2 class="repo-name">
                    <a href="<?= e(url('program.php?slug=' . rawurlencode($p['slug']))) ?>"><?= e($p['name']) ?></a>
                    <span class="badge badge-success">可下载</span>
                </h2>
                <p class="repo-desc"><?= e($p['description'] ?: '暂无介绍') ?></p>
                <div class="repo-meta">
                    <?php if (!empty($p['language'])): ?>
                        <span class="repo-language"><span class="language-dot"></span><?= e($p['language']) ?></span>
                    <?php endif; ?>
                    <span>发布者
                        <?php if ($publisher !== '' && (int) $p['created_by'] > 0): ?>
                            <a href="<?= e(url('works.php?uid=' . (int) $p['created_by'])) ?>">@<?= e($publisher) ?></a>
                        <?php elseif ($publisher !== ''): ?>
                            @<?= e($publisher) ?>
                        <?php else: ?>
                            站长
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($p['latest_version'])): ?>
                        <span>最新版本 <?= e($p['latest_version']) ?></span>
                    <?php else: ?>
                        <span>暂无版本</span>
                    <?php endif; ?>
                    <?php if (!empty($p['latest_date'])): ?>
                        <span>更新于 <?= e($p['latest_date']) ?></span>
                    <?php endif; ?>
                    <span><?= (int) $p['download_count'] ?> 次下载</span>
                </div>
            </div>
            <div class="repo-row-action">
                <a href="<?= e(url('program.php?slug=' . rawurlencode($p['slug']))) ?>" class="btn btn-ghost btn-sm">查看版本</a>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
