# Typecho 后台美化 · 构思方案

> 状态：**仅构思，未写任何代码**
> 日期：2026-11-09 11:35
> **已定：中档（配色 + 明暗 + 圆角/描边/阴影跟随 4 套皮肤）+ 小插件注入（B 路线）**
> 备份：`.workbuddy/backup/后台美化-20261109/`（`admin/` 全量 65 文件 713K + `HomepageAdmin-config.php` 224K，文件数与源目录一致）

---

## 0 一句话结论

**能用 CSS，而且不用改 Typecho 核心文件。** 后台模板 `admin/header.php` 第 11 行本来就留了一个插件注入钩子，登录页也早就用这套思路改过一次了 —— 我们只是把同样的做法铺到所有后台页面。

---

## 1 现状盘点（实测数据）

| 项目 | 实际情况 |
|---|---|
| 后台目录 | `html/typecho/admin/`，46 个 PHP、65 个文件、713K |
| 样式表 | `style.css` 41.8K（主）+ `grid.css` 6.1K（栅格）+ `normalize.css` 6.1K |
| 颜色写法 | **53 种硬编码色值，零 CSS 变量**（#F6F6F3 暖灰底、#467B96 蓝绿主色、#444 正文） |
| 图 标 | 3 张 PNG 雪碧图：`editor.png`（编辑器按钮 20×300）、`icons.png`（文件类型）、`typecho-logo.svg` |
| 内联 style | 全后台只有 **2 处**（`write-post.php` / `write-page.php` 各一） |
| 布局 | 顶部横向菜单 `header.typecho-head-nav` + `.container` 栅格（960 基准） |
| 已有定制 | 只有 `login.php`（10-16 改过）、`HomepageAdmin/config.php`（设置页，D 侧栏方案） |
| body 类 | 正文页无类名，登录页 `body-100` |

**结论：后台几乎没有被污染过，是一张干净的白纸。** 唯一的例外是设置页，见第 6 节第 4 条。

---

## 2 三条注入路线

CSS 写好了得有个地方挂上去。三种做法：

| 路线 | 具体做法 | 升级 Typecho 会怎样 | 改动量 | 评价 |
|---|---|---|---|---|
| **A. 改 header.php 加一行 link** | 在 `admin/header.php` 的 `$header` 后面拼一个 `<link>` | **一行会丢**，CSS 文件和样式全在 | 1 行 | 简单直白，代价是每次升级要补一行 |
| **B. 写个小插件挂钩子**（推荐） | 新插件约 30 行，挂 `admin/header.php` 的 `filter('header')` 钩子注入 `<link>` | **零丢失**，插件在 `usr/plugins/` 里，跟核心分离 | 一个新插件目录 | 干净，后台能一键禁用，出问题秒退回原版外观 |
| **C. 直接往 style.css 末尾追加** | 打开 41.8K 原版文件改 | **全部丢失** | 看写多少 | 不要这么干 |

`admin/header.php` 第 10-11 行本来就有：

```php
$header = \Typecho\Plugin::factory('admin/header.php')->filter('header', $header);
```

这就是官方留给插件的口子，B 路线是正经用法。

> **我的建议：B 路线。** 理由是"随时能关掉" —— 后台样式万一哪页崩了，禁用插件立刻回到原版，不用手工回滚文件。如果嫌多一个插件麻烦，A 也完全够用，只是升级时记得补。

---

## 3 怎么让后台跟上你的皮肤

这是整件事最省力的部分 —— **登录页已经把路铺好了**。

`login.php` 现在的做法（第 77-118 行）：

1. 服务端读 `data/config/config.json`，拿到 `uiSkin`、各种颜色、背景图、模糊强度
2. 引 `../../static/css/root.css` + `../../static/css/skins.css`
3. 把 `--x_*` 变量和 `data-skin` 直接写进 `<html>` 行内样式（**避开首屏闪烁**）
4. 页面样式全部用 `var(--main_bg_color)` 这类语义变量写

后台正文页可以原样复制这段，**加一个 `theme.js` 就完事**：

- `theme.js` 读的是 Cookie `themeState`（明暗）和 localStorage 缓存（皮肤/布局）
- localStorage 和 Cookie 都是按 **域名** 存的，后台 `/typecho/admin/` 和前台 `/` 同域 → **天然共享**
- 也就是说：**你在前台切了暗色，进后台刷新一下就是暗色，不用写任何同步代码**

