#!/bin/bash

set -euo pipefail

# 用法: bash install.sh <宝塔站点名称>
siteName="${1:-}"
if [ -z "${siteName}" ]; then
    echo "用法: $0 <站点名称>"
    exit 1
fi

# 外部输入白名单校验（防止路径穿越与命令注入）
if ! [[ "${siteName}" =~ ^[A-Za-z0-9_-][A-Za-z0-9._-]*$ ]]; then
    echo "[-] 站点名称格式不合法，仅允许字母、数字、下划线、中划线及内部点号"
    exit 1
fi

vhost_conf="/www/server/panel/vhost/nginx/${siteName}.conf"
if [ ! -f "${vhost_conf}" ] || [ ! -r "${vhost_conf}" ]; then
    echo "[-] 未找到站点 Nginx 配置文件: ${vhost_conf}"
    exit 1
fi

# 匹配 php 环境
phpLine="$(grep -m1 'enable-php' "${vhost_conf}" || true)"
PHP_V="$(printf '%s' "${phpLine}" | tr -cd '0-9')"
if [ -z "${PHP_V}" ] || ! [[ "${PHP_V}" =~ ^[0-9]{2,3}$ ]]; then
    echo "[-] 无法从 ${vhost_conf} 中解析有效的 PHP 版本号（enable-php 配置）"
    exit 1
fi

# 设置 yaf 扩展（仅操作当前 PHP 版本的 php.ini）
phpPath="/www/server/php/${PHP_V}/etc/php.ini"
if [ ! -f "${phpPath}" ]; then
    echo "[-] 未找到 PHP 配置文件: ${phpPath}"
    exit 1
fi
if [ ! -w "${phpPath}" ]; then
    echo "[-] PHP 配置文件不可写（请使用 root 执行）: ${phpPath}"
    exit 1
fi

if ! grep -q 'yaf.use_namespace[[:space:]]*=[[:space:]]*1' "${phpPath}"; then
    {
        echo "[yaf]"
        echo "yaf.use_namespace=1"
    } >> "${phpPath}"
    if [ -x "/etc/init.d/php-fpm-${PHP_V}" ]; then
        "/etc/init.d/php-fpm-${PHP_V}" reload || echo "[!] 自动 reload php-fpm-${PHP_V} 失败，请手动重载 PHP-${PHP_V}"
    else
        echo "[!] 请手动重载 PHP-${PHP_V} 服务使 yaf.use_namespace=1 生效"
    fi
    echo "[+] 已写入 yaf.use_namespace=1 到 ${phpPath}"
else
    echo "[+] 当前 PHP-${PHP_V} 已开启 yaf.use_namespace=1"
fi

# 安全提示：不修改全站共享的 /www/server/nginx/conf/enable-php-*.conf，避免影响同机其它站点
echo "----------------------------------------------------------------"
echo "[!] 请确认当前站点（${siteName}）自身的 Nginx vhost 配置满足以下要求："
echo "    1. root 必须指向项目下的 public/ 目录（例如 /www/wwwroot/${siteName}/public），"
echo "       并确认宝塔面板 -> 网站 -> 设置 -> 网站目录 -> 运行目录 已设为 /public。"
echo "    2. 不要修改共享的 /www/server/nginx/conf/enable-php-${PHP_V}.conf（会影响同机所有使用该版本 PHP 的站点）。"
echo "    3. 如需伪静态/pathinfo，请在当前站点自己的 vhost（${vhost_conf}）中配置，"
echo "       或直接在 server 块内 include 项目根目录下的 nginx.rewrite（含 location / 重写与安全防护规则），"
echo "       并将安全 location 规则放在 include enable-php-${PHP_V}.conf 之前。"

rootLine="$(grep -E '^[[:space:]]*root[[:space:]]+' "${vhost_conf}" | head -n 1 || true)"
if [ -n "${rootLine}" ]; then
    if printf '%s' "${rootLine}" | grep -q '/public'; then
        echo "[+] 检测到当前站点 root 配置：${rootLine}"
    else
        echo "[!] 注意：当前检测到 root 可能未指向 public/：${rootLine}，请手动核实并修改为 public 目录！"
    fi
fi

echo "[!] 修改站点自身 vhost 后，请先执行 nginx -t 检查语法，确认无误后再执行 /etc/init.d/nginx reload 重载 Nginx。"
