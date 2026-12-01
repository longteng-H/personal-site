# 个人网站

基于 Typecho 的个人主页 + 博客系统。前端零框架、零构建，纯 HTML / CSS / JS + JSON + PHP。

4 套皮肤 × 4 种布局 × 动态壁纸，全部在后台点选切换，任意组合互不冲突。

> 仓库里的 `html/data/` 是我自己的站点内容（头像、相册、语录、友链、配置）。
> 想拿去当模板用，直接把 `data/` 里的内容清掉换成你自己的即可，代码不需要动。

---

## 特性

| 层 | 内容 |
|---|---|
| **界面** | 4 套皮肤（经典 / 纸感 / 夜幕 / 粗野）× 4 种布局（原版 / 侧轨 / 杂志 / 海报）× 明暗双主题 |
| **壁纸** | WebGL 动态背景：黑洞 / 焦散 / 水墨；也支持上传自己的视频或 HTML 页面，明暗各配一张 |
| **内容** | 博客（Typecho）、相册、开源项目、百宝箱、工具箱、公告、语录、技能标签 |
| **后台** | 19 个设置卡片，左栏分类 + 右栏详情，改完保存即生效，不碰代码 |
| **部署** | Windows 一键推送上线 / Linux 一条命令装完 / 手动配 nginx 三种方式 |
| **可选** | 后台美化插件 AdminSkin、贡献图贪吃蛇、自定义 `<head>` 与 CSS |

技术约束：无框架、无打包、无 npm。所有文件改完直接刷新就生效。

---

## 快速开始

### 环境要求

- **PHP 7.4+**（推荐 8.1+）
- 必需扩展：`sqlite3`、`curl`、`mbstring`、`zip`、`xml`、`gd`
- 数据库：SQLite（无需另装 MySQL）

> ⚠️ 是 `sqlite3`，**不是** `pdo_sqlite`。装错了首页直接白屏。

验证：

```bash
php -v
php -m | grep -i sqlite
```

### 本地运行

```bash
# Windows PowerShell
.\start-dev.ps1

# Windows CMD
start-dev.bat

# Linux / macOS
bash start-dev.sh
```

脚本用 PHP 内置服务器，监听 `localhost:8080`，然后打开：

| 页面 | 地址 |
|---|---|
| 主页 | http://localhost:8080 |
| 后台 | http://localhost:8080/typecho/admin/ |

默认账号 `admin` / `admin123` —— **上线前必须改**。

### 不用装，clone 下来就能进后台

数据库（`html/typecho/usr/typecho.db`）不进版本库——里面有账号密码哈希。仓库另外带了一份**默认库模板**：

```
html/typecho/usr/typecho-default.db
```

里面只有「骨架」：7 张表的完整结构、已启用的 HomepageAdmin / AdminSkin、「主页管理」下的四个菜单项、一个默认分类，以及管理员账号 `admin` / `admin123`。**没有任何文章、评论、分类标签和个人设置**，站点标题也只是 `My Blog` 这种中性值。

`html/typecho/config.inc.php` 会在首次访问时自动把它复制成 `typecho.db`，所以第一次打开就有完整后台，不用跑安装向导。

> 想走安装向导、自己设账号密码：先删掉 `html/typecho/usr/typecho-default.db`，再访问 `typecho/install.php`。

### 首次进入后台

模板里插件已经是启用状态，左侧直接就有「主页管理」，顶部分组是 19 个设置卡片。

只有你删了模板、重走安装向导时，才需要手动去 **控制台 → 插件 → HomepageAdmin → 启用**。插件是幂等的，重复启用不会产生重复菜单。

---

## 界面系统

三套系统互相正交，任意组合都能用：**皮肤决定「长什么样」，布局决定「怎么排」，壁纸决定「背景是什么」**。

### 皮肤（4 套）

| 标识 | 名称 | 特点 |
|---|---|---|
| `classic` | 经典 | 改动前的原版外观：暖橙强调色、中等圆角、无额外装饰，保守稳妥 |
| `paper` | 纸感 | 暖米纸底 + 衬线展示字 + 发丝描边，留白多、几乎不用阴影，像排版讲究的杂志 |
| `nocturne` | 夜幕 | 冷调深色 + 大圆角 + 强毛玻璃，青玉色点缀，背景有极淡环境光晕 |
| `brutalist` | 粗野 | 纯黑白高对比 + 2px 硬描边 + 零圆角 + 等宽字，悬停时整块位移并压出实色阴影 |

