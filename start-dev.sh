#!/usr/bin/env bash
# 个人网站 - 本地开发服务器启动脚本（后台运行）
#   · 网站根目录 = 本脚本所在目录/html —— 自动识别，可整体移动/重命名
#   · PHP 位置自动查找：系统 PATH -> 常见安装路径
#   · 用法：./start-dev.sh [端口]      默认 8080

set -u

PORT="${1:-8080}"
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" >/dev/null 2>&1 && pwd)"
DOCROOT="$SCRIPT_DIR/html"

# ---- 自动查找 php ----
PHP_EXE="$(command -v php 2>/dev/null || true)"
if [ -z "$PHP_EXE" ]; then
    for c in /f/php/php.exe /c/php/php.exe /c/xampp/php/php.exe; do
        if [ -x "$c" ]; then PHP_EXE="$c"; break; fi
    done
fi

echo ""
echo " === 个人网站 - 开发服务器 ==="
echo ""
echo "   脚本目录  : $SCRIPT_DIR"
echo "   网站根目录: $DOCROOT"
echo "   PHP       : ${PHP_EXE:-<未找到>}"
echo "   端口      : $PORT"
echo ""

# ---- 环境校验 ----
if [ ! -f "$DOCROOT/index.html" ]; then
    echo " [X] 找不到网站根目录，请确认本脚本与 html 文件夹在同一目录下。"
    echo "     期望路径: $DOCROOT"
    exit 1
fi
if [ -z "$PHP_EXE" ]; then
    echo " [X] 找不到 php，请安装 PHP 7.4+ 并加入 PATH。"
    exit 1
fi

# ---- 端口占用检查（ss / netstat 任一可用即可）----
port_busy() {
    if command -v ss >/dev/null 2>&1; then
        ss -tln 2>/dev/null | grep -q "[:.]$1[[:space:]]"
    elif command -v netstat >/dev/null 2>&1; then
        netstat -an 2>/dev/null | grep -i "LISTEN" | grep -q "[:.]$1[[:space:]]"
    else
        return 1
    fi
}

if port_busy "$PORT"; then
    echo " [!] 端口 $PORT 已被占用，服务器可能已经在运行。"
    echo "     直接访问: http://localhost:$PORT"
    exit 0
fi

# ---- 启动（后台常驻；绑定 127.0.0.1，避免只监听 IPv6）----
nohup "$PHP_EXE" -d upload_max_filesize=150M -d post_max_size=160M \
    -S "127.0.0.1:$PORT" -t "$DOCROOT" > /dev/null 2>&1 &

sleep 1
if port_busy "$PORT"; then
    echo " [OK] 服务器已启动！后台运行中"
    echo "      访问:     http://localhost:$PORT"
    echo "      管理后台: http://localhost:$PORT/typecho/admin/"
    echo ""
    echo " 关闭服务器：Windows 执行  taskkill /F /IM php.exe"
    echo "              Linux/macOS 执行  pkill -f 'php -d upload_max_filesize'"
else
    echo " [!] 已发出启动命令，但端口 $PORT 暂时未响应，请稍等 1-2 秒再试。"
fi
