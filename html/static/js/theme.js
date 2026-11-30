/*
 * 站点主题 / 界面风格加载器（全站共用）
 * ---------------------------------------------------------------------------
 * 作用：读取站点配置（data/config/config.json，取不到则退回 api/get-config.php），
 *      把后台「背景设置 / 主题与样式 / 界面风格」
 *       的设置应用到页面，并负责皮肤与 UI 效果开关。
 *
 * 用法：在页面 <head> 中引入本脚本即可（路径由脚本自身推导，支持任意子目录）：
 *   <script src="../static/js/theme.js" data-title-suffix="相册"></script>
 * 同时需要引入皮肤样式表与布局样式表（放在 root.css 之后，且布局在皮肤之后）：
 *   <link rel="stylesheet" href="../static/css/skins.css">
 *   <link rel="stylesheet" href="../static/css/layouts.css">
 *
 * 设计原则：
 *   1. 向后兼容 —— 所有设置项均为「可选」，未配置时完全不注入，保持原版外观。
 *   2. 首屏无闪烁 —— 优先用 localStorage 里的上次配置同步应用皮肤与配色，
 *      再异步拉取最新配置覆盖。
 *   3. 优先级   —— 后台填写的值 > 皮肤自带默认值 > root.css 基础默认值。
 *      （皮肤默认值写在 skins.css，以 html[data-skin="X"] 选择器声明）
 *   4. 两层正交 —— 「皮肤」管颜色/圆角/描边/阴影（data-skin），
 *      「布局」管排布/顺序/尺寸（data-layout），两者互不覆盖，可自由组合。
 *
 * 「留空 = 跟随皮肤」的字段：glassOn / grainOn / bgBlur / cardRadius /
 *   cardShadow / cardBorder / uiSkin。填了值就以填写值为准。
 * 「界面布局」uiLayout 与皮肤无关，取值 default / rail / gazette / poster。
 */
