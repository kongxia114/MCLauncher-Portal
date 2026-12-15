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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $nickname = trim((string) ($_POST['nickname'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $role = $isSelf ? 'admin' : (string) ($_POST['role'] ?? 'user');
        $status = $isSelf ? 1 : ((int) ($_POST['status'] ?? 1) === 1 ? 1 : 0);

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
        $wasActiveAdmin = $target['role'] === 'admin' && (int) $target['status'] === 1;
        $willBeActiveAdmin = $role === 'admin' && $status === 1;
        if ($wasActiveAdmin && !$willBeActiveAdmin && User::countActiveAdmins($uid) < 1) {
            $errors[] = '不能移除最后一个可用管理员；请先设置其他管理员';
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            with_input();
            redirect(url('admin/user_edit.php?uid=' . $uid));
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
        redirect(url('admin/user_edit.php?uid=' . $uid));
    }

    if ($action === 'toggle_status') {
        if ($isSelf) {
            flash('error', '不能封禁当前登录的账号');
            redirect(url('admin/user_edit.php?uid=' . $uid));
        }
        if ($target['role'] === 'admin' && (int) $target['status'] === 1
            && User::countActiveAdmins($uid) < 1) {
            flash('error', '不能封禁最后一个可用管理员');
            redirect(url('admin/user_edit.php?uid=' . $uid));
        }
        User::toggleStatus($uid);
        flash('success', (int) $target['status'] === 1 ? '账号已封禁' : '账号已解封');
        redirect(url('admin/user_edit.php?uid=' . $uid));
    }

    if ($action === 'reset_password') {
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        if (strlen($new) < 6) {
            flash('error', '新密码至少 6 位');
        } elseif ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致');
        } else {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => (int) config('security.password_cost', 12)]);
            User::updatePassword($uid, $hash);
            flash('success', '密码已重置');
        }
        redirect(url('admin/user_edit.php?uid=' . $uid));
    }

    flash('error', '未知操作');
    redirect(url('admin/user_edit.php?uid=' . $uid));
}

// 保存后重新读取，避免页面使用旧数据
$target = User::find($uid);

$formUsername = old('username', (string) $target['username']);
$formNickname = old('nickname', (string) ($target['nickname'] ?? ''));
$formEmail = old('email', (string) $target['email']);
$formBio = old('bio', (string) ($target['bio'] ?? ''));
$formRole = $isSelf ? 'admin' : old('role', (string) $target['role']);
$formStatus = $isSelf ? 1 : (int) old('status', (string) $target['status']);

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
            <span class="badge <?= (int) $target['status'] === 1 ? 'badge-success' : 'badge-danger' ?>">
                <?= (int) $target['status'] === 1 ? '正常' : '已封禁' ?>
            </span>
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

        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="edit-role">角色</label>
                <select class="input" id="edit-role" name="role" <?= $isSelf ? 'disabled' : '' ?>>
                    <option value="user" <?= $formRole === 'user' ? 'selected' : '' ?>>普通用户</option>
                    <option value="creator" <?= $formRole === 'creator' ? 'selected' : '' ?>>创作者</option>
                    <option value="admin" <?= $formRole === 'admin' ? 'selected' : '' ?>>管理员</option>
                </select>
            </div>
            <div class="form-row">
                <label class="form-label" for="edit-status">账号状态</label>
                <select class="input" id="edit-status" name="status" <?= $isSelf ? 'disabled' : '' ?>>
                    <option value="1" <?= $formStatus === 1 ? 'selected' : '' ?>>正常</option>
                    <option value="0" <?= $formStatus === 0 ? 'selected' : '' ?>>封禁</option>
                </select>
            </div>
        </div>
        <?php if ($isSelf): ?>
            <p class="form-hint">不能修改当前登录账号的角色或状态，避免把自己锁在后台外面。</p>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary" style="margin-top:16px;">保存账号资料</button>
    </form>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;">封禁 / 解封</h2>
    <p class="text-muted" style="margin-top:0;">
        <?= (int) $target['status'] === 1 ? '该账号当前正常。封禁后已登录会话会在下一次请求时失效。' : '该账号当前已封禁，解封后可以重新登录。' ?>
    </p>
    <?php if ($isSelf): ?>
        <p class="text-muted">不能封禁当前登录的账号。</p>
    <?php else: ?>
        <form method="post" action="user_edit.php?uid=<?= (int) $target['id'] ?>"
              onsubmit="return confirm('<?= (int) $target['status'] === 1 ? '确认封禁该账号？' : '确认解封该账号？' ?>');">
            <?= csrf_field() ?>
            <input type="hidden" name="uid" value="<?= (int) $target['id'] ?>">
            <input type="hidden" name="action" value="toggle_status">
            <button type="submit" class="btn <?= (int) $target['status'] === 1 ? 'btn-danger' : 'btn-primary' ?>">
                <?= (int) $target['status'] === 1 ? '封禁账号' : '解封账号' ?>
            </button>
        </form>
    <?php endif; ?>
</div>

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

<?php require __DIR__ . '/../partials/footer.php'; ?>
