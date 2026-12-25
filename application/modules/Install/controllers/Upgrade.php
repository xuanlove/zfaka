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
		$this->all_version = array('1.0.0', '1.0.2', '1.0.3', '1.0.4', '1.0.5', '1.0.6', '1.0.7', '1.0.8', '1.0.9', '1.1.0', '1.1.1', '1.1.2', '1.1.3', '1.1.4', '1.1.5', '1.1.6', '1.1.7', '1.1.8', '1.1.9', '1.2.0', '1.2.1', '1.2.2', '1.2.3', '1.2.4', '1.2.5', '1.2.6', '1.2.7', '1.2.8', '1.2.9', '1.3.0', '1.3.1', '1.3.3', '1.3.4', '1.3.5', '1.3.6', '1.3.7', '1.3.8', '1.3.9', '1.4.0', '1.4.1', '1.4.2', '1.4.3', '1.4.4', '1.4.5', '1.4.6');
	}

	public function indexAction()
	{
		if (empty($this->AdminUser)) {
			$this->redirect('/product/');
			return FALSE;
		}
		if (!file_exists(INSTALL_LOCK)) {
			$this->redirect('/install/');
			return FALSE;
		}

		$version = $this->_readLockVersion();
		if (!version_compare($version, trim(VERSION), '<')) {
			$this->redirect('/'.ADMIN_DIR);
			return FALSE;
		}

		$data = array(
			'version' => $version,
			'update_version' => VERSION,
			'upgrade_desc' => '',
			'upgrade_sql' => '',
			'button' => false,
		);

		$pending = $this->_getPendingVersions($version);
		if (empty($pending)) {
			$data['upgrade_desc'] = '当前没有待执行的版本迁移脚本。';
		} else {
			$descParts = array();
			$sqlFiles = array();
			foreach ($pending as $pv) {
				$txtFile = INSTALL_PATH.$pv.'/upgrade.txt';
				$txt = is_readable($txtFile) ? trim((string)@file_get_contents($txtFile)) : '';
				$descParts[] = '【'.$pv.'】'."\n".($txt !== '' ? $txt : '（无版本说明）');
				$sqlFile = INSTALL_PATH.$pv.'/upgrade.sql';
				if (is_file($sqlFile)) {
					$sqlFiles[] = 'install/'.$pv.'/upgrade.sql';
				}
			}
			$data['upgrade_desc'] = implode("\n\n", $descParts);
			$data['upgrade_sql'] = implode("\n", $sqlFiles);
			$data['button'] = true;
		}

		$this->getView()->assign($data);
	}

	public function ajaxAction()
	{
		if (empty($this->AdminUser)) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}

		$csrf_token = $this->getPost('csrf_token', false);
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '安全验证失败，请刷新页面后重试'));
		}

		$method = $this->getPost('method', false);
		if ($method !== 'upgrade') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数或非法请求'));
		}

		if (!file_exists(INSTALL_LOCK)) {
			Helper::response(array('code' => 1004, 'msg' => '未找到安装锁文件'));
		}

		$lockFile = TEMP_PATH.'db_upgrade.lock';
		$lockFp = @fopen($lockFile, 'c');
		if ($lockFp === false) {
			Helper::response(array('code' => 1006, 'msg' => '无法创建升级锁文件，请检查 temp 目录权限'));
		}
		if (!flock($lockFp, LOCK_EX | LOCK_NB)) {
			@fclose($lockFp);
			Helper::response(array('code' => 1001, 'msg' => '正在升级中，请勿重复提交'));
		}

		$data = array('code' => 1001, 'msg' => '升级失败');
		try {
			do {
				$version = $this->_readLockVersion();
				if (!version_compare($version, trim(VERSION), '<')) {
					$data = array('code' => 1, 'msg' => '当前已是最新版本');
					break;
				}

				if (!is_writable(INSTALL_LOCK)) {
					$data = array('code' => 1006, 'msg' => '无法写入文件 install.lock，请检查是否有写权限');
					break;
				}

				$pending = $this->_getPendingVersions($version);
				$m_config = $this->load('config');

				if (empty($pending)) {
					if (@file_put_contents(INSTALL_LOCK, VERSION, LOCK_EX) === false) {
						$data = array('code' => 1004, 'msg' => '无法写入安装锁文件，请检查写权限');
						break;
					}
					$m_config->getConfig(1);
					$data = array('code' => 1, 'msg' => 'SUCCESS');
					break;
				}

				$failed = false;
				foreach ($pending as $v) {
					$upgrade_sql = INSTALL_PATH.$v.'/upgrade.sql';
					if (is_file($upgrade_sql)) {
						if (!is_readable($upgrade_sql)) {
							$data = array('code' => 1003, 'msg' => '无法读取升级脚本：install/'.$v.'/upgrade.sql');
							$failed = true;
							break;
						}
						$sql = @file_get_contents($upgrade_sql);
						if (!is_string($sql)) {
							$data = array('code' => 1003, 'msg' => '读取升级脚本失败：install/'.$v.'/upgrade.sql');
							$failed = true;
							break;
						}

						// 1.4.6 不忽略 1062，确保唯一索引确实建立；更早的历史脚本含重复 PK/CHANGE 已改名列等固有写法，兼容跳过对应结构错误
						$ignoreCodes = version_compare($v, '1.4.6', '<')
							? array('1050', '1054', '1060', '1061', '1062', '1068', '1091')
							: array('1050', '1060', '1061', '1091');

						$ok = $m_config->ExecBatch($sql, $ignoreCodes);
						if (!$ok) {
							$errMsg = (string)$m_config->getLastError();
							if (function_exists('mb_substr')) {
								$errMsg = mb_substr($errMsg, 0, 300, 'UTF-8');
							} else {
								$errMsg = substr($errMsg, 0, 300);
							}
							$errMsg = htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8');
							$data = array('code' => 1002, 'msg' => '数据库升级失败（版本 '.$v.'）：'.($errMsg !== '' ? $errMsg : '请查看服务器日志'));
							$failed = true;
							break;
						}
					}

					// 每个版本成功后推进锁版本作为检查点，失败重试时从断点版本继续
					if (@file_put_contents(INSTALL_LOCK, $v, LOCK_EX) === false) {
						$data = array('code' => 1004, 'msg' => '无法更新安装锁文件，请检查写权限');
						$failed = true;
						break;
					}
				}

				if ($failed) {
					break;
				}

				if (@file_put_contents(INSTALL_LOCK, VERSION, LOCK_EX) === false) {
					$data = array('code' => 1004, 'msg' => '迁移完成但写入最新安装锁失败，请检查写权限');
					break;
				}

				// 全部迁移完成后一次刷新配置缓存
				$m_config->getConfig(1);
				$data = array('code' => 1, 'msg' => 'SUCCESS');
			} while (false);
		} catch (\Throwable $e) {
			error_log('[Install Upgrade] '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
			$data = array('code' => 1001, 'msg' => '升级过程出现异常，可修正后重试，详情见服务器错误日志');
		}

		@flock($lockFp, LOCK_UN);
		@fclose($lockFp);
		Helper::response($data);
	}

	private function _readLockVersion()
	{
		$version = (string)@file_get_contents(INSTALL_LOCK);
		$version = trim(str_replace(array("\r", "\n", "\t"), '', $version));
		return $version !== '' ? $version : '1.0.0';
	}

	private function _getPendingVersions($currentVersion)
	{
		$currentVersion = trim((string)$currentVersion);
		$targetVersion = trim((string)VERSION);
		$pending = array();
		foreach ($this->all_version as $v) {
			if (version_compare($v, $currentVersion, '>') && version_compare($v, $targetVersion, '<=')) {
				$pending[] = $v;
			}
		}
		$pending = array_values(array_unique($pending));
		usort($pending, function ($a, $b) {
			return version_compare($a, $b);
		});
		return $pending;
	}

	// 获取下一版本号
	private function _getUpdateVersion($version)
	{
		$version = trim((string)$version);
		$offset = array_search($version, $this->all_version, true);
		if ($offset !== false) {
			$k = $offset + 1;
			return isset($this->all_version[$k]) ? $this->all_version[$k] : '';
		}
		if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
			return '';
		}
		foreach ($this->all_version as $item) {
			if (version_compare($item, $version, '>')) {
				return $item;
			}
		}
		return '';
	}
}
