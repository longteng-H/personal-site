# 后台设置页布局（当前：D 侧栏分区 · 详情页式）

> 对象：`html/typecho/usr/plugins/HomepageAdmin/config.php`（Typecho 后台「设置 → 主页配置」）
> 备份：`.workbuddy/backup/admin-ui-20261108-1600/config.php`（D 改前）+ `个人网站_备份_20261108_1600.zip`

## 0 版本沿革

| 版本 | 形态 | 问题 |
|---|---|---|
| 原版 | `col-tb-8` 单列 773px，60 个全宽输入框 | 整页 11494px，约 12 屏 |
| C（15:50） | 吃满 1160 + 左侧目录 + 全展开滚动 | 只省 9.7%，仍要一路滚 |
| **D（16:05，当前）** | **固定视口框架：左侧分区栏 + 右侧单区详情页** | 页面本身不再滚动 |

D 的动机：C 方案解决的是「对齐和扫读」，但「找某项设置」仍然要在 10000px 里滚。设置页的真实访问模式是「我要改背景 → 直接去背景」，所以应当一屏一区。

---

## 1 现在的结构

```
.hp-layout                     grid: 238px | 1fr，gap 0，height:calc(100vh - 172px)
                               左右用 margin:calc(50% - 50vw) 撑破 Typecho 容器，贴窗口两边
├─ aside.hp-side               左栏：5 组标题 + 16 条（无品牌块/头像昵称）
│                              浅灰底 + 右侧 1px 分隔线，自身 overflow:auto
└─ .hp-main                    flex column，height:100%，overflow:hidden
   ├─ .hp-pane-head            固定：h2 大标题 + p 灰色副标题
   ├─ .hp-pane-body            flex:1，overflow:auto ← 唯一滚动的容器
   │  ├─ .hp-group-head ×5     仍留在 DOM，hp-ready 后被隐藏
   │  └─ .section-card ×16     只有 .is-on 那张 display:grid
   └─ .hp-savebar              固定：改完记得保存 + 保存设置
```

**贴边的算法**：Typecho 的 `.body.container` 宽 1160 居中，在 1440 视口下左右各留 125px，列内还有 10px padding。`.hp-layout` 的包含块正好居中且宽 1140，所以 `margin-left/right: calc(50% - 50vw)` 得到 ±135px，宽度自动变成 1140 + 270 = 视口宽。不用 `width:100vw`（那个含滚动条宽度，会撑出横向滚动条）。

**视图切换 = 切 class，不搬节点。** 16 张卡始终在 `<form>` 内，隐藏的 `input/select/textarea` 照常参与提交（实测 `FormData` 切换前后都是 131 条）。

## 2 四个必须守住的点

1. **`hp-ready` 开关**：隐藏非当前卡的规则写成 `#homepage-config-form.hp-ready .section-card { display:none }`。这个 class 由 JS 在接管完成后才加上——万一脚本报错，全部卡片照常可见可提交，不会白屏。
2. **没有 `required`**：已确认表单 0 处 `required`。若有，`display:none` 的必填控件会触发 `An invalid form control is not focusable` 并**静默阻止提交**，这是这类改法最容易踩的坑。
3. **高度预算 178px**：顶栏 + page-title + 上下边距。`min-height:520px` 兜底，视口过矮时允许整页滚动，不会压塌。
4. **≤900 放弃锁视口**：退回整页滚动 + 顶部横向 chips，否则手机上右侧内容区只剩 300px。

## 3 改动清单

| 位置 | 改动 |
|---|---|
| CSS · 骨架 | `.hp-layout` 加 `height:calc(100vh - 172px)`；`gap:0`；`margin:calc(50% - 50vw)` 贴窗口两边 |
| CSS · 左栏 | 宽 238px；浅灰底 + 右侧 1px 线（去掉整块圆角边框）；条目字号 12 → **14px**、分组标题 → 11px；栏内 `padding:12px 14px 18px`、条目/分组标题左右各 12px，文字距窗口左 **26px** |
| CSS · 详情页 | 新增 `.hp-pane-head`（标题/副标题）、`.hp-pane-body`（唯一滚动区） |
| CSS · 显示控制 | 新增 `hp-ready` 三条规则 + `.is-on`；卡内 `h3` 隐藏（标题已提到 pane-head） |
| CSS · 滚动条 | pane-body / hp-side 的 8px 细滚动条 + `scrollbar-gutter:stable` 防抖动 |
| CSS · 保存条 | 从 `position:sticky` 改为 flex 末尾固定行 |
| HTML | `.hp-main` 内加 `.hp-pane-head` + 打开 `.hp-pane-body`；`hp-savebar` 移进 `.hp-main` 末尾（`.hp-brand` 已于 16:22 移除） |
| JS | 整段重写：点击切 class、更新标题/副标题、`scrollTop=0`、`localStorage` 记住分区 |

JS 里分组副标题的取法：遍历 `body.children`，遇到 `.hp-group-head` 就记下 `h2` 文字与该组 `.hint`，后面的卡继承——所以「基本信息」页的副标题自动是「站点名称、个人介绍、头像」，不需要在 16 个 `<a>` 上手写。

## 4 验收数据

