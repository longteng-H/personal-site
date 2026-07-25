# 个人网站主题系统文档

## 一、项目结构

```
html/
├── index.html                      # 主页
├── static/
│   ├── css/
│   │   ├── root.css                # CSS 变量（颜色、主题、毛玻璃参数）
│   │   └── style.css               # 全局样式（布局、组件、响应式 + 毛玻璃规则）
│   ├── js/
│   │   └── script.js               # 主页脚本（加载配置、应用主题、自定义代码）
│   └── fonts/
├── blog/                           # 博客（Typecho PHP 模板）
│   ├── index.php / post.php / ...  # 各页面，均加载 config.json 应用设置
│   └── style.css                   # 博客专用样式
├── gallery/index.html              # 相册
├── opensource/index.html           # 开源
├── treasure/index.html             # 百宝箱
├── data/
│   └── config/
│       ├── config.json             # 全局配置（后台插件管理）
│       ├── favicon.ico             # 站点图标
│       └── bg/                     # 背景图存储目录（上传后自动生成）
├── api/get-config.php              # 配置 API（供前端读取）
└── typecho/
    ├── admin/login.php             # 登录页（支持背景图 + 毛玻璃）
    └── usr/plugins/HomepageAdmin/
        └── config.php              # 后台设置页
```

## 二、CSS 变量系统（root.css）

所有样式由 CSS 变量驱动，支持 **Light** / **Dark** 两套主题：

### 颜色变量

| 变量名 | Light 值 | Dark 值 | 用途 |
|--------|----------|---------|------|
| `--main_bg_color` | `#f5f5f0` | `#121212` | 页面底色 |
| `--main_text_color` | `#222222` | `#ececec` | 正文颜色 |
| `--purple_text_color` | `#c07050` | `#e8855e` | 强调色（链接/按钮/悬停） |
| `--gradient` | 暖橙渐变 | 暖红渐变 | Logo/按钮渐变 |
| `--item_bg_color` | `#ffffff` | `#1e1e1e` | 卡片/组件背景 |
| `--item_hover_color` | `#f0ece8` | `#2a2a2a` | 悬停/边框色 |
| `--item_left_title_color` | `#222222` | `#ececec` | 卡片标题 |
| `--item_left_text_color` | `#666666` | `#999999` | 卡片正文 |
| `--footer_text_color` | `#888888` | `#666666` | 辅助文字 |
| `--fill` | `#333333` | `#dddddd` | SVG 图标填充 |

### 毛玻璃变量（已实现）

| 变量名 | 默认值 | 说明 |
|--------|--------|------|
| `--bg_image` | `none` | 背景图 URL（由 JS 动态设置） |
| `--bg_blur` | `0px` | 模糊强度（0=关闭） |
| `--bg_overlay_opacity` | `0.85` | 遮罩不透明度 |
| `--item_bg_alpha` | `var(--item_bg_color)` | 卡片背景（启用模糊时变为半透明） |

## 三、后台设置（HomepageAdmin 插件）

路径：**Typecho 后台 → 设置 → HomepageAdmin** → 滚动到「背景设置」

| 设置项 | 类型 | 说明 |
|--------|------|------|
| 背景图片 | 文件上传 | 上传 jpg/png/webp/gif，自动存到 `data/bg/bg.*`，可选「清除背景图」 |
| 毛玻璃模糊强度 | 数字 (0-50) | 0 = 关闭毛玻璃；数值越大越模糊 |
| 遮罩不透明度 | 文本 (0~1) | 背景图上的半透明遮罩层浓度 |
| 主题色 | 颜色选择器 | 修改全站强调色（按钮、链接、悬停高亮） |

设置保存后会同时影响：
- **主页**（index.html）
- **子页面**（相册、开源、百宝箱）
- **博客**（所有 PHP 页面）
- **登录页**（typecho/admin/login.php）

## 四、毛玻璃效果实现原理

```
body 背景: var(--bg_image) center/cover fixed, var(--main_bg_color)
                │
    body::before (遮罩层)
    background: var(--main_bg_color)
    opacity: var(--bg_overlay_opacity)
    z-index: -1
                │
    所有卡片 (backdrop-filter)
    .left-div, .projectItem, .iconItem, .switch,
    .quotes-area, footer, .tc-main, .bulletin-main,
    .bulletin-item, .site-btn, .album-card, .repo-item,
    .card, .blog-post, .blog-post-full,
    .blog-comments-section, .blog-post-nav a,
    .blog-pagination a {
      backdrop-filter: blur(var(--bg_blur));
      background: var(--item_bg_alpha);
    }
```

- `--bg_blur` = 0px 时：无模糊效果，`--item_bg_alpha` 回退到 `--item_bg_color` 纯色
- `--bg_blur` > 0px 时：JS 将 `--item_bg_alpha` 设为半透明 rgba，配合模糊形成毛玻璃
- 亮/暗切换时，JS 自动调整 `--item_bg_alpha` 的颜色（亮色用白底、暗色用灰底）

## 五、子页面 & 博客配置加载

所有子页面加载 `data/config/config.json` 并应用：

```
fetch → 设置 document.title + favicon
      → 设置 --bg_image / --bg_blur / --bg_overlay_opacity / --purple_text_color
      → 注入 customCss（<style>）
      → 注入 customHeadCode（<script>/<link> 等）
```

**文件列表：**

| 文件 | 加载方式 |
|------|----------|
| `index.html` | `script.js` 的 `applyConfig()` |
| `gallery/index.html` | `<head>` 内联 script |
| `opensource/index.html` | `<head>` 内联 script |
| `treasure/index.html` | `<head>` 内联 script |
| `blog/*.php` | `<head>` 内联 script |
| `typecho/admin/login.php` | PHP 直接读取 JSON + 注入 CSS |

## 六、自定义代码

在后台「高级设置」中可添加：

- **自定义 Head 代码**：插入 `<link>`, `<meta>`, `<script>` 等到 `<head>`
- **自定义 CSS**：覆盖任意样式（优先级等于内联 style）

自定义代码会应用到主页和所有子页面（通过内联 script 注入）。

## 七、注意事项

- `backdrop-filter: blur()` 需要 `-webkit-backdrop-filter` 前缀（已在 CSS 中添加）
- 背景图片建议控制在 1920×1080 以内，过大会影响性能
- `root.css` 中的 `--card_filter` 和 `--back_filter` 为预留变量，当前未使用
- 所有 CSS 变量均有 fallback，缺失时不会报错