后台「界面风格」卡片切换，`accentFollowSkin` 控制强调色是否跟随皮肤。

### 布局（4 种）

| 标识 | 名称 | 结构 |
|---|---|---|
| `default` | 原版 | 左侧 sticky 信息栏 + 右侧通栏内容，零额外规则 |
| `rail` | 侧轨 | 左栏整屏固定、自带滚动条，项目卡变整行横条，导航始终可见 |
| `gazette` | 杂志 | 左栏抽平成吸顶横导航，正文左右双栏（公告在左、技能在右），项目卡放大成两列 |
| `poster` | 海报 | 头像升为主视觉，内容居中收窄成单栏，标签与站点导航下沉成一排胶囊 |

后台「界面布局」卡片切换。四种布局只改结构属性，不改圆角/阴影/边框/颜色，所以换布局不会破坏皮肤。

### 动态壁纸

引擎在 `html/static/js/wallpaper/`，默认走内置 WebGL 场景：

| 场景 | 默认用于 |
|---|---|
| `blackhole` | 暗色（黑洞吸积盘） |
| `caustics` | 亮色（水面焦散） |
| `ink` | 可手动指定（水墨扩散） |

也可以换成自己的素材：后台「动态壁纸」卡里上传文件到 `html/wallpapers/`，然后选择「使用我上传的文件」。

- 支持 **视频**（mp4 / webm）和 **HTML 页面**（sandbox iframe）
- 明色、暗色可以各配一张，也可以只配一张通用
- 文件缺失或解码失败会自动回落到内置场景，不会留一块白背景
- 遮罩浓度、模糊程度、是否只压暗色，都在同一个卡片里调

详见 [WALLPAPER_GUIDE.md](./WALLPAPER_GUIDE.md)。

---

## 内容系统

### 站点卡片

主页中间那排大卡片，目前是 **博客 / 相册 / 开源 / 百宝箱** 四张。
名称、描述、链接都能在后台「站点卡片」里改；链接留空就用代码里的默认路径。

> 卡宽写死在 CSS 里是 25%，一排正好四张。要加第五张得先改布局规则。

### 相册

`html/gallery/` 是前端，数据在 `html/data/gallery/`，后台「相册管理」上传图片、建相册、排序。

### 百宝箱

`html/treasure/` —— 收藏的链接与资源，按分类组织，数据在 `html/data/treasure/`。
顶部有「收藏 / 工具箱」两个切换页签。

页面两侧可以挂装饰图：后台「百宝箱装饰」里左右各 3 个槽位，图片存 `html/data/treasure/deco/<槽位>/`。
宽度 >1300px 才显示，窄屏自动隐藏，不影响正文排版。

### 工具箱

`html/treasure/?tab=tools`

**丢一个文件夹进 `html/tools/<slug>/` 就会自动出现在列表里**，不需要改任何代码。
`get-tools.php` 会扫目录、找入口文件（优先 `index.html`）、读 `info.json` 拿标题描述。

> **仓库里不含具体工具**：`html/tools/` 只保留一个空目录占位（`.gitkeep`），
> 下面三个工具属自用，没有入库。clone 下来工具箱是空的，放自己的进去就行。
> 部署不受影响——`deploy.ps1` 直接打包 `html/` 整个目录上传，不经过 git。

内置三个（本机才有）：

| 工具 | 说明 |
|---|---|
| JSON 格式化 | 格式化、压缩、校验 JSON，纯本地运行 |
| 时间戳转换 | 秒 / 毫秒与日期互转 |
| Q 弹动图生成器 | 图片转果冻 / 摇摆 / 旋转动图，导出 GIF |

`info.json` 字段：`name`、`desc`、`cat`、`tags`、`icon`、`entry`、`order`、`hidden`。
工具页是独立跳转页，只引 `theme.js` + `root.css` + `skins.css`，不加载主页样式，所以不会拖慢首页。

