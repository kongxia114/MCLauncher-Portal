<?php
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\GitHubSync;
use App\Models\DownloadRepository;
use App\Models\ProgramAsset;

Auth::requireAdmin();

$editing = null;
$editingId = max(0, (int) ($_GET['edit'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        if (ProgramAsset::countByRepository($deleteId) > 0) {
            flash('error', '该下载仓库正在被程序的下载项使用，不能删除；请先移除或修改关联下载项');
            redirect(url('admin/downloads.php'));
        }
        DownloadRepository::delete($deleteId);
        flash('success', '下载仓库已删除');
        redirect(url('admin/downloads.php'));
    }

    if ($action === 'toggle') {
        DownloadRepository::toggle((int) ($_POST['id'] ?? 0));
        flash('success', '下载仓库状态已更新');
        redirect(url('admin/downloads.php'));
    }

    if ($action === 'sync') {
        $result = GitHubSync::syncRepositoryById((int) ($_POST['id'] ?? 0), true);
        flash(!empty($result['ok']) ? 'success' : 'error', (string) $result['message']);
        redirect(url('admin/downloads.php'));
    }

    if ($action === 'save') {
        $id = max(0, (int) ($_POST['id'] ?? 0));
        $name = trim((string) ($_POST['name'] ?? ''));
        $rawUrl = trim((string) ($_POST['base_url'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $enabled = isset($_POST['enabled']);
        $baseUrl = DownloadRepository::normalizeBaseUrl($rawUrl);

        $errors = [];
        if (mb_strlen($name) > 100) {
            $errors[] = '仓库名称不能超过 100 个字符';
        }
        if ($baseUrl === null) {
            $errors[] = '仓库地址必须是有效的 http/https 地址，且不能包含账号密码、查询串或锚点';
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            with_input();
            redirect(url('admin/downloads.php' . ($id > 0 ? '?edit=' . $id : '')));
        }
        if ($name === '') {
            $name = (string) parse_url($baseUrl, PHP_URL_HOST);
            if ($name === '') {
                $name = $baseUrl;
            }
        }

        DownloadRepository::save($id > 0 ? $id : null, $name, $baseUrl, $enabled, $sortOrder, Auth::id());
        flash('success', '下载仓库已保存');
        redirect(url('admin/downloads.php'));
    }

    flash('error', '未知操作');
    redirect(url('admin/downloads.php'));
}

if ($editingId > 0) {
    $editing = DownloadRepository::find($editingId);
    if (!$editing) {
        flash('error', '找不到该下载仓库');
        redirect(url('admin/downloads.php'));
    }
}

$repositories = DownloadRepository::all(false);
$formName = old('name', (string) ($editing['name'] ?? ''));
$formUrl = old('base_url', (string) ($editing['base_url'] ?? ''));
$formSort = old('sort_order', (string) ($editing['sort_order'] ?? 0));
$formEnabled = $editing ? (int) $editing['enabled'] === 1 : true;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit']) === false) {
    $formEnabled = true;
}

$adminActive = 'downloads';
$pageTitle = '下载仓库';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">下载仓库</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<p class="text-muted" style="margin:-8px 0 20px;">
    这里只登记外部下载仓库的基础地址和域名，不保存文件、不代理大文件流量。
    填 GitHub 仓库地址（如 <code>https://github.com/owner/repo/</code>）时，前台首次访问会自动拉取仓库和 Release，把程序、版本、平台下载项写入 SQL；也可以手动点「同步」。
    其它域名按基础地址解析相对路径。客户端可通过 <code>api/repositories.php</code> 获取仓库列表，再用
    <code>api/download.php?repo=ID&amp;path=相对路径</code> 解析地址，或直接访问
    <code>download.php?repo=ID&amp;path=相对路径</code> 跳转下载。
</p>

<div class="card" style="overflow-x:auto;">
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>名称</th>
                <th>仓库地址</th>
                <th>状态</th>
                <th>排序</th>
                <th>下载次数</th>
                <th>同步</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$repositories): ?>
                <tr><td colspan="8" style="text-align:center;padding:40px;opacity:.6;">还没有下载仓库，请在下方添加</td></tr>
            <?php endif; ?>
            <?php foreach ($repositories as $repo): ?>
                <tr>
                    <td><?= (int) $repo['id'] ?></td>
                    <td><?= e($repo['name']) ?></td>
                    <td><code><?= e($repo['base_url']) ?></code></td>
                    <td>
                        <span class="badge <?= (int) $repo['enabled'] === 1 ? 'badge-success' : 'badge-muted' ?>">
                            <?= (int) $repo['enabled'] === 1 ? '启用' : '禁用' ?>
                        </span>
                    </td>
                    <td><?= (int) $repo['sort_order'] ?></td>
                    <td><?= (int) $repo['download_count'] ?></td>
                    <td>
                        <?php if (GitHubSync::isGitHubRepositoryUrl((string) $repo['base_url'])): ?>
                            <?php if (!empty($repo['last_synced_at'])): ?>
                                <div style="font-size:12px;color:var(--gh-fg-muted);"><?= e($repo['last_synced_at']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($repo['last_sync_error'])): ?>
                                <div style="font-size:12px;color:var(--gh-danger);max-width:240px;"><?= e(mb_substr((string) $repo['last_sync_error'], 0, 120)) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted" style="font-size:12px;">仅 API</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?= e(url('admin/downloads.php?edit=' . (int) $repo['id'])) ?>" class="btn btn-ghost btn-xs">编辑</a>
                        <?php if (GitHubSync::isGitHubRepositoryUrl((string) $repo['base_url'])): ?>
                            <form method="post" action="downloads.php" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="sync">
                                <input type="hidden" name="id" value="<?= (int) $repo['id'] ?>">
                                <button type="submit" class="btn btn-ghost btn-xs">同步</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="downloads.php" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= (int) $repo['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-xs">
                                <?= (int) $repo['enabled'] === 1 ? '禁用' : '启用' ?>
                            </button>
                        </form>
                        <form method="post" action="downloads.php" style="display:inline;" onsubmit="return confirm('确认删除该下载仓库？');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $repo['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-xs">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:24px;">
    <h2 class="section-title" style="margin-top:0;"><?= $editing ? '编辑下载仓库' : '添加下载仓库' ?></h2>
    <form method="post" action="downloads.php" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="form-row">
            <label class="form-label" for="repo-name">名称（可选）</label>
            <input class="input" id="repo-name" type="text" name="name" maxlength="100"
                   value="<?= e($formName) ?>" placeholder="留空则使用域名，例如 BMCLAPI">
        </div>

        <div class="form-row">
            <label class="form-label" for="repo-url">仓库地址 / 域名</label>
            <input class="input" id="repo-url" type="text" name="base_url" maxlength="500"
                   value="<?= e($formUrl) ?>" placeholder="https://bmclapi2.bangbang93.com/" required>
            <p class="form-hint">填写基础地址，客户端再拼接相对路径。必须使用 http/https，地址会统一规范为以 / 结尾。</p>
        </div>

        <div class="form-row">
            <label class="form-label" for="repo-sort">排序</label>
            <input class="input" id="repo-sort" type="number" name="sort_order" max="99999" min="-99999"
                   value="<?= e($formSort) ?>" style="max-width:160px;">
            <p class="form-hint">数字越小越靠前。</p>
        </div>

        <div class="form-row">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" name="enabled" value="1" <?= $formEnabled ? 'checked' : '' ?>>
                <span>启用该下载仓库</span>
            </label>
        </div>

        <div style="display:flex;gap:10px;margin-top:16px;">
            <button type="submit" class="btn btn-primary"><?= $editing ? '保存修改' : '添加仓库' ?></button>
            <?php if ($editing): ?>
                <a href="<?= e(url('admin/downloads.php')) ?>" class="btn btn-ghost">取消编辑</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
