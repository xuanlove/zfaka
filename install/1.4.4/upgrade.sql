-- 删除 1.4.4 起下线的“收款宝”支付渠道（按稳定 alias 删除，避免按自增 id 误删其它站点自定义渠道）
DELETE FROM `t_payment` WHERE `alias` IN ('zlkbcodepaywx', 'zlkbcodepayalipay', 'zlkbcodepayqq');