详见 [EXTOOLS_DESIGN.md](./EXTOOLS_DESIGN.md)。

### 语录 / 公告 / 技能

| 类型 | 存放位置 | 说明 |
|---|---|---|
| 语录 | `html/data/notes/*.json` | JSON 数组，随机展示带打字机效果，洗牌袋保证不重复 |
| 公告 | `html/data/announcements/` | 支持 Markdown（自带极简渲染，不依赖 CDN） |
| 技能 | `html/data/skills/skills.json` | 标签图标，可排序 |

---

## 管理后台

`http://你的域名/typecho/admin/` → 左侧「主页管理」，19 个卡片：

| 分组 | 卡片 |
|---|---|
| **内容** | 基本信息 · 个人介绍 · 头像与显示控制 · 站点卡片 · 公告管理 · 技能管理 |
| **外观** | 界面布局 · 界面风格 · 背景设置 · 动态壁纸 · 主题与样式 |
| **内容扩展** | 左侧站点 · 相册管理 · 工具箱 · 百宝箱 · 百宝箱装饰 |
| **其它** | 语录与 API 设置 · 高级设置 |

设置页是「左栏分类 + 右详情」的单页结构，切换卡片不刷新、不丢未保存的输入。

「主题与样式」里能调七组明暗配色、卡片圆角/阴影、内容区宽度、基础字号、字体、强调色。
颜色项支持「取色器 + 文本框」双输入，清空文本框即恢复该项默认。

详见 [ADMIN_UI_DESIGN.md](./ADMIN_UI_DESIGN.md)。

### 后台美化（可选）

`AdminSkin` 插件让 Typecho 后台本身也跟随前台皮肤配色。不启用就是原生后台，随时可关。

详见 [ADMIN_SKIN_PLAN.md](./ADMIN_SKIN_PLAN.md)。

---

## 部署

三种方式，详细步骤见 [DEPLOY_GUIDE.md](./DEPLOY_GUIDE.md)。

### 方式一：Windows 一键推送（推荐）

```powershell
.\deploy.ps1 deploy           # 双击 deploy.bat 等效
.\deploy.ps1 deploy -DryRun   # 只打包，看会传什么
```

流程：打包 → 上传 → 远程装 nginx + php-fpm + 扩展 → 配 nginx → 设权限 → 五项自检。
首次运行问一遍服务器地址 / 用户 / 路径 / 域名，存进 `deploy.conf`，之后不用再填。

**首次 vs 更新**：脚本先探服务器上有没有 `data/config/config.json`。
没有 → 连 `data/` 和数据库一起传；已有 → 只更新代码，不动线上内容和媒体库。强制推数据加 `-WithData`。

### 方式二：服务器上直接跑

```bash
sudo bash deploy.sh
sudo bash deploy.sh --domain=blog.example.com
sudo bash deploy.sh --domain=blog.example.com --https --email=you@example.com
```

只支持 Debian / Ubuntu 系（脚本用 apt）。CentOS / Alpine 请走方式三。

### 方式三：只配 nginx

```bash
bash setup-nginx.sh
```

只做：检测 PHP-FPM → 生成配置 → 设上传限制（PHP 150MB / nginx 放行 160MB）→ 重载 nginx → 设目录权限。依赖要自己装。

### 需要写权限的目录

```bash
sudo chown -R www-data:www-data html/data html/tools html/wallpapers html/typecho/usr
```

| 路径 | 为什么 |
|---|---|
| `html/data/` | 配置、头像、相册、壁纸配置、各种缓存 |
| `html/tools/` | 后台导入工具时建文件夹 |
| `html/wallpapers/` | 后台上传的视频 / HTML 壁纸 |
| `html/typecho/usr/` | SQLite 数据库 + 媒体库 |

⚠️ **`html/data/` 不能设成 `deny all`** —— 头图、相册、图标都是前端直读的。

### 上线后必改两处

1. **站点地址**：后台 → 设置 → 基本设置，改成 `https://你的域名/typecho/`。
   不改的话登录后会往 `localhost` 跳。改完当前登录失效，重登一次。
2. **默认密码**：`admin123` 上线等于没锁门，顺手改掉。

