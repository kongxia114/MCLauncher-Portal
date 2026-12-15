<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Validator;
use App\Models\User;

Auth::requireLogin();
$currentUser = Auth::user();
$isReadOnly = Auth::isReadOnly();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    if (Auth::isReadOnly()) {
        flash('info', '账号已注销，当前为只读模式，无法修改内容。');
        redirect(url('account.php'));
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $v = new Validator($_POST);
        $v->required('nickname', '昵称')->min('nickname', 2, '昵称')->max('nickname', 30, '昵称');
        $v->required('email', '邮箱')->email('email', '邮箱')
          ->unique('email', 'users', 'email', '邮箱', (int) $currentUser['id']);
        $v->max('bio', 500, '个人介绍');
        if ($v->fails()) {
            foreach ($v->errors() as $errs) {
                foreach ($errs as $err) {
                    flash('error', $err);
                }
            }
        } else {
            User::updateProfile(
                (int) $currentUser['id'],
                trim($_POST['nickname']),
                trim($_POST['email']),
                trim((string) ($_POST['bio'] ?? ''))
            );
            flash('success', '资料已更新');
        }
        redirect(url('profile.php'));
    }

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        $pdo = \App\Core\Database::connection();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([$currentUser['id']]);
        $hash = $stmt->fetchColumn();

        if (!password_verify($current, $hash)) {
            flash('error', '当前密码不正确');
        } elseif (strlen($new) < 6) {
            flash('error', '新密码至少 6 位');
        } elseif ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致');
        } else {
            $newHash = password_hash($new, PASSWORD_BCRYPT, ['cost' => (int) config('security.password_cost', 12)]);
            User::updatePassword((int) $currentUser['id'], $newHash);
            flash('success', '密码已修改');
        }
        redirect(url('profile.php'));
    }

    if ($action === 'avatar') {
        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            flash('error', '请选择要上传的图片');
            redirect(url('profile.php'));
        }
        $file = $_FILES['avatar'];
        $maxSize = (int) config('upload.max_size', 2 * 1024 * 1024);
        $allowed = config('upload.allowed_mime', []);
        if ($file['size'] > $maxSize) {
            flash('error', '图片过大');
            redirect(url('profile.php'));
        }
        // 用 finfo 校验真实 MIME，防止伪造后缀
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, $allowed, true)) {
            flash('error', '仅支持 JPG / PNG / WEBP / GIF 图片');
            redirect(url('profile.php'));
        }
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? 'jpg';
        $dir = rtrim(config('upload.dir'), '/\\');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = 'avatar_' . $currentUser['id'] . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        if (move_uploaded_file($file['tmp_name'], $dest)) {
            // 删除旧头像
            $old = $currentUser['avatar'];
            if ($old && is_file(base_path($old))) {
                @unlink(base_path($old));
            }
            $relative = 'uploads/' . $name;
            User::updateAvatar((int) $currentUser['id'], $relative);
            flash('success', '头像已更新');
        } else {
            flash('error', '头像上传失败，请检查目录权限');
        }
        redirect(url('profile.php'));
    }
}

// 重新读取最新资料
$currentUser = Auth::user();
$isReadOnly = Auth::isReadOnly();
$recoveryDeadline = User::recoveryDeadline($currentUser);
$pageTitle = '个人资料';
require __DIR__ . '/partials/header.php';
?>

