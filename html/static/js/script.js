function setCookie(name, value, days) {
  var expires = "";
  if (days) {
    var date = new Date();
    date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
    expires = "; expires=" + date.toUTCString();
  }
  document.cookie = name + "=" + value + expires + "; path=/";
}

function getCookie(name) {
  var nameEQ = name + "=";
  var cookies = document.cookie.split(";");
  for (var i = 0; i < cookies.length; i++) {
    var c = cookies[i];
    while (c.charAt(0) === " ") c = c.substring(1);
    if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length);
  }
  return null;
}

function toggleClass(selector, className) {
  document.querySelectorAll(selector).forEach(function (el) {
    el.classList.toggle(className);
  });
}

function pop(imageURL) {
  var img = document.querySelector(".tc-img");
  if (imageURL) img.src = imageURL;
  toggleClass(".tc-main", "active");
  toggleClass(".tc", "active");
}

function renderIntro(text) {
  return text.replace(/\*(.+?)\*/g, '<span class="purpleText">$1</span>');
}

/* ===== 轻量 Markdown 渲染 =====
   原来公告正文靠 CDN 上的 marked.js，CDN 不通时 marked 未定义，
   整块正文渲染失败 → 公告卡只剩一个标题，看起来像一大片空白。
   这里改成自带的极简实现，覆盖后台公告里实际会用到的那几种语法：
   标题 / 粗体 / 斜体 / 行内代码 / 引用 / 分割线 / 有序·无序列表 / 链接。
   所有文本先转义再套标签，避免公告内容里的尖括号破坏结构。 */
