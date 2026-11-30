# Typecho 插件开发 & 功能扩展指南

## 一、HomepageAdmin 插件架构

### 插件位置

```
html/typecho/usr/plugins/HomepageAdmin/
├── Plugin.php      # 插件主文件（注册与激活）
├── config.php      # 主页配置管理面板（核心，1388 行）
├── sites.php       # 站点链接管理面板
├── links.php       # 社交链接管理面板
└── notes.php       # 语录管理面板
```

### 插件入口 `Plugin.php`

```php
class Plugin implements PluginInterface
{
    public static function activate()
    {
        // 注册 4 个管理面板到 Typecho 后台侧栏
        \Utils\Helper::addPanel(4, 'HomepageAdmin/config.php', '主页配置', '主页基本配置', 'administrator');
        \Utils\Helper::addPanel(4, 'HomepageAdmin/sites.php', '站点链接', '管理站点按钮', 'administrator');
        \Utils\Helper::addPanel(4, 'HomepageAdmin/links.php', '社交链接', '管理社交链接', 'administrator');
        \Utils\Helper::addPanel(4, 'HomepageAdmin/notes.php', '语录管理', '管理主页语录', 'administrator');
    }

    public static function dataDir(): string
    {
        // 返回 html/data/ 目录（与前端共享数据）
        $path = dirname(__TYPECHO_ROOT_DIR__) . '/data';
        return is_dir($path) ? realpath($path) : $path;
    }
}
```

**关键约定：**
- `addPanel(4, ...)` 表示注册到"管理"分类下
- `dataDir()` 返回 `html/data/` 目录，与前端 API 共享相同数据文件
- 所有管理面板读取/写入的都是 `data/` 下的 JSON 文件

---

## 二、数据流模型

```
管理后台 (config.php)
  → 表单 POST 提交
    → PHP 处理上传文件 + 写入 JSON
      → data/config/config.json (更新)
      → data/avatar/avatar.* / frame.* (上传)
      → data/bg/bg.* (上传)
      → data/skills/skills.json (CRUD)
      → data/announcements/announcements.json (CRUD)
      → data/treasure/items.json (CRUD)
      → data/gallery/<slug>/* (CRUD)
      → data/sites/<slug>/info.json (CRUD)
      → data/links/<slug>/info.json (CRUD)
      → data/notes/*.json (CRUD)
```

**所有面板的通用模板：**

```php
// 1. 获取数据目录
$dataDir = \TypechoPlugin\HomepageAdmin\Plugin::dataDir();

// 2. POST 处理
if ($request->isPost()) {
    $security->protect();
    // ... 处理数据
    \Widget\Notice::alloc()->set(_t('已保存'), 'success');
    $response->goBack();
}

// 3. 读取现有数据
$config = json_decode(file_get_contents($configFile), true);

// 4. 渲染后台页面
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'header.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'menu.php';
// ... HTML 表单
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'footer.php';
```

---

## 三、扩展指南

### 场景 1：添加新的配置字段

假设你想在后台「主页配置」里加一个 "自定义脚本 URL" 字段。

**步骤 1：修改 config.json 默认值**

编辑 `html/api/get-config.php`，在 `$default` 数组中添加：

```php
'customScriptUrl' => '',
```

**步骤 2：修改后台保存逻辑**

编辑 `html/typecho/usr/plugins/HomepageAdmin/config.php`，在 `$fields` 数组中添加：

```php
$fields = [
    // ... 原有字段
    'customScriptUrl',
];
```

**步骤 3：添加后台 UI**

在 config.php 的 HTML 表单中添加：

```html
<label class="typecho-label" for="customScriptUrl">自定义脚本 URL</label>
<input type="text" id="customScriptUrl" name="customScriptUrl" class="text w-100"
       value="<?php echo htmlspecialchars($config['customScriptUrl']); ?>">
```

**步骤 4：前端使用**

在 `script.js` 的 `applyConfig()` 中读取并使用：

```javascript
if (cfg.customScriptUrl) {
  var s = document.createElement("script");
  s.src = cfg.customScriptUrl;
  document.head.appendChild(s);
}
```

### 场景 2：添加新的管理面板

假设你想添加一个 "友链管理" 面板。

