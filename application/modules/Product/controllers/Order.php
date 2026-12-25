<?php
/*
 * 功能：商品订单控制器
 */
class OrderController extends ProductBasicController
{
	private $m_products;
	private $m_order;
	private $m_user;
	private $m_payment;
	private $m_products_pifa;

    public function init()
    {
        parent::init();
		$this->m_products = $this->load('products');
		$this->m_order = $this->load('order');
		$this->m_user = $this->load('user');
		$this->m_payment = $this->load('payment');
		$this->m_products_pifa = $this->load('products_pifa');
    }

	public function buyAction()
	{
		$pidRaw = $this->getPost('pid');
		$numberRaw = $this->getPost('number');
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_scalar($pidRaw) || !is_numeric($pidRaw) || !is_scalar($numberRaw) || !is_numeric($numberRaw)) {
			Helper::response(array('code' => 1000, 'msg' => '参数错误'));
		}
		$pid = (int)ceil((float)$pidRaw);
		$number = (int)ceil((float)$numberRaw);
		if ($pid <= 0 || $number <= 0 || $number > 10000) {
			Helper::response(array('code' => 1000, 'msg' => '商品或数量参数错误'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($this->isRateLimited('order_buy', 40, 600)) {
			Helper::response(array('code' => 1005, 'msg' => '下单过于频繁，请稍后再试'));
		}
		$this->hitRateLimit('order_buy', 600);

		$chapwd = self::normalizeChapwd($this->getPost('chapwd', false));
		if (isset($this->config['querycontactswitch']) && (int)$this->config['querycontactswitch'] > 0) {
			if ($chapwd === '' || strlen($chapwd) < 1) {
				Helper::response(array('code' => 1006, 'msg' => '请填写有效的查询密码'));
			}
		}

		// 联系方式（登录用户强制使用其账号邮箱）
		if ($this->login && $this->userid && !empty($this->uinfo['email'])) {
			$email = strtolower($this->uinfo['email']);
			$qq = '';
		} elseif (isset($this->config['orderinputtype']) && (string)$this->config['orderinputtype'] === '2') {
			$qqRaw = $this->getPost('qq', false);
			if (!is_scalar($qqRaw) || !preg_match('/^\d{4,12}$/', (string)$qqRaw)) {
				Helper::response(array('code' => 1006, 'msg' => 'QQ格式不正确'));
			}
			$qq = (string)$qqRaw;
			$email = $qq . '@qq.com';
		} else {
			$emailRaw = $this->getPost('email', false);
			$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
			if (!isEmail($email)) {
				Helper::response(array('code' => 1006, 'msg' => '邮箱格式不正确'));
			}
			$qq = '';
		}

		$product = $this->m_products->Where(array('id' => $pid, 'active' => 1, 'isdelete' => 0))->SelectOne();
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1002, 'msg' => '商品不存在或已下架'));
		}
		$category = $this->load('products_type')->Where(array('id' => (int)$product['typeid'], 'active' => 1, 'isdelete' => 0))->SelectOne();
		if (!is_array($category) || empty($category)) {
			Helper::response(array('code' => 1002, 'msg' => '商品所属分类未开放'));
		}

		// 密码分类服务端校验（优先使用本会话已验证记录，兼容直接提交密码）
		if (strlen((string)$category['password']) > 0) {
			if (!$this->hasPasswordAccess('group', (int)$category['id'], $category['password'])) {
				$gp = $this->getPost('grouppassword', false);
				if (!is_string($gp) || $gp === '') {
					$gp = $this->getPost('category_password', false);
				}
				if (!is_string($gp) || $gp === '' || !$this->verifyPasswordWithLimit('group', (int)$category['id'], $gp, (string)$category['password'])) {
					Helper::response(array('code' => 1002, 'msg' => '需要验证分类访问密码'));
				}
			}
		}

		// 密码商品服务端校验
		if (strlen((string)$product['password']) > 0) {
			if (!$this->hasPasswordAccess('product', $pid, $product['password'])) {
				$pp = $this->getPost('productpassword', false);
				if (!is_string($pp) || $pp === '') {
					$pp = $this->getPost('password', false);
				}
				if (!is_string($pp) || $pp === '' || !$this->verifyPasswordWithLimit('product', $pid, $pp, (string)$product['password'])) {
					Helper::response(array('code' => 1002, 'msg' => '需要验证商品访问密码'));
				}
			}
		}

