# 个人网站主题系统文档

## 一、项目结构

```
html/
├── index.html                      # 主页
├── static/
│   ├── css/
│   │   ├── root.css                # CSS 变量（颜色、主题、毛玻璃参数）
│   │   ├── skins.css               # ★ 界面风格（皮肤）系统：4 套风格 + UI 效果层
│   │   ├── layouts.css             # ★ 界面布局（结构）系统：3 套新布局 + 零冲突保证
│   │   └── style.css               # 全局样式（布局、组件、响应式 + 毛玻璃规则 + 交互增强）
│   ├── js/
│   │   ├── theme.js                # ★ 全站主题加载器（读取 config.json 并注入主题变量，全站共用）
│   │   └── script.js               # 主页脚本（内容渲染：卡片/语录/公告/贪吃蛇/头像/社交）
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

### 可调样式变量（后台「主题与样式」）

> 这些变量由 `static/js/theme.js` 按后台设置注入，未设置时回退到默认值（与原始外观一致）。

| 变量名 | 默认值 | 说明 |
|--------|--------|------|
| `--x_bg_light` / `--x_bg_dark` | `#f5f5f0` / `#121212` | 页面底色（亮/暗） |
| `--x_item_bg_light` / `--x_item_bg_dark` | `#ffffff` / `#1e1e1e` | 卡片背景（亮/暗） |
| `--x_hover_light` / `--x_hover_dark` | `#f0ece8` / `#2a2a2a` | 悬停/边框色（亮/暗） |
| `--x_text_light` / `--x_text_dark` | `#222222` / `#ececec` | 正文颜色（亮/暗） |
| `--x_item_text_light` / `--x_item_text_dark` | `#666666` / `#999999` | 卡片正文色（亮/暗） |
| `--x_footer_light` / `--x_footer_dark` | `#888888` / `#666666` | 辅助文字色（亮/暗） |
| `--x_section_title_light` / `--x_section_title_dark` | `#000000` / `#e0e0e0` | 区块标题色（亮/暗） |
| `--x_theme_light` / `--x_theme_dark` | `#c07050` / `#e8855e` | 主题色（亮/暗），驱动 `--purple_text_color` 与 `--gradient` |
| `--x_overlay` | `0.85` | 遮罩不透明度 |
| `--x_glass_pct` | `55%` | 毛玻璃卡片透明度 |
| `--card_radius` | `12px` | 卡片圆角 |
| `--card_shadow` | `none` | 卡片阴影 |
| `--content_width` | `1200px` | 内容区最大宽度 |
| `--base_font_size` | `16px` | 基础字号 |
| `--font_family` | Ubuntu + 微软雅黑 | 正文字体 |

**明暗分离机制**：theme.js 只注入 `--x_*` 原始值（与主题无关），由 `root.css` 的
`html` 与 `html[data-theme="Dark"]` 选择器分别解析为对应主题的实际变量。
因此**切换明暗主题时无需 JS 重新计算**：`html.glass-on` 下的卡片底色也由
`color-mix(in srgb, var(--item_bg_color) var(--glass_pct), transparent)` 自动适配。

## 三、界面布局（布局系统）

布局系统是**结构层**开关：切换布局只改变 **排布 / 顺序 / 尺寸 / 间距 / 对齐**，
**不碰任何颜色、圆角、描边、阴影**。它与皮肤系统完全正交，可以任意组合（4 布局 × 4 风格 = 16 种）。

| 文件 | 作用 |
|------|------|
| `html/static/css/layouts.css` | 布局定义（3 套新结构 + 1 段共用修正），**全部规则带 `html[data-layout="X"]` 前缀** |
| `html/static/js/theme.js` | 读取配置 → 写入 `html[data-layout="..."]`（白名单 `default` / `rail` / `gazette` / `poster`） |

**引入顺序必须为**：`style.css` → `root.css` → `skins.css` → `layouts.css`
（布局最后加载，布局内的装饰才能正确叠在皮肤之上）。

### ★ 零冲突设计（改布局前必读）

布局系统有三条硬约束，保证「不切换布局 = 对页面影响为零」：

