<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Auth;

Auth::logout();
flash('info', '您已安全退出。');
redirect(url(''));