| 项 | 结果 |
|---|---|
| 16 个分区逐个点击 | 每次可见卡片恰好 1 张，标题/副标题正确，`scrollTop` 归 0 |
| 页面总高 vs 视口 | 每个分区都是 `docH == winH`（805/805），整页不滚动 |
| 面板内部滚动 | 百宝箱 1901 / 相册 975 / 主题 821 / 风格 764 / 背景 694 / 装饰 623（容器 493） |
| 表单字段 | 126 → 126，逐一比对无增无减 |
| FormData 条目 | 131 → 131（切到百宝箱后不变） |
| 横向溢出 | 1440/1200/1024/900/768/640/390 全部 `scrollW == clientW` |
| 贴边 | 1440 下 `.hp-layout` x=0、right=1440，左栏紧贴窗口左、内容贴右 |
| 侧栏留白 | 条目文字距窗口左 26px（14 栏 padding + 12 条目 padding），分组标题与条目左边缘对齐 |
| 窄屏 | ≤900 撤销贴边回到容器内、胶囊改横向；640 起标签回到控件上方；390 整页滚动 docH 1137 |
| div 开/闭 | 102 / 102；`php -l` 通过 |

⚠ **390 的图不能靠 `--window-size=390` 截**：Edge/Chrome headless 有最小窗口宽（约 500），截图会被裁成 390 但布局仍按 500 排，看起来像胶囊溢出，实际是假象。要验证窄屏必须用固定宽度的同源 iframe。

## 5 已知未做

1. **危险按钮降噪**：6 张表格每行 2–3 个红色实心按钮（百宝箱 21 行 = 60+ 红块），视觉噪音仍盖过内容。
2. **保存条无 dirty 态**：常驻显示，没有「有改动才出现 / 显示保存中」。
3. **无分组级概览**：现在粒度是一卡一页，5 个分组只作视觉分组，不能整组显示。
4. 390 宽 `table.typecho-table` 溢出是既有问题，非本次引入。

## 6 复现验证

```bash
# 桩环境渲染（不需要登录 Typecho）
php .workbuddy/preview/stub/build.php > .workbuddy/preview/admin-settings-side.html
# 截图
msedge --headless=new --window-size=1440,1000 --screenshot=out.png "file:///…/admin-settings-side.html"
```

桩环境在 `.workbuddy/preview/stub/`（`build.php` + 空模板 + `PluginStub.php`，模拟 `$request/$security/$options`）。

⚠ 两个老坑：`--window-size` 对 `--dump-dom` **不改 viewport**，量尺寸必须用同源 iframe（`--allow-file-access-from-files`）；无头浏览器不派发 scroll 事件，测点击类交互要自己 `.click()`。

---

## 7 字段显示修正（2026-11-08 16:26）

三个问题，都出在「控件/标签装不下文字」：

1. **下拉框文字被上下裁掉**。后台全局 CSS 有 `select{height:28px}` 写死高度，而插件给 `.text` 加了 `padding:.5em .8em`（上下约 13px）+ 1px 边框，14px 文字在 28px 里差 1px 装不下，视觉上被切掉半截（截图里的「当前语录文件 → nice.json」）。
   修法：`select.text { height:32px; padding:0 .8em; line-height:1.5 }`，高度与 input（32.1px）对齐。
2. **长标签换行**。标签列原来固定 118px，`语录打字速度（毫秒/字）`、`GitHub 缓存时间（秒）` 这类 12–13 字标签会断成两行且出现孤字。
   修法：`grid-template-columns: fit-content(230px) minmax(0,1fr)` + `.typecho-label { min-width:118px }`。短标签仍 118px，长标签自动放宽到刚好放下（实测 138 / 161 / 177px），**一次只显示一张卡，列宽差异不可见**。
3. **说明文字不再写死偏移**。原来的 `.description` 靠 `padding-left:calc(118px + 16px)` 对齐控件，列宽自适应后会错位。
   修法：`.description { grid-column:2 }` 直接落在控件那一列；`h3 + .description`（卡片级说明）例外，用 `grid-column:1/-1` 通栏左对齐。

验证：16 个分区逐个切换，**0 处标签换行**、0 处横向溢出（1440/1200/1024/900/768/640/390）、16/16 每次恰好 1 张卡可见、`docH == winH` 全部成立。

---

## 8 视觉美化（2026-11-08 16:40）

原版是「白底 + 灰描边」的纯功能样式，层级只靠字号区分，观感单调。这次在**不动结构、不动字段**的前提下重做了颜色与层次。

### 8.1 变量与层次

```css
--primary:#467B96  --text:#2f3540  --gray:#7c8590  --border:#e5e8ec
--line:#eef0f3    --soft:#f7f9fa  --shadow-sm / --shadow-md
```

> ⚠ 这组线色在 §9 里整体加深了，以 §9 的值为准。

内容区底色 `--soft`（浅灰），卡片是纯白 + `--shadow-sm` 浮在上面 —— 靠明度和阴影拉开层级，不再平铺一片白。

### 8.2 逐块改动