**步骤 1：创建数据文件**

`html/data/friends/friends.json`：

```json
[
  {"name": "示例博客", "url": "https://example.com", "desc": "一个示例站点"}
]
```

**步骤 2：创建 API 端点**

`html/api/get-friends.php`：

```php
<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$file = __DIR__ . '/../data/friends/friends.json';
echo file_exists($file) ? file_get_contents($file) : '[]';
```

**步骤 3：创建管理面板**

`html/typecho/usr/plugins/HomepageAdmin/friends.php`：

```php
<?php
$dataDir = \TypechoPlugin\HomepageAdmin\Plugin::dataDir();
$file = $dataDir . '/friends/friends.json';
$currentUrl = $request->getRequestUrl();
$token = $security->getToken($currentUrl);

if ($request->isPost()) {
    $security->protect();
    // 处理 CRUD...
    \Widget\Notice::alloc()->set(_t('已保存'), 'success');
    $response->goBack();
}

include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'header.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'menu.php';
?>
<!-- HTML 表单 -->
<?php
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'footer.php';
```

**步骤 4：注册面板**

在 `Plugin.php` 的 `activate()` 中添加：

```php
\Utils\Helper::addPanel(4, 'HomepageAdmin/friends.php', '友链管理', '管理友情链接', 'administrator');
```

**步骤 5：前端使用**

在 `index.html` 中调用：

```javascript
fetch("./api/get-friends.php")
  .then(r => r.json())
  .then(data => { /* 渲染友链 */ });
```

### 场景 3：添加新的子页面

假设你想添加一个 "项目" 页面。

1. 创建 `html/projects/index.html`
2. 在 `<head>` 引入全站主题加载器（一行即可，无需复制长脚本）：
   ```html
   <script src="../static/js/theme.js" data-title-suffix="项目"></script>
   ```
   > `data-title-suffix` 可选，会拼成「站点标题 - 项目」。
3. 创建 `html/api/get-projects.php` API
4. 创建 `html/data/projects/projects.json` 数据文件
5. 更新 `data/config/config.json` 中的站点卡片链接

**说明：** 主题相关逻辑（标题、favicon、背景、配色、皮肤、圆角、字体、自定义 CSS/Head）
已全部收敛到 `static/js/theme.js`，新页面**只需引入该脚本一行**，
它会自动推导站点根路径并应用全部后台设置。修改主题逻辑时只需改这一处。

> 新页面还需在 `<head>` 里引入 `static/css/skins.css`（放在 `root.css` **之后**），
> 否则该页会忽略皮肤、只显示基础样式。

---

## 四、后台设置页的界面约定

> 「外观与主题」分组下现在是 **界面布局 / 界面风格 / 背景设置 / 主题与样式** 四个区块。
> 其中「界面布局」复用「界面风格」的 `.skin-grid` / `.skin-card` 卡片样式，
> 只把预览图从色卡（`.skin-prev-card`）换成结构线框图（`.ly-wire-*`）。
> 新增布局时，`$layoutOptions` 里每条要给出 `wire`＝线框图方块数量，
> 并在同文件的 `<style>` 里补一段 `#homepage-config-form .ly-wire-<key>` 声明网格位置。

后台设置页 `config.php` 经过 v1.2 重做，新增设置项时请遵循：

1. **补齐 CSS 变量**：`typecho/admin/css/style.css` 是压缩的单行文件、颜色全部写死，
   **没有定义** `--bg` / `--border` / `--primary` / `--text` / `--gray`。
   插件必须在自己的 `<style>` 里补齐这五个变量（当前在 `#homepage-config-form` 作用域内声明），
   否则 `background: var(--bg)`、`border: 1px solid var(--border)` 这类写法会**静默失效**（卡片变透明）。
2. **分区分组**：14 个 `.section-card` 按 5 个 `.hp-group-head` 组组织，带 `id` 锚点：

   | 组 | 锚点 | 包含区块 |
   |----|------|----------|
   | 基础信息 | `#g-basic` | 基本信息 / 个人介绍 / 头像与显示控制 |
   | 首页内容 | `#g-home` | 语录与 API / 站点卡片 / 公告管理 / 技能管理 |
   | 外观与主题 | `#g-look` | **界面风格** / 背景设置 / 主题与样式 |
   | 数据管理 | `#g-data` | 左侧站点 / 相册管理 / 百宝箱 / 百宝箱装饰 |
   | 高级 | `#g-adv` | 高级设置（自定义 Head / 自定义 CSS） |

