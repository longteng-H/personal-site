# 数据文件格式说明

所有前端展示数据存储于 `html/data/` 目录下，均为 JSON 格式。修改这些 JSON 文件即可更新网站内容。

> 也可以通过 Typecho 后台 → 主页配置 / 站点链接 / 社交链接 / 语录管理 来可视化编辑。

```
html/data/
├── config/
│   ├── config.json          # 全站配置（核心）
│   └── favicon.ico          # 站点图标
├── announcements/
│   └── announcements.json   # 公告列表
├── avatar/
│   ├── avatar.*             # 头像图片（自动检测扩展名）
│   └── frame.*              # 头像框图片
├── notes/
│   ├── config.json          # 语录设置（当前激活文件 + 打字速度）
│   ├── lezi.json            # 语录文件（可多个，JSON 字符串数组）
│   └── nice.json            # 另一个语录文件
├── sites/
│   └── <slug>/
│       ├── info.json        # { name, url }
│       └── icon.*           # 图标（自动检测 svg/png/ico/jpg/webp）
├── links/
│   └── <slug>/
│       ├── info.json        # { name, url, action }
│       └── icon.svg         # SVG 图标
├── skills/
│   ├── skills.json          # [{ id, name, icon }]
│   └── icons/               # 上传的技能图标文件
├── gallery/
│   └── <slug>/
│       ├── info.json        # { name, date, description }
│       └── *.jpg             # 照片文件
├── treasure/
│   ├── items.json           # [{ title, desc, cat, url, tags, code }]
│   └── deco/                # 装饰图片（left1~3, right1~3）
├── bilibili/
│   ├── stats.json           # 缓存：{ follower, video_count, last_update, updated_at }
│   └── logo.png             # Bilibili 图标
├── github/
│   ├── token.txt            # GitHub Personal Access Token
│   ├── cache.json           # 贡献图数据缓存
│   └── repos-cache.json     # 仓库列表缓存
└── bg/                      # 背景图（上传后自动命名 bg.*）
```

---

## 1. 全站配置 `data/config/config.json`

