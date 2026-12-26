<?php

/*
 * 功能：安装升级模块
 * Author:资料空白
 * Date:20180702
 */

class UpgradeController extends AdminBasicController
{
	private $all_version;

	public function init()
	{
		parent::init();
		$this->all_version = array('1.0.0','1.0.2','1.0.3','1.0.4','1.0.5','1.0.6','1.0.7','1.0.8','1.0.9','1.1.0','1.1.1','1.1.2','1.1.3','1.1.4','1.1.5','1.1.6','1.1.7','1.1.8','1.1.9','1.2.0','1.2.1','1.2.2','1.2.3','1.2.4','1.2.5','1.2.6','1.2.7','1.2.8','1.2.9','1.3.0','1.3.1','1.3.3','1.3.4','1.3.5','1.3.6','1.3.7','1.3.8','1.3.9','1.4.0','1.4.1','1.4.2','1.4.3','1.4.4','1.4.5','1.4.6');
	}

	public function indexAction()
	{
		if (empty($this->AdminUser) || empty($this->AdminUser['id'])) {
			$this->redirect('/product/');
			return FALSE;
		}
		if (!file_exists(INSTALL_LOCK)) {
			$this->redirect('/install/');
			return FALSE;
		}

		$rawVersion = @file_get_contents(INSTALL_LOCK);
		$rawVersion = is_string($rawVersion) ? str_replace(array("\r", "\n", "\t"), '', $rawVersion) : '';
		$version = trim($rawVersion);

		$data = array();
		$data['version'] = $version !== '' ? $version : '1.0.0';
		$data['admindir'] = defined('ADMIN_DIR') ? ADMIN_DIR : '';
		$data['upgrade_sql'] = '';
		$data['pending_versions'] = '';
		$data['button'] = false;

		if ($version !== '' && !preg_match('/^\d+\.\d+(\.\d+)?$/', $version)) {
			$data['update_version'] = VERSION;
			$data['upgrade_desc'] = '抱歉，install.lock 中记录的当前版本号（' . $version . '）格式无效，无法确定升级起点。请人工核对数据库版本并修正 install.lock 内容后重试。';
			$this->getView()->assign($data);
			return;
		}

		$curVersion = $version !== '' ? $version : '1.0.0';
		if (version_compare($curVersion, VERSION, '>=')) {
			$data['update_version'] = VERSION;
			$data['upgrade_desc'] = '当前数据库版本（' . $curVersion . '）已不低于程序版本（' . VERSION . '），无需升级。';
			$this->getView()->assign($data);
			return;
		}

		$pending = $this->_getPendingVersions($curVersion);
		if (empty($pending)) {
			$data['update_version'] = VERSION;
			$data['upgrade_desc'] = '未找到适用于当前版本（' . $curVersion . '）的迁移版本列表，请检查 install 目录下的升级文件是否完整。';
			$this->getView()->assign($data);
			return;
		}

		$descParts = array();
		$descParts[] = '将从当前版本 ' . $curVersion . ' 按版本升序依次执行以下 ' . count($pending) . ' 个版本的升级：' . implode(' → ', $pending) . "\n升级过程支持断点续跑，如中途失败请修复提示的问题后重新点击升级。";
		foreach ($pending as $v) {
			$txtFile = INSTALL_PATH . $v . '/upgrade.txt';
			$txt = '';
			if (file_exists($txtFile) && is_readable($txtFile)) {
				$txt = (string)@file_get_contents($txtFile);
				$txt = str_replace("\xEF\xBB\xBF", '', $txt);
				$txt = trim(str_replace("\r\n", "\n", $txt));
			}
			$descParts[] = '【' . $v . '】' . ($txt !== '' ? "\n" . $txt : "\n（无 upgrade.txt 说明或该版本仅推进版本号）");
		}

		$data['update_version'] = VERSION;
		$data['pending_versions'] = implode(' → ', $pending);
		$data['upgrade_desc'] = implode("\n\n", $descParts);
		$data['button'] = true;
		$this->getView()->assign($data);
	}