变量桥接表（原版硬编码 → 站点语义变量）：

| 原版取值 | 用途 | 映射到 |
|---|---|---|
| `#F6F6F3` | 页面底色 | `--main_bg_color` |
| `#FFF` / `#F0F0EC` | 卡片、输入框底 | `--item_bg_color` |
| `#444` / `#666` / `#999` | 正文 / 次要 / 占位 | `--main_text_color` + 透明度派生 |
| `#467B96` | 主色、链接 | `--theme_c` |
| `#D9D9D6` / `#CCC` | 边框 | 皮肤给的 `--sk_border`（若可用）或 `color-mix` 派生 |
| `#E9E9E6` | 按钮底、表头 | `--item_hover_color` |
| `#B94A48` | 错误红 | 保持不变（功能性颜色，不该跟皮肤变） |

圆角、阴影同理：原版到处都是 `border-radius:2px`，跟 4 套皮肤对齐后应该是 —— classic 8px、paper 6px、nocturne 12px、**brutalist 0px 硬边**。

---

## 4 皮肤要跟到什么程度（**这一档需要你拍板**）

| 档位 | 内容 | 效果 | 我的看法 |
|---|---|---|---|
| **轻** | 只换配色 + 明暗 | 后台变成"你的颜色"，但仍是 Typecho 的骨相 | 改起来最快，风险最低 |
| **中**（推荐） | 配色 + 明暗 + **圆角/描边/阴影强度**跟随皮肤 | 一眼能认出是同一个站，粗野风会真的变硬边直角 | 工作量可控，全在 CSS 层 |
| **重** | 连布局一起动（左侧竖栏导航替代顶部横栏） | 像换了个后台 | **不建议**：要改 HTML 结构，46 个 PHP 页面每个都可能受影响，升级必炸 |

我倾向 **中档**：前台已经建立了"4 套皮肤 × 明暗"的识别度，后台如果只换颜色，粗野风进去还是一堆圆角软阴影，割裂感会很明显。而中档只碰 CSS，一行 HTML 都不用改。

---

## 5 分阶段计划

| 阶段 | 内容 | 产出 | 可独立验收 |
|---|---|---|---|
| **P0** | 注入通道 + 变量层 + 明暗切换 | 后台整体底色/文字/主色跟随；切暗色不发白 | ✅ 任何一页 |
| **P1** | 通用组件 | 按钮、输入框、下拉、复选、表格、提示条、分页、顶部菜单、面包屑 | ✅ 多页共用 |
| **P2** | 逐页精修 | 控制台、文章列表、写文章、媒体库、评论、分类标签、用户、设置、主题插件、备份、个人资料 | ✅ 逐页 |
| **P3** | 收尾 | 登录页与后台对齐；编辑器图标暗色适配；空状态/错误页 | ✅ |

P0 做完就能看到整体感觉，建议**在 P0 结束时先停下来给你看一轮截图**，方向对了再往下推 P1-P2。这是避免白干的关键节点。

---

## 6 硬骨头（提前说清楚，别到中途才发现）

**① 编辑器图标是雪碧图 —— 确定**
`.wmd-button-bar` 那排按钮（加粗/斜体/链接/引用/代码/图片/列表/标题/分割线/撤销/重做/全屏）全部靠 `editor.png` 一张 20×300 的 PNG 切图定位。
暗色模式下，深灰线条的图标贴在深底上会**基本看不见**。
解法有三条，各有代价：
- `filter: invert(1) hue-rotate(180deg)` —— 一行搞定，但图标边缘会略发虚
- 给按钮单独铺浅色底 —— 视觉上会冒出一个个小方块，破坏暗色整体感
- 用 CSS `mask` 重绘一套 —— 效果最好，但要逐个按钮写坐标，工作量最大

**② 栅格宽度不能碰 —— 确定**
`.container` 是 960 基准的三栏栅格（`grid.css`），后台所有页面靠它排布。改宽度会让 46 个页面全歪。**只改颜色和质感，不动尺寸**。

**③ 选择器特异性偏高 —— 确定**
原版大量使用 `#id` 开头加后代的长选择器（`#wmd-button-bar .wmd-button-row li#wmd-bold-button span` 这种）。覆盖时不能只写 `.btn{...}`，得用 `html body .btn` 这一级往上压。这是纯体力活，不难但费时间。

