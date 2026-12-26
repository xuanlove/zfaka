# ZFAKA 发卡系统

> 基于 Yaf + Layui 开发的开源发卡系统（自动 / 手工发卡、会员中心、后台管理）。

> **郑重申明：本项目为开源程序，仅做技术交流使用。**
>
> **如因使用本项目造成的损失，由使用者自行承担。**
>
> 程序著作权归 ZFAKA 所有，详见 [disclaimer.md](disclaimer.md) 与 [LICENSE](LICENSE)。

- 当前版本：**1.4.6**（安全加固版）
- 项目仓库：<https://github.com/xuanlove/zfaka>
- 原作者演示站点：<https://faka.zlkb.net/>（仅供参考）

---

## 一、项目简介

ZFAKA 是一套面向虚拟商品 / 卡密销售场景的发卡系统，支持自动发卡与手工发卡，提供前台购买、订单查询、会员中心与后台管理功能。系统使用 Yaf 扩展作为 MVC 框架，前台与后台界面基于 Layui。

### 主要功能

- **商品管理**：商品分类、商品上下架、库存控制 / 不限量、批发折扣、附加信息字段、商品图片上传、密码商品与密码分类。
- **发卡模式**：自动发卡（卡密池）、手工发卡；库存不足时自动记录待处理并通知管理员。
- **订单体系**：游客下单 / 会员下单、订单查询（订单号 + 下单 IP、联系方式 + 查询密码、Cookie 凭证、登录用户自动查询）、卡密提取、订单状态管理。
- **会员中心**：注册 / 登录 / 找回密码（可后台开关）、历史订单、工单系统、资料与密码修改、登录日志。
- **后台管理**：站点配置、模板切换、商品 / 分类 / 卡密管理、卡密批量导入导出、订单管理、手工发货、支付渠道配置、邮件队列、SMTP 配置、管理员资料、系统在线升级。
- **邮件通知**：支付成功、手工发货、库存不足等场景写入邮件队列，由计划任务异步发送。
- **多主题**：内置 `hyacinth`、`hibiscus`、`shadan`、`choice` 四套前台主题，可在后台切换。

### 1.4.6 安全与稳定性更新

1.4.6 在保持原有业务功能与版权信息的基础上，集中修复了多项安全与稳定性问题：

- **支付与发卡**
  - 修复 Coinpay 回调验签失败回显签名、有赞回调松散比较等验签问题。
  - 自动发卡流程改为数据库事务 + 行锁（`SELECT ... FOR UPDATE`）+ 原子占用卡密 + 库存下界校验，防止并发超卖与重复发卡。
  - 修正各支付渠道回调 ACK 逻辑，移除 `var_dump` 等调试输出；回调不再因渠道临时停用而拒收存量订单。
  - 修复微信 H5 支付（`wxh5`）取错字段问题；明确 `wxapp` 仅适用于移动端 APP。
  - PayPal 回调跳转增加实收金额、币种与发票号核对；`payajax` / `payjump` 增加 CSRF、归属与频率校验。
- **SQL 注入与数据访问**
  - 核心 `Model` 全面改为 PDO 预处理参数绑定，字段 / 操作符 / 排序 / 分页参数白名单校验。
  - 清理后台列表搜索、批量操作、卡密导入、工单等处的 SQL 拼接。
  - 商品 / 分类密码、上下架状态在下单与详情接口统一校验；首页与列表接口隐藏密码分类商品。
- **订单与卡密归属**
  - 卡密提取接口强制校验订单归属；订单查询 Cookie 改为会话密钥 AES-256-CBC + HMAC 认证加密。
  - 订单号增加高熵随机后缀；数据库增加 `orderid`、`tradeid`、邮箱等唯一索引（见 1.4.6 升级脚本）。
  - 查询密码统一规范化规则；联系方式查询开关逻辑修正。
- **认证与访问控制**
  - 管理员与会员密码升级为 `password_hash`（bcrypt），旧密码登录成功后自动无感升级。
  - 图形验证码统一一次性校验并防止数组参数绕过；登录、注册、找回密码、查单、支付发起增加限流。
  - CSRF 改为会话绑定的随机 Token，后台 / 会员 / 前台分键存储。
  - 会话登录后刷新 Session ID；修改密码 / 重置密码后其它已登录会话自动失效。
