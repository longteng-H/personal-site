# ExTools 工具箱 — 设计构思

> 版本 v0.2（2026-11-08 13:20）· **纯构思，未写任何代码**
> v0.2 变更：**与百宝箱合并**，推翻 v0.1 第 9 节的「不合并」结论。§1~§8 的目录/探测/安全设计仍然有效。
> 前置：沿用主站六原则（无框架零构建 / 文件即数据库 / API 即桥梁 / 渐进增强 / CSS 变量驱动 / 外部接口必缓存）

---

## 0 一句话结论

**工具本体放 `html/tools/<slug>/`，列表页放 `html/tools/index.html`，主页入口直接用 projectList 里那张早就有、但链接还是 `#` 的「工具箱」占位卡，后台挂在现有 4 个面板之后的第 5 个面板。**
不新增任何首页结构，不动皮肤、不动布局 —— 4 布局 × 4 皮肤 16 种组合不受影响。

---

## 1 目标与边界

### 要做的

| # | 能力 |
|---|---|
| 1 | 往 `html/tools/` 里丢一个文件夹 → 列表页自动多出一张卡，不用改代码 |
| 2 | 子应用**可以选择**继承主站主题（亮/暗、皮肤、主题色），也可以完全自成一套 |
| 3 | 后台可视化增删改：改名、写描述、换图标、指定入口文件、启停 |
| 4 | 入口文件默认自动探测，探测不到再手动指定 |
| 5 | 与主站同源同域名，URL 干净：`/tools/pdf-merge/` |

### 不做的

- ❌ 不做在线代码编辑器（后台改源码是可选件，见 §8.4）
- ❌ 不做用户系统 / 权限 / 多租户（自用站点，登录后台即管理员）
- ❌ 不做 npm / 构建步骤。子应用就是静态 HTML，浏览器直接跑
- ❌ 不碰 Typecho 数据库。工具元数据走 JSON，和 `data/` 其它数据同构

---

## 2 放在哪里（本次核心问题）

### 2.1 磁盘目录 — 四种放法对比

| 方案 | 物理路径 | 访问 URL | 评价 |
|---|---|---|---|
| **A（推荐）** | `html/tools/<slug>/` | `/tools/<slug>/` | 与 `gallery/` `treasure/` `opensource/` 完全平级，URL 短，部署仍只传 `html/` | 
| B | `html/ExTools/<slug>/` | `/ExTools/<slug>/` | 符合你原本的命名，但站内目录**全小写**，大写目录在 Linux 上大小写敏感（`/extools/` 会 404），链接手写易错 |
| C | `html/tools/apps/<slug>/` | `/tools/apps/<slug>/` | 列表页和子应用彻底分离，扫描只扫 `apps/`，最干净；代价是 URL 多一层，且你手动放文件夹时容易放错层 |
| D | `html/data/tools/<slug>/` | — | **不可行**。`data/` 是「数据 + 凭据」目录（token、CA 证书、采集缓存都在里面），迟早要收紧访问；把可执行网页塞进去，等于逼着自己放松整个目录的防护 |

**结论：选 A。** 目录名用 `tools`，但**界面上叫「工具箱 / ExTools」都行** —— 目录名只是磁盘上的事，不用和产品名一致（`gallery` 在界面上叫「相册」也是同理）。

> 如果你坚持要 `ExTools` 这个名字，可以做成软链或者 `html/ExTools/` 只放一层子目录。但我不建议 —— 站内 9 个目录全小写，多一个大写的会成为长期的心智负担。

### 2.2 主页入口 — 现状是最好的答案

打开 `html/index.html` 第 166 行，**这张卡已经存在了**：

```html
<a class="projectItem" href="#">          <!-- ← 只改这里 -->
  <div class="projectItemLeft">
    <h1>工具箱</h1>
    <p>在线小工具合集</p>
  </div>
  <div class="projectItemRight">
    <img src="./static/img/i4.png" alt="">
  </div>
</a>
```

所以入口问题**不需要设计，只需要接线**：`href="#"` → `href="./tools/"`。一行改动。

为什么这个位置是对的（而不是左栏 / 图标行 / 新开分节）：

| 候选位置 | 语义 | 改动量 | 风险 | 判断 |
|---|---|---|---|---|
| **projectList 第 3 张卡** | 这里是**一级页面入口区**，博客/相册/百宝箱都在这 | 1 个 href | 无 | ★★★ **采用** |
| 左栏 `.left-sites` 加一项 | 那一区是**站外**站点按钮（GitHub、B站等） | 加 HTML + 图标 | 站内入口混进站外列表，语义打架 | ✗ |
| `#linksContainer` 图标行 | 现在只有「主题开关」「后台」两个 | 加图标 | 图标太隐蔽，且那是**功能开关**区不是导航区 | ✗ |
| 新开 `title[data-sec="tools"]` 分节 | 首页多一节介绍 | 要动 `content` 子元素顺序 | ⚠ **gazette 布局靠 `.title[data-sec]` 定位分栏**，新增分节会打乱双栏 | ✗ 高风险 |
| 顶部导航条 | 主站没有全局导航 | 要新建 | 影响 16 种组合 | ✗ |

