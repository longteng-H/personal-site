/* ==========================================================================
   壁纸场景：粒子黑洞（blackhole）
   --------------------------------------------------------------------------
   做法参考了 GitHub 上几份同类实现（flightlesstux/javascript-blackhole、
   Abhisheksinha1506/blackhole 等，均为 MIT），但**没有直接引它们的代码**，
   原因有两个：
     1. 它们几乎都依赖 three.js 全量 + GLSL 外部文件 + OrbitControls/GUI，
        对一个背景层来说太重（300~600KB），且用 CDN 在本项目环境里取不到。
     2. 它们是可交互的全屏 Demo，带鼠标轨道和参数面板，不适合当壁纸。
   所以这里只沿用了它们的**视觉构成**：吸积盘粒子 + 加法发光 + 光子环 +
   多普勒增亮，用原生 WebGL1 重写成零依赖版本，一帧只做 6 次 draw call。

   粒子方案（"用粒子渲染黑洞"）：
     · 吸积盘：每颗粒子是一个沿运动方向拉长的四边形（不是圆点），
       顶点着色器里按开普勒角速度 ω ∝ r^-1.5 现算位置，CPU 每帧零计算；
     · 光子环 + 外晕：大尺寸软点精灵叠加，替代后处理 bloom；
     · 星空：小点精灵 + 低频闪烁；
     · 事件视界：一个径向渐变的黑色圆盘，压在"远侧"粒子和"近侧"粒子之间，
       于是远侧盘面被黑洞挡住、近侧盘面横在黑洞前面 —— 这一层顺序是
       "看起来像个洞"的关键，不是随便叠的。
   ========================================================================== */
