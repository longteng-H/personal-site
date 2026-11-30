# 个人网站

基于 Typecho + ZYYO666/homepage 的个人主页与博客系统。

## 本地运行

### 环境要求

- PHP 7.4+（需启用 SQLite 扩展）
- 操作系统：Windows / Linux / macOS

验证方法：

```
php -v
```

若未安装，请前往 https://php.net/downloads 下载，安装时勾选 SQLite 支持。

### 启动步骤

1. 进入项目目录

2. 执行对应系统的启动脚本：

   | 系统 | 命令 |
   |------|------|
   | Windows PowerShell | `.\start-dev.ps1` |
   | Windows CMD | `start-dev.bat` |
   | Linux / macOS | `bash start-dev.sh` |

   启动脚本使用 PHP 内置开发服务器，监听 `localhost:8080`。

3. 打开浏览器访问 http://localhost:8080

4. 管理后台地址 http://localhost:8080/typecho/admin/

   - 用户名：`admin`
   - 密码：`admin123`

5. 登录后，在顶部导航栏依次点击 **控制台 → 插件**，找到 **HomepageAdmin**，点击 **启用**。

   启用后顶部导航栏会出现"主页配置""站点链接""社交链接""语录管理"四个管理项。

### 启动脚本说明

`start-dev.ps1` 会以独立进程启动 PHP 服务器（不占用控制台窗口），关闭需在任务管理器中结束 php.exe 进程。

---

## 生产部署（Linux + Nginx）

三种方式，按顺手程度选。

### 方式一：Windows 一键推上线（推荐）

双击 `deploy.bat`，或：

```powershell
.\deploy.ps1 deploy
```

第一次运行会问服务器地址 / SSH 用户 / 部署路径 / 域名，存进 `deploy.conf`，以后一条命令搞定。整个流程：打包 → 上传 → 远程装依赖 → 配 nginx → 设权限 → 五项自检。

想先看会打包什么、不真的上传：

```powershell
.\deploy.ps1 deploy -DryRun
```

它会列出包里有没有 `index.html`、`data/config/config.json`、数据库、媒体库，以及排除了哪些。

**首次部署 vs 后续更新**：脚本会先探服务器上有没有 `data/config/config.json`。没有 → 连 `data/` 一起传；已有 → 只更新代码，不动 `data/`、数据库和 `uploads/`，线上内容不会被覆盖。要强制推数据就加 `-WithData`。

> **改了 CSS / JS 的话**：nginx 对 `/static/` 是 30 天强缓存，URL 不变浏览器就不会重新取。
> `deploy.ps1` 打包前会自动跑 `_tools/fingerprint_assets.py` 写 `?v=<内容哈希>`，手动传文件时记得自己跑一次，否则老访客还是看旧样式。

### 方式二：服务器上直接跑

```bash
sudo bash deploy.sh                                    # 内网 / 还没绑域名
sudo bash deploy.sh --domain=blog.example.com
sudo bash deploy.sh --domain=blog.example.com --https --email=me@example.com
```

做四件事：装 nginx + php-fpm + PHP 扩展、调 `setup-nginx.sh` 生成配置、设目录权限、跑五项自检（首页 / 后台 / 数据库是否 403 / 前端配置 / 接口）。

`--https` 需要域名已解析到本机、80 端口能从公网访问。不加就只跑 HTTP。

### 方式三：只配 nginx

```bash
bash setup-nginx.sh
```

只做：检测 PHP-FPM → 生成 Nginx 配置 → 设置上传限制（150MB）→ 重载 Nginx → 设置目录权限。依赖要自己装好。

### 手动配置 Nginx

修改 `nginx-blog.conf.example` 中的 `root` 路径为实际路径，然后：