- **文件与安装安全**
  - 后台上传图片增加 CSRF、扩展名 / MIME 白名单、GD 重编码、随机文件名与失败清理。
  - 安装流程强制设置管理员邮箱与 8–72 位密码，不再预置默认弱口令；安装增加并发互斥锁、数据库导入校验与配置原子写入。
  - 在线升级开启 TLS 证书校验、CSRF、版本号白名单、Zip Slip 防护与目录白名单复制，不覆盖 `conf/application.ini` 与 `install/install.lock`。
- **XSS 与输出安全**
  - 模板与前端 JS 统一上下文转义；富文本描述经白名单净化；修复 `Showmsg` 反射型 XSS。
- **运行环境与依赖**
  - 兼容 PHP 7.1–8.x；移除 PHP 8 已删除函数与语法。
  - 锁定 `composer.lock`，升级 Guzzle 至 `6.5.8`、`guzzlehttp/psr7` 至 `1.9.1`。

---

## 二、环境要求

| 组件 | 要求 |
| --- | --- |
| Web 服务器 | Nginx / Apache / IIS |
| PHP | 7.1 及以上（兼容 PHP 8.x，建议使用仍受安全支持的 PHP 8.x 版本） |
| PHP 扩展 | `yaf`、`pdo`、`pdo_mysql`、`openssl`、`curl`、`gd`、`mbstring`、`json`、`fileinfo`、`zip` |
| 数据库 | MySQL 5.6+ / 5.7+ / 8.0（InnoDB，`utf8mb4`） |
| 其他 | 需要配置计划任务（Cron）执行邮件队列 |

> Yaf 需开启命名空间：`yaf.use_namespace=1`。

---

## 三、安装部署

### 3.1 获取代码

```bash
git clone https://github.com/xuanlove/zfaka.git
cd zfaka
```

