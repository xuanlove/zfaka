INSERT INTO `t_payment` (`payment`, `payname`, `payimage`, `alias`, `sign_type`, `app_id`, `app_secret`, `ali_public_key`, `rsa_private_key`, `configure3`, `configure4`, `overtime`, `active`)
SELECT 'CoinPay', 'CoinPay', '/res/images/pay/coinbase.png', 'coinpay', 'MD5', '', '', '', '', '', '', 6000, 0
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM (SELECT `alias` FROM `t_payment` GROUP BY `alias`) AS `tmp_payment` WHERE `tmp_payment`.`alias` = 'coinpay'
);