		// 库存控制
		if ((int)$product['stockcontrol'] === 1) {
			if ((int)$product['qty'] < 1 || $number > (int)$product['qty']) {
				Helper::response(array('code' => 1004, 'msg' => '库存不足'));
			}
		}

		// 单笔限购（0 表示不限制）
		if (isset($this->config['limitorderqty']) && (int)$this->config['limitorderqty'] > 0) {
			if ($number > (int)$this->config['limitorderqty']) {
				Helper::response(array('code' => 1005, 'msg' => '下单数量超限'));
			}
		}

		$myip = getClientIP();
		$starttime = strtotime(date('Y-m-d 00:00:00'));
		$endtime = strtotime(date('Y-m-d 23:59:59'));

		if (isset($this->config['limitiporder']) && (int)$this->config['limitiporder'] > 0) {
			$total = $this->m_order->Where(array('ip' => $myip, 'status' => 0, 'isdelete' => 0))
				->Where('addtime >= ? AND addtime <= ?', array($starttime, $endtime))->Total();
			if ($total >= (int)$this->config['limitiporder']) {
				Helper::response(array('code' => 1005, 'msg' => '处理失败,您有太多未付款订单了'));
			}
		}

		if (isset($this->config['limitemailorder']) && (int)$this->config['limitemailorder'] > 0) {
			$total = $this->m_order->Where(array('email' => $email, 'status' => 0, 'isdelete' => 0))
				->Where('addtime >= ? AND addtime <= ?', array($starttime, $endtime))->Total();
			if ($total >= (int)$this->config['limitemailorder']) {
				Helper::response(array('code' => 1006, 'msg' => '处理失败,您有太多未付款订单了'));
			}
		}

		// 附加信息严格校验：强制数组、标签去空、数量精确相等、逐项非空
		$p_addons = array();
		if (!empty($product['addons'])) {
			foreach (explode(',', (string)$product['addons']) as $label) {
				$label = trim($label);
				if ($label !== '') $p_addons[] = $label;
			}
		}
		$o_addons = '';
		if (!empty($p_addons)) {
			$addons = $this->getPost('addons', false);
			if (!is_array($addons) || count($addons) !== count($p_addons)) {
				Helper::response(array('code' => 1006, 'msg' => '自定义内容填写不完整'));
			}
			$parts = array();
			foreach ($p_addons as $i => $label) {
				$val = isset($addons[$i]) && is_scalar($addons[$i]) ? trim((string)$addons[$i]) : '';
				if ($val === '' || strlen($val) > 1000) {
					Helper::response(array('code' => 1006, 'msg' => '自定义内容“' . $label . '”不能为空或过长'));
				}
				$parts[] = $label . ':' . $val;
			}
			$o_addons = implode(';', $parts) . ';';
		}

		// 游客订单 userid 一律为 0，绝不按邮箱绑定到他人已有会员账户
		$userid = ($this->login && $this->userid) ? (int)$this->userid : 0;

		$prefix = isset($this->config['orderprefix']) ? preg_replace('/[^A-Za-z0-9]/', '', (string)$this->config['orderprefix']) : 'zlkb';
		if ($prefix === '') $prefix = 'zlkb';

		// 整数分计算金额，避免浮点舍入误差与超小金额舍入为 0
		$priceCents = (int)round(((float)$product['price']) * 100);
		$moneyCents = $priceCents * $number;
		if (isset($this->config['discountswitch']) && $this->config['discountswitch']) {
			$pifa = $this->m_products_pifa->getPifa($pid);
			if (is_array($pifa) && !empty($pifa)) {
				foreach ($pifa as $pf) {
					if ($number >= (int)$pf['qty']) {
						$moneyCents = (int)round($moneyCents * (float)$pf['discount']);
						break;
					}
				}
			}
		}
		if ($moneyCents < 1) $moneyCents = 1;
		$money = number_format($moneyCents / 100, 2, '.', '');

		$id = false;
		$orderid = '';
		for ($attempt = 0; $attempt < 3; $attempt++) {
			// 日期前缀 + 10 位密码学随机十六进制后缀（40bit 随机熵/秒，防撞单）
			$orderid = substr($prefix . date('YmdHis') . strtoupper(bin2hex(random_bytes(5))), 0, 55);
			$m = array(
				'orderid' => $orderid,
				'userid' => $userid,
				'email' => $email,
				'qq' => $qq,
				'pid' => $pid,
				'productname' => (string)$product['name'],
				'price' => $product['price'],
				'number' => $number,
				'money' => $money,
				'chapwd' => $chapwd,
				'ip' => $myip,
				'status' => 0,
				'addons' => $o_addons,
				'addtime' => time(),
			);
			$id = $this->m_order->Insert($m);
			if ($id !== false && (int)$id > 0) {
				break;
			}
			// 仅当非唯一冲突时直接失败
			$dup = $this->m_order->Where(array('orderid' => $orderid))->SelectOne();
			if (!is_array($dup) || empty($dup)) {
				$id = false;
				break;
			}
		}