1. `layouts.css` 里**没有任何裸选择器**，每条规则都以 `html[data-layout="…"]` 开头；
2. `data-layout="default"` 在文件里**没有任何规则匹配** → 不切换时影响为**数学上的零**；
3. 布局**不新增任何 HTML 结构**，只重排既有 DOM → 子页面 / 博客 / 登录页缺少对应节点时自动无副作用。

`theme.js` 默认就会写入 `data-layout="default"`，所以「原版」是**显式的安全回退**，不是「什么都不做」。

### 可选布局

| key | 名称 | 结构特征 |
|-----|------|----------|
| `default` | 原版 | 改动前的左右双栏：左侧 sticky 信息栏 + 右侧通栏内容 |
| `rail` | 侧轨 | 左栏改 `position:fixed` 整屏固定、自带滚动条，内容整体右移；项目卡由网格改成**整行横条**（图标移到最左），小节标题加左侧竖色条 |
| `gazette` | 杂志 | 侧栏抽平成**吸顶横向导航条**（`position:sticky;top:0` + 毛玻璃底）；正文用 `grid` 分成左右两栏——公告在左、技能在右，项目卡放大成两列大卡 |
| `poster` | 海报 | `.zyyo-main` 改单列 `flex`，侧栏整体 `order:2` **下沉到内容之后**变成一排居中胶囊；头像升为主视觉（`.index-logo` 显示、`.logo` 隐藏），全部内容居中收窄到 820px |

### 分节标题用 `data-sec` 定位（不要再用 nth-child）

`gazette` 曾经用 `content > .title:nth-child(n)` 定位三个分节标题 —— `.title` 都是同名 `div`，只能靠位置区分。
这条规则很脆：往 `content` 里插/删任何一个模块，后面所有编号都要跟着重算，之前已经因此错过一次。

现在三个标题都带了语义属性，选择器直接按语义取：

```html
<div class="title" data-sec="sites">sites</div>
<div class="title" data-sec="announce">公告</div>
<div class="title" data-sec="skills">skills</div>
```

```css
html[data-layout="gazette"] content > .title[data-sec="sites"]   { grid-area: 1 / 1 / 2 / -1; }
html[data-layout="gazette"] content > .title[data-sec="announce"]{ grid-area: 4 / 1 / 5 / 2; }
html[data-layout="gazette"] content > .title[data-sec="skills"]  { grid-area: 4 / 2 / 5 / 3; }
```

新增模块时**只要不占用已有的 `data-sec` 值，就不会影响其它位置**；只有真正新增一个分节标题时才需要给它一个新值并补一条 `grid-area`。
（`default / rail / poster` 三套布局不读这个属性，加不加都不影响它们的外观。）

### gazette 顶栏：材质全部取自主题系统

杂志布局的吸顶导航条（`html[data-layout="gazette"] .zyyo-left`）不写死任何颜色，它和下方卡片共用同一套 token：

| 视觉项 | 取值 | 效果 |
|--------|------|------|
| 底色 | `var(--item_bg_alpha)` | 与卡片同材质；毛玻璃关掉时退化为不透明卡片色，开着时自动取「卡片色 × 玻璃透明度」 |
| 模糊 | `blur(var(--bg_blur))` | 跟随后台「背景设置」里的毛玻璃强度 |
| 底边描边 | `var(--sk_border, 1px) solid var(--sk_border_c, …)` | 跟随皮肤；粗野风是 2px 硬边、纸感是 1px 发丝线 |
| 投影 | `var(--sk_shadow, …)` | 跟随皮肤（纸感/粗野为 none，夜幕是冷调投影） |
| 芯片（标签/站点按钮） | `var(--sk_radius)` `var(--sk_border)` `var(--sk_border_c)` | 标签与按钮同圆角同描边：经典 10px 无描边、纸感 4px 细描边、夜幕 16px 青玉描边、粗野 0 圆角 2px 硬描边 |

### gazette 顶栏铺满整个显示区宽度

顶栏（`.zyyo-left`）要在视觉上横贯整屏，就**不能待在限宽容器里**。做法是把「限宽」从外层转移到正文列：

