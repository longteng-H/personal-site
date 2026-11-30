#!/usr/bin/env bash
# =====================================================================
# 个人网站 - Linux 一键部署
#
# 用法（在项目根目录执行，html/ 与 setup-nginx.sh 必须同级）：
#   sudo bash deploy.sh                          # 内网 / 还没绑域名
#   sudo bash deploy.sh --domain=blog.example.com
#   sudo bash deploy.sh --domain=blog.example.com --https --email=me@example.com
#   sudo bash deploy.sh --skip-deps              # 依赖已装好，只重配 nginx
#
# 支持 Debian 12 / Ubuntu 22.04+ / Raspberry Pi OS (bookworm)
# =====================================================================

set -uo pipefail

SITE_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$SITE_DIR/html"

DOMAIN="_"
EMAIL=""
ENABLE_HTTPS=0
ASSUME_YES=0
SKIP_DEPS=0
SKIP_NGINX=0

# ---------- 输出 ----------
if [ -t 1 ]; then
    C_OK=$'\033[32m'; C_WARN=$'\033[33m'; C_ERR=$'\033[31m'
    C_STEP=$'\033[36m'; C_DIM=$'\033[2m'; C_END=$'\033[0m'
else
    C_OK=''; C_WARN=''; C_ERR=''; C_STEP=''; C_DIM=''; C_END=''
fi

step() { printf '\n%s[%s]%s %s\n' "$C_STEP" "$1" "$C_END" "$2"; }
ok()   { printf '  %s✓%s %s\n' "$C_OK" "$C_END" "$1"; }
warn() { printf '  %s!%s %s\n' "$C_WARN" "$C_END" "$1"; }
err()  { printf '  %s✗%s %s\n' "$C_ERR" "$C_END" "$1"; }
dim()  { printf '    %s%s%s\n' "$C_DIM" "$1" "$C_END"; }

fatal() { err "$1"; exit 1; }

# ---------- 参数 ----------
usage() {
    sed -n '/^# 个人网站 - Linux 一键部署$/,/^# 支持 Debian/p' "$0" | sed 's/^# \{0,1\}//'
    exit 0
}

while [ $# -gt 0 ]; do
    case "$1" in
        --domain=*)  DOMAIN="${1#*=}"; shift ;;
        --domain)    DOMAIN="${2:-}"; shift 2 ;;
        --email=*)   EMAIL="${1#*=}"; shift ;;
        --email)     EMAIL="${2:-}"; shift 2 ;;
        --https)     ENABLE_HTTPS=1; shift ;;
        --yes|-y)    ASSUME_YES=1; shift ;;
        --skip-deps) SKIP_DEPS=1; shift ;;
        --skip-nginx) SKIP_NGINX=1; shift ;;
        -h|--help)   usage ;;
        *) err "未知参数: $1"; usage ;;
    esac
done

[ -n "$DOMAIN" ] || DOMAIN="_"

# ---------- 0. 环境前提 ----------
if [ "$(id -u)" -ne 0 ]; then
    if command -v sudo >/dev/null 2>&1; then
        SUDO="sudo"
    else
        fatal "需要 root 权限，且系统没有 sudo。请用 root 用户执行。"
    fi
else
    SUDO=""
fi

run_root() { $SUDO "$@"; }

printf '\n%s个人网站 · Linux 一键部署%s\n' "$C_STEP" "$C_END"
dim "项目目录: $SITE_DIR"
dim "网站根目录: $ROOT"
dim "站点域名: $DOMAIN"

[ -f "$ROOT/index.html" ] || fatal "找不到 $ROOT/index.html —— 请确认 html/ 与 deploy.sh 在同一目录。"
[ -f "$SITE_DIR/setup-nginx.sh" ] || fatal "找不到 setup-nginx.sh —— nginx 规则只在那一份里维护，请一并上传。"

# ---------- 1. 系统检测 ----------
step "1/6" "检测系统"

