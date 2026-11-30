/* ==========================================================================
   壁纸场景：水墨晕染（ink）—— 亮色主题专用
   --------------------------------------------------------------------------
   为什么不是「把黑洞换个颜色」：
     暗色是黑底加光，加法混合越叠越亮才好看；亮色是米白底，往上加光只会
     更白、看不出，还容易把深色文字压糊。所以这里反着来 —— 用极淡的墨色
     「减」出层次，走标准 alpha 混合，一帧只有一次全屏 draw call。

   做法：
     · 5 团大墨迹铺在整页四角与中心，中心被不透明卡片挡住，露出的是边缘；
     · 每团用 3 层 fbm 噪声把边缘推得毛毛的，模拟墨在宣纸上洇开；
       再叠一圈断续的「边缘沉积」，像水痕停在纸上；
     · 漂移周期 100 秒以上、幅度只有视口的 3%，看着几乎静止但不会死板；
     · 多团重叠用 1 - exp(-x) 软饱和，永远不会叠出一块黑斑；
     · 墨色 = 深暖灰掺约三成当前主题色，四套皮肤下都还是「墨」而不是彩色光斑。

   ⚠ 与黑洞的管线差异（改之前必读）：
     黑洞片元自己预乘 alpha 后用 gl.ONE/ONE 做加法；
     本场景输出「未预乘」的 vec4(墨色, a)，靠
     blendFuncSeparate(SRC_ALPHA, ONE_MINUS_SRC_ALPHA, ONE, ONE_MINUS_SRC_ALPHA)
     让混合器完成预乘。画布仍是 premultipliedAlpha:true，两种写法都自洽，
     但**不能混用**：在这里改成加法会把白底直接烧成一片死白。
   ========================================================================== */