```css
html[data-layout="gazette"] { --gz_max: 1360px; --gz_pad: 42px; }   /* 布局内常量 */

html[data-layout="gazette"] .zyyo-main  { max-width: none; }          /* 外层恢复全宽 → 顶栏横跨整屏 */
html[data-layout="gazette"] .zyyo-right { max-width: var(--gz_max); margin: 0 auto; }  /* 正文列承接限宽+居中 */
```

**背景全宽，但内容仍与正文列对齐**——顶栏用 `max()` 算左右留白，视口宽于 `--gz_max` 时自动补上居中偏移：

```css
padding: 12px max(var(--gz_pad), calc((100% - var(--gz_max)) / 2 + var(--gz_pad)));
```

于是视口 1920px 下留白 = (1914−1360)/2 + 42 = **319px**，与下方卡片左边缘（也是 319px）严丝合缝；
视口 ≤ 1444px 时退化为固定 42px（≤900px 窄屏断点再覆盖为 18px）。

> ⚠ 改宽度只改 `--gz_max` / `--gz_pad` 两个变量即可，顶栏留白与正文宽度会同步。
> 版心宽度与改动前完全一致（都是 1360px），只是多了一条 `margin: 0 auto`。

三条配套约定：

1. **顶栏内部的三组 `.left-div` 是被「去卡片化」的**（透明、无圆角/描边/阴影）。
   否则它们仍会带上皮肤给的卡片装饰，在透明容器上横切成三个"隐形方框"。
2. **标签与站点按钮统一为 30px 高的芯片**，间距由容器的 `gap` 控制（不用 margin），这样窄屏换行时行列间距一致。
3. ⚠ **改这里的规则必须多带一层 `.zyyo-main`**（写成 `html[data-layout="gazette"] .zyyo-main .zyyo-left .left-div`）。
   原因见下条。

### ⚠ CSS `:is()` 特异性陷阱（覆盖皮肤样式时必读）

`skins.css` 的卡片规则写作：

```css
html[data-skin]:not([data-skin="classic"]) :is(.left-div, .projectItem, … , .blog-post-nav a) { … }
```

**`:is()` 的特异性取「参数中最高的那一个」**，而列表里有 `.blog-post-nav a`（类 + 标签 = `(0,1,1)`），
所以整条规则的特异性是 `(0,3,2)` —— 恰好比 `html[data-layout="gazette"] .zyyo-left .left-div`（`(0,3,1)`）高一级。

后果：`background` 能压掉，**圆角 / 描边 / 阴影却压不掉**，透明容器上会残留装饰（这正是"隐形方框"的成因）。
解决方式就是在选择器链里补一级 `.zyyo-main`（`(0,4,1)`），而不是加 `!important`。

同理：**要覆盖皮肤给圆角/描边/阴影的默认值，选择器至少要到 `(0,4,x)`**。

### 临时预览（不改动任何设置）

```
/?layout=rail                      # 侧轨
/?layout=gazette                   # 杂志
/?layout=poster                    # 海报
/?layout=gazette&skin=paper        # 布局与风格可同时预览
```

`?layout=` 不写入任何持久化存储；后台「界面布局」区块里也有「在新窗口预览所选布局」按钮。

### 子页面适配

`layouts.css` 末尾只给相册 / 开源（`.container`）和百宝箱（`.treasure-wrap`）调了最大宽度，
让子页面与首页保持同样的版面节奏：侧轨 1080px / 杂志 1360px / 海报 880px。
**博客正文页不在其中**（阅读宽度保持不变），登录页也没有任何规则命中。

## 四、界面风格（皮肤系统）

皮肤系统是「整套视觉性格」的开关：切换皮肤只改变 **配色 / 圆角 / 描边 / 阴影 / 字体 / 纹理**，
**HTML 结构与布局完全不变**，所以不会破坏任何功能，也不需要改模板。

| 文件 | 作用 |
|------|------|
| `html/static/css/skins.css` | 皮肤定义（各风格的变量与专属规则）+ UI 效果层（颗粒、动效开关） |
| `html/static/css/layouts.css` | 布局定义（排布 / 顺序 / 尺寸），全部规则带 `html[data-layout=]` 前缀 |
| `html/static/js/theme.js` | 读取配置 → 写入 `html[data-skin="..."]` 与 `html.glass-on` / `.grain-on` / `.no-motion` |
| `html/typecho/admin/login.php` | 登录页由 PHP 服务端直接注入同样的属性（避免闪烁） |

