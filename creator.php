<?php
/**
 * 创作中心 / 创作者申请：
 * - 普通用户：查看申请状态，提交或重新提交创作者申请；
 * - 创作者与管理员：进入创作中心，管理作品和 API Key。
 */
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\CreatorApiKey;
use App\Models\CreatorApplication;
use App\Models\Program;

Auth::requireLogin();
if (Auth::isReadOnly()) {
    flash('info', '账号已注销，当前为只读模式，无法访问创作中心。');
    redirect(url('account.php'));
}
$currentUser = Auth::user();
$userId = (int) $currentUser['id'];
$role = (string) $currentUser['role'];
$isAdmin = $role === 'admin';

if ($role === 'user') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Csrf::guard();
        $action = (string) ($_POST['action'] ?? '');
        if ($action !== 'apply') {
            flash('error', '未知操作');
            redirect(url('creator.php'));
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));
        $portfolioUrl = trim((string) ($_POST['portfolio_url'] ?? ''));
        $errors = [];
        if ($reason === '') {
            $errors[] = '请填写申请说明，告诉管理员你为什么想成为创作者';
        } elseif (mb_strlen($reason) > 2000) {
            $errors[] = '申请说明不能超过 2000 个字符';
        }
        if ($portfolioUrl !== '') {
            $urlScheme = strtolower((string) parse_url($portfolioUrl, PHP_URL_SCHEME));
            if (strlen($portfolioUrl) > 255 || !filter_var($portfolioUrl, FILTER_VALIDATE_URL)
                || !in_array($urlScheme, ['http', 'https'], true)) {
                $errors[] = '作品或主页链接必须是有效的 http/https 地址，且不超过 255 个字符';
            }
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            with_input();
            redirect(url('creator.php'));
        }

        if (!CreatorApplication::submit($userId, $reason, $portfolioUrl === '' ? null : $portfolioUrl)) {
            flash('info', '你已经有一条待审核的申请，请等待管理员处理');
        } else {
            flash('success', '申请已提交，管理员审核通过后会自动成为创作者');
        }
        redirect(url('creator.php'));
    }

    $application = CreatorApplication::findByUser($userId);
    $pageTitle = '申请成为创作者';
    require __DIR__ . '/partials/header.php';
    $prefillReason = old('reason', (string) ($application['reason'] ?? ''));
    $prefillPortfolio = old('portfolio_url', (string) ($application['portfolio_url'] ?? ''));
    $isPending = $application && $application['status'] === 'pending';
    ?>
    <div class="admin-head">
        <h1 class="page-title">申请成为创作者</h1>
        <a href="<?= e(url('user.php?uid=' . $userId)) ?>" class="btn btn-ghost btn-sm">← 我的主页</a>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <h2 class="card-title" style="margin-top:0;">成为创作者后可以做什么？</h2>
        <p class="text-muted" style="margin:0 0 10px;">通过审核后，你的账号角色会自动变更为「创作者」，可以：</p>
        <ul class="plain-list">
            <li>在创作中心发布、编辑自己的作品，管理版本和下载项；</li>
            <li>拥有公开作品页 <code>works.php?uid=<?= $userId ?></code>，展示已发布作品；</li>
            <li>单独申请一个属于你的 API Key（一人一码），用于调用站点 JSON API。</li>
        </ul>
    </div>

    <?php if ($application): ?>
        <div class="card" style="margin-bottom:20px;">
            <div class="card-head-row">
                <h2 class="card-title" style="margin:0;padding:0;border:0;">最近一次申请</h2>
                <span class="badge <?= e(creator_application_status_badge($application['status'])) ?>">
                    <?= e(creator_application_status_label($application['status'])) ?>
                </span>
            </div>
            <dl class="meta-list">
                <div class="meta-row">
                    <dt>申请说明</dt>
                    <dd style="white-space:pre-wrap;"><?= e($application['reason']) ?></dd>
                </div>
                <?php if (!empty($application['portfolio_url'])): ?>
                    <div class="meta-row">
                        <dt>作品链接</dt>
                        <dd><a href="<?= e($application['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($application['portfolio_url']) ?></a></dd>
                    </div>
                <?php endif; ?>
                <div class="meta-row">
                    <dt>提交时间</dt>
                    <dd><?= e($application['created_at']) ?></dd>
                </div>
                <?php if (!empty($application['reviewed_at'])): ?>
                    <div class="meta-row">
                        <dt>审核时间</dt>
                        <dd><?= e($application['reviewed_at']) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if (!empty($application['admin_note'])): ?>
                    <div class="meta-row">
                        <dt>管理员备注</dt>
                        <dd style="white-space:pre-wrap;"><?= e($application['admin_note']) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>
        </div>
    <?php endif; ?>

    <?php if ($isPending): ?>
        <div class="alert alert-info">申请已提交，等待管理员审核。审核通过后你的角色会自动变成创作者。</div>
    <?php else: ?>
        <?php if ($application && $application['status'] === 'approved'): ?>
            <div class="alert alert-warning">上次申请已通过，但你的账号当前不是创作者角色，可能被管理员调整过。可以重新提交申请。</div>
        <?php endif; ?>
        <div class="card">
            <h2 class="card-title" style="margin-top:0;"><?= $application && $application['status'] === 'rejected' ? '重新提交申请' : '填写申请' ?></h2>
            <form method="post" action="creator.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="apply">
                <div class="form-row">
                    <label class="form-label" for="creator-reason">申请说明 <span class="text-muted">（必填，最多 2000 字）</span></label>
                    <textarea class="input" id="creator-reason" name="reason" rows="6" maxlength="2000" required
                              placeholder="介绍一下你计划发布的作品，或者你已有的作品经验。"><?= e($prefillReason) ?></textarea>
                </div>
                <div class="form-row">
                    <label class="form-label" for="creator-portfolio">作品 / 主页链接 <span class="text-muted">（可选）</span></label>
                    <input class="input" id="creator-portfolio" type="url" name="portfolio_url" maxlength="255"
                           value="<?= e($prefillPortfolio) ?>" placeholder="https://example.com/your-works">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">提交申请</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
    <?php
    require __DIR__ . '/partials/footer.php';
    exit;
}

