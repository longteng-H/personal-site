#!/bin/bash
set -e

SITE_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$SITE_DIR/html"

# 检测 PHP-FPM Socket
if [ -S /var/run/php/php8*fpm.sock ]; then
    SOCKET=$(ls /var/run/php/php8*fpm.sock 2>/dev/null | head -1)
    FCGI="unix:$SOCKET"
elif [ -S /run/php/php8*fpm.sock ]; then
    SOCKET=$(ls /run/php/php8*fpm.sock 2>/dev/null | head -1)
    FCGI="unix:$SOCKET"
elif [ -S /var/run/php/php7*fpm.sock ]; then
    SOCKET=$(ls /var/run/php/php7*fpm.sock 2>/dev/null | head -1)
    FCGI="unix:$SOCKET"
else
    FCGI="127.0.0.1:9000"
fi

CONF=$(cat <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name _;

    client_max_body_size 160M;

    root $ROOT;
    index index.html index.php;

    gzip on;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    location /static/ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }

    location /typecho/ {
        try_files \$uri \$uri/ /typecho/index.php?\$args;
    }

    location ~ \\.php\$ {
        fastcgi_pass   $FCGI;
        fastcgi_index  index.php;
        fastcgi_param  SCRIPT_FILENAME  \$document_root\$fastcgi_script_name;
        include        fastcgi_params;
    }

    location ^~ /data/ {
        deny all;
    }

    location / {
        try_files \$uri \$uri/ =404;
    }
}
NGINX
)

# 写入站点配置
echo "$CONF" | sudo tee /etc/nginx/sites-available/my-site.conf > /dev/null

# 启用站点
if [ ! -L /etc/nginx/sites-enabled/my-site.conf ]; then
    sudo ln -s /etc/nginx/sites-available/my-site.conf /etc/nginx/sites-enabled/my-site.conf
fi

# 移除默认站点
if [ -L /etc/nginx/sites-enabled/default ]; then
    sudo rm /etc/nginx/sites-enabled/default
fi

sudo nginx -t && sudo systemctl reload nginx

# 设置目录权限：Web 可写 data/，其他目录只读
sudo chown -R www-data:www-data "$ROOT/data"
sudo chmod -R 755 "$ROOT"
sudo chmod -R 775 "$ROOT/data"

# token.txt 仅限所有者读写
if [ -f "$ROOT/data/github/token.txt" ]; then
    sudo chmod 600 "$ROOT/data/github/token.txt"
fi

# 设置 PHP 上传限制
PHP_INI_DROPIN=$(php -r "echo PHP_CONFIG_FILE_SCAN_DIR;" 2>/dev/null || echo "/etc/php/*/fpm/conf.d")
if [ -d "$PHP_INI_DROPIN" ]; then
    echo "upload_max_filesize = 150M" | sudo tee "$PHP_INI_DROPIN/99-upload-limits.ini" > /dev/null
    echo "post_max_size = 160M"      | sudo tee -a "$PHP_INI_DROPIN/99-upload-limits.ini" > /dev/null
    echo "   PHP 上传限制已写入: $PHP_INI_DROPIN/99-upload-limits.ini"
fi

echo "✅ Nginx 配置已生成并生效"
echo "   网站目录: $ROOT"
echo "   PHP-FPM:  $FCGI"
echo "   权限已设置: data/ 可写，其余只读，token.txt 仅所有者可读"