**关键：projectList 是唯一「点了就走」的页面入口区**，工具箱是 `tools/index.html` 这样一个真实页面，性质与「百宝箱」完全同类。放这里，用户不用学习任何新东西。

### 2.3 后台入口

现有 4 个面板：主页配置 / 站点链接 / 社交链接 / 语录管理，全部 `addPanel(4, ...)` 挂在**后台顶部「设置」下拉**里，真实地址形如
`/typecho/admin/extending.php?panel=HomepageAdmin%2Ftools.php`。

第 5 个面板同名注册即可，位置在「设置」下拉里排第 5 项，与四个兄弟面板并列 —— **不用另开顶级菜单**。

### 2.4 一图看全

```
主页 index.html
  └─ projectList
       ├─ 博客      → ./blog/
       ├─ 相册      → ./gallery/
       ├─ 工具箱    → ./tools/     ← 唯一的改动点
       └─ 百宝箱    → ./treasure/
                        │
                        ▼
html/tools/
  ├─ index.html          ← 工具列表页（一级页面，自带 .back-link 回主页）
  ├─ _shared/            ← 可选：多个工具共用的 css/js（下划线开头，不参与扫描）
  ├─ pdf-merge/          ← 一个工具一个文件夹，丢进去就出现
  │    ├─ index.html
  │    └─ info.json      ← 可选，写 name/desc/icon/entry
  ├─ img-compress/
  │    └─ index.html
  └─ some-old-tool/
       └─ main.html      ← 没有 index.html 也能自动认出来
```

---

## 3 主题继承：三档接入（你构思里的"接口"具体是什么）

你说"如果网页按本体网站的显示效果接口开发，就同步主站效果" —— 这个"接口"拆开只有三样东西：

1. **文件引用**：`theme.js` + `root.css` + `skins.css`
2. **CSS 变量**：`--main_bg_color` / `--item_bg_color` / `--main_text_color` / `--purple_text_color` 等
3. **class 名**：想白拿卡片样式的，就复用 `.left-div` `.projectItem` `.title` 这些现成类名

按用了多少，分三档：

| 档位 | 子应用要做什么 | 达到的效果 | 适合 |
|---|---|---|---|
| **L1 全继承** | 引 3 个文件 + 用主站 class 名 | 和主站长得一模一样，切皮肤/切亮暗即时生效，毛玻璃颗粒全生效 | 自己写的工具（大多数） |
| **L2 半继承** | 只引 `theme.js` + `root.css`，样式全自己写，但颜色全用 CSS 变量 | 配色跟着主站变，排版是自己的 | 从网上扒来的、带自己设计的页面 |
| **L3 独立** | 什么都不引 | 完全自己的外观，切主站主题它不跟着变 | 第三方现成应用、需要强视觉辨识的工具 |

> ⚠ **不要引 `style.css`。** 那 400 多行全是给首页 `.zyyo-main` / `.zyyo-left` 那套 DOM 写的，子应用引了只会被无意义的规则干扰（treasure 引了是自己重写覆盖，代价是多写一堆 `!important`）。

### 3.1 L1 / L2 的最小接入模板（可复制）

```html
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<!-- ① 首屏抢跑：从 Cookie 读亮暗，避免白屏闪一下 -->
<script>document.documentElement.dataset.theme=(document.cookie.match(/(?:^| )themeState=([^;]*)/)||[])[1]||"Light"</script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" href="/data/config/favicon.ico">
<title>PDF 合并</title>
<!-- ② data-title-suffix：theme.js 会把站名拼到标题后面 -->
<script src="/static/js/theme.js" data-title-suffix="PDF 合并"></script>
<!-- ③ 顺序不能乱：root 先定义变量，skins 再按皮肤覆盖 -->
<link rel="stylesheet" href="/static/css/root.css">
<link rel="stylesheet" href="/static/css/skins.css">
</head>
<body>
  <!-- ④ 用主站变量，不要写死颜色 -->
  <div class="left-div">...</div>
</body>
</html>
```

**路径用绝对路径 `/static/...`**：当前 nginx 是站点根部署，绝对路径不会因为 `tools/<slug>/` 有几层而算错。若将来迁到子目录，改成 `../../static/` 即可（文档里记一笔）。

---

## 4 入口自动探测

列表页的每一张卡，`href` 从哪来，按下面顺序命中即停：

```
扫 html/tools/ 下的一级子目录
   排除：index.html（列表页自己）、以 . 或 _ 开头的目录
   ↓
① info.json 里有 entry 字段，且该文件真实存在        → 用它
② index.html 存在                                  → 用它
③ index.htm 存在                                   → 用它
④ 目录内 .html/.htm 总共只有 1 个                    → 用它
⑤ 有多个 → 挑文件名含 index / main / home 的         → 用它
⑥ 实在挑不出 → 卡片显示为「待指定入口」，不可点，后台标红提示
```

