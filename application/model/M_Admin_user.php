<?php
/**
 * File: M_Admin_user.php
 */

class M_Admin_user extends Model
{

	public function __construct()
	{
		$this->table = TB_PREFIX . 'admin_user';
		parent::__construct();
	}

	public function checkLogin($email, $password)
	{
		if (!is_string($email) || !is_string($password) || $email === '' || $password === '' || strpos($password, "\0") !== false) {
			return FALSE;
		}
		$where = array('email' => strtolower($email));
		$result = $this->Field(array('id', 'email', 'secret', 'password'))->Where($where)->SelectOne();
		if (!is_array($result) || empty($result)) {
			return FALSE;
		}
		$verify = verifyPasswordHash($password, $result['password'], $result['secret']);
		if (!$verify) {
			return FALSE;
		}
		if ($verify === 'rehash') {
			$newHash = password_hash($password, PASSWORD_DEFAULT);
			$this->Where(array('id' => (int)$result['id']))->Update(array('password' => $newHash, 'secret' => '', 'updatetime' => time()));
		}
		return array('id' => (int)$result['id'], 'email' => $result['email']);
	}

	public function changePWD($adminid, $password)
	{
		$adminid = (int)$adminid;
		if ($adminid <= 0 || !is_string($password) || strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false) {
			return FALSE;
		}
		$m = array(
			'password' => password_hash($password, PASSWORD_DEFAULT),
			'secret' => '',
			'updatetime' => time(),
		);
		$u = $this->Where(array('id' => $adminid))->UpdateOne($m);
		return $u !== FALSE && $u > 0;
	}
}
