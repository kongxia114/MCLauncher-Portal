# GitHub 风格 — UI 设计规范

> 白底、细灰边框、绿色主按钮、蓝色链接。层次靠边框而不是阴影，信息密度高但呼吸感够。

**Theme:** light（参考 GitHub Primer 设计语言）

整套界面的核心是「克制的层级」：页面底色纯白，卡片用 1px 浅灰边框（`#d0d7de`）划分区域而不是投影；
主操作按钮是 GitHub 的标志性绿色（`#1f883d`），链接与聚焦态用蓝色（`#0969da`）；
文字分三级（正文 / 次要 / 微弱），靠灰度而不是字号拉开层次。
圆角统一 6px（卡片、按钮、输入框），只有头像与徽标是圆形 / 胶囊。

## Colors

| Name | Value | Token | Role |
|---|---|---|---|
| Canvas | `#ffffff` | `--gh-canvas` | 页面与卡片底色。 |
| Canvas Subtle | `#f6f8fa` | `--gh-canvas-subtle` | 顶部栏、表头、次级按钮底色。 |
| Border | `#d0d7de` | `--gh-border` | 卡片与输入框描边，是全站唯一的「分割线」。 |
| Foreground | `#1f2328` | `--gh-fg` | 正文与标题。 |
| Fg Muted | `#59636e` | `--gh-fg-muted` | 次要说明、表头文字、页脚。 |
| Accent | `#0969da` | `--gh-accent` | 链接、聚焦描边、当前页码。 |
| Success | `#1f883d` | `--gh-success` | 主按钮（注册 / 登录 / 保存）。 |
| Danger | `#cf222e` | `--gh-danger` | 删除等破坏性操作。 |
| Purple | `#8250df` | `--gh-purple` | 管理员等特殊徽标。 |
| Attention | `#9a6700` | `--gh-attention` | 警告提示。 |

状态色（提示框 / 徽标）成对使用浅色底 + 深色字，例如成功：底 `#dafbe1`、字 `#116329`。

## Typography

### 系统字体栈 — 与 GitHub 一致，无外部字体依赖（不加载 Google Fonts，避免国内访问阻塞首屏）。

- **Font:** `-apple-system, BlinkMacSystemFont, "Segoe UI", "Noto Sans", Helvetica, Arial, sans-serif`
- **Mono:** `ui-monospace, SFMono-Regular, Menlo, Consolas, monospace`（用于 `code`）
- **基础字号:** 14px / 行高 1.5（GitHub 正文标准）
- **Weights:** 300（大号用户名）、400（正文）、500（按钮）、600（标题 / 表头）、700（Hero）

### Type Scale

| Role | Weight | Size | Line Height | 用途 |
|---|---|---|---|---|
| hero | 700 | 40px | 1.2 | 首页主标题 |
| h1 | 600 | 24px | 1.25 | 页面标题、个人主页昵称 |
| h2 | 600 | 20px | 1.3 | 卡片标题、登录页大标题 |
| body | 400 | 14px | 1.5 | 正文、表单 |
| small | 400 | 12px | 1.5 | 表头、页脚、徽标 |

## Layout

- 内容最大宽度 `1012px`，两侧留白 24px（移动端 16px）
- 顶部栏高度 `62px`，`sticky` 吸顶，底色 `#f6f8fa` + 底部 1px 边框
- 卡片内边距 24px（移动端 16px）
- 栅格：首页功能区 3 列、个人资料页 `296px + 1fr`、表单两列 `form-grid`，均在 768px 以下折叠为单列

## Components

### 顶部栏

左侧品牌（20px 圆角色块 + 站点名 600 字重）；中间导航链接（hover 底色 `rgba(208,215,222,.32)`，圆角 6px）；
右侧登录态显示 **22px 圆形头像 + 用户名 + 下拉箭头**，点击展开下拉菜单（我的主页 / 账号设置 / 管理后台 / 退出登录）。

下拉菜单用原生 `<details>` 实现，无需 JS；菜单为白底、1px 边框、12px 圆角、`0 8px 24px rgba(140,149,159,.2)` 投影。

### 按钮

| 类型 | 类名 | 样式 |
|---|---|---|
| 主按钮 | `btn btn-primary` | 绿底白字，hover 加深为 `#1a7f37` |
| 次按钮 | `btn btn-ghost` | 浅灰底 `#f6f8fa` + 灰边框 |
| 危险 | `btn btn-danger` | 浅灰底红字，hover 反转为红底白字 |
| 尺寸 | `btn-sm` / `btn-xs` | 12px 字号，用于表格行内操作 |

按钮均为 500 字重、6px 圆角、1px 边框，过渡仅 80ms（GitHub 的按钮反馈非常快）。

### 卡片 / 表格 / 徽标

- 卡片 `.card`：白底、1px `#d0d7de` 边框、6px 圆角，**不使用阴影**
- 表格 `.data-table`：表头浅灰底 `#f6f8fa`、12px 字号；行 hover 浅灰；单元格底部 1px 边框
- 徽标 `.badge`：胶囊形、12px、浅色底 + 同色系描边（`badge-purple` 管理员、`badge-success` 启用、`badge-danger` 禁用）

### 表单

标签 14px / 600 字重，紧贴输入框上方 6px；输入框 1px 边框、6px 圆角、5px 12px 内边距；
聚焦时边框变蓝并加 `0 0 0 3px rgba(9,105,218,.3)` 光晕。

### 提示框

`.alert` 底部对齐的浅色条：成功绿、错误红、信息蓝、警告黄，均为 1px 同色系边框 + 8px 16px 内边距。

## 动效

- 按钮 hover / 聚焦：80ms
- 提示框自动淡出：3 秒后淡出（见 `assets/js/main.js`）
- 遵循 `prefers-reduced-motion`，减少动效偏好下关闭过渡

## 无障碍

- 所有可聚焦元素保留可见聚焦环（`outline: 2px solid var(--gh-accent)` 或蓝色光晕）
- 正文与背景对比度 ≥ 4.5:1（`#1f2328` on `#ffffff`）
- 下拉菜单用 `<details>/<summary>`，键盘可操作
