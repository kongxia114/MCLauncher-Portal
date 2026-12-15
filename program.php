<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\GitHubSync;
use App\Core\Markdown;
use App\Models\DownloadRepository;
use App\Models\Program;
use App\Models\ProgramAsset;
use App\Models\ProgramVersion;

try {
    GitHubSync::syncEnabledRepositories(false);
} catch (Throwable $e) {
    logger('error', '程序页自动同步失败：' . $e->getMessage());
}

$slug = isset($_GET['slug']) && is_string($_GET['slug']) ? trim($_GET['slug']) : '';
$program = $slug !== '' ? Program::findBySlug($slug) : null;
$pageTitle = $program ? $program['name'] : '程序不存在';
require __DIR__ . '/partials/header.php';

if (!$program || (int) $program['is_published'] !== 1) {
    ?>
    <div class="card empty-state" style="margin-top:24px;">
        <h1 class="page-title">程序不存在或尚未发布</h1>
        <p class="text-muted">返回 <a href="<?= e(url('downloads.php')) ?>">程序下载列表</a> 重新选择。</p>
    </div>
    <?php
    require __DIR__ . '/partials/footer.php';
    exit;
}

$versions = ProgramVersion::byProgram((int) $program['id'], true);
$repositories = DownloadRepository::all(false);
$repositoryEnabled = [];
foreach ($repositories as $repo) {
    $repositoryEnabled[(int) $repo['id']] = (int) $repo['enabled'] === 1;
}
$platforms = ProgramAsset::platforms();
$publisher = (string) ($program['publisher_username'] ?? '');
$sourceRepository = !empty($program['source_repository_id'])
    ? DownloadRepository::find((int) $program['source_repository_id'])
    : null;

$formatBytes = static function (int $bytes): string {
    if ($bytes <= 0) {
        return '';
    }
    $units = ['B', 'KB', 'MB', 'GB'];
    $size = (float) $bytes;
    $index = 0;
    while ($size >= 1024 && $index < count($units) - 1) {
        $size /= 1024;
        $index++;
    }
    return $index === 0 ? ((int) $size) . ' B' : number_format($size, 1) . ' ' . $units[$index];
};
?>

<div class="program-head">
    <a href="<?= e(url('downloads.php')) ?>" class="btn btn-ghost btn-sm">← 返回程序列表</a>
    <h1 class="page-title" style="margin:12px 0 4px;"><?= e($program['name']) ?></h1>
    <p class="program-desc"><?= e($program['description'] ?: '暂无介绍') ?></p>
    <div class="repo-meta">
        <?php if (!empty($program['language'])): ?>
            <span class="repo-language"><span class="language-dot"></span><?= e($program['language']) ?></span>
        <?php endif; ?>
        <span>发布者
            <?php if ($publisher !== '' && (int) $program['created_by'] > 0): ?>
                <a href="<?= e(url('user.php?uid=' . (int) $program['created_by'])) ?>">@<?= e($publisher) ?></a>
                · <a href="<?= e(url('works.php?uid=' . (int) $program['created_by'])) ?>">作品</a>
            <?php elseif ($publisher !== ''): ?>
                @<?= e($publisher) ?>
            <?php else: ?>
                站长
            <?php endif; ?>
        </span>
        <?php if ($sourceRepository && GitHubSync::isGitHubRepositoryUrl((string) $sourceRepository['base_url'])): ?>
            <span><a href="<?= e((string) $sourceRepository['base_url']) ?>" target="_blank" rel="noopener noreferrer">GitHub 仓库</a></span>
        <?php endif; ?>
        <span><?= count($versions) ?> 个版本</span>
    </div>
</div>

<?php if (!$versions): ?>
    <div class="card empty-state">
        <p>该程序还没有发布版本。</p>
    </div>
<?php endif; ?>

<div class="release-list">
    <?php foreach ($versions as $version): ?>
        <?php
        $assets = ProgramAsset::byVersion((int) $version['id'], true);
        $assetMap = [];
        foreach ($assets as $asset) {
            $assetMap[$asset['platform']] = $asset;
        }
        $versionDate = (string) ($version['released_at'] ?? '');
        ?>
        <section class="card release-card">
            <div class="release-head">
                <div>
                    <h2 class="release-title"><?= e($version['title'] ?: ('版本 ' . $version['version'])) ?></h2>
                    <div class="release-meta">
                        <span class="badge <?= $version['channel'] === 'beta' ? 'badge-amber' : 'badge-success' ?>">
                            <?= $version['channel'] === 'beta' ? '测试版' : '正式版' ?>
                        </span>
                        <code><?= e($version['version']) ?></code>
                        <?php if ($versionDate !== ''): ?>
                            <span><?= e($versionDate) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($version['notes'])): ?>
                <div class="release-notes markdown-body"><?= Markdown::render((string) $version['notes']) ?></div>
            <?php endif; ?>

            <div class="platform-grid">
                <?php foreach ($platforms as $platformKey => $platformLabel): ?>
                    <?php
                    $asset = $assetMap[$platformKey] ?? null;
                    $available = false;
                    if ($asset !== null) {
                        $available = !empty($repositoryEnabled[(int) $asset['repository_id']]);
                    }
                    ?>
                    <?php if ($available): ?>
                        <?php
                        $buttonText = trim((string) ($asset['label'] ?? '')) !== ''
                            ? (string) $asset['label']
                            : $platformLabel;
                        $fileName = (string) ($asset['file_name'] ?? '');
                        $sizeLabel = $formatBytes((int) ($asset['file_size'] ?? 0));
                        ?>
                        <a class="btn btn-sm platform-btn"
                           href="<?= e(url('download.php?asset=' . (int) $asset['id'])) ?>"
                           title="<?= e($fileName ?: $buttonText) ?>">
                            <span><?= e($buttonText) ?></span>
                            <small><?= e(trim($fileName . ' ' . $sizeLabel)) ?></small>
                        </a>
                    <?php else: ?>
                        <span class="btn btn-sm platform-btn is-disabled" aria-disabled="true">
                            <span><?= e($platformLabel) ?></span>
                            <small>暂未提供</small>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
