<?php
/**
 * 码支付 (codepayalipay) — 默认关闭，启用前请确认上游接口网络可信。
 */
namespace Pay\codepayalipay;
use \Pay\notify;

class codepayalipay
{
	private $apiHost = "http://api2.fateqq.com:52888/creat_order/?";
	private $paymethod = "codepayalipay";

	private function httpGet($url)
	{
		$parts = parse_url($url);
		if (!$parts || !in_array(strtolower(isset($parts['scheme']) ? $parts['scheme'] : ''), array('http', 'https'), true) || !isset($parts['host']) || $parts['host'] !== 'api2.fateqq.com') {
			return false;
		}
		if (function_exists('curl_init')) {
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
			curl_setopt($ch, CURLOPT_TIMEOUT, 12);
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
			if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP')) {
				curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
			}
			$data = curl_exec($ch);
			if (PHP_VERSION_ID < 80500) curl_close($ch);
			return $data;
		}
		$ctx = stream_context_create(array('http' => array('timeout' => 12, 'follow_location' => 0, 'ignore_errors' => true)));
		return @file_get_contents($url, false, $ctx);
	}

	public function pay($payconfig, $params)
	{
		$config = array(
			"id" => (int)$payconfig['app_id'],
			"type" => 1,
			"price" => (float)$params['money'],
			"pay_id" => $params['orderid'],
			"param" => '',
			"act" => 0,
			"outTime" => $payconfig['overtime'],
			"page" => 4,
			"return_url" => rtrim((string)$params['weburl'], '/') . "/product/query/?zlkbmethod=auto&orderid=" . urlencode($params['orderid']),
			"notify_url" => rtrim((string)$params['weburl'], '/') . '/product/notify/?paymethod=' . $this->paymethod,
			"style" => 1,
			"pay_type" => 1,
			"user_ip" => getClientIP(),
			"qrcode_url" => '',
			"chart" => 'utf-8',
		);

		try {
			$back = $this->_create_link($config, $payconfig['app_secret']);
			$codepay_json = $this->httpGet($back['url']);
			$codepay_data = json_decode((string)$codepay_json, true);
			if (is_array($codepay_data)) {
				if (!isset($codepay_data['status']) || $codepay_data['status'] < 0) {
					$msg = isset($codepay_data['msg']) ? strip_tags((string)$codepay_data['msg']) : '支付接口返回错误';
					return array('code' => 1002, 'msg' => $msg, 'data' => '');
				}
				$qr = isset($codepay_data['qrcode']) && is_string($codepay_data['qrcode']) ? $codepay_data['qrcode'] : '';
				if ($qr === '' || strlen($qr) > 4096 || strpos($qr, '<') !== false || strpos($qr, '>') !== false) {
					return array('code' => 1001, 'msg' => '支付二维码数据异常', 'data' => '');
				}
				$money = isset($codepay_data['money']) && is_numeric($codepay_data['money']) ? $codepay_data['money'] : $params['money'];
				$closetime = 600;
				if (isset($codepay_data['endTime'], $codepay_data['serverTime']) && is_numeric($codepay_data['endTime']) && is_numeric($codepay_data['serverTime'])) {
					$closetime = max(30, min(86400, (int)$codepay_data['endTime'] - (int)$codepay_data['serverTime'] - 3));
				}
				$result = array('type' => 0, 'subjump' => 0, 'subjumpurl' => '', 'paymethod' => $this->paymethod, 'qr' => $qr, 'payname' => $payconfig['payname'], 'overtime' => $closetime, 'money' => $money);
				return array('code' => 1, 'msg' => 'success', 'data' => $result);
			}
			return array('code' => 1001, 'msg' => "支付接口请求失败", 'data' => '');
		} catch (\Exception $e) {
			return array('code' => 1000, 'msg' => '支付接口请求失败', 'data' => '');
		}
	}

	public function notify($payconfig)
	{
		$params = is_array($_POST) ? $_POST : array();
		$secret = isset($payconfig['app_secret']) ? (string)$payconfig['app_secret'] : '';
		$givenSign = isset($params['sign']) && is_string($params['sign']) ? $params['sign'] : '';
		$payNo = isset($params['pay_no']) && is_scalar($params['pay_no']) ? (string)$params['pay_no'] : '';
		if ($secret === '' || $givenSign === '' || $payNo === '') {
			return 'error|Notify: auth fail';
		}
		ksort($params);
		$signStr = '';
		foreach ($params as $key => $val) {
			if ($key === 'sign' || !is_scalar($val)) continue;
			if ($val === '' || $val === null) continue;
			$signStr .= ($signStr !== '' ? '&' : '') . $key . '=' . $val;
		}
		if (!hash_equals(md5($signStr . $secret), $givenSign)) {
			return 'error|Notify: auth fail';
		}
		$config = array(
			'paymethod' => $this->paymethod,
			'tradeid' => $payNo,
			'paymoney' => isset($params['money']) ? $params['money'] : '',
			'orderid' => isset($params['pay_id']) ? (string)$params['pay_id'] : ''
		);
		$notify = new \Pay\notify();
		$data = $notify->run($config);
		if (isset($data['code']) && (int)$data['code'] === 1) {
			return 'success';
		}
		return 'error|Notify: ' . (isset($data['msg']) ? $data['msg'] : 'process failed');
	}

	private function _create_link($params, $codepay_key, $host = "")
	{
		ksort($params); //重新排序$data数组
		reset($params); //内部指针指向数组中的第一个元素
		$sign = '';
		$urls = '';
		$urls = '';
		foreach ($params AS $key => $val) {
			if ($val == '') continue;
			if ($key != 'sign') {
				if ($sign != '') {
					$sign .= "&";
					$urls .= "&";
				}
				$sign .= "$key=$val"; //拼接为url参数形式
				$urls .= "$key=" . urlencode($val); //拼接为url参数形式
			}
		}

		$key = md5($sign . $codepay_key);//开始加密
		$query = $urls . '&sign=' . $key; //创建订单所需的参数
		$apiHost = ($host ? $host : $this->apiHost); //网关
		$url = $apiHost . $query; //生成的地址
		return array("url" => $url, "query" => $query, "sign" => $sign, "param" => $urls);
	}
}