| 区域 | 改动 |
|---|---|
| 左侧栏 | 竖向浅渐变（#fcfdfe → #f5f7f9）；分组标题加 13px 前导短线；条目 14px、圆角 7px、hover 浅灰；选中态 = 主色 13% 底 + 20% 描边 + 左侧 3px 渐变竖条 |
| 标题区 | 顶部主色 7% → 白色的竖向渐变；`h2` 前置 4px 渐变竖条（伪元素，不干扰 JS 写的 `textContent`）；副标题左缩进对齐 |
| 卡片 | 圆角 12px、`--shadow-sm`、hover 提亮边框 + `--shadow-md`；当前卡左上角 44×3px 渐变「书签条」；切换时 0.22s 淡入上移 |
| 字段 | 标签 #6b7480 / 行高 1.45；输入框圆角 8px + `inset 0 1px 1px` 内阴影，hover 边框加深，focus 主色边 + 16% 光圈 |
| 表格 | 表头 #f3f6f8 底 + 圆角顶边；行线 #edeff3；行悬停主色 5%；`word-break` 从 `break-all` 改 `normal + overflow-wrap:anywhere`（否则标题列被压成一列竖字） |
| 操作按钮 | 单元格内 `.btn` 统一小号；**只对带 `style="color:red"` 的删除按钮**做描边降噪（透明底 + 砖红 #b4453b 边框，`!important` 覆盖内联红），编辑/重命名保持普通按钮 |
| 保存条 | 顶浅渐变 + 上投影；提示文字前加 7px 主色圆点（带 3px 光圈）；保存按钮改渐变 + 双层阴影 + hover 提亮 |
| 说明文字 | 统一 `.82em / 1.6`；卡片级导语（`h3 + .description`）加虚线分隔；`h4 + .description` 恢复通栏 |

### 8.3 两个坑

1. **截图必须等动画**：`animation ... both` 在 load 后立刻截图会拍到 opacity 0.3 的半透明中间态，看着像整页发灰。加 `--virtual-time-budget=1500` 再截。
2. **别按类名批量染红按钮**：`td .btn` 会连「编辑/重命名」一起染红（它们不带内联色）。要用 `[style*="color:red"]` 精确匹配删除按钮。

验证：126 字段无增减、16 分区 0 异常、7 个宽度零横溢、div 100/100、`php -l` 通过。

---

## 9 线条加深（2026-11-08 16:55）

反馈：「分割线都太不清晰了，看不清」。原因是 §8 用的线色全挤在 `#e5e8ec ~ #eef0f3` 这 20 级色差里，对白底的对比度只有 **1.24:1** 左右，1px 实线在普通屏幕上基本消失。

### 9.1 线色分三档（不再一个灰走天下）

| 变量 | 旧值 | 新值 | 用途 | 对白底对比度 |
|---|---|---|---|---|
| `--line` | `#eef0f3` | `#dfe4ea` | 卡内浅分隔、`hr` | 1.28:1 |
| `--border` | `#e5e8ec` | `#d3dae2` | 卡片外框、输入框、表格外框 | 1.44:1 |
| `--divider`（新增） | — | `#c3ccd6` | 侧栏右边、标题区下边、保存条上边、layout 上下边、`th` 下边 | 1.67:1 |

分档而不是统一加深的原因：结构性大分隔（把窗口切成几块）需要最强，卡内细线只需要"能看见"，全都用最深色会显得生硬。

### 9.2 其他配套

| 位置 | 改动 |
|---|---|
| 侧栏背景 | `#fcfdfe→#f5f7f9` 改 `#fbfcfd→#eef2f6`（原来和右侧 `--soft:#f7f9fa` 几乎同色，分界全靠一条线） |
| 侧栏分组短线 | `opacity` .45 → .62 |
| 卡片导语分隔 | `1px dashed #e6eaee` → `1px solid var(--border)`（虚线本身观感就弱） |
| 输入框 | 边框 `#e2e6eb`→`#cbd3dc`，hover `#ccd2da`→`#aab4c0`，内阴影 .03→.05 |
| 表格 | 表头底 `#f3f6f8`→`#eef2f6`；行线 `#edeff3`→`var(--border)`（行线必须比卡内线更清楚，否则表格会糊成一片） |
| 阴影 | `--shadow-sm` .04/.07、`--shadow-md` .06→.09，卡片浮起感跟上边框深度 |

### 9.3 顺手修掉一个盲点

`table.typecho-table`（左侧站点、相册管理等 2 处）在 Typecho 后台只有内联 `margin-top/font-size`，**本身没有任何边框和行线** —— 之前 §8 只给 `.crud-table` 补了样式，这两张表一直是裸的。现已把 10 条 `.crud-table` 规则全部改成分组选择器，两套表共用一套线。

> 改法：`#homepage-config-form table.crud-table th, #homepage-config-form table.typecho-table th { … }` —— **不能**用 replace_all 直接替换 `table.crud-table` 字符串，逗号后面会漏掉 `th/td` 部分。

### 9.4 验收

`php -l` 通过；1440 / 900 / 768 三档截图确认侧栏分界、卡片外框、导语线、输入框、表格外框与行线、保存条上边线全部可辨；无横向溢出。截图存 `.workbuddy/preview/dividers-*.png`、`dv-900.png`、`dv-768.png`。

---

## 10 副标题提亮（2026-11-08 17:05）

反馈：副标题（面板标题下那行、卡片顶部那句）太灰太小，"放大加粗、改成黑色，更清新"。

原来两类副标题都是 `0.82~0.86em / var(--gray)#7c8590 / 400`，在 14px 基准下只有 **11.5px**，白底浅灰，读起来发虚。

### 10.1 三处改值

