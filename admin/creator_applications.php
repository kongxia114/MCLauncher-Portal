<?php
/**
 * 创作者申请审核：普通用户提交申请，管理员通过后账号自动变成创作者。
 */
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\CreatorApplication;

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $note = trim((string) ($_POST['admin_note'] ?? ''));
    if (mb_strlen($note) > 500) {
        flash('error', '管理员备注不能超过 500 个字符');
        redirect(url('admin/creator_applications.php'));
    }
    $application = $id > 0 ? CreatorApplication::find($id) : null;
    if (!$application) {
        flash('error', '找不到该申请');
        redirect(url('admin/creator_applications.php'));
    }
    if ($application['status'] !== 'pending') {
        flash('error', '该申请已经处理过了');
        redirect(url('admin/creator_applications.php'));
    }

    try {
        if ($action === 'approve') {
            if (CreatorApplication::approve($id, (int) Auth::id(), $note === '' ? null : $note)) {
                flash('success', '申请已通过，用户角色已自动更新为创作者');
            } else {
                flash('error', '申请处理失败');
            }
        } elseif ($action === 'reject') {
            if (CreatorApplication::reject($id, (int) Auth::id(), $note === '' ? null : $note)) {
                flash('success', '申请已拒绝');
            } else {
                flash('error', '申请处理失败');
            }
        } else {
            flash('error', '未知操作');
        }
    } catch (\RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (\Throwable $e) {
        logger('error', '处理创作者申请失败', ['error' => $e->getMessage()]);
        flash('error', '处理申请失败，请稍后重试');
    }
    redirect(url('admin/creator_applications.php'));
}

$applications = CreatorApplication::allWithUsers();
$pending = [];
$history = [];
foreach ($applications as $application) {
    if ($application['status'] === 'pending') {
        $pending[] = $application;
    } else {
        $history[] = $application;
    }
}
$isSafeUrl = static function (string $url): bool {
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return $url !== '' && filter_var($url, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true);
};

$adminActive = 'applications';
$pageTitle = '创作者申请';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">创作者申请</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<p class="text-muted" style="margin:-8px 0 20px;">
    普通用户提交申请后进入待审核。通过后账号会自动变成「创作者」，可以在创作中心发布作品并申请个人 API Key。
</p>

<h2 class="section-title">待审核（<?= count($pending) ?>）</h2>
<?php if (!$pending): ?>
    <div class="card" style="margin-bottom:24px;">
        <p class="text-muted" style="margin:0;">当前没有待审核的创作者申请。</p>
    </div>
<?php endif; ?>
<?php foreach ($pending as $application): ?>
    <?php $portfolioSafe = $isSafeUrl((string) ($application['portfolio_url'] ?? '')); ?>
    <div class="card" style="margin-bottom:16px;">
        <div class="card-head-row">
            <div>
                <strong style="font-size:16px;">
                    <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $application['user_id'])) ?>"><?= e($application['nickname'] ?: $application['username']) ?></a>
                </strong>
                <span class="text-muted">@<?= e($application['username']) ?> · #<?= (int) $application['user_id'] ?></span>
                <span class="badge <?= e(role_badge_class((string) $application['account_role'])) ?>"><?= e(role_label((string) $application['account_role'])) ?></span>
            </div>
            <div>
                <span class="text-muted" style="font-size:13px;"><?= e($application['created_at']) ?></span>
                <span class="badge badge-amber">待审核</span>
            </div>
        </div>
        <div class="profile-bio" style="margin:14px 0;white-space:pre-wrap;"><?= e($application['reason']) ?></div>
        <?php if ($portfolioSafe): ?>
            <p style="margin:0 0 14px;"><a href="<?= e((string) $application['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $application['portfolio_url']) ?></a></p>
        <?php endif; ?>
        <form method="post" action="creator_applications.php" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $application['id'] ?>">
            <div class="form-row">
                <label class="form-label" for="application-note-<?= (int) $application['id'] ?>">审核备注（可选，申请人可见）</label>
                <input class="input" id="application-note-<?= (int) $application['id'] ?>" type="text" name="admin_note" maxlength="500" placeholder="例如：欢迎加入，请先阅读发布规范">
            </div>
            <div class="admin-actions">
                <button type="submit" name="action" value="approve" class="btn btn-primary">通过并设为创作者</button>
                <button type="submit" name="action" value="reject" class="btn btn-danger" onclick="return confirm('确认拒绝该申请？');">拒绝申请</button>
            </div>
        </form>
    </div>
<?php endforeach; ?>

<h2 class="section-title" style="margin-top:32px;">历史记录</h2>
<div class="card" style="overflow-x:auto;">
    <table class="data-table">
        <thead>
            <tr>
                <th>用户</th>
                <th>申请说明</th>
                <th>状态</th>
                <th>管理员备注</th>
                <th>审核人 / 时间</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$history): ?>
                <tr><td colspan="5" style="text-align:center;padding:32px;opacity:.6;">暂无历史记录</td></tr>
            <?php endif; ?>
            <?php foreach ($history as $application): ?>
                <tr>
                    <td>
                        <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $application['user_id'])) ?>"><?= e($application['username']) ?></a>
                        <div class="text-muted" style="font-size:12px;">#<?= (int) $application['user_id'] ?></div>
                    </td>
                    <td><?= e(mb_strlen((string) $application['reason']) > 80 ? mb_substr((string) $application['reason'], 0, 80) . '…' : (string) $application['reason']) ?></td>
                    <td>
                        <span class="badge <?= e(creator_application_status_badge((string) $application['status'])) ?>">
                            <?= e(creator_application_status_label((string) $application['status'])) ?>
                        </span>
                    </td>
                    <td><?= e($application['admin_note'] ?: '—') ?></td>
                    <td>
                        <?php if (!empty($application['reviewer_username'])): ?>
                            @<?= e($application['reviewer_username']) ?>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                        <div class="text-muted" style="font-size:12px;"><?= e($application['reviewed_at'] ?: '—') ?></div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
