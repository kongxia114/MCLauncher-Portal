# 扩展开发指南

> 本文档说明如何在现有框架基础上**新增页面、功能、数据表、后台菜单**，以及可复用的核心 API。所有新增代码请遵循现有风格（PDO 预处理、输出用 `e()` 转义、POST 表单带 CSRF）。

---

## 一、新增一个公开页面

例如新增「关于我们」页面 `about.php`：

1. 在项目根目录创建 `about.php`：

```php
<?php
require __DIR__ . '/app/core/bootstrap.php';

// 如果需要登录才能访问，取消下一行注释：
// \App\Core\Auth::requireLogin();

$pageTitle = '关于我们';
require __DIR__ . '/partials/header.php';
?>

<section class="hero" style="padding: 64px 0;">
    <h1 class="hero-title">关于我们</h1>
    <p class="hero-sub">这里是页面内容。</p>
</section>

<?php require __DIR__ . '/partials/footer.php'; ?>
```

2. 访问 `http://你的域名/about.php` 即可。

> 子目录中的页面（如 `admin/`）require 路径需加 `../`：
> ```php
> require __DIR__ . '/../app/core/bootstrap.php';
> ```

---

## 二、新增一个带表单的页面（POST 处理）

表单提交必须包含 **CSRF token**，并在处理前调用 `Csrf::guard()`。

```php
<?php
require __DIR__ . '/app/core/bootstrap.php';

use App\Core\Csrf;
use App\Core\Validator;

\App\Core\Auth::requireLogin(); // 如需登录

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::guard(); // 必须：校验 CSRF

    $v = new Validator($_POST);
    $v->required('title', '标题')->max('title', 100, '标题');

    if ($v->fails()) {
        foreach ($v->errors() as $errs) {
            foreach ($errs as $err) {
                \flash('error', $err);
            }
        }
        \with_input();                       // 保留输入用于回填
        \redirect(\url('about.php'));
    }

    // 业务处理... 例如写入数据库
    flash('success', '保存成功');
    redirect(url('about.php'));
}

$pageTitle = '示例表单';
require __DIR__ . '/partials/header.php';
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <form method="post" class="form">
            <?= csrf_field() ?>
            <div class="form-row">
                <label class="form-label">标题</label>
                <input class="input" type="text" name="title" value="<?= e(old('title')) ?>" required>
            </div>
            <button class="btn btn-primary btn-block" type="submit">提交</button>
        </form>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
```

---

## 三、新增一个数据表

1. 在 `database/schema.sql` 末尾追加建表语句（用 `IF NOT EXISTS`，保持幂等）：

```sql
CREATE TABLE IF NOT EXISTS `articles` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `title`      VARCHAR(200) NOT NULL,
    `content`    TEXT,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_articles_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

> 构建脚本会把 `database/schema.sql` 编译成 `database/schema.php` 放进发布包；不要手改生成的 `schema.php`。如果是发布包环境，改完 `schema.sql` 后需要重新构建才会带上新表。

2. 让表生效（二选一）：
   - **重新运行安装向导**：删除 `install.lock` 和 `app/config/config.php`，访问 `install.php`，向导会执行新的数据库结构（`IF NOT EXISTS` 不会破坏已有数据；发布包需先重新构建以更新 `schema.php`）
   - **手动导入**：在 phpMyAdmin 中执行上述 SQL

---

## 四、新增一个数据模型

在 `app/models/` 下新建 `article.php`（全小写文件名）：

```php
<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

class Article
{
    public static function create(int $userId, string $title, string $content): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO articles (user_id, title, content, created_at) VALUES (?, ?, ?, NOW())'
        );
        $stmt->execute([$userId, $title, $content]);
        return (int) $pdo->lastInsertId();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM articles WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function byUser(int $userId): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM articles WHERE user_id = ? ORDER BY id DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
```

在页面中使用：
```php
$articles = \App\Models\Article::byUser(\App\Core\Auth::id());
```

> 所有数据库查询必须用 **预处理语句 + 参数绑定**，禁止字符串拼接 SQL，以防注入。

---

## 五、新增一个管理员后台页面

1. 在 `admin/` 目录新建 `articles.php`：

```php
<?php
require __DIR__ . '/../app/core/bootstrap.php';
use App\Core\Auth;

Auth::requireAdmin(); // 必须：仅管理员可访问

