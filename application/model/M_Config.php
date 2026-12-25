<?php
/**
 * File: M_Config.php
 */

class M_Config extends Model
{

	public function __construct()
	{
		$this->table = TB_PREFIX.'config';
		parent::__construct();
	}

	public function getConfig($new = 0)
	{
		$file_path = TEMP_PATH . 'config.json';
		$cachedConfig = array();
		$cacheValid = false;

		if (file_exists($file_path) && !$new) {
			$data = json_decode((string)@file_get_contents($file_path), true);
			if (is_array($data) && isset($data['config']) && is_array($data['config']) && !empty($data['config'])) {
				$cachedConfig = $data['config'];
				if (isset($data['expire_time']) && $data['expire_time'] > time()) {
					$cacheValid = true;
				}
			}
		}

		if ($cacheValid) {
			return $cachedConfig;
		}

		$config = $this->_getData();
		if (is_array($config) && !empty($config)) {
			$this->writeJsonCache($file_path, array('config' => $config, 'expire_time' => time() + 600));
			return $config;
		}

		// 数据库异常或读到空集时绝不缓存空配置造成安全开关 fail-open，优先回退旧缓存
		if (!empty($cachedConfig)) {
			return $cachedConfig;
		}
		return array();
	}

	private function _getData()
	{
		$result = $this->Select();
		$config = array();
		if (is_array($result) && !empty($result)) {
			foreach ($result as $i) {
				// 兼容历史入库时做过一次 htmlspecialchars 的数据；模板输出端统一用 h() 转义
				$config[$i['name']] = htmlspecialchars_decode((string)$i['value'], ENT_QUOTES);
			}
		}
		return $config;
	}

	public function setConfig($params)
	{
		if (!is_array($params) || empty($params)) {
			return false;
		}
		$ok = true;
		foreach ($params as $key => $value) {
			if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_]+$/', $key)) continue;
			$u = $this->Where(array('name' => $key))->UpdateOne(array('value' => (string)$value, 'updatetime' => time()));
			if ($u === false) $ok = false;
		}
		$this->getConfig(1);
		return $ok;
	}
}