```bash
sudo cp nginx-blog.conf.example /etc/nginx/sites-available/my-site.conf
sudo ln -s /etc/nginx/sites-available/my-site.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### 必装的 PHP 扩展

```bash
sudo apt install -y php-fpm php-sqlite3 php-curl php-mbstring php-zip php-xml
```

Typecho 用的是 **sqlite3** 扩展（不是 `pdo_sqlite`），缺了直接白屏。`php-zip` 只影响后台「数据备份」打包，缺了会退回 `PharData`。

### 目录权限（4 处需要写权限）

| 路径 | 为什么 |
|---|---|
| `html/data/` | 后台改配置、上传头像/壁纸/相册、各类缓存 |
| `html/tools/` | 后台导入工具时往这里建文件夹 |
| `html/wallpapers/` | 后台「动态壁纸」上传的视频 / HTML 页面 |
| `html/typecho/usr/` | SQLite 数据库 + 媒体库上传 |
| 其余全部 | 只读 |

```bash
sudo chown -R www-data:www-data html/data html/tools html/wallpapers html/typecho/usr
sudo chmod -R 755 html
sudo chmod 600 html/typecho/config.inc.php html/data/github/token.txt
```

### 别删这几条安全规则

`nginx-blog.conf.example` 和 `setup-nginx.sh` 里都有，**两处必须同步**：

```nginx
location ^~ /typecho/usr/ {
    location ~* \.(db|db-wal|db-shm|db-journal)$ { deny all; }
    location ~ \.php$ { deny all; }
}
```

- 没有它，`/typecho/usr/typecho.db` 会被当成普通静态文件**直接下载**，整库（管理员密码哈希、文章、配置）就此泄露。PHP 内置服务器没这个概念，本地永远测不出来。
- 必须用 `^~` 前缀而不能写成正则：nginx 的正则 location 是「按书写顺序第一个匹配就生效」，`location ~ \.php$` 排在前面，会把所有 .php 请求先接管，后面再 deny 永远轮不到。
- `usr/` 不能整目录 `deny all`：`usr/uploads/` 是媒体库图片、`usr/plugins/AdminSkin/admin-skin.css` 也要能被前端取到。

同批规则还挡掉了 `/typecho/var/`（类库，直接访问报错会暴露绝对路径）、`/typecho/config.inc.php`、`/typecho/install.php` 与 `/typecho/install/`。

### 部署后必改 siteUrl

后台 → 设置 → 基本设置 → 站点地址，改成 `https://你的域名/typecho/`。

改之前数据库里存的是 `http://localhost/typecho/`，不改的话登录后会往 localhost 跳。改完当前登录态会失效（Cookie 前缀按 siteUrl 算），重新登录一次即可。

---

## 管理后台功能

访问 `http://你的域名/typecho/admin/`，启用 HomepageAdmin 插件后顶部导航栏包含：

### 主页配置

管理主页显示内容，按区块组织：

| 区块 | 管理内容 |
|------|---------|
| 基本信息 | 站点名称、标题、描述、问候语、所有者 |
| 个人介绍 | 介绍文字、位置、角色、标签、页脚 |
| 头像与显示控制 | 头像及头像框上传、显隐控制、默认主题 |
| 语录与 API 设置 | 语录文件选择、打字速度、Bilibili UID、GitHub Token |
| 站点卡片 | 主页四个卡片（博客/相册/工具箱/百宝箱）的名称、描述和链接 |
| 公告管理 | 新增/编辑/重命名/删除公告，支持 Markdown |
| 技能管理 | 添加/删除/排序技能图标 |
| 界面布局 | 4 套结构一键切换（原版/侧轨/杂志/海报），与界面风格完全正交 —— 4 布局 × 4 风格可任意组合 |
| 界面风格 | 4 套皮肤一键切换（经典/纸感/夜幕/粗野）+ 毛玻璃、颗粒、描边、动效开关 + 强调色策略 |
| 背景设置 | 背景图上传、填充方式、对齐位置、滚动行为、遮罩浓度、毛玻璃模糊与卡片透明度 |
| 主题与样式 | 主题色（明暗两套+预设色板）、七组明暗配色、卡片圆角/阴影、内容区宽度、基础字号、字体 |
| 高级设置 | 自定义 `<head>` 代码、自定义 CSS |

#### 背景设置

| 设置项 | 说明 |
|--------|------|
| 背景图片 | 上传 jpg/png/webp/gif，自动存储至 `data/bg/` |
| 填充方式 | 铺满 / 完整显示 / 拉伸铺满 / 原始大小 |
| 对齐位置 | 居中 / 顶部 / 底部 / 靠左 / 靠右 |
| 滚动行为 | 固定不动 / 随页面滚动 |
| 遮罩不透明度 | 范围 0~1，控制背景图上的遮罩层浓度 |
| 毛玻璃模糊强度 | 0-50px，0 为关闭 |
| 毛玻璃卡片透明度 | 范围 0~1，开启毛玻璃时卡片底色透明度，默认 0.55 |

#### 主题与样式

| 设置项 | 说明 |
|--------|------|
| 主题色 | 亮色/暗色两套 + 预设色板，修改全站强调色与渐变 |
| 明暗两套颜色 | 页面底色、卡片背景、悬停边框色、正文、卡片正文、辅助文字、区块标题；留空=默认 |
| 卡片圆角 | 0-30px，统一卡片圆角 |
| 卡片阴影 | 无 / 轻 / 中 / 重 |
| 内容区最大宽度 | 主页内容区宽度（px） |
| 基础字号 | 全局字号基准（px） |
| 字体 | 默认 / 系统 / 黑体 / 楷体 / 衬线 / 等宽 |

