<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Models\User;

Auth::requireAdmin();
$myId = Auth::id();

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$filter = (string) ($_GET['filter'] ?? '');
if ($filter !== 'recovery') {
    $filter = '';
}
$pendingRecoveries = User::countPendingRecoveries();
if ($filter === 'recovery') {
    [$users, $total] = User::paginatePendingRecoveries($page, $perPage);
} else {
    [$users, $total] = User::paginate($page, $perPage);
}
$totalPages = max(1, (int) ceil($total / $perPage));
$pageBase = 'admin/users.php?' . ($filter === 'recovery' ? 'filter=recovery&' : '');

$adminActive = 'users';
$pageTitle = '用户管理';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">用户管理</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<div class="admin-actions" style="margin-bottom:16px;">
    <a href="<?= e(url('admin/users.php')) ?>" class="btn <?= $filter === '' ? 'btn-primary' : 'btn-ghost' ?> btn-sm">全部用户</a>
    <a href="<?= e(url('admin/users.php?filter=recovery')) ?>" class="btn <?= $filter === 'recovery' ? 'btn-primary' : 'btn-ghost' ?> btn-sm">
        恢复申请（<?= $pendingRecoveries ?>）
    </a>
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
                <tr>
                    <td colspan="8" style="text-align:center;padding:40px;opacity:.6;">
                        <?= $filter === 'recovery' ? '暂无待审核的恢复申请' : '暂无用户' ?>
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($users as $u): ?>
                <?php
                $isCancelled = !empty($u['cancelled_at']);
                $isBanned = (int) $u['status'] !== 1;
                $isPendingRecovery = $isCancelled
                    && !empty($u['recovery_requested_at'])
                    && empty($u['recovery_reviewed_at']);
                $statusTitle = '';
                if ($isBanned) {
                    $statusTitle = '已封禁';
                    if (!empty($u['ban_until'])) {
                        $statusTitle .= '，解封时间：' . $u['ban_until'];
                    }
                    if (!empty($u['ban_reason'])) {
                        $statusTitle .= '，原因：' . $u['ban_reason'];
                    }
                }
                ?>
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
                        <?php if ($isCancelled): ?>
                            <span class="badge badge-muted">已注销</span>
                            <?php if ($isPendingRecovery): ?>
                                <span class="badge badge-amber">恢复待审</span>
                            <?php endif; ?>
                        <?php elseif (!$isBanned): ?>
                            <span class="badge badge-success">启用</span>
                        <?php endif; ?>
                        <?php if ($isBanned): ?>
                            <span class="badge badge-danger" title="<?= e($statusTitle) ?>">封禁中</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($u['created_at']) ?></td>
                    <td>
                        <a href="<?= e(url('admin/user_edit.php?uid=' . (int) $u['id'])) ?>" class="btn btn-ghost btn-xs">编辑</a>
                        <?php if ((int) $u['id'] === $myId): ?>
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
            <a href="<?= e(url($pageBase . 'page=' . $i)) ?>" class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>