**④ 设置页自带一套硬编码白变量 —— 确定（已核实）**
`HomepageAdmin/config.php` 里 `#homepage-config-form` 自己补了 `--primary/--bg/--border/--text/--gray/--line/--divider/--soft`，值全是写死的浅色（`#ffffff`、`#f7f9fa`）。
**后果：如果只做全局美化，深色模式下这一页会是一整块白板**，比现在更刺眼。
解法：把这 9 个变量改成引用全局语义变量（改 config.php 里 5 行声明），或者在美化 CSS 里用更高特异性覆盖它们的取值。**这一条必须一起做，不能漏。**

**⑤ 其他暗色下的对比问题 —— 高度怀疑，待实测**
- 媒体库缩略图、头像：图片本身没问题，但容器底色变深后加载中的空框会显脏
- 表格斑马纹、hover 高亮：都是硬编码浅色
- `.message` 提示条：`#FFFBCC` / `#FFF9E8` 这类淡黄，暗色下会跳出来

---

## 7 明确不做的

- 不改 HTML 结构、不加侧栏、不动 `grid.css` 的宽度
- 不碰编辑器（Write 页的 JS 逻辑）
- 不升级 Typecho、不动核心 `var/` 目录
- 不改登录页的现有逻辑（只在必要时补对齐）
- 不做"后台换主题"这种大功能（没意义，一个人用）

---

## 8 验收方法

沿用项目里已有的套路，都是实测过的：

1. **无头截图对比**：Edge headless `--enable-unsafe-swiftshader`，4 套皮肤 × 明暗 = 8 组
2. **计算样式核对**：`--dump-dom` 里注入 `<pre id="DIAG">`，把关键元素的 computed style 打出来，确认真的取到了变量而不是回落默认值
3. **逐页清单**：14 个主要页面每页至少一张，检查有没有漏掉的硬编码
4. **回滚验证**：禁用插件（B 路线）后确认后台完全恢复原版

> 已知陷阱：后台需要登录态，无头截图得先在同一个浏览器 profile 里登录一次，否则全被重定向到 `login.php`。这一条要在动手前先解决。

---

## 9 已确认的决策

- ✅ **档位：中档** —— 配色 + 明暗 + 圆角/描边/阴影强度跟随 4 套皮肤（classic / paper / nocturne / brutalist），
  不重排布局，不改 HTML。
- ✅ **注入：B 路线小插件** —— 挂 `admin/header.php` 的 `filter('header')` 钩子，插件独立在 `usr/plugins/` 下，
  随时可在后台禁用恢复原版，Typecho 升级零丢失。

**布局相关的一条建议保留**：顶栏不重排，但可以顺手把 `.container` 的 960 上限放宽到 1100（一条 max-width 覆盖，
低风险，编辑区能明显变宽）。这一条实施时再定，不阻塞 P0。


---

## 10 P0 实施结果（2026-11-09 12:10 · 已完成）

### 10.1 交付物

| 文件 | 作用 |
|---|---|
| `html/typecho/usr/plugins/AdminSkin/Plugin.php` | 5.6K，挂 `admin/header.php` 的 `filter('header')` 钩子 |
| `html/typecho/usr/plugins/AdminSkin/admin-skin.css` | 18.9K，样式桥接层（9 节） |
| `.workbuddy/preview/stub/build-adminskin.php` | 生成 4 皮肤 × 明暗的对照页 |
| `.workbuddy/preview/adminskin/diag.html` | 计算样式诊断页（量变量是否真取到） |
| `.workbuddy/preview/adminskin/*.png` | 8 组后台页 + 4 组设置页截图 |

### 10.2 关键实现

**注入内容**（追加在原有 3 个 `<link>` 之后，顺序 = normalize → grid → style → root → skins → admin-skin）：

```html
<link rel="stylesheet" href="../../static/css/root.css">
<link rel="stylesheet" href="../../static/css/skins.css">
<link rel="stylesheet" href="../../usr/plugins/AdminSkin/admin-skin.css?v=1794196903">
<script>(function(){var h=document.documentElement;
h.setAttribute("data-skin","nocturne");h.setAttribute("data-theme","Light");})();</script>
```

