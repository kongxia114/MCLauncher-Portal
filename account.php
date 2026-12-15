<?php
/**
 * 账号注销与恢复申请：
 * - 正常账号：核验密码后自助注销，注销后进入只读模式；
 * - 已注销账号：保留 UID、主页和作品，可在注销后 30 天内提交恢复申请，由管理员审核。
 */
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Models\User;

Auth::requireLogin();
$currentUser = Auth::user();
$userId = (int) $currentUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'cancel') {
        if (Auth::isReadOnly() || !empty($currentUser['cancelled_at'])) {
            flash('info', '账号已经注销，当前为只读模式。');
            redirect(url('account.php'));
        }
        $password = (string) ($_POST['current_password'] ?? '');
        $confirmed = isset($_POST['confirm']);
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hash = (string) $stmt->fetchColumn();

        if (!password_verify($password, $hash)) {
            flash('error', '当前密码不正确');
        } elseif (!$confirmed) {
            flash('error', '请先确认了解注销后的只读模式和 30 天恢复规则');
        } elseif (Auth::isAdmin() && User::countActiveAdmins($userId) < 1) {
            flash('error', '你是当前唯一的可用管理员，不能注销账号；请先设置其他管理员');
        } elseif (!User::cancelAccount($userId)) {
            flash('error', '账号注销失败，请稍后重试');
        } else {
            flash('success', '账号已注销，已进入只读模式。');
            flash('info', '30 天内可以提交恢复申请，由管理员审核；超过 30 天后无法恢复。');
            redirect(url('account.php'));
        }
        redirect(url('account.php'));
    }

    if ($action === 'request_recovery') {
        if (empty($currentUser['cancelled_at'])) {
            flash('error', '当前账号尚未注销');
        } elseif (!User::recoveryWindowOpen($currentUser)) {
            flash('error', '账号注销已超过 30 天，无法再申请恢复');
        } elseif (User::recoveryPending($currentUser)) {
            flash('info', '你已经提交过恢复申请，请等待管理员审核');
        } else {
            $reason = trim((string) ($_POST['recovery_reason'] ?? ''));
            if (mb_strlen($reason) > 500) {
                flash('error', '补充说明不能超过 500 个字符');
            } elseif (!User::requestRecovery($userId, $reason === '' ? null : $reason)) {
                flash('error', '恢复申请提交失败，请稍后重试');
            } else {
                flash('success', '恢复申请已提交，等待管理员审核');
            }
        }
        redirect(url('account.php'));
    }

    flash('error', '未知操作');
    redirect(url('account.php'));
}

$currentUser = Auth::user();
$userId = (int) $currentUser['id'];
$cancelled = !empty($currentUser['cancelled_at']);
$deadline = User::recoveryDeadline($currentUser);
$windowOpen = User::recoveryWindowOpen($currentUser);
$pending = User::recoveryPending($currentUser);
$rejected = $cancelled && !empty($currentUser['recovery_requested_at']) && !empty($currentUser['recovery_reviewed_at']);
$isLastAdmin = Auth::isAdmin() && User::countActiveAdmins($userId) < 1;
$pageTitle = $cancelled ? '账号注销与恢复' : '账号注销';
require __DIR__ . '/partials/header.php';
?>

<div class="admin-head">
    <h1 class="page-title"><?= $cancelled ? '账号注销与恢复' : '账号注销' ?></h1>
    <a href="<?= e(url('profile.php')) ?>" class="btn btn-ghost btn-sm">← 返回个人资料</a>
</div>