**引入顺序必须为**：`style.css` → `root.css` → `skins.css` → `layouts.css`
（皮肤决定颜色，布局决定排布，布局最后加载）。
所有页面（主页、三个子页、7 个博客页、登录页）均已接入。

### 可选皮肤

| key | 名称 | 视觉性格 | 自带推荐效果 |
|-----|------|----------|--------------|
| `classic` | 经典 | 改动前的原版外观（暖橙强调色、13px 圆角），不覆盖任何变量 | — |
| `paper` | 纸感 | 暖米纸底、衬线展示字、4px 小圆角、发丝描边、几乎不用阴影 | 颗粒开 |
| `nocturne` | 夜幕 | 冷调深色、16px 大圆角、强毛玻璃、青玉色、带色投影、背景环境光晕 | 毛玻璃开(16px) + 颗粒开 |
| `brutalist` | 粗野 | 纯黑白高对比、2px 硬描边、0 圆角、等宽字体、悬停位移压硬阴影 | — |

### 优先级（改皮肤相关代码前必读）

```
后台填写的值   >   皮肤自带默认值   >   root.css 基础默认值
```

- 皮肤默认值写在 `skins.css`，形如 `html[data-skin="paper"] { --x_bg_light: #f7f3ec; … }`
- 后台填写的值由 `theme.js` 以**行内样式**写到 `<html>`，行内样式天然压过任何选择器
- 圆角 / 阴影 / 描边 / 宽度 / 字号 / 字体这类结构性设置，由 `theme.js` 注入带 `!important` 的规则
- 结论：**留空 = 跟随皮肤；填了值 = 强制覆盖**

### 「留空 = 跟随皮肤」的字段

`uiSkin`、`glassOn`、`grainOn`、`bgBlur`、`cardRadius`、`cardShadow`、`cardBorder`，
以及七组配色（页面底色 / 卡片背景 / 悬停边框色 / 正文 / 卡片正文 / 辅助文字 / 区块标题）。

**唯一例外是强调色**：`themeColor` / `themeColorDark` 由 `accentFollowSkin` 控制 ——
默认 `1`（跟随皮肤），设为 `0` 时才使用自定义强调色。
这样切换皮肤能得到该风格完整的配色，而「经典」皮肤因为默认色本来就是 `#c07050`，切换前后毫无变化。

### UI 效果开关

| 字段 | 取值 | 说明 |
|------|------|------|
| `glassOn` | `''` / `1` / `0` | 毛玻璃总开关；留空跟随皮肤。开启但强度为 0 时会自动补 12px |
| `bgBlur` | 数字 px | 模糊强度；留空或 `0` 跟随皮肤 |
| `itemBgAlpha` | `0~1` | 毛玻璃卡片透明度（写入 `--x_glass_pct`） |
| `grainOn` | `''` / `1` / `0` | 颗粒噪点叠加层（`html.grain-on body::after`） |
| `cardBorder` | `''` / `none` / `hairline` / `solid` | 卡片描边粗细 |
| `motionOn` | `''` / `0` | 留空 = 开启动效；`0` = 关闭全部过渡与动画（`html.no-motion`） |

### 临时预览（不改动任何设置）

在任意页面网址后加查询参数即可临时预览：

```
/?skin=paper                  换个风格看看
/?skin=nocturne&theme=Dark    换风格 + 强制暗色
```

`?theme=` 只影响本次浏览，**不会写入 Cookie**。后台「界面风格」里也有一个
「在新窗口预览所选风格」按钮，同理。

## 五、后台设置（HomepageAdmin 插件）

路径：**Typecho 后台 → 管理 → 主页配置** → 「外观与主题」分组下有 **界面布局 / 界面风格 / 背景设置 / 主题与样式** 四个区块

### 界面布局

| 设置项 | 类型 | 说明 |
|--------|------|------|
| 布局 | 卡片单选 ×4 | 原版 / 侧轨 / 杂志 / 海报；每张卡带一块**结构线框图**，一眼看出排布差异 |
| 预览按钮 | 按钮 | 新窗口打开 `?layout=` 预览，不改动已保存的设置 |

