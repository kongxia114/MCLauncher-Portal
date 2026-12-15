<?php
/**
 * 安全设置：图形验证码、站点 JSON API Key、发布同步密钥。
 * 创作者个人 API Key 的审核与签发在 admin/creator_api_keys.php。
 */
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Csrf;
use App\Models\CreatorApiKey;

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_captcha') {
        set_setting('captcha_enabled', isset($_POST['captcha_enabled']) ? '1' : '0');
        $type = in_array($_POST['captcha_type'] ?? '', ['math', 'alnum'], true) ? $_POST['captcha_type'] : 'alnum';
        set_setting('captcha_type', $type);
        set_setting('captcha_length', (string) max(3, min(6, (int) ($_POST['captcha_length'] ?? 4))));
        set_setting('captcha_distortion', (string) max(0, min(3, (int) ($_POST['captcha_distortion'] ?? 2))));
        set_setting('captcha_on_login', isset($_POST['captcha_on_login']) ? '1' : '0');
        set_setting('captcha_on_register', isset($_POST['captcha_on_register']) ? '1' : '0');
        flash('success', '验证码设置已保存');
    } elseif ($action === 'test_captcha') {
        $ok = Captcha::verifyPreview((string) ($_POST['captcha_test'] ?? ''));
        redirect(url('admin/security.php') . '?ct=' . ($ok ? '1' : '0') . '#captcha-preview');
    } elseif ($action === 'generate_api_key') {
        set_setting('api_key', bin2hex(random_bytes(24)));
        flash('success', 'API Key 已生成，旧的 API Key 已失效');
    } elseif ($action === 'disable_api_key') {
        set_setting('api_key', '');
        flash('success', '已关闭 JSON API 的 API Key 校验');
    } elseif ($action === 'generate_sync_api_key') {
        set_setting('sync_api_key', bin2hex(random_bytes(24)));
        flash('success', '发布同步密钥已生成，旧同步密钥已失效');
    } elseif ($action === 'disable_sync_api_key') {
        set_setting('sync_api_key', '');
        flash('success', '已关闭发布同步接口的密钥校验');
    }
    redirect(url('admin/security.php'));
}

$cEnabled    = setting('captcha_enabled', '1') === '1';
$cType       = setting('captcha_type', 'alnum');
$cLength     = (int) setting('captcha_length', '4');
$cDistortion = (int) setting('captcha_distortion', '2');
$cOnLogin    = setting('captcha_on_login', '1') === '1';
$cOnRegister = setting('captcha_on_register', '1') === '1';
$cAvailable  = Captcha::available();
$ctResult    = isset($_GET['ct']) ? (string) $_GET['ct'] : null;
$apiKey      = trim((string) setting('api_key', ''));
$syncKey     = trim((string) setting('sync_api_key', ''));
$pendingCreatorKeys = CreatorApiKey::countPending();
$activeCreatorKeys  = CreatorApiKey::countActive();

$adminActive = 'security';
$pageTitle = '安全设置';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>

<div class="admin-head">
    <h1 class="page-title">安全设置</h1>
    <a href="<?= e(url('admin/index.php')) ?>" class="btn btn-ghost btn-sm">← 返回概览</a>
</div>

