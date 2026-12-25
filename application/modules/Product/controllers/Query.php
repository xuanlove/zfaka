<?php
/*
 * 功能：订单查询控制器（加强归属与频率校验）
 */
class QueryController extends ProductBasicController
{
	private $m_order;
	private $method_array = array();
	private $safeFields = array('id', 'orderid', 'productname', 'number', 'money', 'addtime', 'status');

    public function init()
    {
        parent::init();
		$this->m_order = $this->load('order');
		$this->method_array = array('orderid', 'cookie', 'contact', 'auto');
    }

    public function indexAction()
    {
		$data = array('order' => array(), 'cnstatus' => array());
		$zlkbmethod = $this->get('zlkbmethod');
		if (!in_array($zlkbmethod, $this->method_array, true)) {
			$zlkbmethod = 'orderid';
		}

		if ($zlkbmethod === 'auto') {
			$orderid = $this->get('orderid');
			if (is_string($orderid) && $orderid !== '') {
				$orderid = preg_replace('/[^A-Za-z0-9_-]/', '', $orderid);
				$order_email = '';
				if ($this->login && $this->userid && !empty($this->uinfo['email'])) {
					$order_email = $this->uinfo['email'];
				} else {
					$sessEmail = $this->getSession('order_email');
					$order_email = is_string($sessEmail) ? $sessEmail : '';
				}

				if ($orderid !== '') {
					$order = $this->m_order->Where(array('orderid' => $orderid, 'isdelete' => 0))->SelectOne();
					$emailMatched = isEmail($order_email) && is_array($order) && !empty($order) && $order['email'] === $order_email;
					$ownerMatched = is_array($order) && !empty($order) && $this->isOrderOwner($order);
					if (($emailMatched || $ownerMatched) && is_array($order) && !empty($order)) {
						$this->grantOrderQueryAuth($order['orderid']);
						$data['order'] = $order;
						$data['cnstatus'] = array(
							0 => '<span class="layui-badge layui-bg-gray">待付款</span>',
							1 => '<span class="layui-badge layui-bg-blue">待处理</span>',
							2 => '<span class="layui-badge layui-bg-green">已完成</span>',
							3 => '<span class="layui-badge layui-bg-black">处理失败</span>',
						);
					}
				}
			}
		}

		if ($zlkbmethod === 'contact' && isset($this->config['querycontactswitch']) && (int)$this->config['querycontactswitch'] < 0) {
			$this->show_message('error', '当前查询方式已关闭', '/');
			return FALSE;
		}

		$data['title'] = '订单查询';
		$this->display($zlkbmethod, $data);
		return FALSE;
    }

