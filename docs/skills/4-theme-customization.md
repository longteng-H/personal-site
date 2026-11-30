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
| `--item_bg_alpha` | `var(--item_bg_color)` | 卡片背景（启用模糊时变为半透明 `color-mix`） |
| `--glass_pct` | `55%` | 毛玻璃卡片不透明度百分比（后台「毛玻璃卡片透明度」） |

### UI 效果层变量（v1.2 新增）

| 变量名 | 默认值 | 说明 |
|--------|--------|------|
| `--grain_opacity` | `0.045` | 颗粒噪点浓度，仅在 `<html class="grain-on">` 时生效 |
| `--z_bg` | `-1` | 背景层 |
| `--z_content` | `1` | 内容层 |
| `--z_sticky` | `60` | 吸顶导航 / 吸底保存条 |
| `--z_overlay` | `9998` | 遮罩层 |
| `--z_modal` | `99999` | 弹窗 |
| `--z_loader` | `999999` | 加载动画 |

> z-index 规范表用于替代散落在各处的 `9999` 之类魔法数字，新增浮层请复用这些变量。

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
- `--bg_blur = 0px` 时：无模糊，`--item_bg_alpha` 回退到纯色 `--item_bg_color`（`<html>` 上无 `glass-on` 类）
- `--bg_blur > 0px` 时：theme.js 给 `<html>` 加 `glass-on` 类，
  `--item_bg_alpha` 变为 `color-mix(in srgb, var(--item_bg_color) var(--glass_pct), transparent)`
  > ⚠ 底色取的是**卡片色**（`--item_bg_color`）而不是页面底色（`--main_bg_color`）。
  > 用页面底色会让卡片和背景融成一片 —— 没上传背景图时卡片几乎看不见。
- 透明度由 `--glass_pct` 控制（后台「毛玻璃卡片透明度」，默认 55%）
- 亮/暗切换时底色随 `--item_bg_color` 自动适配，无需 JS 重新计算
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

> **v1.1 起已统一**：所有页面只需在 `<head>` 末尾加一行

```html
<script src="<相对路径>/static/js/theme.js" data-title-suffix="相册"></script>
```

`theme.js` 通过**自身 `script.src` 反推站点根**，因此主页、子目录、博客页、登录页
用同一行即可，无需按层级改路径；`data-title-suffix` 为可选项，用于给页面标题加后缀。
它负责：读取 `data/config/config.json` → 应用标题/favicon → 注入配色与皮肤 →
注入 `customCss` / `customHeadCode` → 写 `localStorage` 缓存供下次首屏秒用。

下面是它内部等价做的事（新增页面若必须手写内联脚本时参考）：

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

> **首选做法**：新增子页面直接引 `theme.js` 一行，不要再复制内联脚本。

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

---

## 十、后台可调主题项（新增）

自 v1.1 起，后台「主页配置 → 主题与样式」提供以下可视化设置，全部由
`static/js/theme.js` 注入为 `--x_*` 变量；**留空即使用默认值**，不影响原有外观。

| 后台设置 | 注入变量 | 默认 |
|----------|----------|------|
| 主题色（亮 / 暗） | `--x_theme_light` / `--x_theme_dark` | `#c07050` / `#e8855e` |
| 页面底色（亮 / 暗） | `--x_bg_light` / `--x_bg_dark` | `#f5f5f0` / `#121212` |
| 卡片背景（亮 / 暗） | `--x_item_bg_light` / `--x_item_bg_dark` | `#ffffff` / `#1e1e1e` |
| 悬停边框色（亮 / 暗） | `--x_hover_light` / `--x_hover_dark` | `#f0ece8` / `#2a2a2a` |
| 正文颜色（亮 / 暗） | `--x_text_light` / `--x_text_dark` | `#222222` / `#ececec` |
| 卡片正文色（亮 / 暗） | `--x_item_text_light` / `--x_item_text_dark` | `#666666` / `#999999` |
| 辅助文字色（亮 / 暗） | `--x_footer_light` / `--x_footer_dark` | `#888888` / `#666666` |
| 区块标题色（亮 / 暗） | `--x_section_title_light` / `--x_section_title_dark` | `#000000` / `#e0e0e0` |
| 背景填充 / 位置 / 滚动 | `--bg_size` / `--bg_position` / `--bg_attachment` | `cover` / `center` / `fixed` |
| 遮罩不透明度 | `--bg_overlay_opacity` | `0.85` |
| 毛玻璃卡片透明度 | `--glass_pct` | `55%` |
| 卡片圆角 | `--card_radius` | `12px` |
| 卡片阴影 | （动态样式） | 无 |
| 内容区最大宽度 | （动态样式） | `1200px` |
| 基础字号 | （动态样式 `html{font-size}`） | `16px` |
| 字体 | （动态样式 `body{font-family}`） | Ubuntu + 雅黑 |

**明暗分离原理**：theme.js 只注入与主题无关的 `--x_*` 原始值，
由 `root.css` 的 `html` 与 `html[data-theme="Dark"]` 两套选择器分别解析，
所以切换明暗时**不需要 JS 重新计算**。

