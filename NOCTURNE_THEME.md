# 夜幕 · Nocturne 主题

> 一套「冷调深色」的界面视觉方案，可整份搬到其它项目。
> 配套文件：**`nocturne-theme.css`**（独立版，复制即用，不含任何布局属性）
> 在线演示：`.workbuddy/preview/nocturne/demo.html`

---

## 一、一句话概括

**冷调深色 + 大圆角 + 强毛玻璃 + 青玉点缀 + 带青调的彩色阴影。**

和常见的「暗色模式」最大的区别在三点：底色不是纯黑而是带蓝的墨色；阴影不是纯黑而是带青；卡片是「玻璃片」而不是「实心块」。

---

## 二、五条设计规则

| 维度 | 做法 | 关键数值 | 为什么 |
|------|------|---------|--------|
| **底色** | 深蓝墨而不是纯黑 | 亮 `#eef1f5` / 暗 `#0b0e12` | 纯黑（`#000`）在 OLED 上边缘发「硬」，且与阴影无法区分；带一点蓝的墨色更耐看，也给青色强调色留了底 |
| **强调色** | 青玉（teal），不用蓝也不用电光紫 | 亮 `#17706a` / 暗 `#2ec4b6` | 青色在深浅两套底色上都能保证对比度，且不与常见的「科技蓝」撞脸 |
| **形状** | 卡片 16px 大圆角，小控件 10px，浮层 22px | `--nc-radius: 16px` | 大圆角降低「表格感」；但标签/按钮必须小一号，否则满屏胶囊 |
| **材质** | 毛玻璃 + **1px 内高光** | `blur(16px)` + `inset 0 1px 0 rgba(255,255,255,.07)` | 内高光是「玻璃折射」的关键：没有它，半透明卡片看起来只是一块发灰的矩形 |
| **光影** | 阴影带青调，不用纯黑 | `rgba(4,28,32,.55)` / `rgba(0,0,0,.85)` | 纯黑阴影在冷色背景上会显脏；带一点青的阴影和底色同一色系，更自然 |

另外两条：
- **层次靠描边，不靠阴影**：卡片描边是「青玉 18% 透明」，悬停提到 45% —— 像一束光照上去。
- **背景不能是纯平的**：两团极淡的青色径向渐变 + 一层 4.5% 的噪点，打散「纯色数字感」。

---

## 三、色板

### 亮色

| 用途 | 变量 | 色值 | 对比度（实测） |
|------|------|------|--------------|
| 页面底 | `--nc-bg` | `#eef1f5` | — |
| 卡片 / 面板 | `--nc-surface` | `#ffffff` | — |
| 次级面板（表头/代码块） | `--nc-surface-2` | `#f6f8fa` | — |
| 悬停底 | `--nc-hover` | `#e2e8ee` | — |
| 正文 | `--nc-text` | `#14181d` | **15.73 : 1**（AAA） |
| 次要文字 | `--nc-text-muted` | `#5a6672` | **5.87 : 1**（AA） |
| 弱文字 / 页脚 | `--nc-text-faint` | `#5f6a76` | **4.87 : 1**（AA） |
| 强调色 | `--nc-accent` | `#17706a` | 5.20 / 5.90（AA） |
| 强调色上的文字 | `--nc-on-accent` | `#ffffff` | 5.90（AA） |

### 暗色

| 用途 | 变量 | 色值 | 对比度（实测） |
|------|------|------|--------------|
| 页面底 | `--nc-bg` | `#0b0e12` | — |
| 卡片 / 面板 | `--nc-surface` | `#171d27` | — |
| 次级面板 | `--nc-surface-2` | `#1c2430` | — |
| 悬停底 | `--nc-hover` | `#212b38` | — |
| 正文 | `--nc-text` | `#e6edf4` | **16.38 : 1**（AAA） |
| 次要文字 | `--nc-text-muted` | `#8b9aa8` | **5.87 : 1**（AA） |
| 弱文字 / 页脚 | `--nc-text-faint` | `#78848f` | **5.06 : 1**（AA） |
| 强调色 | `--nc-accent` | `#2ec4b6` | 8.92 / 7.80（AAA） |
| 强调色上的文字 | `--nc-on-accent` | `#0b0e12` | 8.92（AAA） |