卡片的**显示信息**：

| 字段 | 来源优先级 |
|---|---|
| 名称 | `info.json.name` → 该 HTML 的 `<title>`（去掉 `data-title-suffix` 拼的那截）→ 目录名 |
| 描述 | `info.json.desc` → 空（卡片只显示标题，不留白） |
| 图标 | `info.json.icon` → 目录内 `icon.svg/png/ico` → 无图标时显示名称首字（沿用技能卡的现成做法） |
| 排序 | `info.json.order` → 目录名拼音序 |
| 显隐 | `info.json.hidden: true` 则不显示 |

**扫描放 PHP 做**（`get-tools.php`），因为浏览器不能列目录。扫描结果按目录 mtime 做缓存，无变更直接吐 JSON，不会每次都 `scandir`。

**降级**：万一某天站点切成纯静态托管（没 PHP），`get-tools.php` 失效 → 列表页 fallback 读 `tools/tools.json`（后台每次保存时顺手生成一份静态清单）。这是"渐进增强 + fallback"原则的落地。

---

## 5 数据与 API

### 5.1 一个工具的元数据

`html/tools/<slug>/info.json`（可选，全字段有默认值）：

```json
{
  "name": "PDF 合并",
  "desc": "把多个 PDF 拼成一个",
  "icon": "icon.svg",
  "entry": "index.html",
  "order": 10,
  "hidden": false,
  "theme": "inherit"
}
```

`theme` 三值：`inherit`（L1）/ `vars`（L2）/ `none`（L3）。**当前只是给后台参考和列表页加个小标签用，不参与渲染** —— 子应用引不引 CSS 是它自己 HTML 里决定的。

### 5.2 全局清单 `html/data/tools/tools.json`

后台增删改落在这里（工具顺序、自定义标题、手工指定入口）。**磁盘上的目录是真身，这个文件只是"人工覆盖层"** —— 目录被删了，这里对应的条目自动失效。

```json
{
  "version": 1,
  "items": {
    "pdf-merge": { "name": "PDF 合并", "order": 10, "entry": "index.html" }
  }
}
```

### 5.3 API

| 接口 | 方法 | 说明 |
|---|---|---|
| `/api/get-tools.php` | GET | 扫目录 + 合并 `tools.json` 覆盖层 → 返回列表。带 CORS |

返回：

```json
{ "ok": true, "items": [
  { "slug": "pdf-merge", "name": "PDF 合并", "desc": "...", "url": "/tools/pdf-merge/index.html",
    "icon": "/tools/pdf-merge/icon.svg", "source": "auto", "warn": null }
] }
```

`source` 标记是自动探测还是手工指定，后台据此高亮；`warn` 给「待指定入口」这类异常用。

新增 API 照现有规范：设 JSON + CORS 头 → 读文件 → 每个字段给默认值 → 出错也返 200 + 空数组，不抛 500。

---

## 6 列表页长什么样

`html/tools/index.html` 完全照 `treasure/index.html` 的骨架来（同源继承最省事）：

- 顶部 `.back-link` ← 返回主页
- `h1` 标题 + 一行 `.subtitle`（"N 个工具"）
- 卡片网格：`grid`，`minmax(280px, 1fr)`，间距 14px
- 每张卡：图标 / 名称 / 一句描述 / 右上角箭头（和百宝箱 B 方案改版后的卡片语言保持一致）
- 320/768/1440 三个断点验一遍零横向溢出
- 文字色阶**沿用百宝箱那套 `color-mix` 派生**，不写 `#888`（实测 3.24:1 不过 AA）

---

## 7 后台面板（第 5 个）

文件：`typecho/usr/plugins/HomepageAdmin/tools.php`

| 区域 | 内容 |
|---|---|
| 顶部 | 「重新扫描目录」按钮 + 各状态计数（正常 / 待指定 / 已隐藏） |
| 表格 | 每行一个工具：图标 / slug / 名称 / 入口文件 / 状态 / 操作 |
| 操作 | 编辑（名称/描述/排序/入口/显隐）、打开、删除条目（**不删磁盘文件**） |
| 底部 | 保存条（沿用现有 `.hp-savebar`） |

### 硬约束（照现有踩坑记录）

1. 后台**没有** `--bg / --border / --primary / --text / --gray`，用 `var()` 必须自己补齐 —— 新面板务必在 `main.main` 作用域里定义一遍
2. 表格类用 `.typecho-list-table`，小按钮用 `.btn-s`（**不存在** `.crud-table` / `.btn-sm`）
3. 前端变量 `--item_bg_color` 等在后台**一律无效**
4. 改完 PHP 必查 div 平衡与嵌套深度（净值 0、`depth` 不为负）
5. 所有 POST 必须 `$security->protect()`

---

## 8 安全（这块不能省）

