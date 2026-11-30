# 动态壁纸引擎（Wallpaper Engine）

> 暗色：WebGL 粒子黑洞　｜　亮色：WebGL 焦散光斑（水墨作为备选场景保留）。
> 零依赖、零构建、原生 WebGL1 + `requestAnimationFrame`。
> 引擎与场景分离：`engine.js` 只管生命周期（含按明暗挑场景），`scenes/*.js` 只管画什么。

## 一、先看效果

- 暗色黑洞：`http://127.0.0.1:8080/?theme=Dark`（宽 ≥ 1024 才显示）
- 亮色焦散：`http://127.0.0.1:8080/?theme=Light`
- 临时关闭：`?wp=off`　强制开启：`?wp=on`　强制指定场景：`?wp=caustics` / `?wp=ink` / `?wp=blackhole`
- 调存在感：`?wpIntensity=0.4`（很淡）/ `0.85`（更明显）。默认 `0.65` 即各场景的标称档位
- 控制台：`Wallpaper.state` → `{ running, scene, forced, dark, quality, size, dpr, mounted }`；
  `Wallpaper.setScene('ink')` 强制指定、`Wallpaper.clearScene()` 恢复按明暗自动选择

### 黑洞（暗色）的构图

黑洞是**整页背景**，不是侧边装饰：圆心对齐内容区中心（rail 布局内容偏右时会跟着偏），
半径按内容区半宽算，让吸积盘外缘 `2.45R` 比内容区宽出一截 —— 盘的两翼从卡片左右透出来，
中心黑球与内圈被不透明卡片挡在后面。画布 `fixed`，滚动时卡片从宇宙前面滑过。
顶部标题、统计数字这些直接写在透明背景上的字不能被亮盘压住，所以圆心略偏下（`vh*0.56`）、
默认亮度也调低了。

### 焦散（亮色）的构图

灵感是「阳光穿过水波，投在米白桌面上的那几片流动光斑」。

- **不是一团雾，而是一组线**：横向波纹与纵向波纹各取**单层噪声的等值线**（在 `n≈0.5` 处得到一条
  细线），两组交叉成网，交点自然最亮 —— 这就是焦散最亮的地方。用 `fbm` 取脊只会得到一片柔光，
  那是水墨的老问题。
- **各向异性**：横线沿 x 拉长（`w.x*0.58, w.y*1.95`）、纵线反向拉伸，才有水波方向感，
  不是各向同性的细胞膜。
- **只落在几片区域**：一张低频掩码（`smoothstep(0.40, 0.68)`）把光斑收在页面 2~3 片区域，
  其余留白保持完全干净 —— 不加掩码会整屏泛白。
- **速度**：主漂移约 22 秒一个往复（`sin(t*0.285)`），细纹约 27 秒；3.5 秒内就能看出画面在变，
  比水墨（100 秒以上）快一档。
- **颜色**：核心 `(255,254,252)`、边缘暖色 `(255,248,232)`，两端明度都 ≥ 底色 245，
  所以任何 alpha 下**只会更亮**，不会把页面压暗。主题色只微调暖色方向（±0.02），
  混多了就变成一片橙色污迹。

### 水墨（亮色，备选）

`scenes/ink.js` 保留着，`?wp=ink` 或把 `sceneLight` 改回 `"ink"` 即可切回。5 团大墨迹铺在四角，
3 层 fbm 推毛边、浓核 + 断续墨边，漂移 100 秒以上，走标准 alpha 混合**减光**。
它的代价是：白底上大块模糊灰团容易被读成「没擦干净的污渍」，和纯白硬边卡片并排时更明显。

## 二、文件清单