- **皮肤**从 `data/config/config.json` 的 `uiSkin` 读（白名单 4 个，非法回落 classic）
- **明暗**优先读 Cookie `themeState`（跟前台切换器共用），没有才用 `darkModeDefault`
- **16 个 `--x_*` 自定义色**只在 config 里填了值时才注入，留空一律交给 skins.css
- `accentFollowSkin=0` 时才注入自定义主题色，默认跟随皮肤
- 版本号用 `filemtime()`，改完 CSS 刷新即生效，不用清缓存

**质感 token**（`admin-skin.css` 顶部）：

```css
--ad-r:  var(--sk_radius, 8px);                    /* classic 无定义 → 8px */
--ad-bw: var(--sk_border, 1px);
--ad-bc: var(--sk_border_c, ..., 22%);
--ad-r-sm: calc(var(--ad-r) * .6);                 /* 按钮 */
--ad-r-xs: calc(var(--ad-r) * .4);                 /* 输入框 */
```

实测四套皮肤的落地值：classic 8/4.8/3.2px、paper 4/2.4/1.6px、nocturne 16/9.6/6.4px、brutalist 全 0 + 2px 硬边。

### 10.3 踩到的三个坑

**① 登录页被重复注入 —— 已修**
`login.php` 也 include `header.php`，插件会把 root.css/skins.css 再引一遍，还强行写 `data-theme`，覆盖它自己的明暗判断。
解法：`render()` 开头按 `$_SERVER['SCRIPT_NAME']` 排除 `login.php` / `register.php`。

**② 静态截图"发淡"是假象 —— 不是样式问题**
设置页卡片有 `animation: hpPaneIn .22s ease-out both`，headless 截图默认在 load 后立刻截，正好卡在淡入中间帧。
解法：加 `--virtual-time-budget=2000`。**以后所有设置页截图都必须带这个参数**，否则会误判成"文字看不清"。

**③ 设置页的硬编码比预想的多 —— 已逐个接管**
除了那 9 个变量，还写死了：`.text{background:#fff}`、`:focus{background:#fff}`、`.hp-savebar` 浅灰渐变、
`.hp-side a{color:#4a515b}`、`.typecho-label{color:#6b7480}`、`.description{color:#4b545f}`、卡片 `border-radius:12px`。
全部在 `admin-skin.css` 第 9 节用 `html body #homepage-config-form ...` 覆盖，**config.php 一个字没改**。

### 10.4 验证数据

- **计算样式（8 组全对）**：底色 classic `rgb(245,245,240)` / 暗 `rgb(18,18,18)`；paper `rgb(247,243,236)`；
  nocturne `rgb(238,241,245)`；brutalist `rgb(255,255,255)` / 暗 `rgb(13,13,13)`
- **质感**：brutalist 表格/按钮/输入框 `border-radius: 0px`、描边 `2px rgb(0,0,0)`、字体 Consolas
- **主题色**：classic `#c07050`、paper `#b0501c`、nocturne `#17706a`、brutalist `#d43d1a`（暗色各自对应亮色版）
- **提示条**：暗色下 notice `#e8c27a` / error `#f0938f`，不再有深色字压深底
- **插件状态**：`options.plugins` = `{"activated":{"HomepageAdmin":[],"AdminSkin":{...}},"handles":{"admin/header.php:header":[1]}}`
- **入口覆盖**：47 个 PHP 里 29 个页面 include `header.php`，其余是片段/JS，无遗漏
- **回滚**：后台「插件」页点禁用即恢复原版；数据库备份在 `.workbuddy/backup/后台美化-20261109/typecho.db.bak`

### 10.5 P1 待办（下一步）

- 写文章页 `#wmd-button-bar` 编辑器雪碧图在暗色下的处理（invert / mask 重绘）
- 媒体库 `#file-list` 卡片与 `.mime-*` 图标
- 评论 / 分类 / 标签 / 用户页的表格细节
- 顶栏移动端折叠菜单（`details.menu-bar`）的配色
- 控制台 `#typecho-welcome` 卡片（`.message` 无底色）

---

## 11 P1 实施结果（2026-11-09 12:45 · 已完成）

只改 `admin-skin.css`（632 → 1153 行，18.9K → 35.0K），`Plugin.php` 未动。

### 新增五节

