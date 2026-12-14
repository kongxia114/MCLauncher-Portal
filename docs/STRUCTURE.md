# 目录结构说明

```
项目根目录/
├── index.php              # 首页
├── login.php              # 登录页
├── register.php           # 注册页
├── logout.php             # 登出（无视图）
├── profile.php            # 个人资料页（需登录，本人编辑）
├── user.php               # 公开个人主页（user.php?uid=1，展示账号信息）
├── captcha.php            # 图形验证码图片端点（?preview=1 用于后台预览/测试）
├── install.php            # 安装向导（首次部署用，安装后请删除）
├── install.lock           # 安装锁文件（安装后自动生成，防止重复安装）
│
├── admin.php              # 管理后台入口别名（等同 admin/index.php）
├── admin/                 # 管理员后台（需管理员权限）
│   ├── index.php          #   仪表盘
│   ├── users.php          #   用户管理
│   └── settings.php       #   站点设置（注册开关 / 邀请码 / 验证码配置）
│
├── app/                   # 应用核心（禁止 Web 访问，已被 .htaccess 保护）
│   ├── config/
│   │   ├── config.php     #     运行时配置（安装向导生成，含数据库密码，不提交）
│   │   └── config.example.php  # 配置样例模板
│   ├── core/              #   核心类库
│   │   ├── bootstrap.php  #     应用启动引导（每个页面顶部 require）
│   │   ├── functions.php  #     全局辅助函数（e/config/url/base_url/flash/csrf_field 等）
│   │   ├── database.php   #     PDO 数据库连接单例
│   │   ├── auth.php       #     认证与授权（登录/注册/登出/权限/限速）
│   │   ├── csrf.php       #     CSRF 防护
│   │   ├── settings.php   #     站点运行时设置（settings 表读写，如注册模式）
│   │   ├── captcha.php    #     图形验证码（GD 生成 + 一次性 session 校验，后台可配类型/扭曲度）
│   │   └── validator.php  #     输入校验器
│   └── models/            #   数据模型层
│       ├── user.php       #     用户模型（users 表的读写封装）
│       └── invitecode.php #     邀请码模型（生成 / 校验 / 核销）
│
├── assets/                # 静态资源（可公开访问）
│   ├── css/style.css      #   全站样式（GitHub 风格）
│   └── js/main.js         #   前端脚本
│
├── uploads/               # 上传文件目录（头像等，禁止执行 PHP）
│
├── storage/
│   └── logs/              #   运行日志（app-YYYY-MM-DD.log）
│
├── database/
│   └── schema.sql         # 数据库表结构（安装向导自动执行）
│
├── partials/              # 视图公共片段（禁止 Web 直接访问）
│   ├── header.php         #   页头（HTML 头部 + 顶部栏 + 右上角用户菜单 + 提示框）
│   └── footer.php         #   页脚
│
├── docs/                  # 项目文档（禁止 Web 访问，本地查阅）
│   ├── README.md
│   ├── DEPLOY.md
│   ├── STRUCTURE.md       # 本文件
│   ├── EXTEND.md          # 扩展开发指南
│   └── DESIGN.md          # UI 设计规范
│
├── .htaccess              # 根目录重写与目录保护（Apache）
└── .gitignore
```

## 请求生命周期

一个页面请求的典型流程（以 `profile.php` 为例）：

```
浏览器请求 /profile.php
   │
   ▼
profile.php 顶部 require app/core/bootstrap.php
   │  ├─ 设置错误显示
   │  ├─ require functions.php（加载辅助函数）
   │  ├─ 设置时区
   │  ├─ 启动安全 Session
   │  └─ 注册类自动加载（App\Core\* → app/core/*，App\Models\* → app/models/*）
   │
   ▼
Auth::requireLogin()         # 未登录 → 跳转 login.php
   │
   ▼
（POST 请求）Csrf::guard()   # 校验 CSRF token，失败返回 419
   │
   ▼
处理业务逻辑（调用 Model / Auth）
   │
   ▼
require partials/header.php  # 渲染页头 + 导航 + 闪存消息
   │
   ▼
输出页面主体 HTML
   │
   ▼
require partials/footer.php  # 渲染页脚 + 引入 JS
```

## 自动加载规则

类文件命名空间与路径映射（**全小写文件名**，保证 Linux 部署兼容）：

| 类名 | 文件路径 |
|---|---|
| `App\Core\Database` | `app/core/database.php` |
| `App\Core\Auth` | `app/core/auth.php` |
| `App\Core\Csrf` | `app/core/csrf.php` |
| `App\Core\Settings` | `app/core/settings.php` |
| `App\Core\Captcha` | `app/core/captcha.php` |
| `App\Core\Validator` | `app/core/validator.php` |
| `App\Models\User` | `app/models/user.php` |

新增类时，放入对应目录并使用 `App\Core` 或 `App\Models` 命名空间，无需手动 require，自动加载会生效。