**按需注入**：圆角、阴影、内容宽度、基础字号、字体属于「结构性」设置，
仅当后台填了值时才注入一段动态 `<style>`，否则完全不干预默认样式。

---

## 十一、界面风格（皮肤）系统

皮肤系统是 v1.2 新增的「整套视觉性格」开关，与上面的「CSS 变量」是两层东西：

- `root.css` 定义**基础默认值**（改动前的原版外观）
- `skins.css` 定义**每套皮肤的覆盖值**（配色 / 圆角 / 描边 / 阴影 / 字体 / 纹理）
- 后台填写的值由 `theme.js` 写成**行内样式**，优先级最高

**切换皮肤只改变视觉，不改 HTML 结构与布局**，所以不会破坏任何功能。

### 11.1 文件与加载顺序

| 文件 | 作用 |
|------|------|
| `html/static/css/skins.css` | 皮肤定义 + UI 效果层（颗粒、动效开关、入场动画） |
| `html/static/js/theme.js` | 读配置 → 写 `html[data-skin="..."]` 与 `html.glass-on / .grain-on / .no-motion` |
| `html/typecho/admin/login.php` | 登录页由 PHP 服务端直接注入同样属性，避免闪烁 |

```html
<link rel="stylesheet" href=".../static/css/style.css">
<link rel="stylesheet" href=".../static/css/root.css">
<link rel="stylesheet" href=".../static/css/skins.css">   <!-- ★ 必须最后 -->
```

**`skins.css` 放在 `root.css` 之后**，否则皮肤规则会被基础样式盖掉。

### 11.2 四套皮肤

| key | 名称 | 视觉性格 | 自带推荐效果 |
|-----|------|----------|--------------|
| `classic` | 经典 | 改动前的原版外观；**不覆盖任何变量**，因此零回归 | — |
| `paper` | 纸感 | 暖米纸底、衬线展示字、4px 小圆角、发丝描边、几乎无阴影 | 颗粒开 |
| `nocturne` | 夜幕 | 冷调深色、16px 大圆角、强毛玻璃、青玉色、带色投影、环境光晕 | 毛玻璃 16px + 颗粒开 |
| `brutalist` | 粗野 | 纯黑白高对比、2px 硬描边、0 圆角、等宽字体、悬停位移压硬阴影 | — |

皮肤内部靠两类 token 描述自己：

```css
html[data-skin="paper"] {
  --sk_radius: 4px;        /* 统一圆角 */
  --sk_border: 1px;        /* 统一描边粗细 */
  --sk_shadow: none;       /* 统一阴影 */
  --x_bg_light: #f7f3ec;   /* 直接覆盖基础变量 */
  --x_theme_light: #b0501c;
  --x_glass_pct: 72%;
}
```

统一样式规则用 `:not()` 排除 classic，保证原版外观字节级不变：

```css
html[data-skin]:not([data-skin="classic"]) :is(.left-div, .projectItem, .iconItem, /* …约 20 个 */) {
  border-radius: var(--sk_radius, 12px);
  box-shadow:     var(--sk_shadow, none);
  border-width:   var(--sk_border, 0px);
  border-style:   solid;
  border-color:   var(--sk_border_c, transparent);
}
```

### 11.3 优先级链

```
后台填写的值   >   皮肤自带默认值   >   root.css 基础默认值
```

- **留空 = 跟随皮肤；填了值 = 强制覆盖**
- 「留空 = 跟随皮肤」的字段：`uiSkin`、`glassOn`、`grainOn`、`bgBlur`、
  `cardRadius`、`cardShadow`、`cardBorder`，以及七组配色
- **唯一例外是强调色**：`themeColor` / `themeColorDark` 由 `accentFollowSkin` 控制 —
  默认 `'1'`（跟随皮肤），设为 `'0'` 才使用自定义强调色。
  这样切到「夜幕」能得到完整的青玉色，而「经典」因为默认色本来就是 `#c07050`，切换前后毫无变化。

### 11.4 UI 效果开关

| 字段 | 取值 | 说明 |
|------|------|------|
| `uiSkin` | `classic` / `paper` / `nocturne` / `brutalist` | 当前风格 |
| `glassOn` | `''` / `1` / `0` | 毛玻璃总开关；留空跟随皮肤。开启但强度为 0 时自动补 12px |
| `bgBlur` | 数字 px | 模糊强度；留空或 `0` 跟随皮肤 |
| `itemBgAlpha` | `0 ~ 1` | 毛玻璃卡片透明度（写入 `--x_glass_pct`） |
| `grainOn` | `''` / `1` / `0` | 颗粒噪点叠加层 |
| `cardBorder` | `''` / `none` / `hairline` / `solid` | 卡片描边：跟随 / 无 / 细 1px / 粗 2px |
| `motionOn` | `''` / `0` | 留空 = 有动效；`0` = 关闭全部过渡与动画 |

对应 `<html>` 上的三个类：

