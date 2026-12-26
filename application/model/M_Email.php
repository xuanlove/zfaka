<?php
/**
 * File: M_Email.php
 */

class M_Email extends Model
{

	public function __construct()
	{
		$this->table = TB_PREFIX.'email';
		parent::__construct();
	}

	public function getConfig($new = 0)
	{
		$file_path = TEMP_PATH . 'email.json';
		$cachedList = array();
		$cacheValid = false;

		if (file_exists($file_path) && !$new) {
			$data = json_decode((string)@file_get_contents($file_path), true);
			if (is_array($data) && !empty($data['email']) && is_array($data['email'])) {
				$cachedList = $data['email'];
				if (isset($data['expire_time']) && $data['expire_time'] > time()) {
					$cacheValid = true;
				}
			}
		}

		if ($cacheValid) {
			return $cachedList[array_rand($cachedList)];
		}

		$email = $this->_getData();
		if (is_array($email) && !empty($email)) {
			$this->writeJsonCache($file_path, array('email' => $email, 'expire_time' => time() + 600));
			return $email[array_rand($email)];
		}
		if (!empty($cachedList)) {
			return $cachedList[array_rand($cachedList)];
		}
		return array();
	}

	private function _getData()
	{
		return $this->Where(array('isdelete' => 0, 'isactive' => 1))->Select();
	}
}
