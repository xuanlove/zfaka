<?php
/**
 * File: M_User_group.php
 */

class M_User_group extends Model
{
	public function __construct()
	{
		$this->table = TB_PREFIX.'user_group';
		parent::__construct();
	}

	public function getConfig($new = 0) {
		$data = array();
		$file_path = TEMP_PATH . 'user_group.json';
		if (file_exists($file_path) && !$new) {
			$data = json_decode((string)@file_get_contents($file_path), true);
		}

		if (is_array($data) && !empty($data['config']) && is_array($data['config']) && isset($data['expire_time']) && $data['expire_time'] > time()) {
			return $data['config'];
		}

		$config = $this->_getData();
		if (is_array($config) && !empty($config)) {
			$this->writeJsonCache($file_path, array('config' => $config, 'expire_time' => time() + 600));
			return $config;
		}
		if (is_array($data) && !empty($data['config']) && is_array($data['config'])) {
			return $data['config'];
		}
		return array();
	}

	private function _getData() {
		$result = $this->Select();
		$config = array();
		if (is_array($result)) {
			foreach ($result as $i) {
				$config[$i['id']] = $i['name'];
			}
		}
		return $config;
	}
}