| 类名 | 由来 | 效果 |
|------|------|------|
| `glass-on` | `glassOn` 解析结果 | 卡片底色改为半透明 + `backdrop-filter` |
| `grain-on` | `grainOn` 解析结果 | `body::after` 叠一层 `feTurbulence` 噪点（`soft-light`） |
| `no-motion` | `motionOn === '0'` | 关闭过渡/动画，但保留加载动画与打字光标 |

### 11.5 临时预览（不改动任何设置）

```
/?skin=paper                  只看风格
/?skin=nocturne&theme=Dark    风格 + 强制暗色
```

`?theme=` 仅影响本次浏览，**不会写入 Cookie**（`script.js` 的 `changeTheme(theme, persist)` 第二参控制）。
后台「界面风格」区块里也有「在新窗口预览所选风格」按钮。

### 11.6 新增一套皮肤

1. 在 `skins.css` 末尾加一块 `html[data-skin="你的key"] { --sk_radius: …; --x_bg_light: …; }`
2. 在 `theme.js` 的 `SKINS` 数组与 `SKIN_DEFAULTS` 表里登记 key 与推荐效果
3. 在插件 `config.php` 的 `$skinOptions` 里加一条（名称、描述、色卡、圆角）
4. 在 `login.php` 的 `$_skinWhitelist` / `$_skinDefs` 里同步登记

四处都登记，才不会出现「后台能选但前端不认」的情况。

### 11.7 动效细节（改动时注意）

- 皮肤切换是**渐变**而非跳变：卡片类元素有 0.3s 的 `background-color / border-color /
  box-shadow / border-radius` 过渡；`iconItem` 与 `switch` 因自身有 `width` 过渡而**被排除**
- 入场动效用 `animation-fill-mode: backwards`，动画结束不残留样式，所以不会压掉 hover 的 `transform`
- 关闭动效时会**保留**加载动画（`#zyyo-loading-center`）与打字光标（`.typed-cursor`）两处功能性动效
- 尊重系统偏好：`@media (prefers-reduced-motion: reduce)` 下自动降级

---

## 十二、界面布局（布局）系统

皮肤管「颜色」，布局管「排布」，两层正交、可自由组合（4 布局 × 4 风格 = 16 种）。

### 12.1 与皮肤的分工

| 层 | 文件 | 属性 | 切换机制 |
|----|------|------|----------|
| 皮肤层 | `static/css/skins.css` | 颜色 / 圆角 / 描边 / 阴影 / 字体 / 纹理 | `html[data-skin="…"]` |
| 布局层 | `static/css/layouts.css` | 排布 / 顺序 / 尺寸 / 间距 / 对齐 | `html[data-layout="…"]` |

两者**不覆盖同一个属性**，所以任意组合都不会互相破坏。页面里的引入顺序：

```html
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="css/root.css">
<link rel="stylesheet" href="css/skins.css">    <!-- 颜色 -->
<link rel="stylesheet" href="css/layouts.css">  <!-- 排布（必须最后） -->
```

### 12.2 可选布局

| key | 名称 | 改了什么 |
|-----|------|----------|
| `default` | 原版 | 无（`layouts.css` 里没有任何 `default` 规则） |
| `rail` | 侧轨 | `.zyyo-left` 固定 268px 整屏；`.zyyo-right` 右移；项目卡改整行横条；标题加左侧色条 |
| `gazette` | 杂志 | `.zyyo-left` 变吸顶横条；`content` 变 `grid` 双栏（公告左 / 技能右）；项目卡 2 列大卡 |
| `poster` | 海报 | `.zyyo-main` 单列；`.zyyo-left` 用 `order:2` 下沉；`content` 收窄居中 820px |

### 12.3 新增一套布局

1. 在 `layouts.css` 末尾加一段 `html[data-layout="你的key"] { … }`：
   **只允许改结构属性，且每条规则都必须带 `html[data-layout="…"]` 前缀**；
2. 在 `theme.js` 的 `LAYOUTS` 白名单里加 key；
3. 在插件 `config.php` 的 `$layoutOptions` 里加一条
   （`name` / `desc` / `tags` / `wire`＝线框图方块数量），并在 `.ly-wire-<key>` 里补对应的线框布局；
4. 在 `get-config.php` 不必改（默认值给 `default` 即可，未知值由 `theme.js` 回退）。

### 12.4 零冲突保证（校验方法）

```bash
# 1) 每条选择器都必须带前缀
grep -nE '^[^/*@[:space:]}].*\{' html/static/css/layouts.css   # 期望无裸选择器
# 2) 文件里不能出现 default 的规则
grep -n 'data-layout="default"' html/static/css/layouts.css     # 只允许出现在注释里
```

只要这两条成立，`data-layout="default"` 下 `layouts.css` 的影响就是**数学上的零** ——
这也是「换成原版即完全回到改动前」的依据。`php admin_test.php` 里已内置这两项回归检查。

### 12.5 预览参数

`?layout=rail`、`?layout=gazette`、`?layout=poster`，可与 `?skin=` / `?theme=` 串联；
全部**不写 Cookie、不落库**，刷新即恢复。
