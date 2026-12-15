<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\DownloadRepository;
use App\Models\Program;
use App\Models\ProgramAsset;
use App\Models\ProgramVersion;

Auth::requireCreator();
$isAdmin = Auth::isAdmin();
$ownerId = (int) Auth::id();
$adminActive = 'programs';

$versionId = max(0, (int) ($_GET['version'] ?? $_POST['version_id'] ?? 0));
$version = $versionId > 0 ? ProgramVersion::find($versionId) : null;
if (!$version) {
    flash('error', '找不到该版本');
    redirect(url('admin/programs.php'));
}
$program = Program::find((int) $version['program_id']);
if (!$program) {
    flash('error', '找不到该版本所属的程序');
    redirect(url('admin/programs.php'));
}
if (!$isAdmin && (int) $program['created_by'] !== $ownerId) {
    flash('error', '只能管理自己的作品');
    redirect(url('admin/programs.php'));
}

$platforms = ProgramAsset::platforms();
$repositories = DownloadRepository::all(false);
$repositoryMap = [];
foreach ($repositories as $repo) {
    $repositoryMap[(int) $repo['id']] = $repo;
}

$editing = null;
$editingId = max(0, (int) ($_GET['edit'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        $targetAsset = $deleteId > 0 ? ProgramAsset::find($deleteId) : null;
        if (!$targetAsset || (int) $targetAsset['version_id'] !== $versionId) {
            flash('error', '找不到该下载项');
            redirect(url('admin/assets.php?version=' . $versionId));
        }
        ProgramAsset::delete($deleteId);
        flash('success', '下载项已删除');
        redirect(url('admin/assets.php?version=' . $versionId));
    }

    if ($action === 'save') {
        $id = max(0, (int) ($_POST['id'] ?? 0));
        $platform = (string) ($_POST['platform'] ?? '');
        $label = trim((string) ($_POST['label'] ?? ''));
        $repositoryId = max(0, (int) ($_POST['repository_id'] ?? 0));
        $relativePath = trim((string) ($_POST['relative_path'] ?? ''));
        $fileName = trim((string) ($_POST['file_name'] ?? ''));
        $fileSizeRaw = trim((string) ($_POST['file_size'] ?? '0'));
        $sha256 = strtolower(trim((string) ($_POST['sha256'] ?? '')));
        $published = isset($_POST['is_published']);

        if ($id > 0) {
            $existingAsset = ProgramAsset::find($id);
            if (!$existingAsset || (int) $existingAsset['version_id'] !== $versionId) {
                flash('error', '找不到该下载项');
                redirect(url('admin/assets.php?version=' . $versionId));
            }
        }

        $errors = [];
        if (!isset($platforms[$platform])) {
            $errors[] = '请选择有效的下载平台';
        } elseif (ProgramAsset::findDuplicate($versionId, $platform, $id)) {
            $errors[] = '该平台已经有下载项了';
        }
        if (mb_strlen($label) > 100) {
            $errors[] = '按钮文字不能超过 100 个字符';
        }
        $repo = $repositoryId > 0 ? (DownloadRepository::find($repositoryId)) : null;
        if (!$repo) {
            $errors[] = '请选择下载仓库';
        }
        if ($relativePath === '') {
            $errors[] = '请填写仓库内的相对路径';
        } elseif ($repo && DownloadRepository::resolveUrl($repo, $relativePath) === null) {
            $errors[] = '相对路径无效：不能带协议、查询串、反斜杠或目录穿越';
        }
        if (mb_strlen($fileName) > 255) {
            $errors[] = '文件名不能超过 255 个字符';
        }
        if (!preg_match('/^\d+$/', $fileSizeRaw)) {
            $errors[] = '文件大小必须是非负整数（字节）';
        }
        if ($sha256 !== '' && !preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            $errors[] = 'SHA-256 必须是 64 位十六进制';
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            with_input();
            redirect(url('admin/assets.php?version=' . $versionId . ($id > 0 ? '&edit=' . $id : '')));
        }

        ProgramAsset::save($id > 0 ? $id : null, $versionId, $platform, $label, $repositoryId,
                           $relativePath, $fileName, (int) $fileSizeRaw, $sha256, $published);
        flash('success', '下载项已保存');
        redirect(url('admin/assets.php?version=' . $versionId));
    }

    flash('error', '未知操作');
    redirect(url('admin/assets.php?version=' . $versionId));
}

if ($editingId > 0) {
    $editing = ProgramAsset::find($editingId);
    if (!$editing || (int) $editing['version_id'] !== $versionId) {
        flash('error', '找不到该下载项');
        redirect(url('admin/assets.php?version=' . $versionId));
    }
}

$assets = ProgramAsset::byVersion($versionId, false);
$formPlatform = old('platform', (string) ($editing['platform'] ?? 'windows-x64'));
$formLabel = old('label', (string) ($editing['label'] ?? ''));
$formRepository = old('repository_id', (string) ($editing['repository_id'] ?? ''));
$formPath = old('relative_path', (string) ($editing['relative_path'] ?? ''));
$formFileName = old('file_name', (string) ($editing['file_name'] ?? ''));
$formFileSize = old('file_size', (string) ($editing['file_size'] ?? 0));
$formSha256 = old('sha256', (string) ($editing['sha256'] ?? ''));
$formPublished = $editing ? (int) $editing['is_published'] === 1 : true;

$pageTitle = '下载项管理';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title"><?= e($program['name']) ?> <?= e($version['version']) ?> — 下载项</h1>
    <a href="<?= e(url('admin/versions.php?program=' . (int) $program['id'])) ?>" class="btn btn-ghost btn-sm">← 返回版本管理</a>
</div>

<p class="text-muted" style="margin:-8px 0 20px;">
    每个平台最多一个下载项，地址会拼接成「下载仓库基础地址 + 相对路径」。仓库在「下载仓库」中由管理员维护。
</p>

<?php if (!$repositories): ?>
    <div class="alert alert-error">
        <?php if ($isAdmin): ?>
            还没有下载仓库，请先到 <a href="<?= e(url('admin/downloads.php')) ?>">下载仓库</a> 添加基础地址。
        <?php else: ?>
            还没有可用的下载仓库，请联系管理员添加。
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card" style="overflow-x:auto;">
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>平台</th>
                <th>按钮文字</th>
                <th>仓库</th>
                <th>相对路径</th>
                <th>文件</th>
                <th>状态</th>
                <th>下载次数</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$assets): ?>
                <tr><td colspan="9" style="text-align:center;padding:40px;opacity:.6;">还没有下载项，请在下方添加</td></tr>
            <?php endif; ?>
            <?php foreach ($assets as $a): ?>
                <tr>
                    <td><?= (int) $a['id'] ?></td>
                    <td><?= e(ProgramAsset::platformLabel($a['platform'])) ?></td>
                    <td><?= e($a['label'] ?: '-') ?></td>
                    <td><?= e($repositoryMap[(int) $a['repository_id']]['base_url'] ?? ('#' . (int) $a['repository_id'])) ?></td>
                    <td><code><?= e($a['relative_path']) ?></code></td>
                    <td><?= e($a['file_name'] ?: '-') ?></td>
                    <td>
                        <span class="badge <?= (int) $a['is_published'] === 1 ? 'badge-success' : 'badge-muted' ?>">
                            <?= (int) $a['is_published'] === 1 ? '已发布' : '未发布' ?>
                        </span>
                    </td>
                    <td><?= (int) $a['download_count'] ?></td>
                    <td>
                        <a href="<?= e(url('admin/assets.php?version=' . $versionId . '&edit=' . (int) $a['id'])) ?>" class="btn btn-ghost btn-xs">编辑</a>
                        <form method="post" action="assets.php?version=<?= $versionId ?>" style="display:inline;" onsubmit="return confirm('确认删除该下载项？');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="version_id" value="<?= $versionId ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-xs">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;"><?= $editing ? '编辑下载项' : '添加下载项' ?></h2>
    <form method="post" action="assets.php?version=<?= $versionId ?>" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="version_id" value="<?= $versionId ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row">
            <label class="form-label" for="asset-platform">平台</label>
            <select class="input" id="asset-platform" name="platform" required>
                <?php foreach ($platforms as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $formPlatform === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-row">
            <label class="form-label" for="asset-label">按钮文字（可选）</label>
            <input class="input" id="asset-label" type="text" name="label" maxlength="100"
                   value="<?= e($formLabel) ?>" placeholder="留空则使用平台名称，例如 Windows x64">
        </div>

        <div class="form-row">
            <label class="form-label" for="asset-repository">下载仓库</label>
            <select class="input" id="asset-repository" name="repository_id" required>
                <option value="">请选择仓库</option>
                <?php foreach ($repositories as $repo): ?>
                    <option value="<?= (int) $repo['id'] ?>" <?= (string) $formRepository === (string) $repo['id'] ? 'selected' : '' ?>>
                        <?= e($repo['name']) ?> — <?= e($repo['base_url']) ?><?= (int) $repo['enabled'] === 1 ? '' : '（已禁用）' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-row">
            <label class="form-label" for="asset-path">仓库内相对路径</label>
            <input class="input" id="asset-path" type="text" name="relative_path" maxlength="500"
                   value="<?= e($formPath) ?>" placeholder="例如：releases/5.2.5/MCLauncher-5.2.5-win-x64.zip" required>
            <p class="form-hint">不能以 http:// 开头，不能包含 ..、反斜杠、? 或 #。</p>
        </div>

        <div class="form-row">
            <label class="form-label" for="asset-file">文件名（可选）</label>
            <input class="input" id="asset-file" type="text" name="file_name" maxlength="255"
                   value="<?= e($formFileName) ?>" placeholder="例如：MCLauncher-5.2.5-win-x64.zip">
        </div>

        <div class="form-row">
            <label class="form-label" for="asset-size">文件大小（字节，可选）</label>
            <input class="input" id="asset-size" type="text" name="file_size" inputmode="numeric"
                   value="<?= e($formFileSize) ?>" placeholder="0">
        </div>

        <div class="form-row">
            <label class="form-label" for="asset-sha">SHA-256（可选）</label>
            <input class="input" id="asset-sha" type="text" name="sha256" maxlength="64"
                   value="<?= e($formSha256) ?>" placeholder="64 位十六进制">
        </div>

        <div class="form-row">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" name="is_published" value="1" <?= $formPublished ? 'checked' : '' ?>>
                <span>在前台版本页显示该下载按钮</span>
            </label>
        </div>

        <div style="display:flex;gap:10px;margin-top:16px;">
            <button type="submit" class="btn btn-primary" <?= !$repositories ? 'disabled' : '' ?>><?= $editing ? '保存修改' : '添加下载项' ?></button>
            <?php if ($editing): ?>
                <a href="<?= e(url('admin/assets.php?version=' . $versionId)) ?>" class="btn btn-ghost">取消编辑</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
