#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
把 html/tools/toy/index.html 的配色层换成「跟随个人网站皮肤」的桥接层。

输入：备份里的 index.html（= 已接入网站、但配色写死的状态）
输出：新的 index.html

原则：
  1. 原 CSS（<style> 里那条 62KB 单行）一个字都不动；
  2. 只把上次加的「站点皮肤」覆盖块整段替换掉；
  3. 每处替换都断言命中次数，防止重复叠加；
  4. 输出前做标签 / 花括号平衡检查。
"""
import re
import sys
import os

sys.stdout.reconfigure(encoding='utf-8')

SRC_DEFAULT = r"F:\ai开发\个人网站\.workbuddy\backup\toy插件-20261109_接入未适配\index.html"
DST_DEFAULT = r"F:\ai开发\个人网站\html\tools\toy\index.html"

# ---------------------------------------------------------------- 新的桥接 CSS
NEW_CSS = r'''
/* ==========================================================================
   站点主题桥接 · 跟随个人网站的皮肤（data-skin）与明暗（data-theme）
   --------------------------------------------------------------------------
   变量来源：../../static/js/theme.js 往 <html> 注入 --x_*，
             再由 ../../static/css/root.css 解析成 --main_bg_color /
             --item_bg_color / --theme_c / --main_text_color 等语义变量；
             ../../static/css/skins.css 按 html[data-skin="…"] 覆盖它们，
             并给出 --sk_radius / --sk_shadow / --sk_border / --sk_border_c /
             --font_family 这组「皮肤性格」token。

   本段只做两件事：
     1. 把玩具自己的调色板（--ink / --cream / --pink …）指向站点语义变量，
        原 CSS 里已有的 var(--ink) 之类就自动跟着走了；
     2. 用一层覆盖规则把原 CSS 里写死的颜色改掉（原 CSS 其余部分一律不动）。

   刻意不跟的两处：舞台的「白色 / 镂空」预览、裁剪框、色板上的白块 ——
   它们代表导出结果的真实底色，必须恒为纯白，否则暗色下用户会误判导出效果。
   ========================================================================== */

/* ---------- 1. 调色板重定向 ---------- */
:root,
html {
  --ink:          var(--main_text_color, #222222);
  --ink-soft:     var(--item_left_text_color, #666666);
  --ink-faint:    color-mix(in srgb, var(--main_text_color, #222) 42%, transparent);
  --cream:        var(--main_bg_color, #f7f3ee);
  --paper:        var(--item_bg_color, #ffffff);
  --paper-strong: var(--item_bg_color, #ffffff);

  /* 强调色整族由 --theme_c 派生：换皮肤 / 改主题色时一起变 */
  --pink:      var(--theme_c, #c07050);
  --pink-deep: var(--theme_c, #a95c40);
  --pink-soft: color-mix(in srgb, var(--theme_c, #c07050) 13%, var(--item_bg_color, #fff));
  --peach:     color-mix(in srgb, var(--theme_c, #c07050) 50%, var(--item_bg_color, #fff));
  --yellow:    color-mix(in srgb, var(--theme_c, #c07050) 26%, #e8c07a);
  --mint:      color-mix(in srgb, var(--theme_c, #c07050) 34%, var(--item_bg_color, #fff));

  /* 原来的「蓝 / 天蓝」是冷色残留，全部归到中性，避免和任何皮肤打架 */
  --blue: color-mix(in srgb, var(--main_text_color, #222) 15%, var(--item_bg_color, #fff));
  --sky:  var(--main_bg_color, #efe9e1);

  /* 文字层级 */
  --navy:      var(--main_text_color, #3f3a35);
  --navy-soft: var(--item_left_text_color, #6b645c);
  --brown:     color-mix(in srgb, var(--theme_c, #c07050) 56%, var(--main_text_color, #222));

  /* 线条与投影：由文字色派生，明暗自动反转 */
  --line:        color-mix(in srgb, var(--main_text_color, #222) 10%, transparent);
  --line-strong: color-mix(in srgb, var(--main_text_color, #222) 17%, transparent);
  --shadow:      0 8px 28px color-mix(in srgb, var(--main_text_color, #222) 13%, transparent);
  --shadow-soft: 0 2px 12px color-mix(in srgb, var(--main_text_color, #222) 8%, transparent);

  /* ---------- 皮肤性格 ----------
     classic 不声明 --sk_*，一律走括号里的回退值（约等于玩具原来的样子）；
     paper 4px 小圆角 / nocturne 16px 大圆角 / brutalist 0px 圆角 + 2px 硬边。 */
  --radius-xl:   calc(var(--sk_radius, 14px) + 2px);
  --radius-lg:   var(--sk_radius, 16px);
  --radius-md:   calc(var(--sk_radius, 12px) * 0.8);
  --radius-pill: 999px;
  --bd-w:        var(--sk_border, 1px);
  --bd-c:        var(--sk_border_c, var(--line));
  --card-shadow: var(--sk_shadow, var(--shadow-soft));
  --font-round:  var(--font_family, "Microsoft YaHei", "PingFang SC", "HarmonyOS Sans SC", sans-serif);
  --font-body:   var(--font_family, "Microsoft YaHei", "PingFang SC", "HarmonyOS Sans SC", sans-serif);
}

/* ---------- 2. 页面与背景 ---------- */
body {
  background: var(--main_bg_color, #f7f3ee);
  color: var(--main_text_color, #222);
}

/* 视频还没起播时露出的底，别再是淡蓝 */
.bg-layer { background: var(--main_bg_color, #f7f3ee); }
.bg-grain { opacity: .10; }

/* 视频上的柔光遮罩：用页面底色晕开（深色模式下不叠，见 §12） */
.bg-scrim {
  background: linear-gradient(102deg,
    color-mix(in srgb, var(--main_bg_color, #f7f3ee) 88%, transparent) 0%,
    color-mix(in srgb, var(--main_bg_color, #f7f3ee) 66%, transparent) 28%,
    color-mix(in srgb, var(--main_bg_color, #f7f3ee) 26%, transparent) 56%,
    transparent 80%);
}

/* 焦散画布已移除：toy 背景只用自带的视频，不引入主站动态壁纸场景 */

/* ---------- 3. 顶栏 ---------- */
.topbar {
  background: linear-gradient(
    color-mix(in srgb, var(--item_bg_color, #fff) 92%, transparent),
    color-mix(in srgb, var(--item_bg_color, #fff) 56%, transparent) 70%,
    transparent);
  -webkit-backdrop-filter: blur(14px) saturate(1.02);
  backdrop-filter: blur(14px) saturate(1.02);
}

/* 顶栏这三个按钮原本写死 #fffcf573（半透明米白）。暗色下如果不盖掉，
   会变成「浅底 + 浅灰字」，文字整个消失 —— 必须让底色跟着 --item_bg_color 走。 */
.video-toggle,
.music-trigger,
.icon-btn {
  color: var(--ink-soft);
  background: color-mix(in srgb, var(--item_bg_color, #fff) 88%, transparent);
  box-shadow: inset 0 0 0 1px var(--line);
}

.video-toggle:hover,
.music-trigger:hover,
.icon-btn:hover {
  color: var(--ink);
  background: color-mix(in srgb, var(--main_text_color, #222) 9%, var(--item_bg_color, #fff));
}

.video-toggle__track { background: var(--line-strong); }
.video-toggle__track i { background: var(--item_bg_color, #fff); }
.video-toggle[aria-pressed="false"] .video-toggle__track {
  background: color-mix(in srgb, var(--main_text_color, #222) 12%, transparent);
}

.brand__mark {
  background: var(--item_bg_color, #fff);
  border: var(--bd-w) solid var(--bd-c);
  border-radius: var(--radius-lg);
  box-shadow: var(--card-shadow);
}

/* ---------- 4. 卡片 ---------- */
.panel {
  background: var(--item_bg_color, #fff);
  border: var(--bd-w) solid var(--bd-c);
  border-radius: var(--radius-xl);
  box-shadow: var(--card-shadow);
  -webkit-backdrop-filter: none;
  backdrop-filter: none;
}
.panel:before { display: none; }

.panel--side { background: none; border: 0; box-shadow: none; }
.panel--side > * {
  background: var(--item_bg_color, #fff);
  border: var(--bd-w) solid var(--bd-c);
  border-radius: var(--radius-xl);
  box-shadow: var(--card-shadow);
  -webkit-backdrop-filter: none;
  backdrop-filter: none;
}

.settings-card {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 94%, var(--main_bg_color, #f7f3ee));
  border: 1px solid var(--line);
  border-radius: var(--radius-lg);
}
.settings-subhead { border-top: 1px solid var(--line); }
.soft-divider { background: linear-gradient(90deg, transparent, var(--line-strong), transparent); }

.panel-help-btn {
  color: var(--ink-faint);
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, transparent);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
}
.panel-help-btn:hover { color: var(--ink); }

.step-badge {
  background: var(--theme_c, #c07050);
  color: var(--item_bg_color, #fff);
  border-radius: var(--radius-md);
}

/* ---------- 5. 上传区 ---------- */
.drop-card {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 72%, var(--main_bg_color, #f7f3ee));
  border: 2px dashed color-mix(in srgb, var(--theme_c, #c07050) 40%, transparent);
  border-radius: var(--radius-lg);
}
.drop-card:hover,
.drop-card.is-drag {
  background: color-mix(in srgb, var(--theme_c, #c07050) 7%, var(--item_bg_color, #fff));
  border-color: color-mix(in srgb, var(--theme_c, #c07050) 70%, transparent);
}
.drop-card--model {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 72%, var(--main_bg_color, #f7f3ee));
  border-color: color-mix(in srgb, var(--theme_c, #c07050) 40%, transparent);
}
.drop-card__cube {
  color: var(--pink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 10%, var(--item_bg_color, #fff));
  border: 2px solid var(--line-strong);
  border-radius: var(--radius-md);
}
.drop-card__formats { color: var(--ink-faint); }

/* ---------- 6. 分段 / 开关 / 下拉 / 滑杆 ---------- */
.mode-tabs,
.doll-body__seg {
  background: color-mix(in srgb, var(--main_text_color, #222) 6%, transparent);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
}
.mode-tabs__glider,
.doll-body__seg button.is-active {
  background: var(--item_bg_color, #fff);
  border-radius: calc(var(--sk_radius, 12px) * .68);
  box-shadow: var(--shadow-soft);
}
.mode-tab.is-active { color: var(--ink); }

.aspect-switch {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 76%, transparent);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
}
.aspect-switch button.is-active {
  color: var(--ink);
  background: var(--item_bg_color, #fff);
  box-shadow: var(--shadow-soft);
}

.mini-btn,
.anim-toggle {
  background: color-mix(in srgb, var(--theme_c, #c07050) 10%, var(--item_bg_color, #fff));
  border: 1px solid color-mix(in srgb, var(--theme_c, #c07050) 24%, transparent);
  color: var(--pink);
  border-radius: calc(var(--sk_radius, 12px) * .72);
}
.mini-btn:hover,
.anim-toggle:hover {
  background: color-mix(in srgb, var(--theme_c, #c07050) 16%, var(--item_bg_color, #fff));
}
.mini-btn--ghost {
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, transparent);
  border-color: var(--line);
  color: var(--ink-soft);
}

.anim-select__select {
  color: var(--ink);
  background: var(--item_bg_color, #fff);
  border: 1px solid var(--line-strong);
  border-radius: calc(var(--sk_radius, 12px) * .72);
}
.anim-select__select:hover,
.anim-select__select:focus {
  border-color: color-mix(in srgb, var(--theme_c, #c07050) 50%, transparent);
}

.switch-ui { background: color-mix(in srgb, var(--main_text_color, #222) 16%, transparent); }
.switch-ui i { background: var(--item_bg_color, #fff); box-shadow: var(--shadow-soft); }

.anim-bar,
.asset-row {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 74%, var(--main_bg_color, #f7f3ee));
  border: 1px solid var(--line);
  border-radius: var(--radius-lg);
}
.asset-row__thumb { background: color-mix(in srgb, var(--main_text_color, #222) 6%, transparent); }

.select-row {
  background: color-mix(in srgb, var(--main_text_color, #222) 4%, transparent);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
}
.estimate {
  background: color-mix(in srgb, var(--main_text_color, #222) 6%, transparent);
  border-radius: var(--radius-md);
}
.bg-upload {
  background: color-mix(in srgb, var(--main_text_color, #222) 4%, transparent);
  border: 1px dashed var(--line-strong);
  border-radius: var(--radius-md);
}
.bg-upload:hover { border-color: color-mix(in srgb, var(--theme_c, #c07050) 45%, transparent); }
.bg-upload__thumb {
  color: var(--pink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 10%, var(--item_bg_color, #fff));
}
.bg-note {
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, transparent);
  color: var(--ink-soft);
  border-radius: var(--radius-md);
}
.bg-note .icon { color: var(--pink); }

.bg-tabs {
  background: color-mix(in srgb, var(--main_text_color, #222) 6%, transparent);
  border-radius: var(--radius-md);
}
/* 这两个「选中态」原来写死纯白；暗色下会变成刺眼的小白块。
   改用强调色淡染，亮暗两套都读得出选中，又不跳色。 */
.bg-tabs button.is-active,
.crop-ratios button.is-active {
  color: var(--ink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 16%, var(--item_bg_color, #fff));
  box-shadow: var(--shadow-soft),
              inset 0 0 0 1px color-mix(in srgb, var(--theme_c, #c07050) 30%, transparent);
}
/* 这两个色板是「白色 / 镂空」选项本身，必须恒白，不跟主题 */
.swatch--white { background: #fff; }

.bg-note,
.estimate,
.range-row__head output,
.tip-card__star { font-family: var(--font-round); }

.range-row__head output {
  color: var(--pink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 12%, transparent);
}
.range-row__ends { color: var(--ink-faint); }

input[type="range"]::-webkit-slider-runnable-track { background: var(--line-strong); }
input[type="range"]::-moz-range-track { background: var(--line-strong); }
input[type="range"]::-webkit-slider-thumb {
  background: var(--theme_c, #c07050);
  box-shadow: var(--shadow-soft);
}
input[type="range"]::-moz-range-thumb {
  background: var(--theme_c, #c07050);
  box-shadow: var(--shadow-soft);
}

.live-pill {
  color: var(--pink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 12%, transparent);
}
.link-button { color: var(--ink-soft); }

/* ---------- 7. 舞台 ---------- */
.stage-frame {
  background: var(--item_bg_color, #fff);
  border: var(--bd-w) solid var(--bd-c);
  border-radius: calc(var(--sk_radius, 16px) * 2);
  box-shadow: 0 24px 60px color-mix(in srgb, var(--main_text_color, #222) 22%, transparent),
              0 6px 18px color-mix(in srgb, var(--main_text_color, #222) 12%, transparent);
}
/* 导出预览的「白底 / 背景图」不能被主题带跑 */
.stage-frame[data-bg="white"] { background: #fff; }
.stage-frame[data-bg="image"] { background: #efe7da; }

/* 棋盘格只是「透明」的提示，不能比内容还抢眼：用比 --line 更淡的 8% */
.stage-checker {
  background-color: var(--item_bg_color, #fff);
  background-image:
    linear-gradient(45deg,
      color-mix(in srgb, var(--main_text_color, #222) 8%, transparent) 25%,
      transparent 25% 75%,
      color-mix(in srgb, var(--main_text_color, #222) 8%, transparent) 75%),
    linear-gradient(45deg,
      color-mix(in srgb, var(--main_text_color, #222) 8%, transparent) 25%,
      transparent 25% 75%,
      color-mix(in srgb, var(--main_text_color, #222) 8%, transparent) 75%);
}
.stage-frame:after {
  border: 1px solid color-mix(in srgb, var(--main_text_color, #222) 8%, transparent);
  box-shadow: inset 0 0 40px color-mix(in srgb, var(--main_text_color, #222) 4%, transparent);
}
.stage-loading {
  color: var(--ink);
  background: color-mix(in srgb, var(--item_bg_color, #fff) 82%, transparent);
  -webkit-backdrop-filter: blur(11px);
  backdrop-filter: blur(11px);
}
.stage-drag {
  color: var(--pink);
  background: color-mix(in srgb, var(--item_bg_color, #fff) 86%, transparent);
  border: 2px dashed color-mix(in srgb, var(--theme_c, #c07050) 52%, transparent);
  border-radius: calc(var(--sk_radius, 16px) * 1.4);
}
/* 舞台之外的说明胶囊：跟主题走 */
.stage-heading__sub,
.seamless-pill {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 78%, transparent);
  border: 1px solid var(--line-strong);
  color: var(--ink-soft);
}
.stage-chip--ghost {
  background: color-mix(in srgb, var(--item_bg_color, #fff) 78%, transparent);
  border: 1px solid var(--line-strong);
  color: var(--ink);
}

/* 舞台之内的浮标压在「用户上传的图片」上，图片可能任意明暗，
   所以这两处刻意不跟主题：恒定深色胶囊 + 白字，保证任何时候都读得清。
   （和「导出白底预览」同一个道理，属于功能性例外） */
.stage-hint,
.stage-chip {
  color: #fff;
  background: rgba(22, 19, 16, .70);
  border: 1px solid rgba(255, 255, 255, .34);
  -webkit-backdrop-filter: blur(8px);
  backdrop-filter: blur(8px);
}
.stage-frame.has-bg .stage-hint { background: rgba(22, 19, 16, .60); }
.stage-chip--dark,
.stage-chip[data-tone="dark"] {
  color: #fff;
  background: rgba(22, 19, 16, .62);
  border-color: rgba(255, 255, 255, .30);
}

/* ---------- 8. 按钮 ---------- */
.export-button {
  background: var(--theme_c, #c07050);
  border: 1px solid color-mix(in srgb, var(--theme_c, #c07050) 82%, #000);
  border-radius: calc(var(--sk_radius, 16px) * 1.24);
  box-shadow: 0 8px 22px color-mix(in srgb, var(--theme_c, #c07050) 32%, transparent);
  color: #fff;
}
.export-button:hover {
  box-shadow: 0 12px 28px color-mix(in srgb, var(--theme_c, #c07050) 40%, transparent);
  transform: translateY(-2px);
}
.export-button__shine { display: none; }
.export-button.is-empty {
  background: color-mix(in srgb, var(--main_text_color, #222) 22%, var(--item_bg_color, #fff));
  border-color: var(--line-strong);
  box-shadow: none;
}

.solid-button {
  background: var(--theme_c, #c07050);
  color: #fff;
  border-radius: calc(var(--sk_radius, 12px) * .82);
  box-shadow: 0 4px 14px color-mix(in srgb, var(--theme_c, #c07050) 28%, transparent);
}
.solid-button:hover {
  background: color-mix(in srgb, var(--theme_c, #c07050) 88%, #000);
}

.soft-button {
  color: var(--ink-soft);
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, transparent);
  border: 1px solid var(--line);
  border-radius: calc(var(--sk_radius, 12px) * .82);
}
.soft-button:hover {
  background: color-mix(in srgb, var(--main_text_color, #222) 9%, transparent);
  color: var(--ink);
}

.play-button {
  background: var(--theme_c, #c07050);
  border-radius: 50%;
  box-shadow: 0 6px 16px color-mix(in srgb, var(--theme_c, #c07050) 34%, transparent);
}

.progress-track {
  background: color-mix(in srgb, var(--main_text_color, #222) 10%, transparent);
}
.progress-track i {
  background: var(--theme_c, #c07050);
  box-shadow: none;
}
.progress-jelly span {
  background: linear-gradient(var(--line-strong), var(--theme_c, #c07050));
  box-shadow: 0 7px 13px color-mix(in srgb, var(--theme_c, #c07050) 22%, transparent);
}

/* ---------- 9. 弹窗 ---------- */
.modal__backdrop {
  background: color-mix(in srgb, var(--main_text_color, #222) 42%, transparent);
  -webkit-backdrop-filter: blur(12px) saturate(.9);
  backdrop-filter: blur(12px) saturate(.9);
}
.crop-dialog,
.progress-dialog,
.result-dialog,
.help-dialog {
  background: var(--item_bg_color, #fff);
  border: var(--bd-w) solid var(--bd-c);
  border-radius: var(--radius-xl);
  box-shadow: var(--card-shadow);
}

.result-preview {
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, var(--item_bg_color, #fff));
  border: 1px solid var(--line);
  border-radius: var(--radius-lg);
}
.result-preview[data-bg="solid"] { background: #fff; }

.success-mark {
  color: var(--pink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 12%, var(--item_bg_color, #fff));
  border: 1px solid var(--line);
}
.result-stats div,
.help-step {
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, transparent);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
}
.help-note {
  background: color-mix(in srgb, var(--main_text_color, #222) 6%, transparent);
  border-radius: var(--radius-md);
}
.help-step > span {
  background: var(--theme_c, #c07050);
  color: #fff;
}
.toast {
  color: var(--ink);
  background: color-mix(in srgb, var(--item_bg_color, #fff) 94%, transparent);
  border: 1px solid var(--line);
  border-radius: var(--radius-md);
  -webkit-backdrop-filter: blur(14px);
  backdrop-filter: blur(14px);
}

/* ---------- 10. 提示卡 / 音乐面板 / 页脚 ---------- */
.tip-card {
  background:
    radial-gradient(circle at 100% 0,
      color-mix(in srgb, var(--theme_c, #c07050) 14%, transparent),
      transparent 35%),
    var(--item_bg_color, #fff) !important;
  border-radius: var(--radius-lg);
}
.tip-card__star {
  color: var(--pink);
  background: color-mix(in srgb, var(--theme_c, #c07050) 14%, transparent);
  border-radius: calc(var(--sk_radius, 12px) * .6);
}
.tip-card li:before {
  background: color-mix(in srgb, var(--theme_c, #c07050) 12%, transparent);
  color: var(--pink);
}

.music-panel {
  background:
    radial-gradient(circle at 100% 0,
      color-mix(in srgb, var(--theme_c, #c07050) 12%, transparent),
      transparent 32%),
    color-mix(in srgb, var(--item_bg_color, #fff) 97%, transparent);
  border: var(--bd-w) solid var(--bd-c);
  border-radius: var(--radius-xl);
  -webkit-backdrop-filter: blur(26px) saturate(1.08);
  backdrop-filter: blur(26px) saturate(1.08);
}
.music-trigger__cover {
  background: conic-gradient(from 30deg,
    var(--peach), var(--pink), var(--pink-deep), var(--yellow), var(--peach));
}
.music-panel__tag { color: var(--pink); }
.volume-row {
  color: var(--ink-faint);
  background: color-mix(in srgb, var(--main_text_color, #222) 5%, transparent);
  border-radius: var(--radius-md);
}

.app-footer { color: var(--footer_text_color, #4e3e34); }
.footer-dot {
  background: var(--mint);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme_c, #c07050) 14%, transparent);
}

/* ---------- 11. 滚动条 ---------- */
* { scrollbar-color: var(--line-strong) transparent; }
::-webkit-scrollbar-thumb { background: var(--line-strong); border-radius: var(--radius-pill); }
::-webkit-scrollbar-thumb:hover { background: var(--line-strong); filter: brightness(.82); }
::-webkit-scrollbar-track { background: transparent; }

/* ---------- 12. 暗色特化 ----------
   深色模式不叠任何背景遮罩：视频 / 颗粒一律按原样播放。
   通用 .bg-scrim 用的是 --main_bg_color（暗色下本身是深色），
   若不明确清掉，仍会形成一层黑蒙，所以这里显式置 none。 */
html[data-theme="Dark"] {
  color-scheme: dark;   /* 让原生 select 下拉、滚动条一起变深 */
}
html[data-theme="Dark"] .bg-scrim { background: none; }

html[data-theme="Dark"] .stage-frame {
  box-shadow: 0 24px 60px rgba(0, 0, 0, .55), 0 6px 18px rgba(0, 0, 0, .38);
}
html[data-theme="Dark"] .export-button,
html[data-theme="Dark"] .solid-button,
html[data-theme="Dark"] .play-button {
  color: color-mix(in srgb, var(--item_bg_color, #111) 92%, transparent);
}
html[data-theme="Dark"] .modal__backdrop {
  background: rgba(0, 0, 0, .62);
}

/* ---------- 13. 粗野皮肤 ----------
   零圆角 + 2px 硬边 + 硬阴影块，跟首页保持同一套「盖章」语言。 */
html[data-skin="brutalist"] .panel,
html[data-skin="brutalist"] .panel--side > *,
html[data-skin="brutalist"] .brand__mark,
html[data-skin="brutalist"] .stage-frame,
html[data-skin="brutalist"] .export-button,
html[data-skin="brutalist"] .solid-button,
html[data-skin="brutalist"] .soft-button,
html[data-skin="brutalist"] .mini-btn,
html[data-skin="brutalist"] .drop-card,
html[data-skin="brutalist"] .crop-dialog,
html[data-skin="brutalist"] .progress-dialog,
html[data-skin="brutalist"] .result-dialog,
html[data-skin="brutalist"] .help-dialog,
html[data-skin="brutalist"] .music-panel,
html[data-skin="brutalist"] .toast {
  border-radius: 0;
}
html[data-skin="brutalist"] .export-button:hover,
html[data-skin="brutalist"] .solid-button:hover {
  transform: translate(-2px, -2px);
  box-shadow: 4px 4px 0 0 var(--main_text_color, #000);
}

/* ---------- 14. 预设卡 ----------
   两个等宽按钮 + 一行状态提示，跟手感滑杆共用卡片语言。 */
.preset-actions {
  display: flex;
  gap: 8px;
}
.preset-actions .mini-btn {
  flex: 1 1 0;
  min-width: 0;
  height: 34px;
  padding: 0 6px;
  justify-content: center;
  font-size: 11px;
}
.fineprint.is-ok { color: var(--pink-deep); }
.fineprint.is-err { color: #cf5348; }
'''

HEAD_INJECT = '''    <!-- 站点主题：皮肤 / 明暗 / 配色统一由站点配置驱动（路径由页面深度决定） -->
    <link rel="stylesheet" href="../../static/css/root.css" />
    <link rel="stylesheet" href="../../static/css/skins.css" />
    <script src="../../static/js/theme.js" data-title-suffix="Q弹动图生成器"></script>
    <script>
      /* 浏览器地址栏 / 移动端状态栏配色跟着主题走 */
      (function () {
        var meta = document.querySelector('meta[name="theme-color"]');
        if (!meta) return;
        function sync() {
          var dark = document.documentElement.getAttribute('data-theme') === 'Dark';
          var bg = getComputedStyle(document.documentElement)
            .getPropertyValue('--main_bg_color').trim();
          meta.setAttribute('content', bg || (dark ? '#121212' : '#f5f5f0'));
        }
        sync();
        new MutationObserver(sync).observe(document.documentElement, {
          attributes: true, attributeFilter: ['data-theme', 'data-skin']
        });
      })();
    </script>
'''


# ---------------------------------------------------------------- 预设卡 HTML
# 插在左侧面板分隔线之后、第一个设置卡（伸缩手感）之前。
PRESET_HTML = '''
          <details class="settings-card" id="presetCard" open>
            <summary>
              <span class="settings-card__title">
                <svg class="icon"><use href="#i-save" /></svg>
                预设
              </span>
              <span class="settings-card__hint">存一套手感</span>
              <svg class="icon settings-card__chev"><use href="#i-chevron" /></svg>
            </summary>
            <div class="settings-card__body">
              <div class="preset-actions">
                <button class="mini-btn" id="presetSave" type="button">
                  <svg class="icon"><use href="#i-download" /></svg>
                  下载预设
                </button>
                <button class="mini-btn mini-btn--ghost" id="presetLoad" type="button">
                  <svg class="icon"><use href="#i-upload" /></svg>
                  导入预设
                </button>
              </div>
              <input id="presetInput" type="file" accept=".txt,text/plain,.json,application/json" hidden />
              <p class="fineprint" id="presetHint">导出成 txt，换台设备或下次打开时导入它，就能还原这一套手感。</p>
            </div>
          </details>
'''

# ---------------------------------------------------------------- 预设卡 JS
# 定义插在 function Rn2() 之前（同一作用域，能摸到 K2 / I3 / Rn2 / Q2 …）。
PRESET_JS = r'''  /* ============================================================
     预设：把左侧控制面板的整套手感导出成 txt，也能导入还原
     ============================================================ */
  var hpPzNum = {
    bounce: [0, 300], squash: [0, 300], speed: [2, 6], sway: [0, 300], jelly: [0, 300],
    spinSpeed: [1, 6], exposure: [0.5, 1.8], lightIntensity: [0.2, 1.6],
    envIntensity: [0, 2], imgBrightness: [-0.5, 0.5], imgContrast: [0.5, 1.5],
    imgSaturation: [0, 2]
  };
  var hpPzGroups = [
    ['手感', [['bounce', '上下伸缩'], ['squash', '压扁回弹'], ['speed', '伸缩节奏'], ['sway', '左右摇摆'], ['jelly', '果冻胶状'], ['shadow', '柔和投影 true / false']]],
    ['旋转', [['spin', '自动旋转 true / false'], ['spinSpeed', '旋转速度 圈/循环']]],
    ['灯光', [['exposure', '曝光'], ['lightIntensity', '灯光强度'], ['envIntensity', '环境反射']]],
    ['图片调色', [['imgBrightness', '亮度'], ['imgContrast', '对比度'], ['imgSaturation', '饱和度']]],
    ['造型', [['dollBody', '玩偶体型 alex / steve'], ['aspect', '画布比例 1 / 0.75 / 0.5625 / 1.7778 / 1.3333']]]
  ];
  function hpPzPad(e22) { return (e22 < 10 ? '0' : '') + e22; }
  function hpPzHead() {
    let e22 = new Date();
    return e22.getFullYear() + '-' + hpPzPad(e22.getMonth() + 1) + '-' + hpPzPad(e22.getDate()) + ' ' + hpPzPad(e22.getHours()) + ':' + hpPzPad(e22.getMinutes());
  }
  function hpPzText() {
    let e22 = ['# Q弹动图生成器 · 手感预设',
      '# 保存时间：' + hpPzHead(),
      '# 用法：左侧「预设」→「导入预设」，选中本文件即可还原同一套手感。',
      '# 数值可以手动改；# 之后是注释，不会读入。',
      'version = 1',
      ''];
    for (let t4 = 0; t4 < hpPzGroups.length; t4++) {
      e22.push('# —— ' + hpPzGroups[t4][0] + ' ——');
      for (let n4 = 0; n4 < hpPzGroups[t4][1].length; n4++) {
        let r3 = hpPzGroups[t4][1][n4];
        e22.push(r3[0] + ' = ' + String(K2[r3[0]]) + '   # ' + r3[1]);
      }
      e22.push('');
    }
    return e22.join('\n');
  }
  function hpPzParse(e22) {
    let t4 = String(e22 == null ? '' : e22).replace(/^\ufeff/, '').replace(/\r\n?/g, '\n').trim();
    if (!t4) return null;
    let n4 = {};
    if (t4.charAt(0) === '{') {
      try {
        n4 = JSON.parse(t4) || {};
      } catch (e23) {
        return null;
      }
    } else {
      for (let r3 of t4.split('\n')) {
        let i3 = r3.split('#')[0].trim();
        if (!i3) continue;
        let a3 = i3.indexOf('=');
        if (a3 < 1) continue;
        let o3 = i3.slice(0, a3).trim();
        o3 && (n4[o3] = i3.slice(a3 + 1).trim());
      }
    }
    let r3 = {}, i3 = 0;
    for (let a3 in hpPzNum) {
      if (!Object.prototype.hasOwnProperty.call(hpPzNum, a3) || !(a3 in n4)) continue;
      let o3 = Number(n4[a3]);
      if (!isFinite(o3)) continue;
      let s3 = hpPzNum[a3];
      r3[a3] = Math.min(s3[1], Math.max(s3[0], o3)), i3++;
    }
    for (let a3 of ['shadow', 'spin']) {
      if (!(a3 in n4)) continue;
      let o3 = n4[a3];
      r3[a3] = o3 === true || o3 === 1 || /^(true|on|yes|1)$/i.test(String(o3).trim()), i3++;
    }
    if ('dollBody' in n4) {
      let a3 = String(n4.dollBody).trim().toLowerCase();
      (a3 === 'alex' || a3 === 'steve') && (r3.dollBody = a3, i3++);
    }
    if ('aspect' in n4) {
      let a3 = Object.keys(Xt2).map(Number), o3 = Number(n4.aspect), s3 = null;
      if (isFinite(o3)) for (let c3 of a3) if (Math.abs(c3 - o3) < 0.002) {
        s3 = c3;
        break;
      }
      if (s3 === null) {
        let c3 = String(n4.aspect).match(/^\s*(\d+(?:\.\d+)?)\s*[:：/]\s*(\d+(?:\.\d+)?)\s*$/);
        if (c3 && Number(c3[2])) {
          let l3 = Number(c3[1]) / Number(c3[2]);
          for (let u3 of a3) if (Math.abs(u3 - l3) < 0.002) {
            s3 = u3;
            break;
          }
        }
      }
      s3 !== null && (r3.aspect = s3, i3++);
    }
    return i3 ? { data: r3, hit: i3 } : null;
  }
  function hpPzApply(e22) {
    let t4 = e22.data;
    for (let n4 in t4) Object.prototype.hasOwnProperty.call(t4, n4) && (K2[n4] = t4[n4]);
    'dollBody' in t4 && C2('.doll-body__seg button').forEach((r3) => {
      r3.classList.toggle('is-active', r3.dataset.body === K2.dollBody);
    }), Rn2();
    if (I3) {
      if (I3.applyOptions(K2), 'aspect' in t4 && (I3.setAspect(K2.aspect), Q2()), I3.pulse) I3.pulse();
    }
    return W3 && 'dollBody' in t4 && gn2(), Wn2(), Gn2(), Y2(), e22.hit;
  }
  function hpPzHint(e22, t4) {
    let n4 = S2('#presetHint');
    n4 && (n4.textContent = e22, n4.className = 'fineprint' + (t4 ? ' is-' + t4 : ''));
  }
  function hpPzSave() {
    try {
      xe2(new Blob(['\ufeff' + hpPzText()], { type: 'text/plain;charset=utf-8' }), 'Q弹手感预设-' + hpPzHead().replace(/[^\d]/g, '').slice(0, 12) + '.txt'), hpPzHint('已下载当前这套手感，导入这个 txt 就能还原。', 'ok'), $2('预设已保存为 txt', 'success');
    } catch (e22) {
      hpPzHint('导出失败：' + (e22 && e22.message || e22), 'err'), $2('导出失败', 'error');
    }
  }
  function hpPzBind() {
    let e22 = S2('#presetSave'), t4 = S2('#presetLoad'), n4 = S2('#presetInput');
    if (!e22 || !t4 || !n4) return;
    e22.addEventListener('click', hpPzSave), t4.addEventListener('click', () => {
      n4.value = '', n4.click();
    }), n4.addEventListener('change', () => {
      let r3 = n4.files && n4.files[0];
      if (n4.value = '', !r3) return;
      let i3 = new FileReader();
      i3.onload = () => {
        let a3 = hpPzParse(String(i3.result || ''));
        if (!a3) return hpPzHint('这个文件没读到任何预设项，换一个试试。', 'err'), $2('预设格式不对，一项都没读到', 'error');
        let o3 = hpPzApply(a3);
        hpPzHint('已套用「' + r3.name + '」· 命中 ' + o3 + ' 项', 'ok'), $2('已套用预设 ' + o3 + ' 项', 'success');
      }, i3.onerror = () => hpPzHint('文件读不出来，可能已经损坏。', 'err'), i3.readAsText(r3, 'utf-8');
    });
  }
'''


def main():
    src = sys.argv[1] if len(sys.argv) > 1 else SRC_DEFAULT
    # 无参数时输出到正式文件；只给一个参数才就地写回（避免误污染备份）
    dst = sys.argv[2] if len(sys.argv) > 2 else (DST_DEFAULT if len(sys.argv) == 1 else src)

    s = open(src, encoding='utf-8').read()
    log = []

    # ---- 1. 定位并整段替换覆盖块（兼容「未适配版」与「已适配版」两种输入）----
    head = '/* ==========================================================================\n   '
    candidates = [head + '站点皮肤 · 接入个人网站', head + '站点主题桥接']
    found = [m for m in candidates if s.count(m) == 1]
    assert len(found) == 1, f'[覆盖块] 候选命中 {[s.count(m) for m in candidates]}（应恰好一个为 1）'
    marker = found[0]
    start = s.index(marker)
    end = s.index('</style>', start)
    assert end > start, '[旧覆盖块] 结束位置异常'
    old_len = end - start
    s = s[:start] + NEW_CSS.lstrip('\n') + '\n' + s[end:]
    log.append(f'替换覆盖层：{old_len} 字符 → {len(NEW_CSS)} 字符')

    # ---- 2. 背景隔离：摘掉移植自主站壁纸引擎的焦散层（画布 + 着色器脚本）----
    #     视频背景是 toy 自带的，保留；焦散是主站 wallpaper/scenes/caustics.js 的场景，不显示。
    canvas_tag = '<canvas class="bg-caustics" id="bgCaustics" aria-hidden="true"></canvas>'
    n = s.count(canvas_tag)
    assert n <= 1, f'[焦散画布] 命中 {n} 次（最多 1）'
    if n:
        s = s.replace('\n        ' + canvas_tag, '', 1)
        log.append('移除焦散画布节点')
    else:
        log.append('焦散画布已不存在，跳过')

    key = '/* 焦散光斑（caustics）'
    n = s.count(key)
    assert n <= 1, f'[焦散脚本] 命中 {n} 次（最多 1）'
    if n:
        p = s.index(key)
        st = s.rindex('<script>', 0, p)
        en = s.index('</script>', p) + len('</script>')
        s = s[:st] + s[en:]
        s = re.sub(r'\n{3,}(?=</body>)', '\n', s)
        log.append(f'移除焦散着色器脚本 {en - st} 字符')
    else:
        log.append('焦散脚本已不存在，跳过')

    # ---- 3. 引入站点主题三件套（插在 </head> 前）----
    assert s.count('</head>') == 1, '[head] 闭合标签不唯一'
    if '<script src="../../static/js/theme.js"' in s:
        log.append('主题脚本已存在，跳过注入')
    else:
        s = s.replace('</head>', HEAD_INJECT + '</head>', 1)
        log.append('注入 root.css / skins.css / theme.js + theme-color 同步')

    # ---- 4. 预设卡：左侧面板加「下载 / 导入预设」----
    if 'id="presetSave"' in s:
        log.append('预设卡 HTML 已存在，跳过')
    else:
        div = '<div class="soft-divider"></div>'
        assert s.count(div) == 1, f'[预设卡] 分隔线锚点命中 {s.count(div)} 次（应为 1）'
        s = s.replace(div, div + PRESET_HTML.rstrip('\n'), 1)
        log.append('左侧面板插入预设卡（下载 / 导入）')

    if 'function hpPzBind(' in s:
        log.append('预设脚本已存在，跳过')
    else:
        head = '  function Rn2() {'
        assert s.count(head) == 1, f'[预设 JS] Rn2 锚点命中 {s.count(head)} 次（应为 1）'
        s = s.replace(head, PRESET_JS + head, 1)
        tail = '    });\n  }\n  function Sn2() {'
        assert s.count(tail) == 1, f'[预设 JS] 绑定锚点命中 {s.count(tail)} 次（应为 1）'
        s = s.replace(tail, '    });\n    hpPzBind();\n  }\n  function Sn2() {', 1)
        log.append('注入预设脚本（导出 txt / 解析导入 / 套用还原）')

    # ---- 5. 校验 ----
    assert 'bgCaustics' not in s, '[隔离] 仍残留 bgCaustics 引用'
    assert 'bg-caustics' not in s, '[隔离] 仍残留 bg-caustics 样式'
    assert 'wallpaper/scenes/caustics.js' not in s, '[隔离] 仍残留主站壁纸场景引用'
    assert 'static/css/root.css' in s
    assert 'static/css/skins.css' in s
    assert 'data-title-suffix' in s
    assert s.count('<style>') == 1 and s.count('</style>') == 1
    assert s.count('id="presetSave"') == 1, '[预设] 下载按钮不唯一'
    assert s.count('id="presetLoad"') == 1, '[预设] 导入按钮不唯一'
    assert s.count('id="presetInput"') == 1, '[预设] 文件输入不唯一'
    assert s.count('function hpPzBind(') == 1 and s.count('hpPzBind();') == 1, '[预设] 脚本注入次数异常'

    a = s.index('<style>') + 7
    b = s.index('</style>', a)
    css = s[a:b]
    assert css.count('{') == css.count('}'), \
        f'CSS 花括号不平衡 {css.count("{")}/{css.count("}")}'

    body = s[s.index('<body'):s.index('</body>')]
    for tag in ('div', 'button', 'style', 'script'):
        o = len(re.findall(r'<' + tag + r'\b', s))
        c = len(re.findall(r'</' + tag + '>', s))
        log.append(f'<{tag}> {o} / </{tag}> {c}')

    open(dst, 'w', encoding='utf-8').write(s)
    log.append(f'输出 {dst}  ({len(s)} 字符)')
    print('\n'.join(log))


if __name__ == '__main__':
    main()
