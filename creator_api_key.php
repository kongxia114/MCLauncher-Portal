<?php
/**
 * 创作者 API Key 页面：创作者可以申请属于自己的 API Key（一人一码）。
 * 管理员在 admin/creator_api_keys.php 审核与签发。
 */
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\CreatorApiKey;

Auth::requireCreator();
$currentUser = Auth::user();
$userId = (int) $currentUser['id'];
$isAdmin = Auth::isAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'request') {
        if ($isAdmin) {
            flash('error', '管理员不需要申请创作者 API Key');
            redirect(url('creator_api_key.php'));
        }
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (mb_strlen($reason) > 500) {
            flash('error', '申请说明不能超过 500 个字符');
            with_input();
            redirect(url('creator_api_key.php'));
        }
        if (!CreatorApiKey::request($userId, $reason)) {
            flash('error', '你已经有待审核或已生效的 API Key，不能重复申请');
        } else {
            flash('success', 'API Key 申请已提交，等待管理员审核签发');
        }
        redirect(url('creator_api_key.php'));
    }
    flash('error', '未知操作');
    redirect(url('creator_api_key.php'));
}

$record = CreatorApiKey::findByUser($userId);
$reason = old('reason', (string) ($record['reason'] ?? ''));

header('Cache-Control: no-store');
$adminActive = 'creator_api_key';
$pageTitle = '创作者 API Key';
require __DIR__ . '/partials/header.php';
require __DIR__ . '/partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">创作者 API Key</h1>
    <a href="<?= e(url('creator.php')) ?>" class="btn btn-ghost btn-sm">← 创作中心</a>
</div>

<div class="card" style="margin-bottom:20px;">
    <h2 class="card-title" style="margin-top:0;">关于创作者 API Key</h2>
    <p class="text-muted" style="margin:0 0 10px;">
        站点 JSON API（<code>/api/*.php</code>）支持使用站点总 API Key，也支持创作者个人 API Key。
        每位创作者最多拥有一个个人 Key，必须由管理员审核签发；管理员有权吊销。
    </p>
    <p class="text-muted" style="margin:0;">
        使用方式：在请求头携带 <code>X-API-Key: &lt;你的 Key&gt;</code>，或使用
        <code>Authorization: Bearer &lt;你的 Key&gt;</code>。不要把 Key 公开给他人。
    </p>
</div>

<?php if ($isAdmin): ?>
    <div class="card">
        <h2 class="card-title" style="margin-top:0;">管理员账号</h2>
        <p class="text-muted">管理员账号不需要申请创作者 API Key，可以直接使用站点总 API Key，或在后台管理创作者的 Key。</p>
        <div class="admin-actions">
            <a href="<?= e(url('admin/creator_api_keys.php')) ?>" class="btn btn-primary">管理创作者 API Key</a>
            <a href="<?= e(url('admin/security.php')) ?>" class="btn btn-ghost">查看站点 API Key 设置</a>
        </div>
    </div>
<?php elseif ($record && $record['status'] === 'active'): ?>
    <div class="card" style="margin-bottom:20px;">
        <div class="card-head-row">
            <h2 class="card-title" style="margin:0;padding:0;border:0;">我的 API Key</h2>
            <span class="badge <?= e(creator_api_key_status_badge($record['status'])) ?>"><?= e(creator_api_key_status_label($record['status'])) ?></span>
        </div>
        <div class="api-key-box">
            <div class="api-key-label">当前密钥（请妥善保管）</div>
            <code class="code-text api-key-value"><?= e($record['api_key']) ?></code>
        </div>
        <p class="help-text">
            申请时间：<?= e($record['created_at']) ?><?php if (!empty($record['reviewed_at'])): ?> ·
            签发时间：<?= e($record['reviewed_at']) ?><?php endif; ?>
            <?php if (!empty($record['last_used_at'])): ?> · 最近使用：<?= e($record['last_used_at']) ?><?php endif; ?>
        </p>
        <?php if (!empty($record['admin_note'])): ?>
            <p class="help-text">管理员备注：<?= e($record['admin_note']) ?></p>
        <?php endif; ?>
        <p class="text-muted" style="margin:14px 0 0;font-size:13px;">
            示例：请求 <code>/api/programs.php</code> 时带上请求头 <code>X-API-Key: 你的Key</code>。
            如果 Key 泄露或需要更换，请联系站点管理员吊销；吊销后你可以在这里重新申请。
        </p>
    </div>
<?php elseif ($record && $record['status'] === 'pending'): ?>
    <div class="card" style="margin-bottom:20px;">
        <div class="card-head-row">
            <h2 class="card-title" style="margin:0;padding:0;border:0;">API Key 申请</h2>
            <span class="badge <?= e(creator_api_key_status_badge($record['status'])) ?>"><?= e(creator_api_key_status_label($record['status'])) ?></span>
        </div>
        <p class="text-muted">申请已提交，等待管理员审核签发。通过后这里会显示你的个人 Key。</p>
        <dl class="meta-list">
            <div class="meta-row">
                <dt>申请说明</dt>
                <dd style="white-space:pre-wrap;"><?= e($record['reason'] ?: '（未填写）') ?></dd>
            </div>
            <div class="meta-row">
                <dt>申请时间</dt>
                <dd><?= e($record['created_at']) ?></dd>
            </div>
        </dl>
    </div>
<?php else: ?>
    <?php if ($record): ?>
        <div class="alert alert-warning" style="margin-bottom:20px;">
            你的上一次申请<?= $record['status'] === 'revoked' ? '已被吊销' : '未通过' ?>。
            <?php if (!empty($record['admin_note'])): ?><br>管理员备注：<?= e($record['admin_note']) ?><?php endif; ?>
            你可以修改说明后重新申请。
        </div>
    <?php endif; ?>
    <div class="card">
        <h2 class="card-title" style="margin-top:0;">申请 API Key</h2>
        <form method="post" action="creator_api_key.php" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="request">
            <div class="form-row">
                <label class="form-label" for="api-key-reason">用途说明 <span class="text-muted">（可选，最多 500 字）</span></label>
                <textarea class="input" id="api-key-reason" name="reason" rows="4" maxlength="500"
                          placeholder="例如：用于自己的启动器客户端读取程序列表，或用于发布工具调用公开 API。"><?= e($reason) ?></textarea>
            </div>
            <div>
                <button type="submit" class="btn btn-primary">提交 API Key 申请</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
