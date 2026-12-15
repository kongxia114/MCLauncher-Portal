<?php
/**
 * 后台/创作中心分组导航。
 * 管理员看到：概览 + 基本功能 / 内容管理 / 用户数据 / 安全设置；
 * 创作者看到：创作中心 / 我的作品 / API Key / 公开作品页。
 */
$adminActive = $adminActive ?? '';
$navIsAdmin = \App\Core\Auth::isAdmin();
$navUserId = (int) (\App\Core\Auth::id() ?? 0);

if ($navIsAdmin) {
    $adminNavGroups = [
        '基本功能' => [
            ['basic', 'admin/basic.php', '注册与邀请'],
        ],
        '内容管理' => [
            ['programs', 'admin/programs.php', '程序 / 作品'],
            ['downloads', 'admin/downloads.php', '下载仓库'],
        ],
        '用户数据' => [
            ['users', 'admin/users.php', '用户列表'],
            ['applications', 'admin/creator_applications.php', '创作者申请'],
        ],
        '安全设置' => [
            ['security', 'admin/security.php', '验证码与接口密钥'],
            ['creator_api_keys', 'admin/creator_api_keys.php', '创作者 API Key'],
        ],
    ];
} else {
    $adminNavGroups = [
        '创作中心' => [
            ['creator', 'creator.php', '概览'],
            ['programs', 'admin/programs.php', '我的作品'],
            ['creator_api_key', 'creator_api_key.php', 'API Key'],
            ['works', 'works.php?uid=' . $navUserId, '公开作品页'],
        ],
    ];
}
?>
<nav class="admin-nav" aria-label="站点导航">
    <?php if ($navIsAdmin): ?>
        <a class="admin-nav-home<?= $adminActive === 'index' ? ' active' : '' ?>" href="<?= e(url('admin/index.php')) ?>">概览</a>
    <?php endif; ?>
    <?php foreach ($adminNavGroups as $groupLabel => $items): ?>
        <div class="admin-nav-group">
            <span class="admin-nav-label"><?= e($groupLabel) ?></span>
            <div class="admin-nav-links">
                <?php foreach ($items as $item): ?>
                    <a class="<?= $adminActive === $item[0] ? 'active' : '' ?>" href="<?= e(url($item[1])) ?>"><?= e($item[2]) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</nav>