3. **导航与保存条**：`.hp-nav` 置顶吸顶（`IntersectionObserver` 高亮当前组），
   `.hp-savebar` 底部吸底。新增分组时需同步往 `.hp-nav` 加锚点链接。
4. **注意区分两种保存按钮**：「公告编辑」区块里那个内联的「保存修改」是它自己的表单提交按钮，
   **不是**页面级保存，别误删。
5. **同步四处**：新增一套皮肤要在 `skins.css`、`theme.js`、插件 `config.php` 的 `$skinOptions`、
   `login.php` 的 `$_skinWhitelist`/`$_skinDefs` 同时登记。

---

## 五、文件上传约定

| 上传类型 | 存储目录 | 文件名规则 | 支持格式 |
|---------|---------|-----------|---------|
| 头像 | `data/avatar/` | `avatar.*` | png,jpg,jpeg,webp,svg,gif |
| 头像框 | `data/avatar/` | `frame.*` | png,jpg,jpeg,webp,svg,gif |
| 背景图 | `data/bg/` | `bg.*` | jpg,jpeg,png,webp,gif |
| 站点图标 | `data/sites/<slug>/` | `icon.*` / `favicon.ico` | svg,png,ico,jpg,jpeg,webp |
| 社交图标 | `data/links/<slug>/` | `icon.svg` | svg |
| 技能图标 | `data/skills/icons/` | `<id>.*` | svg,png,jpg,jpeg,webp,gif |
| 相册照片 | `data/gallery/<slug>/` | 时间戳命名 | jpg,jpeg,png,webp,gif |
| 装饰图片 | `data/treasure/deco/<slot>/` | 原始文件名 | png,jpg,jpeg,webp,svg,gif,ico |

---

## 六、Typecho 集成说明

### 博客前端模板

博客页面 (`html/blog/*.php`) 直接引入 Typecho 的数据库：

```php
require_once dirname(__DIR__) . '/typecho/config.inc.php';
use Typecho\Db;
$db = Db::get();
```

**关键数据库表：**
- `typecho_contents` — 文章/页面
- `typecho_metas` — 分类/标签
- `typecho_relationships` — 文章与分类/标签的关联
- `typecho_comments` — 评论
- `typecho_options` — 站点设置

### 博客路由结构

| 路径 | 模板 | 说明 |
|------|------|------|
| `blog/` | `index.php` | 文章列表（分页） |
| `blog/post.php?cid=N` | `post.php` | 文章详情 |
| `blog/category.php/<slug>` | `category.php` | 分类页 |
| `blog/tag.php/<slug>` | `tag.php` | 标签页 |
| `blog/archive.php/<year>/<month>` | `archive.php` | 归档页 |
| `blog/search.php?q=` | `search.php` | 搜索 |
| `blog/feed.php` | `feed.php` | RSS 订阅 |
| `blog/404.php` | `404.php` | 404 页面 |

---

## 七、开发注意事项

1. **安全性**：所有 POST 请求必须调用 `$security->protect()` 防止 CSRF
2. **路径处理**：始终使用 `Plugin::dataDir()` 获取数据目录，不硬编码路径
3. **文件上传**：
   - 上传前删除旧文件（避免残留）
   - 验证文件扩展名白名单
   - SAN 文件名中的危险字符
4. **默认值**：每个 API 和后台配置都要有完整的默认值，防止 JSON 文件缺失时报错
5. **缓存**：外部 API（GitHub、Bilibili）必须做本地缓存，避免请求频率限制
6. **错误降级**：外部 API 请求失败时应返回缓存或默认值，不阻塞页面
7. **SQLite 数据库**：`html/typecho/usr/typecho.db`，默认账号 `admin / admin123`
8. **Typecho 后台页面模板**：使用 `header.php` / `menu.php` / `page-title.php` / `footer.php` / `common-js.php` / `form-js.php` / `copyright.php` 保持风格一致