(function (window) {
  'use strict';

  if (!window.Wallpaper || !window.Wallpaper.register) return;

  /* ------------------------------------------------------------ 着色器源码 */

  var VS_DISK = [
    'attribute vec4 aSeed;',      // x 半径(0~1) y 初相 z 厚度 w 亮度/尺寸抖动
    'attribute vec2 aCorner;',    // 四边形角点 -1..1
    'uniform vec2 uRes;',
    'uniform vec2 uCenter;',
    'uniform float uR;',          // 事件视界半径（像素）
    'uniform float uTime;',
    'uniform float uIncl;',       // 盘面倾角：小 = 接近侧视
    'uniform float uLen;',        // 拖尾长度（uR 的比例）
    'uniform float uWid;',
    'uniform vec3 uHot;',
    'uniform vec3 uMid;',
    'uniform vec3 uCool;',
    'uniform float uAlpha;',
    'uniform float uCut;',        // 1 只画一半 / -1 只画另一半 / 0 全画
    'uniform float uMirror;',     // 1 = 上下镜像（透镜顶弧）
    'varying vec3 vCol;',
    'varying vec2 vUV;',
    'varying float vA;',

    'const float R_IN  = 1.06;',
    'const float R_OUT = 2.45;',

    'void main() {',
    '  float rn = aSeed.x;',
    '  float r  = R_IN + (R_OUT - R_IN) * pow(rn, 1.15);',
    '  float w  = 1.0 / pow(r, 1.5);',                 // 开普勒角速度
    '  float th = aSeed.y + uTime * w * 0.42;',
    '  float sy = sin(th);',
    '  float cy = cos(th);',

    '  float keep = 1.0;',
    '  if (uCut > 0.5)  keep = step(0.0, sy);',
    '  if (uCut < -0.5) keep = step(sy, 0.0);',

    '  float ca = cos(uIncl);',
    '  float sa = sin(uIncl);',
    '  float thick = aSeed.z * 0.075 * r;',

    // 盘面 (r,θ) → 倾斜 → 屏幕
    '  float pxw = cy * r;',
    '  float pzw = sy * r;',
    '  float Y = thick * ca - pzw * sa;',
    '  if (uMirror > 0.5) Y = -Y;',

    '  vec2 scr = uCenter + vec2(pxw, Y) * uR;',

    // 屏幕空间切向（拖尾方向）
    '  vec2 ts = vec2(-sy, -cy * sa);',
    '  float tl = length(ts);',
    '  ts = tl > 1e-3 ? ts / tl : vec2(0.0, 1.0);',
    '  vec2 ns = vec2(-ts.y, ts.x);',

    '  float hot = 1.0 - clamp((r - R_IN) / (R_OUT - R_IN), 0.0, 1.0);',
    '  float len = uLen * (0.35 + 1.45 * hot) * (0.7 + aSeed.w * 0.7) * uR;',
    '  float wid = uWid * (0.7 + aSeed.w * 0.7) * uR;',

    '  vec2 pos = scr + ts * (aCorner.x * len) + ns * (aCorner.y * wid);',
    '  vec2 ndc = pos / uRes * 2.0 - 1.0;',
    '  gl_Position = vec4(ndc.x, -ndc.y, 0.0, 1.0);',

    '  vUV = aCorner;',
    '  float dop  = 0.60 + 0.72 * (0.5 + 0.5 * cy);',   // 多普勒：一侧更亮
    '  float rim  = smoothstep(1.02, 1.16, r);',        // 内缘淡入
    '  vec3 c = hot > 0.56',
    '    ? mix(uMid, uHot, clamp((hot - 0.56) / 0.44, 0.0, 1.0))',
    '    : mix(uCool, uMid, clamp(hot / 0.56, 0.0, 1.0));',
    '  vCol = c;',
    // 盘面倾斜后，内缘在上下方向只有约 0.5R（Y 被 sin(uIncl) 压扁），
    // 会伸进事件视界里、把黑球"咬"成一个上圆下方的不规则多边形。
    // 按粒子到洞心的真实屏幕距离淡出，让黑球边界由 void 的圆唯一决定。
    '  float dHole = length((scr - uCenter) / uR);',
    '  float clearance = smoothstep(0.86, 1.14, dHole);',
    '  vA = uAlpha * keep * (0.22 + aSeed.w * 0.78) * pow(hot, 0.95) * dop * rim * clearance;',
    '}'
  ].join('\n');

  var FS_DISK = [
    'precision mediump float;',
    'varying vec3 vCol;',
    'varying vec2 vUV;',
    'varying float vA;',
    'void main() {',
    '  float d = max(abs(vUV.x), abs(vUV.y));',
    '  if (d > 1.0) discard;',
    '  float a = smoothstep(1.0, 0.12, d);',
    // 预乘输出：RGB 自己乘掉 alpha，加法混合才是纯加法
    '  gl_FragColor = vec4(vCol * a * vA, a * vA);',
    '}'
  ].join('\n');

  var VS_POINT = [
    'attribute vec2 aPos;',      // 像素坐标（相对中心）
    'attribute float aSize;',    // 直径（CSS 像素）
    'attribute float aBright;',
    'attribute float aHue;',     // 0 冷 → 1 热
    'uniform vec2 uRes;',
    'uniform vec2 uCenter;',
    'uniform float uRot;',
    'uniform float uScale;',      // aPos 的单位换算成像素（光晕用 R，星空用 1）
    'uniform float uSizeScale;',
    'uniform float uDpr;',
    'uniform float uTime;',
    'uniform float uTwinkle;',
    'uniform vec3 uHot;',
    'uniform vec3 uMid;',
    'uniform vec3 uCool;',
    'uniform float uAlpha;',
    'varying vec3 vCol;',
    'varying float vA;',
    'void main() {',
    '  float c = cos(uRot), s = sin(uRot);',
    '  vec2 v = aPos * uScale;',
    '  vec2 p = vec2(v.x * c - v.y * s, v.x * s + v.y * c);',
    '  vec2 px = uCenter + p;',
    '  vec2 ndc = px / uRes * 2.0 - 1.0;',
    '  gl_Position = vec4(ndc.x, -ndc.y, 0.0, 1.0);',
    '  gl_PointSize = max(1.0, aSize * uSizeScale * uDpr);',
    '  float tw = 0.72 + 0.28 * sin(uTime * 0.7 + aHue * 12.566);',
    '  vA = uAlpha * aBright * mix(1.0, tw, uTwinkle);',
    '  vCol = aHue > 0.5 ? mix(uMid, uHot, (aHue - 0.5) * 2.0)',
    '                    : mix(uCool, uMid, aHue * 2.0);',
    '}'
  ].join('\n');

  var FS_POINT = [
    'precision mediump float;',
    'varying vec3 vCol;',
    'varying float vA;',
    'void main() {',
    '  vec2 d = gl_PointCoord - vec2(0.5);',
    '  float r2 = dot(d, d) * 4.0;',
    '  if (r2 > 1.0) discard;',
    '  float a = pow(1.0 - r2, 2.4);',
    '  gl_FragColor = vec4(vCol * a * vA, a * vA);',
    '}'
  ].join('\n');

  var VS_VOID = [
    'attribute vec2 aCorner;',
    'uniform vec2 uCenter;',
    'uniform vec2 uRes;',
    'uniform float uR;',
    'varying vec2 vUV;',
    'void main() {',
    '  vUV = aCorner;',
    '  vec2 pos = uCenter + aCorner * uR * 1.04;',
    '  vec2 ndc = pos / uRes * 2.0 - 1.0;',
    '  gl_Position = vec4(ndc.x, -ndc.y, 0.0, 1.0);',
    '}'
  ].join('\n');

  var FS_VOID = [
    'precision mediump float;',
    'uniform float uAlpha;',
    'varying vec2 vUV;',
    'void main() {',
    '  float d = length(vUV);',
    '  float a = 1.0 - smoothstep(0.90, 1.0, d);',
    '  gl_FragColor = vec4(0.0, 0.0, 0.0, a * uAlpha);',
    '}'
  ].join('\n');

  /* ------------------------------------------------------------ 场景实现 */

  function clamp(v, a, b) { return v < a ? a : (v > b ? b : v); }

  function mix3(a, b, t) {
    return [
      a[0] + (b[0] - a[0]) * t,
      a[1] + (b[1] - a[1]) * t,
      a[2] + (b[2] - a[2]) * t
    ];
  }

  function scale3(a, k) { return [a[0] * k, a[1] * k, a[2] * k]; }

  Wallpaper.register('blackhole', function (ctx) {
    var gl = ctx.gl;
    var canvas = ctx.canvas;

    var progDisk = null, progPoint = null, progVoid = null;
    var bufDisk = null, bufHalo = null, bufStar = null, bufQuad = null;
    var nDisk = 0, nHalo = 0, nStar = 0;

    var W = ctx.width, H = ctx.height, DPR = ctx.dpr || 1;
    var density = ctx.density || 1;
    var intensity = ctx.intensity || 1;
    var content = ctx.content || null;

    var geo = { cx: 0, cy: 0, R: 60, visible: true };

    var col = {
      hot: [0.99, 0.95, 0.88],
      mid: [0.91, 0.52, 0.37],
      cool: [0.35, 0.13, 0.09]
    };

    var GL = {
      DEPTH_TEST: gl.DEPTH_TEST,
      CULL_FACE: gl.CULL_FACE,
      BLEND: gl.BLEND
    };
    gl.disable(GL.DEPTH_TEST);
    gl.disable(GL.CULL_FACE);
    gl.enable(GL.BLEND);

    /* ---- 编译工具 ---- */

    function compile(type, src) {
      var s = gl.createShader(type);
      gl.shaderSource(s, src);
      gl.compileShader(s);
      if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) {
        var info = gl.getShaderInfoLog(s);
        if (window.console) console.warn('[壁纸] 着色器编译失败：', info, src);
        gl.deleteShader(s);
        return null;
      }
      return s;
    }

    function program(vs, fs, attribs) {
      var v = compile(gl.VERTEX_SHADER, vs);
      var f = compile(gl.FRAGMENT_SHADER, fs);
      if (!v || !f) return null;
      var p = gl.createProgram();
      gl.attachShader(p, v);
      gl.attachShader(p, f);
      gl.linkProgram(p);
      if (!gl.getProgramParameter(p, gl.LINK_STATUS)) {
        if (window.console) console.warn('[壁纸] 链接失败', gl.getProgramInfoLog(p));
        return null;
      }
      var o = { p: p, a: {}, u: {} };
      for (var i = 0; i < attribs.length; i++) o.a[attribs[i]] = gl.getAttribLocation(p, attribs[i]);
      var n = gl.getProgramParameter(p, gl.ACTIVE_UNIFORMS);
      for (var j = 0; j < n; j++) {
        var info = gl.getActiveUniform(p, j);
        var name = info.name.replace(/\[0\]$/, '');
        o.u[name] = gl.getUniformLocation(p, name);
      }
      return o;
    }

    function buf(data, usage) {
      var b = gl.createBuffer();
      gl.bindBuffer(gl.ARRAY_BUFFER, b);
      gl.bufferData(gl.ARRAY_BUFFER, data, usage || gl.STATIC_DRAW);
      return b;
    }

    /* ---- 生成数据 ---- */

    var QUAD = [-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1];

    function buildDisk() {
      nDisk = Math.round(4200 * density);
      nDisk = clamp(nDisk, 400, 8000);
      var arr = new Float32Array(nDisk * 6 * 6);
      var o = 0;
      for (var i = 0; i < nDisk; i++) {
        // 半径分布：pow 让粒子往内缘挤，内圈自然更亮更密
        var rn = Math.pow(Math.random(), 0.75);
        var th = Math.random() * Math.PI * 2;
        var zth = (Math.random() * 2 - 1);
        var br = 0.45 + Math.random() * 0.55;
        for (var k = 0; k < 6; k++) {
          arr[o++] = rn; arr[o++] = th; arr[o++] = zth; arr[o++] = br;
          arr[o++] = QUAD[k * 2]; arr[o++] = QUAD[k * 2 + 1];
        }
      }
      if (bufDisk) gl.deleteBuffer(bufDisk);
      bufDisk = buf(arr);
    }

    function buildHalo() {
      // 光子环：细亮的一圈，必须紧紧贴住视界边缘，粗一点就会变成"甜甜圈"
      var nRing = Math.round(900 * density);
      // 外晕：大而淡的软光，替代后处理 bloom
      var nVeil = Math.round(80 * density);
      nHalo = nRing + nVeil;
      var arr = new Float32Array(nHalo * 5);
      var o = 0, i;
      for (i = 0; i < nRing; i++) {
        var a = Math.random() * Math.PI * 2;
        var rr = 0.995 + Math.random() * 0.045;
        var sz = 7 + Math.random() * 9;
        var br = 0.06 + Math.random() * 0.10;
        arr[o++] = Math.cos(a) * rr; arr[o++] = Math.sin(a) * rr;
        arr[o++] = sz; arr[o++] = br; arr[o++] = 0.8 + Math.random() * 0.2;
      }
      for (i = 0; i < nVeil; i++) {
        var a2 = Math.random() * Math.PI * 2;
        var r2 = 1.0 + Math.random() * 1.15;
        arr[o++] = Math.cos(a2) * r2; arr[o++] = Math.sin(a2) * r2;
        arr[o++] = 80 + Math.random() * 100; arr[o++] = 0.010 + Math.random() * 0.016;
        arr[o++] = 0.35 + Math.random() * 0.4;
      }
      if (bufHalo) gl.deleteBuffer(bufHalo);
      bufHalo = buf(arr);
    }

    function buildStars() {
      nStar = Math.round(320 * density);
      nStar = clamp(nStar, 80, 900);
      var arr = new Float32Array(nStar * 5);
      var o = 0;
      for (var i = 0; i < nStar; i++) {
        // 绝对像素坐标存的；绘制时 uCenter=0、uRot=0，等价于铺满视口
        arr[o++] = Math.random() * W * DPR;
        arr[o++] = Math.random() * H * DPR;
        arr[o++] = 0.8 + Math.random() * 1.5;
        arr[o++] = 0.06 + Math.random() * 0.22;
        arr[o++] = Math.random() * 0.45;   // 偏冷，避免抢吸积盘的颜色
      }
      if (bufStar) gl.deleteBuffer(bufStar);
      bufStar = buf(arr);
    }

    function buildQuad() {
      if (bufQuad) return;
      bufQuad = buf(new Float32Array([-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1]));
    }

    /* ---- 构图：黑洞是整页背景，不是侧边的一枚装饰 ----
       圆心落在视口（也就是内容区）正中，尺度按内容区半宽算：
       吸积盘外缘 ≈ 2.45R（见 VS 的 R_OUT），让它比内容区宽出一截，
       盘的两翼才从卡片左右两侧透出来。中心黑球与内圈被不透明卡片挡住，
       这正是"垫在整体背景后面"该有的样子 —— 卡片浮在宇宙前面，
       滚动时相对滑动，是壁纸而不是贴纸。
       不再用「侧边留白带」判断要不要画：壁纸本身就是整页的。       */

    function layout() {
      var vw = W, vh = H;
      var half = (content && typeof content.width === 'number' && content.width > 0)
        ? content.width / 2
        : Math.min(vw, 1200) / 2;
      var overhang = Math.max(120, vw * 0.10);
      var R = clamp((half + overhang) / 2.45, 150, 420);
      // 内容区在 rail 布局里会偏右；圆心仍对齐内容区中心，避免盘翼一宽一窄
      var cx = (content && typeof content.left === 'number' && typeof content.width === 'number')
        ? content.left + content.width / 2
        : vw * 0.5;
      // 略偏下：把最亮的内圈从顶部标题/统计行挪开，
      // 那些字直接写在透明背景上，压在亮盘上会读不清。
      var cy = vh * 0.56;

      geo.cx = cx; geo.cy = cy; geo.R = R;
      geo.visible = true;
      return { band: Math.max(0, vw / 2 - half) };
    }

    /* ---- 主题色 ---- */

    function applyTheme(theme) {
      var accent = (theme && theme.accent) || [0.91, 0.52, 0.37];
      // 热端：暖白掺一点主题色，避免死白
      // 热端：暖白，但要掺足主题色，否则加法混合会一路叠成死白
      col.hot = mix3([1.0, 0.95, 0.88], accent, 0.62);
      // 中段就是主题色本身 —— 换皮肤/换主题色时整个盘自动跟着走
      col.mid = mix3(accent, [1, 1, 1], 0.04);
      // 冷端：主题色的深色版，最外圈变成暗红余光
      col.cool = mix3(scale3(accent, 0.30), [0.14, 0.04, 0.02], 0.5);
    }

    /* ---- 初始化 ---- */

    progDisk = program(VS_DISK, FS_DISK, ['aSeed', 'aCorner']);
    progPoint = program(VS_POINT, FS_POINT, ['aPos', 'aSize', 'aBright', 'aHue']);
    progVoid = program(VS_VOID, FS_VOID, ['aCorner']);
    if (!progDisk || !progPoint || !progVoid) return null;

    applyTheme(ctx.theme);
    layout();
    buildDisk();
    buildHalo();
    buildStars();
    buildQuad();

    /* ---- 绘制 ---- */

    function usePoints(o, b, stride) {
      gl.bindBuffer(gl.ARRAY_BUFFER, b);
      var A = o.a;
      if (A.aPos >= 0) { gl.enableVertexAttribArray(A.aPos); gl.vertexAttribPointer(A.aPos, 2, gl.FLOAT, false, stride, 0); }
      if (A.aSize >= 0) { gl.enableVertexAttribArray(A.aSize); gl.vertexAttribPointer(A.aSize, 1, gl.FLOAT, false, stride, 8); }
      if (A.aBright >= 0) { gl.enableVertexAttribArray(A.aBright); gl.vertexAttribPointer(A.aBright, 1, gl.FLOAT, false, stride, 12); }
      if (A.aHue >= 0) { gl.enableVertexAttribArray(A.aHue); gl.vertexAttribPointer(A.aHue, 1, gl.FLOAT, false, stride, 16); }
    }

    function useDisk(o) {
      gl.bindBuffer(gl.ARRAY_BUFFER, bufDisk);
      var A = o.a;
      if (A.aSeed >= 0) { gl.enableVertexAttribArray(A.aSeed); gl.vertexAttribPointer(A.aSeed, 4, gl.FLOAT, false, 24, 0); }
      if (A.aCorner >= 0) { gl.enableVertexAttribArray(A.aCorner); gl.vertexAttribPointer(A.aCorner, 2, gl.FLOAT, false, 24, 16); }
    }

    function setColors(o, k) {
      var u = o.u;
      if (u.uHot) gl.uniform3f(u.uHot, col.hot[0] * k, col.hot[1] * k, col.hot[2] * k);
      if (u.uMid) gl.uniform3f(u.uMid, col.mid[0] * k, col.mid[1] * k, col.mid[2] * k);
      if (u.uCool) gl.uniform3f(u.uCool, col.cool[0] * k, col.cool[1] * k, col.cool[2] * k);
    }

    function draw(t) {
      var w = canvas.width, h = canvas.height;
      gl.viewport(0, 0, w, h);
      gl.clearColor(0, 0, 0, 0);
      gl.clear(gl.COLOR_BUFFER_BIT);

      var k = clamp(intensity, 0.15, 2.2);
      var dpr = DPR;
      var resW = W * dpr, resH = H * dpr;
      var cx = geo.cx * dpr, cy = geo.cy * dpr, R = geo.R * dpr;

      // ---------- 1. 远侧盘面（会被黑洞吃掉一半）
      if (geo.visible) {
        gl.blendFuncSeparate(gl.ONE, gl.ONE, gl.ONE, gl.ONE);
        gl.useProgram(progDisk.p);
        useDisk(progDisk);
        var u = progDisk.u;
        gl.uniform2f(u.uRes, resW, resH);
        gl.uniform2f(u.uCenter, cx, cy);
        gl.uniform1f(u.uR, R);
        gl.uniform1f(u.uTime, t);
        gl.uniform1f(u.uIncl, 0.50);
        gl.uniform1f(u.uLen, 0.075);
        gl.uniform1f(u.uWid, 0.010);
        gl.uniform1f(u.uAlpha, 1.9 * k);
        gl.uniform1f(u.uMirror, 0);
        setColors(progDisk, 1.0);

        gl.uniform1f(u.uCut, -1);
        gl.drawArrays(gl.TRIANGLES, 0, nDisk * 6);

        // ---------- 2. 事件视界（压住远侧）
        gl.blendFuncSeparate(gl.ONE, gl.ONE_MINUS_SRC_ALPHA, gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        gl.useProgram(progVoid.p);
        gl.bindBuffer(gl.ARRAY_BUFFER, bufQuad);
        gl.enableVertexAttribArray(progVoid.a.aCorner);
        gl.vertexAttribPointer(progVoid.a.aCorner, 2, gl.FLOAT, false, 8, 0);
        gl.uniform2f(progVoid.u.uCenter, cx, cy);
        gl.uniform2f(progVoid.u.uRes, resW, resH);
        gl.uniform1f(progVoid.u.uR, R);
        gl.uniform1f(progVoid.u.uAlpha, 0.97);
        gl.drawArrays(gl.TRIANGLES, 0, 6);
      }

      // ---------- 3. 光子环 + 外晕 + 星空（全加法）
      gl.blendFuncSeparate(gl.ONE, gl.ONE, gl.ONE, gl.ONE);
      gl.useProgram(progPoint.p);
      var pu = progPoint.u;
      gl.uniform2f(pu.uRes, resW, resH);
      gl.uniform1f(pu.uDpr, dpr);
      gl.uniform1f(pu.uTime, t);
      setColors(progPoint, 1.0);

      if (geo.visible) {
        usePoints(progPoint, bufHalo, 20);
        gl.uniform2f(pu.uCenter, cx, cy);
        gl.uniform1f(pu.uRot, t * 0.12);
        gl.uniform1f(pu.uScale, R);
        gl.uniform1f(pu.uSizeScale, clamp(R / 100, 0.6, 1.8));
        gl.uniform1f(pu.uTwinkle, 0.15);
        gl.uniform1f(pu.uAlpha, 1.5 * k);
        gl.drawArrays(gl.POINTS, 0, nHalo);
      }

      // 星空：即使没有留白放黑洞，也保留一层缓慢闪烁的星点，
      // 只在卡片之间的空隙里露出来，是很轻的一层"活着"的感觉。
      usePoints(progPoint, bufStar, 20);
      gl.uniform2f(pu.uCenter, 0, 0);
      gl.uniform1f(pu.uRot, 0);
      gl.uniform1f(pu.uScale, 1);
      gl.uniform1f(pu.uSizeScale, 1);
      gl.uniform1f(pu.uTwinkle, 0.65);
      gl.uniform1f(pu.uAlpha, 0.85);
      gl.drawArrays(gl.POINTS, 0, nStar);

      // ---------- 4. 近侧盘面（横在黑洞前面）
      if (geo.visible) {
        gl.useProgram(progDisk.p);
        useDisk(progDisk);
        gl.uniform1f(u.uAlpha, 2.1 * k);
        gl.uniform1f(u.uCut, 1);
        gl.drawArrays(gl.TRIANGLES, 0, nDisk * 6);
      }
    }

    /* ---- 对外 ---- */

    return {
      ready: true,

      resize: function (w, h, dpr, dens, cnt) {
        W = w; H = h; DPR = dpr || 1;
        if (dens && dens !== density) { density = dens; buildDisk(); buildHalo(); }
        if (cnt) content = cnt;
        layout();
        buildStars();
      },

      setTheme: function (theme, cnt) {
        applyTheme(theme);
        if (cnt) content = cnt;
        layout();
      },

      frame: function (t, dt) {
        draw(t || 0);
      },

      dispose: function () {
        [bufDisk, bufHalo, bufStar, bufQuad].forEach(function (b) { if (b) gl.deleteBuffer(b); });
        [progDisk, progPoint, progVoid].forEach(function (o) {
          if (o && o.p) gl.deleteProgram(o.p);
        });
        bufDisk = bufHalo = bufStar = bufQuad = null;
        progDisk = progPoint = progVoid = null;
      }
    };
  });

})(window);
