# 主题自定义指南

本系统的主题系统由 **CSS 变量** 驱动，支持亮色/暗色主题、毛玻璃效果和主题色自定义。

---

## 一、CSS 变量体系

所有主题变量定义在 `html/static/css/root.css` 中。

### 颜色变量

| 变量名 | 亮色值 | 暗色值 | 用途 |
|--------|--------|--------|------|
| `--main_bg_color` | `#f5f5f0` | `#121212` | 页面背景色 |
| `--main_text_color` | `#222222` | `#ececec` | 正文颜色 |
| `--purple_text_color` | `#c07050` | `#e8855e` | 强调色（按钮/链接/悬停） |
| `--gradient` | 暖橙渐变 | 暖红渐变 | Logo/按钮渐变 |
| `--item_bg_color` | `#ffffff` | `#1e1e1e` | 卡片/组件背景 |
| `--item_hover_color` | `#f0ece8` | `#2a2a2a` | 悬停态/边框色 |
| `--item_left_title_color` | `#222222` | `#ececec` | 卡片标题 |
| `--item_left_text_color` | `#666666` | `#999999` | 卡片正文 |
| `--footer_text_color` | `#888888` | `#666666` | 辅助文字 |
| `--fill` | `#333333` | `#dddddd` | SVG 图标填充色 |
| `--left_tag_item` | `#e8e4e0` | `#2a2a2a` | 标签背景色 |
| `--section_title_color` | `#000000` | `#e0e0e0` | 区块标题色 |

### 毛玻璃变量

| 变量名 | 默认值 | 说明 |
|--------|--------|------|
| `--bg_image` | `none` | 背景图 URL（由 JS 动态设置） |
| `--bg_blur` | `0px` | 模糊强度（0=关闭） |
| `--bg_overlay_opacity` | `0.85` | 背景遮罩不透明度 |
| `--item_bg_alpha` | `var(--item_bg_color)` | 卡片背景（启用模糊时变为半透明 rgba） |

### GitHub 贡献图颜色

| 变量名 | 亮色值 | 暗色值 | 说明 |
|--------|--------|--------|------|
| `--c0` | `#ebedf0` | `#161b22` | 无贡献 |
| `--c1` | `#9be9a8` | `#01311f` | 一级贡献 |
| `--c2` | `#40c463` | `#034525` | 二级贡献 |
| `--c3` | `#30a14e` | `#0f6d31` | 三级贡献 |
| `--c4` | `#216e39` | `#00c647` | 四级贡献 |
| `--cs0` | `#f3e8ff` | `#f3e8ff` | 贪吃蛇颜色 |
| `--cs1` | `#d8b4fe` | `#d8b4fe` | 贪吃蛇颜色 |
| `--cs2` | `#a855f7` | `#c084fc` | 贪吃蛇颜色 |
| `--cs3` | `#7c3aed` | `#a855f7` | 贪吃蛇颜色 |

---

## 二、修改主题色

### 方法 1：通过管理后台

1. 登录 Typecho 后台 → 主页配置
2. 滚动到「背景设置」→ 使用颜色选择器选择主题色
3. 保存后自动应用到全站

### 方法 2：直接编辑 JSON

修改 `data/config/config.json` 中的 `themeColor` 字段：

```json
{
  "themeColor": "#a855f7"
}
```

> 主题色会影响：`--purple_text_color`（强调色）、`--gradient`（渐变背景）

---

## 三、添加新的 CSS 变量

假设你想添加一个 "卡片边框圆角" 变量：

1. 在 `root.css` 的亮色和暗区块中分别添加：

```css
html {
  --card_radius: 10px;
  /* ... 其他变量 */
}
html[data-theme="Dark"] {
  --card_radius: 14px;
  /* ... 其他变量 */
}
```

2. 在 `style.css` 中使用：

```css
.projectItem {
  border-radius: var(--card_radius, 10px);
}
```

3. 后台「高级设置 → 自定义 CSS」中也可覆盖：

```css
:root {
  --card_radius: 16px;
}
```

---

## 四、毛玻璃效果原理