$adminActive = 'articles';
$pageTitle = '文章管理';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/admin_nav.php';
?>
<!-- 后台内容 -->
<?php require __DIR__ . '/../partials/footer.php'; ?>
```

2. 把入口加入分组导航：编辑 `partials/admin_nav.php` 的 `$adminNavGroups`，例如在「内容管理」组中加入：

```php
['articles', 'admin/articles.php', '文章管理'],
```

> 创作者若可进入某个后台页面，应把 `Auth::requireAdmin()` 换成 `Auth::requireCreator()`，并在页面 SQL/查询中按 `created_by = Auth::id()` 限制归属。

> 后台所有 POST 操作同样需要 `Csrf::guard()` 和隐藏的 `csrf_field()`。

---

## 六、可用辅助函数（functions.php）

| 函数 | 说明 | 示例 |
|---|---|---|
| `e($value)` | HTML 转义，防 XSS，**所有输出必用** | `<?= e($user['name']) ?>` |
| `config('key', $default)` | 读配置，支持点号 | `config('app.name')`、`config('db.host')` |
| `setting('key', $default)` | 读**运行时设置**（存 `settings` 表，后台可改） | `setting('register_mode', 'open')` |
| `set_setting('key', $val)` | 写运行时设置 | `set_setting('register_mode', 'invite')` |
| `url('path')` | 生成站内 URL | `url('profile.php')` |
| `asset('path')` | 生成静态资源 URL | `asset('css/style.css')` |
| `redirect($url)` | 跳转并终止 | `redirect(url(''))` |
| `back()` | 跳回来源页 | — |
| `flash($key, $val?)` | 一次性闪存（写/读） | `flash('success','已保存')` |
| `old($key, $default)` | 表单回填（校验失败后） | `old('username')` |
| `with_input()` | 保存当前 POST 供回填 | 跳转前调用 |
| `csrf_field()` | 输出隐藏 CSRF 输入框 | 表单内 `<?= csrf_field() ?>` |
| `base_path('path')` | 项目根目录绝对路径 | `base_path('storage/logs')` |
| `logger($level,$msg,$ctx)` | 写日志到 storage/logs | `logger('error','失败',[])` |
| `user_avatar_url($user)` | 有上传头像用上传文件，否则返回本地默认 identicon 地址 | `<img src="<?= e(user_avatar_url($u)) ?>">` |
| `role_label($role)` | 角色中文名（admin/creator/user） | `role_label($user['role'])` |
| `role_badge_class($role)` | 角色徽标样式类 | `class="badge <?= e(role_badge_class($role)) ?>"` |

---

## 七、认证 API（App\Core\Auth）

| 方法 | 说明 |
|---|---|
| `Auth::check()` | 是否已登录（bool） |
| `Auth::id()` | 当前用户 ID（int\|null） |
| `Auth::user()` | 当前用户完整信息数组（\|null） |
| `Auth::isAdmin()` | 是否管理员（bool） |
| `Auth::isCreator()` | 是否创作者（bool） |
| `Auth::requireLogin()` | 未登录则跳转登录页 |
| `Auth::requireAdmin()` | 非管理员则跳转 |
| `Auth::requireCreator()` | 非管理员/创作者则跳转到创作中心 |
| `Auth::attempt($user, $pass)` | 尝试登录（含限速），成功返回 true |
| `Auth::register(array $data)` | 注册新用户，返回 ID |
| `Auth::logout()` | 登出并销毁 session |
| `Auth::registrationRateLimited()` | 当前 IP 是否已达注册上限（防批量注册） |
| `Auth::recordRegistration($username)` | 记录一次注册，供频率统计 |

### 邀请码（App\Models\InviteCode）

| 方法 | 说明 |
|---|---|
| `InviteCode::createMany($count, $createdBy)` | 批量生成 12 位纯随机码，返回码数组 |
| `InviteCode::findUnused($code)` | 按码查找「未使用」的记录，无则返回 null |
| `InviteCode::consume($id, $userId)` | 原子核销（`WHERE used_by IS NULL`），返回 false 表示已被抢用 |
| `InviteCode::all($limit)` | 邀请码列表（新的在前） |
| `InviteCode::delete($id)` | 删除邀请码 |
| `InviteCode::countUnused()` | 未使用数量 |

> 注册模式存于 `settings` 表 `register_mode`（`open` / `invite` / `closed`），后台「基本功能」可切换，也可用 `set_setting('register_mode', 'invite')` 代码切换。

### 图形验证码（App\Core\Captcha）

基于 PHP **GD 扩展**生成，答案存 session、**校验一次即销毁**（防重放）。字母数字不区分大小写；数学题按数值比较。服务器未安装 GD 时会**自动失效**，不会阻断登录/注册，避免把自己锁在外面。

| 方法 | 说明 |
|---|---|
| `Captcha::available()` | GD 扩展是否可用（bool） |
| `Captcha::enabled($context)` | 该上下文是否需要验证码；`$context` 为 `'login'` 或 `'register'` |
| `Captcha::output($preview)` | 生成并直接输出 PNG 图像（在 `captcha.php` 中调用）；`$preview=true` 时写入后台预览槽位，不影响真实校验，且可用 `?type=&length=&distortion=` 临时覆盖配置做实时预览 |
| `Captcha::verify($input)` | 校验用户输入，返回 bool；调用后答案立即销毁 |
| `Captcha::verifyPreview($input)` | 校验后台预览输入（供 AJAX 测试），不销毁答案，可反复测试同一张图 |

页面中使用（登录/注册页已内置，此处为在新页面接入的示例）：

```php
// 表单里放图片（点击会自动刷新）：
<img src="<?= e(url('captcha.php')) ?>" alt="验证码" data-captcha>
<input class="input" type="text" name="captcha" autocomplete="off" required>

