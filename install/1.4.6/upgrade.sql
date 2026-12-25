-- ZFAKA 1.4.6 security and index migration
-- Executed by Model::ExecBatch; structural re-run errors 1050/1060/1061/1091 are ignored, duplicate-entry 1062 is NOT ignored.
-- Duplicate data is cleaned before adding UNIQUE indexes, and multi-statement failure stops for safe retry.

-- 1. Allow tradeid to be NULL, normalize empty/zero values, and deduplicate by the 180-char index prefix
ALTER TABLE `t_order` MODIFY COLUMN `tradeid` varchar(255) NULL DEFAULT NULL COMMENT '外部订单id';
UPDATE `t_order` SET `tradeid` = NULL WHERE `tradeid` = '' OR `tradeid` = '0';
UPDATE `t_order` a INNER JOIN (SELECT LEFT(`tradeid`, 180) AS tid_prefix, MIN(`id`) AS min_id FROM `t_order` WHERE `tradeid` IS NOT NULL GROUP BY LEFT(`tradeid`, 180) HAVING COUNT(*) > 1) b ON LEFT(a.`tradeid`, 180) = b.tid_prefix AND a.`id` <> b.min_id SET a.`tradeid` = NULL;

-- 2. Deduplicate orderid (keep earliest row id; rewritten value stays <= 55 chars)
UPDATE `t_order` a INNER JOIN (SELECT `orderid`, MIN(`id`) AS min_id FROM `t_order` GROUP BY `orderid` HAVING COUNT(*) > 1) b ON a.`orderid` = b.`orderid` AND a.`id` <> b.min_id SET a.`orderid` = CONCAT(LEFT(a.`orderid`, 30), '-dup', a.`id`, '-', LEFT(MD5(a.`id`), 6));

-- 3. Order indexes (separate ALTER statements so an existing index never blocks the remaining ones)
ALTER TABLE `t_order` ADD UNIQUE KEY `uk_orderid` (`orderid`);
ALTER TABLE `t_order` ADD UNIQUE KEY `uk_tradeid` (`tradeid`(180));
ALTER TABLE `t_order` ADD KEY `idx_status_isdelete_addtime` (`status`, `isdelete`, `addtime`);
ALTER TABLE `t_order` ADD KEY `idx_email_addtime` (`email`(100), `addtime`);
ALTER TABLE `t_order` ADD KEY `idx_ip_addtime` (`ip`(45), `addtime`);
ALTER TABLE `t_order` ADD KEY `idx_userid` (`userid`);
ALTER TABLE `t_order` ADD KEY `idx_pid` (`pid`);

-- 4. User email: shorten overlong values, deduplicate, narrow to varchar(150), then add UNIQUE
UPDATE `t_user` SET `email` = LEFT(`email`, 140) WHERE CHAR_LENGTH(`email`) > 140;
UPDATE `t_user` a INNER JOIN (SELECT `email`, MIN(`id`) AS min_id FROM `t_user` GROUP BY `email` HAVING COUNT(*) > 1) b ON a.`email` = b.`email` AND a.`id` <> b.min_id SET a.`email` = CONCAT('dup', a.`id`, '@invalid.local');
ALTER TABLE `t_user` MODIFY COLUMN `email` varchar(150) NOT NULL DEFAULT '' COMMENT '邮箱';
ALTER TABLE `t_user` ADD UNIQUE KEY `uk_email` (`email`);

-- 5. Admin email: same safe order, preserving existing password hashes (MD5 migrates on next login)
UPDATE `t_admin_user` SET `email` = LEFT(`email`, 140) WHERE CHAR_LENGTH(`email`) > 140;
UPDATE `t_admin_user` a INNER JOIN (SELECT `email`, MIN(`id`) AS min_id FROM `t_admin_user` GROUP BY `email` HAVING COUNT(*) > 1) b ON a.`email` = b.`email` AND a.`id` <> b.min_id SET a.`email` = CONCAT('dup', a.`id`, '@invalid.local');
ALTER TABLE `t_admin_user` MODIFY COLUMN `email` varchar(150) NOT NULL DEFAULT '';
ALTER TABLE `t_admin_user` ADD UNIQUE KEY `uk_email` (`email`);

-- 6. Config name UNIQUE
UPDATE `t_config` a INNER JOIN (SELECT `name`, MIN(`id`) AS min_id FROM `t_config` GROUP BY `name` HAVING COUNT(*) > 1) b ON a.`name` = b.`name` AND a.`id` <> b.min_id SET a.`name` = CONCAT('dup', a.`id`, '_', LEFT(a.`name`, 15));
ALTER TABLE `t_config` ADD UNIQUE KEY `uk_name` (`name`);

-- 7. Payment alias UNIQUE
UPDATE `t_payment` a INNER JOIN (SELECT `alias`, MIN(`id`) AS min_id FROM `t_payment` GROUP BY `alias` HAVING COUNT(*) > 1) b ON a.`alias` = b.`alias` AND a.`id` <> b.min_id SET a.`alias` = CONCAT('dup', a.`id`, '_', LEFT(a.`alias`, 35));
ALTER TABLE `t_payment` ADD UNIQUE KEY `uk_alias` (`alias`);

-- 8. IPv6 support for login log IP columns
ALTER TABLE `t_user_login_logs` MODIFY COLUMN `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '登录ip';
ALTER TABLE `t_admin_login_log` MODIFY COLUMN `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '登录ip';

-- 9. Query indexes for card stock, product lists, and email queue worker
ALTER TABLE `t_products_card` ADD KEY `idx_pid_active_isdelete` (`pid`, `active`, `isdelete`);
ALTER TABLE `t_products` ADD KEY `idx_typeid_active_isdelete` (`typeid`, `active`, `isdelete`);
ALTER TABLE `t_products` ADD KEY `idx_active_isdelete` (`active`, `isdelete`);
ALTER TABLE `t_email_queue` ADD KEY `idx_status_isdelete` (`status`, `isdelete`);

-- 10. Complete t_seo columns expected by M_Seo (each statement independent for 1060 idempotency)
ALTER TABLE `t_seo` ADD COLUMN `module` varchar(50) NOT NULL DEFAULT '';
ALTER TABLE `t_seo` ADD COLUMN `controller` varchar(50) NOT NULL DEFAULT '';
ALTER TABLE `t_seo` ADD COLUMN `action` varchar(50) NOT NULL DEFAULT '';
