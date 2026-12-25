<?php
/**
 * File: M_Payment.php
 */

class M_Payment extends Model
{

	public function __construct()
	{
		$this->table = TB_PREFIX.'payment';
		parent::__construct();
	}

	/**
	 * 前台可用支付渠道（active=1），按 alias 索引
	 */
	public function getConfig($new = 0)
	{
		$all = $this->getAllByAlias($new);
		$config = array();
		foreach ($all as $alias => $row) {
			if (!empty($row['active'])) {
				$config[$alias] = $row;
			}
		}
		return $config;
	}

	/**
	 * 回调专用：按 alias 获取支付配置（含已停用的渠道，避免渠道临时关闭导致在途支付回调被拒）
	 */
	public function getNotifyConfig($alias)
	{
		if (!is_string($alias) || !preg_match('/^[a-zA-Z0-9_]+$/', $alias)) {
			return array();
		}
		$all = $this->getAllByAlias(0);
		return isset($all[$alias]) ? $all[$alias] : array();
	}

	public function getAllByAlias($new = 0)
	{
		$file_path = TEMP_PATH . 'payment_all.json';
		$cached = array();
		$cacheValid = false;

		if (file_exists($file_path) && !$new) {
			$data = json_decode((string)@file_get_contents($file_path), true);
			if (is_array($data) && isset($data['config']) && is_array($data['config']) && !empty($data['config'])) {
				$cached = $data['config'];
				if (isset($data['expire_time']) && $data['expire_time'] > time()) {
					$cacheValid = true;
				}
			}
		}
		if ($cacheValid) {
			return $cached;
		}

		$config = $this->_getAllData();
		if (is_array($config) && !empty($config)) {
			$this->writeJsonCache($file_path, array('config' => $config, 'expire_time' => time() + 600));
			// 清理旧版明文支付配置缓存文件，避免遗留
			if (file_exists(TEMP_PATH . 'payment.json')) {
				@unlink(TEMP_PATH . 'payment.json');
			}
			return $config;
		}
		if (!empty($cached)) {
			return $cached;
		}
		// 兜底清理旧的 payment.json 缓存命名习惯差异
		return array();
	}

	private function _getAllData()
	{
		$result = $this->Select();
		$map = array();
		if (is_array($result)) {
			foreach ($result as $i) {
				$map[$i['alias']] = $i;
			}
		}
		return $map;
	}
}