子应用和主站**同源**，意味着任意一个子页面的 JS 都能读主站的 `localStorage` 和 Cookie。下面是必须做的：

### 8.1 nginx：`/tools/` 禁 PHP

```nginx
location ^~ /tools/ {
    location ~ \.php$ { return 403; }
    try_files $uri $uri/ =404;
}
```

不加这条，往 `tools/` 里丢个 `.php` 就等于给自己开了后门执行入口。

### 8.2 slug 白名单

`^[a-z0-9][a-z0-9_-]{0,31}$`。所有拼接路径的地方都过一遍，杜绝 `../` 穿越。

### 8.3 读写一律 `realpath` 校验

解析后必须以 `html/tools/` 的 realpath 开头，否则拒绝。

### 8.4 后台"改源码"（**建议先不做**）

如果做，只允许 `.html / .htm / .css / .js / .json / .md`，**硬禁 `.php`**；写入用临时文件 + `os.replace` 同款思路（PHP 用 `rename`），避免写一半把文件截断成 0 字节。

### 8.5 zip 上传（可选件）

做的话要防三样：zip slip（条目名含 `../`）、zip bomb（解压后体积上限，比如 50MB / 2000 个文件）、可执行后缀（`.php/.phtml/.phar` 直接跳过）。

### 8.6 L3 独立工具的建议

从外网抄来的工具（不确定它 JS 干了什么），**不要让它直接跑在同源顶层**。可选做法：卡片点击时用 `<iframe sandbox="allow-scripts allow-same-origin">` 嵌一层，或者干脆单独子域名。自用为主的话，先按普通静态页处理也行，但心里要有这个数。

---

## 9 与「百宝箱」合并（2026-11-08 改定，推翻 v0.1 的"不合并"）

### 9.1 先摆事实：为什么合并反而更顺

**① 主页四张卡的真实配置**（`data/config/config.json`，`script.js` 按 0~3 号位覆盖）：

| 位 | 配置字段 | 显示名称 | 链接 |
|---|---|---|---|
| 0 | `siteBlog*` | 博客 | `./blog/` |
| 1 | `siteGallery*` | 相册 | `./gallery/` |
| 2 | `siteToolbox*` | **开源** | `./opensource/` |
| 3 | `siteWiki*` | 百宝箱 | `./treasure/` |

「工具箱」的卡位被「开源」占了（字段名还叫 `siteToolbox`，属于历史错位）。**四张卡位已满** —— 想单独给工具箱开一个入口，就得挤掉一张或者加第五张。合并之后这个问题自动消失。

**② 你说的"开源页似乎有些问题"，根因不是代码**：

`data/github/repos-cache.json` 里只有 **3 个仓库**（longteng_H / tupian / shouhuinew），全部 **0 star、无描述、无语言标签**，缓存时间停在 2026-07-24。页面渲染逻辑是好的，只是没东西可显示。

> 同源的另一处：首页热力图的 `data/github/cache.json` 停在 2026-07-20，根因是 PHP curl **没有 CA 证书**（errno 60）。这条早就在记忆里记着，未修。

**③ 百宝箱现在的 21 条，语义上早就有"工具"了**：

| 分类 | 条数 | 形态 |
|---|---|---|
| 实用工具 | 5 | 外链 |
| 在线小工具 | 4 | 外链 |
| 书签收藏 | 4 | 外链 |
| 脚本片段 | 3 | 站内弹窗代码 |
| 速查表 | 3 | 站内弹窗代码 |
| 学习笔记 | 2 | 站内弹窗代码 |

「实用工具」+「在线小工具」= **9 条**，它们和"工具箱"的差别**只有一个：外链 vs 自托管**。

所以"工具箱"这个概念不是新增的，是**已经存在但分散在两处**的。合并是把它收拢，不是发明新东西。

### 9.2 合并的收益与代价

| | 各做各的 | 合并到一页 |
|---|---|---|
| 一级入口 | 要挤卡位（已满） | 不需要，藏在 tab 里 |
| 搜索 | 两套各写一遍 | 一套逻辑、一个输入框 |
| 分类体系 | 两套平行的胶囊 | 顶层一组 + 内部各自分类 |
| 主页改动 | 改配置 / 加卡 | **零改动** |
| 用户路径 | 想知道工具在哪 | 进百宝箱就能看到两个 tab |
| 代价 | — | 单页文件从 392 行涨到 ~560 行；两个 tab 让首屏多一层 |

结论：**可行，且比独立做更省事**。代价是单文件变长，但零构建原则下拆成多个 js 也只是多几个请求，不划算 —— 先接受。

### 9.3 合并后的信息架构

```
/treasure/                      ← 唯一页面，主页那张「百宝箱」卡直接进来
│
├─ [ 百宝箱 21 ]  [ 工具箱 3 ]   ← 新增大号切换器（吸顶）
│
├─ h1 + 副标题                    ← 随 tab 变
├─ 搜索框                          ← 两个 tab 共用，只搜当前 tab
├─ 标签云（focus 时展开）          ← 百宝箱侧才有
├─ 分类胶囊 + 计数                 ← 各自一套分类
└─ 卡片网格                        ← 复用同一套 .card
```

