/* ==========================================================================
   动态壁纸引擎 Wallpaper Engine
   --------------------------------------------------------------------------
   设计目标：
   1. 零依赖、零构建 —— 只用原生 WebGL1 + requestAnimationFrame，不引 three.js。
      项目里所有第三方库都必须本地化（CDN 在部分网络下直接不通），
      为一个背景层塞 600KB 的 3D 引擎不划算。
   2. 场景可插拔 —— 通过 Wallpaper.register('名字', 工厂函数) 注册。
      引擎不认识具体场景，只负责：挂载、尺寸、主题、帧循环、降级、暂停。
   3. 绝不参与布局 —— 只是一个 position:fixed / z-index:-1 / pointer-events:none
      的 canvas，对四套布局零影响。
   4. 明暗各有各的场景 —— 暗色走黑洞、亮色走水墨；主题一变自动换场景。
      有代价意识：窄屏不跑、后台标签页不跑、用户要求减少动效时只画一帧静态图、
      掉帧自动降档；把 darkOnly 设回 true 就是老的「亮色一律不跑」行为。

   用法：
     Wallpaper.register('xxx', function (ctx) { return { ... } });
     Wallpaper.setScene('xxx');   Wallpaper.enable();   Wallpaper.disable();
   配置：html/data/config/wallpaper.json（缺文件时用内置默认值）

   两种来源（配置项 source）：
     · default —— 上面的 WebGL 场景，暗色黑洞 / 亮色焦散，默认值；
     · custom  —— 站长在后台传的视频或 HTML 页面，文件放在 html/wallpapers/。
       视频走 <video muted loop playsinline>，HTML 走 sandbox iframe，
       两者都只是 #wp-layer 的子元素、铺满视口，不参与布局、不跑帧循环。
       暗色和亮色可以各挂一个文件（customFileDark / customFileLight），
       切主题时换文件；任一侧留空就回落到通用的 customFile。
       文件缺失或解码失败会自动退回默认场景，不会留一块空背景。
   ========================================================================== */
