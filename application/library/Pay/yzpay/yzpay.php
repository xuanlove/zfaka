<?php
/**
 * File: yzpay.php - 有赞支付
 */
namespace Pay\yzpay;

use \Pay\yzpay\YzClient;
use \Pay\notify;

class yzpay
{
	private $paymethod = "yzpay";

	public function pay($payconfig, $params)
	{
		try {
			$yzclient = new YzClient();
			$yzclient->setclientid($payconfig['app_id']);
			$yzclient->setclientsecret($payconfig['app_secret']);
			$yzclient->setkdtid($payconfig['configure3']);
			$yzclient->setqrprice($params['money']);
			$yzclient->setqrname("付费商品-" . $params['orderid']);

			$result = $yzclient->YzQrPayServie();
			if (is_array($result) && !empty($result['response']['qr_code']) && !empty($result['response']['qr_url'])) {
				$qrserver = isset($params['qrserver']) ? $params['qrserver'] : '';
				$result_params = array('type' => 0, 'subjump' => 0, 'paymethod' => $this->paymethod, 'qr' => $qrserver . urlencode($result['response']['qr_url']), 'payname' => $payconfig['payname'], 'overtime' => $payconfig['overtime'], 'money' => $params['money']);
				return array('code' => 1, 'msg' => 'success', 'data' => $result_params);
			}
			return array('code' => 1002, 'msg' => '支付接口请求失败', 'data' => '');
		} catch (\Exception $e) {
			return array('code' => 1000, 'msg' => '支付接口请求失败', 'data' => '');
		}
	}

	public function notify(array $payconfig)
	{
		try {
			$input = file_get_contents('php://input');
			$input_params = json_decode((string)$input, true);
			if (!is_array($input_params)) {
				http_response_code(400);
				return json_encode(array('code' => 400, 'msg' => 'invalid json'));
			}
			if (isset($input_params['test']) && (string)$input_params['test'] === 'true') {
				return '{"code":0,"msg":"success"}';
			}

			$client_id = isset($payconfig['app_id']) ? (string)$payconfig['app_id'] : '';
			$client_secret = isset($payconfig['app_secret']) ? (string)$payconfig['app_secret'] : '';
			$msg = isset($input_params['msg']) && is_string($input_params['msg']) ? $input_params['msg'] : '';
			$sign = isset($input_params['sign']) && is_string($input_params['sign']) ? $input_params['sign'] : '';
			$mode = isset($input_params['mode']) ? (string)$input_params['mode'] : '';
			$type = isset($input_params['type']) ? (string)$input_params['type'] : '';

			// 强制字符串类型 + 常量时间比较，彻底杜绝 JSON int(0) 松散比较绕过
			$calcSign = md5($client_id . $msg . $client_secret);
			if ($msg === '' || $sign === '' || $mode !== '1' || $type !== 'trade_TradePaid' || !hash_equals($calcSign, $sign)) {
				http_response_code(403);
				return json_encode(array('code' => 403, 'msg' => 'auth failed'));
			}

			$imsg = json_decode(urldecode($msg), true);
			if (!is_array($imsg) || empty($imsg['full_order_info']['orders'][0]) || !is_array($imsg['full_order_info']['orders'][0])) {
				http_response_code(400);
				return json_encode(array('code' => 400, 'msg' => 'invalid msg'));
			}
			$orderInfo = $imsg['full_order_info']['orders'][0];
			$amountFen = isset($orderInfo['payment']) && is_numeric($orderInfo['payment']) ? (float)$orderInfo['payment'] : 0;
			$amountYuan = number_format($amountFen / 100, 2, '.', '');

			$title = isset($orderInfo['title']) ? (string)$orderInfo['title'] : '';
			$orderid = '';
			if (preg_match('/付费商品-([A-Za-z0-9_-]+)/', $title, $m)) {
				$orderid = $m[1];
			} elseif (isset($imsg['full_order_info']['order_info']['out_biz_no']) && is_string($imsg['full_order_info']['order_info']['out_biz_no'])) {
				$orderid = $imsg['full_order_info']['order_info']['out_biz_no'];
			}
			$id = isset($input_params['id']) ? (string)$input_params['id'] : (isset($imsg['full_order_info']['order_info']['tid']) ? (string)$imsg['full_order_info']['order_info']['tid'] : '');
			if ($orderid === '' || $id === '') {
				http_response_code(400);
				return json_encode(array('code' => 400, 'msg' => 'missing order id'));
			}

			$config = array('paymethod' => $this->paymethod, 'tradeid' => $id, 'paymoney' => $amountYuan, 'orderid' => $orderid);
			$notify = new \Pay\notify();
			$data = $notify->run($config);
			if (isset($data['code']) && (int)$data['code'] === 1) {
				return '{"code":0,"msg":"success"}';
			}
			http_response_code(500);
			return json_encode(array('code' => 500, 'msg' => isset($data['msg']) ? $data['msg'] : 'failed'), JSON_UNESCAPED_UNICODE);
		} catch (\Throwable $e) {
			if (defined('YEWU_FILE')) {
				$dir = dirname(YEWU_FILE);
				if (!is_dir($dir)) @mkdir($dir, 0755, true);
				@file_put_contents(YEWU_FILE, date('Y-m-d H:i:s') . ' yzpay notify exception: ' . str_replace(array("\r", "\n"), '', $e->getMessage()) . PHP_EOL, FILE_APPEND | LOCK_EX);
			}
			http_response_code(500);
			return json_encode(array('code' => 500, 'msg' => 'internal error'));
		}
	}
}
