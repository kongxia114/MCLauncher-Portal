<?php
/**
 * 基本功能：账号注册模式 + 邀请码管理。
 * （验证码、JSON API Key、同步密钥等安全项目已拆到 admin/security.php）
 */
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\InviteCode;

Auth::requireAdmin();

$modes = [
    'open'   => ['开放注册', '任何人都可以自由注册（仍受同一 IP 频率限制）。'],
    'invite' => ['邀请制注册', '必须填写有效邀请码才能注册，每个邀请码只能使用一次。'],
    'closed' => ['关闭注册', '任何人都无法注册新账号，已有账号可正常登录。'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_mode') {
        $mode = (string) ($_POST['register_mode'] ?? 'open');
        if (!isset($modes[$mode])) {
            $mode = 'open';
        }
        set_setting('register_mode', $mode);
        flash('success', '注册设置已保存：' . $modes[$mode][0]);
    } elseif ($action === 'create_invites') {
        $count = (int) ($_POST['count'] ?? 5);
        $codes = InviteCode::createMany($count, Auth::id());
        flash('success', '已生成 ' . count($codes) . ' 个邀请码：' . implode('  ', $codes));
    } elseif ($action === 'delete_invite') {
        InviteCode::delete((int) ($_POST['id'] ?? 0));
        flash('success', '邀请码已删除');
    }
    redirect(url('admin/basic.php'));
}

$current = setting('register_mode', 'open');
$codes   = InviteCode::all();
$unused  = InviteCode::countUnused();

$adminActive = 'basic';
$pageTitle = '基本功能';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">基本功能</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<div class="card" style="margin-bottom:16px;">
    <h2 class="card-title">账号注册</h2>
    <form method="post" action="basic.php" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_mode">

        <div class="radio-group">
            <?php foreach ($modes as $value => $info): ?>
                <label class="radio-item">
                    <input type="radio" name="register_mode" value="<?= e($value) ?>" <?= $current === $value ? 'checked' : '' ?>>
                    <span class="radio-body">
                        <strong><?= e($info[0]) ?></strong>
                        <span class="help-text"><?= e($info[1]) ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>

        <div>
            <button type="submit" class="btn btn-primary">保存设置</button>
        </div>
    </form>
</div>

<div class="card">
    <h2 class="card-title">邀请码（未使用 <?= (int) $unused ?> 个）</h2>

    <form method="post" action="basic.php" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_invites">
        <label class="form-label" for="invite-count">生成数量</label>
        <input class="input" id="invite-count" type="number" name="count" value="5" min="1" max="50">
        <button type="submit" class="btn btn-primary">生成邀请码</button>
    </form>
    <p class="help-text" style="margin:8px 0 16px;">
        邀请码为 12 位纯随机字符（随机数生成器产生，不含容易混淆的 0/O/1/I），每个只能使用一次。
        使用邀请制时，把邀请码发给要邀请的人即可。
    </p>

    <?php if (!$codes): ?>
        <p class="text-muted">还没有邀请码，点击上方按钮生成。</p>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>邀请码</th>
                        <th>状态</th>
                        <th>创建时间</th>
                        <th>使用者</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($codes as $c): ?>
                        <tr>
                            <td><code class="code-text"><?= e($c['code']) ?></code></td>
                            <td>
                                <?php if ($c['used_by'] === null): ?>
                                    <span class="badge badge-success">未使用</span>
                                <?php else: ?>
                                    <span class="badge badge-muted">已使用</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($c['created_at']) ?></td>
                            <td>
                                <?php if ($c['used_by'] !== null): ?>
                                    <a href="<?= e(url('user.php?uid=' . (int) $c['used_by'])) ?>">#<?= (int) $c['used_by'] ?></a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="basic.php" onsubmit="return confirm('确认删除该邀请码？');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_invite">
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs">删除</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
