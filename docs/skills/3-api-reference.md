# API 接口文档

所有 API 位于 `html/api/` 目录下，返回 JSON 格式数据，支持 CORS 跨域。

---

## 1. 获取全站配置 `get-config.php`

**路径**: `/api/get-config.php`
**方法**: GET
**缓存**: 无需缓存（读取文件）

返回合并了默认值的全站配置 JSON。

```json
{
  "siteName": "龙腾",
  "greeting": "你好，我是",
  "ownerName": "龙腾",
  "title": "龙腾的垃圾堆",
  "description": "写代码、写字、写下思考",
  "intro1": "Full Stack Developer",
  "intro2": "Write code. Write words. Think clearly.",
  "homepageLocation": "China - Henan",
  "homepageRole": "Software Engineer",
  "homepageTags": "前端,后端,开源,写作,跑步",
  "homepageFooter": "龙腾 © 2026",
  "avatarPath": "./static/img/logo.png",
  "showBilibili": "1",
  "showSnake": "1",
  "showQuotes": "1",
  "showAvatar": "1",
  "darkModeDefault": "Light",
  "quotesFile": "lezi.json",
  "quotesSpeed": "80",
  "bilibiliMid": "1030667057",
  "githubCacheTtl": "3600",
  "siteBlogName": "博客",
  "siteBlogDesc": "技术文章与生活随笔",
  "siteBlogLink": "./blog/",
  "siteGalleryName": "相册",
  "siteGalleryDesc": "镜头下的瞬间",
  "siteGalleryLink": "./gallery/",
  "siteToolboxName": "开源",
  "siteToolboxDesc": "妙妙小项目",
  "siteToolboxLink": "./opensource/",
  "siteWikiName": "百宝箱",
  "siteWikiDesc": "杂七杂八的收藏",
  "siteWikiLink": "./treasure/",
  "treasureTitle": "百宝箱",
  "customHeadCode": "",
  "customCss": "",
  "treasureDecoShow": "0",
  "treasureDecoLeft1": "",
  "treasureDecoLeft2": "",
  "treasureDecoLeft3": "",
  "treasureDecoRight1": "",
  "treasureDecoRight2": "",
  "treasureDecoRight3": "",
  "bgImage": "",
  "bgBlur": "0",
  "bgOverlayOpacity": "0.85",
  "themeColor": "#c07050",
  "themeColorDark": "",
  "bgSize": "",
  "bgPosition": "",
  "bgAttachment": "",
  "itemBgAlpha": "",
  "bgColorLight": "", "bgColorDark": "",
  "itemBgLight": "", "itemBgDark": "",
  "itemHoverLight": "", "itemHoverDark": "",
  "textColorLight": "", "textColorDark": "",
  "itemTextLight": "", "itemTextDark": "",
  "footerColorLight": "", "footerColorDark": "",
  "sectionTitleLight": "", "sectionTitleDark": "",
  "cardRadius": "", "cardShadow": "", "contentWidth": "", "baseFontSize": "", "fontFamily": "",
  "uiSkin": "classic", "glassOn": "", "grainOn": "", "motionOn": "", "cardBorder": "", "accentFollowSkin": "1",
  "uiLayout": "default",
  "favicon": "data/config/favicon.ico"
}
```

> 所有字段均有默认值，JSON 文件中缺失的字段会回退到默认值。
>
> v1.2 新增的界面风格字段：`uiSkin`、`glassOn`、`grainOn`、`motionOn`、`cardBorder`、`accentFollowSkin`。
> v1.3 新增的界面布局字段：`uiLayout`（`default` / `rail` / `gazette` / `poster`），
> 与 `uiSkin` 相互正交，前端由 `theme.js` 写入 `html[data-layout="…"]`。
> `bgBlur` 的默认值已由 `"0"` 改为 `""`（空 = 跟随所选皮肤）。

---

## 2. 获取头像 `get-avatar.php`

**路径**: `/api/get-avatar.php`
**方法**: GET
**缓存**: 无需缓存

```json
{
  "avatar": "data/avatar/avatar.png",
  "frame": "data/avatar/frame.png"
}
```

- 自动检测 `data/avatar/avatar.*` 和 `data/avatar/frame.*`
- 支持扩展名: `png, jpg, jpeg, webp, svg, ico, gif`（avatar） / `png, jpg, jpeg, webp, svg, gif`（frame）
- 文件不存在时对应字段为 `null`