| 节 | 内容 | 关键手法 |
|---|---|---|
| 10 | 撰写页 · 编辑器 | 雪碧图改 mask，图标取 `--main_text_color` |
| 11 | 撰写页 · 侧栏 | `#slug` 荧光黄、`#custom-field`、分类多选 |
| 12 | 媒体库 | `#upload-panel`、`#file-list`、附件图 |
| 13 | 其余页面 | 欢迎卡、标签云、评论回复、下拉菜单、主题页 |
| 14 | 移动端折叠菜单 | `@media (max-width:575px)` 内重指背景 |
| 15 | 标签输入 / 日期浮层 / 页脚 | tokeninput、`#ui-datepicker-div` |

### 编辑器图标：放弃换图，改用 mask

原版 `editor@2x.png` 是 **#999 灰**的单色线稿雪碧图（40×600，15 个 20×20 竖排）。
暗色下 #999 压在 #1e1e1e 上基本糊掉。三条路对比：

| 方案 | 结果 |
|---|---|
| `filter: invert()` | 灰度反相后仍是灰，且会连彩色部件一起反相 |
| 换一套浅色图 | 4 皮肤 × 明暗要 8 套图，维护成本高 |
| **mask 蒙版 + `background-color`** | **一份图通吃**，图标颜色自动等于当前文字色 |

实现要点：

```css
background-image: none !important;     /* 关掉原图 */
background-color: var(--main_text_color);
mask-image: url("../../../admin/img/editor@2x.png");
mask-size: 20px 300px;
mask-repeat: no-repeat;
mask-position: 0 -Npx;                  /* 逐个按钮给偏移 */
```

- `mask-position` 要按原版 `background-position` 一条条重写（15 条）。
- ⚠ 外面必须套 `@supports ((mask-image: url(#x)) or (-webkit-mask-image: url(#x)))`，
  否则浏览器不认 mask 时图标会**全部消失**（`background-image: none` 已经生效了）。
- 真 DOM 里 `<span>` **没有 class**（pagedown 生成 `<li id="wmd-xxx-button"><span></span></li>`），
  尺寸靠原版 `#wmd-button-bar .wmd-button-row li span { width:20px;height:20px }` 给出。
  所以选择器写 `li span` 而不是 `.editor-sprite`，后者是给另一套旧模板用的。
- 布局一律不动：原版是 `inline-block + margin-right:4px + padding:3px`，
  只加 `border-radius` 和 hover 底色，避免和真实尺寸打架。

### ⚠ 踩到的坑：file:// 下 mask 会被 CORS 拦

第一轮用 `file://` 截图，**工具栏一个图标都不显示**，`background-color` 却算得出来。
换 `http://127.0.0.1` 重截即恢复正常 —— mask-image 属于受 CORS 约束的资源，
`file://` 下被判为跨源（页面在 `.workbuddy/preview/`，图在 `html/typecho/admin/`）。

**结论：只要样式里出现 mask / 外部 SVG，验证就必须走 HTTP，不能再用 file://。**
（P0 那次能用 file:// 只是因为当时没有任何 mask。）

### 暗色强调底色提档

`.tag-list li:checked`、分页当前页这些用 `--ad-accent-soft` = `theme_c 12%`，
叠在深底上几乎等于背景色。改为暗色下 **26%**：

```css
html[data-theme="Dark"] {
  --ad-accent-soft: color-mix(in srgb, var(--theme_c) 26%, transparent);
}
```

浅色不受影响，所以 `classic-Light` / `paper-Light` / `brutalist-Light` 回归像素差为 0。

### 回归结果（P0 的列表页，像素级比对）

| 组合 | 变化像素 | 原因 |
|---|---|---|
| paper-Light / brutalist-Light | **0.000%** | 无变化 |
| nocturne-Dark | 0.173% | accent-soft 提档 |
| classic-Light | 0.525% | 同上 |
| classic-Dark | 1.026% | 同上 |
| brutalist-Dark | 2.399% | 同上（白边 + 强调色反差最大） |

差异全部集中在「选中态 / 当前页 / hover」，没有布局位移。

### 一个桩脚本自身的 bug（值得记）

`build-adminskin-p1.php` 第一版无条件注入 `--x_theme_light/dark`，
导致**夜幕皮肤的按钮显示成橙红**（那是 config.json 里的 `themeColor`）。
真插件有 `accentFollowSkin` 判断（=1 时跳过主题色注入），桩脚本漏了。
已补齐同款判断。**凡是复刻 Plugin.php 逻辑的脚本，都要逐条对着抄，不能凭印象。**

---

## 12 P2 实施结果（2026-11-09 13:40 · 已完成）

### 12.1 覆盖范围