> 颜色项支持「取色器 + 文本框」双输入，清空文本框即恢复该项默认配色。

### 站点链接

管理主页左侧栏的快捷站点按钮。每个站点存储为 `data/sites/<标识>/` 下的 `info.json`，支持图标上传。

### 社交链接

管理主页顶部社交图标栏。支持两种行为类型：
- **link** — 点击跳转 URL
- **pop** — 点击弹窗显示图片（二维码/图片）

### 语录管理

语录文件以 JSON 数组格式存放在 `data/notes/`：

```json
["一句语录", "另一句语录"]
```

可在"主页配置"中切换生效文件、调整打字速度。

### 密码重置

```bash
sqlite3 html/typecho/usr/typecho.db
UPDATE typecho_users SET password = '$P$BXXXXXXX' WHERE uid = 1;
.quit
```

或删除 `html/typecho/usr/typecho.db` 后访问 `install.php` 重新安装。

---

## GitHub Token 配置

用于主页贡献图显示和开源项目列表。

1. 访问 https://github.com/settings/tokens 生成 classic token（勾选 `public_repo` 权限）
2. 将 Token 写入 `html/data/github/token.txt`
3. 或在管理后台"主页配置→语录与 API 设置"中填写

不配置不影响网站运行，仅贡献图和开源项目列表不显示。

---

## 目录结构

```
├── deploy.ps1             # Windows 一键部署（打包上传 + 远程安装配置）
├── deploy.bat             # 双击入口
├── deploy.sh              # Linux 一键部署（装依赖 + 配 nginx + 自检）
├── deploy.conf.example    # 服务器配置模板（复制成 deploy.conf 后填）
├── start-dev.ps1          # Windows 启动脚本（PowerShell）
├── start-dev.bat          # Windows 启动脚本（CMD）
├── start-dev.sh           # Linux/macOS 启动脚本
├── setup-nginx.sh         # 只配 Nginx（被 deploy.sh 调用）
├── nginx-blog.conf.example  # Nginx 配置模板
├── _tools/fingerprint_assets.py  # 给 static 资源写内容指纹 ?v=（deploy.ps1 自动跑）
├── THEME_GUIDE.md         # 主题系统文档
├── DEPLOY_GUIDE.md        # 部署指南（云服务器 / 本地+CF隧道 / 安卓挂载）
├── LICENSE                # GPL-2.0 许可证
│
├── docs/skills/           # 二次开发文档
│
└── html/                  # 网站根目录
    ├── index.html         # 主页
    ├── blog/              # 博客前端（PHP 模板）
    ├── gallery/           # 相册
    ├── treasure/          # 百宝箱
    ├── opensource/        # 开源项目
    ├── api/               # JSON 数据接口
    ├── static/            # 静态资源（CSS、JS、字体、图片）
    │   ├── css/root.css   # CSS 变量定义
    │   ├── css/skins.css  # 界面风格（皮肤）系统
    │   ├── css/layouts.css # 界面布局（结构）系统
    │   ├── css/style.css  # 全局样式
    │   ├── js/theme.js    # 全站主题加载器（统一应用后台主题设置）
    │   └── js/script.js   # 主页核心脚本
    ├── typecho/           # Typecho 博客系统
    │   ├── admin/         # 管理后台
    │   └── usr/
    │       ├── plugins/HomepageAdmin/  # 主页管理插件
    │       └── typecho.db             # SQLite 数据库
    └── data/              # 动态数据（JSON 文件）
        ├── config/        # 站点配置
        ├── notes/         # 语录
        ├── sites/         # 站点链接
        ├── links/         # 社交链接
        ├── skills/        # 技能图标
        ├── gallery/       # 相册数据
        ├── treasure/      # 百宝箱数据
        ├── announcements/ # 公告
        ├── avatar/        # 头像
        ├── bilibili/      # B 站统计缓存
        └── github/        # Token 及 API 缓存
```

---

## 二次开发

详见 `docs/skills/` 目录下的文档：

| 文档 | 内容 |
|------|------|
| 1-overview.md | 项目架构总览 |
| 2-data-structure.md | 数据文件格式说明 |
| 3-api-reference.md | API 接口文档 |
| 4-theme-customization.md | 主题自定义指南 |
| 5-plugin-development.md | 插件扩展开发指南 |

---

## 开源许可

本项目基于 Typecho（GPL-2.0）和 ZYYO666/homepage 构建，修改和新增代码同样以 GPL-2.0 发布。详见 [LICENSE](./LICENSE)。