---

## 3. 获取站点链接列表 `get-sites.php`

**路径**: `/api/get-sites.php`
**方法**: GET
**缓存**: 无需缓存（扫描目录）

遍历 `data/sites/` 下所有子文件夹，读取各 `info.json`。

```json
[
  {
    "id": "bilibili",
    "name": "Bilibili",
    "url": "https://space.bilibili.com/1030667057",
    "icon": "data/sites/bilibili/icon.ico"
  },
  {
    "id": "github",
    "name": "GitHub",
    "url": "https://github.com/username",
    "icon": "data/sites/github/icon.png"
  }
]
```

- `id` = 文件夹名
- `icon` 自动检测（`svg > png > ico > jpg > jpeg > webp`），无图标时为 `null`

---

## 4. 获取社交链接列表 `get-links.php`

**路径**: `/api/get-links.php`
**方法**: GET
**缓存**: 无需缓存（扫描目录）

遍历 `data/links/` 下所有子文件夹。

```json
[
  {
    "id": "github",
    "name": "GitHub",
    "url": "https://github.com/username",
    "action": "link",
    "icon": "<svg>...</svg>"
  },
  {
    "id": "qq",
    "name": "QQ",
    "url": "/data/links/qq/qrcode.png",
    "action": "pop",
    "icon": "<svg>...</svg>"
  }
]
```

- `action`: `"link"` = 普通跳转, `"pop"` = 弹窗显示图片
- `icon` 返回 SVG 文件原始内容（作为 inline SVG 注入页面）
- 图标必须是 `icon.svg`（其他格式不支持）

---

## 5. 获取语录 `get-notes.php`

**路径**: `/api/get-notes.php`
**方法**: GET
**参数**:
  - `rand` — 任意值，启用随机（当前实现为直接随机选一句）
  - `prev` — 前一句内容（避免重复）

```json
{
  "text": "生活不是为了赶路，而是为了感受路。",
  "speed": 80,
  "active": "lezi.json",
  "available": ["lezi.json", "nice.json"]
}
```

- `text` — 随机选取的一句语录
- `speed` — 打字机效果速度（毫秒/字）
- `active` — 当前激活的文件
- `available` — 所有可用语录文件列表

---

## 6. 获取技能列表 `get-skills.php`

**路径**: `/api/get-skills.php`
**方法**: GET
**缓存**: 无需缓存（读取文件）

```json
[
  {
    "id": "docker",
    "name": "Docker",
    "icon": "./data/skills/icons/docker.svg"
  },
  {
    "id": "react",
    "name": "React",
    "icon": ""
  }
]
```

- `icon` 为空时，前端显示文字标签替代

---

## 7. 获取公告列表 `get-announcements.php`

**路径**: `/api/get-announcements.php`
**方法**: GET
**缓存**: 无需缓存（读取文件）

```json
[
  {
    "id": "welcome",
    "title": "欢迎来到龙腾的个人站",
    "content": "支持 **Markdown** 格式的内容",
    "createdAt": "2026-07-01",
    "updatedAt": "2026-07-24"
  }
]
```

- 前端使用 `marked.js` 将 `content` 渲染为 HTML

---

## 8. 获取 GitHub 贡献图 `get-github.php`

**路径**: `/api/get-github.php`
**方法**: GET
**缓存**: 缓存 `data/github/cache.json`（默认 3600s）

```json
{
  "updated": 1721800000,
  "weeks": [
    [0, 0, 0, 1, 2, 0, 0],
    [0, 0, 0, 0, 0, 0, 3],
    ...
  ]
}
```

- 返回 53 行 × 7 列的贡献级别矩阵
- 级别：`0=NONE, 1=FIRST_QUARTILE, 2=SECOND_QUARTILE, 3=THIRD_QUARTILE, 4=FOURTH_QUARTILE`
- 无需 Token 时返回全零矩阵（降级不报错）
- 使用 GitHub GraphQL API 查询

---

## 9. 获取 GitHub 仓库列表 `get-repos.php`

**路径**: `/api/get-repos.php`
**方法**: GET
**缓存**: 缓存 `data/github/repos-cache.json`（默认 3600s）
**依赖**: 需要 `data/github/token.txt`（否则返回空数组）

