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
  // 头像显隐
  var avatarEls = document.querySelectorAll("#avatarLeft, #avatarRight, #avatarLeftFrame, #avatarRightFrame");
  avatarEls.forEach(function (el) {
    el.style.display = cfg.showAvatar === "0" ? "none" : "";
  });
  // Bilibili 显隐
  var bili = document.getElementById("biliStats");
  if (bili) bili.style.display = cfg.showBilibili === "0" ? "none" : "";
  // 贪吃蛇显隐
  var snake = document.getElementById("snakeContainer");
  if (snake) snake.style.display = cfg.showSnake === "0" ? "none" : "";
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
  // 背景图
  if (cfg.bgImage) {
    document.documentElement.style.setProperty('--bg_image', 'url(' + cfg.bgImage + ')');
  }
  // 毛玻璃模糊
  if (cfg.bgBlur && parseInt(cfg.bgBlur) > 0) {
    var blur = parseInt(cfg.bgBlur) + 'px';
    document.documentElement.style.setProperty('--bg_blur', blur);
    document.documentElement.style.setProperty('--item_bg_alpha', 'rgba(255,255,255,0.55)');
  }
  // 遮罩不透明度
  if (cfg.bgOverlayOpacity) {
    document.documentElement.style.setProperty('--bg_overlay_opacity', cfg.bgOverlayOpacity);
  }
  // 主题色
  if (cfg.themeColor) {
    document.documentElement.style.setProperty('--purple_text_color', cfg.themeColor);
    document.documentElement.style.setProperty('--gradient', 'linear-gradient(120deg, ' + cfg.themeColor + ', ' + cfg.themeColor + '88 30%, ' + cfg.themeColor + '55 60%)');
  }
  // 自定义 CSS
  if (cfg.customCss) {
    var s = document.createElement("style");
    s.textContent = cfg.customCss;
    document.head.appendChild(s);
  }
  // 自定义 head 代码
  if (cfg.customHeadCode) {
    var d = document.createElement("div");
    d.innerHTML = cfg.customHeadCode;
    while (d.firstChild) document.head.appendChild(d.firstChild);
  }
  // 站点卡片 (顺序: 博客、相册、工具箱、百宝箱)
  updateCards("siteCardsContainer", 0, cfg.siteBlogName, cfg.siteBlogDesc, cfg.siteBlogLink);
  updateCards("siteCardsContainer", 1, cfg.siteGalleryName, cfg.siteGalleryDesc, cfg.siteGalleryLink);
  updateCards("siteCardsContainer", 2, cfg.siteToolboxName, cfg.siteToolboxDesc, cfg.siteToolboxLink);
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
  document.getElementById("announcementContent").innerHTML = marked.parse(a.content || "");
  document.getElementById("announcementMeta").textContent = (a.updatedAt ? "更新于 " + a.updatedAt : "发布于 " + a.createdAt);
  document.querySelectorAll(".bulletin-item").forEach(function (el, i) {
    el.classList.toggle("active", i === idx);
  });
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
    })
    .catch(function () {});
}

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
        img.src = s.icon || "./static/img/favicon.ico";
        img.onerror = function () { this.src = "./static/img/favicon.ico"; };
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
var SPEED = 1.5;
var SEG_GAP = 8;
var EAT_PAUSE = 0;
var PAUSE_FRAMES = 8;
var path = [];
var pathIdx = 0;

function initSnake() {
  fetch("./api/get-github.php")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data.weeks && data.weeks.length > 0) {
        buildCells(data.weeks);
        buildOverlay();
        buildEatOrder();
        resetSnake();
        startAnim();
        console.log("Snake init OK, cells:", cells.length, "eatOrder:", eatOrder.length);
      }
    })
    .catch(function (e) { console.error("Snake init error:", e); });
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

function initQuotes() {
  var btn = document.getElementById("quotesBtn");
  if (btn) btn.addEventListener("click", function () {
    var cur = document.getElementById("quotesText");
    var prev = cur ? cur.textContent.replace(/\|$/, '').trim() : '';
    fetch("./api/get-notes.php?rand=1&prev=" + encodeURIComponent(prev))
      .then(function (r) { return r.json(); })
      .then(function (data) {
        typeQuote(data.text, data.speed);
      });
  });
  fetch("./api/get-notes.php")
    .then(function (r) { return r.json(); })
    .then(function (data) {
      typeQuote(data.text, data.speed);
    });
}

function typeQuote(text, speed) {
  quotesGen++;
  var gen = quotesGen;
  var el = document.getElementById("quotesText");
  if (!el) return;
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

  function changeTheme(theme) {
    html.dataset.theme = theme;
    setCookie("themeState", theme, 365);
    themeState = theme;
    // 同步更新毛玻璃背景色
    var blur = document.documentElement.style.getPropertyValue('--bg_blur');
    if (blur && blur !== '0px') {
      var alpha = theme === 'Dark' ? 'rgba(30,30,30,0.6)' : 'rgba(255,255,255,0.55)';
      document.documentElement.style.setProperty('--item_bg_alpha', alpha);
    }
  }

  var checkbox = document.getElementById("myonoffswitch");
  if (checkbox) {
    checkbox.addEventListener("change", function () {
      changeTheme(themeState === "Dark" ? "Light" : "Dark");
    });
    if (themeState === "Dark") checkbox.checked = false;
  }

  changeTheme(themeState);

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