		if ($id !== false && (int)$id > 0) {
			$this->rememberOrderOwner($orderid);
			$this->setSession('order_email', $email);
			Helper::response(array('code' => 1, 'msg' => '下单成功', 'data' => array('oid' => base64_encode($orderid))));
		}
		Helper::response(array('code' => 1003, 'msg' => '订单异常，请稍后重试'));
	}

	public function payAction()
	{
		$data = array('code' => 1001, 'msg' => '', 'order' => array(), 'payments' => array());
		$oid = $this->get('oid', false);
		$decoded = is_string($oid) ? base64_decode($oid, true) : false;
		if (is_string($decoded) && $decoded !== '') {
			$starttime = strtotime('-1 day');
			$order = $this->m_order->Where(array('orderid' => $decoded, 'isdelete' => 0))
				->Where('addtime >= ?', array($starttime))->SelectOne();
			if (!is_array($order) || empty($order)) {
				$data['code'] = 1002;
				$data['msg'] = '订单不存在(最近1天)';
			} elseif (!$this->isOrderOwner($order)) {
				$data['code'] = 1003;
				$data['msg'] = '拒绝查询：当前会话无权查看该订单';
			} else {
				$this->grantOrderQueryAuth($order['orderid']);
				$data['order'] = $order;
				$rawPayments = $this->m_payment->getConfig();
				$safePayments = array();
				// 仅向视图暴露支付图标/名称等公开字段，绝不把密钥赋给模板
				foreach ($rawPayments as $alias => $p) {
					$safePayments[] = array(
						'alias' => $alias,
						'payment' => isset($p['payment']) ? $p['payment'] : '',
						'payname' => isset($p['payname']) ? $p['payname'] : '',
						'payimage' => isset($p['payimage']) ? $p['payimage'] : '',
						'active' => isset($p['active']) ? (int)$p['active'] : 0,
					);
				}
				$data['payments'] = $safePayments;
				$data['code'] = 1;
			}
		} else {
			$data['msg'] = '订单号参数无效';
		}
		$data['title'] = '订单支付';
		$this->getView()->assign($data);
	}

	public function payajaxAction()
	{
		$paymethod = $this->getPost('paymethod', false);
		$oid = $this->getPost('oid', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($paymethod) || !preg_match('/^[a-zA-Z0-9_]+$/', $paymethod) || !is_string($oid) || $oid === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$decoded = base64_decode($oid, true);
		if (!is_string($decoded) || $decoded === '') {
			Helper::response(array('code' => 1000, 'msg' => '订单参数错误'));
		}

		$starttime = strtotime('-1 day');
		$order = $this->m_order->Where(array('orderid' => $decoded, 'isdelete' => 0))
			->Where('addtime >= ?', array($starttime))->SelectOne();
		if (!is_array($order) || empty($order)) {
			Helper::response(array('code' => 1003, 'msg' => '订单不存在(最近1天)'));
		}
		if (!$this->isOrderOwner($order)) {
			Helper::response(array('code' => 1003, 'msg' => '无权操作他人订单'));
		}
		if ($this->isRateLimited('pay_ajax', 30, 300, $decoded)) {
			Helper::response(array('code' => 1005, 'msg' => '操作过于频繁，请稍后再试'));
		}
		$this->hitRateLimit('pay_ajax', 300, $decoded);

		if ((int)$order['status'] > 0) {
			Helper::response(array('code' => 1004, 'msg' => '订单已支付成功'));
		}

		$payments = $this->m_payment->getConfig();
		if (!isset($payments[$paymethod]) || empty($payments[$paymethod]) || (int)$payments[$paymethod]['active'] <= 0) {
			Helper::response(array('code' => 1002, 'msg' => '支付渠道已关闭'));
		}
		$payclass = "\\Pay\\" . $paymethod . "\\" . $paymethod;
		if (!class_exists($payclass) || !method_exists($payclass, 'pay')) {
			Helper::response(array('code' => 1001, 'msg' => '支付渠道异常'));
		}

		try {
			$payconfig = $payments[$paymethod];
			if ($this->config['paysubjectswitch'] == '0') {
				$productname = $order['productname'];
			} elseif ($this->config['paysubjectswitch'] == '1') {
				$productname = $order['orderid'];
			} else {
				$productname = (string)$this->config['paysubjectswitch'];
			}
			$PAY = new $payclass();
			$params = array(
				'pid' => $order['pid'],
				'orderid' => $order['orderid'],
				'money' => $order['money'],
				'productname' => $productname,
				'webname' => $this->config['webname'],
				'weburl' => $this->config['weburl'],
				'qrserver' => isset($this->config['qrserver']) ? $this->config['qrserver'] : '',
			);
			$data = $PAY->pay($payconfig, $params);
			Helper::response($data);
		} catch (\Throwable $e) {
			Helper::response(array('code' => 1005, 'msg' => '支付请求处理失败'));
		}
	}

	public function showqrAction()
	{
		\Yaf\Dispatcher::getInstance()->disableView();
		$url = $this->get('url', false);
		if (!is_string($url) || $url === '' || strlen($url) > 500) {
			echo '参数丢失';
			exit();
		}
		if ($this->isRateLimited('showqr', 60, 60)) {
			http_response_code(429);
			exit();
		}
		$this->hitRateLimit('showqr', 60);

		$webHost = '';
		if (!empty($this->config['weburl'])) {
			$w = parse_url((string)$this->config['weburl']);
			$webHost = isset($w['host']) ? strtolower($w['host']) : '';
		}
		// 仅允许生成指向本站域名或站内相对路径的二维码
		$isRelative = (strpos($url, '/') === 0 && strpos($url, '//') !== 0 && strpos($url, '\\') === false);
		$u = parse_url($url);
		$urlHost = ($u && isset($u['host'])) ? strtolower($u['host']) : '';
		$urlScheme = ($u && isset($u['scheme'])) ? strtolower($u['scheme']) : '';
		$hostOk = ($webHost !== '' && $urlHost !== '' && $urlHost === $webHost && in_array($urlScheme, array('http', 'https'), true));
		if (!$isRelative && !$hostOk) {
			$this->outputQrErrorImage();
		}
		if (isset($_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_REFERER'] !== '') {
			$r = parse_url($_SERVER['HTTP_REFERER']);
			$refHost = ($r && isset($r['host'])) ? strtolower($r['host']) : '';
			if ($webHost !== '' && $refHost !== $webHost) {
				$this->outputQrErrorImage();
			}
		}
		try {
			\PHPQRCode\QRcode::png($url);
		} catch (\Throwable $e) {
			echo '二维码生成失败';
		}
		exit();
	}

	private function outputQrErrorImage()
	{
		$img = APP_PATH . '/public/res/images/pay/weburl-error.png';
		if (is_file($img)) {
			header('Content-Type: image/png');
			echo file_get_contents($img);
		}
		exit();
	}

	public function payjumpAction()
	{
		\Yaf\Dispatcher::getInstance()->disableView();
		$paymethod = $this->get('paymethod', false);
		$orderid = $this->get('orderid', false);
		if ($paymethod !== 'paypal' || !is_string($orderid) || $orderid === '') {
			http_response_code(400);
			exit('Invalid payment jump request');
		}
		$orderid = preg_replace('/[^A-Za-z0-9_-]/', '', $orderid);
		$payconfig = $this->m_payment->getNotifyConfig('paypal');
		if (empty($payconfig)) {
			http_response_code(400);
			exit('Payment method unavailable');
		}
		$starttime = strtotime('-1 day');
		$order = $this->m_order->Where(array('orderid' => $orderid, 'isdelete' => 0))
			->Where('addtime >= ?', array($starttime))->SelectOne();
		if (!is_array($order) || empty($order)) {
			header('location:/');
			exit();
		}
		if ($this->isRateLimited('pay_jump', 20, 300, $orderid)) {
			http_response_code(429);
			exit('Too many requests');
		}
		$this->hitRateLimit('pay_jump', 300, $orderid);

		try {
			$PAY = new \Pay\paypal\paypal();
			$params = array('order' => $order, 'orderid' => $order['orderid'], 'paymethod' => $paymethod);
			$PAY->jump($payconfig, $params);
		} catch (\Throwable $e) {
			header('location:/product/order/pay/?oid=' . urlencode(base64_encode($order['orderid'])));
			exit();
		}
	}
}
