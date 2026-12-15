<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\Program;
use App\Models\ProgramVersion;

Auth::requireCreator();
$isAdmin = Auth::isAdmin();
$ownerId = (int) Auth::id();
$adminActive = 'programs';

$programId = max(0, (int) ($_GET['program'] ?? $_POST['program_id'] ?? 0));
$program = $programId > 0 ? Program::find($programId) : null;
if (!$program) {
    flash('error', '找不到该程序');
    redirect(url('admin/programs.php'));
}
if (!$isAdmin && (int) $program['created_by'] !== $ownerId) {
    flash('error', '只能管理自己的作品');
    redirect(url('admin/programs.php'));
}

$editing = null;
$editingId = max(0, (int) ($_GET['edit'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        $targetVersion = $deleteId > 0 ? ProgramVersion::find($deleteId) : null;
        if (!$targetVersion || (int) $targetVersion['program_id'] !== $programId) {
            flash('error', '找不到该版本');
            redirect(url('admin/versions.php?program=' . $programId));
        }
        ProgramVersion::delete($deleteId);
        flash('success', '版本及其下载项已删除');
        redirect(url('admin/versions.php?program=' . $programId));
    }

    if ($action === 'save') {
        $id = max(0, (int) ($_POST['id'] ?? 0));
        $version = trim((string) ($_POST['version'] ?? ''));
        $title = trim((string) ($_POST['title'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $channel = (string) ($_POST['channel'] ?? 'stable');
        $releasedAt = trim((string) ($_POST['released_at'] ?? ''));
        $published = isset($_POST['is_published']);

        if ($id > 0) {
            $existingVersion = ProgramVersion::find($id);
            if (!$existingVersion || (int) $existingVersion['program_id'] !== $programId) {
                flash('error', '找不到该版本');
                redirect(url('admin/versions.php?program=' . $programId));
            }
        }

        $errors = [];
        if ($version === '') {
            $errors[] = '请填写版本号';
        } elseif (mb_strlen($version) > 80) {
            $errors[] = '版本号不能超过 80 个字符';
        } elseif (ProgramVersion::findDuplicate($programId, $version, $id)) {
            $errors[] = '该程序的这个版本已经存在';
        }
        if (mb_strlen($title) > 150) {
            $errors[] = '版本标题不能超过 150 个字符';
        }
        if ($channel !== 'stable' && $channel !== 'beta') {
            $channel = 'stable';
        }
        if ($releasedAt !== '') {
            $date = \DateTime::createFromFormat('Y-m-d', $releasedAt);
            if (!$date || $date->format('Y-m-d') !== $releasedAt) {
                $errors[] = '发布日期必须是 YYYY-MM-DD 格式';
            }
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            with_input();
            redirect(url('admin/versions.php?program=' . $programId . ($id > 0 ? '&edit=' . $id : '')));
        }

        ProgramVersion::save($id > 0 ? $id : null, $programId, $version, $title, $notes, $channel,
                             $releasedAt === '' ? null : $releasedAt, $published);
        flash('success', '版本已保存');
        redirect(url('admin/versions.php?program=' . $programId));
    }

    flash('error', '未知操作');
    redirect(url('admin/versions.php?program=' . $programId));
}

if ($editingId > 0) {
    $editing = ProgramVersion::find($editingId);
    if (!$editing || (int) $editing['program_id'] !== $programId) {
        flash('error', '找不到该版本');
        redirect(url('admin/versions.php?program=' . $programId));
    }
}

$versions = ProgramVersion::byProgram($programId, false);
$formVersion = old('version', (string) ($editing['version'] ?? ''));
$formTitle = old('title', (string) ($editing['title'] ?? ''));
$formNotes = old('notes', (string) ($editing['notes'] ?? ''));
$formChannel = old('channel', (string) ($editing['channel'] ?? 'stable'));
$formReleased = old('released_at', (string) ($editing['released_at'] ?? ''));
$formPublished = $editing ? (int) $editing['is_published'] === 1 : true;

$pageTitle = '版本管理';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title"><?= e($program['name']) ?> — 版本管理</h1>
    <a href="<?= e(url('admin/programs.php')) ?>" class="btn btn-ghost btn-sm">← 返回程序管理</a>
</div>

<p class="text-muted" style="margin:-8px 0 20px;">
    先添加版本，再进入下载项配置各平台的仓库路径。前台详情页固定展示 Windows x64 / Windows ARM64 / Linux x64 / Linux ARM64，缺少的显示为灰色按钮。
</p>

<div class="card" style="overflow-x:auto;">
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>版本</th>
                <th>标题</th>
                <th>渠道</th>
                <th>发布日期</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$versions): ?>
                <tr><td colspan="7" style="text-align:center;padding:40px;opacity:.6;">还没有版本，请在下方添加</td></tr>
            <?php endif; ?>
            <?php foreach ($versions as $v): ?>
                <tr>
                    <td><?= (int) $v['id'] ?></td>
                    <td><code><?= e($v['version']) ?></code></td>
                    <td><?= e($v['title'] ?: '-') ?></td>
                    <td><?= e($v['channel'] === 'beta' ? '测试版' : '正式版') ?></td>
                    <td><?= e($v['released_at'] ?: '-') ?></td>
                    <td>
                        <span class="badge <?= (int) $v['is_published'] === 1 ? 'badge-success' : 'badge-muted' ?>">
                            <?= (int) $v['is_published'] === 1 ? '已发布' : '未发布' ?>
                        </span>
                    </td>
                    <td>
                        <a href="<?= e(url('admin/assets.php?version=' . (int) $v['id'])) ?>" class="btn btn-ghost btn-xs">下载项</a>
                        <a href="<?= e(url('admin/versions.php?program=' . $programId . '&edit=' . (int) $v['id'])) ?>" class="btn btn-ghost btn-xs">编辑</a>
                        <form method="post" action="versions.php?program=<?= $programId ?>" style="display:inline;" onsubmit="return confirm('确认删除该版本？其下载项也会删除。');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="program_id" value="<?= $programId ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-xs">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;"><?= $editing ? '编辑版本' : '添加版本' ?></h2>
    <form method="post" action="versions.php?program=<?= $programId ?>" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="program_id" value="<?= $programId ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row">
            <label class="form-label" for="version-number">版本号</label>
            <input class="input" id="version-number" type="text" name="version" maxlength="80"
                   value="<?= e($formVersion) ?>" placeholder="例如：5.2.5" required>
        </div>

        <div class="form-row">
            <label class="form-label" for="version-title">版本标题</label>
            <input class="input" id="version-title" type="text" name="title" maxlength="150"
                   value="<?= e($formTitle) ?>" placeholder="可选，例如：正式版">
        </div>

        <div class="form-row">
            <label class="form-label" for="version-notes">更新内容</label>
            <textarea class="input" id="version-notes" name="notes" rows="5"
                      placeholder="支持 Markdown：## 标题、- 列表、**粗体**、`代码`、[链接](https://example.com)"><?= e($formNotes) ?></textarea>
        </div>

        <div class="form-row">
            <label class="form-label" for="version-channel">渠道</label>
            <select class="input" id="version-channel" name="channel">
                <option value="stable" <?= $formChannel === 'stable' ? 'selected' : '' ?>>正式版</option>
                <option value="beta" <?= $formChannel === 'beta' ? 'selected' : '' ?>>测试版</option>
            </select>
        </div>

        <div class="form-row">
            <label class="form-label" for="version-date">发布日期</label>
            <input class="input" id="version-date" type="date" name="released_at" value="<?= e($formReleased) ?>">
        </div>

        <div class="form-row">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" name="is_published" value="1" <?= $formPublished ? 'checked' : '' ?>>
                <span>在前台展示该版本</span>
            </label>
        </div>

        <div style="display:flex;gap:10px;margin-top:16px;">
            <button type="submit" class="btn btn-primary"><?= $editing ? '保存修改' : '添加版本' ?></button>
            <?php if ($editing): ?>
                <a href="<?= e(url('admin/versions.php?program=' . $programId)) ?>" class="btn btn-ghost">取消编辑</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