// POST 处理时校验：
if (\App\Core\Captcha::enabled('login') && !\App\Core\Captcha::verify($_POST['captcha'] ?? '')) {
    flash('error', '验证码错误，请重新输入');
    redirect(url('login.php'));
}
```

验证码相关设置存于 `settings` 表，后台「安全设置 → 验证码」可改（带实时预览与测试）：

| 键 | 取值 | 默认 | 说明 |
|---|---|---|---|
| `captcha_enabled` | `1` / `0` | `1` | 总开关 |
| `captcha_type` | `alnum` / `math` | `alnum` | 数字+英文 / 数学题 |
| `captcha_length` | `3`–`6` | `4` | 字符数（仅 `alnum` 生效） |
| `captcha_distortion` | `0`–`3` | `2` | 干扰/扭曲强度（`3` 含波形扭曲） |
| `captcha_on_login` | `1` / `0` | `1` | 登录页是否启用 |
| `captcha_on_register` | `1` / `0` | `1` | 注册页是否启用 |

> 紧急关闭：若启用验证码后被挡在登录页外、无法进入后台，可在 phpMyAdmin 执行
> ```sql
> UPDATE settings SET value='0' WHERE `key`='captcha_enabled';
> ```
> 即可临时关闭验证码（修改后刷新登录页即生效）。

---

## 八、数据库 API（App\Core\Database）

| 方法 | 说明 |
|---|---|
| `Database::connection()` | 返回 PDO 单例（DSN 已含 dbname） |
| `Database::testConnection(array $cfg)` | 测试连接，返回错误字符串或 null |
| `Database::execScript(string $sql)` | 执行多段 SQL 脚本（建表用） |

获取 PDO 后按原生 PDO 用法即可：
```php
$pdo = \App\Core\Database::connection();
$stmt = $pdo->prepare('SELECT * FROM users WHERE status = ?');
$stmt->execute([1]);
$rows = $stmt->fetchAll(); // 默认 FETCH_ASSOC
```

> 已配置 `ATTR_EMULATE_PREPARES => false`，预处理是真正的参数化查询，可有效防 SQL 注入。

---

## 九、校验器 API（App\Core\Validator）

```php
$v = new \App\Core\Validator($_POST);
$v->required('username', '用户名')   // 必填
  ->min('username', 3, '用户名')     // 最小长度
  ->max('username', 20, '用户名')    // 最大长度
  ->email('email', '邮箱')           // 邮箱格式
  ->match('pwd2', 'pwd', '确认密码', '密码')  // 字段一致性
  ->unique('email', 'users', 'email', '邮箱', $ignoreId); // 表中唯一
if ($v->fails()) { /* $v->errors() 取错误 */ }
```

---

## 十、安全约定（务必遵守）

1. **所有输出**用 `e()` 转义 → 防 XSS
2. **所有 SQL** 用预处理 + 参数绑定 → 防注入
3. **所有 POST 表单**加 `<?= csrf_field() ?>`，处理前调 `Csrf::guard()` → 防 CSRF
4. **密码**用 `password_hash(..., PASSWORD_BCRYPT)` 存储，用 `password_verify()` 校验，**永不存明文**
5. 需登录的页面顶部调 `Auth::requireLogin()`；需管理员的调 `Auth::requireAdmin()`
6. 操作他人资源前校验**资源归属**（如文章 `user_id` 是否等于当前用户 ID），防越权
7. 上传文件校验**真实 MIME**（用 `finfo`，不要只看后缀），并确保上传目录禁止执行 PHP（已配置）

---

## 十一、UI 组件速查（CSS 类名）

基础样式已在 `assets/css/style.css` 中定义，直接使用类名即可：

- 容器：`container`
- 卡片（GitHub Box）：`card`，标题 `card-title`
- 按钮：`btn btn-primary`（主，绿色）/ `btn btn-ghost`（次）/ `btn btn-danger`（危险），尺寸 `btn-sm` `btn-xs`，宽度 `btn-block`
- 表单：`form` `form-row` `form-label` `input` `form-grid`（两列）`form-section-title`
- 验证码：表单内 `captcha-row` `captcha-img` `captcha-input`；后台预览 `captcha-preview` `captcha-preview-img`；复选行 `check-row` `check-group`；卡片内分隔线 `card-divider`
- 提示框：`alert alert-success` / `alert-error` / `alert-info` / `alert-warning`
- 认证卡片：`auth-wrap` `auth-card` `auth-title` `auth-foot`
- Hero：`hero` `hero-title` `hero-sub` `hero-actions`
- 功能卡：`features` `feature-card` `feature-icon`
- 头像：`avatar`，尺寸 `avatar-sm`（顶部栏）/ `avatar-lg`（个人主页）
- 徽章：`badge badge-purple` / `badge-success` / `badge-muted` / `badge-danger` / `badge-amber` / `badge-cyan`
- 键值信息列表：`meta-list` `meta-row`
- 空状态：`empty-state` `empty-title`
- 数据表格：`data-table`
- 分页：`pagination` `page-link` `.active`

详细设计规范见 [DESIGN.md](DESIGN.md)。