| 位置 | 选择器 | 旧 | 新 |
|---|---|---|---|
| 面板副标题（标题区那行） | `.hp-pane-head p` | `.86em / var(--gray)` | `.95em / 500 / #3b434e`（13.3px） |
| 卡片顶部导语（图里那句） | `.section-card > h3 + .description` | `.82em / var(--gray)` | `1.02em / 600 / #212936`（14.3px） |
| 字段下方小说明 | `.section-card > .description` | `.82em / var(--gray)` | `.86em / 500 / #4b545f`（12.0px） |

分三档而不是全部一样黑：卡片导语在单卡模式下就是这张卡的「可见标题」（`h3` 被隐藏），要最重；面板副标题次之；字段说明属于辅助信息，保持最轻，否则每行都在喊，反而更乱。

> 面板副标题的文字来自 `.hp-group-head .hint`（JS 读取后写进 `#hp-pane-sub`），那份 `.hint` 本身在单卡模式下 `display:none`，所以只改 `.hp-pane-head p` 就够，别去动 `.hint`。

### 10.2 验收

- 16 个分区逐个点开：`hp-pane-body` 横向溢出全部 `0`，`p.description` 无裁切（`scrollHeight <= clientHeight`）。
- 实测卡片导语 `14.28px / 600 / rgb(33,41,54)`；body 基准 14px。
- 1440 / 768 截图确认层级：面板标题 19.9px / 700 > 卡片导语 14.3px / 600 > 面板副标题 13.3px / 500 > 字段标签 12px / 400。

### 10.3 顺带发现（未改）

390 极窄屏下有 6 个面板横向溢出（最重「百宝箱装饰」255px），根因是卡内 `display:flex` 两列容器里 `flex:1` 子项缺 `min-width:0`，跟本次字号改动无关（0.04em 的差别撑不出 255px）。要修的话是另开一条「窄屏 flex 收缩」的活，别和这次的调色混在一起。

---

## 11 百宝箱条目可编辑（2026-11-08 18:05）

反馈「百宝箱的现有项目无法进行编辑」。排查结果：**不是坏了，是压根没做** —— 条目表格的操作列只有「删除」，`items.json` 只有 add / delete / rename_cat / delete_cat 四条写路径，没有任何 update。

### 11.1 做法（照抄「公告管理」的既有模式）

| 层 | 改动 |
|---|---|
| PHP 写路径 | 新增 `edit_treasure` 分支：`(int)` 取索引 → 校验 title 非空 → **逐字段赋值**（不是整条替换），保留 `createdAt` 等未提交的键 → 写回 `items.json` |
| 表格 | 操作列加「✏️ 编辑」，`onclick="editTreasure(idx)"`；删除按钮不动 |
| 编辑区 | 卡片底部新增 `<div id="editTreasureForm" style="display:none">`，6 个字段（标题/分类/描述/链接/标签/代码）+「保存修改 / 取消」 |
| 数据传递 | `var _trData = <?php json_encode($treasureItems) ?>`，`editTreasure()` 读它填表，不依赖 DOM 里已有的文本 |
| 分类输入 | 用 `<input list="treasureCatList">` + `<datalist>`，既能选已有分类又能直接敲新分类（比 select+新建 少一层交互） |

### 11.2 三个必须注意的点

1. **`add_treasure` 是常驻隐藏字段**（"添加条目"没有独立按钮，靠底部"保存设置"提交）。若用户先在添加区填了内容、又去编辑某条，点"保存修改"会把添加区一起提交 → 多出一条。解法：`submitEditTreasure()` 里把 `add_treasure` 设 `disabled`（disabled 字段不参与提交），而不是 `remove()`。
2. **`json_encode` 必须带 `JSON_HEX_TAG` 等**：百宝箱条目有 `code` 字段，内容可能含 `</script>`，直接 json_encode 会把 `<script>` 提前闭合。
3. **逐字段赋值而非 `$items[$i] = [...]`**：后者会把将来可能存在的 `createdAt`、`pinned` 之类字段抹掉。

### 11.3 验证（含一个必须记住的坑）

用桩环境模拟 POST 实测通过：`items.json` 第 0 条被正确改写（title/desc/cat/url/tags 分割去空格/code 保留换行），条数仍 21，其余条目未动。

> ⚠⚠ **桩环境的 `dataDir()` 指向真实的 `html/data/`**，不是隔离目录。`Plugin::dataDir()` = `dirname(__TYPECHO_ROOT_DIR__) . '/data'`，而 `__TYPECHO_ROOT_DIR__` 最终仍是 `html/typecho`，所以模拟 POST 会**真的写线上数据文件**。
> 本次测试就写脏了 `html/data/treasure/items.json`，已用备份恢复并核对 MD5（`f3ba7b38…`）。
> → `stub/build-post.php` 已加醒目警告注释；以后测写操作前必须先备份对应 data 文件。测试数据快照留在 `.workbuddy/backup/treasure-items-20261108.json`。

其他：`php -l` 通过；16 分区 `paneBad=0`；编辑按钮 21 个（对应 21 条）；编辑区默认 `display:none`；`div` 源码 127/127 平衡。

---

## 12 工具箱设置（2026-11-08 18:20）

反馈：「再设置中添加工具箱的设置」。

### 12.1 先摸清现状