URL 带状态：`/treasure/`（默认百宝箱）、`/treasure/?tab=tools`。

### 9.4 顶部切换器（"类似顶栏、要大一些"）

**规格**

| 项 | 值 | 理由 |
|---|---|---|
| 整条高度 | 64px（含内边距） | 比现有分类胶囊（34px）大一个量级，视觉上是"顶栏"不是"标签" |
| 按钮高度 | 48px | 拇指友好，≥44px |
| 字号 | 16px / 字重 500 | 上一级导航的层级，比分类胶囊的 14px 高一档 |
| 图标 | 18px 线性图标（收藏=书签、工具=扳手） | 两字名称 + 图标，扫读更快 |
| 圆角 | 容器 14px、按钮 10px | 与卡片 12px 同族 |
| 选中态 | 填充 `--t-link`、文字取 `--main_bg_color` | 复用现有配色，不引入新色 |
| 未选中 | 透明底 + `--t-hover` 描边，hover 描边转 `--t-link` | |
| 数量角标 | 名称右侧小号数字，选中态反色 | 让人知道另一个 tab 有多少东西 |
| 最大宽度 | 440px，左对齐 | 占满 1200px 会显得很蠢；左对齐与 h1、搜索框对齐 |
| 移动端 | ≤460px 时等宽 50%，字号降到 15px | 两个 tab 一定排得开 |

**放哪**：`.back-link` 之下、`h1` 之上。这是页面最顶部的位置，名副其实的"顶栏"。

**吸不吸顶** —— 这是本次唯一需要权衡的点：

| 方案 | 好处 | 代价 |
|---|---|---|
| **不吸顶**（推荐） | 零风险，跟随页面滚走 | 滚下去之后切 tab 要回到顶部 |
| 吸顶 `position:sticky; top:0` | 随时可切 | ① 需要不透明背景，**页面设了背景图时会露馅**，得用 `backdrop-filter: blur()` + 半透明底兜；② `.deco-side` 装饰图是 `position:fixed; z-index:999`，吸顶条要压在它下面才不打架；③ 460px 下吸顶条会占掉 1/8 屏高 |

内容只有 21+3 条，一屏半就到底了，吸顶的收益其实很小。**建议先不吸顶**，做成"看起来像顶栏"就够了；如果实际用起来嫌麻烦，再加 sticky（那时背景图/毛玻璃场景已经能实测）。

### 9.5 搜索

现在只搜 `title` 和 `tags`，**不搜 `desc`** —— 比如搜"格式化"搜不到"在线 JSON 解析、格式化、压缩、转义"这条描述里的词。

合并后统一成：

```
1. 按当前 tab 过滤（百宝箱 / 工具箱）
2. 再按分类胶囊过滤（"全部"则不过滤）
3. 再按标签过滤（仅百宝箱侧有标签云）
4. 最后按关键词过滤：title + desc + tags 三处都搜
5. 同时对另一个 tab 跑一遍同样的关键词，把命中数显示在它的角标上
```

第 5 条是关键体验：搜"pdf"时，百宝箱里没有，但「工具箱」角标会变成 `工具箱 2`，用户知道该切过去，而不是以为没结果。

**工具侧要不要有标签云**：`info.json` 里可以填 `tags`，但工具数量少（个位数）时标签云是负担。**先不给工具做标签云**，只让它参与关键词搜索和分类。

### 9.6 数据与加载

两个接口各自独立，前端合并：

```
Promise.all([
  fetch('../api/get-treasure.php').then(r => r.json()).catch(() => []),
  fetch('../api/get-tools.php').then(r => r.json()).catch(() => [])
])
```

**各自 catch 成空数组**，一侧挂了另一侧照常显示 —— 这是"渐进增强 + fallback"原则。

合并后内存里是同一个数组，靠 `kind` 区分：

```js
{ kind:'treasure', cat, title, desc, url, tags, code }
{ kind:'tool',     cat, title, desc, url:'/tools/x/', tags, icon, slug }
```

分类胶囊的来源也要分开收集：百宝箱的 `cat` 来自其自身条目，工具的 `cat` 来自 `info.json.cat`（没填就归入「其他」）。

### 9.7 卡片差异

共用 `.card` 的骨架和样式，只有三处不同：

| | 百宝箱卡 | 工具卡 |
|---|---|---|
| 右上角图标 | 有代码 → 展开 ⤢；有网址 → 外链 ↗ | 进入 →（同站跳转，不新窗口） |
| 点击行为 | 有 `code` → 弹窗；有 `url` → **新窗口**打开 | **当前页跳转**到 `/tools/<slug>/` |
| 图标位 | 无 | 有 `icon` 时在标题左侧放 20px 图标；无则省略 |

