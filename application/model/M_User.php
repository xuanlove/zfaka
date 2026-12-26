<?php
/**
 * File: M_User.php
 * User model (bcrypt password hashing with legacy MD5 auto-migration).
 */

class M_User extends Model
{

	public function __construct()
	{
		$this->table = TB_PREFIX.'user';
		parent::__construct();
	}

	public function checkLogin($email, $password)
	{
		if (!is_string($email) || !is_string($password) || $email === '' || $password === '' || strpos($password, "\0") !== false) {
			return FALSE;
		}
		$email = strtolower($email);
		if (!isEmail($email)) {
			return FALSE;
		}
		$field = array('id', 'email', 'password', 'nickname', 'groupid');
		$result = $this->Field($field)->Where(array('email' => $email))->SelectOne();
		if (!is_array($result) || empty($result)) {
			return FALSE;
		}
		$verify = verifyPasswordHash($password, $result['password'], '');
		if (!$verify) {
			return FALSE;
		}
		if ($verify === 'rehash') {
			$newHash = password_hash($password, PASSWORD_DEFAULT);
			$u = $this->Where(array('id' => (int)$result['id']))->Update(array('password' => $newHash));
			if ($u !== FALSE) {
				$result['password'] = $newHash;
			}
		}
		$this->_session($result);
		unset($result['password']);
		return $result;
	}

	public function newRegister($params)
	{
		$email = isset($params['email']) && is_string($params['email']) ? strtolower(trim($params['email'])) : '';
		$password = isset($params['password']) && is_string($params['password']) ? $params['password'] : '';
		if (!isEmail($email) || strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false) {
			return FALSE;
		}
		$hash = password_hash($password, PASSWORD_DEFAULT);
		$m = array(
			'email' => $email,
			'nickname' => isset($params['nickname']) ? (function_exists('mb_substr') ? mb_substr((string)$params['nickname'], 0, 30, 'UTF-8') : substr((string)$params['nickname'], 0, 60)) : '',
			'createtime' => time(),
			'password' => $hash,
			'qq' => isset($params['qq']) ? (string)$params['qq'] : '',
			'tag' => isset($params['tag']) ? (string)$params['tag'] : '',
			'groupid' => 1,
			'money' => 0,
			'integral' => 0,
		);

		$uid = $this->Insert($m);
		if ($uid !== FALSE && (int)$uid > 0) {
			$m['id'] = (int)$uid;
			$this->_session($m);
			return TRUE;
		}
		return FALSE;
	}

	public function checkEmail($email)
	{
		if (!is_string($email) || $email === '') {
			return array();
		}
		$result = $this->Field(array('id'))->Where(array('email' => strtolower($email)))->SelectOne();
		if (is_array($result) && !empty($result)) {
			return array('id' => (int)$result['id']);
		}
		return array();
	}

	public function changePWD($userid, $password)
	{
		$userid = (int)$userid;
		if ($userid <= 0 || !is_string($password) || strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false) {
			return FALSE;
		}
		$new = password_hash($password, PASSWORD_DEFAULT);
		$u = $this->Where(array('id' => $userid))->Update(array('password' => $new));
		return $u !== FALSE && $u > 0;
	}

	private function _session($params)
	{
		if (!is_array($params) || empty($params) || empty($params['id'])) {
			return;
		}
		$pwdHash = isset($params['password']) ? (string)$params['password'] : '';
		unset($params['password']);
		if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
			session_regenerate_id(true);
		}
		$params['auth_ver'] = substr(md5($pwdHash), 0, 16);
		$params['expiretime'] = time() + 15 * 60;
		\Yaf\Session::getInstance()->__set('uinfo', $params);
	}
}