工具箱**没有**后台。工具靠目录扫描自动出现：
- 前端 `api/get-tools.php` 扫 `html/tools/<slug>/`，元数据读各自的 `info.json`（name/desc/cat/tags/icon/entry/order/hidden）。
- 后台唯一相关的是「站点卡片」里的 `siteToolboxName/Desc/Link`，那只是**首页入口卡**的文案，跟工具内容无关。

所以这次是**新建**能力，不是修 bug。

### 12.2 新增「工具箱」卡片（`c-tools`，数据管理组）

| 块 | 内容 |
|---|---|
| 页面文案 | `toolboxTitle` / `toolboxSub` 写进 config.json，前台 `treasure/index.html` 读 `cfg.toolboxTitle/toolboxSub` 覆盖 `MODE_TEXT.tools` |
| 工具列表 | 只读表格：目录/入口、名称、描述、分类、标签、排序、状态、操作 |
| 编辑 | 每行「✏️ 编辑」→ 卡片底部展开编辑区（名称/分类/描述/标签/排序/入口/隐藏）→「保存修改」 |

### 12.3 为什么不用「表格内联输入」

第一版就是内联 input（7 列直接改），实测 1440 宽下**描述列被压到 200px，"格式化、压缩、校验 JSON，纯本地运行"只显示到"纯本地"**。算过账：7 列要完整放下需要约 1000px，卡片实际可用约 850px，无解。
→ 改成「只读表格 + 编辑区」，和百宝箱条目完全一致。窄屏也不再需要每格塞控件。

### 12.4 四个必须记住的点

1. **扫描规则必须和 `api/get-tools.php` 一模一样**（slug 正则 `^[a-z0-9][a-z0-9_-]{0,31}$`、跳过 `_`/`.` 开头、入口探测优先级），否则后台看到的和前台看到的会不一致。逻辑抄进 `hp_scan_tools()`。
2. **写 info.json 必须先读原内容再逐字段赋值**：`icon`、`createdAt` 这类未知字段要原样保留。实测保留成功。
3. **留空 = 删键，不是写空字符串**：name 留空要删掉 `name`（前台才会回退读 `<title>`），cat 留空要删 `cat`（回退「其他」），tags 清空要删 `tags`。否则空字符串会盖掉前台的兜底逻辑。
4. **`entry` 只在 info.json 原本有值时才回填输入框**（`$t['meta']['entry']`）。若把探测出来的入口填进去，保存时就会「无中生有」写入一个 `entry` 键。

### 12.5 提交路径

`save_tool=1` + `tool_slug=<slug>` + 各字段；slug 用正则校验后拼路径，并 `is_dir()` 确认。
`submitToolEdit()` 里先禁用 `add_treasure`（和百宝箱编辑同一个坑：16 张卡在同一个 form 里，不禁用就会顺手把「添加百宝箱条目」也提交）。

### 12.6 验证（这次用真隔离沙箱，未碰线上文件）

新建 `.workbuddy/preview/sandbox/`{data,tools}，配一个 `PluginStubSandbox.php`（dataDir 指向沙箱）→ `$toolsRoot = dirname(dataDir).'/tools'` 自动落到沙箱，真实 `html/tools/` 一个字节没动（前后 MD5 一致）。

| 用例 | 结果 |
|---|---|
| 改名/改描述/改分类/order=5/hidden=true | 全部正确写入 |
| tags `"json, 测试 , 校验"` | → `["json","测试","校验"]`（去空格、切分） |
| 未知字段 `icon`、`createdAt` | 原样保留 ✓ |
| entry 留空 | 不写入 `entry` 键 ✓ |
| 清空 tags/order/取消隐藏 | 三个键都被删除 ✓ |
| toolboxTitle/Sub | 正确写入 config.json ✓ |

前端链路：临时把 `toolboxTitle` 改成「我的小工具」→ 截图确认前台标题/副标题跟着变 → 立刻恢复并核对 MD5（`2962394a…`）。

其他：17 分区（原 16 + 工具箱）在 1440/900/768 逐一点击 = 每次恰好 1 卡可见、`pane-body` 横向溢出全 0；`div` 134/134 平衡；`php -l` 通过。

### 12.7 窄屏：表格横向滚动而不是挤碎

768 宽下 8 列表格会把每格压成竖排（"JSON 格式化"竖着写）。加 `.tool-scroll` 包一层：
- 容器 `overflow-x:auto`；
- `@media (max-width:1100px)`：表格 `min-width:680px` + 单元格 `white-space:nowrap`。
→ 表格在容器内横向滚动，`pane-body` 本身 `ovf=0`，不撑破页面。

> 390 极窄屏仍有 7 个面板横向溢出（头像、布局、背景、主题、左侧站点、相册、百宝箱装饰），是**既有问题**（卡内 flex 子项缺 `min-width:0`），与本次无关；新增的 `c-tools` 在 390 下 `ovf=0`。

---

## 13 手动添加工具条目（应急，2026-11-08 18:40）

反馈：「在工具箱设置界面，增加手动添加设置项（保留原文案，手动仅做应急）」。

### 13.1 定位：原文案不动，手动区是兜底

卡片顶部那段「工具箱里的工具不是手填的，而是**扫描 `html/tools/` 目录**自动发现的……」**原文保留**，手动区放在工具列表**下方**，标题直接写「手动添加（应急）」。