<div class="card" style="margin-bottom:16px;">
    <h2 class="card-title">验证码（安全验证）</h2>

    <?php if (!$cAvailable): ?>
        <div class="alert alert-warning">
            当前服务器未启用 PHP <code>gd</code> 扩展，验证码无法生成，登录/注册也不会要求输入验证码。
            请到主机面板的 PHP 管理中勾选启用 <code>gd</code> 扩展后再使用本功能。
        </div>
    <?php endif; ?>

    <form method="post" action="security.php" class="form" id="captcha-config-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_captcha">

        <label class="check-row">
            <input type="checkbox" name="captcha_enabled" value="1" <?= $cEnabled ? 'checked' : '' ?>>
            <span>
                <strong>启用图形验证码</strong>
                <span class="help-text">开启后，指定页面的提交必须先通过图形验证码，可阻挡自动化脚本。</span>
            </span>
        </label>

        <div class="form-row">
            <label class="form-label">验证类型</label>
            <div class="radio-group">
                <label class="radio-item">
                    <input type="radio" name="captcha_type" value="alnum" <?= $cType === 'alnum' ? 'checked' : '' ?>>
                    <span class="radio-body">
                        <strong>数字 + 英文</strong>
                        <span class="help-text">随机字母与数字组合（已去除 0/O/1/I 等易混字符），不区分大小写。</span>
                    </span>
                </label>
                <label class="radio-item">
                    <input type="radio" name="captcha_type" value="math" <?= $cType === 'math' ? 'checked' : '' ?>>
                    <span class="radio-body">
                        <strong>数学题</strong>
                        <span class="help-text">显示单数字的加减乘除算式，如 <code>3 + 5 = ?</code>，用户输入计算结果。</span>
                    </span>
                </label>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-row">
                <label class="form-label">字符长度 <span class="help-text">（仅「数字+英文」生效）</span></label>
                <select class="input" name="captcha_length">
                    <?php for ($i = 3; $i <= 6; $i++): ?>
                        <option value="<?= $i ?>" <?= $cLength === $i ? 'selected' : '' ?>><?= $i ?> 位</option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form-row">
                <label class="form-label">图像辨识度 / 扭曲度</label>
                <select class="input" name="captcha_distortion">
                    <option value="0" <?= $cDistortion === 0 ? 'selected' : '' ?>>0 - 关闭（最易识别）</option>
                    <option value="1" <?= $cDistortion === 1 ? 'selected' : '' ?>>1 - 低（轻微旋转）</option>
                    <option value="2" <?= $cDistortion === 2 ? 'selected' : '' ?>>2 - 中（旋转 + 干扰线/点）</option>
                    <option value="3" <?= $cDistortion === 3 ? 'selected' : '' ?>>3 - 高（再加波形扭曲）</option>
                </select>
            </div>
        </div>

        <div class="form-row">
            <label class="form-label">应用范围</label>
            <div class="check-group">
                <label class="check-row">
                    <input type="checkbox" name="captcha_on_login" value="1" <?= $cOnLogin ? 'checked' : '' ?>>
                    <span>登录页</span>
                </label>
                <label class="check-row">
                    <input type="checkbox" name="captcha_on_register" value="1" <?= $cOnRegister ? 'checked' : '' ?>>
                    <span>注册页</span>
                </label>
            </div>
        </div>

        <div>
            <button type="submit" class="btn btn-primary" <?= $cAvailable ? '' : 'disabled' ?>>保存验证码设置</button>
        </div>
    </form>

    <hr class="card-divider">
    <h3 class="form-section-title">实时预览与测试</h3>
    <div class="captcha-preview" id="captcha-preview">
        <img class="captcha-preview-img" id="captcha-preview-img"
             src="<?= e(url('captcha.php?preview=1')) ?>"
             data-base="<?= e(url('captcha.php')) ?>"
             data-verify="<?= e(url('captcha.php?verify=1')) ?>"
             alt="验证码预览" title="点击刷新" data-captcha>
        <div class="captcha-preview-side">
            <p class="help-text" style="margin-bottom:8px;">
                改上方「验证类型 / 字符长度 / 扭曲度」会立即刷新预览，无需先保存。输入识别结果后点「测试验证」，结果显示在输入框下方，不刷新页面。
            </p>
            <form method="post" action="security.php" class="inline-form" id="captcha-test-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="test_captcha">
                <input class="input" type="text" name="captcha_test" autocomplete="off" placeholder="输入图中内容" style="width:180px;">
                <button type="submit" class="btn btn-ghost">测试验证</button>
                <button type="button" class="btn btn-ghost btn-sm" data-captcha-refresh>换一张</button>
            </form>
            <span class="captcha-test-msg<?= $ctResult === '1' ? ' is-ok' : ($ctResult === '0' ? ' is-err' : '') ?>"><?php
                if ($ctResult === '1') {
                    echo '验证通过，当前验证码配置工作正常。';
                } elseif ($ctResult === '0') {
                    echo '验证失败，请核对图中内容后重试（点击「换一张」刷新）。';
                }
            ?></span>
            <p class="help-text" style="margin-top:8px;">说明：预览/测试使用独立通道，不会干扰前台登录、注册的验证码状态。</p>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <h2 class="card-title">JSON API 访问密钥</h2>
    <p class="help-text">
        只保护 <code>/api/*.php</code> 的 JSON 接口，网页和 <code>download.php</code> 跳转不受影响。
        请求可用 <code>X-API-Key</code> 请求头或 <code>Authorization: Bearer</code> 携带密钥；也支持临时用 <code>?key=</code> 调试。
        创作者个人 API Key 也会被这些接口接受。
    </p>

    <?php if ($apiKey !== ''): ?>
        <div class="api-key-box">
            <div class="api-key-label">当前 API Key</div>
            <code class="code-text api-key-value"><?= e($apiKey) ?></code>
        </div>
        <p class="help-text" style="margin-bottom:14px;">
            JSON 接口当前已开启校验。重新生成会让旧密钥立即失效，已配置旧密钥的客户端需要更新。
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <form method="post" class="inline-form" action="security.php"
                  onsubmit="return confirm('重新生成会让旧 API Key 立即失效，确认继续？');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate_api_key">
                <button type="submit" class="btn btn-ghost">重新生成 API Key</button>
            </form>
            <form method="post" class="inline-form" action="security.php"
                  onsubmit="return confirm('确认关闭 API Key 校验？关闭后 JSON 接口将重新公开。');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="disable_api_key">
                <button type="submit" class="btn btn-danger">关闭校验</button>
            </form>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">
            当前 JSON API 没有启用 API Key，任何知道地址的人都能读取。如果担心爬虫或接口滥用，请生成一个密钥。
        </div>
        <form method="post" class="inline-form" action="security.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate_api_key">
            <button type="submit" class="btn btn-primary">生成 API Key</button>
        </form>
    <?php endif; ?>
</div>

<div class="card" style="margin-bottom:16px;">
    <h2 class="card-title">发布同步密钥</h2>
    <p class="help-text">
        只保护 <code>/sync.php</code> 的发布后同步触发，不会写进启动器客户端。
        GitHub 仓库需要配置 Secret <code>SYNC_API_KEY</code>，值与这里的同步密钥一致。
        请求可用 <code>X-Sync-Key</code>、<code>Authorization: Bearer</code> 或临时用 <code>?key=</code> 调试。
    </p>

    <?php if ($syncKey !== ''): ?>
        <div class="api-key-box">
            <div class="api-key-label">当前同步密钥</div>
            <code class="code-text api-key-value"><?= e($syncKey) ?></code>
        </div>
        <p class="help-text" style="margin-bottom:14px;">
            重新生成会让旧同步密钥立即失效；GitHub Secret <code>SYNC_API_KEY</code> 也需要同步更新。
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <form method="post" class="inline-form" action="security.php"
                  onsubmit="return confirm('重新生成会让旧同步密钥立即失效，确认继续？');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate_sync_api_key">
                <button type="submit" class="btn btn-ghost">重新生成同步密钥</button>
            </form>
            <form method="post" class="inline-form" action="security.php"
                  onsubmit="return confirm('确认关闭发布同步接口的密钥校验？关闭后 /sync.php 将禁用。');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="disable_sync_api_key">
                <button type="submit" class="btn btn-danger">关闭同步接口</button>
            </form>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">
            当前没有同步密钥，<code>/sync.php</code> 会返回 503；GitHub 发布后的站点自动刷新不会工作。
        </div>
        <form method="post" class="inline-form" action="security.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate_sync_api_key">
            <button type="submit" class="btn btn-primary">生成同步密钥</button>
        </form>
    <?php endif; ?>
</div>

<div class="card">
    <h2 class="card-title">创作者 API Key</h2>
    <p class="text-muted" style="margin:0 0 12px;">
        创作者可以单独申请一人一码的个人 API Key；审核、签发和吊销在这里单独管理。
        当前待审核 <strong><?= $pendingCreatorKeys ?></strong> 个，已生效 <strong><?= $activeCreatorKeys ?></strong> 个。
    </p>
    <a href="<?= e(url('admin/creator_api_keys.php')) ?>" class="btn btn-ghost">进入创作者 API Key 管理</a>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