DISTRO_ID=""; DISTRO_VER=""
if [ -f /etc/os-release ]; then
    # shellcheck disable=SC1091
    . /etc/os-release
    DISTRO_ID="${ID:-unknown}"
    DISTRO_VER="${VERSION_ID:-}"
fi
ok "系统: ${DISTRO_ID} ${DISTRO_VER} ($(uname -m))"

if ! command -v apt-get >/dev/null 2>&1; then
    fatal "本脚本只支持 apt 系列（Debian / Ubuntu / Raspberry Pi OS）。其他发行版请手动部署。"
fi
ok "包管理器: apt"

# ---------- 2. 安装依赖 ----------
step "2/6" "安装依赖"

if [ "$SKIP_DEPS" -eq 1 ]; then
    warn "已跳过（--skip-deps）"
else
    dim "apt-get update（首次可能较慢）"
    run_root env DEBIAN_FRONTEND=noninteractive apt-get update -qq || warn "apt-get update 有报错，继续尝试安装"

    dim "安装 nginx + php-fpm"
    run_root env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq \
        nginx php-fpm php-cli ca-certificates curl >/dev/null || fatal "nginx / php-fpm 安装失败"

    PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
    [ -n "$PHP_VER" ] || fatal "php 命令不可用，无法确定版本"

    NEED=()
    for ext in sqlite3 curl mbstring zip xml gd; do
        if php -m 2>/dev/null | grep -qix "$ext"; then
            :
        else
            NEED+=("php${PHP_VER}-${ext}")
        fi
    done

    if [ ${#NEED[@]} -gt 0 ]; then
        dim "安装 PHP 扩展: ${NEED[*]}"
        run_root env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "${NEED[@]}" >/dev/null \
            || warn "部分扩展安装失败，功能可能受限"
    fi

    ok "PHP ${PHP_VER}"
    for ext in sqlite3 curl mbstring; do
        if php -m 2>/dev/null | grep -qix "$ext"; then ok "扩展 $ext"; else err "扩展 $ext 缺失（关键）"; fi
    done
    if php -m 2>/dev/null | grep -qix zip; then ok "扩展 zip"; else warn "扩展 zip 缺失（后台备份会退回 PharData）"; fi
fi

# ---------- 3. nginx 配置 ----------
step "3/6" "生成 nginx 配置"

if [ "$SKIP_NGINX" -eq 1 ]; then
    warn "已跳过（--skip-nginx）"
else
    if SITE_DOMAIN="$DOMAIN" bash "$SITE_DIR/setup-nginx.sh"; then
        ok "配置已写入 /etc/nginx/sites-available/my-site.conf 并 reload"
    else
        fatal "setup-nginx.sh 执行失败，nginx 配置未生效"
    fi
fi

# ---------- 4. 权限 ----------
step "4/6" "设置目录权限"

# setup-nginx.sh 只处理了 data/，这里补齐运行时可写的目录：
#   tools/          后台导入工具时会建文件夹
#   wallpapers/     后台上传的动态壁纸（视频 / HTML）
#   typecho/usr/    数据库 + 媒体库上传
run_root mkdir -p "$ROOT/wallpapers" 2>/dev/null || true
run_root chown -R www-data:www-data "$ROOT/data" "$ROOT/tools" "$ROOT/wallpapers" "$ROOT/typecho/usr" 2>/dev/null || true
run_root chmod -R 755 "$ROOT"
run_root chmod -R 775 "$ROOT/data" "$ROOT/tools" "$ROOT/wallpapers" "$ROOT/typecho/usr"
ok "data/ tools/ wallpapers/ typecho/usr/ → www-data 可写"
ok "其余目录 → 755 只读"

for f in "$ROOT/typecho/config.inc.php" "$ROOT/data/github/token.txt"; do
    [ -f "$f" ] && run_root chmod 600 "$f" && ok "$(basename "$f") → 600"
done

# ---------- 5. HTTPS（可选） ----------
step "5/6" "HTTPS"

if [ "$ENABLE_HTTPS" -eq 0 ]; then
    warn "未启用（需要时加 --https --email=你的邮箱）"
else
    if [ "$DOMAIN" = "_" ]; then
        err "--https 必须同时指定 --domain"
    elif ! command -v certbot >/dev/null 2>&1; then
        dim "安装 certbot"
        run_root env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq certbot python3-certbot-nginx >/dev/null \
            || fatal "certbot 安装失败"
        ok "certbot 已安装"
    fi

    if [ "$DOMAIN" != "_" ]; then
        if [ -z "$EMAIL" ]; then
            warn "没给 --email，证书到期提醒收不到"
            MAIL_ARG="--register-unsafely-without-email"
        else
            MAIL_ARG="-m $EMAIL"
        fi

        dim "申请证书（要求 $DOMAIN 已解析到本机，且 80 端口可从公网访问）"
        # shellcheck disable=SC2086
        if run_root certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos \
                --redirect $MAIL_ARG >/dev/null 2>&1; then
            ok "证书已签发，已开启强制跳转 HTTPS"
        else
            err "证书申请失败，网站仍可用 HTTP 访问"
            dim "常见原因：域名未解析到本机、80 端口被墙、Let's Encrypt 限流"
        fi
    fi
fi

# ---------- 6. 自检 ----------
step "6/6" "上线自检"

HOST_HDR="localhost"
if [ "$DOMAIN" != "_" ]; then HOST_HDR="$DOMAIN"; fi
BASE="http://127.0.0.1"

check_code() {
    curl -s -o /dev/null -m 6 -w '%{http_code}' -H "Host: $HOST_HDR" "$1" 2>/dev/null || echo "000"
}

C1="$(check_code "$BASE/")"
[ "$C1" = "200" ] && ok "首页        $C1" || err "首页        $C1（期望 200）"

C2="$(check_code "$BASE/typecho/admin/")"
case "$C2" in
    200|302) ok "后台入口    $C2" ;;
    *)       err "后台入口    $C2（期望 200/302）" ;;