现有 `render()` 里 `it.url` 一律 `window.open(..., '_blank')`，加一个 `kind === 'tool'` 的分支改成 `location.href` 即可，改动很小。

### 9.8 内容重叠怎么处理（重要）

合并后会出现"为什么 `json.cn` 在百宝箱、`PDF 合并` 在工具箱"的困惑。三个选项：

| 方案 | 做法 | 问题 |
|---|---|---|
| A 保持现状 | 外链归百宝箱、自托管归工具箱，两边都有"工具"类 | 语义有点绕，但最省事 |
| B 把「实用工具」「在线小工具」迁到工具箱 tab | 百宝箱只留代码/笔记/书签 | 那 9 条是外链，工具 tab 变成"外链工具+站内工具"混合，点击行为又不一致 |
| **C（推荐）** | 保持 A 的数据分布，但**把 tab 名字改成行为导向**：「收藏」「工具」 | 用户按"点了会发生什么"来理解，而不是按"是不是工具" |

C 的命名：

- **收藏** —— 点开是别的网站 / 弹出一段代码（21 条）
- **工具** —— 点开在本站里用（3 条，逐渐长）

不过你已经习惯"百宝箱/工具箱"这两个名字了，用 `百宝箱 / 工具箱` 也行，只是副标题要写清楚区别：
百宝箱 = "外部链接与代码片段"，工具箱 = "在本站直接能用的小工具"。

**这一点需要你定**（见 §11）。

### 9.9 要改的文件

| 文件 | 改动 |
|---|---|
| `html/treasure/index.html` | 加切换器 DOM + CSS；`items` 改为两源合并；`render()` 加 `kind` 分支；搜索加 `desc`；URL 读写 `?tab=` |
| `html/api/get-tools.php` | 新建（扫 `tools/` 目录） |
| `html/tools/index.html` | **不做了**（原计划的独立列表页合并后不再需要） |
| `html/data/tools/tools.json` | 新建（人工覆盖层，可后置） |
| `html/index.html` | **零改动**（百宝箱那张卡继续指向 `./treasure/`） |
| `typecho/.../HomepageAdmin/tools.php` | 新建（仍是第 5 个面板，管工具元数据） |
| `nginx-blog.conf.example` | 加 `location ^~ /tools/` 禁 PHP |

比 v0.1 的方案**少做一个页面**（`tools/index.html`），这是合并带来的直接减量。

### 9.10 风险清单

| # | 风险 | 规避 |
|---|---|---|
| 1 | 工具只有 3 个时，大切换器一半是空的，观感头重脚轻 | 工具数 < 2 时不显示切换器，直接进百宝箱；或工具 tab 显示"往 html/tools/ 丢文件夹"引导卡 |
| 2 | 两层 tab（大切换 + 分类胶囊）在 460px 下拥挤 | 大切换器 ≤460 等宽 50%；分类胶囊本来就 `flex-wrap` |
| 3 | 吸顶时背景图场景露馅 | 先不吸顶（§9.4） |
| 4 | 单页文件 392 → ~560 行 | 接受；高于 700 行时再考虑拆 `treasure.js` |
| 5 | 工具卡没有 `code`，弹窗逻辑分支多 | `render()` 里按 `kind` 早返回，不共用弹窗分支 |
| 6 | `?tab=` 与未来的锚点冲突 | 用 query 不用 hash；`history.replaceState` 更新，不污染历史栈 |

---

## 10 实施顺序（合并版，每步可独立验收）

| 步骤 | 内容 | 验收标准 |
|---|---|---|
| **① 扫描 API** | `api/get-tools.php` + 建两个测试目录 | `curl /api/get-tools.php` 能返回 2 条，含自动探测出的入口 |
| **② 切换器** | 只加 UI 和 `?tab=`，先不接工具数据（工具 tab 显示占位） | 两个 tab 互切，刷新后停在同一 tab，亮暗/皮肤下配色都对 |
| **③ 接数据** | `Promise.all` 合并两源 + 卡片 `kind` 分支 | 工具 tab 里点卡片能跳到 `/tools/xxx/` |
| **④ 搜索打通** | 搜索纳入 `desc` + 另一 tab 角标提示 | 搜"pdf"、搜"格式化"都能命中该命中的 |
| **⑤ 后台** | 第 5 个面板管工具元数据 | 后台改名称，前台刷新即变 |

建议 ①~③ 一起做（缺一个都不成闭环），④⑤ 可以后置。

---

## 11 需要你拍板的事

| # | 问题 | 我的建议 |
|---|---|---|
| 1 | tab 叫什么 | `百宝箱 / 工具箱`（沿用习惯）；副标题区分"外链收藏" vs "站内工具"。若想更准确就用 `收藏 / 工具` |
| 2 | 切换器吸不吸顶 | **先不吸顶**。内容短，收益小，背景图场景还有坑 |
| 3 | 工具只有 2 个时也显示切换器吗 | **< 2 个就隐藏**，等有内容再出现，避免空 tab |
| 4 | 目录还叫 `tools/` 吗 | 是（理由见 §2.1，与合并无关） |
| 5 | 开源页那 3 个仓库要不要一起处理 | 单独一件事。根因是 token/数据，不是代码；要修就重新拉一次 API |
| 6 | 最外层标题标题怎么变 | 切到工具 tab 时 `document.title` 跟着变成"工具箱 - 站名" |