> **⚠ 两个必须知道的坑**
>
> 1. **暗色的青玉很亮，按钮文字必须用深色。** `#2ec4b6` 上放白字只有 **2.17 : 1**（完全不合格），放 `#0b0e12` 才是 8.92。所以主题里用 `--nc-on-accent` 统一控制按钮文字色，亮暗自动反转。
> 2. **原稿的亮色页脚 `#8b96a2` 只有 2.65 : 1**，达不到 AA。本文件已换成 `#5f6a76`（4.87）。同理暗色页脚从 `#67737f`（3.99）换成 `#78848f`（5.06）。

---

## 四、材质与光影：三个公式

### 4.1 卡片阴影（夜幕和普通暗色的分水岭）

```css
/* 亮色 */
--nc-shadow:
  inset 0 1px 0 rgba(255, 255, 255, 0.06),   /* ① 顶部内高光 */
  0 10px 28px -14px rgba(4, 28, 32, 0.55);   /* ② 带青调的投影 */

/* 暗色 */
--nc-shadow:
  inset 0 1px 0 rgba(255, 255, 255, 0.07),
  0 14px 34px -16px rgba(0, 0, 0, 0.85);
```

- **① 内高光**：一条 1px 的白色高光贴在卡片顶部内侧。这是「玻璃边缘被光照到」的物理暗示。**没有它，半透明卡片会显得发灰发脏。**
- **② 带青阴影**：`rgba(4,28,32,...)` —— 红绿蓝不平衡，蓝偏高，所以投出来是冷调的。
- **负扩散（`-14px`）**：把阴影往里收，只留一圈柔和的外扩，避免卡片「飘起来」。

### 4.2 毛玻璃

```css
/* 底色取「卡片色」，不是「页面底色」 */
background-color: color-mix(in srgb, var(--nc-surface) 72%, transparent);
backdrop-filter: blur(16px);
```

> **⚠ 最容易踩的坑**：如果用页面底色（`--nc-bg`）做半透明底，在没有背景图的情况下，卡片会和页底融成一片、几乎看不见。
> **必须用卡片色**，这样有无背景图都成立。

### 4.3 环境光晕

两团径向渐变，固定在视口，不参与布局：

```css
body::before {
  content: "";
  position: fixed;
  inset: 0;
  z-index: -1;
  pointer-events: none;
  background:
    radial-gradient(1100px 560px at 12% -8%,
      color-mix(in srgb, var(--nc-accent) 13%, transparent), transparent 68%),
    radial-gradient(820px 460px at 108% 18%,
      color-mix(in srgb, var(--nc-accent) 9%, transparent), transparent 70%);
}
```

左上角一团大的（13%），右上一团小的（9%）。**浓度不要超过 15%**，否则就变成「彩色背景」而不是「环境光」了。

---

## 五、完整代码

> 以下为核心片段。完整版见 **`nocturne-theme.css`**（12 节，含降级与打印样式）。

### 5.1 令牌

```css
:root {
  --nc-bg: #eef1f5;
  --nc-surface: #ffffff;
  --nc-surface-2: #f6f8fa;
  --nc-hover: #e2e8ee;

  --nc-text: #14181d;
  --nc-text-muted: #5a6672;
  --nc-text-faint: #5f6a76;

  --nc-accent: #17706a;
  --nc-accent-soft: color-mix(in srgb, var(--nc-accent) 9%, transparent);
  --nc-accent-line: color-mix(in srgb, var(--nc-accent) 22%, transparent);
  --nc-accent-line-strong: color-mix(in srgb, var(--nc-accent) 45%, transparent);
  --nc-on-accent: #ffffff;

  --nc-radius: 16px;
  --nc-radius-sm: 10px;
  --nc-radius-lg: 22px;

  --nc-hairline: 1px;
  --nc-shadow: inset 0 1px 0 rgba(255,255,255,.06), 0 10px 28px -14px rgba(4,28,32,.55);
  --nc-shadow-hover: inset 0 1px 0 rgba(255,255,255,.08), 0 14px 34px -14px rgba(4,28,32,.62);

  --nc-glass: 72%;
  --nc-blur: 16px;
  --nc-grain: 0.045;
}

:root[data-theme="dark"],
html[data-theme="dark"] {
  --nc-bg: #0b0e12;
  --nc-surface: #171d27;
  --nc-surface-2: #1c2430;
  --nc-hover: #212b38;

  --nc-text: #e6edf4;
  --nc-text-muted: #8b9aa8;
  --nc-text-faint: #78848f;

  --nc-accent: #2ec4b6;
  --nc-on-accent: #0b0e12;      /* 关键：深色文字 */

  --nc-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 14px 34px -16px rgba(0,0,0,.85);
  --nc-shadow-hover: inset 0 1px 0 rgba(255,255,255,.09), 0 18px 40px -16px rgba(0,0,0,.9);

  --nc-grain: 0.055;
}
```