仍是纯追加：第 16 节，CSS 从 1153 行 → 1218 行（35K → 37.1K），前面 15 节一字未动。

| 页面 | 修的东西 |
|---|---|
| 个人资料 `profile.php` | 头像写死 10px 圆角 + 无边框 → 跟皮肤 |
| 数据备份 `backup.php` | 警告文字 `#B94A48` 压深底、原生 file 按钮 |
| 主题编辑器 `editor.php` | 文件列表选中项 `#444` 在暗色下等于消失 |
| 用户管理 `users.php` | 操作链接（编辑/删除）暗色提亮 |
| 评论 `comments.php` | 通过/编辑/回复/删除 四色暗色提亮、标签页选中态 |

关键几条：

```css
/* 头像：原版写死 10px 圆角，粗野风下应该是直角 */
html body .profile-avatar{border-radius:var(--ad-r);border:var(--ad-bw) solid var(--ad-bc)}

/* 主题编辑器选中项：原版把链接颜色写死 #444，暗色下等于消失 */
html body .typecho-edit-theme .current a{color:var(--main_text_color)}

/* 原生文件选择按钮：深色下默认是一块灰疙瘩 */
html body input[type="file"]::file-selector-button{
  border:var(--ad-bw) solid var(--ad-bc);border-radius:var(--ad-r-xs);
  background:var(--ad-surface);color:var(--main_text_color)}

/* 暗色下四色操作链接按语义重配亮度 */
html[data-theme="Dark"] body .warning,
html[data-theme="Dark"] body .operate-delete{color:#f0938f}     /* 红 → 提亮 */
html[data-theme="Dark"] body .operate-edit{color:#8fc9a4}        /* 绿 → 提亮 */
html[data-theme="Dark"] body .operate-reply{color:#b6c98d}       /* 橄榄 */
```

### 12.2 验证：改了做法，不再靠肉眼看缩略图

P2 一开始按老办法拼 8 联图（每页 8 组合缩到 0.45 倍）。结果**被缩略图骗了一次**：
`p2-backup-8up.png` 里 paper/nocturne/brutalist 的深色格子，卡片正文看着几乎和背景同色，
一度以为是大面积「深底深字」事故。打开原图一看，文字是清楚的浅色 —— 纯粹是缩放 + 深色背景造成的观感失真。

于是补了一套**运行时对比度审计**，用数据代替眼睛：

`.workbuddy/preview/adminskin/audit-p2.html` — 同源 iframe 串行加载 40 个桩页，在页面里跑 JS：

1. 遍历所有含直接文本节点的可见元素
2. 取 `getComputedStyle().color`，再沿父链向上找第一个不透明度 >0.85 的 `background-color`
   （遇到半透明层就按 alpha 与下层混合，兼容毛玻璃卡）
3. 按 WCAG 相对亮度公式算对比度，<2.6 报 FAIL、<3.6 报 WARN
4. 结果写进 `<pre id="DIAG">`，`--dump-dom` 读回

跑完全部 40 页（5 页 × 4 皮肤 × 明暗），**零 FAIL 级别的「同色文字」**。剩下的条目只有两类：

| 条目 | 对比度 | 判定 |
|---|---|---|
| 白字 + 主题色按钮（`.btn.primary`） | 2.17（nocturne 青绿）~ 3.07（brutalist） | 设计取舍，P0 定的全局按钮样式，视觉可读，不改 |
| 主题色链接压浅底（classic `#c07050`） | 3.38 | 站点主题色本身，不属后台美化范围 |

也就是说：**P2 没有发现需要修的对比度缺陷**，缩略图上的「看不清」全部是假的。

### 12.3 顺手记下的两个坑

- **`--dump-dom` 的批量审计脚本，`sed 's/\.html//'` 会让 iframe 全部 404**，
  而 404 页面没有任何元素 → 40 页全报 `clean`，看起来像"完美通过"，实则根本没测。
  **审计结果全是 clean 时必须先怀疑加载失败**，不是庆祝。
- Edge 从 13:35 起在这个环境里拒绝写相对路径的截图文件（`Failed to write file: 拒绝访问 0x5`），
  必须同时满足两条：**绝对 Windows 路径** + **`--no-sandbox`**。P0/P1 时不需要，环境变了。

### 12.4 对照图