---

## 12 实施记录（v1.0，2026-11-08 已完成）

### 12.1 实际落地的东西

| 文件 | 状态 | 说明 |
|---|---|---|
| `html/tools/json-format/` | 新建 | JSON 格式化 / 压缩 / 转义 / 校验，含 `info.json` |
| `html/tools/timestamp/` | 新建 | 时间戳 ↔ 日期互转，含 `info.json` |
| `html/api/get-tools.php` | 新建 | 扫目录 + 自动探测入口，支持 `?all=1` |
| `html/treasure/index.html` | 改 | 加顶部切换器、两源合并、搜索纳入 `desc`、跨 tab 角标 |
| `nginx-blog.conf.example` | 改 | 加 `location ^~ /tools/`，禁 PHP 执行 |
| `html/index.html` | **未动** | 百宝箱卡继续指向 `./treasure/`，工具箱藏在 tab 里 |

### 12.2 和设计稿的三处偏差（都是往简单方向偏）

**① 元数据不再走 `data/tools/tools.json` 覆盖层，直接读目录内的 `info.json`。**

原设计是「目录是真身 + 一个全局 JSON 做人工覆盖层」，实际发现多一层同步是纯负担：改名要写两处、目录删了还要清条目。改成**元数据跟着工具走**，`tools/<slug>/info.json` 就地解决。没填就自动探测，填了优先于探测。

字段：`name / desc / cat / tags / icon / entry / order / hidden`，全部可选。

**② 探测不到入口的目录，前台默认不显示。**

原设计是「显示为待指定、置灰不可点」，实际做出来长这样：卡片半透明 + 一行红字「目录内没有找到 HTML 入口，请在 info.json 里指定 entry」。这是**站主看的配置报错，不该给访客看**，所以改成 `get-tools.php` 默认过滤掉 `url` 为空的项，后台管理页用 `?all=1` 才拿全量（含 `warn` 字段）。

**③ 切换 tab 时保留搜索词（设计稿没写，实现时补的）。**

在百宝箱搜「时间戳」，工具箱角标亮成 `1` —— 切过去如果搜索框被清空，那个角标就白提示了。现在搜索词跨 tab 保留，只是重置分类和标签。

### 12.3 怎么加一个新工具

```
1. 在 html/tools/ 下新建一个文件夹，名字只能是 a-z 0-9 - _（≤32 位）
2. 丢一个 index.html 进去（文件名不叫 index 也行，会自动认）
3. 想控制名称/描述/分类/排序，加一个 info.json
```

不用改任何代码。刷新 `/treasure/?tab=tools` 就能看到。

`info.json` 示例：

```json
{
  "name": "PDF 合并",
  "desc": "把多个 PDF 拼成一个",
  "cat": "文档",
  "tags": ["pdf", "合并"],
  "order": 30
}
```

以 `_` 或 `.` 开头的目录不参与扫描（放共用资源用）。

### 12.4 工具页怎么继承主站主题

复制 `tools/json-format/index.html` 的 `<head>`，改标题即可。三行关键：

```html
<script src="../../static/js/theme.js" data-title-suffix="工具名"></script>
<link rel="stylesheet" href="../../static/css/root.css">
<link rel="stylesheet" href="../../static/css/skins.css">
```

然后颜色一律用变量：`--main_bg_color` / `--item_bg_color` / `--main_text_color` / `--purple_text_color` / `--item_hover_color`。
文字色阶用 `color-mix` 派生（抄 treasure 顶部那段 `--t-body / --t-mute / --t-link`）。

⚠ **不要引 `style.css`**，那 400 行全是给首页 DOM 写的。
⚠ 返回链接写 `../../treasure/?tab=tools`，游客点「工具箱」能回到列表。

### 12.5 验证记录

| 项 | 方法 | 结果 |
|---|---|---|
| 页面横向溢出 | iframe 逐档量 `scrollWidth - clientWidth` | 390 / 360 / 320 / 768 全部 **0** |
| 切换器自适应 | 同上，量 `offsetWidth` | 390→350、360→320、320→280、768→440 |
| 卡片单列 | 同上 | ≤460 单列，760 双列，768 上 260px 定宽 |
| 两源合并 | 实际请求 | 百宝箱 21 + 工具箱 2，角标正确 |
| 搜索跨 tab | 搜「时间戳」 | 百宝箱 1 项，工具箱角标同步变 1 |
| 搜索保留 | 切 tab 后再看输入框 | 保留原词，结果 1 项 |
| URL 同步 | 切到工具箱 | `?tab=tools`；切回自动去掉参数 |
| 点击跳转 | 点首卡 | 落到 `/tools/json-format/index.html` |
| 无入口目录 | 建空目录 | 前台隐藏，`?all=1` 可见且带 `warn` |
| 下划线目录 | 建 `_shared/` | 不参与扫描 |
| 暗色主题 | 设 cookie 后截图 | 切换器/卡片/胶囊对比清晰 |