(function (window, document) {
  'use strict';

  var CONFIG_URL = './data/config/wallpaper.json';

  var DEFAULTS = {
    enabled: true,          // 总开关
    scene: 'blackhole',     // 兜底场景：没配 sceneDark / sceneLight 时用
    sceneDark: 'blackhole', // 暗色主题用哪个场景
    sceneLight: 'ink',      // 亮色主题用哪个场景
    darkOnly: false,        // true = 亮色一律不跑（保留老行为）
    intensity: 1,           // 场景亮度/存在感，0.3 ~ 2
    density: 1,             // 粒子密度倍率，0.3 ~ 2
    minWidth: 1024,         // 视口窄于此值直接不跑（省电，也因为没有留白可放）
    maxDpr: 1.5,            // 渲染像素比上限
    fpsFloor: 38,           // 连续低于此帧率就降档

    /* ---- 自定义壁纸（后台「动态壁纸」） ----------------------------------
       source = default：走上面的 WebGL 场景（老行为，默认值不变）。
       source = custom ：忽略场景，改挂一个 <video> 或 <iframe>。
       三个文件名都是「纯文件名」，目录固定 customDir，避免配置里出现 ../：
         customFileDark  暗色主题专用
         customFileLight 亮色主题专用
         customFile      通用，某一侧留空时就回落到它（老配置只有这一项）
       所以明暗可以各用一张，也可以共用一张。 */
    source: 'default',      // default | custom
    customType: 'video',    // custom 时生效：video | html
    customFile: '',         // 通用文件（明暗都没单独设置时用它）
    customFileDark: '',     // 暗色专用
    customFileLight: '',    // 亮色专用
    customDir: './wallpapers/'
  };

  var scenes = {};   // name -> factory
  var hooks = [];    // 配置加载完的回调

  var S = {
    cfg: null,
    name: null,        // 当前实际挂载的场景名
    inst: null,        // 场景实例
    media: null,       // 自定义壁纸句柄（video / iframe）
    visEl: null,       // 当前负责渐显的元素（canvas 或 video/iframe）
    forced: null,      // URL / setScene 手动指定的场景，优先于明暗选择
    layer: null,
    canvas: null,
    gl: null,
    scene: null,       // 场景名（同 name，保留语义）
    w: 0, h: 0, dpr: 1,
    raf: 0,
    last: 0,
    running: false,
    quality: 0,        // 0 原画 1 降密度 2 降像素 3 静态
    frames: 0,
    fpsAcc: 0,
    fpsBad: 0,
    themeSig: '',
    disposed: true
  };

  /* ---------------------------------------------------------------- 工具 */

  function log() {
    if (window.console && window.console.debug) {
      var a = Array.prototype.slice.call(arguments);
      a.unshift('[壁纸]');
      console.debug.apply(console, a);
    }
  }

  function query(name) {
    var m = new RegExp('[?&]' + name + '=([^&#]*)').exec(window.location.search);
    return m ? decodeURIComponent(m[1]) : null;
  }

  function now() { return window.performance && performance.now ? performance.now() : Date.now(); }

  function reduceMotion() {
    return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function isDark() {
    return document.documentElement.getAttribute('data-theme') === 'Dark';
  }

  /* 属性变化 → 重新同步，是一次性的低频任务，不要挂到帧循环上：
     某些环境（无头浏览器、后台 iframe、省电模式）不推进 requestAnimationFrame，
     用 rAF 排队会让「暗→亮换场景」这类同步永远不执行。
     帧循环本身仍用 rAF，这里只是状态同步。 */
  function defer(fn) {
    window.setTimeout(fn, 0);
  }

  function px(v, d) {
    var n = parseFloat(v);
    return isNaN(n) ? d : n;
  }

  /* 当前该用哪个场景：手动指定的最优先，其次按明暗选，最后回落到通用 scene。
     场景没注册时 desired() 会返回 off —— 不报错、不留空画布。 */
  function sceneFor() {
    var cfg = S.cfg || DEFAULTS;
    if (S.forced) return S.forced;
    return (isDark() ? cfg.sceneDark : cfg.sceneLight) || cfg.scene || DEFAULTS.scene;
  }

  /* 当前主题该用哪个文件：本侧专用 → 通用 → 另一侧，逐个往下找，
     跳过已经判定用不了的文件（见 badFile）。
     这样「只配一张」和「明暗各一张」都能表达；某一侧的文件删了，
     也只是那一侧换成别的东西，不会整块背景直接消失。 */
  var badFile = {};

  function fileFor() {
    var cfg = S.cfg || DEFAULTS;
    var list = isDark()
      ? [cfg.customFileDark, cfg.customFile, cfg.customFileLight]
      : [cfg.customFileLight, cfg.customFile, cfg.customFileDark];
    for (var i = 0; i < list.length; i++) {
      var f = String(list[i] || '');
      if (f && !badFile[f]) return f;
    }
    return '';
  }

  /* 是否走「自定义壁纸」分支。file 为空就当没配，回落到内置场景，
     免得后台切了来源却没选文件时整块背景直接消失。
     ?wp=xxx 强制指定场景时也让位，方便临时排查。 */
  function isCustom() {
    var cfg = S.cfg || DEFAULTS;
    if (S.forced) return false;
    return cfg.source === 'custom' && !!fileFor();
  }

  function customType() {
    var cfg = S.cfg || DEFAULTS;
    return cfg.customType === 'html' ? 'html' : 'video';
  }

  /* 只拼目录 + 文件名，且对文件名做一次编码；
     用 encodeURIComponent 而不是直接拼，是为了兼容中文/空格文件名。 */
  function customURL() {
    var cfg = S.cfg || DEFAULTS;
    var dir = cfg.customDir || './wallpapers/';
    if (dir.charAt(dir.length - 1) !== '/') dir += '/';
    return dir + encodeURIComponent(String(fileFor()));
  }

  /* 把 CSS 变量解析成 rgb()：--theme_c 可能是 hex、rgb()、color-mix()，
     直接读 getPropertyValue 拿到的可能是未求值的表达式，用探针元素求值最稳。 */
  function readVarColor(expr) {
    var probe = document.createElement('span');
    probe.setAttribute('style',
      'position:absolute;left:-9999px;top:0;width:0;height:0;color:' + expr);
    document.body.appendChild(probe);
    var c = window.getComputedStyle(probe).color || '';
    document.body.removeChild(probe);
    var m = /rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)/.exec(c);
    if (!m) return null;
    return [ +m[1] / 255, +m[2] / 255, +m[3] / 255 ];
  }

  function themeInfo() {
    var cs = window.getComputedStyle(document.documentElement);
    var accent = readVarColor('var(--theme_c)') || [0.91, 0.52, 0.37];
    var bg = readVarColor('var(--main_bg_color)') || [0.07, 0.07, 0.07];
    return {
      dark: isDark(),
      accent: accent,
      bg: bg,
      skin: document.documentElement.getAttribute('data-skin') || 'classic',
      layout: document.documentElement.getAttribute('data-layout') || 'default'
    };
  }

  /* ---------------------------------------------------------------- 配置 */

  function loadConfig() {
    var base = {};
    for (var k in DEFAULTS) if (Object.prototype.hasOwnProperty.call(DEFAULTS, k)) base[k] = DEFAULTS[k];

    var p = window.fetch
      ? window.fetch(CONFIG_URL, { cache: 'no-cache' }).then(function (r) {
          return r.ok ? r.json() : {};
        }).catch(function () { return {}; })
      : Promise.resolve({});

    return p.then(function (raw) {
      var cfg = base;
      if (raw && typeof raw === 'object') {
        for (var key in raw) {
          if (Object.prototype.hasOwnProperty.call(raw, key) && raw[key] !== '' && raw[key] !== null) {
            cfg[key] = raw[key];
          }
        }
      }
      // URL 覆盖：?wp=off / ?wp=blackhole / ?wp=ink / ?wp=on
      var q = query('wp');
      if (q === 'off' || q === '0' || q === 'none') cfg.enabled = false;
      else if (q === 'on' || q === '1') cfg.enabled = true;
      else if (q) { cfg.enabled = true; cfg.scene = q; S.forced = q; }
      // ?wpIntensity=
      var qi = query('wpIntensity');
      if (qi !== null) cfg.intensity = px(qi, cfg.intensity);

      S.cfg = cfg;
      return cfg;
    });
  }

  /* ---------------------------------------------------------------- 挂载 */

  function createLayer() {
    var layer = document.createElement('div');
    layer.id = 'wp-layer';
    layer.setAttribute('aria-hidden', 'true');
    // 放在 body 最前面：与 body::before（z-index:-1）同级，DOM 顺序在它之后
    // → 画在背景图/遮罩之上、所有正文之下。
    document.body.insertBefore(layer, document.body.firstChild);
    S.layer = layer;
    return layer;
  }

  function createCanvas() {
    var layer = createLayer();
    var canvas = document.createElement('canvas');
    canvas.id = 'wp-canvas';
    layer.appendChild(canvas);
    S.canvas = canvas;
    S.visEl = canvas;
    return canvas;
  }

  function sizeOf() {
    var w = window.innerWidth || document.documentElement.clientWidth;
    var h = window.innerHeight || document.documentElement.clientHeight;
    return { w: w, h: h };
  }

  function dprFor(quality) {
    var cap = quality >= 2 ? 1 : px(S.cfg.maxDpr, 1.5);
    return Math.min(window.devicePixelRatio || 1, cap);
  }

  function densityFor(quality) {
    var d = px(S.cfg.density, 1);
    if (quality >= 1) d *= 0.55;
    return Math.max(0.25, Math.min(2, d));
  }

  function measureContent() {
    // 场景需要知道"内容区占了多少、两侧还能露出多少"
    var main = document.querySelector('.zyyo-main');
    if (!main) return null;
    var r = main.getBoundingClientRect();
    var vw = window.innerWidth;
    return {
      left: r.left,
      right: vw - r.right,
      width: r.width
    };
  }

  function build() {
    if (isCustom()) return buildMedia();
    return buildScene();
  }

  /* ---- 自定义壁纸：<video> / <iframe> ----------------------------------
     刻意不复用 WebGL 那套：视频和网页自己会动，不需要帧循环，也不需要
     密度/DPR/降档这些参数。画布完全不存在，省掉一层合成。
     两者都只是 #wp-layer 的子元素，铺满视口、object-fit: cover，
     对布局、滚动、主题切换没有影响。 */
  function buildMedia() {
    var type = customType();
    var layer = createLayer();
    var el;
    var failed = false;

    if (type === 'html') {
      el = document.createElement('iframe');
      el.className = 'wp-media';
      /* sandbox 必须保留：上传的是「整页 HTML」，和主站同源就能摸到父页面。
         allow-scripts 让它自己的动画脚本能跑；allow-same-origin 是为了让它
         能取同目录的贴图/字体（p5、three 这类离线上传的页面需要）。
         因为只有站长能上传，这里按「可信内容」处理；公开站请把 allow-same-origin 去掉。 */
      el.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-popups');
      el.setAttribute('scrolling', 'no');
      el.setAttribute('tabindex', '-1');
      el.setAttribute('referrerpolicy', 'no-referrer');
      el.setAttribute('title', '');
      el.src = customURL();
    } else {
      el = document.createElement('video');
      el.className = 'wp-media';
      // muted + playsinline 是移动端/Chrome 自动播放的硬性前提，少一个就黑屏
      el.muted = true;
      el.defaultMuted = true;
      el.loop = true;
      el.autoplay = true;
      el.playsInline = true;
      el.setAttribute('muted', '');
      el.setAttribute('playsinline', '');
      el.setAttribute('webkit-playsinline', '');
      el.setAttribute('preload', 'auto');
      el.setAttribute('disablepictureinpicture', '');
      el.setAttribute('aria-hidden', 'true');
      el.addEventListener('error', function () { failed = true; mediaFail(); }, false);
      el.src = customURL();
    }

    layer.appendChild(el);
    var szm = sizeOf();
    S.w = szm.w; S.h = szm.h; S.dpr = window.devicePixelRatio || 1;    S.media = {
      el: el,
      type: type,
      file: fileFor(),   // 记下挂的是哪个文件，明暗切换时才知道要不要换
      failed: function () { return failed; },
      play: function () {
        if (type !== 'video') return;
        if (document.hidden || reduceMotion()) return;
        var p = el.play();
        if (p && p.catch) p.catch(function () { /* 自动播放被拦，留静帧 */ });
      },
      pause: function () {
        if (type !== 'video') return;
        try { el.pause(); } catch (e) {}
      },
      dispose: function () {
        if (type === 'video') {
          try { el.pause(); } catch (e) {}
          el.removeAttribute('src');
        } else {
          // 光 removeChild 不会立刻停掉 iframe 里的动画，先导航到空白页
          try { el.src = 'about:blank'; } catch (e) {}
        }
        if (el.parentNode) el.parentNode.removeChild(el);
      }
    };
    S.visEl = el;
    S.name = 'custom:' + type;
    S.scene = 'custom';
    S.disposed = false;

    /* 文件可能已经被删了，或者名字打错了。视频有自己的 error 事件兜底，
       iframe 没有 —— 404 的页面它照样算 load 成功，屏幕上就是一块白板。
       所以统一再探一次，取不到就退回内置场景。 */
    checkExists();

    defer(function () {
      if (!S.layer) return;
      S.layer.classList.add('is-on');
      if (S.media) S.media.play();
    });
    return true;
  }

  /* 自定义壁纸用不了时换下一个候选；候选全废了 fileFor() 会返回空，
     isCustom() 随之变假，build() 自然落到内置场景 —— 不会死循环，
     因为 badFile 只增不减，可选项是有限的。 */
  function mediaFail() {
    var cur = fileFor();
    if (cur && badFile[cur]) return;   // 这个文件已经判过，别再来回重建
    if (cur) {
      badFile[cur] = true;
      log('壁纸文件用不了，跳过：' + cur);
    }
    dispose();
    if (!build()) return;
    if (S.layer) S.layer.classList.add('is-on');
    ensureVisible();
    if (S.inst && !reduceMotion() && !document.hidden) startLoop();
  }

  /* 探一下文件在不在。同一个 URL 只探一次 —— 来回切明暗不该反复发请求。
     探测本身失败（断网、被扩展拦）不算文件缺失，交给 <video> 的 error 事件，
     否则网络抖一下就会把好好的自定义壁纸踢回默认场景。 */
  var probed = {};
  function checkExists() {
    var url = customURL();
    if (!window.fetch || probed[url]) return;
    probed[url] = true;
    window.fetch(url, { method: 'HEAD', cache: 'no-store' }).then(function (r) {
      if (!r.ok) { log('壁纸文件取不到：' + url); mediaFail(); }
    }).catch(function () {});
  }

  function buildScene() {
    var cfg = S.cfg;
    var name = sceneFor();
    var factory = scenes[name];
    if (!factory) { log('场景未注册：' + name); return false; }

    var canvas = createCanvas();
    var opts = {
      alpha: true,
      premultipliedAlpha: true,   // 加法混合累加出来的是预乘色，必须声明预乘，否则合成时会被再乘一次 alpha
      antialias: false,
      depth: false,
      stencil: false,
      preserveDrawingBuffer: false,
      powerPreference: 'low-power'
    };
    var gl = canvas.getContext('webgl', opts) || canvas.getContext('experimental-webgl', opts);
    if (!gl) {
      log('WebGL 不可用，跳过壁纸');
      removeLayer();
      return false;
    }
    S.gl = gl;

    canvas.addEventListener('webglcontextlost', function (e) {
      e.preventDefault();
      log('WebGL 上下文丢失，降级为静态');
      stopLoop();
      S.quality = 3;
    }, false);

    var sz = sizeOf();
    applySize(sz.w, sz.h, true);

    var theme = themeInfo();
    S.themeSig = sig(theme);

    try {
      S.inst = factory({
        canvas: canvas,
        gl: gl,
        width: S.w,
        height: S.h,
        dpr: S.dpr,
        density: densityFor(S.quality),
        intensity: px(cfg.intensity, 1),
        theme: theme,
        content: measureContent()
      }) || null;
    } catch (e) {
      log('场景初始化失败', e);
      removeLayer();
      return false;
    }
    if (!S.inst) { removeLayer(); return false; }

    S.name = name;
    S.scene = name;
    S.disposed = false;
    if (S.inst.ready !== false) {
      defer(function () { if (S.layer) S.layer.classList.add('is-on'); });
    }
    return true;
  }

  function applySize(w, h, hard) {
    var dpr = dprFor(S.quality);
    S.w = w; S.h = h; S.dpr = dpr;
    if (!S.canvas) return;
    S.canvas.width = Math.max(1, Math.round(w * dpr));
    S.canvas.height = Math.max(1, Math.round(h * dpr));
    if (S.inst && S.inst.resize) {
      try { S.inst.resize(w, h, dpr, densityFor(S.quality), measureContent()); } catch (e) { log(e); }
    }
    if (hard && S.gl) S.gl.viewport(0, 0, S.canvas.width, S.canvas.height);
  }

  function removeLayer() {
    if (S.layer && S.layer.parentNode) S.layer.parentNode.removeChild(S.layer);
    S.layer = null;
    S.canvas = null;
    S.visEl = null;
    S.gl = null;
    S.disposed = true;
  }

  function dispose() {
    stopLoop();
    if (S.inst && S.inst.dispose) { try { S.inst.dispose(); } catch (e) { log(e); } }
    S.inst = null;
    if (S.media) { try { S.media.dispose(); } catch (e) { log(e); } }
    S.media = null;
    S.name = null;
    S.scene = null;
    removeLayer();
  }

  /* ---------------------------------------------------------------- 循环 */

  function frame(ts) {
    S.raf = window.requestAnimationFrame(frame);
    var t = (ts || now()) / 1000;
    if (!S.last) S.last = t;
    var dt = Math.min(0.1, t - S.last);
    S.last = t;

    if (S.inst && S.inst.frame) {
      try { S.inst.frame(t, dt); } catch (e) { log(e); stopLoop(); }
    }

    // 帧率统计：连续两秒低于阈值就降档
    S.frames++;
    S.fpsAcc += dt;
    if (S.fpsAcc >= 1) {
      var fps = S.frames / S.fpsAcc;
      S.frames = 0;
      S.fpsAcc = 0;
      if (fps < px(S.cfg.fpsFloor, 38)) {
        S.fpsBad++;
        if (S.fpsBad >= 2) {
          S.fpsBad = 0;
          downgrade();
        }
      } else {
        S.fpsBad = 0;
      }
    }
  }

  function downgrade() {
    if (S.quality >= 3) return;
    S.quality++;
    log('性能不足，降档到 ' + S.quality);
    if (S.quality >= 3) {
      // 最后一档：停掉动画，留一张静帧
      stopLoop();
      if (S.inst && S.inst.frame) { try { S.inst.frame(0, 0); } catch (e) {} }
      return;
    }
    rebuild();
  }

  function rebuild() {
    dispose();
    createCanvasWithBuild();
  }

  function createCanvasWithBuild() {
    build();
    if (S.inst && !reduceMotion()) startLoop();
  }

  function startLoop() {
    if (S.running) return;
    S.running = true;
    S.last = 0;
    S.frames = 0;
    S.fpsAcc = 0;
    S.raf = window.requestAnimationFrame(frame);
  }

  function stopLoop() {
    S.running = false;
    if (S.raf) window.cancelAnimationFrame(S.raf);
    S.raf = 0;
    S.last = 0;
  }

  /* ---------------------------------------------------------------- 状态 */

  function sig(t) { return t.dark + '|' + t.skin + '|' + t.layout + '|' + t.accent.join(','); }

  function desired() {
    var cfg = S.cfg;
    if (!cfg || !cfg.enabled) return 'off';
    if (cfg.darkOnly && !isDark()) return 'off';
    /* minWidth 是为了避免在窄屏上白烧 WebGL；自定义壁纸是站长主动选的，
       手机上应该照样看到，所以不受这条限制。 */
    if (isCustom()) return 'on';
    if (sizeOf().w < px(cfg.minWidth, 1024)) return 'off';
    if (!scenes[sceneFor()]) return 'off';
    return 'on';
  }

  var syncTimer = 0;
  var fadeTimer = 0;

  /* CSS 过渡在少数环境里完全不推进（无头浏览器、某些省电/兼容模式），
     画布就会永远停在 opacity:0，看起来像"壁纸没生效"。
     1.5 秒后实测一次，没淡入就直接写内联值。 */
  function ensureVisible() {
    window.clearTimeout(fadeTimer);
    fadeTimer = window.setTimeout(function () {
      var el = S.visEl;
      if (!el || !S.layer) return;
      var op = parseFloat(window.getComputedStyle(el).opacity);
      if (isNaN(op) || op < 0.99) {
        // 必须先关掉 transition：只要过渡还在，直接改 opacity 只会启动
        // 一段同样不会推进的新过渡，画面依旧是黑的。
        el.style.transition = 'none';
        el.style.opacity = '1';
      }
    }, 1500);
  }

  function sync() {
    if (!S.cfg) return;
    var want = desired();

    if (want === 'off') {
      if (S.inst || S.media || S.layer) {
        if (S.layer) S.layer.classList.remove('is-on');
        window.clearTimeout(fadeTimer);
        if (S.visEl) S.visEl.style.opacity = '';
        stopLoop();
        if (S.media) S.media.pause();
        window.clearTimeout(syncTimer);
        syncTimer = window.setTimeout(function () {
          if (desired() === 'off') dispose();
        }, 600);
      }
      return;
    }

    window.clearTimeout(syncTimer);

    var custom = isCustom();

    /* 明暗切换后如果对应的是另一个文件，先把旧的拆掉再重建。
       同一个文件就不用动 —— 视频重新加载会黑一下，很刺眼。 */
    if (custom && S.media && (S.media.file !== fileFor() || S.media.type !== customType())) {
      dispose();
    }

    if (custom ? !S.media : !S.inst) {
      if (!build()) return;
    }
    if (S.layer) S.layer.classList.add('is-on');
    ensureVisible();

    var theme = themeInfo();
    var s2 = sig(theme);

    /* 自定义壁纸只做「换文件 / 播放暂停」，不走下面按场景重建的逻辑。
       分文件后明暗可能对应两个文件，换文件已在上面 dispose 掉了。 */
    if (custom) {
      S.themeSig = s2;
      if (S.media) {
        if (document.hidden || reduceMotion()) S.media.pause();
        else S.media.play();
      }
      return;
    }

    // 主题/皮肤/布局变了 → 通知场景换色；如果新明暗对应另一个场景，整层重建
    if (s2 !== S.themeSig) {
      S.themeSig = s2;
      if (sceneFor() !== S.name) {
        dispose();
        if (!build()) return;
        ensureVisible();
        if (reduceMotion() || S.quality >= 3) {
          if (S.inst && S.inst.frame) { try { S.inst.frame(0, 0); } catch (e) {} }
        } else if (!document.hidden) {
          startLoop();
        }
        return;
      }
      if (S.inst && S.inst.setTheme) {
        try { S.inst.setTheme(theme, measureContent()); } catch (e) { log(e); }
      }
    }

    if (reduceMotion()) {
      stopLoop();
      if (S.inst && S.inst.frame) { try { S.inst.frame(0, 0); } catch (e) {} }
      return;
    }
    if (S.quality < 3 && !document.hidden) startLoop();
  }

  /* ---------------------------------------------------------------- 事件 */

  function onResize() {
    if (!S.cfg) return;
    var sz = sizeOf();
    if (sz.w === S.w && sz.h === S.h) { sync(); return; }
    // 自定义壁纸靠 CSS 铺满，改尺寸不用重新加载视频/网页；
    // 只有开关状态真的变了（比如关掉了总开关）才走 sync。
    if (isCustom()) {
      S.w = sz.w; S.h = sz.h;
      if (desired() !== 'on') sync();
      return;
    }
    if (!S.inst) { sync(); return; }
    applySize(sz.w, sz.h, true);
    if (reduceMotion() && S.inst.frame) { try { S.inst.frame(0, 0); } catch (e) {} }
  }

  function onVisibility() {
    if (document.hidden) {
      stopLoop();
      if (S.media) S.media.pause();
      return;
    }
    if (S.media) S.media.play();
    sync();
  }

  function observeTheme() {
    // 只盯真正影响壁纸的三个属性。不要监听 class ——
    // 站点的毛玻璃/颗粒/动效开关都会改 class，会带来大量无意义的同步。
    var mo = new window.MutationObserver(function () { defer(sync); });
    mo.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['data-theme', 'data-skin', 'data-layout']
    });
    return mo;
  }

  /* ---------------------------------------------------------------- 对外 */

  var api = {
    version: '1.3.0',
    DEFAULTS: DEFAULTS,

    register: function (name, factory) {
      if (!name || typeof factory !== 'function') return api;
      scenes[name] = factory;
      if (S.cfg && sceneFor() === name && !S.inst && desired() === 'on') defer(sync);
      return api;
    },

    /** 手动指定场景：优先于按明暗自动选择，直到下次调用 clearScene() */
    setScene: function (name) {
      if (!scenes[name] || !S.cfg) return api;
      S.forced = name;
      S.cfg.scene = name;
      dispose();
      sync();
      return api;
    },

    /** 恢复按明暗自动选场景 */
    clearScene: function () {
      if (!S.cfg) return api;
      S.forced = null;
      dispose();
      sync();
      return api;
    },

    enable: function () { if (S.cfg) { S.cfg.enabled = true; sync(); } return api; },
    disable: function () {
      if (S.cfg) {
        S.cfg.enabled = false;
        if (S.layer) S.layer.classList.remove('is-on');
        window.clearTimeout(fadeTimer);
        if (S.visEl) S.visEl.style.opacity = '';
        stopLoop();
        if (S.media) S.media.pause();
      }
      return api;
    },

    /** 手动申请一帧（主题切换、外部 resize 后调用） */
    refresh: function () { sync(); return api; },

    get state() {
      return {
        running: S.running,
        scene: S.name || (S.cfg ? sceneFor() : null),
        source: S.cfg ? (isCustom() ? 'custom' : 'default') : null,
        file: S.cfg && isCustom() ? fileFor() : '',
        forced: S.forced,
        dark: isDark(),
        quality: S.quality,
        size: [S.w, S.h],
        dpr: S.dpr,
        mounted: !!(S.inst || S.media)
      };
    }
  };

  window.Wallpaper = api;

  /* ---------------------------------------------------------------- 自举 */

  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn, { once: true });
    else fn();
  }

  ready(function () {
    loadConfig().then(function () {
      observeTheme();
      window.addEventListener('resize', function () {
        window.clearTimeout(api._rt);
        api._rt = window.setTimeout(onResize, 180);
      }, { passive: true });
      window.addEventListener('orientationchange', function () {
        window.setTimeout(onResize, 250);
      }, { passive: true });
      document.addEventListener('visibilitychange', onVisibility, { passive: true });
      if (window.matchMedia) {
        var mq = window.matchMedia('(prefers-reduced-motion: reduce)');
        if (mq.addEventListener) mq.addEventListener('change', sync);
        else if (mq.addListener) mq.addListener(sync);
      }
      // 等首屏渲染完再起，避免和加载动画抢主线程
      var go = function () { window.setTimeout(sync, 320); };
      if (document.readyState === 'complete') go();
      else window.addEventListener('load', go, { once: true });
    });
  });

})(window, document);
