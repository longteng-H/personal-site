# 项目架构总览

基于 **Typecho** + **ZYYO666/homepage** 的个人主页与博客系统。

## 核心技术栈

| 层级 | 技术 | 用途 |
|------|------|------|
| 前端 | 原生 HTML + CSS + Vanilla JS | 无框架依赖，轻量高性能 |
| 后端 API | PHP 7.4+ | 提供 JSON 数据接口（12 个 API） |
| 博客引擎 | Typecho 1.2+ | 博客内容管理、数据库操作 |
| 数据库 | SQLite | 默认内置，开箱即用 |
| 管理后台 | Typecho Plugin (HomepageAdmin) | 可视化配置所有前端数据 |
| 数据存储 | JSON 文件系统 | 所有前端展示数据存于 `html/data/` |

## 系统架构图

```
┌─────────────────────────────────────────────────────────┐
│                    浏览器 (Browser)                      │
│  ┌──────────┐  ┌──────┐  ┌────────┐  ┌───────────────┐ │
│  │ index.html│  │ blog/ │  │gallery/│  │treasure/      │ │
│  │ (主页)    │  │ (博客) │  │ (相册) │  │opensource/    │ │
│  └────┬─────┘  └──┬───┘  └───┬────┘  └───────┬───────┘ │
│       │           │          │                │         │
└───────┼───────────┼──────────┼────────────────┼─────────┘
        │           │          │                │
        ▼           ▼          ▼                ▼
┌─────────────────────────────────────────────────────────┐
│                    PHP API 层 (html/api/)                │
│  get-config.php  get-notes.php  get-gallery.php  ...     │
│  共 12 个 API 端点，返回 JSON 格式数据                     │
└──────────────┬───────────────────────────┬──────────────┘
               │                           │
               ▼                           ▼
┌────────────────────────┐  ┌──────────────────────────────┐
│  JSON 文件存储          │  │  Typecho (SQLite)             │
│  html/data/config/     │  │  html/typecho/usr/typecho.db  │
│  html/data/notes/      │  │  → 博客文章、评论、分类、标签    │
│  html/data/sites/      │  │                               │
│  html/data/links/      │  │  HomepageAdmin Plugin          │
│  html/data/skills/     │  │  html/typecho/usr/plugins/     │
│  html/data/gallery/    │  │  → 可视化编辑所有 JSON 数据     │
│  html/data/treasure/   │  │                               │
│  html/data/avatar/     │  │                               │
│  html/data/github/     │  │                               │
│  html/data/bilibili/   │  │                               │
│  html/data/announcements/│ │                               │
└────────────────────────┘  └──────────────────────────────┘
```

## 设计核心原则

1. **无框架前端** — 所有页面使用原生 JavaScript，无 Vue/React 依赖。降低入门门槛，运行零构建
2. **文件即数据库** — 前端展示数据全部存为 JSON 文件。修改 JSON 文件即可更新内容，无需操作数据库
3. **API 即桥梁** — PHP API 统一从 JSON 文件读取数据，前端通过 fetch() 获取后渲染
4. **渐进增强** — 没有 JS 也不报错，配置不存在时显示默认内容（fallback 逻辑）
5. **CSS 变量驱动主题** — 亮色/暗色/毛玻璃/主题色均通过 CSS 变量切换，无需 JS 覆盖样式
6. **皮肤只改视觉不改结构** — 切换界面风格只覆盖变量与表现层样式，HTML 结构与布局完全不动

## 关键文件速查

| 文件 | 作用 |
|------|------|
| `html/index.html` | 主页入口，加载 `script.js` 渲染所有组件 |
| `html/static/js/script.js` | 主页核心 JS（公告、语录、贪吃蛇动画、头像、社交图标、站点列表） |
| `html/static/js/theme.js` | 全站主题加载器（读取 config.json，统一注入配色/背景/圆角/字体等，全站共用） |
| `html/static/css/root.css` | CSS 变量定义（颜色、毛玻璃、亮/暗主题、UI 效果层与 z-index 规范） |
| `html/static/css/skins.css` | **界面风格（皮肤）系统**：4 套风格 + UI 效果层（颗粒/动效开关/入场动画） |
| `html/static/css/layouts.css` | **界面布局（结构）系统**：3 套新布局，与皮肤正交（4 布局 × 4 风格） |
| `html/static/css/style.css` | 全局样式（布局、组件、响应式、毛玻璃效果） |
| `html/data/config/config.json` | 全站配置（标题、描述、卡片、背景、主题色等） |
| `html/typecho/usr/plugins/HomepageAdmin/` | Typecho 管理后台插件（配置页 CRUD） |
| `html/api/` | 12 个 PHP API 端点 |

## 数据流示意

```
用户访问主页
  → index.html 加载
    → theme.js: 先用 localStorage 缓存同步应用（首屏不闪）
      → fetch("data/config/config.json") → 应用皮肤/配色/背景/圆角/字体/自定义代码
    → script.js: loadConfig() → fetch("/api/get-config.php")
      → get-config.php 读取 data/config/config.json + 默认值合并
        → JSON 返回给前端
          → applyConfig() 设置标题、描述、背景、主题色、卡片内容、公告、技能…
    → script.js: loadAvatar() → fetch("/api/get-avatar.php")
    → script.js: loadBiliStats() → fetch("/api/get-bilibili.php")
    → script.js: loadLinks() → fetch("/api/get-links.php")
    → script.js: loadSites() → fetch("/api/get-sites.php")
    → script.js: initSnake() → fetch("/api/get-github.php")
    → script.js: initQuotes() → fetch("/api/get-notes.php")
```

## 启动方式

- **开发环境**：执行 `start-dev.ps1`（Windows）或 `start-dev.sh`（Linux/macOS），启动 PHP 内置服务器监听 `localhost:8080`
- **生产环境**：使用 `nginx-blog.conf.example` 配置 Nginx + PHP-FPM，执行 `setup-nginx.sh` 一键部署

> 启动前需确保 PHP 7.4+ 已安装并加入 PATH，SQLite 扩展已启用。