**核心配置文件**，所有前端页面都依赖此文件。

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
  "treasureDecoShow": "1",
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
  "bgColorLight": "",
  "bgColorDark": "",
  "itemBgLight": "",
  "itemBgDark": "",
  "itemHoverLight": "",
  "itemHoverDark": "",
  "textColorLight": "",
  "textColorDark": "",
  "itemTextLight": "",
  "itemTextDark": "",
  "footerColorLight": "",
  "footerColorDark": "",
  "sectionTitleLight": "",
  "sectionTitleDark": "",
  "cardRadius": "",
  "cardShadow": "",
  "contentWidth": "",
  "baseFontSize": "",
  "fontFamily": "",
  "uiSkin": "classic",
  "glassOn": "",
  "grainOn": "",
  "motionOn": "",
  "cardBorder": "",
  "accentFollowSkin": "1",
  "uiLayout": "default"
}
```

### 字段说明

| 字段 | 类型 | 默认值 | 说明 |
|------|------|--------|------|
| `siteName` | string | `龙腾` | 站点内部名称 |
| `greeting` | string | `你好，我是` | 主页欢迎语 |
| `ownerName` | string | `龙腾` | 所有者名称（渐变显示） |
| `title` | string | `龙腾` | 浏览器标题栏 |
| `description` | string | `写代码...` | meta description |
| `intro1` | string | `Full Stack...` | 介绍第一行，支持 `*文字*` 高亮 |
| `intro2` | string | `Write code...` | 介绍第二行 |
| `homepageLocation` | string | `China - Henan` | 左侧栏位置 |
| `homepageRole` | string | `Software Engineer` | 左侧栏角色 |
| `homepageTags` | string | `前端,后端,...` | 标签（逗号分隔） |
| `homepageFooter` | string | `龙腾 © 2026` | 页脚文字 |
| `avatarPath` | string | `./static/img/logo.png` | 头像回退路径 |
| `showBilibili` | `0`/`1` | `1` | 显示 B 站统计 |
| `showSnake` | `0`/`1` | `1` | 显示贪吃蛇动画 |
| `showQuotes` | `0`/`1` | `1` | 显示语录区 |
| `showAvatar` | `0`/`1` | `1` | 显示头像 |
| `darkModeDefault` | `Light`/`Dark` | `Light` | 默认主题 |
| `quotesFile` | string | `lezi.json` | 激活的语录文件 |
| `quotesSpeed` | number | `80` | 打字机效果速度（ms/字） |
| `bilibiliMid` | string | `1030667057` | Bilibili 用户 UID |
| `githubCacheTtl` | number | `3600` | GitHub API 缓存时间（秒） |
| `siteBlogName`/`Desc`/`Link` | string | — | 主页四个站点卡片 |
| `siteGalleryName`/`Desc`/`Link` | string | — | |
| `siteToolboxName`/`Desc`/`Link` | string | — | |
| `siteWikiName`/`Desc`/`Link` | string | — | |
| `treasureTitle` | string | `百宝箱` | 百宝箱页面标题 |
| `customHeadCode` | string | `""` | 注入到 `<head>` 的自定义代码 |
| `customCss` | string | `""` | 自定义 CSS 样式 |
| `bgImage` | string | `""` | 背景图 URL |
| `bgBlur` | string | `""` | 毛玻璃模糊像素；**留空或 `0` = 跟随所选界面风格** |
| `bgOverlayOpacity` | number | `0.85` | 遮罩不透明度 |
| `themeColor` | string | `""` | 亮色主题色（hex，如 `#c07050`）；**仅当 `accentFollowSkin="0"` 时生效** |
| `themeColorDark` | string | `""` | 暗色主题色；同上 |
| `bgSize` | string | `""` | 背景填充方式：`cover`/`contain`/`100% 100%`/`auto` |
| `bgPosition` | string | `""` | 背景对齐：`center`/`top`/`bottom`/`left`/`right` |
| `bgAttachment` | string | `""` | 背景滚动：`fixed`/`scroll` |
| `itemBgAlpha` | string | `""` | 毛玻璃卡片透明度（0~1）；**留空 = 跟随所选界面风格** |
| `bgColorLight` / `bgColorDark` | string | `""` | 页面底色（亮/暗） |
| `itemBgLight` / `itemBgDark` | string | `""` | 卡片背景（亮/暗） |
| `itemHoverLight` / `itemHoverDark` | string | `""` | 悬停/边框色（亮/暗） |
| `textColorLight` / `textColorDark` | string | `""` | 正文颜色（亮/暗） |
| `itemTextLight` / `itemTextDark` | string | `""` | 卡片正文色（亮/暗） |
| `footerColorLight` / `footerColorDark` | string | `""` | 辅助文字色（亮/暗） |
| `sectionTitleLight` / `sectionTitleDark` | string | `""` | 区块标题色（亮/暗） |
| `cardRadius` | string | `""` | 卡片圆角 px；**留空 = 跟随所选界面风格** |
| `cardShadow` | string | `""` | 卡片阴影：`soft`/`medium`/`strong`；**留空 = 跟随所选界面风格** |
| `contentWidth` | string | `""` | 内容区最大宽度 px（默认 1200） |
| `baseFontSize` | string | `""` | 基础字号 px（默认 16） |
| `fontFamily` | string | `""` | 字体预设：`system`/`hei`/`kai`/`serif`/`mono` |

| `uiSkin` | string | `classic` | 界面风格：`classic` / `paper` / `nocturne` / `brutalist` |
| `glassOn` | string | `""` | 毛玻璃总开关：`""` 跟随风格 / `1` 开 / `0` 关 |
| `grainOn` | string | `""` | 颗粒噪点叠加层：`""` 跟随风格 / `1` 开 / `0` 关 |
| `motionOn` | string | `""` | 界面动效：`""` 开启 / `0` 关闭 |
| `cardBorder` | string | `""` | 卡片描边：`""` 跟随风格 / `none` / `hairline`(1px) / `solid`(2px) |
| `accentFollowSkin` | string | `1` | 强调色策略：`1` 跟随风格（推荐）/ `0` 使用自定义 `themeColor` |
| `uiLayout` | string | `default` | 界面**布局**：`default`(原版) / `rail`(侧轨) / `gazette`(杂志) / `poster`(海报)；与 `uiSkin` 正交，可任意组合 |

> 上表新增字段全部为「留空 = 使用默认值」；由 `static/js/theme.js` 读取并注入为 `--x_*` 等 CSS 变量。
>
> **优先级**：后台填写的值 > 皮肤自带默认值 > `root.css` 基础默认值。
> 因此除强调色外，所有可调项**留空即跟随所选风格**，填值才强制覆盖。
> 详见 `THEME_GUIDE.md` 第三节「界面风格（皮肤系统）」。

> 头部 `avatar.*` 和 `frame.*` 由后端自动检测，优先级高于 `avatarPath`。

---

## 2. 站点链接 `data/sites/<slug>/info.json`

左侧栏站点按钮，每个站点一个独立文件夹。