```
Body 背景: var(--bg_image) center/cover fixed, var(--main_bg_color)
               │
    body::before (遮罩层)
    background: var(--main_bg_color)
    opacity: var(--bg_overlay_opacity)
    z-index: -1
               │
    所有卡片 (backdrop-filter: blur)
    .left-div, .projectItem, .iconItem, 等
```

**实现机制：**
- `--bg_blur = 0px` 时：无模糊，`--item_bg_alpha` 回退到纯色 `--item_bg_color`
- `--bg_blur > 0px` 时：JS 将 `--item_bg_alpha` 设为半透明 rgba（亮色 `rgba(255,255,255,0.55)`，暗色 `rgba(30,30,30,0.6)`），配合 `backdrop-filter: blur()` 形成毛玻璃
- 所有卡片类元素（约 20 个选择器）都已添加 `backdrop-filter`

**开启步骤：**
1. 上传背景图（后台或直接替换 `data/bg/bg.*`）
2. 后台设置模糊强度（1-50px）
3. 调整遮罩不透明度（默认 0.85）

---

## 五、自定义背景图片

1. 上传到 `data/bg/` 目录（支持 jpg/png/webp/gif）
2. 修改 `data/config/config.json`：
   ```json
   {
     "bgImage": "/data/bg/bg.jpg",
     "bgBlur": "8",
     "bgOverlayOpacity": "0.75"
   }
   ```
3. 或通过后台「背景设置」上传和管理

---

## 六、自定义代码注入

后台「高级设置」提供两处注入点：

### 自定义 Head 代码
可以插入 `<link>`, `<meta>`, `<script>` 等标签到页面 `<head>`：

```html
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+SC:wght@400;700&display=swap" rel="stylesheet">
<script defer src="https://umami.example.com/script.js" data-website-id="xxx"></script>
```

### 自定义 CSS
覆盖任意样式（优先级等于内联 style）：

```css
.welcome {
  font-size: 48px;
}
.projectItem {
  border-radius: 20px;
}
```

> 自定义代码会自动注入到主页和所有子页面（博客、相册、百宝箱、开源）。

---

## 七、子页面配置加载规范

所有子页面通过内联 script 加载 `data/config/config.json` 并应用：

```javascript
fetch("../data/config/config.json")
  .then(function(r){ return r.json(); })
  .then(function(c){
    // 1. 设置 document.title + favicon
    // 2. 设置 --bg_image / --bg_blur / --bg_overlay_opacity
    // 3. 设置 --purple_text_color / --gradient
    // 4. 注入 customCss（<style>）
    // 5. 注入 customHeadCode（<script>/<link> 等）
  });
```

**需要配置加载的页面：**

| 文件 | 说明 |
|------|------|
| `html/index.html` | 通过 `script.js` 的 `loadConfig()` 加载 |
| `html/gallery/index.html` | `<head>` 内联 script |
| `html/opensource/index.html` | `<head>` 内联 script |
| `html/treasure/index.html` | `<head>` 内联 script |
| `html/blog/*.php` | `<head>` 内联 script |
| `html/typecho/admin/login.php` | PHP 直接读取 JSON + 注入 CSS |

> 新增子页面时，务必复制这一段配置加载内联脚本。

---

## 八、响应式设计

### 断点

| 断点 | 行为 |
|------|------|
| `1150px` | 站点卡片从 4 列变为 2 列 |
| `800px` | 左侧栏隐藏，头像移到右侧，字体缩小，蛇图全宽，浮动布局变纵向 |

### 添加新断点

在 `style.css` 的 `@media` 规则中：

```css
@media (max-width: 600px) {
  .projectItem {
    width: 100%;
  }
}
```

---

## 九、字体系统

| 系列 | 字体文件 | 用途 |
|------|----------|------|
| `body` | `Ubuntu-Regular.ttf` | 正文字体 |
| `title` | `Pacifico-Regular.ttf` | 渐变标题字体 |

替换字体：

1. 将新字体放入 `html/static/fonts/`
2. 修改 `style.css` 的 `@font-face` 定义
3. 覆盖 `font-family` 属性

```css
body {
  font-family: "Noto Sans SC", "body", sans-serif;
}
```