(function () {
  "use strict";

  var html = document.documentElement;
  var CACHE_KEY = 'siteConfigCacheV1';

  /* ---------- 可选值白名单 ---------- */
  var SKINS = ['classic', 'paper', 'nocturne', 'brutalist'];

  /* 界面布局（与皮肤正交，见 static/css/layouts.css）
     default 不匹配任何 CSS 规则 —— 相当于完全关闭布局系统 */
  var LAYOUTS = ['default', 'rail', 'gazette', 'poster'];

  var FONT_PRESETS = {
    default: '"body", "Microsoft YaHei", sans-serif',
    system: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "PingFang SC", "Microsoft YaHei", sans-serif',
    hei: '"Microsoft YaHei", "PingFang SC", "Hiragino Sans GB", "Noto Sans SC", sans-serif',
    kai: '"KaiTi", "STKaiti", "Kaiti SC", serif',
    serif: 'Georgia, "Times New Roman", "Songti SC", "SimSun", serif',
    mono: '"Consolas", "Monaco", "Courier New", monospace'
  };

  var SHADOW_PRESETS = {
    none: 'none',
    soft: '0 2px 8px rgba(0,0,0,0.06)',
    medium: '0 4px 16px rgba(0,0,0,0.10)',
    strong: '0 8px 28px rgba(0,0,0,0.18)'
  };

  var BORDER_WIDTH = { none: '0px', hairline: '1px', solid: '2px' };

  /* 每套皮肤自带的「推荐效果」，仅在后台对应项留空时生效 */
  var SKIN_DEFAULTS = {
    classic: { blur: 0, glass: false, grain: false },
    paper: { blur: 0, glass: false, grain: true },
    nocturne: { blur: 16, glass: true, grain: true },
    brutalist: { blur: 0, glass: false, grain: false }
  };

  /* 卡片圆角 / 阴影 / 描边作用的元素 */
  var CARD_SEL = '.left-div,.projectItem,.iconItem,.switch,.quotes-area,' +
    '.bulletin-main,.bulletin-item,.site-btn,.skill-item,.album-card,' +
    '.photo-item,.repo-item,.tc-main,.card,.blog-post,.blog-post-full,' +
    '.blog-comments-section,.blog-post-nav a,.blog-pagination a';

  /* ---------- 站点根路径（由脚本自身 URL 推导） ---------- */
  var base = './';
  var cs = null;
  try {
    cs = document.currentScript;
    if (cs && cs.src) base = cs.src.replace(/static\/js\/theme\.js[^/]*$/, '');
  } catch (e) { /* 忽略 */ }

  /* ---------- 工具 ---------- */
  function isBlank(v) {
    return v === undefined || v === null || v === '';
  }

  function toInt(v) {
    var n = parseInt(v, 10);
    return isNaN(n) ? null : n;
  }

  function setVar(name, val) {
    if (isBlank(val)) return;
    html.style.setProperty(name, val);
  }

  function setStyle(css) {
    var s = document.getElementById('site-theme-style');
    if (!s) {
      s = document.createElement('style');
      s.id = 'site-theme-style';
      (document.head || html).appendChild(s);
    }
    s.textContent = css || '';
  }

  /* ---------- 查询参数覆盖（便于预览：?skin=paper&layout=rail&theme=Dark） ---------- */
  function skinFromQuery() {
    try {
      var m = location.search.match(/[?&]skin=([a-z]+)/i);
      if (m && SKINS.indexOf(m[1]) > -1) return m[1];
    } catch (e) { /* 忽略 */ }
    return '';
  }

  function layoutFromQuery() {
    try {
      var m = location.search.match(/[?&]layout=([a-z]+)/i);
      if (m && LAYOUTS.indexOf(m[1]) > -1) return m[1];
    } catch (e) { /* 忽略 */ }
    return '';
  }

  function themeFromQuery() {
    try {
      var m = location.search.match(/[?&]theme=(light|dark)/i);
      if (m) return m[1].toLowerCase() === 'dark' ? 'Dark' : 'Light';
    } catch (e) { /* 忽略 */ }
    return '';
  }

  /* ---------- 同步应用明暗主题（防闪烁） ---------- */
  function cookieTheme() {
    var m = document.cookie.match(/(?:^|;\s*)themeState=([^;]*)/);
    return m ? decodeURIComponent(m[1]) : '';
  }
  var saved = cookieTheme();
  var qTheme = themeFromQuery();
  if (qTheme) {
    html.setAttribute('data-theme', qTheme);
    /* 供 script.js 读取：预览参数不应写入 Cookie */
    window.__siteThemeFromQuery = true;
  } else if (saved) {
    html.setAttribute('data-theme', saved);
  }

  /* ---------- 本地配置缓存 ---------- */
  function readCache() {
    try {
      var raw = localStorage.getItem(CACHE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function writeCache(c) {
    try {
      localStorage.setItem(CACHE_KEY, JSON.stringify(c));
    } catch (e) { /* 隐私模式 / 配额满，忽略 */ }
  }

  /* ---------- 应用配置 ---------- */
  var headCodeDone = false;

  function apply(c) {
    if (!c || typeof c !== 'object') return;

    /* --- 界面风格（皮肤） --- */
    var skin = skinFromQuery() || c.uiSkin || '';
    if (SKINS.indexOf(skin) === -1) skin = 'classic';
    html.setAttribute('data-skin', skin);
    var sdef = SKIN_DEFAULTS[skin] || SKIN_DEFAULTS.classic;

    /* --- 界面布局（与皮肤完全正交） ---
       default 在 layouts.css 里没有任何规则，因此不切换布局 = 零影响。 */
    var layout = layoutFromQuery() || c.uiLayout || '';
    if (LAYOUTS.indexOf(layout) === -1) layout = 'default';
    html.setAttribute('data-layout', layout);

    /* 明暗主题：无 Cookie 且无预览参数时，使用后台设置的默认值 */
    if (!saved && !qTheme && c.darkModeDefault === 'Dark') {
      html.setAttribute('data-theme', 'Dark');
    }

    /* 标题（可带页面后缀） */
    if (c.title) {
      var suffix = '';
      try { if (cs) suffix = cs.getAttribute('data-title-suffix') || ''; } catch (e) { }
      document.title = suffix ? (c.title + ' - ' + suffix) : c.title;
    }

    /* favicon */
    var fav = document.getElementById('siteFavicon');
    if (fav) fav.href = c.favicon ? (base + c.favicon) : (base + 'data/config/favicon.ico');

    /* ---- 背景图 ---- */
    if (c.bgImage) setVar('--bg_image', 'url(' + c.bgImage + ')');
    if (c.bgSize) setVar('--bg_size', c.bgSize);
    if (c.bgPosition) setVar('--bg_position', c.bgPosition);
    if (c.bgAttachment) setVar('--bg_attachment', c.bgAttachment);
    if (!isBlank(c.bgOverlayOpacity)) setVar('--bg_overlay_opacity', c.bgOverlayOpacity);

    /* ---- 毛玻璃：开关(glassOn) + 强度(bgBlur) ----
       向后兼容：glassOn 留空时，「bgBlur > 0」等同于开启（与旧版行为一致） */
    var blurPx = toInt(c.bgBlur);
    if (blurPx === null || blurPx === 0) blurPx = sdef.blur;

    var glass;
    if (c.glassOn === '1') glass = true;
    else if (c.glassOn === '0') glass = false;
    else if (!isBlank(c.bgBlur) && toInt(c.bgBlur) > 0) glass = true;
    else glass = sdef.glass && blurPx > 0;

    /* 显式开启毛玻璃但强度为 0 时，给一个可用的默认模糊，否则「开」等于没开 */
    if (glass && blurPx <= 0) blurPx = 12;

    if (glass && blurPx > 0) {
      setVar('--bg_blur', blurPx + 'px');
      html.classList.add('glass-on');
    } else {
      html.classList.remove('glass-on');
      html.style.removeProperty('--bg_blur');
    }

    if (!isBlank(c.itemBgAlpha)) {
      var a = parseFloat(c.itemBgAlpha);
      if (!isNaN(a)) setVar('--x_glass_pct', Math.round(a * 100) + '%');
    }

    /* ---- 颗粒噪点 ---- */
    var grain = (c.grainOn === '1') || (isBlank(c.grainOn) && sdef.grain);
    html.classList.toggle('grain-on', !!grain);

    /* ---- 壁纸毛玻璃遮罩（暗色专用） ----
       wpScrim 留空 = 关闭（不改变老配置的表现）；'1' 开 / '0' 关。
       实际生效范围由 CSS 限定在 html[data-theme="Dark"]，所以切明暗无需重跑。
       ⚠ 不复用 --bg_blur：那个是卡片毛玻璃的强度，两者要能分开调。 */
    var scrimOn = c.wpScrim === '1';
    if (scrimOn) {
      var sblur = toInt(c.wpScrimBlur);
      if (sblur === null || sblur < 0) sblur = 18;
      if (sblur > 60) sblur = 60;
      // blur 半径越大，画布边缘被"吃"得越多，放大倍数跟着走，否则会露底
      var sscale = 1 + Math.min(sblur, 60) * 0.0045;

      var sop = parseFloat(c.wpScrimOpacity);
      if (isNaN(sop)) sop = 0.35;
      sop = Math.max(0, Math.min(0.9, sop));

      setVar('--wp_scrim_blur', sblur + 'px');
      setVar('--wp_scrim_pct', Math.round(sop * 100) + '%');
      setVar('--wp_scrim_scale', sscale.toFixed(3));
      html.classList.add('wp-scrim');
      /* 作用范围：默认只压暗色（老行为）；选「明暗都生效」时才多挂一个 class，
         CSS 那边两条选择器是并列的，加 class 不会影响原有暗色表现。 */
      html.classList.toggle('wp-scrim-all', c.wpScrimScope === 'all');
    } else {
      html.classList.remove('wp-scrim');
      html.classList.remove('wp-scrim-all');
      html.style.removeProperty('--wp_scrim_blur');
      html.style.removeProperty('--wp_scrim_pct');
      html.style.removeProperty('--wp_scrim_scale');
    }

    /* ---- 动效开关（默认开启，仅 "0" 时关闭） ---- */
    html.classList.toggle('no-motion', c.motionOn === '0');

    /* ---- 主题色 / 配色（明暗分离） ----
       强调色默认跟随所选风格；只有关掉后台的「强调色跟随风格」才使用自定义强调色。
       其余调色项（底色/卡片/悬停/文字…）仍然是「留空 = 跟随风格」。 */
    if (c.accentFollowSkin === '0') {
      setVar('--x_theme_light', c.themeColor);
      setVar('--x_theme_dark', c.themeColorDark);
    }
    setVar('--x_bg_light', c.bgColorLight);
    setVar('--x_bg_dark', c.bgColorDark);
    setVar('--x_item_bg_light', c.itemBgLight);
    setVar('--x_item_bg_dark', c.itemBgDark);
    setVar('--x_hover_light', c.itemHoverLight);
    setVar('--x_hover_dark', c.itemHoverDark);
    setVar('--x_text_light', c.textColorLight);
    setVar('--x_text_dark', c.textColorDark);
    setVar('--x_item_text_light', c.itemTextLight);
    setVar('--x_item_text_dark', c.itemTextDark);
    setVar('--x_footer_light', c.footerColorLight);
    setVar('--x_footer_dark', c.footerColorDark);
    setVar('--x_section_title_light', c.sectionTitleLight);
    setVar('--x_section_title_dark', c.sectionTitleDark);

    /* ---- 结构性样式：仅在后台填写了值时才注入（留空 = 跟随皮肤） ---- */
    var css = '';

    if (!isBlank(c.cardRadius) && toInt(c.cardRadius) !== null) {
      css += CARD_SEL + '{border-radius:' + toInt(c.cardRadius) + 'px !important}';
    }
    if (!isBlank(c.cardShadow) && SHADOW_PRESETS[c.cardShadow]) {
      css += CARD_SEL + '{box-shadow:' + SHADOW_PRESETS[c.cardShadow] + ' !important}';
    }
    if (!isBlank(c.cardBorder) && c.cardBorder !== 'skin' && BORDER_WIDTH[c.cardBorder]) {
      css += CARD_SEL + '{border-width:' + BORDER_WIDTH[c.cardBorder] +
        ' !important;border-style:solid !important;border-color:color-mix(in srgb, var(--main_text_color) 16%, transparent) !important}';
    }
    /* ⚠ 「内容宽度」只对默认布局生效。
       rail / gazette / poster 三套布局各有自己的版面宽度（见 layouts.css），
       如果仍注入 `.zyyo-main{max-width:Npx !important}`，会盖掉布局层的宽度设定：
       例如 rail 把侧栏固定在左侧、内容区却被居中限宽 → 侧栏与内容区错位。 */
    if (layout === 'default' && !isBlank(c.contentWidth) && toInt(c.contentWidth) !== null) {
      css += '.zyyo-main{max-width:' + toInt(c.contentWidth) + 'px !important}';
    }
    if (!isBlank(c.baseFontSize) && toInt(c.baseFontSize) !== null) {
      css += 'html{font-size:' + toInt(c.baseFontSize) + 'px}';
    }
    if (!isBlank(c.fontFamily) && FONT_PRESETS[c.fontFamily]) {
      css += 'body{font-family:' + FONT_PRESETS[c.fontFamily] + '}';
    }
    if (c.customCss) css += '\n' + c.customCss;

    setStyle(css);

    /* ---- 自定义 Head 代码：整页只注入一次，避免重复 ---- */
    if (c.customHeadCode && !headCodeDone) {
      headCodeDone = true;
      var box = document.createElement('div');
      box.innerHTML = c.customHeadCode;
      while (box.firstChild) (document.head || html).appendChild(box.firstChild);
    }

    window.SiteTheme.config = c;
    window.SiteTheme.skin = skin;
    window.SiteTheme.layout = layout;
  }

  /* ---------- 拉取最新配置 ---------- */
  /* 优先读静态 config.json（可被 gzip / CDN 缓存）。
     某些部署会给 /data/ 加访问限制，取不到时退回 api/get-config.php，
     它返回的是同一份配置（缺字段用默认值补齐），保证主题不退回出厂设置。 */
  function loadFromApi() {
    fetch(base + 'api/get-config.php')
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (c) {
        if (!c) return;
        apply(c);
        writeCache(c);
      })
      .catch(function () { /* 静默降级：配置缺失不阻塞页面 */ });
  }

  function load() {
    fetch(base + 'data/config/config.json')
      .then(function (r) {
        if (!r.ok) throw new Error('config.json ' + r.status);
        return r.json();
      })
      .then(function (c) {
        apply(c);
        writeCache(c);
      })
      .catch(loadFromApi);
  }

  window.SiteTheme = { apply: apply, config: null, skin: 'classic', layout: 'default' };

  /* 先用本地缓存同步应用（首屏即正确，避免皮肤/配色/布局闪烁），再拉最新配置 */
  var cached = readCache();
  if (cached && (cached.uiSkin !== undefined || cached.uiLayout !== undefined)) apply(cached);

  load();
})();
