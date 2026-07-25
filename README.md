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

```bash
# 1. 将 html/ 目录上传至服务器
# 2. SSH 登录服务器，在项目目录执行
bash setup-nginx.sh
```

脚本自动完成：检测 PHP-FPM → 生成 Nginx 配置 → 设置上传限制（150MB）→ 重载 Nginx → 设置目录权限。

### 手动配置 Nginx

修改 `nginx-blog.conf.example` 中的 `root` 路径为实际路径，然后：

```bash
sudo cp nginx-blog.conf.example /etc/nginx/sites-available/my-site.conf
sudo ln -s /etc/nginx/sites-available/my-site.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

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
| 高级设置 | 自定义 `<head>` 代码、自定义 CSS |

#### 背景设置

| 设置项 | 说明 |
|--------|------|
| 背景图片 | 上传 jpg/png/webp/gif，自动存储至 `data/bg/` |
| 毛玻璃模糊强度 | 0-50px，0 为关闭 |
| 遮罩不透明度 | 范围 0~1，控制背景图上的遮罩层浓度 |
| 主题色 | 颜色选择器，修改全站强调色 |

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
├── start-dev.ps1          # Windows 启动脚本（PowerShell）
├── start-dev.bat          # Windows 启动脚本（CMD）
├── start-dev.sh           # Linux/macOS 启动脚本
├── setup-nginx.sh         # 生产环境部署脚本（Nginx + PHP-FPM）
├── nginx-blog.conf.example  # Nginx 配置模板
├── THEME_GUIDE.md         # 主题系统文档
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
    │   ├── css/style.css  # 全局样式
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
