<?php
/**
 * File: BasicProduct.php
 * Product (front store) base controller.
 */
class ProductBasicController extends BasicController
{
	protected $uinfo = array();
	protected $userid = 0;
	protected $login = FALSE;
	protected $tplBase = '';
	protected $tpl = '';
	protected $csrfSessionKey = 'csrf_token_product';

	public static function allowedThemes() {
		return array('choice', 'hibiscus', 'hyacinth', 'shadan');
	}

	public function init() {
		parent::init();
		if (file_exists(INSTALL_LOCK)) {
			$sysvars = $data = array();
			$sysvars['isHttps'] = $this->isHttps = isHttps();
			$sysvars['isAjax'] = $this->isAjax = isAjax();
			$sysvars['isGet'] = $this->isGet = isGet();
			$sysvars['isPost'] = $this->isPost = isPost();
			$sysvars['currentUrl'] = stripHTML(str_replace('//', '/', isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'));
			$sysvars['currentUrlSign'] = md5(URL_KEY . $sysvars['currentUrl']);
			$data['sysvars'] = $sysvars;

			$uinfo = $this->getSession('uinfo');
			if (is_array($uinfo) && !empty($uinfo) && !empty($uinfo['id']) && isset($uinfo['expiretime']) && $uinfo['expiretime'] > time()) {
				$groupName = $this->load('user_group')->getConfig();
				$uinfo['groupName'] = isset($groupName[$uinfo['groupid']]) ? $groupName[$uinfo['groupid']] : '';
				$uinfo['expiretime'] = time() + 15 * 60;
				$this->setSession('uinfo', $uinfo);
				$data['login'] = $this->login = true;
				$data['uinfo'] = $this->uinfo = $uinfo;
				$this->userid = (int)$uinfo['id'];
			} else {
				$data['login'] = $this->login = false;
				$this->unsetSession('uinfo');
			}

			$this->config = $this->load('config')->getConfig();
			if (!isset($this->config['web_name']) || (string)$this->config['web_name'] === '') {
				$this->config['web_name'] = WEB_NAME;
			}
			$data['config'] = $this->config;
			$theme = isset($this->config['tpl']) ? (string)$this->config['tpl'] : 'hyacinth';
			if (!in_array($theme, self::allowedThemes(), true) || !is_dir(APP_PATH . '/templates/' . $theme)) {
				$theme = 'hyacinth';
			}
			$this->getView()->setScriptPath(APP_PATH . '/templates/' . $theme);
			$data['tplBase'] = $this->tplBase = APP_PATH . '/templates/' . $theme;

			$data['csrf_token'] = $this->createCsrfToken();
			$this->getView()->assign($data);
		}
	}

	public function show_message($code = '', $msg = '', $url = '/') {
		$this->forward('Index', 'Showmsg', 'index', array('code' => $code, 'msg' => $msg, 'url' => $url));
		return FALSE;
	}

	/**
	 * 规范化查询密码：允许中英文/数字/常用安全符号，不做 SQL/HTML 关键词删除，长度限制 2-50 字符。
	 */
	public static function normalizeChapwd($chapwd) {
		if (!is_string($chapwd)) return '';
		$chapwd = trim($chapwd);
		if ($chapwd === '') return '';
		$chapwd = preg_replace('/[\x00-\x1F<>"\'`\\\\]/', '', $chapwd);
		return function_exists('mb_substr') ? mb_substr($chapwd, 0, 50, 'UTF-8') : substr($chapwd, 0, 50);
	}

	/**
	 * 记录当前会话下单的订单归属（用于支付页访问、支付轮询和卡密提取）。
	 */
	public function rememberOrderOwner($orderid) {
		$orderid = (string)$orderid;
		if ($orderid === '') return;
		$owned = $this->getSession('order_owned');
		if (!is_array($owned)) $owned = array();
		$owned[$orderid] = time();
		if (count($owned) > 20) {
			$owned = array_slice($owned, -20, null, true);
		}
		$this->setSession('order_owned', $owned);
		$this->setSession('order_id', $orderid);
		$this->grantOrderQueryAuth($orderid);
	}

	public function grantOrderQueryAuth($orderid) {
		$orderid = (string)$orderid;
		if ($orderid === '') return;
		$auth = $this->getSession('order_query_auth');
		if (!is_array($auth)) $auth = array();
		$auth[$orderid] = time();
		if (count($auth) > 30) {
			$auth = array_slice($auth, -30, null, true);
		}
		$this->setSession('order_query_auth', $auth);
	}

	public function isOrderOwner($order) {
		if (!is_array($order) || empty($order['orderid'])) return false;
		$oid = (string)$order['orderid'];
		if ($this->login && $this->userid && !empty($order['userid']) && (int)$order['userid'] === (int)$this->userid) {
			return true;
		}
		$sessOrderId = $this->getSession('order_id');
		if (is_string($sessOrderId) && $sessOrderId !== '' && hash_equals($sessOrderId, $oid)) {
			return true;
		}
		$owned = $this->getSession('order_owned');
		if (is_array($owned) && isset($owned[$oid])) {
			return true;
		}
		return false;
	}

	public function canExtractOrderKami($order) {
		if (!is_array($order) || empty($order['orderid'])) return false;
		if ($this->isOrderOwner($order)) return true;
		$auth = $this->getSession('order_query_auth');
		return is_array($auth) && isset($auth[$order['orderid']]);
	}

	public function encryptOrderCookie($orderid) {
		$enc = new Encryption();
		return $enc->encrypt((string)$orderid);
	}

	public function decryptOrderCookie($cipher) {
		if (!is_string($cipher) || $cipher === '') return '';
		$enc = new Encryption();
		return (string)$enc->decrypt($cipher);
	}

	/**
	 * 记录已通过密码验证的商品/分类访问权限（绑定当前密码哈希，后台改密码后授权自动失效）。
	 */
	public function grantPasswordAccess($type, $id, $password) {
		$type = $type === 'group' ? 'group' : 'product';
		$id = (int)$id;
		$map = $this->getSession('pwd_access');
		if (!is_array($map)) $map = array();
		if (!isset($map[$type]) || !is_array($map[$type])) $map[$type] = array();
		$map[$type][$id] = hash('sha256', (string)$password);
		if (count($map[$type]) > 50) {
			$map[$type] = array_slice($map[$type], -50, null, true);
		}
		$this->setSession('pwd_access', $map);
	}

	public function hasPasswordAccess($type, $id, $password) {
		$type = $type === 'group' ? 'group' : 'product';
		$map = $this->getSession('pwd_access');
		if (!is_array($map) || empty($map[$type]) || !is_array($map[$type])) return false;
		$id = (int)$id;
		if (!isset($map[$type][$id])) return false;
		return hash_equals($map[$type][$id], hash('sha256', (string)$password));
	}

	public function isPasswordRateLimited($type, $id) {
		$type = $type === 'group' ? 'group' : 'product';
		return $this->isRateLimited('pwd_try', 15, 600, $type . (int)$id);
	}

	public function verifyPasswordWithLimit($type, $id, $input, $expected) {
		$type = $type === 'group' ? 'group' : 'product';
		if ($this->isPasswordRateLimited($type, $id)) return false;
		if (!is_string($input) || !is_string($expected) || $input === '' || $expected === '') {
			$this->hitRateLimit('pwd_try', 600, $type . (int)$id);
			return false;
		}
		if (hash_equals($expected, $input)) {
			$this->grantPasswordAccess($type, (int)$id, $expected);
			return true;
		}
		$this->hitRateLimit('pwd_try', 600, $type . (int)$id);
		return false;
	}

	public static function renderDescriptionHtml($raw) {
		$decoded = htmlspecialchars_decode(htmlspecialchars_decode((string)$raw, ENT_QUOTES), ENT_QUOTES);
		return cleanHtml($decoded);
	}
}