<?php if (!$cancelled): ?>
    <div class="card" style="max-width:820px;margin:0 auto 24px;">
        <h2 class="card-title" style="margin-top:0;">注销账号</h2>
        <p class="text-muted">
            注销后账号会保留 UID、公开个人主页和已有作品，但立即进入只读模式。
        </p>
        <ul class="plain-list" style="margin:0 0 16px;">
            <li>仍然可以登录和浏览站点，但不能修改昵称/邮箱/密码/头像；</li>
            <li>不能发布或管理作品、不能申请或使用创作者功能；</li>
            <li>注销后 <strong>30 天内</strong>可以提交恢复申请，由管理员审核；</li>
            <li>超过 30 天后无法恢复，账号将保持只读模式。</li>
        </ul>

        <?php if ($isLastAdmin): ?>
            <div class="alert alert-warning" style="margin-bottom:0;">
                你是当前唯一的可用管理员，不能注销账号。请先设置其他管理员，再回来操作。
            </div>
        <?php else: ?>
            <form method="post" action="account.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <div class="form-row">
                    <label class="form-label" for="cancel-current-password">当前密码</label>
                    <input class="input" id="cancel-current-password" type="password" name="current_password"
                           autocomplete="current-password" required>
                </div>
                <div class="form-row">
                    <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="confirm" value="1" required style="margin-top:4px;">
                        <span>我已了解注销后账号立即进入只读模式，30 天内可申请恢复，超过 30 天无法恢复。</span>
                    </label>
                </div>
                <button type="submit" class="btn btn-danger"
                        onclick="return confirm('确认注销账号？注销后账号会立即进入只读模式。');">注销账号</button>
            </form>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="alert alert-info">
        账号已注销，当前为只读模式。UID、个人主页和已有作品继续保留，但不能编辑资料、改密码、发布作品或使用创作者功能。
    </div>

    <div class="card" style="margin-top:24px;">
        <h2 class="section-title" style="margin-top:0;">注销信息</h2>
        <dl class="meta-list">
            <div class="meta-row">
                <dt>注销时间</dt>
                <dd><?= e($currentUser['cancelled_at']) ?></dd>
            </div>
            <div class="meta-row">
                <dt>恢复申请截止</dt>
                <dd><?= e($deadline ? $deadline->format('Y-m-d H:i') : '—') ?></dd>
            </div>
            <div class="meta-row">
                <dt>当前状态</dt>
                <dd>
                    <?php if ($windowOpen): ?>
                        <span class="badge badge-amber">30 天内可申请恢复</span>
                    <?php else: ?>
                        <span class="badge badge-danger">已超过 30 天，无法恢复</span>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>
    </div>

    <div class="card" style="margin-top:24px;">
        <h2 class="section-title" style="margin-top:0;">恢复申请</h2>

        <?php if (!$windowOpen): ?>
            <div class="alert alert-error" style="margin-bottom:0;">
                账号注销已经超过 30 天，无法再提交或通过恢复申请。账号将继续保持只读模式。
            </div>
        <?php elseif ($pending): ?>
            <div class="alert alert-info" style="margin-bottom:18px;">
                恢复申请已提交，等待管理员审核。
            </div>
            <dl class="meta-list">
                <div class="meta-row">
                    <dt>申请时间</dt>
                    <dd><?= e($currentUser['recovery_requested_at']) ?></dd>
                </div>
                <div class="meta-row">
                    <dt>补充说明</dt>
                    <dd style="white-space:pre-wrap;"><?= e($currentUser['recovery_reason'] ?: '（未填写）') ?></dd>
                </div>
            </dl>
        <?php else: ?>
            <?php if ($rejected): ?>
                <div class="alert alert-warning" style="margin-bottom:18px;">
                    上一次恢复申请未通过。
                    <?php if (!empty($currentUser['recovery_admin_note'])): ?>
                        <br>管理员备注：<?= e($currentUser['recovery_admin_note']) ?>
                    <?php endif; ?>
                    <?php if (!empty($currentUser['recovery_reviewed_at'])): ?>
                        <br>审核时间：<?= e($currentUser['recovery_reviewed_at']) ?>
                    <?php endif; ?>
                    <br>如果仍在可恢复期限内，可以补充说明后重新申请。
                </div>
            <?php endif; ?>
            <p class="text-muted">
                提交后需要管理员审核，审核通过后账号会恢复正常状态，UID、资料和作品都会保留。
                在管理员审核前，账号仍处于只读模式。
            </p>
            <form method="post" action="account.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request_recovery">
                <div class="form-row">
                    <label class="form-label" for="recovery-reason">补充说明 <span class="text-muted">（可选，最多 500 字）</span></label>
                    <textarea class="input" id="recovery-reason" name="recovery_reason" rows="4" maxlength="500"
                              placeholder="可以向管理员说明申请恢复的原因。"><?= e(old('recovery_reason')) ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">提交恢复申请</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-top:24px;">
        <div class="admin-actions">
            <a href="<?= e(url('user.php?uid=' . $userId)) ?>" class="btn btn-ghost">查看只读个人主页</a>
            <a href="<?= e(url('profile.php')) ?>" class="btn btn-ghost">查看只读账号资料</a>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
