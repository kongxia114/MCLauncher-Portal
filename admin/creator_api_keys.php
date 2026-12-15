<?php
/**
 * 创作者 API Key 管理：管理员审核申请、签发一人一码、必要时吊销。
 * 与站点总 API Key（admin/security.php）分开，避免把创作者的 Key 和站点密钥混在一起。
 */
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\CreatorApiKey;

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');
    $userId = (int) ($_POST['user_id'] ?? 0);
    $note = trim((string) ($_POST['admin_note'] ?? ''));
    if (mb_strlen($note) > 500) {
        flash('error', '管理员备注不能超过 500 个字符');
        redirect(url('admin/creator_api_keys.php'));
    }
    if ($userId <= 0) {
        flash('error', '无效的用户');
        redirect(url('admin/creator_api_keys.php'));
    }

    try {
        if ($action === 'approve') {
            CreatorApiKey::approve($userId, (int) Auth::id(), $note === '' ? null : $note);
            flash('success', 'API Key 已签发，创作者可以在自己的 API Key 页面查看');
        } elseif ($action === 'reject') {
            if (CreatorApiKey::reject($userId, (int) Auth::id(), $note === '' ? null : $note)) {
                flash('success', 'API Key 申请已拒绝');
            } else {
                flash('error', '找不到待审核的 API Key 申请');
            }
        } elseif ($action === 'revoke') {
            if (CreatorApiKey::revoke($userId, (int) Auth::id(), $note === '' ? null : $note)) {
                flash('success', 'API Key 已吊销，旧 Key 立即失效');
            } else {
                flash('error', '找不到已生效的 API Key');
            }
        } else {
            flash('error', '未知操作');
        }
    } catch (\RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (\Throwable $e) {
        logger('error', '处理创作者 API Key 失败', ['error' => $e->getMessage()]);
        flash('error', '操作失败，请稍后重试');
    }
    redirect(url('admin/creator_api_keys.php'));
}

$records = CreatorApiKey::allWithUsers();
$pending = [];
$active = [];
$history = [];
foreach ($records as $record) {
    if ($record['status'] === 'pending') {
        $pending[] = $record;
    } elseif ($record['status'] === 'active') {
        $active[] = $record;
    } else {
        $history[] = $record;
    }
}

header('Cache-Control: no-store');
$adminActive = 'creator_api_keys';
$pageTitle = '创作者 API Key';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">创作者 API Key</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<p class="text-muted" style="margin:-8px 0 20px;">
    创作者申请后由管理员审核签发，一人一码。这里签发的 Key 只能调用站点公开 JSON API；
    站点总 API Key 仍在 <a href="<?= e(url('admin/security.php')) ?>">安全设置</a> 中管理。
</p>

<h2 class="section-title">待审核（<?= count($pending) ?>）</h2>
<?php if (!$pending && !$active): ?>
    <div class="card" style="margin-bottom:20px;">
        <p class="text-muted" style="margin:0;">当前没有待审核的 API Key 申请，也没有已生效的创作者 Key。</p>
    </div>
<?php endif; ?>
<?php foreach ($pending as $record): ?>
    <div class="card" style="margin-bottom:16px;">
        <div class="card-head-row">
            <div>
                <strong style="font-size:16px;">
                    <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $record['user_id'])) ?>"><?= e($record['nickname'] ?: $record['username']) ?></a>
                </strong>
                <span class="text-muted">@<?= e($record['username']) ?> · #<?= (int) $record['user_id'] ?></span>
                <span class="badge <?= e(role_badge_class((string) $record['account_role'])) ?>"><?= e(role_label((string) $record['account_role'])) ?></span>
            </div>
            <span class="badge badge-amber">待审核</span>
        </div>
        <p style="margin:14px 0 4px;white-space:pre-wrap;"><?= e($record['reason'] ?: '（申请人未填写用途说明）') ?></p>
        <p class="text-muted" style="margin:0 0 16px;font-size:13px;">申请时间：<?= e($record['created_at']) ?> · 账号状态：<?= (int) $record['account_status'] === 1 ? '正常' : '已禁用' ?></p>
        <form method="post" action="creator_api_keys.php" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int) $record['user_id'] ?>">
            <div class="form-row">
                <label class="form-label" for="key-note-<?= (int) $record['user_id'] ?>">审核备注（可选，创作者可见）</label>
                <input class="input" id="key-note-<?= (int) $record['user_id'] ?>" type="text" name="admin_note" maxlength="500" placeholder="例如：用于个人启动器读取公开程序列表">
            </div>
            <div class="admin-actions">
                <button type="submit" name="action" value="approve" class="btn btn-primary">通过并签发 Key</button>
                <button type="submit" name="action" value="reject" class="btn btn-danger" onclick="return confirm('确认拒绝该 API Key 申请？');">拒绝申请</button>
            </div>
        </form>
    </div>
