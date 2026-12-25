<?php

/*
 * 功能：安装模块
 * Author:资料空白
 * Date:20180626
 */
use WriteiniFile\WriteiniFile;

class SetptwoController extends BasicController
{
	private $install_sql = INSTALL_PATH.'faka.sql';
	private $install_config = APP_PATH.'/conf/application.ini';

	public function init()
	{
		parent::init();
	}

	public function indexAction()
	{
		if (file_exists(INSTALL_LOCK)) {
			$this->redirect('/product/');
			return FALSE;
		}
		$data = array(
			'suggest_admindir' => 'Zf'.bin2hex(random_bytes(4)),
		);
		$this->getView()->assign($data);
	}

	public function ajaxAction()
	{
		try {
			$this->_doInstall();
		} catch (\Throwable $e) {
			error_log('[Install Setptwo] '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
			Helper::response(array('code' => 1001, 'msg' => '安装过程出现异常，请查看服务器错误日志后重试'));
		}
	}

	private function _doInstall()
	{
		if (file_exists(INSTALL_LOCK)) {
			Helper::response(array('code' => 1001, 'msg' => '已经安装过了'));
		}

		$csrf_token = $this->getPost('csrf_token', false);
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '安全验证失败，请刷新页面后重试'));
		}

		// 1. 读取并严格校验所有输入（密码类字段原样读取，绝不 addslashes）
		$host = $this->getPost('host', false);
		$portRaw = $this->getPost('port', false);
		$user = $this->getPost('user', false);
		$password = $this->getPost('password', false);
		$dbname = $this->getPost('dbname', false);
		$admindir = $this->getPost('admindir', false);
		$adminemail = $this->getPost('adminemail', false);
		$adminpass = $this->getPost('adminpass', false);
		$adminpass2 = $this->getPost('adminpass2', false);

		if (!is_string($host)) {
			Helper::response(array('code' => 1002, 'msg' => '数据库主机参数错误'));
		}
		$host = trim($host);
		if ($host === '' || strlen($host) > 255 || (!filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/^[a-zA-Z0-9.-]+$/', $host))) {
			Helper::response(array('code' => 1002, 'msg' => '数据库地址格式不正确（请填写 IP 或合法主机名）'));
		}

		$port = filter_var($portRaw, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 65535)));
		if ($port === false) {
			Helper::response(array('code' => 1002, 'msg' => '数据库端口必须为 1-65535 的整数'));
		}
		$port = (int)$port;

		if (!is_string($user) || $user === '' || strlen($user) > 128 || !preg_match('/^[A-Za-z0-9_@.\-]+$/', $user)) {
			Helper::response(array('code' => 1002, 'msg' => '数据库账号格式不正确'));
		}

		if (!is_string($password) || strlen($password) > 512 || preg_match('/[\x00-\x1F\x7F]/', $password)) {
			Helper::response(array('code' => 1002, 'msg' => '数据库密码不能包含换行或控制字符'));
		}

		if (!is_string($dbname) || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbname)) {
			Helper::response(array('code' => 1002, 'msg' => '数据库名只能包含英文字母、数字以及下划线（1-64位）'));
		}

		if (!is_string($admindir) || !preg_match('/^[A-Z][a-zA-Z0-9]{4,15}$/', $admindir)) {
			Helper::response(array('code' => 1002, 'msg' => '后台目录需以大写字母开头，后跟4-15位字母或数字'));
		}
		$reservedModules = array('admin', 'index', 'member', 'product', 'crontab', 'install');
		if (in_array(strtolower($admindir), $reservedModules, true)) {
			Helper::response(array('code' => 1002, 'msg' => '后台目录不能使用系统保留模块名（如 Admin、Index、Member 等）'));
		}

		if (!is_string($adminemail) || !isEmail($adminemail)) {
			Helper::response(array('code' => 1002, 'msg' => '管理员邮箱格式不正确'));
		}
		$adminEmail = strtolower(trim($adminemail));

		if (!is_string($adminpass) || !is_string($adminpass2)) {
			Helper::response(array('code' => 1002, 'msg' => '管理员登录密码参数错误'));
		}
		$passLen = strlen($adminpass);
		if ($passLen < 8 || $passLen > 72 || strpos($adminpass, "\0") !== false) {
			Helper::response(array('code' => 1002, 'msg' => '管理员登录密码长度须为 8-72 位'));
		}
		if (!hash_equals($adminpass, $adminpass2)) {
			Helper::response(array('code' => 1002, 'msg' => '两次输入的管理员登录密码不一致'));
		}

		$httpHost = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? trim($_SERVER['HTTP_HOST']) : '';
		if ($httpHost === '' || strlen($httpHost) > 253 || !preg_match('/^[a-zA-Z0-9.-]+(:[0-9]{1,5})?$/', $httpHost)) {
			Helper::response(array('code' => 1002, 'msg' => '当前访问域名（HTTP_HOST）不合法，请通过正确的域名访问安装页面'));
		}
		if (strpos($httpHost, ':') !== false) {
			$hostParts = explode(':', $httpHost);
			$hPort = (int)end($hostParts);
			if ($hPort < 1 || $hPort > 65535) {
				Helper::response(array('code' => 1002, 'msg' => '当前访问端口不合法'));
			}
		}
		$weburl = (isHttps() ? 'https' : 'http').'://'.$httpHost;

		// 2. 目录与文件写权限前置检查（在导入数据库之前完成）
		$modulesDir = rtrim(APP_PATH, '/').'/application/modules';
		if (!is_dir($modulesDir) || !is_writable($modulesDir)) {
			Helper::response(array('code' => 1005, 'msg' => 'application/modules 目录不存在或不可写，请检查权限'));
		}

		$nowadminpath = '';
		$existingDirs = array();
		$entries = scandir($modulesDir);
		if (is_array($entries)) {
			foreach ($entries as $p) {
				if ($p === '.' || $p === '..') {
					continue;
				}
				if (is_dir($modulesDir.'/'.$p)) {
					$existingDirs[] = $p;
				}
				if ($nowadminpath === '' && is_file($modulesDir.'/'.$p.'/controllers/Payment.php')) {
					$nowadminpath = $p;
				}
			}
		}
		if ($nowadminpath === '') {
			Helper::response(array('code' => 1005, 'msg' => '未能定位当前后台模块目录（未找到 Payment.php）'));
		}
		foreach ($existingDirs as $dirName) {
			if ($dirName !== $nowadminpath && strcasecmp($dirName, $admindir) === 0) {
				Helper::response(array('code' => 1002, 'msg' => '后台目录与现有模块目录冲突，请更换'));
			}
		}
		if (file_exists($modulesDir.'/'.$admindir) && strcasecmp($nowadminpath, $admindir) !== 0) {
			Helper::response(array('code' => 1002, 'msg' => '目标后台目录已存在，请更换'));
		}

		$iniFile = $this->install_config;
		$iniExample = APP_PATH.'/conf/application.ini.new';
		$iniExistedBefore = file_exists($iniFile);
		if ($iniExistedBefore) {
			if (!is_readable($iniFile) || !is_writable($iniFile)) {
				Helper::response(array('code' => 1005, 'msg' => '配置文件 conf/application.ini 不可读写，请检查权限'));
			}
			$baseIniContent = @file_get_contents($iniFile);
		} else {
			if (!is_readable($iniExample)) {
				Helper::response(array('code' => 1005, 'msg' => '配置文件模板 conf/application.ini.new 不可读，且 conf/application.ini 不存在'));
			}
			$baseIniContent = @file_get_contents($iniExample);
		}
		$confDir = dirname($iniFile);
		if (!is_string($baseIniContent) || $baseIniContent === '' || !is_dir($confDir) || !is_writable($confDir)) {
			Helper::response(array('code' => 1005, 'msg' => 'conf 目录不可写或配置内容为空，无法生成配置文件'));
		}

		$initFile = APP_PATH.'/application/init.php';
		if (!is_file($initFile) || !is_readable($initFile) || !is_writable($initFile) || !is_writable(dirname($initFile))) {
			Helper::response(array('code' => 1005, 'msg' => 'application/init.php 不可写或所在目录不可写，请检查权限'));
		}
		$baseInitContent = @file_get_contents($initFile);
		if (!is_string($baseInitContent) || $baseInitContent === '') {
			Helper::response(array('code' => 1005, 'msg' => '无法读取 application/init.php'));
		}
		$newInitContent = preg_replace_callback(
			"/define\(\s*'ADMIN_DIR'\s*,\s*'[^']*'\s*\)/",
			function () use ($admindir) {
				return "define('ADMIN_DIR', '".$admindir."')";
			},
			$baseInitContent,
			1,
			$initReplaceCount
		);
		if ($initReplaceCount !== 1 || !is_string($newInitContent)) {
			Helper::response(array('code' => 1005, 'msg' => 'application/init.php 中未找到唯一的 ADMIN_DIR 定义'));
		}

		if (!is_file($this->install_sql) || !is_readable($this->install_sql)) {
			Helper::response(array('code' => 1004, 'msg' => '无法读取 install/faka.sql，请检查文件是否存在且有读权限'));
		}
		$sql = @file_get_contents($this->install_sql);
		if (!is_string($sql) || trim($sql) === '') {
			Helper::response(array('code' => 1004, 'msg' => 'install/faka.sql 内容为空'));
		}
		if (!is_dir(INSTALL_PATH) || !is_writable(INSTALL_PATH)) {
			Helper::response(array('code' => 1006, 'msg' => 'install 目录不可写，无法写入安装锁文件'));
		}

		$dbConfig = array(
			'TYPE' => 'mysql',
			'READ_HOST' => $host,
			'WRITE_HOST' => $host,
			'READ_PORT' => $port,
			'WRITE_PORT' => $port,
			'READ_USER' => $user,
			'WRITE_USER' => $user,
			'READ_PSWD' => $password,
			'WRITE_PSWD' => $password,
			'Default' => $dbname,
			'pconnect' => 0,
		);
		try {
			// 生成并回读校验 INI 内容（在导入 DB 前确认配置可安全序列化）
			$newIniContent = $this->_buildIniContent($baseIniContent, $dbConfig, $nowadminpath, $admindir);
		} catch (\Throwable $e) {
			error_log('[Install ini build] '.$e->getMessage());
			Helper::response(array('code' => 1005, 'msg' => '生成或校验配置文件失败（若数据库密码为带前导零的纯数字请调整密码），请查看服务器日志'));
		}

		// 3. 连接 MySQL（先验证连接与导入，全部成功后才改配置与目录）
		try {
			$pdo = new PDO(
				'mysql:host='.$host.';port='.$port.';charset=utf8mb4',
				$user,
				$password,
				array(
					PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
					PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
					PDO::ATTR_PERSISTENT => false,
					PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
				)
			);
		} catch (PDOException $e) {
			error_log('[Install DB connect] '.$e->getMessage());
			Helper::response(array('code' => 1002, 'msg' => '数据库连接失败，请检查主机、端口、账号和密码'));
		}

		try {
			$pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$dbname.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
			$pdo->exec('USE `'.$dbname.'`');
		} catch (PDOException $e) {
			error_log('[Install DB create/use] '.$e->getMessage());
			Helper::response(array('code' => 1002, 'msg' => '创建或选择数据库失败，请确认数据库账号拥有相应权限'));
		}

		// 4. 前置防覆盖检查：目标库已存在本站核心业务表则拒绝导入
		$existingBefore = $this->_fetchDbTables($pdo);
		$existingBeforeLower = array_map('strtolower', $existingBefore);
		$conflictTables = array_values(array_intersect(array('t_admin_user', 't_order', 't_config'), $existingBeforeLower));
		if (!empty($conflictTables)) {
			Helper::response(array('code' => 1007, 'msg' => '目标数据库已存在本站数据表（'.implode(', ', $conflictTables).'），为防覆盖数据请使用空数据库'));
		}

		// 5. 导入 faka.sql
		try {
			$pdo->exec($sql);
		} catch (PDOException $e) {
			error_log('[Install SQL import] '.$e->getMessage());
			$driverCode = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
			Helper::response(array('code' => 1003, 'msg' => '数据库 SQL 导入失败（错误码 '.$driverCode.'），未写入配置文件与安装锁，详情见服务器日志'));
		}

		// 6. 精确核对 SQL 文件声明的所有表均已创建
		preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/i', $sql, $tableMatches);
		$expectedTables = isset($tableMatches[1]) ? array_values(array_unique($tableMatches[1])) : array();
		$requiredCore = array('t_admin_user', 't_config', 't_order', 't_products', 't_products_card');
		$expectedTables = array_values(array_unique(array_merge($expectedTables, $requiredCore)));

		$existingAfter = array_map('strtolower', $this->_fetchDbTables($pdo));
		$missingTables = array();
		foreach ($expectedTables as $tableName) {
			if (!in_array(strtolower($tableName), $existingAfter, true)) {
				$missingTables[] = $tableName;
			}
		}
		if (!empty($missingTables)) {
			Helper::response(array('code' => 1004, 'msg' => '数据表导入不完整，缺少数据表：'.implode(', ', $missingTables)));
		}

		// 7. 写入新管理员 bcrypt 哈希并清理默认口令占位与测试账号，更新站点 URL/邮箱
		$hash = password_hash($adminpass, PASSWORD_DEFAULT);
		if (!is_string($hash) || $hash === '') {
			Helper::response(array('code' => 1004, 'msg' => '管理员密码哈希生成失败'));
		}
		try {
			$pdo->beginTransaction();
			$now = time();
			$updAdmin = $pdo->prepare("UPDATE t_admin_user SET email = :email, password = :pwd, secret = '', updatetime = :t WHERE id = 1");
			$updAdmin->execute(array(':email' => $adminEmail, ':pwd' => $hash, ':t' => $now));

			$existsStmt = $pdo->query('SELECT COUNT(*) FROM t_admin_user WHERE id = 1');
			$adminRowExists = (int)$existsStmt->fetchColumn() > 0;
			if (!$adminRowExists) {
				$insAdmin = $pdo->prepare("INSERT INTO t_admin_user (id, email, password, secret, updatetime) VALUES (1, :email, :pwd, '', :t)");
				$insAdmin->execute(array(':email' => $adminEmail, ':pwd' => $hash, ':t' => $now));
			}

			$pdo->exec("DELETE FROM t_admin_user WHERE email = 'demo@demo.com'");
			$pdo->exec("DELETE FROM t_user WHERE email = 'demo@demo.com'");

			$updConfig = $pdo->prepare('UPDATE t_config SET value = :val, updatetime = :t WHERE name = :name');
			$updConfig->execute(array(':val' => $weburl, ':t' => $now, ':name' => 'weburl'));
			$updConfig->execute(array(':val' => $adminEmail, ':t' => $now, ':name' => 'adminemail'));

			$pdo->commit();
		} catch (PDOException $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			error_log('[Install admin/config update] '.$e->getMessage());
			Helper::response(array('code' => 1004, 'msg' => '写入管理员账号或站点配置失败，未写入安装锁，请检查数据库权限'));
		}

		// 8. 修改后台模块目录名并原子写入配置与 init.php（失败自动回滚文件/目录改动）
		$oldAdminDirPath = $modulesDir.'/'.$nowadminpath;
		$newAdminDirPath = $modulesDir.'/'.$admindir;
		$needRename = ($nowadminpath !== $admindir);

		if ($needRename && !@rename($oldAdminDirPath, $newAdminDirPath)) {
			error_log('[Install rename admin dir] rename failed: '.$oldAdminDirPath.' -> '.$newAdminDirPath);
			Helper::response(array('code' => 1005, 'msg' => '数据库已导入，但重命名后台目录失败，请检查 application/modules 目录权限后手动将 '.$nowadminpath.' 改为 '.$admindir.' 或清空数据库重装'));
		}

		$iniMode = 0640;
		if (!$this->_atomicWrite($iniFile, $newIniContent, $iniMode)) {
			if ($needRename) {
				@rename($newAdminDirPath, $oldAdminDirPath);
			}
			Helper::response(array('code' => 1005, 'msg' => '数据库已导入，但写入 conf/application.ini 失败（已回滚目录改动），请检查目录权限'));
		}

		$initMode = fileperms($initFile);
		$initMode = $initMode !== false ? ($initMode & 0777) : 0644;
		if (!$this->_atomicWrite($initFile, $newInitContent, $initMode)) {
			if ($iniExistedBefore) {
				$this->_atomicWrite($iniFile, $baseIniContent, 0644);
			} else {
				@unlink($iniFile);
			}
			if ($needRename) {
				@rename($newAdminDirPath, $oldAdminDirPath);
			}
			Helper::response(array('code' => 1005, 'msg' => '数据库已导入，但更新 application/init.php 失败（已回滚配置与目录改动）'));
		}
		if (function_exists('opcache_invalidate')) {
			@opcache_invalidate($iniFile, true);
			@opcache_invalidate($initFile, true);
		}

		// 9. 写安装锁与一次性完成会话标记
		$lockResult = @file_put_contents(INSTALL_LOCK, VERSION, LOCK_EX);
		if ($lockResult === false) {
			Helper::response(array('code' => 1004, 'msg' => '安装已完成但写入 install.lock 失败，请手动在 install 目录创建内容为 '.VERSION.' 的 install.lock 文件'));
		}

		$this->setSession('install_completed_once', 1);
		$this->setSession('AdminDir', $admindir);
		Helper::response(array('code' => 1, 'msg' => 'SUCCESS'));
	}

	private function _fetchDbTables($pdo)
	{
		$stmt = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()');
		if (!$stmt) {
			return array();
		}
		$rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
		return is_array($rows) ? $rows : array();
	}

	/**
	 * 使用 WriteiniFile 生成 [product : common] 段，再合并回原 INI 文本，
	 * 保留 [common] 段中 application.directory = APP_PATH"/application/" 的常量拼接语法不被破坏。
	 */
	private function _buildIniContent($baseIniContent, $dbConfig, $nowadminpath, $admindir)
	{
		$confDir = dirname($this->install_config);
		$tmpIni = tempnam($confDir, '.ini_');
		if ($tmpIni === false) {
			throw new \RuntimeException('Cannot create temp ini file');
		}
		try {
			$ini = new WriteiniFile($tmpIni);
			$ini->update(array('product : common' => $dbConfig));
			$ini->write();
			$sectionText = trim((string)@file_get_contents($tmpIni));
		} finally {
			@unlink($tmpIni);
		}
		if ($sectionText === '') {
			throw new \RuntimeException('Empty generated ini section');
		}

		$lines = preg_split('/\r\n|\r|\n/', $baseIniContent);
		$out = array();
		$inTargetSection = false;
		$sectionWritten = false;
		$sectionLines = explode("\n", $sectionText);
		foreach ($lines as $line) {
			$trimmed = trim($line);
			if (preg_match('/^\[\s*product\s*:\s*common\s*\]$/i', $trimmed)) {
				if (!$sectionWritten) {
					foreach ($sectionLines as $sl) {
						$out[] = $sl;
					}
					$out[] = '';
					$sectionWritten = true;
				}
				$inTargetSection = true;
				continue;
			}
			if ($inTargetSection) {
				if (isset($trimmed[0]) && $trimmed[0] === '[') {
					$inTargetSection = false;
					$out[] = $line;
				}
				continue;
			}
			$out[] = $line;
		}
		if (!$sectionWritten) {
			$out[] = '';
			foreach ($sectionLines as $sl) {
				$out[] = $sl;
			}
		}
		$content = implode("\n", $out);

		// 更新 application.modules：保留其它模块，仅将当前后台目录替换为新名称
		$moduleList = array('Index', 'Member', 'Product', $admindir, 'Crontab', 'Install');
		if (preg_match('/^[ \t]*application\.modules[ \t]*=[ \t]*(.+)$/mi', $content, $mm)) {
			$rawModules = trim($mm[1]);
			$rawModules = trim($rawModules, "\"' \t");
			$parts = array_filter(array_map('trim', explode(',', $rawModules)), 'strlen');
			$moduleList = array_values($parts);
		}
		$replacedModule = false;
		foreach ($moduleList as $k => $modName) {
			if (strcasecmp($modName, $nowadminpath) === 0) {
				$moduleList[$k] = $admindir;
				$replacedModule = true;
			}
		}
		if (!$replacedModule) {
			foreach ($moduleList as $k => $modName) {
				if (strcasecmp($modName, 'Admin') === 0) {
					$moduleList[$k] = $admindir;
					$replacedModule = true;
				}
			}
		}
		if (!in_array($admindir, $moduleList, true)) {
			$moduleList[] = $admindir;
		}
		$moduleLine = 'application.modules = "'.implode(',', $moduleList).'"';
		$content = preg_replace_callback(
			'/^[ \t]*application\.modules[ \t]*=.*$/mi',
			function () use ($moduleLine) {
				return $moduleLine;
			},
			$content,
			1,
			$moduleLineCount
		);
		if ($moduleLineCount === 0) {
			$content = preg_replace_callback(
				'/^[ \t]*\[common\].*$/mi',
				function ($m) use ($moduleLine) {
					return $m[0]."\n".$moduleLine;
				},
				$content,
				1
			);
		}

		// 回读校验：数据库参数精确一致，APP_PATH 常量行未变成普通字符串，模块列表正确
		$parsed = parse_ini_string($content, true, INI_SCANNER_TYPED);
		if (!is_array($parsed) || !isset($parsed['product : common']) || !isset($parsed['common'])) {
			throw new \RuntimeException('Generated ini cannot be parsed');
		}
		$psec = $parsed['product : common'];
		$checks = array(
			array('READ_HOST', $dbConfig['READ_HOST']),
			array('WRITE_HOST', $dbConfig['WRITE_HOST']),
			array('READ_PORT', (string)$dbConfig['READ_PORT']),
			array('WRITE_PORT', (string)$dbConfig['WRITE_PORT']),
			array('READ_USER', $dbConfig['READ_USER']),
			array('WRITE_USER', $dbConfig['WRITE_USER']),
			array('READ_PSWD', $dbConfig['READ_PSWD']),
			array('WRITE_PSWD', $dbConfig['WRITE_PSWD']),
			array('Default', $dbConfig['Default']),
		);
		foreach ($checks as $c) {
			$expectedVal = str_replace(array("\r", "\n"), '', (string)$c[1]);
			if (!array_key_exists($c[0], $psec) || (string)$psec[$c[0]] !== $expectedVal) {
				throw new \RuntimeException('Ini value mismatch on '.$c[0]);
			}
		}
		if (!preg_match('/^[ \t]*application\.directory[ \t]*=[ \t]*APP_PATH"/m', $content)) {
			throw new \RuntimeException('application.directory APP_PATH expression lost');
		}
		$parsedModules = isset($parsed['common']['application.modules']) ? explode(',', (string)$parsed['common']['application.modules']) : array();
		if (!in_array($admindir, array_map('trim', $parsedModules), true)) {
			throw new \RuntimeException('application.modules missing new admin dir');
		}

		return $content;
	}

	private function _atomicWrite($file, $content, $mode = 0644)
	{
		$dir = dirname($file);
		$tmp = tempnam($dir, '.aw_');
		if ($tmp === false) {
			return false;
		}
		$written = @file_put_contents($tmp, $content, LOCK_EX);
		if ($written === false || $written !== strlen($content)) {
			@unlink($tmp);
			return false;
		}
		@chmod($tmp, $mode);
		if (!@rename($tmp, $file)) {
			@unlink($tmp);
			return false;
		}
		return true;
	}
}