它解决的问题很具体：目录扫不到的时候。工具页放在了别的站上、`tools/` 目录被误删、或者接口一时不正常，都没法靠扫描出现，这时手动挂一条入口。所以「链接」允许填外部网址。

> 实测过极端情况：把整个 `tools/` 目录拿掉，接口仍然只靠手动条目返回数据（见 13.7 的 sandbox3 用例）。

### 13.2 数据放哪：独立文件，不能塞 config.json

| 方案 | 结论 |
|---|---|
| 塞进 `config.json` | ❌ 会丢。保存设置时 `file_put_contents($configFile, json_encode($config))`，而 `$config` 是由 `$fields` 逐项从请求重建的，**整体覆盖写**，任何不在 `$fields` 里的键都会被抹掉 |
| 新增字段进 `$fields` | ❌ 只能存标量字符串，存不了数组，硬塞要序列化，得不偿失 |
| **独立文件 `data/config/tools-manual.json`** | ✅ 后台写、`api/get-tools.php` 读，与 config 保存流程完全解耦 |

### 13.3 后台 UI（照百宝箱 / 工具编辑的既有模式）

1. 只读表格：名称 / 链接 / 分类 / 标签 / 排序 / 状态 / 操作（每行「✏️ 编辑」「删除」）。
2. 表格下方「＋ 添加手动条目」，点开是虚线框表单：名称\*、分类、链接\*、描述、标签、排序、隐藏。
3. 分类复用 `#toolCatList`（和目录工具共用一份候选）。
4. 排序留空 = 999，和目录工具同一套排序语义。

### 13.4 防误提交：两层保险

16 张卡在同一个 `<form>` 里，这是本插件最容易踩的坑。

- **表单整块默认 `disabled`**：不点「添加 / 编辑」时，`manual_*` 这些字段根本不参与提交，所以点底部「保存设置」绝不会带上半截手动条目。
- **`save_tool_manual` 一直 `disabled`**，只在 `submitManualTool()` 提交那一瞬打开：空表单不会被别的按钮顺手提交。
- 反过来，提交手动条目时禁用 `add_treasure` / `delete_treasure` / `tool_slug` / `save_tool`，否则会顺带把百宝箱添加区的内容交上去、或重写某个目录工具的 `info.json`。

`manual_idx` 保持 enabled（值 -1 或行号），但它单独存在不触发任何分支，无害。

### 13.5 链接校验

只接受 `/`、`./`、`../`、`http://`、`https://` 开头，其余（`javascript:`、`data:` 之类）直接丢弃 → 该条不保存。名称或链接为空同样不保存，并给出提示。

### 13.6 `api/get-tools.php` 的改动

| 位置 | 原来 | 现在 |
|---|---|---|
| 目录不存在 | `echo json_encode([]); exit;` | 继续往下走，输出手动条目 |
| 合并 | 只有目录项 | 目录项 + 手动条目 |
| 去重 | — | `norm_url()` 归一化后比较，`/tools/x/` 与 `/tools/x/index.html` 视为同一条；**目录优先** |
| 输出字段 | — | 手动项额外带 `manual:true`（前端不依赖，排错用） |

hidden 过滤、`order` 升序、`?all=1` 的语义都没变。

### 13.7 验证（沙箱隔离，真实数据前后 MD5 一致）

`.workbuddy/preview/sandbox2/`（data + tools）配 `PluginStubSandbox.php`，跑模拟 POST：

| 用例 | 期望 | 结果 |
|---|---|---|
| 新增（标题带空格、tags `" a, b ,c "`、order 5、hidden） | 去空格、切成 `[a,b,c]`、order=5、hidden=true | ✓ |
| 编辑第 0 条（清空 order、取消隐藏） | 覆盖该条，order 变 999 | ✓ |
| `javascript:alert(1)` | 丢弃，条数不变 | ✓ |
| 名称为空 | 不保存 | ✓ |
| 删除第 1 条 | 少一条，其余不动 | ✓ |

接口侧：2 条手动（1 条与目录重复、1 条外链）→ 输出 3 条，重复项按目录去重 ✓。
`sandbox3/`（只有 `data/`，没有 `tools/`）→ 仍输出 `manual-0` 那一条 ✓。

布局：1440 / 900 / 768 / 390 四档 `pane-body` 横向溢出全部 0；390 下 `docW=375 < winW=390` 零横溢。

> ⚠ 顺手修的排版：`.section-card > .description` 有 `grid-column:2`（本意是让字段说明对齐输入框），所以新增的**全宽**说明段落必须显式写 `grid-column:1/-1`，否则会缩进 136px。上一轮遗留的「隐藏只是不在前台列出……」也在第 2 列，一并修了。

> ⚠ 自动化踩坑：`deleteManualTool()` 里的 `confirm()` 在无头浏览器里会**挂住不返回**，导致截图/`--dump-dom` 全部超时。验证删除只能走 POST 模拟，别在脚本里点删除按钮。

---

## 14 上传 ZIP 工具包（2026-11-08 19:00）

反馈：「手动上传压缩的插件包（类似于 pdfTools.zip）上传到后台(有进度条)，后台自动解压按照规定放置于目录下」。

### 14.1 为什么不能直接用 form 提交

