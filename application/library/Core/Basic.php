<?php
/**
 * File: Basic.php
 * Basic Controller with unified session-bound CSRF and strict captcha verification.
 */
class BasicController extends Yaf\Controller_Abstract
{
	protected $config = array();
	protected $isHttps = FALSE;
	protected $isAjax = FALSE;
	protected $isGet = FALSE;
	protected $isPost = FALSE;
	protected $csrfSessionKey = 'csrf_token';

	public function init() {
		$data = array('csrf_token' => $this->createCsrfToken());
		$view = $this->getView();
		if (is_object($view)) {
			$view->assign($data);
		}
	}

	public function get($key, $filter = TRUE) {
		$val = $this->getRequest()->get($key);
		return $filter ? filterStr($val) : $val;
	}

	public function getPost($key, $filter = TRUE) {
		$val = $this->getRequest()->getPost($key);
		return $filter ? filterStr($val) : $val;
	}

	public function getParam($key, $filter = TRUE) {
		$val = $this->getRequest()->getParam($key);
		return $filter ? filterStr($val) : $val;
	}

	public function getQuery($key, $filter = TRUE) {
		$val = $this->getRequest()->getQuery($key);
		return $filter ? filterStr($val) : $val;
	}

	public function getSession($key) {
		return Yaf\Session::getInstance()->__get($key);
	}

	public function setSession($key, $val) {
		return Yaf\Session::getInstance()->__set($key, $val);
	}

	public function unsetSession($key) {
		return Yaf\Session::getInstance()->__unset($key);
	}

	public function clearCookie($key) {
		$this->setCookie($key, '', -3600);
	}

	public function setCookie($key, $value, $expire = 3600, $path = '/', $domain = '') {
		$value = is_string($value) ? $value : '';
		$secure = function_exists('isHttps') ? isHttps() : false;
		if (PHP_VERSION_ID >= 70300) {
			return setcookie($key, $value, array(
				'expires' => time() + (int)$expire,
				'path' => $path,
				'domain' => $domain,
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			));
		}
		return setcookie($key, $value, time() + (int)$expire, $path . ($secure ? '; secure' : '') . '; httponly; samesite=Lax', $domain);
	}

	public function getCookie($key, $filter = TRUE) {
		$raw = isset($_COOKIE[$key]) ? $_COOKIE[$key] : '';
		if (!is_string($raw)) return '';
		$raw = trim($raw);
		return $filter ? filterStr($raw) : $raw;
	}

	public function load($model) {
		return Helper::load($model);
	}

	public function show_message($code = '', $msg = '', $url = '/') {
		return FALSE;
	}

	/**
	 * Regenerate PHP session id safely to prevent session fixation.
	 */
	protected function regenerateSessionId() {
		if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
			session_regenerate_id(true);
		}
	}

	/**
	 * Session-bound random CSRF token. Does not expire during session lifetime,
	 * works concurrently across tabs and AJAX requests.
	 */
	protected function createCsrfToken() {
		$token = $this->getSession($this->csrfSessionKey);
		if (!is_string($token) || strlen($token) !== 64 || !ctype_xdigit($token)) {
			$token = bin2hex(random_bytes(32));
			$this->setSession($this->csrfSessionKey, $token);
		}
		return $token;
	}

	public function VerifyCsrfToken($csrf_token = '') {
		if (!is_string($csrf_token) || $csrf_token === '') {
			$csrf_token = $this->getPost('csrf_token', false);
		}
		$sessionToken = $this->getSession($this->csrfSessionKey);
		if (!is_string($sessionToken) || $sessionToken === '' || !is_string($csrf_token) || $csrf_token === '') {
			return false;
		}
		return hash_equals($sessionToken, $csrf_token);
	}

	/**
	 * Verify one-time image captcha for a known scope.
	 * Valid scopes: login, adminlogin, register, forgetpwd, productquery.
	 */
	public function checkCaptcha($scope, $vercode = NULL) {
		$allowed = array('login', 'adminlogin', 'register', 'forgetpwd', 'productquery');
		if (!in_array($scope, $allowed, true)) {
			return false;
		}
		if ($vercode === NULL) {
			$vercode = $this->getPost('vercode', false);
		}
		$sessionKey = $scope . 'Captcha';
		$expected = $this->getSession($sessionKey);
		if ($expected !== NULL) {
			// 一次性消耗：无论对错都立即失效，杜绝同一验证码反复猜测
			$this->unsetSession($sessionKey);
		}
		if (!is_string($expected) || $expected === '' || !is_string($vercode) || trim($vercode) === '') {
			return false;
		}
		return hash_equals(strtolower($expected), strtolower(trim($vercode)));
	}

	/**
	 * Rate limit helpers (per client IP + optional account identifier).
	 */
	protected function isRateLimited($action, $maxAttempts, $windowSeconds = 600, $identity = '') {
		$key = $identity !== '' ? (strtolower((string)$identity) . '|' . getClientIP()) : getClientIP();
		return rateLimitGetCount($action, $maxAttempts, $windowSeconds, $key) >= (int)$maxAttempts;
	}

	protected function hitRateLimit($action, $windowSeconds = 600, $identity = '') {
		$key = $identity !== '' ? (strtolower((string)$identity) . '|' . getClientIP()) : getClientIP();
		return rateLimitHit($action, $windowSeconds, $key);
	}

	protected function resetRateLimit($action, $identity = '') {
		$key = $identity !== '' ? (strtolower((string)$identity) . '|' . getClientIP()) : getClientIP();
		rateLimitReset($action, $key);
	}
}
