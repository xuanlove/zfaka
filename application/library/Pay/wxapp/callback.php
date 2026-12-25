<?php
namespace Pay\wxapp;

use \Payment\Notify\PayNotifyInterface;
use \Pay\notify;

class callback implements PayNotifyInterface
{
	private $expectedMchId = '';
	private $expectedAppId = '';

	public function __construct($expectedMchId = '', $expectedAppId = '')
	{
		$this->expectedMchId = (string)$expectedMchId;
		$this->expectedAppId = (string)$expectedAppId;
	}

	public function notifyProcess(array $params)
	{
		if ($this->expectedMchId !== '' && (!isset($params['mch_id']) || !hash_equals($this->expectedMchId, (string)$params['mch_id']))) {
			return false;
		}
		if ($this->expectedAppId !== '' && isset($params['appid']) && !hash_equals($this->expectedAppId, (string)$params['appid'])) {
			return false;
		}
		if (isset($params['fee_type']) && strtoupper((string)$params['fee_type']) !== 'CNY') {
			return false;
		}
		if (!isset($params['total_fee']) || !is_numeric($params['total_fee']) || empty($params['transaction_id']) || empty($params['out_trade_no'])) {
			return false;
		}
		$paymoney = number_format(((float)$params['total_fee']) / 100, 2, '.', '');
		$config = array('paymethod' => 'wxapp', 'tradeid' => $params['transaction_id'], 'paymoney' => $paymoney, 'orderid' => $params['out_trade_no']);
		$notify = new \Pay\notify();
		$data = $notify->run($config);
		return isset($data['code']) && (int)$data['code'] === 1;
	}
}