跟随系统暗色的写法（`data-theme="light"` 可不跟随）：

```css
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) { /* 同上的暗色覆盖 */ }
}
```

### 5.2 面板材质

```css
.nc-surface {
  background-color: var(--nc-surface);
  border: var(--nc-hairline) solid var(--nc-accent-line);
  border-radius: var(--nc-radius);
  box-shadow: var(--nc-shadow);
  color: var(--nc-text);
  transition: background-color .3s ease, border-color .3s ease,
              box-shadow .3s ease, transform .25s ease;
}

.nc-surface:hover {           /* 悬停：描边"亮起来" */
  border-color: var(--nc-accent-line-strong);
  box-shadow: var(--nc-shadow-hover);
}
```

### 5.3 芯片与按钮

```css
/* 小控件统一 10px 圆角 + 淡青底 */
.nc-chip {
  background-color: var(--nc-accent-soft);
  border: var(--nc-hairline) solid var(--nc-accent-line);
  border-radius: var(--nc-radius-sm);
  color: var(--nc-text-muted);
}

.nc-btn-accent {
  background-color: var(--nc-accent);
  border-radius: var(--nc-radius-sm);
  color: var(--nc-on-accent);   /* 亮暗自动反转 */
}

.nc-btn-ghost {
  background-color: transparent;
  border: var(--nc-hairline) solid var(--nc-accent-line);
  border-radius: var(--nc-radius-sm);
  color: var(--nc-text-muted);
}
.nc-btn-ghost:hover {
  background-color: var(--nc-accent-soft);
  border-color: var(--nc-accent-line-strong);
  color: var(--nc-text);
}
```

### 5.4 毛玻璃开关

```css
html.nc-glass .nc-surface,
html.nc-glass .nc-panel {
  background-color: color-mix(in srgb, var(--nc-surface) var(--nc-glass), transparent);
  backdrop-filter: blur(var(--nc-blur));
  -webkit-backdrop-filter: blur(var(--nc-blur));
}
```

### 5.5 噪点

```css
html.nc-grain body::after {
  content: "";
  position: fixed;
  inset: 0;
  z-index: 9998;
  pointer-events: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='180' height='180'%3E%3Cfilter id='g'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.82' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='180' height='180' filter='url(%23g)'/%3E%3C/svg%3E");
  background-size: 180px 180px;
  opacity: var(--nc-grain);       /* 亮 0.045 / 暗 0.055 */
  mix-blend-mode: soft-light;     /* 关键：柔光混合，不抢内容 */
}
```

### 5.6 入场动效

```css
@keyframes nc-rise {
  from { opacity: 0; transform: translateY(12px); }
  to   { opacity: 1; transform: none; }
}

.nc-rise {
  animation: nc-rise .5s cubic-bezier(.22, .61, .36, 1) backwards;
  animation-delay: calc(var(--nc-i, 0) * 60ms);
}
```

- 用 `backwards` 填充：动画结束**不残留** transform，所以不会盖掉 hover 的位移。
- `--nc-i` 控制顺序（`style="--nc-i:2"`），也可以给容器加 `.nc-stagger` 让子元素自动错开。

### 5.7 降级

```css
/* 不支持 backdrop-filter：退回实色，别糊掉 */
@supports not (backdrop-filter: blur(1px)) {
  html.nc-glass .nc-surface { background-color: var(--nc-surface); }
}

/* 尊重系统「减少动态效果」 */
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: .001ms !important;
    transition-duration: .001ms !important;
  }
}
```

---

## 六、怎么套到你自己的项目

### 三步

```html
<!-- 1. 引入 -->
<link rel="stylesheet" href="nocturne-theme.css">

<!-- 2. 想做成卡片的地方加 class -->
<div class="nc-surface">…</div>

<!-- 3. 想全局开毛玻璃 / 噪点，加在 <html> 上 -->
<html class="nc-glass nc-grain">
```

### 不想改 HTML？直接替换选择器

把 `.nc-surface` 换成你自己项目里卡片的类名即可，属性都是通用的：

```css
/* 你的项目里可能是这样写的 */
.card, .panel, .post-item, .sidebar-block {
  background-color: var(--nc-surface);
  border: var(--nc-hairline) solid var(--nc-accent-line);
  border-radius: var(--nc-radius);
  box-shadow: var(--nc-shadow);
}

.card:hover, .panel:hover {
  border-color: var(--nc-accent-line-strong);
  box-shadow: var(--nc-shadow-hover);
}
```