$apiKey = CreatorApiKey::findByUser($userId);
$scopeOwner = $isAdmin ? null : $userId;
$workCount = Program::countAll(false, $scopeOwner);
$publishedCount = Program::countAll(true, $scopeOwner);
$adminActive = 'creator';
$pageTitle = '创作中心';
require __DIR__ . '/partials/header.php';
require __DIR__ . '/partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">创作中心</h1>
    <a href="<?= e(url('works.php?uid=' . $userId)) ?>" class="btn btn-ghost btn-sm">查看我的公开作品页 →</a>
</div>

<div class="stats-grid" style="margin-top:12px;">
    <div class="card stat-card">
        <div class="stat-value"><?= $workCount ?></div>
        <div class="stat-label"><?= $isAdmin ? '站点作品总数' : '我的作品总数' ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-value"><?= $publishedCount ?></div>
        <div class="stat-label">已发布作品</div>
    </div>
    <div class="card stat-card">
        <div class="stat-value">
            <?php if ($apiKey && $apiKey['status'] === 'active'): ?>
                已生效
            <?php elseif ($apiKey && $apiKey['status'] === 'pending'): ?>
                待审核
            <?php else: ?>
                —
            <?php endif; ?>
        </div>
        <div class="stat-label">我的创作者 API Key</div>
    </div>
</div>

<div class="admin-actions" style="margin-top:24px;">
    <a href="<?= e(url('admin/programs.php')) ?>" class="btn btn-primary"><?= $isAdmin ? '管理作品' : '我的作品' ?></a>
    <?php if ($isAdmin): ?>
        <a href="<?= e(url('admin/creator_api_keys.php')) ?>" class="btn btn-ghost">创作者 API Key 管理</a>
        <a href="<?= e(url('admin.php')) ?>" class="btn btn-ghost">管理后台</a>
    <?php else: ?>
        <a href="<?= e(url('creator_api_key.php')) ?>" class="btn btn-ghost">申请 / 查看 API Key</a>
    <?php endif; ?>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="card-title" style="margin-top:0;">作品发布流程</h2>
    <ol class="plain-list" style="margin:0;">
        <li>在「我的作品」中创建作品，填写名称、URL 标识和介绍；</li>
        <li>进入作品的「版本管理」，添加版本号、更新内容和发布日期；</li>
        <li>在版本里添加各平台的下载项，文件地址由管理员配置的下载仓库 + 相对路径解析；</li>
        <li>确认作品和版本、下载项已勾选发布后，公开作品页与程序下载页即可看到。</li>
    </ol>
    <p class="text-muted" style="margin:14px 0 0;font-size:13px;">
        提示：创作中心里的作品管理页面与管理员作品管理是同一套页面，但创作者只能看到和操作自己的作品。
    </p>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