后台设置页只有一个 `<form>`，所有卡片都在里面。要进度条就必须用 `XMLHttpRequest`（`upload.onprogress`），但它有个硬约束：

> **不能换 URL**。`$security->protect()` 的 token 是按 `$request->getRequestUrl()` 生成的，XHR 只要改 query（比如加 `?hp_upload=1`）就会校验失败。

所以：XHR POST 到 `location.href` 本身（与原表单同一个 URL），另外带一个隐藏字段 `hp_upload_tool=1` 让 PHP 认领。分支放在 `$security->protect()` 之后、其它处理之前，输出 JSON 后 `exit`，不会走「把整页字段存一遍」。

### 14.2 目录名规则：放宽到大写

原规则 `^[a-z0-9][a-z0-9_-]{0,31}$` 会把 `pdfTools` 直接跳过——解压出来也看不见。改成 `^[A-Za-z0-9][A-Za-z0-9_-]{0,31}$`，**三处必须同步**：

1. `hp_scan_tools()`（后台列表）
2. `get-tools.php`（前台接口）
3. `save_tool` 分支的 `$toolSlug` 校验

少改一处就会出现「后台看得到、前台没有」。

`hp_norm_tool_dir()` 负责洗目录名：`basename()` 去路径成分 → 非 `[A-Za-z0-9_-]` 变 `-` → 去首尾 `-_` → 截断 32 → 首字符不是字母数字就补 `tool-` 前缀。中文名会被洗空，此时报错让人手填。

### 14.3 解压：两套实现 + 安全闸门

| 依赖 | 说明 |
|---|---|
| `ZipArchive`（php-zip） | 首选。`getFromName()` 读单个条目 |
| `PharData`（PHP 自带） | 兜底。很多空间默认不开 php-zip，只判 ZipArchive 会让功能直接不可用 |

统一封成 `hp_zip_handle()` / `hp_zip_entries()` / `hp_zip_read()` 三个函数，上层逻辑不关心底层是哪个。句柄按路径 md5 静态缓存，否则 3000 个文件逐个重开会很慢。

> ⚠ **PharData 只认 `.zip` 后缀**，而 PHP 上传的临时文件叫 `phpXXXX.tmp`。所以先建临时目录，把上传文件 `copy()` 成 `$tmpRoot/__pkg.zip`；解压结果写 `$tmpRoot/files/`，最后整目录搬走，避免 `__pkg.zip` 被一起搬进工具目录。

闸门（任一触发即整体拒绝，不写半个文件）：

| 检查 | 阈值 |
|---|---|
| 文件头 `PK\x03\x04` / `PK\x05\x06` | 不是 zip 直接拒（不信扩展名） |
| 绝对路径 / `..` / 反斜杠 / 控制字符 | 拒绝 |
| 危险扩展名 | php/php3~php7/phtml/pht/phar/cgi/pl/py/sh/bash/shtml/jsp/asp/aspx/exe/dll/so/bat/cmd/ps1 + `.htaccess`/`.user.ini`/`web.config` |
| 文件数 | 3000 |
| 解压后总体积 | 200MB |
| 顶层结构 | 根目录有文件就原样铺开；否则必须「只有一个顶层文件夹」，多个就报错让人重打包 |
| 同名目录 | 未勾「覆盖」直接拒；勾了先把旧目录复制到 `data/tool-backup/<slug>-<时间>/` |

`__MACOSX/`、`.DS_Store` 静默跳过（macOS 打包必带）。解压用 `file_put_contents` 逐条写，不用 `extractTo`，路径完全自己控制。

### 14.4 中文文件名：Windows 压缩包是 GBK

Windows 资源管理器压的 zip，中文文件名是 GBK 字节，`ZipArchive` 原样返回，落盘就是乱码。`hp_fix_name()` 用 `preg_match('//u', $s)` 判合法性，不合法就依次试 GBK / GB18030 / BIG5 转 UTF-8。

因此 `$map` 要存两份名字：`key`（zip 内原始名，读内容用）和 `rel`（落盘用）。实测 `使用说明.html` 正确落盘。

### 14.5 前端

- 拖拽区 + 点击选文件（`accept=".zip"`），选中后显示文件名和大小，并自动把 zip 文件名填进「目录名」。
- `xhr.upload.onprogress` 更新进度条百分比；`xhr.upload.onload` 后状态切「上传完成，正在服务器上解压…」（解压期间服务器没有进度可报）。
- 响应不是 JSON 时专门提示「多半是超过 post_max_size 被 PHP 截断」，因为这种情况 `$_POST` 是空的，`protect()` 会先失败，拿不到正常错误。
- 成功提示带「刷新列表」按钮，不自动刷新（否则提示一闪而过）。

> ⚠ 上传区的 input **一律不带 `name`**：16 张卡在同一个 form 里，带了 name 就会在点「保存设置」时被一起提交。

### 14.6 验证

隔离沙箱 `.workbuddy/preview/sandbox4/`（`data` + `tools`）+ `PluginStubSandbox2.php`（dataDir 指向沙箱），真实 `html/tools/` 与 `html/data/` 前后 MD5 未变。