> 主题**只碰这些属性**：`background-color` / `border-*` / `border-radius` / `box-shadow` / `color` / `font-family` / `transition` / `filter`。
> **没有任何页面排布属性**（margin / padding / display / flex / grid / 元素定位），所以不会和你的布局打架。
> 全文唯一涉及尺寸的是两处纯装饰层：滚动条宽高 `10px`、以及光晕/噪点覆盖层的 `position: fixed; inset: 0` —— 它们不参与文档流，也不改变任何元素的位置与大小。

### 用别的方案时

| 场景 | 做法 |
|------|------|
| Tailwind | 在 `tailwind.config` 里把上表色值映射成 `theme.extend.colors`，圆角用 `borderRadius.night = '16px'` |
| CSS-in-JS / 组件库 | 把 `--nc-*` 一组变量挂到根节点，组件内部只引用变量 |
| 已有主题系统 | 只需覆盖你的「背景/卡片/文字/强调」四个语义变量，指向夜幕的色值即可 |

---

## 七、常见的「照抄会翻车」清单

| # | 坑 | 后果 | 正确做法 |
|---|----|------|---------|
| 1 | 毛玻璃用页面底色做半透明底 | 无背景图时卡片隐形 | 用**卡片色** `--nc-surface` |
| 2 | 暗色青玉按钮配白字 | 2.17:1，几乎看不清 | 用深色 `--nc-on-accent: #0b0e12` |
| 3 | 漏掉 1px 内高光 | 半透明卡片发灰发脏 | `inset 0 1px 0 rgba(255,255,255,.07)` |
| 4 | 阴影用纯黑 | 冷色底上显脏 | 亮色用 `rgba(4,28,32,…)` 带青调 |
| 5 | 光晕浓度开太大（>20%） | 变成彩色背景，抢内容 | 13% / 9% 封顶 |
| 6 | 噪点用 `normal` 混合 | 满屏灰点、文字发毛 | 必须 `mix-blend-mode: soft-light` |
| 7 | 所有控件都用 16px 圆角 | 满屏胶囊 | 小控件降到 10px |
| 8 | 大量卡片同时开 `backdrop-filter` | 滚动掉帧（尤其移动端） | 只给浮层/首屏卡片开，或降 `--nc-blur` 到 8px |
| 9 | 只做暗色不做亮色 | 亮色模式下白得刺眼 | 两套都要，亮色不是「暗色的反色」而是独立调过 |

> **性能提示**：`backdrop-filter` 是 GPU 密集属性。如果页面有 20+ 张卡片，建议只给「吸顶栏 / 弹窗 / 首屏 3 张卡」开毛玻璃，其余用实色。

---

## 八、和原站点（个人网站项目）的对应关系

原项目用两层变量：`--x_*`（原始值）→ `--main_bg_color` 等（按明暗解析）。独立版把中间那层省掉了，直接用 `--nc-*`。

| 独立版 | 原项目 |
|--------|--------|
| `--nc-bg` | `--x_bg_light` / `--x_bg_dark` |
| `--nc-surface` | `--x_item_bg_light` / `--x_item_bg_dark` |
| `--nc-hover` | `--x_hover_light` / `--x_hover_dark` |
| `--nc-text` | `--x_text_light` / `--x_text_dark` |
| `--nc-text-muted` | `--x_item_text_light` / `--x_item_text_dark` |
| `--nc-text-faint` | `--x_footer_light` / `--x_footer_dark` |
| `--nc-accent` | `--x_theme_light` / `--x_theme_dark` |
| `--nc-glass` | `--x_glass_pct` |
| `--nc-radius` | `--sk_radius` |
| `--nc-shadow` | `--sk_shadow` |
| `--nc-accent-line` | `--sk_border_c` |

原站点的实现见 `html/static/css/skins.css`（`html[data-skin="nocturne"]` 段），布局相关见 `layouts.css`（本文档不含）。

---

## 九、参数速查

| 想调什么 | 改哪个 |
|---------|--------|
| 圆角大小 | `--nc-radius`（16px） |
| 玻璃强度 | `--nc-blur`（16px） |
| 玻璃通透度 | `--nc-glass`（72%，越小越透） |
| 描边明显程度 | `--nc-accent-line`（22%）/ `--nc-accent-line-strong`（45%） |
| 阴影轻重 | `--nc-shadow` 的第三个值 `-14px`（负越大越薄） |
| 噪点浓度 | `--nc-grain`（0.045 / 0.055） |
| 强调色 | `--nc-accent` + 记得同步 `--nc-on-accent` 的明暗 |
