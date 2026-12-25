<?php
/**
 * Coinbase Commerce payment (Coinpay).
 */
namespace Pay\coinpay;
use \Pay\notify;

class coinpay
{
	private $apiHost = "https://api.commerce.coinbase.com/charges";
	private $paymethod = "coinpay";

	public function pay($payconfig, $params)
	{
		try {
			$fees = (double)$payconfig['configure4'];
			$price_amount = $fees > 0.00 ? (double)$params['money'] * (1.00 + $fees) : (double)$params['money'];
			$price_amount = number_format($price_amount, 2, '.', '');

			$redirect_url = $params['weburl'] . "/product/query/?zlkbmethod=auto&orderid=" . urlencode($params['orderid']);
			$cancel_url = $redirect_url;

			$config = [
				'name' => $params['productname'],
				'description' => $params['productname'] . '需付款' . $price_amount . '元',
				'pricing_type' => 'fixed_price',
				'local_price' => [
					'amount' => $price_amount,
					'currency' => 'CNY'
				],
				'metadata' => [
					'customer_id' => $params['orderid'],
					'customer_name' => $params['productname']
				],
				'redirect_url' => $redirect_url,
				'cancel_url' => $cancel_url
			];

			$header = array(
				'Content-Type: application/json',
				'X-CC-Api-Key: ' . $payconfig['app_secret'],
				'X-CC-Version: 2018-03-22',
			);

			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $this->apiHost);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
			curl_setopt($ch, CURLOPT_TIMEOUT, 15);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($config));
			$coinpay_json = curl_exec($ch);
			curl_close($ch);

			$coinpay_date = json_decode((string)$coinpay_json, true);
			if (is_array($coinpay_date) && !empty($coinpay_date['data']['hosted_url'])) {
				$result = array('type' => 1, 'subjump' => 0, 'url' => $coinpay_date['data']['hosted_url'], 'paymethod' => $this->paymethod, 'payname' => $payconfig['payname'], 'overtime' => 6000, 'money' => $price_amount);
				return array('code' => 1, 'msg' => 'success', 'data' => $result);
			}
			return array('code' => 1001, 'msg' => "支付接口请求失败", 'data' => '');
		} catch (\Exception $e) {
			return array('code' => 1000, 'msg' => $e->getMessage(), 'data' => '');
		}
	}

	public function notify($payconfig)
	{
		try {
			$payload = file_get_contents('php://input');
			$sig = isset($_SERVER['HTTP_X_CC_WEBHOOK_SIGNATURE']) ? (string)$_SERVER['HTTP_X_CC_WEBHOOK_SIGNATURE'] : '';
			$secret = isset($payconfig['configure3']) ? (string)$payconfig['configure3'] : '';

			// 绝不回显签名、密钥、原始报文或计算出的合法签名，防止签名预言机伪造
			if ($payload === '' || $sig === '' || $secret === '' || !hash_equals(hash_hmac('sha256', $payload, $secret), $sig)) {
				return 'error|Notify: auth Fail';
			}

			$data = json_decode($payload, true);
			if (!is_array($data) || !isset($data['event']['data']) || !is_array($data['event']['data'])) {
				return 'error|Notify: invalid payload';
			}
			$event_data = $data['event']['data'];
			// Coinbase Commerce 确认到账事件
			if (isset($data['event']['type']) && $data['event']['type'] !== 'charge:confirmed') {
				return 'success';
			}

			$return_pay_amount = null;
			$return_currency = '';
			if (!empty($event_data['payments']) && is_array($event_data['payments'])) {
				foreach ($event_data['payments'] as $payment) {
					if (isset($payment['status']) && strtolower((string)$payment['status']) === 'confirmed') {
						$return_pay_amount = isset($payment['value']['local']['amount']) ? $payment['value']['local']['amount'] : null;
						$return_currency = isset($payment['value']['local']['currency']) ? (string)$payment['value']['local']['currency'] : '';
						break;
					}
				}
			}
			if ($return_pay_amount === null || $return_currency !== 'CNY') {
				return 'error|Notify: Wrong currency or unconfirmed payment';
			}
			$return_merchant_order_id = isset($event_data['metadata']['customer_id']) ? (string)$event_data['metadata']['customer_id'] : '';
			$tradeid = isset($event_data['code']) ? (string)$event_data['code'] : (isset($data['id']) ? (string)$data['id'] : '');
			if ($return_merchant_order_id === '' || $tradeid === '') {
				return 'error|Notify: missing order reference';
			}

			$config = array('paymethod' => $this->paymethod, 'tradeid' => $tradeid, 'paymoney' => $return_pay_amount, 'orderid' => $return_merchant_order_id);
			$notify = new \Pay\notify();
			$result = $notify->run($config);
			return isset($result['code']) && (int)$result['code'] === 1 ? 'success' : 'error|Notify: ' . (isset($result['msg']) ? $result['msg'] : 'process failed');
		} catch (\Throwable $e) {
			return 'error|Notify: exception';
		}
	}
}