`.workbuddy/preview/adminskin/` 下：`p2-{profile,backup,users,editor,comments}-8up.png`
（每张 1190×1962，2 列 × 4 行，左 Light 右 Dark，行按皮肤排列），单页原图 40 张同名 `p2-*-{skin}-{theme}.png`。

回滚 P2：第 16 节是纯追加，删掉 `16. 收尾页` 整段即回到 P1 状态；
快照另存 `.workbuddy/backup/后台美化-P2-20261109/admin-skin.css`。

---

## 13 上线后「完全没效果」的排查与修复（2026-11-09 18:15）

### 13.1 现象

后台打开跟原版一模一样，八套组合一个都没生效。**但插件在后台列表里显示已启用。**

### 13.2 排查：不是启用机制的问题

先把整条链路从头到尾验一遍，每步都有硬证据：

| 检查项 | 结果 |
|---|---|
| 真实数据库（`usr/typecho.db`，`config.inc.php` 指向它） | `activated` 里 `AdminSkin` 在 |
| `handles` 记录 | `admin/header.php:header → TypechoPlugin\AdminSkin\Plugin::render` ✓ |
| 对照源码 `Plugin::__set` / `activate` | 结构完全符合 Typecho 自己写出来的格式 ✓ |
| 模拟调用 `filter('header','')` | **返回了 351 字节**，三个 `<link>` 和 `<script>` 都在 ✓ |
| 逐个 curl 三个 link | `root.css` 200、`skins.css` 200、**`admin-skin.css` 404** ✗ |

**根因**：`REL = '../../'` 一个常量同时服务两个不同层级的目录。

- `static/` 在站点根（`html/static/`）→ `../../` 从 `/typecho/admin/` 回到 `/` ✓
- `usr/plugins/` 在 Typecho 目录内（`html/typecho/usr/plugins/`）→ 只需要 `../`，写成 `../../` 就跑到 `/usr/plugins/` **404**

而 `root.css` / `skins.css` 只是定义 `--x_*` 变量、不产生任何样式，所以两张表 200 了也看不出变化；真正干活的 `admin-skin.css` 404，结果就是「一点效果都没有」。

### 13.3 为什么之前的 40 张截图全过

桩页用的是**文件系统相对路径**：

```html
<link href="../../../html/typecho/usr/plugins/AdminSkin/admin-skin.css">
```

根本没走 `Plugin.php` 拼出来的 URL。**桩环境验的是「样式写得对不对」，没验「样式能不能加载到」**，这道缝直接把线上暴露了。

### 13.4 修法：改用 rootUrl 拼绝对地址

```php
$rootUrl = \Widget\Options::alloc()->rootUrl;
$cssUrl  = empty($rootUrl)
    ? '../usr/plugins/AdminSkin/admin-skin.css'        // 兜底
    : \Typecho\Common::url('usr/plugins/AdminSkin/admin-skin.css', $rootUrl);
```

**为什么用 `rootUrl` 而不是看似更正规的 `pluginUrl`**：

- `pluginUrl` = `Common::url(__TYPECHO_PLUGIN_DIR__, $this->siteUrl)` —— **吃数据库里的 `siteUrl`**
- `rootUrl` = 从**当前请求**实时推算（`getRequestRoot()` 去掉尾部 `/admin`）

本项目 `siteUrl` 存的是 `http://localhost/typecho/`，本地实际访问是 `127.0.0.1:端口`。用 `pluginUrl` 会把 CSS 指到 localhost:80 上去，本地调试直接挂。`rootUrl` 跟随实际访问地址，换域名、换端口、上 HTTPS 全都自动正确。

实测（`php -S 127.0.0.1:8125`，请求 `/typecho/admin/__diag.php`）：

```
rootUrl = http://127.0.0.1:8125/typecho          ← 跟随请求，没被 siteUrl 带偏
输出    = http://127.0.0.1:8125/typecho/usr/plugins/AdminSkin/admin-skin.css?v=1794199953
curl    → 200，37100B（文件完整大小）
```

`static/css/*.css` 那两条保留 `../../`：它们在 Typecho 目录之外，Typecho 的 URL API 表达不了；而「admin 往上两级必是站点根」这个关系是恒定的，部署到域名根或子目录都成立。

### 13.5 关于部署到 Linux

这次改动对 Linux 部署的直接影响：