```json
[
  {
    "name": "my-project",
    "description": "一个全栈项目",
    "url": "https://github.com/username/my-project",
    "homepage": "https://my-project.com",
    "language": "TypeScript",
    "stars": 42,
    "forks": 10,
    "updatedAt": "2026-07-20T12:00:00Z",
    "createdAt": "2024-01-15T10:00:00Z",
    "topics": ["react", "typescript", "fullstack"]
  }
]
```

- 自动过滤 fork 仓库
- 按 star 数降序排列

---

## 10. 获取相册列表 `get-gallery.php`

**路径**: `/api/get-gallery.php`
**方法**: GET
**参数**:
  - `sort` — `asc`（升序）/ `desc`（降序，默认）

```json
[
  {
    "slug": "2026-春-日常",
    "name": "2026 春·日常",
    "date": "2026-04",
    "description": "春日随拍",
    "cover": "1.jpg",
    "images": [
      {"file": "5.jpg", "description": ""},
      {"file": "4.jpg", "description": ""},
      {"file": "3.jpg", "description": ""},
      {"file": "2.jpg", "description": ""},
      {"file": "1.jpg", "description": ""}
    ],
    "imageCount": 5
  }
]
```

- 封面 = 文件 mtime 最早的一张
- 前端默认降序（最新优先），由 JS 控制图片顺序

---

## 11. 获取百宝箱条目 `get-treasure.php`

**路径**: `/api/get-treasure.php`
**方法**: GET
**缓存**: 无需缓存（读取文件）

```json
[
  {
    "cat": "实用工具",
    "title": "JSON 格式化",
    "desc": "在线 JSON 解析、格式化...",
    "url": "https://json.cn",
    "tags": ["json", "工具"]
  }
]
```

- 直接透传 `data/treasure/items.json` 的内容

---

## 12. 获取 Bilibili 统计 `get-bilibili.php`

**路径**: `/api/get-bilibili.php`
**方法**: GET
**缓存**: 缓存 `data/bilibili/stats.json`（默认 3600s）

```json
{
  "follower": 1234,
  "video_count": 56,
  "like_num": 7890,
  "last_update": 1721800000,
  "updated_at": 1721800000
}
```

- 使用 Bilibili 公开 API 获取用户卡片数据
- `last_update` 通过媒体列表 API 获取

---

## 13. 获取最新文章 `get-posts.php`

**路径**: `/api/get-posts.php?limit=5`
**方法**: GET
**参数**: `limit` 1–20，默认 5
**数据源**: 直读 `typecho/usr/typecho.db`（只取 `type=post` + `status=publish` + 无密码）

```json
[
  {
    "cid": 3,
    "title": "CSS 网格布局完全指南",
    "date": "2026-07-18",
    "md": "07-18",
    "year": "2026",
    "category": "技术",
    "url": "./blog/post.php?cid=3"
  }
]
```

- 首页「最近」区块（5 条）与侧栏「最近文章」（3 条）共用此接口
- 数据库缺失 / 查询失败时返回 `[]`，前端据此隐藏整块，不留空框
- ⚠ `typecho_metas.order` 是 SQLite 保留字，SQL 里必须写成 `m."order"`，否则整条语句语法报错

---

## 14. 获取「最近在做」 `get-now.php`

**路径**: `/api/get-now.php`
**方法**: GET
**数据源**: `data/now/now.json`

```json
{
  "updated": "2026-11-07",
  "items": [
    { "label": "在做", "text": "个人站改版 · 主题系统与布局" }
  ]
}
```

- 文件缺失或格式损坏时返回 `{ "updated": "", "items": [] }`
- `text` 为空白的条目会被过滤掉
- 前端渲染成首屏标题下方的一行状态条，`items` 为空则整条隐藏

---

## 扩展指南：添加新的 API

1. 在 `html/api/` 下创建 PHP 文件，命名如 `get-xxx.php`
2. 设置响应头：
   ```php
   header('Content-Type: application/json; charset=utf-8');
   header('Access-Control-Allow-Origin: *');
   ```
3. 从 `data/` 目录读取 JSON 文件或扫描目录
4. 添加默认值 fallback 逻辑
5. 前端通过 `fetch("./api/get-xxx.php")` 调用
