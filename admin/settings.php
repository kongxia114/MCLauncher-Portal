<?php
/**
 * 兼容旧地址：设置已拆分为「基本功能」和「安全设置」。旧书签会跳到基本功能页。
 */
require __DIR__ . '/../app/core/bootstrap.php';

use App\Core\Auth;

Auth::requireAdmin();
redirect(url('admin/basic.php'));