	public function ajaxAction()
	{
		if (empty($this->AdminUser) || empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
			return;
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '安全令牌校验失败，请刷新页面后重试'));
			return;
		}

		$method = $this->getPost('method', false);
		if ($method !== 'upgrade') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
			return;
		}
		if (!file_exists(INSTALL_LOCK)) {
			Helper::response(array('code' => 1004, 'msg' => '未找到 install.lock，无法执行升级'));
			return;
		}

		$lockFile = TEMP_PATH . 'db_upgrade.lock';
		$fp = @fopen($lockFile, 'c');
		if ($fp === false) {
			Helper::response(array('code' => 1004, 'msg' => '无法打开升级锁文件，请检查 temp 目录写权限'));
			return;
		}
		if (!flock($fp, LOCK_EX | LOCK_NB)) {
			@fclose($fp);
			Helper::response(array('code' => 1002, 'msg' => '正在升级中，请勿重复提交'));
			return;
		}

		// 加锁后重新读取当前版本
		$rawVersion = @file_get_contents(INSTALL_LOCK);
		$rawVersion = is_string($rawVersion) ? str_replace(array("\r", "\n", "\t"), '', $rawVersion) : '';
		$curVersion = trim($rawVersion) !== '' ? trim($rawVersion) : '1.0.0';

		if (!preg_match('/^\d+\.\d+(\.\d+)?$/', $curVersion)) {
			$this->_unlockAndResponse($fp, array('code' => 1000, 'msg' => '当前版本号格式无效，请检查 install.lock 内容'));
		}
		if (version_compare($curVersion, VERSION, '>=')) {
			$this->_unlockAndResponse($fp, array('code' => 1001, 'msg' => '当前已是最新版本（' . VERSION . '），请勿重复升级'));
		}
		if (!is_writable(INSTALL_LOCK) || !is_writable(dirname(INSTALL_LOCK))) {
			$this->_unlockAndResponse($fp, array('code' => 1006, 'msg' => '无法写入文件 install.lock，请检查文件与目录写权限'));
		}

		$pending = $this->_getPendingVersions($curVersion);
		if (empty($pending)) {
			$this->_unlockAndResponse($fp, array('code' => 1001, 'msg' => '未找到可执行的升级版本'));
		}

		$m_config = $this->load('config');
		foreach ($pending as $v) {
			$upgradeSqlFile = INSTALL_PATH . $v . '/upgrade.sql';
			$sql = '';
			if (file_exists($upgradeSqlFile)) {
				if (!is_readable($upgradeSqlFile)) {
					$this->_unlockAndResponse($fp, array('code' => 1003, 'msg' => '无法读取版本 ' . $v . ' 的 upgrade.sql 文件，请检查文件读权限'));
				}
				$sql = @file_get_contents($upgradeSqlFile);
				if (!is_string($sql)) {
					$this->_unlockAndResponse($fp, array('code' => 1003, 'msg' => '读取版本 ' . $v . ' 的 upgrade.sql 文件失败'));
				}
			}

			if (trim($sql) !== '') {
				if ($v === '1.4.6') {
					$ignoreCodes = array('1050', '1060', '1061', '1091');
				} else {
					$ignoreCodes = array('1050', '1060', '1061', '1091', '1054', '1062', '1068');
				}

				$ok = false;
				$errMsg = '';
				try {
					$ok = $m_config->ExecBatch($sql, $ignoreCodes);
				} catch (\Exception $e) {
					$ok = false;
					$errMsg = $e->getMessage();
				}

				if (!$ok) {
					$rawErr = ($errMsg !== '') ? $errMsg : (string)$m_config->getLastError();
					error_log('ZFAKA DB upgrade failed at version ' . $v . ': ' . $rawErr);
					$brief = preg_replace('/[\r\n]+/', ' ', (string)$rawErr);
					$brief = function_exists('mb_substr') ? mb_substr($brief, 0, 240, 'UTF-8') : substr($brief, 0, 240);
					$brief = htmlspecialchars((string)$brief, ENT_QUOTES, 'UTF-8');
					if ($brief === '') {
						$brief = '执行 SQL 失败（详情见服务器 SQL 错误日志）';
					}
					$this->_unlockAndResponse($fp, array(
						'code' => 1001,
						'msg' => '数据库升级失败：' . $brief . '（出错版本：' . $v . '；已完成的版本已记录，修复问题后重新提交将从此处续跑）'
					));
				}
			}

			// 每完成一个版本立即推进 install.lock，实现断点续跑（文件不存在也仅推进版本号）
			$wr = @file_put_contents(INSTALL_LOCK, $v, LOCK_EX);
			if ($wr === false) {
				$this->_unlockAndResponse($fp, array('code' => 1004, 'msg' => '写入 install.lock 版本号失败，请检查文件写权限后重试'));
			}
		}

		$finalWrite = @file_put_contents(INSTALL_LOCK, VERSION, LOCK_EX);
		if ($finalWrite === false) {
			$this->_unlockAndResponse($fp, array('code' => 1004, 'msg' => '所有 SQL 已执行，但写入 install.lock 最终版本号失败，请手动检查 install.lock'));
		}

		try {
			@unlink(TEMP_PATH . 'config.json');
			$m_config->getConfig(1);
		} catch (\Exception $e) {
			error_log('ZFAKA refresh config cache after upgrade failed: ' . $e->getMessage());
		}

		$this->_unlockAndResponse($fp, array('code' => 1, 'msg' => '更新成功', 'admindir' => defined('ADMIN_DIR') ? ADMIN_DIR : ''));
	}

	private function _unlockAndResponse($fp, array $data)
	{
		if (is_resource($fp)) {
			@flock($fp, LOCK_UN);
			@fclose($fp);
		}
		Helper::response($data);
		exit;
	}

	private function _getPendingVersions($curVersion)
	{
		$pending = array();
		foreach ($this->all_version as $v) {
			if (version_compare($v, $curVersion, '>') && version_compare($v, VERSION, '<=')) {
				$pending[] = $v;
			}
		}
		usort($pending, 'version_compare');
		return $pending;
	}
}