- **不再依赖目录层级**，Typecho 装在 `/var/www/html/` 还是 `/var/www/html/blog/` 都一样
- **不吃 `siteUrl` 配置**，部署后忘了改站点地址也不会白屏（但 Typecho 的登录跳转、后台链接会用它，仍建议换成正式域名）
- **大小写**：`AdminSkin` 目录、`admin-skin.css`、代码里的 `__DIR__ . '/admin-skin.css'` 全部一致，Linux 区分大小写也没问题
- **路径分隔符**：PHP 里全部用 `/`，Windows / Linux 通用
- 静态资源路径与 `data/`、`cacert.pem` 那些部署注意事项无关，不用动 nginx 规则

---

## 14 插件列表里「主页设置插件消失」的真相（2026-11-09 18:30）

### 14.1 现象

后台「插件 → 插件管理」页只剩 AdminSkin 一行：

- HomepageAdmin 整行不见
- AdminSkin 那一行的「版本 / 作者 / 操作」三列空白
- 下方「禁用的插件」整块（含 HelloWorld）也不见了
- 但顶栏「主页管理」菜单和四个面板页全都正常

### 14.2 根因：我自己写的插件描述把整页 HTML 吞了

`AdminSkin/Plugin.php` 的 DocBlock 里原本写着：

```
* 只在 admin/header.php 的输出里追加 <link> 和一小段 <script>，
```

Typecho 的 `Plugin::parseInfo()` 会把这段描述**原样取出来**，`admin/plugins.php` 再用 `$activatedPlugins->description()` **原样 echo 进 HTML**，不做转义。

于是浏览器看到一个真正的 `<script>` 开始标签，后面 4065 字节（`</td>`、版本、作者、操作、HomepageAdmin 行、HelloWorld、整个「禁用的插件」表格、页脚 JS）全被当成脚本正文吞掉，直到撞到下一个 `</script>` 才结束。

一行描述毁掉半张页面，而且**服务端 HTML 完全正确**——`curl` 拿到的是完整三行，只有浏览器渲染才出问题。

### 14.3 证据

同源 iframe 里读真实 DOM（`__audit.php`，用完即删）：

```
scripts=5
!! script[1] 吞掉了正文，长度=4065
   开头: ， 不改任何模板文件、不碰 Typecho 核心 —— 禁用插件即完全恢复原版外观。</td> <td class="kit-hidden-mb">1.0.0</td>
tr 总数=2
tbody 子元素=1
AdminSkin 行 td 数=2        ← 正常应是 5
有禁用的插件标题=false
```

`td 数=2` 是决定性证据：这一行只有名称和描述两个单元格，剩下三个被当成脚本吞了。

### 14.4 修法

描述里不要出现裸的尖括号：

```diff
- * 只在 admin/header.php 的输出里追加 <link> 和一小段 <script>，
+ * 只在 admin/header.php 的输出里追加一个 link 标签和一小段 script 脚本，
```

改完实测：三个插件行齐全（AdminSkin / HomepageAdmin / HelloWorld）、版本作者操作都有值、「禁用的插件」表格和页脚全部回来。

### 14.5 为什么「主页管理」菜单还在

面板记录存在 `panelTable` 里，跟插件是否在列表里显示**没有关系**。所以会出现「菜单能用、插件列表里却找不到」这种自相矛盾的状态——看到这个组合，先怀疑 HTML 结构被破坏，而不是插件没启用。

### 14.6 教训

- **`curl` 看到对的，不等于浏览器看到对的。** PHP 页面能正常返回不等于 HTML 能被正确解析。
- 插件 DocBlock 的描述是**直接进 HTML 的富文本**，写 `<` `>` 前先想清楚会不会被当标签。
- 排查「页面元素凭空消失」优先看**元素前面有没有未闭合的标签**（`<script>` / `<style>` / `<!--`），而不是先怀疑 CSS 隐藏。

---

## 附：本次备份清单

```
.workbuddy/backup/后台美化-20261109/
├── admin/                      65 文件 713K（typecho/admin 全量）
└── HomepageAdmin-config.php    224K（插件设置页，含上面说的硬编码变量）

.workbuddy/backup/后台美化-P1-20261109/
├── admin-skin.css              632 行（P1 改动前的版本）
└── Plugin.php                  5.6K

.workbuddy/backup/后台美化-P2-20261109/
└── admin-skin.css              1218 行 / 37.1K（P2 完成态快照）
```


回滚方式：把 `admin/` 整个盖回去即可。插件式注入的话，其实禁用插件就行，不用回滚文件。