| 文件 | 作用 |
|------|------|
| `html/static/js/wallpaper/engine.js` | 引擎：挂载 / 尺寸 / 主题 / 按明暗选场景 / 帧循环 / 降级 / 暂停 |
| `html/static/js/wallpaper/scenes/blackhole.js` | 暗色场景：粒子吸积盘 + 光子环 + 星空 + 事件视界 |
| `html/static/js/wallpaper/scenes/caustics.js` | 亮色场景：全屏片元着色器的焦散光网 |
| `html/static/js/wallpaper/scenes/ink.js` | 亮色备选：5 团淡墨晕染（不在默认链路里） |
| `html/data/config/wallpaper.json` | 配置（缺文件时用引擎内置默认值） |
| `html/wallpapers/` | 站长自己上传的视频 / HTML 壁纸（`.gitkeep` 占位） |
| `html/static/css/style.css` 末尾 | `#wp-layer` / `.wp-media` 定位与淡入 |
| `html/index.html` 末尾 | 四行 `<script>`（引擎 → 三个场景 → 原站脚本） |

目前**只在首页**引入。要给 `gallery/`、`opensource/`、`treasure/` 也启用，
在各自 HTML 末尾按同样顺序加即可（相对路径要写 `../static/...`）。

## 三、配置

`html/data/config/wallpaper.json`：

| 字段 | 当前值 | 说明 |
|------|--------|------|
| `enabled` | `true` | 总开关 |
| `scene` | `"blackhole"` | 兜底场景：没配下面两项时用 |
| `sceneDark` | `"blackhole"` | `data-theme="Dark"` 时用哪个已注册场景 |
| `sceneLight` | `"caustics"` | 亮色时用哪个已注册场景（改回 `"ink"` 就是水墨） |
| `darkOnly` | `false` | 设回 `true` = 亮色一律不跑（改版前的行为） |
| `intensity` | `0.65` | 整体存在感。各场景内部都按 `0.65` 归一化成 `k=1`，所以同一个值在明暗下都是标称档。`?wpIntensity=0.4` 很淡，`0.85` 更明显 |
| `density` | `1` | 粒子密度倍率（只对黑洞有效，其余是整屏 shader） |
| `minWidth` | `1024` | 视口窄于此值直接不创建画布 |
| `maxDpr` | `1.5` | 渲染像素比上限（省 GPU） |
| `fpsFloor` | `38` | 连续两秒低于此帧率就降档 |

优先级：**`?wp=` / `setScene()` 手动指定 > `sceneDark`/`sceneLight` 按主题 > `scene` 兜底**。
指向的场景没注册时不会报错，只是不挂载画布。

### 自定义壁纸（视频 / HTML，2026-11-30 新增，明暗分文件 2026-11-30）

不想用内置场景时，可以把一段视频或一个整页 HTML 当背景。文件放 `html/wallpapers/`，
后台「动态壁纸」卡片里拖进去就行（走 `hp_upload_wallpaper=1`，不用登服务器）。

字段（同样在 `wallpaper.json`，后台保存时会同步写回）：

| 字段 | 默认 | 说明 |
|------|------|------|
| `source` | `"default"` | `default` = 内置场景；`custom` = 用上传的文件 |
| `customType` | `"video"` | `video` / `html`。**明暗两边的文件必须同一类型** |
| `customFileDark` | `""` | 暗色主题专用文件 |
| `customFileLight` | `""` | 亮色主题专用文件 |
| `customFile` | `""` | 通用文件：哪一侧留空就回落到它 |
| `customDir` | `"./wallpapers/"` | 文件目录，配置里只存文件名 |

**取值顺序**：`本侧专用 → 通用 → 另一侧`，逐个往下找，跳过已判定用不了的文件。
所以三种写法都成立：

- 只填 `customFile` → 明暗共用一张，切主题**不重建**（视频不会黑一下）；
- 只填 `customFileDark` → 暗色用自己的，亮色回落通用 / 内置场景；
- 明暗各填一张 → 切主题换文件（iframe/video 会重建一次）。

**失败链**：文件被删或名字打错 → `HEAD` 探测发现取不到 → 记进 `badFile` 跳过它 →
尝试下一个候选 → 全都没有就落回内置场景。不会留一块 404 白板。
`<video>` 自己的 `error` 事件同样接进这条链。

**两个必须知道的点：**