### 界面风格

| 设置项 | 类型 | 说明 |
|--------|------|------|
| 风格 | 卡片单选 ×4 | 经典 / 纸感 / 夜幕 / 粗野；选中即整套换装 |
| 毛玻璃 | 下拉 | 跟随所选风格 / 开启 / 关闭 |
| 颗粒噪点 | 下拉 | 跟随所选风格 / 开启 / 关闭 |
| 卡片描边 | 下拉 | 跟随所选风格 / 无 / 细(1px) / 粗(2px) |
| 界面动效 | 下拉 | 开启（默认）/ 关闭 |
| 强调色 | 下拉 | 跟随所选风格（推荐）/ 使用自定义 |
| 预览按钮 | 按钮 | 新窗口打开 `?skin=` 预览，不改动设置 |


### 背景设置

| 设置项 | 类型 | 说明 |
|--------|------|------|
| 背景图片 | 文件上传 | 上传 jpg/png/webp/gif，自动存到 `data/bg/bg.*`，可选「清除背景图」 |
| 填充方式 | 下拉 | 铺满(cover) / 完整显示(contain) / 拉伸铺满 / 原始大小 |
| 对齐位置 | 下拉 | 居中 / 顶部 / 底部 / 靠左 / 靠右 |
| 滚动行为 | 下拉 | 固定不动(fixed) / 随页面滚动(scroll) |
| 遮罩不透明度 | 文本 (0~1) | 背景图上的半透明遮罩层浓度，默认 0.85 |
| 毛玻璃模糊强度 | 数字 (0-50) | 留空 = 跟随所选风格；数值越大越模糊 |
| 毛玻璃卡片透明度 | 文本 (0~1) | 仅开启毛玻璃时生效；留空 = 跟随所选风格 |

### 主题与样式

| 设置项 | 类型 | 说明 |
|--------|------|------|
| 主题色（亮色/暗色） | 颜色选择器 + 预设色板 | 强调色与渐变来源；**仅在「界面风格 → 强调色」选「使用自定义」时生效** |
| 明暗两套颜色 | 颜色 + 文本框 ×7 | 页面底色 / 卡片背景 / 悬停边框色 / 正文 / 卡片正文 / 辅助文字 / 区块标题；留空=默认 |
| 卡片圆角 | 数字 (0-30) | 统一卡片圆角；**留空 = 跟随所选风格** |
| 卡片阴影 | 下拉 | 跟随所选风格 / 轻 / 中 / 重 |
| 内容区最大宽度 | 数字 (800-2000) | 主页内容区宽度，留空=默认 1200 |
| 基础字号 | 数字 (12-22) | 全局字号基准（影响标题等使用相对单位的文本） |
| 字体 | 下拉 | 默认 / 系统 / 黑体 / 楷体 / 衬线 / 等宽 |

> 颜色项采用「颜色选择器 + 文本框」双输入：点色块取色会自动填入文本框；**清空文本框即恢复默认配色**。
> 「恢复默认配色」按钮可一键把所有配色项重置为默认值（需再点保存）。

设置保存后会同时影响：
- **主页**（index.html）
- **子页面**（相册、开源、百宝箱）
- **博客**（所有 PHP 页面）
- **登录页**（typecho/admin/login.php）

## 六、毛玻璃效果实现原理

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

- `--bg_blur` = 0px 时：无模糊效果，`--item_bg_alpha` 回退到 `--item_bg_color` 纯色（`<html>` 上无 `glass-on` 类）
- `--bg_blur` > 0px 时：theme.js 给 `<html>` 加 `glass-on` 类，卡片底色变为
  `color-mix(in srgb, var(--main_bg_color) var(--glass_pct), transparent)`
- 亮/暗切换无需 JS 干预：底色基于 `--main_bg_color` 自动适配；
  透明度由 `--glass_pct`（后台「毛玻璃卡片透明度」，默认 55%）控制

## 七、子页面 & 博客配置加载

**所有页面统一通过 `static/js/theme.js` 应用主题**，不再各自内联重复代码：

```html
<!-- 主页 -->
<script src="./static/js/theme.js"></script>
<!-- 子页面 / 博客（可带页面标题后缀） -->
<script src="../static/js/theme.js" data-title-suffix="相册"></script>
```