### 12.6 还没做的

| # | 项 | 为什么先不做 |
|---|---|---|
| 1 | 后台第 5 个面板（增删改工具元数据） | 现在改 `info.json` 也就一行，面板等工具多了再做 |
| 2 | zip 上传解压 | 直接往磁盘丢文件夹更省事 |
| 3 | 工具标签云 | 工具个位数时是负担 |
| 4 | 切换器吸顶 | 内容短，收益小（见 §9.4） |

### 12.7 线上隐患：`deny /data/` 一刀切（2026-11-08 已修）

原配置 `location ^~ /data/ { deny all; }`，本意是保护 GitHub token，实际把**所有静态资源**也挡了：

| 被挡的东西 | 谁在用 | 线上表现 |
|---|---|---|
| `data/config/config.json` | `theme.js` | 主题/皮肤/布局全部退回默认值 |
| `data/config/wallpaper.json` | 壁纸引擎 | 退回内置默认场景 |
| `data/config/favicon.ico` | `<link rel=icon>` | 站点图标不显示 |
| `data/avatar/avatar.png`、`frame.png` | 首页两处头像 | **头像框和头像都是破图** |
| `data/sites/<slug>/icon.*` | `get-sites.php` 返回的图标路径 | 所有站点按钮图标消失 |
| `data/gallery/<slug>/*.jpg` | 相册页 | 相册全是破图 |
| `data/bilibili/logo.png` | `script.js` | B 站卡片图标消失 |

本地 PHP 内置服务器没有这条规则，所以**本地一切正常，只有线上坏**。

**修法（两条都做了）**

① nginx 改成黑名单 —— 只挡凭据，其余放行：

```nginx
location ^~ /data/github/ { deny all; }                # token / CA / 采集缓存
location = /data/bilibili/stats.json { deny all; }
location ~* ^/data/.*\.(log|pem|txt)$ { deny all; }    # 调试日志、证书、令牌
```

同一份规则同步写进 `nginx-blog.conf.example` 与 `setup-nginx.sh`（后者是 heredoc 生成配置的地方，**改一处不改另一处等于没改**）。

② `theme.js` 加回退：`config.json` 取不到（非 2xx）时改请求 `api/get-config.php`。
这样即使线上还没来得及换 nginx 配置，主题也不会退回出厂设置。

**验证方式**（本地没有 nginx，用 PHP 内置服务器的路由脚本模拟）：

```php
// 静态 /data/* 一律 403，PHP 仍能读文件系统 —— 等价于线上环境
if (strpos($uri, '/data/') === 0) { http_response_code(403); return true; }
```

| 场景 | `SiteTheme.config` | title | themeColor |
|---|---|---|---|
| 静态可读（本地） | 有 | 龙腾的垃圾堆 | `#c07050` |
| **静态 403 + 接口 200** | **有** | **龙腾的垃圾堆** | **`#c07050`** |

两行完全一致 → 回退拿到的是真实配置，不是默认值。

⚠ 部署必须换 nginx 配置。**不换的话头像、相册、站点图标在线上依然是破图**，`theme.js` 的回退只能救配置，救不了图片。

### 12.8 同一批修掉的「指向不存在文件」（2026-11-08）

排查 `/data/` 时顺带发现三处引用指向了根本不存在的文件，都会在线上留下 404：

| 位置 | 原来指向 | 问题 | 改成 |
|---|---|---|---|
| `static/js/script.js` 站点图标兜底 | `./static/img/favicon.ico` | 该文件不存在；且 `onerror` 里又把 `src` 设回**同一个地址**，一个缺图站点就能刷出一串 `404 → 再请求 → 再 404` | 内联 SVG data URI（0 请求），并 `this.onerror = null` 只回退一次 |
| `api/get-config.php` 默认 `avatarPath` | `./static/img/logo.png` | 不存在 → `config.json` 丢失时头像直接破图 | `./data/avatar/avatar.png`（实际存在） |
| `HomepageAdmin/config.php` 默认 `avatarPath` | 同上 | 后台新建配置时写入的就是坏路径 | 同上 |
| `typecho/usr/themes/personal/header.php` | `siteUrl + static/img/favicon.ico` | `typecho/static/` 不存在 | `/data/config/favicon.ico`；⚠ 该主题**当前未启用**（启用的是 `default`），属预防性修正 |

验证：`node --check` + `php -l` 全过；兜底 SVG 解码合法；`data/config/favicon.ico` 返回 200（205KB）；
`config.json` 改名后 `get-config.php` 返回的 `avatarPath` 指向真实文件。