1. **自定义壁纸不跑帧循环、不降档、不受 `minWidth` 限制**。视频和网页自己会动，
   手机上也应该能看到，所以窄屏不拦。
2. **HTML 壁纸走 `<iframe sandbox="allow-scripts allow-same-origin allow-popups">`**。
   保留 `allow-same-origin` 是为了让上传的页面能取同目录的贴图（p5 / three 这类）；
   代价是它和主站同源。**只有站长能上传**，按可信内容处理；要做公开上传就把这个值删掉。

### 毛玻璃遮罩（暗色专用，2026-11-08 新增）

暗色下黑洞的亮环会穿过正文（`sites` 标题、热力图下方说明都被压过），文字读起来费劲。
这里给画布加一层「模糊 + 半透明底色」，把高频高光抹平、整体压回暗部。

**配置在 `html/data/config/config.json`**（后台「背景设置」最下方的同名区块）：

| 字段 | 默认 | 说明 |
|------|------|------|
| `wpScrim` | `'1'` | `'1'` 开 / 留空或 `'0'` 关 |
| `wpScrimBlur` | `'20'` | 模糊半径 px，上限 60。留空 = 20 |
| `wpScrimOpacity` | `'0.45'` | 遮罩浓度 0–0.9，留空 = 0.35。越大背景越暗 |

CSS 落在 `style.css` 的壁纸段末尾，两个规则：

```css
html[data-theme="Dark"].wp-scrim #wp-layer canvas { filter: blur(20px); transform: scale(1.09) }
html[data-theme="Dark"].wp-scrim #wp-layer::after { background: color-mix(in srgb, var(--main_bg_color) 45%, transparent) }
```

**三个必须知道的点：**

1. **不能用 `backdrop-filter`。** `#wp-layer` 是 `z-index:-1` + `contain:paint`，
   它能"看到"的背景只有 `body::before` 那层纯色，模糊它等于什么都没做。
   所以要模糊的是**画布自己**（`filter` 加在 canvas 上）。
2. **必须同时 scale 放大。** `blur` 会让画布四周像素与透明混合 → 边缘发淡露出底色。
   放大倍数由 `theme.js` 按 `1 + blur × 0.0045` 算（20px → 1.09），再靠 `overflow:hidden` 裁掉溢出。
3. **只对 `data-theme="Dark"` 生效。** 亮色（焦散）本来就柔和，不需要；选择器里写死，
   切明暗不用重跑 `apply()`。

**边界行为**：没开壁纸 / 视口 < `minWidth` / WebGL 不可用时 `#wp-layer` 压根不存在，
`::after` 也不会生成，不会出现"纯色盖住背景图"。四套皮肤都测过（classic / paper / nocturne / brutalist），
遮罩色跟 `--main_bg_color` 走，不会串色。

**性能**：`filter` 是每帧 GPU 后处理。blur 越大越吃显卡，60px 在 4K 屏上可能掉帧；
真觉得卡就把 `wpScrimBlur` 降到 12–16。

## 四、什么时候不跑 / 什么时候换场景

引擎自己判断，不需要手动关：

- `?wp=off`、视口 < `minWidth`、WebGL 不可用、对应场景没注册
- `darkOnly=true` 时亮色一律不跑
- 切到后台标签页（`visibilitychange`）
- 用户设置了「减少动效」：不启动帧循环，只画一张静帧
- 掉帧降级：`quality 0 → 1`（密度 ×0.55）`→ 2`（DPR 降到 1）`→ 3`（停帧留静图）

`MutationObserver` 监听 `data-theme / data-skin / data-layout`：
只换颜色时调用场景的 `setTheme()`；**明暗变了、对应场景也变了，就销毁整层画布重建为新场景**
（两种场景的混合管线完全不同，不能只换色复用）。手动 `setScene()` 指定的场景不受主题切换影响。

## 五、亮色为什么这么设计

1. **白底能加的亮度只有 10 级**：页面底 `#f5f5f0`(245)、卡片纯白(255)。
   再多的「光」也超不过 255，所以亮色效果不能靠"更亮"，只能靠
   **对比（亮线 vs 周围极淡阴影）+ 色相（暖 vs 米白）+ 运动**。