	public function ajaxAction()
	{
		$zlkbmethod = $this->getPost('zlkbmethod', false);
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($zlkbmethod) || !in_array($zlkbmethod, array('orderid', 'cookie', 'contact'), true) || !is_string($csrf_token) || $csrf_token === '') {
			Helper::response(array('code' => 1000, 'msg' => '参数错误'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($this->isRateLimited('query_ajax', 40, 60)) {
			Helper::response(array('code' => 1005, 'msg' => '查询过于频繁，请稍后再试'));
		}

		$starttime = strtotime('-1 month');
		$yzmOn = isset($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0;

		if ($zlkbmethod === 'contact') {
			if (isset($this->config['querycontactswitch']) && (int)$this->config['querycontactswitch'] < 0) {
				Helper::response(array('code' => 1000, 'msg' => '当前查询方式已关闭'));
			}
			$chapwdRaw = $this->getPost('chapwd', false);
			$chapwd = self::normalizeChapwd($chapwdRaw);
			if ($chapwd === '') {
				Helper::response(array('code' => 1000, 'msg' => '请输入查询密码'));
			}
			if ($yzmOn) {
				if (!$this->checkCaptcha('productquery')) {
					Helper::response(array('code' => 1004, 'msg' => '图形验证码错误'));
				}
			}

			$email = '';
			if (isset($this->config['orderinputtype']) && (string)$this->config['orderinputtype'] === '2') {
				$qq = $this->getPost('qq', false);
				if (is_scalar($qq) && preg_match('/^\d{4,12}$/', (string)$qq)) {
					$email = ((string)$qq) . '@qq.com';
				}
			} else {
				$e = $this->getPost('email', false);
				if (is_string($e)) {
					$e = strtolower(trim($e));
					if (isEmail($e)) $email = $e;
				}
			}
			if ($email === '') {
				Helper::response(array('code' => 1006, 'msg' => '联系方式格式不正确'));
			}

			$this->hitRateLimit('query_ajax', 60);
			// 同时兼容规范化密码与历史去符号密码（仅非空候选）
			$candidates = array($chapwd);
			$legacy = (string)(new \Safe\MyString($chapwd))->trimall()->qufuhao2()->getValue();
			if ($legacy !== '' && $legacy !== $chapwd) {
				$candidates[] = $legacy;
			}
			$order = $this->m_order->Field($this->safeFields)
				->Where(array('email' => $email, 'chapwd' => $candidates, 'isdelete' => 0))
				->Where('addtime >= ?', array($starttime))->Order(array('id' => 'desc'))->Select();
			if (!is_array($order) || empty($order)) {
				Helper::response(array('code' => 1005, 'msg' => '订单不存在(最近1个月)'));
			}
			foreach ($order as $row) {
				$this->grantOrderQueryAuth($row['orderid']);
			}
			Helper::response(array('code' => 1, 'msg' => '查询成功', 'data' => $order, 'count' => count($order)));
		}

		if ($zlkbmethod === 'orderid') {
			$orderid = $this->getPost('orderid', false);
			if (!is_string($orderid) || $orderid === '') {
				Helper::response(array('code' => 1000, 'msg' => '请输入订单号'));
			}
			if ($yzmOn) {
				if (!$this->checkCaptcha('productquery')) {
					Helper::response(array('code' => 1004, 'msg' => '图形验证码错误'));
				}
			}
			$this->hitRateLimit('query_ajax', 60);
			$orderid = preg_replace('/[^A-Za-z0-9_-]/', '', $orderid);
			$ip = getClientIP();
			$order = $this->m_order->Field($this->safeFields)
				->Where(array('orderid' => $orderid, 'isdelete' => 0, 'ip' => $ip))
				->Where('addtime >= ?', array($starttime))->Order(array('id' => 'desc'))->Select();
			if (!is_array($order) || empty($order)) {
				Helper::response(array('code' => 1005, 'msg' => '订单不存在/当前IP与下单IP不符(最近1个月)'));
			}
			foreach ($order as $row) {
				$this->grantOrderQueryAuth($row['orderid']);
			}
			Helper::response(array('code' => 1, 'msg' => '查询成功', 'data' => $order, 'count' => count($order)));
		}

		// cookie 方式：Cookie 密文由本会话私钥经 AES+HMAC 签发，外部无法伪造他人订单密文
		$orderid = $this->getCookie('oid', false);
		if (!is_string($orderid) || $orderid === '') {
			Helper::response(array('code' => 1000, 'msg' => '没有订单记录'));
		}
		$cookie_oid = $this->decryptOrderCookie($orderid);
		$cookie_oid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$cookie_oid);
		if ($cookie_oid === '') {
			Helper::response(array('code' => 1005, 'msg' => '订单凭证无效'));
		}
		$this->hitRateLimit('query_ajax', 60);
		$order = $this->m_order->Field($this->safeFields)
			->Where(array('orderid' => $cookie_oid, 'isdelete' => 0))
			->Where('addtime >= ?', array($starttime))->Order(array('id' => 'desc'))->Select();
		if (!is_array($order) || empty($order)) {
			Helper::response(array('code' => 1005, 'msg' => '订单不存在(最近1个月)'));
		}
		foreach ($order as $row) {
			$this->grantOrderQueryAuth($row['orderid']);
		}
		Helper::response(array('code' => 1, 'msg' => '查询成功', 'data' => $order, 'count' => count($order)));
	}

	public function kamiAction()
	{
		$orderid = $this->getPost('orderid', false);
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($orderid) || $orderid === '' || !is_string($csrf_token) || $csrf_token === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($this->isRateLimited('query_kami', 30, 60)) {
			Helper::response(array('code' => 1005, 'msg' => '操作过于频繁，请稍后再试'));
		}
		$this->hitRateLimit('query_kami', 60);

		$orderid = preg_replace('/[^A-Za-z0-9_-]/', '', $orderid);
		$starttime = strtotime('-1 month');
		$order = $this->m_order->Where(array('orderid' => $orderid, 'status' => 2, 'isdelete' => 0))
			->Where('addtime >= ?', array($starttime))->SelectOne();
		if (!is_array($order) || empty($order)) {
			Helper::response(array('code' => 1005, 'msg' => '订单不存在(最近1个月)'));
		}
		// 强制归属校验：本会话已下单/已登录归属/已通过验证码或密码验证授权的订单
		if (!$this->canExtractOrderKami($order)) {
			Helper::response(array('code' => 1003, 'msg' => '请先通过订单号(同IP)或联系方式+查询密码验证身份后再提取卡密'));
		}
		$cards = array();
		$card_mi_str = (string)$order['kami'];
		if (strlen($card_mi_str) > 0) {
			$cards = array_values(array_filter(explode(',', $card_mi_str), function ($v) { return $v !== ''; }));
		}
		Helper::response(array('code' => 1, 'msg' => '查询成功', 'data' => $cards));
	}

	/**
	 * 支付页轮询接口：仅限本会话下单归属的订单，验证通过后可安全授权提取卡密。
	 */
	public function payAction()
	{
		$oid = $this->getPost('oid', false);
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($oid) || $oid === '' || !is_string($csrf_token) || $csrf_token === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$decoded = base64_decode($oid, true);
		if (!is_string($decoded) || $decoded === '') {
			Helper::response(array('code' => 1000, 'msg' => '订单参数错误'));
		}
		$decoded = preg_replace('/[^A-Za-z0-9_-]/', '', $decoded);
		$starttime = strtotime('-1 day');
		$order = $this->m_order->Where(array('orderid' => $decoded, 'isdelete' => 0))
			->Where('addtime >= ?', array($starttime))->SelectOne();
		if (!is_array($order) || empty($order)) {
			Helper::response(array('code' => 1002, 'msg' => '订单不存在(最近1天)'));
		}
		if (!$this->isOrderOwner($order)) {
			Helper::response(array('code' => 1003, 'msg' => '无权查询该订单'));
		}
		if ((int)$order['status'] < 1) {
			Helper::response(array('code' => 1003, 'msg' => '未支付'));
		}

		$this->grantOrderQueryAuth($order['orderid']);
		$this->setSession('order_email', $order['email']);
		$this->clearCookie('oid');
		$this->setCookie('oid', $this->encryptOrderCookie($order['orderid']), 3600);
		Helper::response(array('code' => 1, 'msg' => 'success', 'data' => array('orderid' => $order['orderid'])));
	}
}
