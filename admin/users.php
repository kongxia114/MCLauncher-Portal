<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Models\User;

Auth::requireAdmin();
$myId = Auth::id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($id === $myId) {
        flash('error', '不能对自己执行该操作');
        redirect(url('admin/users.php'));
    }

    if ($action === 'toggle') {
        $target = User::find($id);
        if ($target && $target['role'] === 'admin' && (int) $target['status'] === 1
            && User::countActiveAdmins($id) < 1) {
            flash('error', '不能封禁最后一个可用管理员');
            redirect(url('admin/users.php'));
        }
        User::toggleStatus($id);
        flash('success', '用户状态已更新');
    } elseif ($action === 'delete') {
        // 不允许删除最后一个管理员
        $user = User::find($id);
        if ($user && $user['role'] === 'admin') {
            $count = (int) Database::connection()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($count <= 1) {
                flash('error', '不能删除唯一的管理员账号');
                redirect(url('admin/users.php'));
            }
        }
        User::delete($id);
        flash('success', '用户已删除');
    }
    redirect(url('admin/users.php'));
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
[$users, $total] = User::paginate($page, $perPage);
$totalPages = max(1, (int) ceil($total / $perPage));

$adminActive = 'users';
$pageTitle = '用户管理';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">用户管理</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<div class="card" style="overflow-x:auto;">
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>用户名</th>
                <th>昵称</th>
                <th>邮箱</th>
                <th>角色</th>
                <th>状态</th>
                <th>注册时间</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$users): ?>
                <tr><td colspan="8" style="text-align:center;padding:40px;opacity:.6;">暂无用户</td></tr>
            <?php endif; ?>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= (int) $u['id'] ?></td>
                    <td><a href="<?= e(url('admin/user_edit.php?uid=' . (int) $u['id'])) ?>"><?= e($u['username']) ?></a></td>
                    <td><?= e($u['nickname'] ?? '-') ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td>
                        <span class="badge <?= e(role_badge_class((string) $u['role'])) ?>">
                            <?= e(role_label((string) $u['role'])) ?>
                        </span>
                    </td>
                    <td>
                        <span class="badge <?= (int) $u['status'] === 1 ? 'badge-success' : 'badge-muted' ?>">
                            <?= (int) $u['status'] === 1 ? '启用' : '禁用' ?>
                        </span>
                    </td>
                    <td><?= e($u['created_at']) ?></td>
                    <td>
                        <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $u['id'])) ?>" class="btn btn-ghost btn-xs">编辑</a>
                        <?php if ((int) $u['id'] !== $myId): ?>
                            <form method="post" action="users.php" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn btn-ghost btn-xs">
                                    <?= (int) $u['status'] === 1 ? '禁用' : '启用' ?>
                                </button>
                            </form>
                            <form method="post" action="users.php" style="display:inline;" onsubmit="return confirm('确认删除该用户？此操作不可恢复。');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-xs">删除</button>
                            </form>
                        <?php else: ?>
                            <span style="opacity:.5;">（当前账号）</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a href="?page=<?= $i ?>" class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>
