-- ZFAKA 1.4.6 数据库升级脚本
-- 幂等设计：可重复执行；重复索引(1061)、重复列(1060)、主键/表已存在(1050)、不可删除不存在列(1091)由升级器忽略，1062 不忽略。

-- --------------------------------------------------------
-- 1. t_order.tradeid：允许 NULL，清洗空值、重复前缀后建立唯一前缀索引
-- --------------------------------------------------------
ALTER TABLE `t_order` MODIFY COLUMN `tradeid` varchar(255) NULL DEFAULT NULL COMMENT '外部订单id';
UPDATE `t_order` SET `tradeid` = NULL WHERE `tradeid` = '' OR `tradeid` = '0';
UPDATE `t_order` `o`
INNER JOIN (
    SELECT LEFT(`tradeid`, 180) AS `p`, MIN(`id`) AS `mid`
    FROM `t_order`
    WHERE `tradeid` IS NOT NULL
    GROUP BY LEFT(`tradeid`, 180)
    HAVING COUNT(*) > 1
) `b` ON LEFT(`o`.`tradeid`, 180) = `b`.`p`
SET `o`.`tradeid` = NULL
WHERE `o`.`tradeid` IS NOT NULL AND `o`.`id` <> `b`.`mid`;
ALTER TABLE `t_order` ADD UNIQUE KEY `uk_tradeid` (`tradeid`(180));

-- --------------------------------------------------------
-- 2. t_order.orderid：清洗重复订单号后建立唯一索引
-- --------------------------------------------------------
UPDATE `t_order` `o`
INNER JOIN (
    SELECT `orderid`, MIN(`id`) AS `mid`
    FROM `t_order`
    GROUP BY `orderid`
    HAVING COUNT(*) > 1
) `b` ON `o`.`orderid` = `b`.`orderid`
SET `o`.`orderid` = CONCAT(LEFT(`o`.`orderid`, 30), '-dup', `o`.`id`, '-', LEFT(MD5(`o`.`id`), 6))
WHERE `o`.`id` <> `b`.`mid`;
ALTER TABLE `t_order` ADD UNIQUE KEY `uk_orderid` (`orderid`);

-- --------------------------------------------------------
-- 3. t_order 普通索引（每条 ALTER 独立语句）
-- --------------------------------------------------------
ALTER TABLE `t_order` ADD KEY `idx_status_isdelete_addtime` (`status`, `isdelete`, `addtime`);
ALTER TABLE `t_order` ADD KEY `idx_email_addtime` (`email`(100), `addtime`);
ALTER TABLE `t_order` ADD KEY `idx_ip_addtime` (`ip`(45), `addtime`);
ALTER TABLE `t_order` ADD KEY `idx_userid` (`userid`);
ALTER TABLE `t_order` ADD KEY `idx_pid` (`pid`);

-- --------------------------------------------------------
-- 4. t_user / t_admin_user 邮箱：先截断长邮箱，再清洗重复（含空字符串），再改列宽并加唯一索引
-- --------------------------------------------------------
UPDATE `t_user` SET `email` = LEFT(`email`, 140) WHERE CHAR_LENGTH(`email`) > 140;
UPDATE `t_user` `u`
INNER JOIN (
    SELECT `email`, MIN(`id`) AS `mid`
    FROM `t_user`
    GROUP BY `email`
    HAVING COUNT(*) > 1
) `b` ON `u`.`email` = `b`.`email`
SET `u`.`email` = CONCAT('dup', `u`.`id`, '@invalid.local')
WHERE `u`.`id` <> `b`.`mid`;
ALTER TABLE `t_user` MODIFY COLUMN `email` varchar(150) NOT NULL DEFAULT '' COMMENT '邮箱';
ALTER TABLE `t_user` ADD UNIQUE KEY `uk_email` (`email`);

UPDATE `t_admin_user` SET `email` = LEFT(`email`, 140) WHERE CHAR_LENGTH(`email`) > 140;
UPDATE `t_admin_user` `a`
INNER JOIN (
    SELECT `email`, MIN(`id`) AS `mid`
    FROM `t_admin_user`
    GROUP BY `email`
    HAVING COUNT(*) > 1
) `b` ON `a`.`email` = `b`.`email`
SET `a`.`email` = CONCAT('dup', `a`.`id`, '@invalid.local')
WHERE `a`.`id` <> `b`.`mid`;
ALTER TABLE `t_admin_user` MODIFY COLUMN `email` varchar(150) NOT NULL DEFAULT '';
ALTER TABLE `t_admin_user` ADD UNIQUE KEY `uk_email` (`email`);

-- --------------------------------------------------------
-- 5. t_config.name 与 t_payment.alias：先清洗重复再建立唯一索引
-- --------------------------------------------------------
UPDATE `t_config` `c`
INNER JOIN (
    SELECT `name`, MIN(`id`) AS `mid`
    FROM `t_config`
    GROUP BY `name`
    HAVING COUNT(*) > 1
) `b` ON `c`.`name` = `b`.`name`
SET `c`.`name` = CONCAT('dup', `c`.`id`, '_', LEFT(`c`.`name`, 15))
WHERE `c`.`id` <> `b`.`mid`;
ALTER TABLE `t_config` ADD UNIQUE KEY `uk_name` (`name`);

UPDATE `t_payment` `p`
INNER JOIN (
    SELECT `alias`, MIN(`id`) AS `mid`
    FROM `t_payment`
    GROUP BY `alias`
    HAVING COUNT(*) > 1
) `b` ON `p`.`alias` = `b`.`alias`
SET `p`.`alias` = CONCAT('dup', `p`.`id`, '_', LEFT(`p`.`alias`, 35))
WHERE `p`.`id` <> `b`.`mid`;
ALTER TABLE `t_payment` ADD UNIQUE KEY `uk_alias` (`alias`);

-- --------------------------------------------------------
-- 6. 登录日志 IP 列宽、商品/卡密/邮件队列普通索引、t_seo 字段
-- --------------------------------------------------------
ALTER TABLE `t_user_login_logs` MODIFY COLUMN `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '登录ip';
ALTER TABLE `t_admin_login_log` MODIFY COLUMN `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '登录ip';
ALTER TABLE `t_products_card` ADD KEY `idx_pid_active_isdelete` (`pid`, `active`, `isdelete`);
ALTER TABLE `t_products` ADD KEY `idx_typeid_active_isdelete` (`typeid`, `active`, `isdelete`);
ALTER TABLE `t_products` ADD KEY `idx_active_isdelete` (`active`, `isdelete`);
ALTER TABLE `t_email_queue` ADD KEY `idx_status_isdelete` (`status`, `isdelete`);
ALTER TABLE `t_seo` ADD COLUMN `module` varchar(50) NOT NULL DEFAULT '';
ALTER TABLE `t_seo` ADD COLUMN `controller` varchar(50) NOT NULL DEFAULT '';
ALTER TABLE `t_seo` ADD COLUMN `action` varchar(50) NOT NULL DEFAULT '';