esac

C3="$(check_code "$BASE/typecho/usr/typecho.db")"
[ "$C3" = "403" ] && ok "数据库      $C3（已挡住）" || err "数据库      $C3（期望 403 —— 整库正在裸奔！）"

C4="$(check_code "$BASE/data/config/config.json")"
[ "$C4" = "200" ] && ok "前端配置    $C4" || err "前端配置    $C4（期望 200）"

C5="$(check_code "$BASE/api/get-config.php")"
[ "$C5" = "200" ] && ok "接口        $C5" || warn "接口        $C5"

# ---------- 收尾 ----------
SITE_URL="http://$HOST_HDR/"
if [ "$ENABLE_HTTPS" -eq 1 ] && [ "$DOMAIN" != "_" ]; then SITE_URL="https://$DOMAIN/"; fi

printf '\n%s---------------- 部署完成 ----------------%s\n' "$C_STEP" "$C_END"
printf '  访问地址   %s\n' "$SITE_URL"
printf '  管理后台   %s\n' "${SITE_URL}typecho/admin/"
printf '  网站目录   %s\n' "$ROOT"
printf '  配置文件   /etc/nginx/sites-available/my-site.conf\n'

printf '\n%s下一步（只做一次）：%s\n' "$C_WARN" "$C_END"
printf '  登录后台 → 设置 → 基本设置 → 站点地址，改成：\n'
printf '  %s%s\n' "$C_OK" "${SITE_URL}typecho/"
printf '  %s不改的话，登录后会往 localhost 跳。改完要重新登录一次。%s\n' "$C_DIM" "$C_END"

printf '\n%s常用命令：%s\n' "$C_DIM" "$C_END"
dim "改完配置后重载   sudo nginx -t && sudo systemctl reload nginx"
dim "看错误日志       sudo tail -f /var/log/nginx/error.log"
dim "重启 PHP         sudo systemctl restart php*-fpm"
printf '\n'

# 有检查项失败时以非 0 退出，方便调用方判断
if [ "$C1" != "200" ] || [ "$C3" != "403" ]; then
    exit 2
fi
exit 0