<?php endforeach; ?>

<h2 class="section-title" style="margin-top:32px;">已生效（<?= count($active) ?>）</h2>
<?php if (!$active): ?>
    <div class="card" style="margin-bottom:20px;">
        <p class="text-muted" style="margin:0;">当前没有已生效的创作者 API Key。</p>
    </div>
<?php endif; ?>
<?php foreach ($active as $record): ?>
    <div class="card" style="margin-bottom:16px;">
        <div class="card-head-row">
            <div>
                <strong style="font-size:16px;">
                    <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $record['user_id'])) ?>"><?= e($record['nickname'] ?: $record['username']) ?></a>
                </strong>
                <span class="text-muted">@<?= e($record['username']) ?> · #<?= (int) $record['user_id'] ?></span>
                <span class="badge <?= e(role_badge_class((string) $record['account_role'])) ?>"><?= e(role_label((string) $record['account_role'])) ?></span>
            </div>
            <span class="badge badge-success">已生效</span>
        </div>
        <div class="api-key-box">
            <div class="api-key-label">API Key（一人一码）</div>
            <code class="code-text api-key-value"><?= e((string) $record['api_key']) ?></code>
        </div>
        <p class="text-muted" style="margin:0 0 16px;font-size:13px;">
            申请时间：<?= e($record['created_at']) ?>
            <?php if (!empty($record['reviewed_at'])): ?> · 签发时间：<?= e($record['reviewed_at']) ?><?php endif; ?>
            <?php if (!empty($record['last_used_at'])): ?> · 最近使用：<?= e($record['last_used_at']) ?><?php endif; ?>
            <?php if (!empty($record['reviewer_username'])): ?> · 签发人：@<?= e($record['reviewer_username']) ?><?php endif; ?>
        </p>
        <?php if (!empty($record['admin_note'])): ?>
            <p class="text-muted" style="margin:0 0 16px;font-size:13px;">管理员备注：<?= e($record['admin_note']) ?></p>
        <?php endif; ?>
        <form method="post" action="creator_api_keys.php" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int) $record['user_id'] ?>">
            <div class="form-row">
                <label class="form-label" for="revoke-note-<?= (int) $record['user_id'] ?>">吊销备注（可选，创作者可见）</label>
                <input class="input" id="revoke-note-<?= (int) $record['user_id'] ?>" type="text" name="admin_note" maxlength="500" placeholder="例如：发现 Key 泄露，请重新申请">
            </div>
            <div>
                <button type="submit" name="action" value="revoke" class="btn btn-danger" onclick="return confirm('确认吊销该创作者 API Key？旧 Key 将立即失效。');">吊销 API Key</button>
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
                <th>状态</th>
                <th>申请说明</th>
                <th>管理员备注</th>
                <th>审核人 / 时间</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$history): ?>
                <tr><td colspan="5" style="text-align:center;padding:32px;opacity:.6;">暂无历史记录</td></tr>
            <?php endif; ?>
            <?php foreach ($history as $record): ?>
                <tr>
                    <td>
                        <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $record['user_id'])) ?>"><?= e($record['username']) ?></a>
                        <div class="text-muted" style="font-size:12px;">#<?= (int) $record['user_id'] ?></div>
                    </td>
                    <td>
                        <span class="badge <?= e(creator_api_key_status_badge((string) $record['status'])) ?>">
                            <?= e(creator_api_key_status_label((string) $record['status'])) ?>
                        </span>
                    </td>
                    <td><?= e($record['reason'] ?: '—') ?></td>
                    <td><?= e($record['admin_note'] ?: '—') ?></td>
                    <td>
                        <?php if (!empty($record['reviewer_username'])): ?>
                            @<?= e($record['reviewer_username']) ?>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                        <div class="text-muted" style="font-size:12px;"><?= e($record['reviewed_at'] ?: '—') ?></div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