或从 [Releases](https://github.com/xuanlove/zfaka/releases) 下载对应版本压缩包。

### 3.2 配置 Web 服务器

**重要：站点根目录（root / DocumentRoot）必须指向项目下的 `public/` 目录，切勿直接指向项目根目录。**

- **Nginx**：在站点 `server { ... }` 块中引入项目根目录的 [`nginx.rewrite`](nginx.rewrite)，并确保站点安全规则位于 PHP 解析规则之前。
- **Apache**：项目已提供 `.htaccess` 防护（根目录拒绝访问、`public/` 重写、上传目录禁止执行脚本）。
- **IIS**：导入 [`iis.rewrite`](iis.rewrite) 规则。

示例（Nginx）：

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /www/wwwroot/zfaka/public;
    index index.php index.html;

    include /www/wwwroot/zfaka/nginx.rewrite;

    location ~ \.php$ {
        fastcgi_pass unix:/tmp/php-cgi.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

### 3.3 准备配置文件与目录权限

```bash
cp conf/application.ini.new conf/application.ini
```

需要保证运行 PHP 的用户对以下路径具有读写权限（建议目录 `755`、文件 `644`，不要使用 `777`）：

- `conf/application.ini`（安装期间可写）
- `install/`（安装期间可写，用于写入 `install.lock`）
- `log/`
- `temp/`
- `public/res/upload/`

### 3.4 执行安装

1. 浏览器访问 `http://your-domain.com/install/`。
2. 确认环境检测通过（PHP 版本、Yaf、GD、PDO 等扩展）。
3. 填写数据库地址、端口、账号、密码、数据库名。
4. 设置**管理员邮箱**、**管理员密码**（8–72 位）与**后台目录名**（大写字母开头，后接 4–15 位字母或数字，不可使用保留模块名）。
5. 提交安装，系统将自动导入数据表、写入管理员账号与配置，并生成 `install/install.lock`。
6. 使用安装时设置的管理员邮箱与密码登录后台。

> 安装完成后 `install/install.lock` 存在且非当次安装会话时，安装页不再展示完成信息。

### 3.5 配置计划任务（邮件队列）

邮件发送由 CLI 计划任务异步处理，请配置 Cron（每 2 分钟执行一次即可）：

```cron
*/2 * * * * php -q /www/wwwroot/zfaka/public/cli.php request_uri="/crontab/sendemail/index"
```

- `public/cli.php` 仅允许 CLI 运行，普通 Web 请求会返回 403。
- 请在后台配置 SMTP 邮箱并启用发信开关。

### 3.6 配置伪静态与安全规则

- `nginx.rewrite` 已包含：首页转发、隐藏文件拒绝、`.ini/.log/.sql/.lock` 拒绝、上传目录禁止执行 PHP。
- 使用宝塔面板等环境时，请只修改当前站点自己的 vhost 配置，不要修改服务器全局共享的 `enable-php-*.conf`。
- 如需使用 CDN / 反向代理，可在 `conf/application.ini` 的 `[product : common]` 段配置可信代理 IP：

```ini
trusted_proxies = "127.0.0.1,10.0.0.1"
```

---

## 四、系统升级

> **升级前请务必先备份数据库与站点文件。**

1. 拉取或覆盖新版本代码（保留 `conf/application.ini` 与 `install/install.lock`）。
2. 使用管理员账号登录后台。
3. 访问 `/install/upgrade`（若版本落后，后台首页也会提示升级）。
4. 按页面提示依次执行待升级版本的数据库脚本；系统会按版本顺序执行并支持断点续跑。
5. 升级完成后确认 `install/install.lock` 内容已更新为新版本号。
6. 如开启了 OPcache / Yaf 配置缓存，请重载 PHP-FPM。

### 1.4.6 数据库升级说明

从 1.4.5 升级到 1.4.6 会执行 `install/1.4.6/upgrade.sql`，主要包括：

- `t_order.tradeid` 改为可空并清洗空值 / 重复值，建立唯一索引 `uk_tradeid`；
- `t_order.orderid` 重复记录自动重命名去重后建立唯一索引 `uk_orderid`；
- `t_user.email`、`t_admin_user.email`、`t_config.name`、`t_payment.alias` 清洗重复后建立唯一索引；
- 订单、商品、卡密、邮件队列等表补充高频查询索引；
- 登录日志 IP 字段扩展为 `varchar(45)` 以支持 IPv6；
- `t_seo` 补齐 `module`、`controller`、`action` 字段。

详细说明见 [`install/1.4.6/upgrade.txt`](install/1.4.6/upgrade.txt)。升级程序不会忽略唯一索引冲突（1062），如遇重复数据报错，请根据页面提示检查并清理数据后重试。

### 1.4.4 / 1.4.5 升级说明

- 1.4.4：按 `alias` 删除下线的收款宝支付渠道（`zlkbcodepaywx`、`zlkbcodepayalipay`、`zlkbcodepayqq`）。
- 1.4.5：补充 CoinPay 支付渠道配置（已存在时不会重复插入）。

---

## 五、支付渠道说明

| 渠道 | 说明 |
| --- | --- |
| 支付宝当面付（`zfbf2f`） | 支付宝官方接口，需配置应用与密钥 |
| 支付宝电脑网站支付（`zfbweb`） | 支付宝官方接口，需配置应用与密钥 |
| 微信扫码支付（`wxf2f`） | 微信官方接口，需配置商户号与证书 |
| 微信 H5 支付（`wxh5`） | 微信官方接口，需配置商户号与证书 |
| PayPal（`paypal`） | 需配置 Client ID / Secret、环境（sandbox/live）与美元汇率 |
| 有赞（`yzpay`） | 需配置有赞应用与店铺参数 |
| CoinPay（`coinpay`） | 需配置 API 密钥与 Webhook 密钥 |
| 码支付（`codepayalipay` / `codepayqq` / `codepaywx`） | 默认关闭；其上游接口为明文 HTTP，存在链路篡改风险，建议生产环境优先使用官方 HTTPS 渠道 |
| 微信 APP 支付（`wxapp`） | 仅适用于移动端 APP 调起，网页端请使用 `wxh5` |

> 支付渠道回调地址统一走 `/notify/<alias>.html` 或 `/product/notify/?paymethod=<alias>`，请确保站点 `weburl` 配置为可公网访问的 HTTPS 域名。

---

## 六、目录结构

```text
zfaka/
├── application/                # 应用代码（控制器、模型、函数库、核心类、支付网关）
│   ├── controllers/            # 默认模块控制器
│   ├── function/               # 全局函数库
│   ├── library/                # 核心类、支付网关、工具库
│   ├── model/                  # 数据模型
│   ├── modules/                # Admin / Member / Product / Crontab / Install 模块
│   └── views/                  # 默认模块视图
├── conf/                       # 配置文件（application.ini 不纳入版本库）
├── install/                    # 安装与数据库升级脚本
├── log/                        # 运行日志（需可写）
├── public/                     # Web 根目录（入口 index.php、静态资源、上传目录）
├── temp/                       # 运行缓存（需可写）
├── templates/                  # 前台主题模板
├── vendor/                     # Composer 依赖
├── composer.json / composer.lock
├── nginx.rewrite / iis.rewrite # Web 服务器重写与安全规则
├── LICENSE                     # LGPL-3.0
└── disclaimer.md               # 免责声明
```

---

## 七、安全建议

1. **Web 根目录只指向 `public/`**，不要将项目根目录暴露给 Web。
2. 生产环境启用 **HTTPS**，并将后台 `weburl` 配置为 HTTPS 地址。
3. 使用强管理员密码（8–72 位，建议包含大小写字母、数字与符号），不要与其他站点复用。
4. 保持 `conf/application.ini`、`install/install.lock`、`log/`、`temp/` 不在 Web 根目录内；目录权限使用 `755` / `644`，避免 `777`。
5. 后台按需开启验证码、注册、找回密码等功能；无需注册时保持关闭。
6. 定期备份数据库与 `conf/application.ini`；升级前务必先备份。
7. 关注 `composer audit` 输出；支付 SDK / Guzzle 等依赖建议在充分测试后按计划升级。
8. 若站点使用 CDN / 反向代理，请仅在 `trusted_proxies` 中填写可信代理 IP，避免客户端伪造 IP 头绕过限流与查单校验。

---

## 八、常见问题

- **页面 404 / 路由不生效**：检查站点 root 是否指向 `public/`，并确认已引入 `nginx.rewrite`（或 IIS/Apache 对应规则）。
- **安装页提示写入配置失败**：检查 `conf/`、`application/`、`install/` 目录权限及文件属主是否为 PHP 运行用户。
- **邮件未发送**：检查后台 SMTP 配置是否启用，以及 Cron 是否按计划执行 `public/cli.php`。
- **支付回调未发货**：检查支付渠道是否配置正确、`weburl` 是否为公网 HTTPS 域名、服务器时间是否准确；查看 `log/yewu/` 下的回调日志。
- **升级后访问异常**：确认已执行 `/install/upgrade` 完成数据库升级，并重载 PHP-FPM。

---

## 九、版权、致谢与许可

### 版权声明

- 本项目为开源程序，仅做技术交流使用；程序著作权归 **ZFAKA** 所有。
- 使用本项目所建立的网站与项目作者无任何关联，因使用本项目造成的任何损失由使用者自行承担。
- 完整免责声明请查看 [disclaimer.md](disclaimer.md)。

### 原项目与开发者

感谢原项目作者及所有贡献者：

- **资料空白** — <https://github.com/zlkbdotnet/>
- **榆木 yumusb** — <https://github.com/yumusb>
- Docker 版本：**佰阅部落** — <https://github.com/Baiyuetribe/zfaka>

上游项目文档（旧版 Wiki，供环境配置参考）：<https://github.com/zfaka-plus/zfaka/wiki>

### 开源许可

本项目基于 **GNU Lesser General Public License v3.0（LGPL-3.0）** 开源，完整许可文本见 [LICENSE](LICENSE)。请在遵守许可证及保留版权声明的前提下使用、修改与分发本项目。

---

## 十、反馈与交流

- 原项目交流 QQ 群：701035212
- 问题反馈与功能建议：请在本仓库提交 Issue / Pull Request。