### 别删这几条 nginx 规则

```nginx
location ^~ /typecho/usr/ {
    location ~* \.(db|db-wal|db-shm|db-journal)$ { deny all; }
    location ~ \.php$ { deny all; }
}
```

没有它，`/typecho/usr/typecho.db` 会被当静态文件**直接下载** —— 管理员密码哈希、全部文章、站点配置一次泄露。
PHP 内置服务器没有这个概念，**本地永远测不出来**。

必须用 `^~` 前缀：nginx 的正则 location 按书写顺序首个命中即生效，前面的 `location ~ \.php$` 会把请求先接走。

规则在 `nginx-blog.conf.example` 和 `setup-nginx.sh` **两处**，改一处必须同步另一处。

### 改了 CSS / JS 之后

nginx 对 `/static/` 是 30 天 `immutable` 缓存，URL 不变浏览器就永远用旧的。

```bash
python _tools/fingerprint_assets.py           # 给引用加 ?v=<内容哈希>
python _tools/fingerprint_assets.py --check   # 只检查
```

内容没变 → URL 不变 → 缓存继续命中；内容变了 → URL 变 → 立刻重新取。
`deploy.ps1` 打包前会自动跑，手动传文件时要自己跑一次。

---

## 目录结构

```
personal-site/
├── deploy.ps1 / deploy.bat        # Windows 一键部署
├── deploy.sh                      # Linux 一键部署
├── deploy.conf.example            # 服务器配置模板（复制成 deploy.conf）
├── start-dev.ps1 / .bat / .sh     # 本地开发服务器
├── setup-nginx.sh                 # 只配 nginx
├── nginx-blog.conf.example        # nginx 模板（含安全规则）
├── _tools/
│   ├── fingerprint_assets.py      # 静态资源内容指纹
│   └── patch_toy_theme.py         # 工具页主题适配补丁
│
├── THEME_GUIDE.md                 # 皮肤 / 布局系统
├── WALLPAPER_GUIDE.md             # 动态壁纸引擎
├── DEPLOY_GUIDE.md                # 部署指南（云 / 本地 / 安卓）
├── ADMIN_UI_DESIGN.md             # 后台设置页设计
├── ADMIN_SKIN_PLAN.md             # 后台美化插件
├── EXTOOLS_DESIGN.md              # 工具箱扩展机制
├── NOCTURNE_THEME.md              # 夜幕皮肤设计稿
├── LICENSE                        # GPL-2.0
│
├── docs/skills/                   # 二次开发文档（5 篇）
│
└── html/                          # 网站根目录（部署只传这个）
    ├── index.html                 # 主页
    ├── blog/                      # 博客前端（Typecho PHP 模板）
    ├── gallery/                   # 相册
    ├── opensource/                # 开源项目
    ├── treasure/                  # 百宝箱 + 工具箱
    ├── tools/<slug>/              # 每个工具一个文件夹，丢进来即出现（仓库内只有空占位）
    ├── wallpapers/                # 自定义动态壁纸（视频 / HTML）
    ├── api/                       # 15 个 JSON 接口
    ├── static/
    │   ├── css/root.css           # 设计变量
    │   ├── css/skins.css          # 4 套皮肤
    │   ├── css/layouts.css        # 4 种布局
    │   ├── css/style.css          # 基础样式
    │   ├── js/theme.js            # 主题加载器（全站）
    │   ├── js/script.js           # 主页逻辑
    │   └── js/wallpaper/          # 壁纸引擎 + 3 个场景
    ├── typecho/                   # Typecho 1.3.0 本体
    │   └── usr/
    │       ├── typecho-default.db # 空白库模板（首次访问自动启用，可删）
    │       └── plugins/
    │           ├── HomepageAdmin/ # 主页管理（后台核心）
    │           └── AdminSkin/     # 后台美化
    └── data/                      # 全部内容数据（JSON）
        ├── config/                # 站点配置 + 壁纸配置
        ├── notes/ announcements/  # 语录 / 公告
        ├── sites/ links/          # 左侧站点 / 社交链接
        ├── gallery/ treasure/     # 相册 / 百宝箱（treasure/deco 放两侧装饰图）
        ├── skills/ now/ avatar/   # 技能 / 近况 / 头像
        └── github/ bilibili/      # 外部接口缓存
```

