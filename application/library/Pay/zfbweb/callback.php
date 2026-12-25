<?php
namespace Pay\zfbweb;

use \Payment\Notify\PayNotifyInterface;
use \Pay\notify;

class callback implements PayNotifyInterface
{
	private $expectedAppId = '';

	public function __construct($expectedAppId = '')
	{
		$this->expectedAppId = (string)$expectedAppId;
	}

	public function notifyProcess(array $params)
	{
		if ($this->expectedAppId !== '' && isset($params['app_id']) && !hash_equals($this->expectedAppId, (string)$params['app_id'])) {
			return false;
		}
		$tradeNo = isset($params['trade_no']) ? $params['trade_no'] : (isset($params['transaction_id']) ? $params['transaction_id'] : '');
		$amount = isset($params['total_amount']) ? $params['total_amount'] : (isset($params['amount']) ? $params['amount'] : '');
		$outTradeNo = isset($params['out_trade_no']) ? $params['out_trade_no'] : (isset($params['order_no']) ? $params['order_no'] : '');
		if ($tradeNo === '' || $outTradeNo === '' || !is_numeric($amount)) {
			return false;
		}
		$config = array('paymethod' => 'zfbweb', 'tradeid' => $tradeNo, 'paymoney' => $amount, 'orderid' => $outTradeNo);
		$notify = new \Pay\notify();
		$data = $notify->run($config);
		return isset($data['code']) && (int)$data['code'] === 1;
	}
}