2. **所以必须有一条很淡的暗边**：纯加亮等于「白纸打白光」，纸还是白的，看不出形状。
   真实焦散的亮线两侧本来就有被抽走光的暗区，这里按同样位置取一条窄带
   （`shadeA = shade * 0.17 * uOpacity`，暖中性灰 `(194,190,182)`）。
   实测背景最深 **−5/255**（p10 = −4.7，暗过 10 级的只占 4%），比水墨的 −26 浅一个量级，
   读作「阴影」而不是「污渍」。想彻底不要暗边，把 `shadeA` 那行的系数改成 `0` 即可。
3. **图案要有方向、要密**：`uScale=7` 时一格约 140px（按视高 1000），横纵各向异性拉开后形成
   100~350px 的波纹带；再稀就成了"几团雾"，再密就是屏幕噪点。
4. **动得要比水墨快**：水墨漂移 100 秒以上几乎静止，用户反馈「看不出在动」；
   焦散主漂移 22 秒、细纹 27 秒，3.5 秒内 34% 的像素就有可见变化。

⚠ **两个场景的混合管线不能混用**（详见第七节第 7 条）。

## 六、加一个新场景

```js
Wallpaper.register('stars', function (ctx) {
  // ctx: { canvas, gl, width, height, dpr, density, intensity,
  //        theme:{dark,accent,bg,skin,layout}, content:{left,right,width} }
  return {
    ready: true,                              // false = 先不淡入
    resize: function (w, h, dpr, density, content) {},
    setTheme: function (theme, content) {},
    frame: function (t, dt) { /* 画一帧 */ },
    dispose: function () {}                   // 删 buffer / program
  };
});
```

把文件放在 `html/static/js/wallpaper/scenes/` 下，在页面里引擎之后引入，
再把 `wallpaper.json` 的 `sceneDark` 或 `sceneLight` 改成新名字即可。引擎不认识任何具体场景。

## 七、实现约束（改之前请先看，都是踩过的坑）

1. **绝不参与布局**：`#wp-layer` 是 `position:fixed; z-index:-1; pointer-events:none`。
   它与 `body::before`（背景图遮罩，也是 -1）同级，靠 DOM 顺序画在其上、正文之下。
2. **画布是预乘 alpha**：`getContext` 必须 `premultipliedAlpha: true`。
3. **CSS 淡入可能不推进**：无头浏览器 / 部分省电模式不会推进 CSS transition，
   画布会永远停在 `opacity:0`。引擎的 `ensureVisible()` 在 1.5 秒后实测一次，
   没淡入就先关掉 `transition` 再直接写 `opacity:1`。
4. **黑球必须是圆**：盘面倾斜后内缘在上下方向被压到约 `0.5R`，
   会伸进事件视界把黑球「咬」成不规则多边形。顶点着色器里按粒子到洞心的
   **真实屏幕距离**做 `smoothstep(0.86, 1.14, d)` 淡出。
5. **主题色必须求值**：`--theme_c` 可能是 `color-mix()` 表达式，
   直接读 `getPropertyValue` 拿不到 rgb，用临时探针元素读 `getComputedStyle().color`。
6. **黑洞的绘制顺序**：远侧盘 → 事件视界 → 光子环 / 外晕 / 星空 → 近侧盘。
   视界夹在两层盘中间，才有「盘绕到洞后面去」的纵深感。
7. **两种混合管线不能混用**：
   - 黑洞：片元自己预乘 `vec4(col*a, a)` + `blendFuncSeparate(ONE, ONE, ONE, ONE)`（加法发光）；
   - 焦散 / 水墨：片元输出未预乘颜色 +
     `blendFuncSeparate(SRC_ALPHA, ONE_MINUS_SRC_ALPHA, ONE, ONE_MINUS_SRC_ALPHA)`（标准混合，
     由混合器完成预乘）。在白底场景里改成加法会直接把整屏烧成死白。
