# 个人网站

基于 Typecho + ZYYO666/homepage 的个人主页与博客系统。

## 🧭 新手引导（3 分钟上手）

> 跟着下面步骤做，就能在电脑上把网站跑起来 👇

### 第 1 步：检查环境

先确认电脑上有没有安装 PHP：

- **Windows**：打开 PowerShell（按 `Win + R`，输入 `powershell`，回车），输入 `php -v`。如果显示版本号（如 `PHP 8.3.0`）就说明准备好了。
- **Linux / macOS**：打开终端，输入 `php -v` 检查。

> 还没装 PHP？去 [php.net/downloads](https://php.net/downloads) 下载安装，注意勾选 SQLite 支持。

### 第 2 步：启动网站

在项目文件夹里找到这两个文件之一，双击或运行：

| 你的系统 | 运行这个文件 |
|---------|------------|
| **Windows** | 右键 `start-dev.ps1` → **使用 PowerShell 运行** |
| **Linux / macOS** | 终端运行 `chmod +x start-dev.sh && ./start-dev.sh` |

> 也可以手动打开终端，进入项目目录后运行：
> - Windows PowerShell：`.\start-dev.ps1`
> - Linux/macOS：`bash start-dev.sh`

看到输出 `PHP ... Development Server (http://localhost:8080) started` 就说明启动成功了。

### 第 3 步：打开网站

打开浏览器，访问 **[http://localhost:8080](http://localhost:8080)** 🎉

你应该能看到一个个人主页界面。

### 第 4 步：登录管理后台

访问 **[http://localhost:8080/typecho/admin/](http://localhost:8080/typecho/admin/)**

- 用户名：`admin`
- 密码：`admin123`

### 第 5 步：启用插件

登录后，左侧菜单点击 **控制台 → 插件**，找到 **HomepageAdmin**，点击 **启用**。

然后左侧菜单就会出现"主页配置"等管理项，开始自定义你的网站吧！

---

## 🚀 部署到服务器（Linux + Nginx）

如果你想把网站发布到公网：

```bash
# 1. 把 html/ 文件夹上传到服务器
# 2. SSH 登录服务器，在项目目录执行
bash setup-nginx.sh
```

脚本会自动完成：检测 PHP-FPM → 生成 Nginx 配置 → 设置上传限制（150MB）→ 重载 Nginx → 设置目录权限。

### 手动配置 Nginx

把 `nginx-blog.conf.example` 里的 `root` 路径改成你的实际路径，然后：

```bash
sudo cp nginx-blog.conf.example /etc/nginx/sites-available/my-site.conf
sudo ln -s /etc/nginx/sites-available/my-site.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

## 管理后台

访问 `http://你的域名/typecho/admin/`，左侧菜单包含：

### 主页配置
| 区块 | 管理内容 |
|------|---------|
| 基本信息 | 站点名称、标题、描述、问候语、所有者 |
| 个人介绍 | 介绍文字、位置、角色、标签、页脚 |
| 头像与显示控制 | 上传头像/头像框、显隐控制、默认主题 |
| 语录与 API 设置 | 语录文件、打字速度、Bilibili UID、GitHub Token |
| 站点卡片 | 主页四个卡片（博客/相册/工具箱/百宝箱）的名称、描述和链接 |
| 公告管理 | 新增/编辑/重命名/删除公告，支持 Markdown |
| 技能管理 | 添加/删除/排序技能图标 |
| 高级设置 | 自定义 `<head>` 代码、自定义 CSS |

### 站点链接
管理主页左侧栏的快捷站点按钮。新增时填写名称、URL，可上传图标。

### 社交链接
管理主页顶部社交图标。支持两种类型：
- **普通链接** — 点击打开 URL
- **弹出图片** — 点击弹出二维码/图片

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

## GitHub Token 配置

用于主页贡献图显示：
1. 访问 https://github.com/settings/tokens 生成 classic token（勾选 `public_repo`）
2. 复制 token 到 `html/data/github/token.txt`
3. 或在管理后台"主页配置"中填写

不配置不影响网站运行，仅贡献图不显示。

## 目录结构

```
├── start-dev.ps1      # Windows 开发启动脚本
├── start-dev.sh       # Linux/macOS 开发启动脚本
├── setup-nginx.sh     # 生产环境一键部署（Nginx + PHP-FPM）
├── nginx-blog.conf.example  # Nginx 配置模板
├── LICENSE            # GPL-2.0 许可证
├── README.md          # 本文件
│
└── html/              # 网站根目录
    ├── index.html     # 主页
    ├── blog/          # 博客前端
    ├── gallery/       # 相册
    ├── treasure/      # 百宝箱
    ├── opensource/    # 开源项目
    ├── api/           # API 接口
    ├── typecho/       # Typecho 博客系统（含管理后台）
    │   └── usr/
    │       ├── plugins/HomepageAdmin/  # 主页管理插件
    │       └── typecho.db             # 数据库文件（含默认账号）
    ├── static/        # 静态资源（CSS、JS、图片、字体）
    └── data/          # 动态数据
        ├── config/    # 站点配置 ✅ Git 追踪
        ├── notes/     # 主页语录 ✅
        ├── sites/     # 站点按钮 ✅
        ├── links/     # 社交链接 ✅
        ├── gallery/   # 相册图片 ✅
        ├── skills/    # 技能图标 ✅
        ├── treasure/  # 百宝箱数据 ✅
        ├── announcements/  # 公告数据 ✅
        ├── avatar/    # 头像 ✅
        └── github/    # Token + 缓存 ❌ 不追踪
```

## 开源许可

本项目基于 **Typecho**（[GPL-2.0](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)）和 [ZYYO666/homepage](https://github.com/ZYYO666/homepage) 构建，修改和新增代码同样以 **GPL-2.0** 发布。完整文本见 [LICENSE](./LICENSE)。
