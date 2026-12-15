<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\Program;

Auth::requireCreator();
$isAdmin = Auth::isAdmin();
$ownerId = (int) Auth::id();
$adminActive = 'programs';
$noun = $isAdmin ? '程序' : '作品';

$editing = null;
$editingId = max(0, (int) ($_GET['edit'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        $target = $deleteId > 0 ? Program::find($deleteId) : null;
        if (!$target) {
            flash('error', '找不到该' . $noun);
            redirect(url('admin/programs.php'));
        }
        if (!$isAdmin && (int) $target['created_by'] !== $ownerId) {
            flash('error', '只能操作自己的作品');
            redirect(url('admin/programs.php'));
        }
        Program::delete($deleteId);
        flash('success', $noun . '及其版本、下载项已删除');
        redirect(url('admin/programs.php'));
    }

    if ($action === 'save') {
        $id = max(0, (int) ($_POST['id'] ?? 0));
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
        $description = trim((string) ($_POST['description'] ?? ''));
        $language = trim((string) ($_POST['language'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $published = isset($_POST['is_published']);

        if ($id > 0) {
            $existing = Program::find($id);
            if (!$existing) {
                flash('error', '找不到该' . $noun);
                redirect(url('admin/programs.php'));
            }
            if (!$isAdmin && (int) $existing['created_by'] !== $ownerId) {
                flash('error', '只能编辑自己的作品');
                redirect(url('admin/programs.php'));
            }
        }

        $errors = [];
        if ($name === '') {
            $errors[] = '请填写' . $noun . '名称';
        } elseif (mb_strlen($name) > 100) {
            $errors[] = $noun . '名称不能超过 100 个字符';
        }
        if ($slug === '') {
            $errors[] = '请填写 URL 标识';
        } elseif (!preg_match('/^[a-z0-9][a-z0-9-]{1,79}$/', $slug)) {
            $errors[] = 'URL 标识只能使用小写字母、数字和连字符，长度 2–80';
        } else {
            $duplicate = Program::findBySlug($slug);
            if ($duplicate && (int) $duplicate['id'] !== $id) {
                $errors[] = '该 URL 标识已被使用';
            }
        }
        if (mb_strlen($language) > 60) {
            $errors[] = '语言/分类不能超过 60 个字符';
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            with_input();
            redirect(url('admin/programs.php' . ($id > 0 ? '?edit=' . $id : '')));
        }

        Program::save($id > 0 ? $id : null, $name, $slug, $description, $language, $sortOrder, $published, Auth::id());
        flash('success', $noun . '已保存');
        redirect(url('admin/programs.php'));
    }

    flash('error', '未知操作');
    redirect(url('admin/programs.php'));
}

if ($editingId > 0) {
    $editing = Program::find($editingId);
    if (!$editing) {
        flash('error', '找不到该' . $noun);
        redirect(url('admin/programs.php'));
    }
    if (!$isAdmin && (int) $editing['created_by'] !== $ownerId) {
        flash('error', '只能编辑自己的作品');
        redirect(url('admin/programs.php'));
    }
}

$programs = Program::all(false, $isAdmin ? null : $ownerId);
$formName = old('name', (string) ($editing['name'] ?? ''));
$formSlug = old('slug', (string) ($editing['slug'] ?? ''));
$formDescription = old('description', (string) ($editing['description'] ?? ''));
$formLanguage = old('language', (string) ($editing['language'] ?? ''));
$formSort = old('sort_order', (string) ($editing['sort_order'] ?? 0));
$formPublished = $editing ? (int) $editing['is_published'] === 1 : true;

$pageTitle = $isAdmin ? '程序管理' : '我的作品';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title"><?= e($pageTitle) ?></h1>
    <a href="<?= e(url($isAdmin ? 'admin/index.php' : 'creator.php')) ?>" class="btn btn-ghost btn-sm">← 返回<?= $isAdmin ? '仪表盘' : '创作中心' ?></a>
</div>

<p class="text-muted" style="margin:-8px 0 20px;">
    <?php if ($isAdmin): ?>
        程序只负责前台展示；版本下载项关联到「下载仓库」里的外部基础地址。用户会先看到下载列表，再点进程序看版本。
    <?php else: ?>
        这里只显示你创建的作品；进入作品后可以管理版本和各平台下载项。下载仓库由管理员维护。
    <?php endif; ?>
</p>

<div class="card" style="overflow-x:auto;">
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>名称</th>
                <th>URL 标识</th>
                <th>语言</th>
                <th>发布者</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$programs): ?>
                <tr><td colspan="7" style="text-align:center;padding:40px;opacity:.6;">还没有<?= e($noun) ?>，请在下方添加</td></tr>
            <?php endif; ?>
            <?php foreach ($programs as $p): ?>
                <tr>
                    <td><?= (int) $p['id'] ?></td>
                    <td><?= e($p['name']) ?></td>
                    <td><code><?= e($p['slug']) ?></code></td>
                    <td><?= e($p['language'] ?: '-') ?></td>
                    <td><?= e($p['publisher_username'] ? '@' . $p['publisher_username'] : '未知') ?></td>
                    <td>
                        <span class="badge <?= (int) $p['is_published'] === 1 ? 'badge-success' : 'badge-muted' ?>">
                            <?= (int) $p['is_published'] === 1 ? '已发布' : '未发布' ?>
                        </span>
                    </td>
                    <td>
                        <a href="<?= e(url('admin/versions.php?program=' . (int) $p['id'])) ?>" class="btn btn-ghost btn-xs">版本管理</a>
                        <a href="<?= e(url('admin/programs.php?edit=' . (int) $p['id'])) ?>" class="btn btn-ghost btn-xs">编辑</a>
                        <form method="post" action="programs.php" style="display:inline;" onsubmit="return confirm('确认删除该<?= e($noun) ?>？其版本和下载项也会删除。');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-xs">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;"><?= $editing ? e('编辑' . $noun) : e('添加' . $noun) ?></h2>
    <form method="post" action="programs.php" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row">
            <label class="form-label" for="program-name"><?= e($noun) ?>名称</label>
            <input class="input" id="program-name" type="text" name="name" maxlength="100"
                   value="<?= e($formName) ?>" placeholder="例如：MCLauncher" required>
        </div>

        <div class="form-row">
            <label class="form-label" for="program-slug">URL 标识</label>
            <input class="input" id="program-slug" type="text" name="slug" maxlength="80"
                   value="<?= e($formSlug) ?>" placeholder="例如：mclauncher" required>
            <p class="form-hint">前台地址为 program.php?slug=标识，只能使用小写字母、数字和连字符。</p>
        </div>

        <div class="form-row">
            <label class="form-label" for="program-description"><?= e($noun) ?>介绍</label>
            <textarea class="input" id="program-description" name="description" rows="3"
                      placeholder="一句话说明这个<?= e($noun) ?>是做什么的"><?= e($formDescription) ?></textarea>
        </div>

        <div class="form-row">
            <label class="form-label" for="program-language">语言 / 分类</label>
            <input class="input" id="program-language" type="text" name="language" maxlength="60"
                   value="<?= e($formLanguage) ?>" placeholder="例如：Visual Basic .NET">
        </div>

        <div class="form-row">
            <label class="form-label" for="program-sort">排序</label>
            <input class="input" id="program-sort" type="number" name="sort_order" max="99999" min="-99999"
                   value="<?= e($formSort) ?>" style="max-width:160px;">
            <p class="form-hint">数字越小越靠前。</p>
        </div>

        <div class="form-row">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" name="is_published" value="1" <?= $formPublished ? 'checked' : '' ?>>
                <span>在下载列表展示该<?= e($noun) ?></span>
            </label>
        </div>

        <div style="display:flex;gap:10px;margin-top:16px;">
            <button type="submit" class="btn btn-primary"><?= $editing ? '保存修改' : e('添加' . $noun) ?></button>
            <?php if ($editing): ?>
                <a href="<?= e(url('admin/programs.php')) ?>" class="btn btn-ghost">取消编辑</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
