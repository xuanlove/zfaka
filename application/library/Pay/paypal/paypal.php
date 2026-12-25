<?php
/**
 * File: paypal.php
 * PayPal Checkout (create + capture on return, with real amount/currency/invoice verification).
 */
namespace Pay\paypal;

use \PayPalCheckoutSdk\Core\PayPalHttpClient;
use \PayPalCheckoutSdk\Core\SandboxEnvironment;
use \PayPalCheckoutSdk\Core\ProductionEnvironment;

use \PayPalCheckoutSdk\Orders\OrdersCreateRequest;
use \PayPalCheckoutSdk\Orders\OrdersCaptureRequest;
use \PayPalCheckoutSdk\Orders\OrdersGetRequest;

class paypal
{
	private $paymethod = "paypal";

	private function getClient($payconfig)
	{
		if (isset($payconfig['configure3']) && $payconfig['configure3'] == "live") {
			$environment = new ProductionEnvironment($payconfig['app_id'], $payconfig['app_secret']);
		} else {
			$environment = new SandboxEnvironment($payconfig['app_id'], $payconfig['app_secret']);
		}
		return new PayPalHttpClient($environment);
	}

	public function pay($payconfig, $params)
	{
		try {
			$rate = (double)$payconfig['configure4'];
			if ($rate <= 0) {
				return array('code' => 1001, 'msg' => '请先正确配置 PayPal 美元汇率(必须大于0)', 'data' => '');
			}
			$money = number_format(round(((double)$params['money']) / $rate, 2), 2, '.', '');
			if ((double)$money < 0.01) {
				return array('code' => 1001, 'msg' => '折算后的美元金额过小', 'data' => '');
			}
			$weburl = rtrim((string)$params['weburl'], '/');

			$client = $this->getClient($payconfig);
			$request = new OrdersCreateRequest();
			$request->headers["prefer"] = "return=representation";
			$request->body = array(
				'intent' => 'CAPTURE',
				'application_context' => array(
					'return_url' => $weburl . "/product/order/payjump?paymethod=paypal&orderid=" . urlencode($params['orderid']),
					'cancel_url' => $weburl . "/product/order/pay/?oid=" . urlencode(base64_encode($params['orderid'])),
					'brand_name' => $params['webname'],
					'locale' => 'zh-CN',
					'landing_page' => 'BILLING',
					'shipping_preferences' => 'NO_SHIPPING',
					'user_action' => 'PAY_NOW',
				),
				'purchase_units' => array(
					array(
						'invoice_id' => (string)$params['orderid'],
						'description' => '请核对付款信息',
						'amount' => array(
							'currency_code' => 'USD',
							'value' => $money,
						),
					),
				),
			);

			$response = $client->execute($request);
			if ($response->statusCode == 201) {
				$url = '';
				foreach ($response->result->links as $link) {
					if ($link->rel == "approve") {
						$url = $link->href;
						break;
					}
				}
				if ($url === '') {
					return array('code' => 1000, 'msg' => '未获取到支付链接', 'data' => '');
				}
				// 记录本次 PayPal 订单号与折算后的期望美元金额；仅更新待支付订单
				$m_order = \Helper::load('order');
				$m_order->Where(array('orderid' => $params['orderid'], 'status' => 0))->Update(array('configure1' => $response->result->id, 'configure2' => $money));

				$result = array('type' => 1, 'subjump' => 0, 'paymethod' => $this->paymethod, 'url' => $url, 'payname' => $payconfig['payname'], 'overtime' => $payconfig['overtime'], 'money' => $params['money']);
				return array('code' => 1, 'msg' => 'success', 'data' => $result);
			}
			return array('code' => 1000, 'msg' => "支付接口请求失败", 'data' => '');
		} catch (\Exception $e) {
			return array('code' => 1000, 'msg' => '支付接口请求异常', 'data' => '');
		}
	}

	public function notify($payconfig)
	{
		return 'error|PayPal webhook not enabled';
	}

	public function jump($payconfig, $params)
	{
		try {
			$order = $params['order'];
			$m_order = \Helper::load('order');
			// 已支付订单直接跳转结果页（幂等）
			if ((int)$order['status'] >= 1) {
				header("location:/product/query/?zlkbmethod=auto&orderid=" . urlencode($order['orderid']));
				exit();
			}

			$paypalOrderId = isset($order['configure1']) ? trim((string)$order['configure1']) : '';
			if ($paypalOrderId === '') {
				header("location:/product/order/pay/?oid=" . urlencode(base64_encode($order['orderid'])));
				exit();
			}
			$client = $this->getClient($payconfig);
			$request = new OrdersCaptureRequest($paypalOrderId);
			$request->headers["prefer"] = "return=representation";
			$response = $client->execute($request);

			if ($response->statusCode == "201" && $response->result && $response->result->status == "COMPLETED") {
				// 拉取订单详情核对 invoice_id、币种和实际扣款金额
				$detailRes = $client->execute(new OrdersGetRequest($paypalOrderId));
				$detail = $detailRes->result;
				$rate = (double)$payconfig['configure4'];
				$expectedUsd = isset($order['configure2']) && is_numeric($order['configure2']) && (float)$order['configure2'] > 0
					? (float)$order['configure2']
					: round(((float)$order['money']) / max(0.0001, $rate), 2);

				$verified = false;
				$captureId = $paypalOrderId;
				if (isset($detail->purchase_units) && is_array($detail->purchase_units)) {
					foreach ($detail->purchase_units as $unit) {
						$invoiceId = isset($unit->invoice_id) ? (string)$unit->invoice_id : '';
						if ($invoiceId !== (string)$order['orderid']) {
							continue;
						}
						if (empty($unit->payments->captures) || !is_array($unit->payments->captures)) {
							continue;
						}
						foreach ($unit->payments->captures as $cap) {
							if (isset($cap->status) && $cap->status === 'COMPLETED'
								&& isset($cap->amount->currency_code) && $cap->amount->currency_code === 'USD'
								&& isset($cap->amount->value) && ((float)$cap->amount->value + 0.0001) >= $expectedUsd) {
								$verified = true;
								if (!empty($cap->id)) $captureId = (string)$cap->id;
								break 2;
							}
						}
					}
				}

				if ($verified) {
					$config = array(
						'paymethod' => $this->paymethod,
						'tradeid' => $captureId,
						// 已按汇率核对实际美元扣款足额，订单人民币金额视为足额到账
						'paymoney' => $order['money'],
						'orderid' => $order['orderid']
					);
					$notify = new \Pay\notify();
					$notify->run($config);
				} else {
					$dir = defined('YEWU_FILE') ? dirname(YEWU_FILE) : sys_get_temp_dir();
					@file_put_contents($dir . '/paypal-verify-' . date('Y-m-d') . '.log', date('Y-m-d H:i:s') . ' capture amount/invoice mismatch for ' . $order['orderid'] . PHP_EOL, FILE_APPEND | LOCK_EX);
				}
			}
			header("location:/product/query/?zlkbmethod=auto&orderid=" . urlencode($order['orderid']));
			exit();
		} catch (\Exception $e) {
			$oid = isset($params['orderid']) ? (string)$params['orderid'] : '';
			header("location:/product/order/pay/?oid=" . urlencode(base64_encode($oid)));
			exit();
		}
	}
}