<?php if ($isReadOnly): ?>
    <div class="alert alert-info">
        账号已注销，当前为只读模式。
        <?php if (!empty($currentUser['cancelled_at'])): ?>
            注销时间：<?= e($currentUser['cancelled_at']) ?>；
            恢复申请截止：<?= e($recoveryDeadline ? $recoveryDeadline->format('Y-m-d H:i') : '—') ?>。
        <?php endif; ?>
        <?php if (User::recoveryWindowOpen($currentUser)): ?>
            <a href="<?= e(url('account.php')) ?>">前往申请恢复 →</a>
        <?php else: ?>
            已超过 30 天，无法恢复。
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="profile-layout">
    <div class="card profile-side">
        <div class="avatar-box">
            <img src="<?= e(user_avatar_url($currentUser)) ?>" alt="avatar" class="avatar-img">
        </div>
        <h2 class="profile-name"><?= e($currentUser['nickname'] ?? $currentUser['username']) ?></h2>
        <p class="profile-meta">@<?= e($currentUser['username']) ?></p>
        <p class="profile-meta">角色：<?= e(role_label($currentUser['role'])) ?></p>

        <?php if ($isReadOnly): ?>
            <a href="<?= e(url('account.php')) ?>" class="btn btn-primary btn-block" style="margin-top:14px;">恢复申请 / 注销状态</a>
        <?php elseif ($currentUser['role'] === 'admin'): ?>
            <a href="<?= e(url('admin.php')) ?>" class="btn btn-ghost btn-block" style="margin-top:14px;">进入管理后台</a>
        <?php elseif ($currentUser['role'] === 'creator'): ?>
            <a href="<?= e(url('creator.php')) ?>" class="btn btn-ghost btn-block" style="margin-top:14px;">进入创作中心</a>
        <?php else: ?>
            <a href="<?= e(url('creator.php')) ?>" class="btn btn-ghost btn-block" style="margin-top:14px;">申请成为创作者</a>
        <?php endif; ?>
        <a href="<?= e(url('works.php?uid=' . (int) $currentUser['id'])) ?>" class="btn btn-ghost btn-block" style="margin-top:8px;">查看我的作品页</a>
        <?php if (!$isReadOnly): ?>
            <a href="<?= e(url('account.php')) ?>" class="btn btn-ghost btn-block" style="margin-top:8px;">账号注销</a>
        <?php endif; ?>

        <?php if (!$isReadOnly): ?>
            <form method="post" action="profile.php" class="form" enctype="multipart/form-data" style="margin-top:20px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="avatar">
                <label class="form-label">更换头像</label>
                <input class="input" type="file" name="avatar" accept="image/*">
                <button type="submit" class="btn btn-ghost btn-block" style="margin-top:10px;">上传头像</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="profile-main">
        <?php if ($isReadOnly): ?>
            <div class="card" style="margin-bottom:24px;">
                <h2 class="card-title">只读资料</h2>
                <p class="text-muted" style="margin-top:0;">账号已注销，以下资料仅可查看，不能修改、改密码或上传头像。</p>
                <dl class="meta-list">
                    <div class="meta-row">
                        <dt>昵称</dt>
                        <dd><?= e($currentUser['nickname'] ?? '—') ?></dd>
                    </div>
                    <div class="meta-row">
                        <dt>邮箱</dt>
                        <dd><?= e($currentUser['email'] ?? '—') ?></dd>
                    </div>
                    <div class="meta-row">
                        <dt>个人介绍</dt>
                        <dd style="white-space:pre-wrap;"><?= e($currentUser['bio'] ?: '（未填写）') ?></dd>
                    </div>
                    <div class="meta-row">
                        <dt>注销时间</dt>
                        <dd><?= e($currentUser['cancelled_at'] ?? '—') ?></dd>
                    </div>
                    <div class="meta-row">
                        <dt>恢复申请截止</dt>
                        <dd><?= e($recoveryDeadline ? $recoveryDeadline->format('Y-m-d H:i') : '—') ?></dd>
                    </div>
                </dl>
                <a href="<?= e(url('account.php')) ?>" class="btn btn-primary" style="margin-top:12px;">查看账号注销 / 恢复</a>
            </div>
            <div class="card">
                <h2 class="card-title" style="margin-top:0;">公开主页</h2>
                <p class="text-muted" style="margin:0 0 10px;">UID、个人主页和已发布作品继续保持可见。</p>
                <a href="<?= e(url('user.php?uid=' . (int) $currentUser['id'])) ?>" class="btn btn-ghost">查看我的公开主页</a>
            </div>
        <?php else: ?>
            <div class="card" style="margin-bottom:24px;">
                <h2 class="card-title">基本资料</h2>
                <form method="post" action="profile.php" class="form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="form-row">
                        <label class="form-label">昵称</label>
                        <input class="input" type="text" name="nickname" value="<?= e($currentUser['nickname'] ?? '') ?>" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">邮箱</label>
                        <input class="input" type="email" name="email" value="<?= e($currentUser['email'] ?? '') ?>" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">个人介绍</label>
                        <textarea class="input" name="bio" rows="4" maxlength="500" placeholder="介绍一下自己（最多 500 字）"><?= e($currentUser['bio'] ?? '') ?></textarea>
                        <p class="form-hint">最多 500 个字符，会显示在公开个人主页。</p>
                    </div>
                    <button type="submit" class="btn btn-primary">保存资料</button>
                </form>
            </div>

            <div class="card">
                <h2 class="card-title">修改密码</h2>
                <form method="post" action="profile.php" class="form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <div class="form-row">
                        <label class="form-label">当前密码</label>
                        <input class="input" type="password" name="current_password" required>
                    </div>
                    <div class="form-grid">
                        <div class="form-row">
                            <label class="form-label">新密码</label>
                            <input class="input" type="password" name="new_password" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label">确认新密码</label>
                            <input class="input" type="password" name="new_password_confirm" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">修改密码</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
