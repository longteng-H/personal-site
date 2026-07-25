#!/bin/bash
# 本地开发服务器启动脚本（后台运行）
# 需要 PHP 7.4+ 在系统 PATH 中

PORT=${1:-8080}
ROOT="$(cd "$(dirname "$0")" && pwd)/html"

# 检查是否已在运行
if ss -tlnp | grep -q ":$PORT "; then
    echo "⚠ 端口 $PORT 已被占用，服务器可能已在运行"
    echo "   访问: http://localhost:$PORT"
    exit 1
fi

echo "=== 个人网站 - 开发服务器 ==="
echo "PHP: $(php -r 'echo PHP_VERSION;')"
echo "端口: $PORT"
echo "根目录: $ROOT"
echo ""

# 后台启动（& 使其在后台运行，nohup 防止退出后被终止）
nohup php -d upload_max_filesize=150M -d post_max_size=160M \
    -S "localhost:$PORT" -t "$ROOT" > /dev/null 2>&1 &

echo "✔ 服务器已启动！后台运行中"
echo "   访问: http://localhost:$PORT"
echo "   管理后台: http://localhost:$PORT/typecho/admin/"
echo ""
echo "关闭服务器：kill \$(lsof -ti:$PORT)"