(function (window) {
  'use strict';

  if (!window.Wallpaper || !window.Wallpaper.register) return;

  var VS = [
    'attribute vec2 aCorner;',
    'varying vec2 vUV;',
    'void main() {',
    '  vUV = aCorner * 0.5 + 0.5;',
    '  gl_Position = vec4(aCorner, 0.0, 1.0);',
    '}'
  ].join('\n');

  var FS = [
    'precision mediump float;',
    'varying vec2 vUV;',
    'uniform float uTime;',
    'uniform float uAspect;',
    'uniform vec3  uInk;',
    'uniform float uOpacity;',
    'uniform vec4  uBlots[5];',   // xy 中心 / z 半径 / w 浓度

    // 无 sin 的 hash：全屏逐像素跑 5 团 × 多次噪声，省掉三角函数很关键
    'float hash21(vec2 p) {',
    '  vec3 p3 = fract(vec3(p.xyx) * 0.1031);',
    '  p3 += dot(p3, p3.yzx + 33.33);',
    '  return fract((p3.x + p3.y) * p3.z);',
    '}',
    'float noise(vec2 p) {',
    '  vec2 i = floor(p), f = fract(p);',
    '  vec2 u = f * f * (3.0 - 2.0 * f);',
    '  return mix(mix(hash21(i), hash21(i + vec2(1.0, 0.0)), u.x),',
    '             mix(hash21(i + vec2(0.0, 1.0)), hash21(i + vec2(1.0, 1.0)), u.x), u.y);',
    '}',
    'float fbm(vec2 p) {',
    '  float v = 0.0, a = 0.5;',
    '  for (int i = 0; i < 3; i++) { v += a * noise(p); p *= 2.03; a *= 0.5; }',
    '  return v;',
    '}',

    'void main() {',
    '  vec2 p = vec2(vUV.x, 1.0 - vUV.y);',   // 转成 CSS 方向：左上为原点
    '  vec2 q0 = vec2(p.x * uAspect, p.y);',  // 以视口高度为单位，圆不会被宽屏拉扁
    '  float ink = 0.0;',
    '  for (int i = 0; i < 5; i++) {',
    '    vec4 b = uBlots[i];',
    '    vec2 q = q0 - vec2(b.x * uAspect, b.y);',
    '    float d = length(q) / b.z;',
    '    float n = fbm(q * 3.4 + vec2(uTime * 0.010, -uTime * 0.007) + float(i) * 5.7);',
    '    float fine = noise(q * 8.5 - vec2(uTime * 0.006, uTime * 0.004) + float(i) * 2.9);',
    '    float dd = d + (n - 0.5) * 0.46 + (fine - 0.5) * 0.10;',
    '    float core = 1.0 - smoothstep(0.08, 1.02, dd);',
    '    float deep = 1.0 - smoothstep(0.02, 0.50, dd);',
    '    float rim = smoothstep(0.60, 0.82, dd) * (1.0 - smoothstep(0.82, 1.04, dd)) * (0.35 + 0.65 * fine);',
    '    float grain = 0.62 + 0.76 * fine;',
    '    ink += (core * grain + deep * 0.55 + rim * 0.85) * b.w;',
    '  }',
    '  float a = (1.0 - exp(-ink * 1.05)) * uOpacity;',
    '  gl_FragColor = vec4(uInk, a);',
    '}'
  ].join('\n');

  /* 中心(0~1)、半径(按视高)、浓度、漂移相位与速度。
     四角各一团 + 中心一团极淡的底云；整页构图，不跟着内容区跑。 */
  var BLOTS = [
    { x: 0.15, y: 0.20, r: 0.36, w: 1.00, px: 0.00, py: 1.30, sp: 0.055 },
    { x: 0.86, y: 0.76, r: 0.42, w: 0.92, px: 2.10, py: 0.40, sp: 0.043 },
    { x: 0.74, y: 0.10, r: 0.28, w: 0.70, px: 4.20, py: 2.60, sp: 0.061 },
    { x: 0.24, y: 0.88, r: 0.32, w: 0.78, px: 1.10, py: 3.90, sp: 0.050 },
    { x: 0.50, y: 0.52, r: 0.62, w: 0.16, px: 3.30, py: 5.10, sp: 0.037 }
  ];

  // 数组 uniform 必须按名字里的 [0] 查 location，打包成一个 vec4 数组
  // 也把片元 uniform 占用压到 ~9 个 vector，低端设备不会链接失败。
  var UNIFORMS = ['uTime', 'uAspect', 'uInk', 'uOpacity', 'uBlots[0]'];

  function clamp(v, a, b) { return v < a ? a : (v > b ? b : v); }

  function mix3(a, b, t) {
    return [
      a[0] + (b[0] - a[0]) * t,
      a[1] + (b[1] - a[1]) * t,
      a[2] + (b[2] - a[2]) * t
    ];
  }

  Wallpaper.register('ink', function (ctx) {
    var gl = ctx.gl;
    var canvas = ctx.canvas;

    var W = ctx.width, H = ctx.height, DPR = ctx.dpr || 1;
    var intensity = ctx.intensity || 1;

    var prog = null, bufQuad = null;
    var inkCol = [0.18, 0.17, 0.16];
    var blotArr = new Float32Array(BLOTS.length * 4);

    gl.disable(gl.DEPTH_TEST);
    gl.disable(gl.CULL_FACE);
    gl.enable(gl.BLEND);

    /* ---- 编译工具 ---- */

    function compile(type, src) {
      var s = gl.createShader(type);
      gl.shaderSource(s, src);
      gl.compileShader(s);
      if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) {
        if (window.console) console.warn('[壁纸] 水墨着色器编译失败：', gl.getShaderInfoLog(s), src);
        gl.deleteShader(s);
        return null;
      }
      return s;
    }

    function program() {
      var v = compile(gl.VERTEX_SHADER, VS);
      var f = compile(gl.FRAGMENT_SHADER, FS);
      if (!v || !f) return null;
      var p = gl.createProgram();
      gl.attachShader(p, v);
      gl.attachShader(p, f);
      gl.linkProgram(p);
      gl.deleteShader(v);
      gl.deleteShader(f);
      if (!gl.getProgramParameter(p, gl.LINK_STATUS)) {
        if (window.console) console.warn('[壁纸] 水墨着色器链接失败', gl.getProgramInfoLog(p));
        gl.deleteProgram(p);
        return null;
      }
      var o = { p: p, a: {}, u: {} };
      o.a.aCorner = gl.getAttribLocation(p, 'aCorner');
      for (var i = 0; i < UNIFORMS.length; i++) {
        o.u[UNIFORMS[i].replace(/\[0\]$/, '')] = gl.getUniformLocation(p, UNIFORMS[i]);
      }
      return o;
    }

    /* ---- 主题色 ---- */

    function applyTheme(theme) {
      var accent = (theme && theme.accent) || [0.75, 0.44, 0.31];
      inkCol = mix3([0.18, 0.17, 0.16], accent, 0.32);
    }

    /* ---- 每帧的墨团位置 ---- */

    function updateBlots(t) {
      for (var i = 0; i < BLOTS.length; i++) {
        var b = BLOTS[i];
        var o = i * 4;
        blotArr[o]     = b.x + Math.sin(t * b.sp + b.px) * 0.030;
        blotArr[o + 1] = b.y + Math.cos(t * b.sp * 0.83 + b.py) * 0.026;
        blotArr[o + 2] = b.r * (1 + 0.07 * Math.sin(t * b.sp * 0.61 + b.px * 1.7));
        blotArr[o + 3] = b.w;
      }
    }

    /* ---- 初始化 ---- */

    prog = program();
    if (!prog) return null;
    bufQuad = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, bufQuad);
    gl.bufferData(gl.ARRAY_BUFFER,
      new Float32Array([-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1]), gl.STATIC_DRAW);

    applyTheme(ctx.theme);
    updateBlots(0);

    /* ---- 绘制 ---- */

    function draw(t) {
      gl.viewport(0, 0, canvas.width, canvas.height);
      gl.clearColor(0, 0, 0, 0);
      gl.clear(gl.COLOR_BUFFER_BIT);

      gl.blendEquation(gl.FUNC_ADD);
      gl.blendFuncSeparate(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA, gl.ONE, gl.ONE_MINUS_SRC_ALPHA);

      gl.useProgram(prog.p);
      var u = prog.u;
      // 默认 intensity=0.65 是当初给黑洞压过亮的值；这里归一化成 1.0，
      // 于是同一个配置在明暗两种场景下都是「刚好看得见」的档位。
      var k = clamp(intensity / 0.65, 0.25, 2.2);
      if (u.uTime) gl.uniform1f(u.uTime, t);
      if (u.uAspect) gl.uniform1f(u.uAspect, W / Math.max(1, H));
      if (u.uInk) gl.uniform3f(u.uInk, inkCol[0], inkCol[1], inkCol[2]);
      if (u.uOpacity) gl.uniform1f(u.uOpacity, 0.21 * k);
      updateBlots(t);
      if (u.uBlots) gl.uniform4fv(u.uBlots, blotArr);

      gl.bindBuffer(gl.ARRAY_BUFFER, bufQuad);
      gl.enableVertexAttribArray(prog.a.aCorner);
      gl.vertexAttribPointer(prog.a.aCorner, 2, gl.FLOAT, false, 8, 0);
      gl.drawArrays(gl.TRIANGLES, 0, 6);
    }

    /* ---- 对外 ---- */

    return {
      ready: true,

      resize: function (w, h, dpr) {
        W = w; H = h; DPR = dpr || 1;
      },

      setTheme: function (theme) {
        applyTheme(theme);
      },

      frame: function (t) {
        draw(t || 0);
      },

      dispose: function () {
        if (bufQuad) gl.deleteBuffer(bufQuad);
        if (prog && prog.p) gl.deleteProgram(prog.p);
        bufQuad = null;
        prog = null;
      }
    };
  });

})(window);
