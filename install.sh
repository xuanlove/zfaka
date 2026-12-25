#!/bin/bash

# ZFAKA 安装辅助脚本（宝塔面板环境）
# 重要：站点运行目录（root）必须指向项目的 public 目录（例如 /www/wwwroot/你的目录/public），切勿指向项目根目录！

siteName="$1"
if [ -z "$siteName" ]; then
    echo "Usage: bash install.sh <site_name>"
    exit 1
fi
if ! [[ "$siteName" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "Error: invalid site name."
    exit 1
fi

vhostConf="/www/server/panel/vhost/nginx/${siteName}.conf"
if [ ! -f "$vhostConf" ]; then
    echo "Error: nginx vhost config not found: ${vhostConf}"
    exit 1
fi

# 匹配当前站点 PHP 版本（仅读取当前站点 vhost，不修改任何共享配置）
PHP_V=$(sed -n 's/.*enable-php-\([0-9]\+\)\.conf.*/\1/p' "$vhostConf" | head -n 1)
if [ -z "$PHP_V" ] || ! [[ "$PHP_V" =~ ^[0-9]+$ ]]; then
    echo "Error: cannot detect PHP version from ${vhostConf}."
    exit 1
fi

# 设置 yaf 扩展命名空间配置
phpPath="/www/server/php/$PHP_V/etc/php.ini"
if [ ! -f "$phpPath" ]; then
    echo "Error: php.ini not found: ${phpPath}"
    exit 1
fi

is_yaf=$(grep 'yaf.use_namespace=1' "$phpPath")
if [ -z "$is_yaf" ]; then
    printf '\n[yaf]\nyaf.use_namespace=1\n' >> "$phpPath"
    if [ -x "/etc/init.d/php-fpm-$PHP_V" ]; then
        "/etc/init.d/php-fpm-$PHP_V" reload || true
    fi
fi

# 说明 pathinfo 与运行目录要求：不再修改全局共享的 enable-php-$PHP_V.conf（避免影响同服务器其他站点）
echo "------------------------------------------------------------"
echo "[Next steps - manual vhost confirmation required]"
echo "1. Edit site vhost: ${vhostConf}"
echo "   Ensure 'root' points to your project's public directory, e.g.:"
echo "   root /www/wwwroot/your_site/public;"
echo "2. Do NOT enable conflicting global 'include pathinfo.conf' for this site."
echo "   If needed, create a site-specific PHP config or adjust only this site's"
echo "   PHP location block to route requests to index.php without pathinfo."
echo "3. You may use the rewrite snippet from nginx.rewrite inside this site's"
echo "   server {} block (it preserves original query strings)."
echo "------------------------------------------------------------"
