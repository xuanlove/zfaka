<?php
/**
 * File: notify.php
 * Payment fulfillment core: transactional, row-locked, idempotent.
 */
namespace Pay;

class notify
{
	// 处理支付通知：所有渠道回调统一入口
	public function run(array $params)
	{
		$paymethod = isset($params['paymethod']) ? (string)$params['paymethod'] : '';
		$tradeid   = isset($params['tradeid']) ? trim((string)$params['tradeid']) : '';
		$paymoney  = isset($params['paymoney']) ? $params['paymoney'] : 0;
		$orderid   = isset($params['orderid']) ? (string)$params['orderid'] : '';

		if (!preg_match('/^[A-Za-z0-9_]+$/', $paymethod) || $orderid === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $orderid)) {
			return array('code' => 1000, 'msg' => '回调参数格式非法');
		}
		if (!is_numeric($paymoney) || (float)$paymoney < 0) {
			return array('code' => 1005, 'msg' => '支付金额非法');
		}
		$orderid = substr($orderid, 0, 55);
		// tradeid 为空或后台手工支付的 0 统一存 NULL，便于数据库 UNIQUE 约束忽略空值
		$tradeidDb = ($tradeid === '' || $tradeid === '0') ? null : substr($tradeid, 0, 191);

		$m_order = \Helper::load('order');
		$m_products_card = \Helper::load('products_card');
		$m_email_queue = \Helper::load('email_queue');
		$m_products = \Helper::load('products');
		$m_config = \Helper::load('config');
		$web_config = $m_config->getConfig();

		if (!$m_order->beginTransaction()) {
			return array('code' => 1001, 'msg' => '开启事务失败');
		}

