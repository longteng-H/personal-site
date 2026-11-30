#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
给 static/ 下的 CSS / JS 引用打「内容指纹」版本号。

背景
    nginx 里 /static/ 是 expires 30d + immutable，浏览器拿到就不再回源。
    改了 JS/CSS 却沿用同一个 URL，老访客会一直用旧文件。
    加 ?v=<内容md5前10位> 之后：文件没动 → URL 不变 → 缓存继续命中；
    文件一动 → URL 变 → 立刻重新下载。既不牺牲缓存，也不会卡住更新。

用法
    python _tools/fingerprint_assets.py            # 写入（只改有变化的文件）
    python _tools/fingerprint_assets.py --check    # 只报告，不写，有差异时退出码 1
    python _tools/fingerprint_assets.py --dry-run  # 打印将要做的修改

范围
    html/ 下所有 .html / .php，排除 html/typecho/（Typecho 自己的模板与插件，
    它们引用 static/ 的方式是 PHP 拼出来的，见 AdminSkin 里的 filemtime 处理）
    以及 __diag*.html 之类的临时诊断文件。
"""
import hashlib
import os
import re
import sys

sys.stdout.reconfigure(encoding='utf-8')

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
HTML = os.path.join(ROOT, 'html')

# 只认 href= / src= 属性值，避免把文档注释里「static/js/theme.js 会往 html 注入变量」
# 这类叙述也加上 ?v=（那会让注释越来越乱，也看不出是示例还是真引用）。
# 引号本身留在匹配之外，替换时原样保留。
PAT = re.compile(
    r'((?:href|src)\s*=\s*["\'])'                      # href= " 或 src= '
    r'((?:\.\.?/)+static/(?:css|js)/[^"\'<>\s?]+)'     # 相对路径
    r'(\?v=[^"\'<>&\s]*)?'                             # 已有的版本号
)

SKIP_DIRS = {'typecho', 'node_modules', '.git'}
_hashes = {}


def content_hash(path):
    if path in _hashes:
        return _hashes[path]
    try:
        with open(path, 'rb') as f:
            h = hashlib.md5(f.read()).hexdigest()[:10]
    except OSError:
        h = None
    _hashes[path] = h
    return h


def walk():
    for dirpath, dirnames, filenames in os.walk(HTML):
        dirnames[:] = [d for d in dirnames if d not in SKIP_DIRS]
        for fn in filenames:
            if not fn.lower().endswith(('.html', '.php')):
                continue
            if fn.startswith('__diag'):
                continue
            yield os.path.join(dirpath, fn)


def process(path, dry=False):
    with open(path, 'r', encoding='utf-8', newline='') as f:
        src = f.read()

    base = os.path.dirname(path)
    changes = []

    def repl(m):
        prefix, url, _old = m.group(1), m.group(2), m.group(3)
        phys = os.path.normpath(os.path.join(base, url))
        if not os.path.isfile(phys):
            return m.group(0)
        h = content_hash(phys)
        if not h:
            return m.group(0)
        new = prefix + url + '?v=' + h
        if new != m.group(0):
            # 报告里只写 static/ 之后的相对路径，省得满屏 ../../ 
            short = os.path.relpath(phys, os.path.join(HTML, 'static')).replace('\\', '/')
            changes.append((short, h))
        return new

    out = PAT.sub(repl, src)
    if out != src and not dry:
        with open(path, 'w', encoding='utf-8', newline='') as f:
            f.write(out)
    return changes


def main():
    check = '--check' in sys.argv
    dry = '--dry-run' in sys.argv
    total = 0
    files = 0
    for path in walk():
        ch = process(path, dry=dry or check)
        if ch:
            files += 1
            total += len(ch)
            print('[%s]' % os.path.relpath(path, ROOT).replace('\\', '/'))
            seen = set()
            for short, h in ch:
                if short in seen:
                    continue
                seen.add(short)
                print('    static/%s  ->  ?v=%s' % (short, h))

    if not total:
        print('全部已是最新，没有需要改的地方。')
        return 0

    verb = '待修改' if (check or dry) else '已修改'
    print('\n%s %d 处引用，涉及 %d 个文件。' % (verb, total, files))
    if check:
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