| 用例 | Phar 路径 | ZipArchive 路径 |
|---|---|---|
| `pdfTools/index.html` 正常包（含 `__MACOSX`） | ✓ 4 文件 | ✓ 4 文件 |
| 根级平铺 `index.html`+`assets/` | ✓ 2 文件 | ✓ 2 文件 |
| 中文文件名 `使用说明.html` | ✓ 正确落盘 | ✓ 正确落盘 |
| 重复上传未勾覆盖 | ✓ 报存在 | ✓ 报存在 |
| 勾覆盖 | ✓ 备份+替换 | ✓ 备份+替换 |
| 含 `shell.php` | ✓ 拒绝 | ✓ 拒绝 |
| 顶层多目录 `a/`+`b/` | ✓ 拒绝 | ✓ 拒绝 |
| 路径穿越 `a/../../evil.html` | ✓ 拒绝（条目被 Phar 归一化后为空） | ✓ 明确报非法路径 |
| 非 zip 文件 | ✓ 拒绝 | ✓ 拒绝 |
| 目录名 `../../etc/x` | ✓ 洗成 `x` | ✓ 洗成 `x` |
| 全中文目录名 | ✓ 提示手填 | ✓ 提示手填 |

另跑了一次**真实 HTTP multipart 上传**（`php -S 127.0.0.1:8099` + `curl -F`），返回与落盘都正常。上传后 `get-tools.php` 能扫到 `httpTool`（大写目录），标题取自 `info.json`、`order` 生效。

布局：1440 / 900 / 768 三档 17 个分区 `pane-body` 横向溢出全 0，`hp-up` 内元素无一越界；390 下工具箱也 `ovf=0`（其余 7 个面板的横向溢出是既有问题，与本次无关）。`php -l` 通过，`div` 169/169、`script` 10/10、卡片 17 张。

### 14.7 部署要传的文件

```
html/typecho/usr/plugins/HomepageAdmin/config.php
html/api/get-tools.php
```

`data/tool-backup/` 会在第一次覆盖上传时自动创建。服务器只要是 PHP 7.2+ 且装了 php-zip **或** phar 任意一个即可。

---

## 15 菜单归属根除：面板统一挂在「主页管理」下（2026-11-09 18:40）

### 15.1 问题

「设置」下拉里多出 主页配置 / 站点链接 / 社交链接 / 语录管理 四项，与顶栏「主页管理」完全重复。

原因是 `panelTable` 里同一批面板存了两份：`child["4"]`（挂在「设置」）和 `child["10"]`（挂在「主页管理」）。
Typecho 的规则写在 `var/Widget/Menu.php`：

```php
foreach ($extendingParentMenu as $key => $val) {
    $parentNodes[10 + $key] = $val;   // 父菜单序号 + 10 = 子面板的索引
}
```

所以第一个父菜单（`主页管理`）的子面板索引必须是 **10**，`4` 是历史遗留。

### 15.2 数据层清理

删掉整个 `child["4"]` 组。脚本 `.workbuddy/preview/stub/clean_panel.py` 内含两条硬断言，不满足就不动手：

1. `child["4"]` 的 URL 集合必须与 `child["10"]` **完全相同**
2. 这四项必须**全部**属于 HomepageAdmin

备份：`.workbuddy/backup/后台面板清理-20261109/`（`typecho.db.bak` 原库、`typecho.db.after-clean.bak` 清理后、前后两份 `panelTable-*.json`）。

### 15.3 代码层根除：activate/deactivate 改幂等

光删数据不够 —— 老代码 `activate()` 写死 `addPanel(4, …)`，用户下次禁用再启用，重复项会原样长回来。改成：

```php
private const MENU_NAME = '主页管理';
private const PANEL_FILES = ['HomepageAdmin/config.php', …4 个…];

activate():
    1. 遍历 PANEL_FILES，把自己从「所有」菜单组里摘掉     ← 清历史遗留
    2. index = menuIndex()                              ← parent 里有就复用，没有才 addMenu
    3. addPanel(index, …) × 4

deactivate():
    1. 同样从所有菜单组里摘掉
    2. 若「主页管理」已经没有任何子面板，连父菜单一起 removeMenu
```

关键点：

- `addMenu()` **每次调用都会追加一条新父菜单**，所以必须先 `array_search` 找现有的，找不到才建
- `removePanel($index, $file)` 只认索引，所以要先用 `panelIndexes()` 扫出所有含本插件面板的索引
- `Helper::setOption()` 会同时写库和刷新内存里的 Options，所以连续多次 Helper 调用能看到彼此的结果

### 15.4 验证

用 CLI 直接调 `Plugin::activate()/deactivate()`，每步后打印 `panelTable`：

| 阶段 | parent | child |
|---|---|---|
| 初始 | `["主页管理"]` | `10` = 4 项 |
| activate() ×1 | 不变 | 不变 |
| activate() ×2 | 不变 | 不变（幂等） |
| deactivate() | `[]` | `10` = 空、`file` = 0 |
| 再 activate() | `["主页管理"]` | `10` = 4 项 |

页面侧复核：设置页 `<menu>` 只剩 基本/评论/阅读/永久链接；顶栏「主页管理」4 项齐全；四个 panel 页全部 200；
插件页 `HomepageAdmin 0.0.2 龙腾 禁用`，无 PHP 警告。

回滚：`typecho.db.after-clean.bak` 盖回 `usr/typecho.db`；`Plugin.php` 回到 v0.0.1 的四处 `addPanel(4, …)`。