		try {
			// 1. 锁定订单行（FOR UPDATE），同订单并发回调串行执行
			$order = $m_order->Where(array('orderid' => $orderid))->ForUpdate()->SelectOne();
			if (!is_array($order) || empty($order)) {
				$m_order->rollBack();
				return array('code' => 1003, 'msg' => '订单号不存在');
			}

			$prevStatus = (int)$order['status'];
			// 已完结（已完成发货）订单幂等返回成功 ACK，网关停止重试
			if ($prevStatus === 2) {
				$m_order->commit();
				return array('code' => 1, 'msg' => '订单已处理,请勿重复推送');
			}

			$orderCents = (int)round(((float)$order['money']) * 100);
			$payCents = (int)round(((float)$paymoney) * 100);
			if ($payCents < $orderCents) {
				$m_order->rollBack();
				return array('code' => 1005, 'msg' => '支付金额小于订单金额');
			}

			// 外部交易流水号防跨订单复用
			if ($tradeidDb !== null) {
				$usedOrder = $m_order->Where(array('tradeid' => $tradeidDb))->Where('id <> ?', array((int)$order['id']))->SelectOne();
				if (is_array($usedOrder) && !empty($usedOrder)) {
					$m_order->rollBack();
					return array('code' => 1007, 'msg' => '该交易流水号已关联其它订单');
				}
			}

			$payUpdate = array(
				'paytime' => time(),
				'tradeid' => $tradeidDb,
				'paymethod' => $paymethod,
				'paymoney' => number_format((float)$paymoney, 2, '.', ''),
			);

			$product = $m_products->Where(array('id' => (int)$order['pid']))->SelectOne();
			if (!is_array($product) || empty($product)) {
				// 商品已被删除：记录已支付但需人工处理，避免反复自动重试无法完成的履约
				$u = $m_order->Where(array('id' => (int)$order['id']))->Update($payUpdate + array('status' => 3));
				if ($u === false) {
					throw new \RuntimeException('更新订单状态失败');
				}
				$m_order->commit();
				return array('code' => 1, 'msg' => '商品已下架或删除，订单已记录待人工处理');
			}

			$emailswitch = isset($web_config['emailswitch']) && (int)$web_config['emailswitch'] > 0;
			$adminEmail = isset($web_config['adminemail']) && isEmail($web_config['adminemail']) ? $web_config['adminemail'] : '';
			$userEmail = isset($order['email']) && isEmail($order['email']) ? $order['email'] : '';

			// 手工发货商品：已支付进入 status=1 即成功入队（幂等）
			if ((int)$product['auto'] !== 1) {
				if ($prevStatus === 1) {
					$m_order->commit();
					return array('code' => 1, 'msg' => '手工订单已支付，等待发货');
				}
				if ((int)$product['stockcontrol'] > 0) {
					$qtyNum = (int)$order['number'];
					$qty_m = array('qty' => 'qty-' . $qtyNum, 'qty_virtual' => 'qty_virtual-' . $qtyNum, 'qty_sell' => 'qty_sell+' . $qtyNum);
					$us = $m_products->Where(array('id' => (int)$product['id'], 'stockcontrol' => 1))->Update($qty_m, true);
					if ($us === false) {
						throw new \RuntimeException('扣减库存失败');
					}
				}
				$u = $m_order->Where(array('id' => (int)$order['id']))->Update($payUpdate + array('status' => 1));
				if ($u === false) {
					throw new \RuntimeException('更新订单状态失败');
				}
				$m = array();
				if ($emailswitch && $userEmail !== '') {
					$content = '用户:' . $order['email'] . ',购买的商品[' . $order['productname'] . '],属于手工发货类型，管理员即将联系您....请耐心等待!';
					$m[] = array('email' => $order['email'], 'subject' => '商品购买成功', 'content' => $content, 'addtime' => time(), 'status' => 0);
				}
				if ($adminEmail !== '') {
					$content = '用户:' . $order['email'] . ',购买的商品[' . $order['productname'] . '],属于手工发货类型，请尽快联系他!';
					if (!empty($order['addons'])) {
						$content .= '订单附加信息：' . $order['addons'];
					}
					$m[] = array('email' => $adminEmail, 'subject' => '用户购买商品', 'content' => $content, 'addtime' => time(), 'status' => 0);
				}
				if (!empty($m) && $m_email_queue->MultiInsert($m) === false) {
					throw new \RuntimeException('写入邮件队列失败');
				}
				if (!$m_order->commit()) {
					return array('code' => 1001, 'msg' => '提交事务失败');
				}
				return array('code' => 1, 'msg' => '手工订单');
			}

			// 自动发货商品：若历史遗留订单已写入卡密但未置完成，补齐完成状态
			if ($prevStatus !== 0 && !empty($order['kami'])) {
				$u = $m_order->Where(array('id' => (int)$order['id']))->Update($payUpdate + array('status' => 2));
				if ($u === false) {
					throw new \RuntimeException('更新订单完成状态失败');
				}
				$m_order->commit();
				return array('code' => 1, 'msg' => '自动发卡(状态修复)');
			}

			$stockcontrol = (int)$product['stockcontrol'];
			$limit = $stockcontrol > 0 ? (int)$order['number'] : 1;
			if ($limit < 1) $limit = 1;

			$cards = array();
			if ($stockcontrol > 0) {
				$cards = $m_products_card->Where(array('pid' => (int)$order['pid'], 'active' => 0, 'isdelete' => 0))
					->Order(array('id' => 'ASC'))->Limit($limit)->ForUpdate()->Select();
			} else {
				$cards = $m_products_card->Where(array('pid' => (int)$order['pid'], 'active' => 0, 'isdelete' => 0))
					->Order(array('id' => 'ASC'))->Limit(1)->ForUpdate()->Select();
			}

			if ($cards === false) {
				// SQL 查询异常不能当作缺货提交 status=3，抛出由事务整体回滚等待重试
				throw new \RuntimeException('查询可用卡密失败');
			}
			if (!is_array($cards) || count($cards) !== $limit) {
				// 库存不足：提交支付事实与 status=3，允许后续补货后通过回调重试或后台补发
				$u = $m_order->Where(array('id' => (int)$order['id']))->Update($payUpdate + array('status' => 3));
				if ($u === false) {
					throw new \RuntimeException('更新缺货状态失败');
				}
				$m = array();
				// 仅在首次由待付款变为缺货时发送提醒，避免重试刷邮件
				if ($prevStatus === 0) {
					if ($emailswitch && $userEmail !== '') {
						$content = '用户:' . $order['email'] . ',购买的商品[' . $order['productname'] . '],由于库存不足暂时无法处理,管理员正在拼命处理中....请耐心等待!';
						$m[] = array('email' => $userEmail, 'subject' => '商品购买成功', 'content' => $content, 'addtime' => time(), 'status' => 0);
					}
					if ($adminEmail !== '') {
						$content = '用户:' . $order['email'] . ',购买的商品[' . $order['productname'] . '],由于库存不足暂时无法处理,请尽快处理!';
						$m[] = array('email' => $adminEmail, 'subject' => '用户购买商品', 'content' => $content, 'addtime' => time(), 'status' => 0);
					}
					if (!empty($m) && $m_email_queue->MultiInsert($m) === false) {
						throw new \RuntimeException('写入邮件队列失败');
					}
				}
				$m_order->commit();
				return array('code' => 1006, 'msg' => '库存不足,无法处理');
			}

			$card_mi_array = array();
			$card_id_array = array();
			foreach ($cards as $c) {
				$card_mi_array[] = (string)$c['card'];
				$card_id_array[] = (int)$c['id'];
			}
			$card_mi_str = implode(',', $card_mi_array);

			if ($stockcontrol > 0) {
				// 原子占用卡密：要求受影响行数严格等于购买数量，否则整单回滚
				$uc = $m_products_card->Where(array('id' => $card_id_array, 'active' => 0, 'isdelete' => 0))->Update(array('active' => 1));
				if ($uc === false || (int)$uc !== $limit) {
					throw new \RuntimeException('卡密并发占用冲突');
				}
				// 库存带下界条件扣减，杜绝负库存
				$qtyNum = (int)$order['number'];
				$qty_m = array('qty' => 'qty-' . $qtyNum, 'qty_virtual' => 'qty_virtual-' . $qtyNum, 'qty_sell' => 'qty_sell+' . $qtyNum);
				$us = $m_products->Where(array('id' => (int)$product['id'], 'stockcontrol' => 1))
					->Where('qty >= ?', array($qtyNum))->Update($qty_m, true);
				if ($us === false || (int)$us < 1) {
					throw new \RuntimeException('库存扣减并发冲突');
				}
				$kucunNotic = ';当前商品库存剩余:' . ((int)$product['qty'] - $qtyNum);
			} else {
				$qty_m = array('qty_sell' => 'qty_sell+' . (int)$order['number']);
				$m_products->Where(array('id' => (int)$product['id'], 'stockcontrol' => 0))->Update($qty_m, true);
				$kucunNotic = '';
			}

			$u = $m_order->Where(array('id' => (int)$order['id']))->Update($payUpdate + array('status' => 2, 'kami' => $card_mi_str));
			if ($u === false) {
				throw new \RuntimeException('写入订单卡密失败');
			}

			$m = array();
			if ($emailswitch && $userEmail !== '') {
				$content = '用户:' . $order['email'] . ',购买的商品[' . $order['productname'] . '],密码是:' . $card_mi_str;
				$m[] = array('email' => $userEmail, 'subject' => '商品购买成功', 'content' => $content, 'addtime' => time(), 'status' => 0);
			}
			if ($adminEmail !== '') {
				$content = '用户:' . $order['email'] . ',购买的商品[' . $order['productname'] . '],密码发送成功' . $kucunNotic;
				$m[] = array('email' => $adminEmail, 'subject' => '用户购买商品', 'content' => $content, 'addtime' => time(), 'status' => 0);
			}
			if (!empty($m) && $m_email_queue->MultiInsert($m) === false) {
				throw new \RuntimeException('写入邮件队列失败');
			}

			$m_order->commit();
			return array('code' => 1, 'msg' => '自动发卡');
		} catch (\Throwable $e) {
			$m_order->rollBack();
			$this->logNotifyError($e->getMessage());
			return array('code' => 1001, 'msg' => '订单处理异常，请稍后重试');
		}
	}

	private function logNotifyError($msg)
	{
		$dir = defined('YEWU_FILE') ? dirname(YEWU_FILE) : sys_get_temp_dir();
		if (!is_dir($dir)) @mkdir($dir, 0755, true);
		$line = date('Y-m-d H:i:s') . ' | notify error: ' . str_replace(array("\r", "\n"), ' ', (string)$msg) . PHP_EOL;
		@file_put_contents($dir . '/notify-error-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
	}
}