theme.js 的工作流程：

```
读取自身 <script src> 推导站点根路径（支持任意子目录）
  → fetch 站点根 + data/config/config.json
    → 应用明暗主题（Cookie 优先，其次后台 darkModeDefault）
    → 设置 document.title（+ data-title-suffix 后缀）与 favicon
    → 注入 --x_* 配色变量、--bg_* 背景变量、glass-on 类
    → 按需注入 圆角/阴影/宽度/字号/字体 的动态 <style>
    → 注入 customCss、customHeadCode
```

**文件列表：**

| 文件 | 引入方式 |
|------|----------|
| `index.html` | `<head>` 引入 `theme.js`（内容渲染仍由 `script.js` 负责） |
| `gallery/index.html` | `<head>` 引入 `theme.js`（带后缀「相册」） |
| `opensource/index.html` | `<head>` 引入 `theme.js`（带后缀「开源」） |
| `treasure/index.html` | `<head>` 引入 `theme.js`（带后缀「百宝箱」） |
| `blog/*.php` | `<head>` 引入 `theme.js` |
| `typecho/admin/login.php` | PHP 服务端读取 JSON 注入（避免闪烁），并支持全部配色项 |

> 新增子页面时，只需引入 `theme.js` 一行即可，无需再复制整段内联脚本。

## 八、自定义代码

在后台「高级设置」中可添加：

- **自定义 Head 代码**：插入 `<link>`, `<meta>`, `<script>` 等到 `<head>`
- **自定义 CSS**：覆盖任意样式（优先级等于内联 style）

自定义代码会应用到主页和所有子页面（通过内联 script 注入）。

## 九、注意事项

- **`layouts.css` 必须放在 `skins.css` 之后**；且**绝不能写裸选择器** —— 一旦漏掉
  `html[data-layout="…"]` 前缀，就会污染「原版」布局，零冲突保证随之失效
- 布局**只改结构属性**（`display / grid / flex / order / position / 尺寸 / 间距 / 对齐`），
  **绝不与皮肤争抢** `border-radius / box-shadow / border-* / 颜色`，两者才能自由组合
- 布局与皮肤各有独立查询参数（`?layout=` / `?skin=`），互不覆盖、互不写 Cookie
- `data-layout` 同样走 `localStorage` 缓存，首屏不会先按原版排布再跳版

- **`skins.css` 必须放在 `root.css` 之后**，否则皮肤规则会被基础样式盖掉
- 毛玻璃卡片底色基于**卡片色**（`--item_bg_color`）而非页面底色（`--main_bg_color`）：
  用页面底色会让卡片与背景融成一片，没有背景图时卡片几乎看不见
- 皮肤/配色有 `localStorage` 缓存（`siteConfigCacheV1`），首屏即可正确应用、不会闪；
  `?skin=` 参数优先级高于缓存，且刷新后依然生效
- 皮肤切换是「渐变」而非「跳变」：`skins.css` 给卡片类元素加了 `background-color / border-color /
  box-shadow / border-radius` 的 0.3s 过渡（`iconItem` / `switch` 因自身有 `width` 过渡而排除在外）
- 入场动效用 `animation-fill-mode: backwards`，动画结束后不残留样式，因此不会压掉 hover 的 `transform`
- 关闭动效（`motionOn=0`）时会保留加载动画与打字光标这两处功能性动效

- 主题相关设置全部由 `static/js/theme.js` 统一应用，后台值以 `--x_*` 变量注入 `<html>`
- 「卡片圆角 / 阴影 / 内容区宽度 / 基础字号 / 字体」为**按需注入**：留空时完全不注入，保持默认外观
- 基础字号使用 rem 基准，主要影响大标题等相对单位文本（正文字号仍以 px 固定）
- `backdrop-filter: blur()` 需要 `-webkit-backdrop-filter` 前缀（已在 CSS 中添加）
- 背景图片建议控制在 1920×1080 以内，过大会影响性能
- `root.css` 中的 `--card_filter` 和 `--back_filter` 为预留变量，当前未使用
- 所有 CSS 变量均有 fallback，缺失时不会报错