function mdEscape(s) {
  return String(s)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

function mdInline(s) {
  s = mdEscape(s);
  s = s.replace(/`([^`]+)`/g, "<code>$1</code>");
  s = s.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>");
  s = s.replace(/(^|[^*])\*([^*\n]+)\*/g, "$1<em>$2</em>");
  s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>');
  return s;
}

function renderMarkdown(md) {
  var lines = String(md || "").replace(/\r\n?/g, "\n").split("\n");
  var html = "";
  var list = null;
  var para = [];

  function flushPara() {
    if (!para.length) return;
    html += "<p>" + mdInline(para.join(" ")) + "</p>";
    para = [];
  }
  function flushList() {
    if (!list) return;
    var lis = "";
    for (var i = 0; i < list.items.length; i++) lis += "<li>" + mdInline(list.items[i]) + "</li>";
    html += "<" + list.tag + ">" + lis + "</" + list.tag + ">";
    list = null;
  }

  for (var i = 0; i < lines.length; i++) {
    var line = lines[i].trim();
    var m;

    if (!line) { flushPara(); flushList(); continue; }

    if ((m = line.match(/^(#{1,4})\s+(.*)$/))) {
      flushPara(); flushList();
      var lv = Math.min(m[1].length + 1, 5);
      html += "<h" + lv + ">" + mdInline(m[2]) + "</h" + lv + ">";
      continue;
    }
    if (/^(-{3,}|\*{3,}|_{3,})$/.test(line)) {
      flushPara(); flushList();
      html += "<hr>";
      continue;
    }
    if ((m = line.match(/^>\s?(.*)$/))) {
      flushPara(); flushList();
      html += "<blockquote>" + mdInline(m[1]) + "</blockquote>";
      continue;
    }
    if ((m = line.match(/^[-*+]\s+(.*)$/))) {
      flushPara();
      if (!list || list.tag !== "ul") { flushList(); list = { tag: "ul", items: [] }; }
      list.items.push(m[1]);
      continue;
    }
    if ((m = line.match(/^\d+\.\s+(.*)$/))) {
      flushPara();
      if (!list || list.tag !== "ol") { flushList(); list = { tag: "ol", items: [] }; }
      list.items.push(m[1]);
      continue;
    }

    flushList();
    para.push(line);
  }

  flushPara();
  flushList();
  return html;
}

var siteConfig = null;

function esc(str) {
  var d = document.createElement("div");
  d.textContent = str;
  return d.innerHTML;
}

function loadConfig() {
  fetch("./api/get-config.php")
    .then(function (r) { return r.json(); })
    .then(function (cfg) {
      siteConfig = cfg;
      if (cfg.title) {
        document.title = cfg.title;
        var t = document.getElementById("siteTitle");
        if (t) t.textContent = cfg.title;
      }
      var desc = document.getElementById("siteDesc");
      if (desc && cfg.description) desc.content = cfg.description;
      var fn = document.getElementById("siteFavicon");
      if (fn && cfg.favicon) fn.href = cfg.favicon;
      var gr = document.getElementById("greetingText");
      if (gr && cfg.greeting) gr.textContent = cfg.greeting;
      var nm = document.getElementById("ownerName");
      if (nm && cfg.ownerName) nm.textContent = cfg.ownerName;
      var i1 = document.getElementById("introLine1");
      if (i1 && cfg.intro1) i1.innerHTML = renderIntro(cfg.intro1);
      var i2 = document.getElementById("introLine2");
      if (i2 && cfg.intro2) i2.innerHTML = renderIntro(cfg.intro2);
      applyConfig(cfg);
    })
    .catch(function () {});
}

function updateCards(containerId, index, name, desc, link) {
  var container = document.getElementById(containerId);
  if (!container) return;
  var items = container.querySelectorAll(".projectItem");
  if (!items[index]) return;
  if (name) items[index].querySelector("h1").textContent = name;
  if (desc) items[index].querySelector("p").textContent = desc;
  if (link) items[index].href = link;
}

function applyConfig(cfg) {
  // 位置
  var loc = document.getElementById("locationText");
  if (loc && cfg.homepageLocation) loc.textContent = cfg.homepageLocation;
  // 角色
  var role = document.getElementById("roleText");
  if (role && cfg.homepageRole) role.textContent = cfg.homepageRole;
  // 标签
  var tagsEl = document.getElementById("tagsContainer");
  if (tagsEl && cfg.homepageTags) {
    var tagList = cfg.homepageTags.split(",");
    tagsEl.innerHTML = "";
    tagList.forEach(function (t) {
      var span = document.createElement("span");
      span.className = "left-tag-item";
      span.textContent = t.trim();
      tagsEl.appendChild(span);
    });
  }
  // 页脚
  var ft = document.getElementById("footerText");
  if (ft && cfg.homepageFooter) ft.textContent = cfg.homepageFooter;
  // 头像
  if (cfg.avatarPath) {
    var al = document.getElementById("avatarLeft");
    if (al) al.style.backgroundImage = "url(" + cfg.avatarPath + ")";
    var ar = document.getElementById("avatarRight");
    if (ar) ar.style.backgroundImage = "url(" + cfg.avatarPath + ")";
  }
  // 头像显隐（只控头像本体，头像框单独处理）
  ["avatarLeft", "avatarRight"].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) el.style.display = cfg.showAvatar === "0" ? "none" : "";
  });
  // 头像框显隐：没上传文件、或「显示头像」、「显示头像框」任一关掉，都不显示
  syncFrameVisibility();
  // Bilibili 显隐
  var bili = document.getElementById("biliStats");
  if (bili) bili.style.display = cfg.showBilibili === "0" ? "none" : "";
  // 贪吃蛇显隐
  var snake = document.getElementById("snakeContainer");
  if (snake) snake.style.display = cfg.showSnake === "0" ? "none" : "";
  // 贪吃蛇速度（后台可调，px/帧）
  applySnakeSpeed(cfg.snakeSpeed);
  // 语录显隐
  var quotes = document.querySelector(".quotes-area");
  if (quotes) quotes.style.display = cfg.showQuotes === "0" ? "none" : "";
  // 暗色模式默认值
  var html = document.querySelector("html");
  var cb = document.getElementById("myonoffswitch");
  if (cfg.darkModeDefault === "Dark" && !getCookie("themeState")) {
    html.dataset.theme = "Dark";
    if (cb) cb.checked = false;
  }
  // 技能图标
  loadSkills();
  // 背景图 / 毛玻璃 / 遮罩 / 主题色 / 明暗配色 / 圆角阴影 / 自定义代码等
  // 主题相关项统一由 static/js/theme.js 处理，此处不再重复应用
  // 站点卡片 (顺序: 博客、相册、开源、百宝箱)
  updateCards("siteCardsContainer", 0, cfg.siteBlogName, cfg.siteBlogDesc, cfg.siteBlogLink);
  updateCards("siteCardsContainer", 1, cfg.siteGalleryName, cfg.siteGalleryDesc, cfg.siteGalleryLink);
  updateCards("siteCardsContainer", 2, cfg.siteOpenName, cfg.siteOpenDesc, cfg.siteOpenLink);
  updateCards("siteCardsContainer", 3, cfg.siteWikiName, cfg.siteWikiDesc, cfg.siteWikiLink);
  // 加载公告
  loadAnnouncements();
  // siteName 应用
  if (cfg.siteName) {
    var nm = document.getElementById("ownerName");
    if (nm) nm.title = cfg.siteName;
    document.querySelectorAll("#avatarLeft, #avatarRight").forEach(function (el) {
      el.alt = cfg.siteName;
    });
  }
  // 刷新 loadBiliStats（可能已开/关）
  loadBiliStats();
}

function loadBiliStats() {
  var container = document.getElementById("biliStats");
  if (!container) return;

  var mid = (siteConfig && siteConfig.bilibiliMid) || "1030667057";

  Promise.all([
    fetch("./api/get-bilibili.php").then(function (r) { return r.json(); }).catch(function () { return null; }),
    fetch("./api/get-sites.php").then(function (r) { return r.json(); }).catch(function () { return []; }),
  ]).then(function (results) {
    var d = results[0];
    var sites = results[1];
    if (!d) return;

    container.innerHTML = "";

    var biliUrl = "https://space.bilibili.com/" + mid;
    sites.forEach(function (s) {
      if (s.id === "bilibili" && s.url) biliUrl = s.url;
    });

    var link = document.createElement("a");
    link.className = "bili-stats-icon";
    link.href = biliUrl;
    link.target = "_blank";
    var img = document.createElement("img");
    img.src = "./data/bilibili/logo.png";
    img.alt = "";
    link.appendChild(img);
    container.appendChild(link);

    var items = [
      { label: "粉丝", value: d.follower != null ? formatNum(d.follower) : "?" },
      { label: "作品", value: d.video_count != null ? formatNum(d.video_count) : "?" },
      { label: "最近更新", value: d.last_update ? formatDate(d.last_update) : "暂无" },
    ];
    items.forEach(function (item) {
      var el = document.createElement("div");
      el.className = "bili-stat";
      el.innerHTML =
        '<span class="bili-stat__value">' + item.value + "</span>" +
        '<span class="bili-stat__label">' + item.label + "</span>";
      container.appendChild(el);
    });
  });
}

function loadAnnouncements() {
  var area = document.getElementById("announcementArea");
  if (!area) return;
  fetch("./api/get-announcements.php")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data || data.length === 0) {
        area.innerHTML = '<div class="bulletin-main"><div class="bulletin-empty">暂无公告</div></div>';
        return;
      }
      var listHtml = "";
      data.forEach(function (a, i) {
        listHtml += '<div class="bulletin-item' + (i === 0 ? " active" : "") + '" data-idx="' + i + '" onclick="showAnnouncement(' + i + ')">' + esc(a.title) + '</div>';
      });
      document.getElementById("announcementList").innerHTML = listHtml;
      window._announcements = data;
      showAnnouncement(0);
    })
    .catch(function () {});
}

function showAnnouncement(idx) {
  var data = window._announcements;
  if (!data || !data[idx]) return;
  var a = data[idx];
  document.getElementById("announcementTitle").textContent = a.title;
  document.getElementById("announcementContent").innerHTML = renderMarkdown(a.content || "");
  document.getElementById("announcementMeta").textContent = (a.updatedAt ? "更新于 " + a.updatedAt : "发布于 " + a.createdAt);
  document.querySelectorAll(".bulletin-item").forEach(function (el, i) {
    el.classList.toggle("active", i === idx);
  });
}

/* ===== 首页内容模块：最新文章 / 相册 / 最近在做 =====
   三者都是「有数据就显示，没数据就整块隐藏」，
   避免接口失败时留下一片空框 —— 那正是原来首页显空的原因之一。 */

function loadPosts() {
  var list = document.getElementById("postsContainer");
  var recentWrap = document.getElementById("recentWrap");
  var sideList = document.getElementById("leftRecentList");
  var sideWrap = document.getElementById("leftRecentWrap");
  if (!list) return;

  fetch("./api/get-posts.php?limit=5")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data || !data.length) return;

      var h = "";
      data.forEach(function (p) {
        h += '<a class="post-item" href="' + p.url + '">' +
          '<span class="post-item-date">' + esc(p.md) + '</span>' +
          '<span class="post-item-title">' + esc(p.title) + '</span>' +
          (p.category ? '<span class="post-item-cat">' + esc(p.category) + '</span>' : '') +
          '</a>';
      });
      list.innerHTML = h;
      if (recentWrap) recentWrap.hidden = false;

      // 侧栏只放 3 条标题，作为导航而不是正文
      if (sideList && sideWrap) {
        var s = "";
        data.slice(0, 3).forEach(function (p) {
          s += '<a class="left-recent-item" href="' + p.url + '" title="' + esc(p.title) + '">' + esc(p.title) + "</a>";
        });
        sideList.innerHTML = s;
        sideWrap.hidden = false;
      }
    })
    .catch(function () {});
}

function loadPhotos() {
  var grid = document.getElementById("photoGrid");
  if (!grid) return;

  fetch("./api/get-gallery.php")
    .then(function (r) { return r.json(); })
    .then(function (albums) {
      if (!albums || !albums.length) return;
      var items = [];
      albums.forEach(function (a) {
        (a.images || []).forEach(function (img) {
          items.push({
            src: "./data/gallery/" + a.slug + "/" + img.file,
            album: a.name
          });
        });
      });
      items = items.slice(0, 6);
      if (!items.length) return;

      var h = "";
      items.forEach(function (it) {
        h += '<a href="./gallery/" title="' + esc(it.album) + '">' +
          '<img src="' + it.src + '" alt="' + esc(it.album) + '" loading="lazy">' +
          "</a>";
      });
      grid.innerHTML = h;
    })
    .catch(function () {});
}

function loadNow() {
  var bar = document.getElementById("nowBar");
  var box = document.getElementById("nowBarItems");
  if (!bar || !box) return;

  fetch("./api/get-now.php")
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (!d || !d.items || !d.items.length) return;
      var h = "";
      d.items.forEach(function (it) {
        h += '<span class="now-bar-item">' +
          (it.label ? "<b>" + esc(it.label) + "</b>" : "") +
          "<span>" + esc(it.text) + "</span></span>";
      });
      box.innerHTML = h;
      bar.hidden = false;
    })
    .catch(function () {});
}

function loadSkills() {
  fetch("./api/get-skills.php")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      var container = document.getElementById("skillsContainer");
      if (!container || !data || data.length === 0) return;
      var h = "";
      data.forEach(function (s) {
        h += '<div class="skill-item">';
        if (s.icon) h += '<img src="' + s.icon + '" alt="' + esc(s.name) + '">';
        else h += '<span class="skill-item-label">' + esc(s.name) + '</span>';
        h += '<span class="skill-item-name">' + esc(s.name) + '</span>';
        h += '</div>';
      });
      container.innerHTML = h;
    })
    .catch(function () {});
}

function formatNum(n) {
  if (n >= 10000) return (n / 10000).toFixed(1) + "w";
  return n.toString();
}

function formatDate(ts) {
  var d = new Date(ts * 1000);
  var now = new Date();
  var diff = Math.floor((now - d) / (1000 * 60 * 60 * 24));
  if (diff === 0) return "今天";
  if (diff === 1) return "昨天";
  if (diff <= 7) return diff + "天前";
  return (d.getFullYear()) + "-" + (d.getMonth() + 1).toString().padStart(2, "0") + "-" + d.getDate().toString().padStart(2, "0");
}

function loadAvatar() {
  fetch("./api/get-avatar.php")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data.avatar) {
        var el = document.getElementById("avatarLeft");
        if (el) el.style.backgroundImage = "url(" + data.avatar + ")";
        var el2 = document.getElementById("avatarRight");
        if (el2) el2.style.backgroundImage = "url(" + data.avatar + ")";
      } else if (siteConfig && siteConfig.avatarPath) {
        var el = document.getElementById("avatarLeft");
        if (el) el.style.backgroundImage = "url(" + siteConfig.avatarPath + ")";
        var el2 = document.getElementById("avatarRight");
        if (el2) el2.style.backgroundImage = "url(" + siteConfig.avatarPath + ")";
      }
      if (data.frame) {
        var f1 = document.getElementById("avatarLeftFrame");
        if (f1) f1.src = data.frame;
        var f2 = document.getElementById("avatarRightFrame");
        if (f2) f2.src = data.frame;
      }
      syncFrameVisibility();
    })
    .catch(function () {});
}

/* 头像框可见性：必须同时满足「已上传文件」「显示头像开」「显示头像框开」。
   index.html 里两个 <img> 默认 display:none 且不带 src —— 旧版把 frame.png 写死在
   HTML 上，后台删掉文件后它照样显示，等于关不掉。 */
function syncFrameVisibility() {
  var on = !(siteConfig && (siteConfig.showAvatar === "0" || siteConfig.showFrame === "0"));
  ["avatarLeftFrame", "avatarRightFrame"].forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.style.display = (on && el.getAttribute("src")) ? "" : "none";
  });
}

/* 站点图标兜底：内联 SVG，不产生任何网络请求。
   原来指向 ./static/img/favicon.ico —— 那个文件并不存在，且 onerror 里又把 src
   设回同一个地址，结果是「找不到 → 再请求 → 再找不到」，一个缺图站点就能刷出一串 404。 */
var SITE_ICON_FALLBACK = "data:image/svg+xml;charset=utf-8," + encodeURIComponent(
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#999999" ' +
  'stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/>' +
  '<path d="M3 12h18"/><path d="M12 3c2.8 3.2 2.8 14.8 0 18c-2.8-3.2-2.8-14.8 0-18z"/></svg>'
);

function loadSites() {
  var container = document.getElementById("sitesContainer");
  if (!container) return;

  fetch("./api/get-sites.php")
    .then(function (r) { return r.json(); })
    .then(function (sites) {
      container.innerHTML = "";
      sites.forEach(function (s) {
        var a = document.createElement("a");
        a.className = "site-btn";
        a.href = s.url;
        a.target = "_blank";

        var img = document.createElement("img");
        img.src = s.icon || SITE_ICON_FALLBACK;
        img.onerror = function () { this.onerror = null; this.src = SITE_ICON_FALLBACK; };
        img.alt = s.name;

        var span = document.createElement("span");
        span.textContent = s.name;

        a.appendChild(img);
        a.appendChild(span);
        container.appendChild(a);
      });
    })
    .catch(function () {});
}

function loadLinks() {
  var container = document.getElementById("linksContainer");
  if (!container) return;

  var switchEl = container.querySelector(".switch");

  fetch("./api/get-links.php")
    .then(function (r) { return r.json(); })
    .then(function (links) {
      [].slice.call(container.children).forEach(function (el) {
        if (!el.classList.contains("switch") && !el.classList.contains("admin-link")) container.removeChild(el);
      });

      links.forEach(function (link) {
        var a = document.createElement("a");
        a.className = "iconItem";

        if (link.action === "pop") {
          a.href = "javascript:void(0)";
          a.onclick = function () { pop(link.url); };
        } else {
          a.href = link.url;
          a.target = "_blank";
        }

        if (link.icon) {
          var div = document.createElement("div");
          div.innerHTML = link.icon;
          var svg = div.querySelector("svg");
          if (svg) a.appendChild(svg);
        } else if (link.iconUrl) {
          // 位图图标（png/jpg/webp/gif）：后台可直接上传，这里按原图渲染
          var iconImg = document.createElement("img");
          iconImg.src = "./" + link.iconUrl;
          iconImg.alt = "";
          a.appendChild(iconImg);
        }

        var tip = document.createElement("div");
        tip.className = "iconTip";
        tip.textContent = link.name;
        a.appendChild(tip);

        container.insertBefore(a, switchEl);
      });
    })
    .catch(function () {});
}

// === Contribution Snake Engine ===

var COLS = 53;
var ROWS = 7;
var CELL_X0 = 2;
var CELL_Y0 = 2;
var CELL_STEP = 16;
var CELL_SIZE = 12;

var cells = [];
var eatOrder = [];
var currentTarget = 0;
var snakePos = [{x:0,y:0},{x:0,y:0},{x:0,y:0},{x:0,y:0}];
var posHistory = [];
var animId = null;
var running = false;
var eaten = 0;
// 位移按帧计：SPEED px/帧，实际速度 = SPEED × 帧率。
// 首页动态壁纸占掉约 1/4 帧率(60→47)，故默认值由 1.5 提到 2.4 补偿观感；后台「贪吃蛇速度」可调。
// 身体节间距 = SEG_GAP × SPEED（posHistory 每帧存一点，每隔 SEG_GAP 帧取一节）。
// 改速度时不能只改 SPEED —— SEG_GAP 必须跟着反推，否则蛇会被拉长/压扁。
var SEG_PX = 12;            // 目标身体节间距（像素，与格子 16px 的比例不变）
var SPEED_DEFAULT = 2.4;    // 默认 px/帧
var SPEED = SPEED_DEFAULT;
var SEG_GAP = Math.max(1, Math.round(SEG_PX / SPEED));
var EAT_PAUSE = 0;
var PAUSE_FRAMES = 8;
var path = [];
var pathIdx = 0;

// 后台设置项「贪吃蛇速度」：单位 px/帧，范围 0.6~6，非法值回退默认 2.4。
// 只改 SPEED 会把身体节距变成 SEG_GAP×SPEED，这里用固定 SEG_PX 反推帧数，长度始终不变。
function applySnakeSpeed(v) {
  var s = parseFloat(v);
  if (!isFinite(s) || s <= 0) s = SPEED_DEFAULT;
  s = Math.max(0.6, Math.min(6, s));
  SPEED = s;
  SEG_GAP = Math.max(1, Math.round(SEG_PX / s));
  // 配置可能在蛇已经开跑之后才拿到：补齐历史点，避免前几帧身体少一节
  var need = SEG_GAP * 5;
  while (posHistory.length > 0 && posHistory.length < need) {
    var last = posHistory[posHistory.length - 1];
    posHistory.push({ x: last.x - SPEED, y: last.y });
  }
  if (posHistory.length > need) posHistory.splice(0, posHistory.length - need);
}

function initSnake() {
  fetch("./api/get-github.php")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data.weeks && data.weeks.length > 0) {
        var total = 0;
        data.weeks.forEach(function (w) {
          (w || []).forEach(function (v) { total += v || 0; });
        });
        // 数据太少时，一格一格的"贡献图"会变成一大片空格子。
        // 用一行说明把"看起来的空"变成"可读的信息"。
        var meta = document.getElementById("snakeMeta");
        if (meta) meta.textContent = "GitHub 近一年 · " + total + " 次提交";

        buildCells(data.weeks);
        buildOverlay();
        buildEatOrder();
        resetSnake();
        startAnim();
      } else {
        // 拿不到数据就整块隐藏，不留一个空网格
        var box = document.getElementById("snakeContainer");
        if (box) box.style.display = "none";
        var m2 = document.getElementById("snakeMeta");
        if (m2) m2.style.display = "none";
      }
    })
    .catch(function (e) {
      var box = document.getElementById("snakeContainer");
      if (box) box.style.display = "none";
      var m2 = document.getElementById("snakeMeta");
      if (m2) m2.style.display = "none";
    });
}

function buildCells(weeks) {
  cells = [];
  for (var c = 0; c < COLS; c++) {
    for (var r = 0; r < ROWS; r++) {
      var level = (weeks[c] && weeks[c][r] !== undefined) ? weeks[c][r] : 0;
      cells.push({
        col: c, row: r, level: level,
        x: CELL_X0 + c * CELL_STEP,
        y: CELL_Y0 + r * CELL_STEP,
        eaten: false
      });
    }
  }
}

function buildOverlay() {
  var svg = document.querySelector("#snakeContainer svg");
  if (!svg) return;
  var old = svg.querySelector(".ov-group");
  if (old) svg.removeChild(old);
  var NS = "http://www.w3.org/2000/svg";
  var g = document.createElementNS(NS, "g");
  g.setAttribute("class", "ov-group");
  for (var i = 0; i < cells.length; i++) {
    var cell = cells[i];
    var r = document.createElementNS(NS, "rect");
    r.setAttribute("class", "ov l" + cell.level);
    r.setAttribute("x", cell.x);
    r.setAttribute("y", cell.y);
    r.setAttribute("width", 12);
    r.setAttribute("height", 12);
    r.setAttribute("rx", 2);
    r.setAttribute("ry", 2);
    g.appendChild(r);
  }
  var firstSnake = svg.querySelector(".s");
  if (firstSnake) svg.insertBefore(g, firstSnake);
  else svg.appendChild(g);
  // 反转蛇身顺序：尾巴(s3)先渲染，头(s0)最后渲染（头在最上层）
  var segs = svg.querySelectorAll(".s");
  if (segs.length >= 4) {
    var p = segs[0].parentNode;
    for (var i = segs.length - 1; i >= 0; i--) p.appendChild(segs[i]);
  }
}

function buildEatOrder() {
  var byLevel = [[], [], [], [], []];
  for (var i = 0; i < cells.length; i++) {
    byLevel[cells[i].level].push(i);
  }
  eatOrder = [];
  var last = { x: 200, y: 50 };
  for (var L = 1; L <= 4; L++) {
    var idxs = byLevel[L];
    if (idxs.length === 0) continue;
    var rem = idxs.slice();
    var cur = { x: last.x, y: last.y };
    while (rem.length > 0) {
      var best = 0, bestD = Infinity;
      for (var j = 0; j < rem.length; j++) {
        var ci = cells[rem[j]];
        var d = (ci.x - cur.x) * (ci.x - cur.x) + (ci.y - cur.y) * (ci.y - cur.y);
        if (d < bestD) { bestD = d; best = j; }
      }
      var idx = rem[best];
      eatOrder.push(idx);
      cur = { x: cells[idx].x, y: cells[idx].y };
      rem.splice(best, 1);
    }
    last = cur;
  }
}

function astar(sc, sr, ec, er) {
  var open = [{c:sc,r:sr,g:0,f:Math.abs(ec-sc)+Math.abs(er-sr),p:null}];
  var closed = {};
  while (open.length > 0) {
    var best = 0;
    for (var i = 1; i < open.length; i++) { if (open[i].f < open[best].f) best = i; }
    var cur = open.splice(best, 1)[0];
    var key = cur.c + "," + cur.r;
    if (cur.c === ec && cur.r === er) {
      var p = [];
      var n = cur;
      while (n) { p.unshift({col:n.c,row:n.r}); n = n.p; }
      return p;
    }
    closed[key] = true;
    var dirs = [[0,-1],[0,1],[-1,0],[1,0]];
    for (var d = 0; d < 4; d++) {
      var nc = cur.c + dirs[d][0], nr = cur.r + dirs[d][1];
      if (nc < 0 || nc >= COLS || nr < 0 || nr >= ROWS) continue;
      var nk = nc + "," + nr;
      if (closed[nk]) continue;
      var idx = nr + nc * ROWS;
      var cell = cells[idx];
      if (cell.level > 0 && !cell.eaten && !(nc === ec && nr === er)) continue;
      var ng = cur.g + 1;
      var nf = ng + Math.abs(ec - nc) + Math.abs(er - nr);
      var skip = false;
      for (var j = 0; j < open.length; j++) {
        if (open[j].c === nc && open[j].r === nr && open[j].g <= ng) { skip = true; break; }
      }
      if (skip) continue;
      open.push({c:nc,r:nr,g:ng,f:nf,p:cur});
    }
  }
  return null;
}

function resetSnake() {
  if (eatOrder.length === 0) return;
  path = [];
  pathIdx = 0;
  var first = cells[eatOrder[0]];
  var hx = first.x + 6;
  var hy = first.y + 6;
  for (var i = 0; i < 4; i++) {
    snakePos[i] = { x: hx - i * CELL_STEP, y: hy };
  }
  posHistory = [];
  for (var i = 0; i < SEG_GAP * 5; i++) {
    posHistory.push({ x: hx - i * SPEED, y: hy });
  }
  updateSnake();
  updateProgress(0);
}

function startAnim() {
  if (animId) return;
  if (eatOrder.length === 0) return;
  running = true;
  currentTarget = 0;
  eaten = 0;
  EAT_PAUSE = 0;
  loop();
}

function loop() {
  if (!running) return;

  if (currentTarget >= eatOrder.length) {
    running = false;
    animId = null;
    var eatenEls = document.querySelectorAll("#snakeContainer svg .ov.eaten");
    for (var i = 0; i < eatenEls.length; i++) eatenEls[i].classList.remove("eaten");
    for (var i = 0; i < cells.length; i++) cells[i].eaten = false;
    resetSnake();
    startAnim();
    return;
  }

  var tgt = cells[eatOrder[currentTarget]];
  var head = snakePos[0];
  var tx = tgt.x + 6;
  var ty = tgt.y + 6;

  // Pause after eating
  if (EAT_PAUSE > 0) {
    EAT_PAUSE--;
  } else if (path.length === 0) {
    var hc = Math.round((head.x - 8) / CELL_STEP);
    var hr = Math.round((head.y - 8) / CELL_STEP);
    var tc = Math.round((tx - 8) / CELL_STEP);
    var tr = Math.round((ty - 8) / CELL_STEP);
    if (hc < 0) hc = 0; if (hc >= COLS) hc = COLS - 1;
    if (hr < 0) hr = 0; if (hr >= ROWS) hr = ROWS - 1;

    if (hc === tc && hr === tr) {
      head.x = tx; head.y = ty;
      cells[eatOrder[currentTarget]].eaten = true;
      var g = document.querySelector("#snakeContainer svg .ov-group");
      if (g && g.children[eatOrder[currentTarget]]) g.children[eatOrder[currentTarget]].classList.add("eaten");
      eaten++; currentTarget++;
      updateProgress(eaten / eatOrder.length);
      EAT_PAUSE = PAUSE_FRAMES;
    } else {
      path = astar(hc, hr, tc, tr);
      pathIdx = 1;
    }
  }

  if (EAT_PAUSE === 0 && path.length > 0 && pathIdx < path.length) {
    var wp = path[pathIdx];
    var wpx = 8 + wp.col * CELL_STEP;
    var wpy = 8 + wp.row * CELL_STEP;
    var dx = wpx - head.x;
    var dy = wpy - head.y;

    if (dx !== 0) {
      var d = dx > 0 ? dx : -dx;
      var speed = SPEED;
      if (pathIdx === path.length - 1) {
        var ease = 0.2 + 0.8 * Math.min(d / 30, 1);
        speed = SPEED * ease;
      }
      head.x += dx > 0 ? Math.min(dx, speed) : Math.max(dx, -speed);
    } else if (dy !== 0) {
      var d = dy > 0 ? dy : -dy;
      var speed = SPEED;
      if (pathIdx === path.length - 1) {
        var ease = 0.2 + 0.8 * Math.min(d / 30, 1);
        speed = SPEED * ease;
      }
      head.y += dy > 0 ? Math.min(dy, speed) : Math.max(dy, -speed);
    }

    if (head.x === wpx && head.y === wpy) {
      pathIdx++;
      if (pathIdx >= path.length) {
        head.x = tx; head.y = ty;
        cells[eatOrder[currentTarget]].eaten = true;
        var g = document.querySelector("#snakeContainer svg .ov-group");
        if (g && g.children[eatOrder[currentTarget]]) g.children[eatOrder[currentTarget]].classList.add("eaten");
        eaten++; currentTarget++;
        updateProgress(eaten / eatOrder.length);
        EAT_PAUSE = PAUSE_FRAMES;
        path = [];
      }
    }
  }

  posHistory.push({ x: head.x, y: head.y });
  if (posHistory.length > SEG_GAP * 5) posHistory.shift();

  for (var i = 1; i < 4; i++) {
    var hi = posHistory.length - 1 - i * SEG_GAP;
    if (hi >= 0 && hi < posHistory.length) {
      snakePos[i].x = posHistory[hi].x;
      snakePos[i].y = posHistory[hi].y;
    }
  }
  updateSnake();
  animId = requestAnimationFrame(loop);
}

var snakeInit = [
  { x: 0.8, y: 0.8 },
  { x: 1.8, y: 1.8 },
  { x: 2.6, y: 2.6 },
  { x: 3.0, y: 3.0 },
];
// 每节 SVG rect 的视觉中心
var snakeCenter = [
  { x: 8.0, y: 8.0 },
  { x: 7.95, y: 7.95 },
  { x: 8.0, y: 8.0 },
  { x: 7.95, y: 7.95 },
];

function updateSnake() {
  var svg = document.querySelector("#snakeContainer svg");
  if (!svg) return;
  var segs = svg.querySelectorAll(".s");
  for (var i = 0; i < 4 && i < segs.length; i++) {
    var j = 3 - i;
    var p = snakePos[j];
    if (!p) continue;
    // 将视觉中心定位到 snakePos[j]
    var dx = p.x - snakeCenter[j].x;
    var dy = p.y - snakeCenter[j].y;
    segs[i].setAttribute("transform", "translate(" + dx + "," + dy + ")");
  }
}

function updateProgress(pct) {
  var g = document.querySelector("#snakeContainer svg #progressGroup");
  if (g) g.style.transform = "scaleX(" + pct + ")";
}

var quotesGen = 0;

/* ---- 语录随机：洗牌袋 ----
   旧做法是「每次请求随机一句 + 后端排除上一句」。两个问题：
   1) 语料库 nice.json 只有 15 条，纯随机很快撞车：10 万次模拟显示，
      点 5 次有 37% 概率出现重复句子，点 10 次高达 96%；
   2) 上一句是从 DOM 的 textContent 读的，打字机打到一半时读到的是半截文字，
      后端排除必然落空，等于纯随机（5 次重复率升到 53%）。
   现在改成：一次取回整个语料库，洗牌后按顺序发，发完一轮才重洗 —— 一轮之内绝不重复；
   上一句由 typeQuote 直接记录，不再依赖 DOM。 */
var quoteList = null;   // 语料库缓存
var quoteBag = [];      // 洗牌袋，从尾部 pop
var quoteLast = '';     // 最后一条完整显示过的句子
var quoteActive = '';   // 当前语料文件，切换时旧袋子作废
var quoteSpeed = 80;
var quoteRecent = [];   // 最近说过的句子，用于跨轮保持最小间隔
var QUOTE_GAP = 6;      // 同一句至少隔 6 次才会再出现

function shuffleInPlace(a) {
  for (var i = a.length - 1; i > 0; i--) {
    var j = Math.floor(Math.random() * (i + 1));
    var t = a[i]; a[i] = a[j]; a[j] = t;
  }
  return a;
}

function refillQuoteBag() {
  if (!quoteList || !quoteList.length) return false;
  var pool = shuffleInPlace(quoteList.slice());
  /* 光靠洗牌袋只保证「一轮之内」不重复，轮与轮的接缝处会撞车：
     新轮第一句可能正好是上一轮第 14、15 句，用户会觉得「又来了」。
     所以把最近说过的几句挪到数组头部 —— 取法是 pop 尾部，它们就排到最后一轮才轮到。 */
  var gap = Math.min(QUOTE_GAP, quoteList.length - 2);
  if (gap > 0 && quoteRecent.length) {
    var recent = quoteRecent.slice(-gap);
    var front = [], rest = [];
    for (var i = 0; i < pool.length; i++) {
      if (recent.indexOf(pool[i]) >= 0) front.push(pool[i]);
      else rest.push(pool[i]);
    }
    if (rest.length) pool = shuffleInPlace(front).concat(rest);
  }
  // 语料库不足 3 条时退回最简单的检查：袋底不能是刚显示那句
  if (pool.length > 1 && pool[pool.length - 1] === quoteLast) {
    var t = pool[pool.length - 1];
    pool[pool.length - 1] = pool[0];
    pool[0] = t;
  }
  quoteBag = pool;
  return true;
}

function showNextQuote() {
  if (!quoteList) { quoteViaApi(); return; }
  if (!quoteBag.length && !refillQuoteBag()) { quoteViaApi(); return; }
  var text = quoteBag.pop();
  if (typeof text !== 'string' || !text) return;
  typeQuote(text, quoteSpeed);
}

// 兜底：?all=1 不可用、或语料库还没取回来时的单句接口（仍排除刚显示那句）
function quoteViaApi() {
  fetch("./api/get-notes.php?rand=1&prev=" + encodeURIComponent(quoteLast) + "&_t=" + Date.now(), { cache: "no-store" })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data && data.text) typeQuote(data.text, data.speed || quoteSpeed);
    })
    .catch(function () {});
}

function loadQuoteList(cb) {
  fetch("./api/get-notes.php?all=1&_t=" + Date.now(), { cache: "no-store" })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data && data.list && data.list.length) {
        if (data.active !== quoteActive) {   // 换了语料文件 → 旧袋子作废
          quoteActive = data.active || '';
          quoteBag = [];
          quoteRecent = [];
        }
        quoteList = data.list;
        if (data.speed) quoteSpeed = Number(data.speed) || quoteSpeed;
        cb(true);
      } else {
        cb(false);
      }
    })
    .catch(function () { cb(false); });
}

function initQuotes() {
  var btn = document.getElementById("quotesBtn");
  if (btn) btn.addEventListener("click", showNextQuote);
  loadQuoteList(function (ok) {
    if (ok) showNextQuote(); else quoteViaApi();
  });
}

function typeQuote(text, speed) {
  quotesGen++;
  var gen = quotesGen;
  var el = document.getElementById("quotesText");
  if (!el) return;
  quoteLast = text || '';   // 先记下来：洗牌袋靠它避免新一轮第一句撞车
  if (text) {
    var ri = quoteRecent.indexOf(text);
    if (ri >= 0) quoteRecent.splice(ri, 1);
    quoteRecent.push(text);
    while (quoteRecent.length > QUOTE_GAP) quoteRecent.shift();
  }
  el.textContent = "";
  if (!text) return;
  var chars = Array.from(text);
  var i = 0;
  function next() {
    if (gen !== quotesGen) return;
    if (i < chars.length) {
      el.textContent += chars[i];
      i++;
      setTimeout(next, speed);
    } else {
      var cursor = el.querySelector(".typed-cursor");
      if (cursor) cursor.style.display = "none";
    }
  }
  // 添加闪烁光标
  var span = document.createElement("span");
  span.className = "typed-cursor";
  span.textContent = "|";
  el.appendChild(span);
  next();
}

document.addEventListener("DOMContentLoaded", function () {
  var html = document.querySelector("html");
  var themeState = getCookie("themeState") || "Light";

  // 预览参数 ?theme=Dark 只影响本次浏览，不写入 Cookie
  var qTheme = "";
  try {
    var m = location.search.match(/[?&]theme=(light|dark)/i);
    if (m) qTheme = m[1].toLowerCase() === "dark" ? "Dark" : "Light";
  } catch (e) { }

  function changeTheme(theme, persist) {
    html.dataset.theme = theme;
    if (persist !== false) setCookie("themeState", theme, 365);
    themeState = theme;
    // 毛玻璃卡片底色由 CSS（html.glass-on + --glass_pct）自动适配明暗，无需在此更新
  }

  var checkbox = document.getElementById("myonoffswitch");
  var initialTheme = qTheme || themeState;
  if (checkbox) {
    checkbox.addEventListener("change", function () {
      changeTheme(themeState === "Dark" ? "Light" : "Dark");
    });
    if (initialTheme === "Dark") checkbox.checked = false;
  }

  changeTheme(initialTheme, qTheme ? false : true);

  document.querySelectorAll(".projectItem").forEach(function (btn) {
    var add = function () { btn.classList.add("pressed"); };
    var rm  = function () { btn.classList.remove("pressed"); };
    btn.addEventListener("mousedown", add);
    btn.addEventListener("mouseup", rm);
    btn.addEventListener("mouseleave", rm);
    btn.addEventListener("touchstart", add);
    btn.addEventListener("touchend", rm);
    btn.addEventListener("touchcancel", rm);
  });

  loadConfig();
  loadAvatar();
  loadBiliStats();
  loadLinks();
  loadSites();
  loadNow();
  loadPosts();
  loadPhotos();
  initSnake();
  initQuotes();

  var tc = document.querySelector(".tc");
  var tcMain = document.querySelector(".tc-main");
  if (tc) tc.addEventListener("click", pop);
  if (tcMain) tcMain.addEventListener("click", function (e) { e.stopPropagation(); });
});

var loader = document.querySelector("#zyyo-loading");
window.addEventListener("load", function () {
  setTimeout(function () { loader.style.opacity = "0"; }, 100);
});