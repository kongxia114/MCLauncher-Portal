<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Validator;
use App\Models\CreatorApiKey;
use App\Models\User;

Auth::requireAdmin();

$uid = max(0, (int) ($_GET['uid'] ?? $_POST['uid'] ?? 0));
$target = $uid > 0 ? User::find($uid) : null;
if (!$target) {
    flash('error', '找不到该用户');
    redirect(url('admin/users.php'));
}
$isSelf = $uid === (int) Auth::id();
$editUrl = url('admin/user_edit.php?uid=' . $uid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $nickname = trim((string) ($_POST['nickname'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $role = $isSelf ? (string) $target['role'] : (string) ($_POST['role'] ?? 'user');
        // 状态由封禁设置单独维护，保存资料时不改变封禁状态。
        $status = (int) $target['status'];

        $v = new Validator([
            'username' => $username,
            'nickname' => $nickname,
            'email' => $email,
            'bio' => $bio,
        ]);
        $v->required('username', '用户名')->min('username', 3, '用户名')->max('username', 20, '用户名')
          ->unique('username', 'users', 'username', '用户名', $uid);
        $v->required('nickname', '昵称')->min('nickname', 2, '昵称')->max('nickname', 30, '昵称');
        $v->required('email', '邮箱')->email('email', '邮箱')
          ->unique('email', 'users', 'email', '邮箱', $uid);
        $v->max('bio', 500, '个人介绍');

        $errors = [];
        foreach ($v->errors() as $errs) {
            foreach ($errs as $err) {
                $errors[] = $err;
            }
        }
        if (!in_array($role, ['admin', 'creator', 'user'], true)) {
            $errors[] = '角色不正确';
        }
        $wasActiveAdmin = $target['role'] === 'admin' && (int) $target['status'] === 1 && empty($target['cancelled_at']);
        $willBeActiveAdmin = $role === 'admin' && $status === 1 && empty($target['cancelled_at']);
        if ($wasActiveAdmin && !$willBeActiveAdmin && User::countActiveAdmins($uid) < 1) {
            $errors[] = '不能移除最后一个可用管理员；请先设置其他管理员';
        }
        if ($errors) {
            flash('error', implode('；', $errors));
            with_input();
            redirect($editUrl);
        }

        User::updateByAdmin($uid, $username, $nickname, $email, $bio, $role, $status);
        if ($target['role'] !== 'user' && $role === 'user') {
            try {
                CreatorApiKey::revokeForUser($uid, (int) Auth::id(), '账号角色已变更为普通用户');
            } catch (\Throwable $e) {
                logger('error', '降级用户时吊销创作者 API Key 失败', ['user_id' => $uid, 'error' => $e->getMessage()]);
            }
        }
        flash('success', '账号资料已保存');
        redirect($editUrl);
    }

    if ($action === 'ban') {
        if ($isSelf) {
            flash('error', '不能封禁当前登录的账号');
            redirect($editUrl);
        }
        $banType = (string) ($_POST['ban_type'] ?? '');
        $banReason = trim((string) ($_POST['ban_reason'] ?? ''));
        $banUntilInput = trim((string) ($_POST['ban_until'] ?? ''));
        $errors = [];
        if (mb_strlen($banReason) > 500) {
            $errors[] = '封禁原因不能超过 500 个字符';
        }
        $banUntil = null;
        if ($banType === 'temporary') {
            $parsed = null;
            foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
                $dt = \DateTimeImmutable::createFromFormat($format, $banUntilInput);
                if ($dt instanceof \DateTimeImmutable && $dt->format($format) === $banUntilInput) {
                    $parsed = $dt;
                    break;
                }
            }
            if ($banUntilInput === '') {
                $errors[] = '临时封禁必须填写解封时间';
            } elseif (!$parsed) {
                $errors[] = '解封时间格式无效';
            } elseif ($parsed->getTimestamp() <= time()) {
                $errors[] = '解封时间必须晚于当前时间';
            } else {
                $banUntil = $parsed->format('Y-m-d H:i:s');
            }
        } elseif ($banType !== 'permanent') {
            $errors[] = '请选择封禁类型';
        }

        $wasActiveAdmin = $target['role'] === 'admin' && (int) $target['status'] === 1 && empty($target['cancelled_at']);
        if ($wasActiveAdmin && $banType !== '' && User::countActiveAdmins($uid) < 1) {
            $errors[] = '不能封禁最后一个可用管理员';
        }
        if ($errors) {
            flash('error', implode('；', $errors));
            with_input();
            redirect($editUrl);
        }

        User::ban($uid, $banUntil, $banReason === '' ? null : $banReason);
        if ($banType === 'temporary' && $banUntil !== null) {
            flash('success', '账号已临时封禁至 ' . date('Y-m-d H:i', strtotime($banUntil)));
        } else {
            flash('success', '账号已永久封禁');
        }
        redirect($editUrl);
    }

    if ($action === 'unban') {
        if ($isSelf) {
            flash('error', '不能解除当前登录账号的封禁状态');
            redirect($editUrl);
        }
        User::unban($uid);
        flash('success', '账号已解除封禁，可以重新登录');
        redirect($editUrl);
    }

    if ($action === 'revoke_creator') {
        if ($target['role'] !== 'creator') {
            flash('error', '该用户当前不是创作者');
            redirect($editUrl);
        }
        if ($isSelf) {
            flash('error', '不能对当前登录账号执行该操作');
            redirect($editUrl);
        }
        User::setRole($uid, 'user');
        try {
            CreatorApiKey::revokeForUser($uid, (int) Auth::id(), '管理员撤销了创作者身份');
        } catch (\Throwable $e) {
            logger('error', '撤销创作者身份时吊销 API Key 失败', ['user_id' => $uid, 'error' => $e->getMessage()]);
        }
        flash('success', '创作者身份已撤销，创作者 API Key 已吊销；作品仍保留');
        redirect($editUrl);
    }

    if ($action === 'review_recovery') {
        $decision = (string) ($_POST['decision'] ?? '');
        $note = trim((string) ($_POST['recovery_admin_note'] ?? ''));
        if (empty($target['cancelled_at'])) {
            flash('error', '该账号当前没有注销');
        } elseif (!User::recoveryPending($target)) {
            flash('error', '该账号当前没有待审核的恢复申请');
        } elseif (!User::recoveryWindowOpen($target)) {
            flash('error', '账号注销已超过 30 天，无法再审核恢复申请');
        } elseif (mb_strlen($note) > 500) {
            flash('error', '管理员备注不能超过 500 个字符');
        } elseif ($decision === 'approve') {
            if (User::approveRecovery($uid, (int) Auth::id(), $note === '' ? null : $note)) {
                if ((int) $target['status'] !== 1) {
                    flash('success', '注销状态已解除，但账号仍处于封禁状态，请继续处理封禁');
                } else {
                    flash('success', '账号已恢复，用户将恢复正常状态');
                }
            } else {
                flash('error', '恢复账号失败，申请状态可能已变化');
            }
        } elseif ($decision === 'reject') {
            if (User::rejectRecovery($uid, (int) Auth::id(), $note === '' ? null : $note)) {
                flash('success', '恢复申请已拒绝，账号保持只读模式');
            } else {
                flash('error', '拒绝申请失败，申请状态可能已变化');
            }
        } else {
            flash('error', '未知的审核结果');
        }
        redirect($editUrl);
    }

    if ($action === 'delete') {
        if ($isSelf) {
            flash('error', '不能删除当前登录的账号');
            redirect($editUrl);
        }
        if ($target['role'] === 'admin' && User::countActiveAdmins($uid) < 1) {
            flash('error', '不能删除最后一个可用管理员');
            redirect($editUrl);
        }
        User::delete($uid);
        flash('success', '用户已删除');
        redirect(url('admin/users.php'));
    }

    flash('error', '未知操作');
    redirect($editUrl);
}

// 保存后重新读取，避免页面使用旧数据
$target = User::find($uid);
$isCancelled = !empty($target['cancelled_at']);
$isBanned = (int) $target['status'] !== 1;
$recoveryDeadline = User::recoveryDeadline($target);
$recoveryWindow = User::recoveryWindowOpen($target);
$recoveryPending = User::recoveryPending($target);
$recoveryRejected = $isCancelled
    && !empty($target['recovery_requested_at'])
    && !empty($target['recovery_reviewed_at']);

$formUsername = old('username', (string) $target['username']);
$formNickname = old('nickname', (string) ($target['nickname'] ?? ''));
$formEmail = old('email', (string) $target['email']);
$formBio = old('bio', (string) ($target['bio'] ?? ''));
$formRole = $isSelf ? (string) $target['role'] : old('role', (string) $target['role']);
$formBanReason = old('ban_reason', (string) ($target['ban_reason'] ?? ''));
$defaultBanUntil = '';
if (!empty($target['ban_until'])) {
    $banUntilTs = strtotime((string) $target['ban_until']);
    if ($banUntilTs !== false) {
        $defaultBanUntil = date('Y-m-d\TH:i', $banUntilTs);
    }
}
$formBanUntil = old('ban_until', $defaultBanUntil);
$formRecoveryNote = old('recovery_admin_note', '');

$adminActive = 'users';
$pageTitle = '编辑账号';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">编辑账号</h1>
    <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-ghost btn-sm">← 返回用户管理</a>
</div>

<div class="card user-admin-summary">
    <div class="user-admin-avatar">
        <img class="avatar avatar-lg" src="<?= e(user_avatar_url($target)) ?>" alt="<?= e($target['nickname'] ?: $target['username']) ?>">
    </div>
    <div class="user-admin-info">
        <h2 style="font-size:20px;margin:0 0 4px;"><?= e($target['nickname'] ?: $target['username']) ?></h2>
        <div class="text-muted">@<?= e($target['username']) ?> · ID <?= (int) $target['id'] ?></div>
        <div class="repo-meta" style="margin-top:8px;">
            <span class="badge <?= e(role_badge_class((string) $target['role'])) ?>">
                <?= e(role_label((string) $target['role'])) ?>
            </span>
            <?php if ($isCancelled): ?>
                <span class="badge badge-muted">已注销</span>
                <span class="badge badge-muted">只读模式</span>
                <?php if ($recoveryPending): ?>
                    <span class="badge badge-amber">恢复待审</span>
                <?php elseif (!$recoveryWindow): ?>
                    <span class="badge badge-danger">恢复期已过</span>
                <?php endif; ?>
            <?php elseif (!$isBanned): ?>
                <span class="badge badge-success">正常</span>
            <?php endif; ?>
            <?php if ($isBanned): ?>
                <span class="badge badge-danger" title="<?= e(($target['ban_reason'] ?? '') !== '' ? '原因：' . $target['ban_reason'] : '账号已封禁') ?>">封禁中</span>
            <?php endif; ?>
            <span>注册于 <?= e($target['created_at']) ?></span>
        </div>
    </div>
    <div class="user-admin-actions">
        <a href="<?= e(url('user.php?uid=' . (int) $target['id'])) ?>" class="btn btn-ghost btn-sm">查看主页</a>
    </div>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;">账号资料</h2>
    <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
        <input type="hidden" name="action" value="save">

        <div class="form-row">
            <label class="form-label" for="edit-username">用户名</label>
            <input class="input" id="edit-username" type="text" name="username" maxlength="20"
                   value="<?= e($formUsername) ?>" required>
            <p class="form-hint">用户可以用用户名或邮箱登录；修改后旧用户名不再可用。</p>
        </div>

        <div class="form-row">
            <label class="form-label" for="edit-nickname">昵称</label>
            <input class="input" id="edit-nickname" type="text" name="nickname" maxlength="30"
                   value="<?= e($formNickname) ?>" required>
        </div>

        <div class="form-row">
            <label class="form-label" for="edit-email">邮箱</label>
            <input class="input" id="edit-email" type="email" name="email"
                   value="<?= e($formEmail) ?>" required>
        </div>

        <div class="form-row">
            <label class="form-label" for="edit-bio">个人介绍</label>
            <textarea class="input" id="edit-bio" name="bio" rows="5" maxlength="500"
                      placeholder="最多 500 个字符，会显示在公开个人主页"><?= e($formBio) ?></textarea>
        </div>

        <div class="form-row">
            <label class="form-label" for="edit-role">角色</label>
            <select class="input" id="edit-role" name="role" <?= $isSelf ? 'disabled' : '' ?>>
                <option value="user" <?= $formRole === 'user' ? 'selected' : '' ?>>普通用户</option>
                <option value="creator" <?= $formRole === 'creator' ? 'selected' : '' ?>>创作者</option>
                <option value="admin" <?= $formRole === 'admin' ? 'selected' : '' ?>>管理员</option>
            </select>
            <?php if ($isSelf): ?>
                <p class="form-hint">不能修改当前登录账号的角色或状态，避免把自己锁在后台外面。</p>
            <?php else: ?>
                <p class="form-hint">角色降为普通用户时会自动吊销创作者 API Key；封禁状态请在下方「封禁设置」中修改。</p>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary" style="margin-top:16px;">保存账号资料</button>
    </form>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;">封禁设置</h2>
    <?php if ($isSelf): ?>
        <p class="text-muted">不能封禁当前登录的账号。</p>
    <?php else: ?>
        <?php if ($isBanned): ?>
            <p class="text-muted" style="margin-top:0;">
                <?php if (!empty($target['ban_until'])): ?>
                    当前为临时封禁，解封时间：<strong><?= e($target['ban_until']) ?></strong>。
                <?php else: ?>
                    当前为永久封禁。
                <?php endif; ?>
                <?php if (!empty($target['ban_reason'])): ?>
                    原因：<?= e($target['ban_reason']) ?>。
                <?php endif; ?>
            </p>
            <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>"
                  onsubmit="return confirm('确认解除该账号的封禁？');" style="margin-bottom:18px;">
                <?= csrf_field() ?>
                <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
                <input type="hidden" name="action" value="unban">
                <button type="submit" class="btn btn-primary">解除封禁</button>
            </form>
        <?php else: ?>
            <p class="text-muted" style="margin-top:0;">该账号当前正常。封禁后已登录会话会在下一次请求时失效。</p>
        <?php endif; ?>

        <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>" class="form"
              onsubmit="return confirm('确认提交封禁设置？');">
            <?= csrf_field() ?>
            <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
            <input type="hidden" name="action" value="ban">
            <div class="form-row">
                <label class="form-label" for="ban-reason">封禁原因 <span class="text-muted">（可选，最多 500 字）</span></label>
                <textarea class="input" id="ban-reason" name="ban_reason" rows="2" maxlength="500"
                          placeholder="被封账号登录时会看到这段原因。"><?= e($formBanReason) ?></textarea>
            </div>
            <div class="form-row">
                <label class="form-label" for="ban-until">临时封禁到期时间</label>
                <input class="input" id="ban-until" type="datetime-local" name="ban_until"
                       value="<?= e($formBanUntil) ?>" min="<?= e(date('Y-m-d\TH:i')) ?>">
                <p class="form-hint">留空不能用于临时封禁；临时封禁到期后会自动解除。不需要到期时间时请使用「永久封禁」。</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button type="submit" name="ban_type" value="temporary" class="btn btn-danger">临时封禁</button>
                <button type="submit" name="ban_type" value="permanent" class="btn btn-danger">永久封禁</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php if ($target['role'] === 'creator' && !$isSelf): ?>
    <div class="card" style="margin-top:24px;">
        <h2 class="section-title" style="margin-top:0;">创作者身份</h2>
        <p class="text-muted" style="margin-top:0;">
            撤销后账号会变为普通用户，并立即吊销创作者 API Key；已发布作品、公开作品页和下载项仍保留。
        </p>
        <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>"
              onsubmit="return confirm('确认撤销该用户的创作者身份？');">
            <?= csrf_field() ?>
            <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
            <input type="hidden" name="action" value="revoke_creator">
            <button type="submit" class="btn btn-danger">撤销创作者身份</button>
        </form>
    </div>
<?php endif; ?>

<?php if ($isCancelled): ?>
    <div class="card" style="margin-top:24px;">
        <h2 class="section-title" style="margin-top:0;">账号注销与恢复</h2>
        <dl class="meta-list">
            <div class="meta-row">
                <dt>注销时间</dt>
                <dd><?= e($target['cancelled_at']) ?></dd>
            </div>
            <div class="meta-row">
                <dt>恢复申请截止</dt>
                <dd><?= e($recoveryDeadline ? $recoveryDeadline->format('Y-m-d H:i') : '—') ?></dd>
            </div>
            <div class="meta-row">
                <dt>当前状态</dt>
                <dd>
                    <?php if ($recoveryPending): ?>
                        <span class="badge badge-amber">恢复申请待审核</span>
                    <?php elseif ($recoveryRejected): ?>
                        <span class="badge badge-danger">恢复申请未通过</span>
                    <?php elseif (!$recoveryWindow): ?>
                        <span class="badge badge-danger">已超过 30 天，无法恢复</span>
                    <?php else: ?>
                        <span class="badge badge-muted">只读模式，可提交恢复申请</span>
                    <?php endif; ?>
                </dd>
            </div>
            <?php if (!empty($target['recovery_requested_at'])): ?>
                <div class="meta-row">
                    <dt>申请时间</dt>
                    <dd><?= e($target['recovery_requested_at']) ?></dd>
                </div>
            <?php endif; ?>
            <?php if (!empty($target['recovery_reason'])): ?>
                <div class="meta-row">
                    <dt>用户说明</dt>
                    <dd style="white-space:pre-wrap;"><?= e($target['recovery_reason']) ?></dd>
                </div>
            <?php endif; ?>
            <?php if (!empty($target['recovery_reviewed_at'])): ?>
                <div class="meta-row">
                    <dt>审核时间</dt>
                    <dd><?= e($target['recovery_reviewed_at']) ?></dd>
                </div>
            <?php endif; ?>
            <?php if (!empty($target['recovery_admin_note'])): ?>
                <div class="meta-row">
                    <dt>管理员备注</dt>
                    <dd style="white-space:pre-wrap;"><?= e($target['recovery_admin_note']) ?></dd>
                </div>
            <?php endif; ?>
        </dl>

        <?php if ($recoveryPending && $recoveryWindow): ?>
            <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
                <input type="hidden" name="action" value="review_recovery">
                <div class="form-row">
                    <label class="form-label" for="recovery-admin-note">审核备注 <span class="text-muted">（用户可见，可选）</span></label>
                    <textarea class="input" id="recovery-admin-note" name="recovery_admin_note" rows="2" maxlength="500"><?= e($formRecoveryNote) ?></textarea>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button type="submit" name="decision" value="approve" class="btn btn-primary">通过恢复</button>
                    <button type="submit" name="decision" value="reject" class="btn btn-ghost">拒绝申请</button>
                </div>
            </form>
        <?php elseif ($recoveryPending && !$recoveryWindow): ?>
            <div class="alert alert-warning" style="margin-bottom:0;">
                注销已超过 30 天，虽然还有一条未处理的恢复申请，但已不能通过恢复。
            </div>
        <?php elseif (!$recoveryPending && !$recoveryWindow): ?>
            <p class="text-muted" style="margin-bottom:0;">已超过 30 天，无法恢复。</p>
        <?php elseif (!$recoveryPending && !$recoveryRejected): ?>
            <p class="text-muted" style="margin-bottom:0;">用户尚未提交恢复申请。用户可在注销后 30 天内从账号页面提交。</p>
        <?php elseif (!$recoveryPending && $recoveryRejected): ?>
            <p class="text-muted" style="margin-bottom:0;">恢复申请已被拒绝，用户可以重新提交申请。</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;">重置密码</h2>
    <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
        <input type="hidden" name="action" value="reset_password">
        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="admin-new-password">新密码</label>
                <input class="input" id="admin-new-password" type="password" name="new_password" required>
            </div>
            <div class="form-row">
                <label class="form-label" for="admin-new-password2">确认新密码</label>
                <input class="input" id="admin-new-password2" type="password" name="new_password_confirm" required>
            </div>
        </div>
        <button type="submit" class="btn btn-ghost" style="margin-top:8px;">重置密码</button>
    </form>
</div>

<?php if (!$isSelf): ?>
    <div class="card" style="margin-top:24px;">
        <h2 class="section-title" style="margin-top:0;">删除账号</h2>
        <p class="text-muted" style="margin-top:0;">
            删除后用户记录会被移除；该账号的创作者申请、API Key 也会一并清理。此操作不可恢复。
        </p>
        <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>"
              onsubmit="return confirm('确认永久删除该账号？此操作不可恢复。');">
            <?= csrf_field() ?>
            <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="btn btn-danger">删除账号</button>
        </form>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>