8. **噪声要便宜**：全屏逐像素跑多次噪声，hash 用无 `sin` 版本；
   焦散只叠两次单层 `noise`（不做 fbm 取脊）、掩码用 3 层 fbm；
   水墨把 5 团参数打包成 `vec4 uBlots[5]`，避免片元 uniform 超过低端设备下限。
9. **状态同步不用 rAF**：主题切换靠 `setTimeout(0)` 排队，某些环境不推进 rAF 也要能换场景。
10. **焦散的天花板是"整屏泛白"**：`1-|2n-1|` 的值大部分落在 0.6~1.0，
    不设 `smoothstep(0.93, 0.999)` 这种窄阈值，出来就是一层雾。
    改阈值前先想清楚：亮线宽度 ≈ 噪声格子尺寸 × 阈值跨度。

## 八、验证方式

本机 Edge 无头截图（**必须带 `--force-prefers-reduced-motion`**，
否则 CSS 淡入不推进，量到的亮度是假的）：

```bash
EDGE="/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe"
"$EDGE" --headless=new --no-sandbox --enable-unsafe-swiftshader \
  --force-prefers-reduced-motion --virtual-time-budget=6000 \
  --window-size=1920,1000 --screenshot=/f/tmp/wp-dark.png \
  "http://127.0.0.1:8080/?theme=Dark"
"$EDGE" --headless=new --no-sandbox --enable-unsafe-swiftshader \
  --force-prefers-reduced-motion --virtual-time-budget=6000 \
  --window-size=1920,1000 --screenshot=/f/tmp/wp-light.png \
  "http://127.0.0.1:8080/?theme=Light"
```

检查点：暗色截图是黑洞、`Wallpaper.state.scene === 'blackhole'`；
亮色截图有可见波纹、`scene === 'caustics'`；切换主题后两者互换、且 `mounted === true`。

**验证动画不能靠无头截图**：`--virtual-time-budget` 下 rAF 只会跑 1 帧，
两张不同 budget 的截图几乎完全相同（实测平均差 0.05）。
要测"画面确实随时间变化"，用一次性诊断页：替换 `window.Wallpaper` 捕获工厂函数 →
自建 `preserveDrawingBuffer:true` 的 canvas → 对 `frame(0)` / `frame(3.5)` / `frame(7)`
各 `readPixels` 一次比差异（实测 34% 像素变化 >1 级，22.5% >4 级）。测完删掉诊断页。

## 九、静态资源缓存与版本号（2026-11-30 新增）

`nginx-blog.conf.example` 里 `/static/` 是 `expires 30d` + `immutable`：
浏览器拿到就不再回源，**改了 JS/CSS 但 URL 不变 = 老访客永远用旧文件**。
壁纸引擎从 1.2 升到 1.3 一度就踩了这个坑（本地正常、线上还是老代码）。

解决办法是**内容指纹**，不降缓存：

```bash
python _tools/fingerprint_assets.py           # 写入（只改有变化的文件）
python _tools/fingerprint_assets.py --check   # 只检查，有差异退出码 1
```

脚本扫 `html/` 下所有 `.html` / `.php`（跳过 `html/typecho/` 和 `__diag*`），
对 `href=` / `src=` 里的 `static/(css|js)/...` 计算 md5 前 10 位，写成 `?v=<hash>`：

- 文件没动 → URL 不变 → 缓存继续命中，不会白下载；
- 文件一动 → URL 变 → 浏览器当成新资源，立刻重新取。

**只改属性，不改注释**：脚本的正则要求前面有 `href=` 或 `src=`，
文档注释里「`static/js/theme.js` 会往 html 注入变量」这类叙述不会被误加 `?v=`。

`deploy.ps1` 打包前会自动跑一遍（步骤 1.5/5），没装 python 时会警告并跳过。
Typecho 后台的 `AdminSkin` 插件注入 `root.css` / `skins.css` 时用的是 `filemtime()`，
因为那两个 URL 是 PHP 拼的，脚本扫不到。