```json
{
  "name": "Bilibili",
  "url": "https://space.bilibili.com/1030667057"
}
```

- 文件夹名 = slug（唯一标识）
- 图标文件自动检测：`icon.svg` > `icon.png` > `icon.ico` > `icon.jpg` > `icon.jpeg` > `icon.webp`
- 也支持 `favicon.ico` 作为备选

---

## 3. 社交链接 `data/links/<slug>/info.json`

主页顶部社交图标栏。

```json
{
  "name": "GitHub",
  "url": "https://github.com/username",
  "action": "link"
}
```

- `action: "link"` → 点击跳转 URL
- `action: "pop"` → 点击弹窗显示图片（url 为图片路径）
- 图标必须为 `icon.svg`（文件内容作为 inline SVG 嵌入页面）

---

## 4. 语录 `data/notes/*.json`

主页打字机效果的语录列表。

```json
["一句语录", "另一句语录", "第三句语录"]
```

- 纯 JSON 字符串数组
- `data/notes/config.json` 控制当前激活文件：

```json
{
  "active": "lezi.json",
  "speed": 80
}
```

---

## 5. 技能图标 `data/skills/skills.json`

主页技能展示区。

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

- `id` — 唯一标识（用于排序）
- `name` — 显示名称
- `icon` — 图标图片路径（为空时显示文字标签）
- 图标文件上传至 `data/skills/icons/`

---

## 6. 相册 `data/gallery/<slug>/info.json`

相册页面数据集。

```json
{
  "name": "云南行",
  "date": "2025-07",
  "description": "七月的大理和丽江"
}
```

- 文件夹名 = slug
- 照片文件直接放在相册文件夹下，支持 `jpg/jpeg/png/webp/gif`
- 封面 = 按文件 mtime 升序的第一张图片
- 前端按日期降序排列（最新优先）

---

## 7. 百宝箱 `data/treasure/items.json`

百宝箱页面条目列表。

```json
[
  {
    "title": "JSON 格式化",
    "desc": "在线 JSON 解析、格式化、压缩、转义",
    "cat": "实用工具",
    "url": "https://json.cn",
    "tags": ["json", "工具"]
  },
  {
    "title": "Git 批量清理本地分支",
    "desc": "删除除 main/master 外的所有本地分支",
    "cat": "脚本片段",
    "tags": ["git", "shell"],
    "code": "git branch | grep -v \"main\\|master\" | xargs git branch -D"
  }
]
```

- `cat` — 分类（页面上以分类分组展示）
- `url` — 可选，点击跳转链接
- `code` — 可选，代码片段（可复制）
- `tags` — 标签数组，用于筛选和标签云

---

## 8. 公告 `data/announcements/announcements.json`

主页公告栏数据。

```json
[
  {
    "id": "welcome",
    "title": "欢迎来访",
    "content": "支持 **Markdown** 格式的内容",
    "createdAt": "2026-07-01",
    "updatedAt": "2026-07-24"
  }
]
```

- `content` 支持 Markdown（使用 marked.js 渲染）
- 左侧显示标题列表，点击切换右侧内容

---

## 9. GitHub 贡献图 `data/github/`

| 文件 | 说明 |
|------|------|
| `token.txt` | GitHub Personal Access Token（`public_repo` 权限） |
| `cache.json` | 贡献图数据缓存（API 自动管理） |
| `repos-cache.json` | 仓库列表缓存（用于 opensource 页面） |

### cache.json 格式

```json
{
  "updated": 1721800000,
  "weeks": [
    [0, 0, 0, 1, 2, 0, 0],
    ...
  ]
}
```

- 53 行 × 7 列，值范围 0~4 表示贡献级别

---

## 10. Bilibili 统计 `data/bilibili/stats.json`

B 站用户数据缓存（API 自动管理）。

```json
{
  "follower": 1234,
  "video_count": 56,
  "like_num": 7890,
  "last_update": 1721800000,
  "updated_at": 1721800000
}
```

---

## 11. 最近在做 `data/now/now.json`

首页标题下方「最近在做」状态条的数据源，纯手写文件，改完刷新即生效。

```json
{
  "updated": "2026-11-07",
  "items": [
    { "label": "在做", "text": "个人站改版 · 主题系统与布局" },
    { "label": "在写", "text": "技术笔记与生活随笔" }
  ]
}
```

- `label` 可留空，只显示 `text`
- `text` 为空白的条目会被 `get-now.php` 过滤掉
- 整个文件缺失或 JSON 损坏 → 首页那条状态条直接不显示（不会报错）
- 想换成「在学 / 在听」等任意前缀，改 `label` 即可