### 接口一览

`html/api/` 下 15 个只读 JSON 接口，都返回 `application/json` 且允许跨域：

`get-config` `get-posts` `get-now` `get-gallery` `get-treasure` `get-tools` `get-sites` `get-links` `get-notes` `get-skills` `get-announcements` `get-avatar` `get-repos` `get-github` `get-bilibili`

接口失败一律降级返回旧缓存，不会让页面卡在加载中。

---

## 二次开发

`docs/skills/` 下有 5 篇：

| 文档 | 内容 |
|---|---|
| 1-overview.md | 架构总览 |
| 2-data-structure.md | 数据文件格式 |
| 3-api-reference.md | 接口文档 |
| 4-theme-customization.md | 主题自定义 |
| 5-plugin-development.md | 插件开发 |

改代码前先看 [THEME_GUIDE.md](./THEME_GUIDE.md) 的「三硬约束」——皮肤和布局系统的改动不能破坏其余 15 种组合。

---

## 更新记录

### v1.1.2 · 2026-12-01

这一版全是「后台改了没反应」的问题，顺手把几个原本只能手改文件的设置项补上了界面。核心线索是一条：`config.json` 里存了一批**空字符串**，而读取逻辑是 `array_merge($defaults, $json)`——空串会盖掉默认值，于是后台打开时一半输入框是空白的，看着就像「这里根本没有设置项」。

**修复（改了不生效的）**

| 症状 | 原因 | 处理 |
|---|---|---|
| 后台改 Bilibili UID，首页数字不变 | `stats.json` 缓存只校验 `updated_at`，不看这份数据属于哪个 UP 主。改 UID 后一小时内仍返回旧缓存 | 缓存里记 `mid`，与配置不一致就丢弃重拉 |
| 上传背景图后，随便点一次保存就没了 | `bgImage` 不在表单控件里（只由上传/清除按钮决定），`$request->get('bgImage','')` 每次都拿到空串 | 保存时继承旧值 |
| 删掉头像框文件后首页照样显示 | `index.html` 把 `src="./data/avatar/frame.png"` 写死在两个 `<img>` 上，且没有开关 | HTML 去掉硬编码，改由 `get-avatar.php` 决定；新增「显示头像框」开关和「删除这个头像框」 |
| 后台一半输入框是空白的，过一阵还会复发 | 保存时没填的项全被写成 `""`，而读取是 `array_merge($defaults, $json)`，空串反过来盖掉默认值 | 两头一起堵：保存时**空值不落盘**，读取时**先滤掉空串再合并**。`config.json` 从 91 键 / 40 个空串降到 51 键 / 0 空串，后台与前端拿到的都是默认值 |
| 点「清除」会多弹一个空白标签页 | 清除写成了 `<a href="javascript:void(0)">`。Typecho 后台 `common-js.php` 会给所有非 `#` 开头的链接**强行加 `target="_blank"`**，于是 onclick 执行完、链接又新开一页 | 改用 `<button type="button">`（动作类入口一律不用 `<a>`） |
| 社交链接 / 站点链接的图标是破图 | 图标路径用 `$options->rootUrl`（指向 `/typecho`）拼，实际文件在上一级 `/data`；且 SVG 不带 `xmlns`，`<img src>` 加载解析失败 | 改相对路径；后台预览改为内联 SVG |

**新增**

- 社交链接面板支持**上传图标**（SVG / PNG / JPG / WEBP / GIF，≤512KB），可预览、可移除；位图图标按 22×22 与 SVG 对齐。
- 站点链接面板同样支持图标上传与移除。
- 「最近在做」状态条（首页 `在做 / 在写 / 在整理`）原先只能手改 `data/now/now.json`，现在后台「首页内容 → 最近在做」可编辑，文本为空的行自动跳过。
- 基本信息卡新增 **favicon 上传**（.ico / .png / .svg）。
- **百宝箱装饰**补齐可用：页面左右两侧各 3 个槽位，宽度 >1300px 才显示，固定不随滚动，鼠标穿透不挡点击。每格可独立上传，也可直接填图片路径或 URL，清空即删除。
  （建议用宽度 ≥400px 的图；小图会被拉到侧栏宽度，糊得很明显。）

