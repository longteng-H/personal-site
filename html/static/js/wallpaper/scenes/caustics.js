/* ==========================================================================
   壁纸场景：焦散光斑（caustics）—— 亮色主题专用
   --------------------------------------------------------------------------
   灵感是「阳光透过水波/玻璃，投在米白桌面上的那几片流动光斑」。

   和水墨（ink）的根本差别：
     水墨是**减光**——把纸一层层弄暗，白底上容易读成"没擦干净的污渍"；
     焦散是**加光**——只把局部推到比底色更亮，暗的地方一动不动。
     白底能提供的亮度空间只有 10 级（#f5f5f0 → #fff），所以这里不靠
     "整体变亮"，而靠三件事让光斑站得住：
       1. 极窄的亮峰（pow 锐化），亮线之外 alpha 直接归零 → 边缘锐利，好辨认；
       2. 暖色调（B 通道压到 0.89），色相变化比 5 级明度更容易被眼睛抓住；
       3. 亮线在动 —— 运动本身就足以让人看见，不需要画得很浓。

   做法：
     · 两层「脊状噪声」（1 - |2n-1|）网格，一大一小、反向漂移，交叉处叠加成亮点，
       这就是焦散的节点；轻微域扭曲让网格像被水波推开，不是规则的布纹；
     · 一张低频掩码把光斑收在几片区域里，其余留白保持干净 —— 不加掩码会整屏泛白；
     · 主漂移约 50 秒一个来回，细纹 20 秒级，比水墨（100 秒以上）明显快一档；
     · 颜色两端都保证明度 ≥ 底色：核心 (1, .995, .975)、边缘 (1, .955, .895)，
       任何 alpha 下都不会把页面压暗，只会更暖更亮。

   ⚠ 管线：与水墨相同，标准 alpha 混合输出未预乘颜色
     blendFuncSeparate(SRC_ALPHA, ONE_MINUS_SRC_ALPHA, ONE, ONE_MINUS_SRC_ALPHA)。
     **绝对不能改成加法混合**：加法在白底上会直接把整屏烧成死白，什么都没有。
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
    'uniform vec3  uWarm;',
    'uniform vec3  uCore;',
    'uniform float uOpacity;',
    'uniform float uScale;',
    'uniform vec3  uShade;',

    // 无 sin 的 hash：全屏逐像素跑三次 fbm，三角函数要省掉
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
    '  for (int i = 0; i < 3; i++) { v += a * noise(p); p = p * 2.07 + 7.3; a *= 0.5; }',
    '  return v;',
    '}',

    'void main() {',
    '  vec2 p = vec2(vUV.x, 1.0 - vUV.y);',      // 左上为原点，方便心算位置
    '  vec2 q = vec2(p.x * uAspect, p.y);',      // 以视口高度为单位，网格不被宽屏拉扁
    '  float t = uTime;',

      // 光路缓慢游动：两个不同周期叠加，避免看出"来回摆"的机械感
    '  vec2 flow = vec2(',
    '    sin(t * 0.285) * 0.085 + sin(t * 0.113 + 1.7) * 0.030,',
    '    cos(t * 0.232 + 0.6) * 0.060 + cos(t * 0.078 + 3.1) * 0.022',
    '  );',

      /* 波纹用「单层噪声的等值线」而不是 fbm 的脊：
         fbm 三层叠加后处处平滑，取脊只会得到一片柔光（那就是上一版的"雾"）。
         单层噪声在 n≈0.5 处形成一条细线，再各向异性拉开 —— 横一组、纵一组，
         交叉处自然成为焦散最亮的节点。 */
    '  vec2 warp = vec2(',
    '    noise(q * 0.85 + flow * 2.2 + t * 0.046),',
    '    noise(q * 0.85 - flow * 1.9 + 3.7 - t * 0.038)',
    '  ) - 0.5;',
    '  vec2 w = q * uScale + warp * 0.38 + flow * 1.6;',

      // 横向波纹（沿 x 拉长）
    '  float a1 = noise(vec2(w.x * 0.58, w.y * 1.95));',
    '  float h1 = 1.0 - abs(a1 * 2.0 - 1.0);',
    '  float r1 = smoothstep(0.935, 0.9992, h1);',

      // 纵向波纹（同频、错相位），与横向交叉成网
    '  float a2 = noise(vec2(w.x * 2.15 + warp.y * 0.85, w.y * 0.82) + 11.3);',
    '  float r2 = smoothstep(0.945, 0.9994, 1.0 - abs(a2 * 2.0 - 1.0));',

      // 交叉节点最亮 —— 焦散最亮的永远是两条线的交点
    '  float c = r1 + r2 * 0.78 + r1 * r2 * 1.85;',

      // 低频掩码：只有几片"光落下来的地方"有效，其余留白必须干净
    '  float m = fbm(q * 1.05 + flow * 1.6 + vec2(t * 0.010, -t * 0.008));',
    '  m = smoothstep(0.40, 0.68, m);',
    '  float zone = 0.05 + 0.95 * m;',
    '  c *= zone;',

      /* 光斑周围的极淡暗边：
         白底能提供的"加亮"上限只有 10 级（#f5f5f0→#fff），单靠加亮是画不出
         形体的 —— 白纸打白光还是白纸。真实焦散的亮线两侧本来就有被"抽走光"
         的暗区，这里按同样的位置取一条窄带（h1 的等值线外圈），
         压暗量控制在 −6~−8 级、颜色是暖中性灰，读作"阴影"而不是"污渍"。 */
    '  float shade = smoothstep(0.66, 0.935, h1) * (1.0 - smoothstep(0.935, 0.978, h1));',
    '  shade *= zone;',

    '  c = clamp(c, 0.0, 1.0);',
      // alpha 用平方：低强度区域几乎不可见，亮线才立得住
    '  float litA = c * c * uOpacity;',
    '  float shadeA = clamp(shade, 0.0, 1.0) * 0.17 * uOpacity;',
    '  vec3 litCol = mix(uWarm, uCore, clamp(c * 1.35, 0.0, 1.0));',
      // 标准 over 合成：暗边在下、亮线在上，一次全屏 draw 出两个层
    '  float aOut = litA + shadeA * (1.0 - litA);',
    '  vec3 colOut = (litCol * litA + uShade * shadeA * (1.0 - litA)) / max(aOut, 0.0001);',
    '  gl_FragColor = vec4(colOut, aOut);',
    '}'
  ].join('\n');

  var UNIFORMS = ['uTime', 'uAspect', 'uWarm', 'uCore', 'uOpacity', 'uScale', 'uShade'];

  var WARM = [1.0, 0.973, 0.910];   // 暖光边缘 (255,248,232)：明度 248 > 底色 245，仍属"加亮"
  var CORE = [1.0, 0.998, 0.988];   // 亮斑核心 (255,254,252)，几乎纯白
  var SHADE = [0.760, 0.745, 0.715]; // 亮线外圈的极淡暖灰暗边 (194,190,182)

  function clamp(v, a, b) { return v < a ? a : (v > b ? b : v); }

  Wallpaper.register('caustics', function (ctx) {
    var gl = ctx.gl;
    var canvas = ctx.canvas;

    var W = ctx.width, H = ctx.height, DPR = ctx.dpr || 1;
    var intensity = ctx.intensity || 1;

    var prog = null, bufQuad = null;
    var warm = WARM.slice(), core = CORE.slice();
    var scale = 7.0;

    gl.disable(gl.DEPTH_TEST);
    gl.disable(gl.CULL_FACE);
    gl.enable(gl.BLEND);

    function compile(type, src) {
      var s = gl.createShader(type);
      gl.shaderSource(s, src);
      gl.compileShader(s);
      if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) {
        if (window.console) console.warn('[壁纸] 焦散着色器编译失败：', gl.getShaderInfoLog(s), src);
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
        if (window.console) console.warn('[壁纸] 焦散着色器链接失败', gl.getProgramInfoLog(p));
        gl.deleteProgram(p);
        return null;
      }
      var o = { p: p, a: {}, u: {} };
      o.a.aCorner = gl.getAttribLocation(p, 'aCorner');
      for (var i = 0; i < UNIFORMS.length; i++) {
        o.u[UNIFORMS[i]] = gl.getUniformLocation(p, UNIFORMS[i]);
      }
      return o;
    }

    /* 主题色只微调暖光的方向（±0.02），不直接混进去：
       陶土橙混多了会变成一片橙色污迹，那就回到水墨的老问题了。
       ⚠ 两端颜色的明度都必须 ≥ 底色 #f5f5f0 的 245，否则就不再是"加亮"。 */
    function applyTheme(theme) {
      var accent = (theme && theme.accent) || [0.75, 0.44, 0.31];
      warm = [
        1.0,
        clamp(0.973 + (accent[1] - 0.44) * 0.05, 0.95, 0.99),
        clamp(0.910 + (accent[2] - 0.31) * 0.05, 0.88, 0.952)
      ];
      core = [1.0, 0.998, clamp(0.988 + (accent[2] - 0.31) * 0.02, 0.975, 0.995)];
    }

    prog = program();
    if (!prog) return null;
    bufQuad = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, bufQuad);
    gl.bufferData(gl.ARRAY_BUFFER,
      new Float32Array([-1, -1, 1, -1, -1, 1, -1, 1, 1, -1, 1, 1]), gl.STATIC_DRAW);

    applyTheme(ctx.theme);

    function draw(t) {
      gl.viewport(0, 0, canvas.width, canvas.height);
      gl.clearColor(0, 0, 0, 0);
      gl.clear(gl.COLOR_BUFFER_BIT);

      gl.blendEquation(gl.FUNC_ADD);
      gl.blendFuncSeparate(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA, gl.ONE, gl.ONE_MINUS_SRC_ALPHA);

      gl.useProgram(prog.p);
      var u = prog.u;
      // 与水墨同口径：intensity/0.65 归一化，默认配置下 k=1
      var k = clamp(intensity / 0.65, 0.3, 2.0);
      // 窄屏适当放大网格，避免格数太少显得空旷
      var sc = scale * (W < 1280 ? 0.9 : 1.0);
      if (u.uTime) gl.uniform1f(u.uTime, t);
      if (u.uAspect) gl.uniform1f(u.uAspect, W / Math.max(1, H));
      if (u.uWarm) gl.uniform3f(u.uWarm, warm[0], warm[1], warm[2]);
      if (u.uCore) gl.uniform3f(u.uCore, core[0], core[1], core[2]);
      if (u.uOpacity) gl.uniform1f(u.uOpacity, 0.92 * k);
      if (u.uScale) gl.uniform1f(u.uScale, sc);
      if (u.uShade) gl.uniform3f(u.uShade, SHADE[0], SHADE[1], SHADE[2]);

      gl.bindBuffer(gl.ARRAY_BUFFER, bufQuad);
      gl.enableVertexAttribArray(prog.a.aCorner);
      gl.vertexAttribPointer(prog.a.aCorner, 2, gl.FLOAT, false, 8, 0);
      gl.drawArrays(gl.TRIANGLES, 0, 6);
    }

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