**说明**

- 后台保存是「整表单重建」：`$fields` 里任何一项如果页面上没有对应控件，保存时就会被写成空。以后加字段要么同时加控件，要么像 `bgImage` 那样在保存逻辑里继承旧值。
- 空值不落盘之后，`config.json` 只留真正改过的项。想把某一项恢复成默认值，把输入框清空再保存即可。

### v1.1.1 · 2026-11-30

这一版主要在修「后台进不去」的几个坑，另外把「数据库得自己装」这件事彻底去掉了。

**修复**

| 症状 | 原因 | 处理 |
|---|---|---|
| 直接打开 `typecho/admin/options-plugin.php` 报 500 | Typecho 1.3.0 把 `Menu::$title` 改成 typed property 却没给默认值。该页不在任何菜单项里，`$this->title` 永远不被赋值，PHP 8 一读就抛致命错误 | 给 `$title` / `$addLink` 补默认值 |
| 「设置 → 永久链接」整页 500 | 数据库里的路由表缺 `page` 和 `feedback` 两项，`decodeRule()` 收到 `null` | 用官方 `install_get_default_routers()` 补齐，现存 26 项 |
| 新机器部署后后台报 `Database Query Error`、`no such table: typecho_options` | 数据库不进版本库（含密码哈希），clone 下来没有库；安装向导中断还会留下一个 0 字节空库 | 加默认库模板 + 自动初始化，见下一节 |

**新增**

- **默认数据库模板** `html/typecho/usr/typecho-default.db`（98KB）：只有骨架——7 张表结构、管理员 `admin` / `admin123`、已启用的 HomepageAdmin 与 AdminSkin、「主页管理」四个子菜单、一个默认分类。没有任何文章、评论、分类标签和个人设置。
- `html/typecho/config.inc.php` 首次访问自动初始化：`typecho.db` 缺失或小于 10KB 时用模板顶上去，clone 下来直接能登后台，不用跑安装向导。
- 密码哈希、`secret`、`authCode` 都是模板里独立生成的，不会和任何人的站撞车。

**纠正**

- 项目实际是 Typecho **1.3.0**（`Common::VERSION`），之前文档里写的 1.2 是错的。

### v1.1.0 · 2026-11-30

首个开源版本：4 套皮肤 × 4 种布局、动态壁纸、主页管理后台、一键部署脚本。

---

## 常见问题

**后台打不开 / 报 `Database Query Error`** — 库文件是空的。删掉 `html/typecho/usr/typecho.db`，刷新页面会自动从模板重建（`admin` / `admin123`）。
如果只是某一个页面 500，多半是 v1.1.1 之前的 `Menu` 缺陷，升级即可。

**首页白屏** — 九成是 `sqlite3` 扩展没装，或 `html/data/` 没有写权限。

**登录后跳到 localhost** — 站点地址没改，见「上线后必改两处」。

**贡献图 / 开源列表是空的** — GitHub Token 没配或接口失败。
生成 classic token（勾 `public_repo`）写进 `html/data/github/token.txt`。
不配不影响网站主体。国内服务器访问 GitHub 可能很慢，可在后台把缓存时间调长。

**B 站数据不更新** — 接口有风控，失败时会用旧缓存。后台可以调 UID 和缓存时间。

**改了样式没生效** — 见「改了 CSS / JS 之后」，需要跑一次指纹脚本或 `Ctrl+F5`。

**贪吃蛇很慢** — 壁纸在跑时首页帧率不到一半，蛇速是按帧计算的，帧率低就慢。
后台「头像与显示控制」里有「贪吃蛇速度」可调（0.6 ~ 6，默认 2.4）。

---

## 致谢与许可

前端基于 [ZYYO666/homepage](https://github.com/ZYYO666/homepage) 二次开发，博客使用 [Typecho](https://typecho.org/) 1.3.0。

本项目及其修改同样以 **GPL-2.0** 发布，详见 [LICENSE](./LICENSE)。
