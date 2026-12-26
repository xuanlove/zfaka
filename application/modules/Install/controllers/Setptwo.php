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
		if(file_exists(INSTALL_LOCK)){
			$this->redirect("/product/");
			return FALSE;
		}
		$data = array();
		$data['admindir'] = $this->_randomAdminDir();
		$this->getView()->assign($data);
	}

	public function ajaxAction()
	{
		if (file_exists(INSTALL_LOCK)) {
			Helper::response(array('code' => 1001, 'msg' => '已经安装过了'));
		}
		if (!$this->VerifyCsrfToken($this->getPost('csrf_token', false))) {
			Helper::response(array('code' => 1001, 'msg' => '页面安全令牌校验失败，请刷新页面后重试'));
		}

		// 安装互斥锁：防止并发安装请求同时导入数据库/改写后台目录
		$installLockPath = INSTALL_PATH . 'installing.lock';
		$installLockFp = @fopen($installLockPath, 'c');
		if ($installLockFp === false) {
			Helper::response(array('code' => 1002, 'msg' => '无法创建安装互斥锁文件，请检查 install 目录写权限'));
		}
		if (!@flock($installLockFp, LOCK_EX | LOCK_NB)) {
			@fclose($installLockFp);
			Helper::response(array('code' => 1002, 'msg' => '安装正在进行中，请稍后重试'));
		}
		register_shutdown_function(function () use ($installLockFp, $installLockPath) {
			if (is_resource($installLockFp)) {
				@flock($installLockFp, LOCK_UN);
				@fclose($installLockFp);
			}
			@unlink($installLockPath);
		});

		$host = $this->getPost('host', false);
		$port = $this->getPost('port', false);
		$user = $this->getPost('user', false);
		$password = $this->getPost('password', false);
		$dbname = $this->getPost('dbname', false);
		$admindir = $this->getPost('admindir', false);
		$adminemail = $this->getPost('adminemail', false);
		$adminpass = $this->getPost('adminpass', false);
		$adminpass2 = $this->getPost('adminpass2', false);

		$host = is_string($host) ? trim($host) : '';
		$port = is_string($port) ? trim($port) : (is_int($port) ? (string)$port : '');
		$user = is_string($user) ? trim($user) : '';
		$password = is_string($password) ? $password : '';
		$dbname = is_string($dbname) ? trim($dbname) : '';
		$admindir = is_string($admindir) ? trim($admindir) : '';
		$adminemail = is_string($adminemail) ? strtolower(trim($adminemail)) : '';
		$adminpass = is_string($adminpass) ? $adminpass : '';
		$adminpass2 = is_string($adminpass2) ? $adminpass2 : '';

		// 1. 输入白名单校验
		if ($host === '' || strlen($host) > 255) {
			$this->_respondError('数据库地址不能为空');
		}
		$isValidHost = (filter_var($host, FILTER_VALIDATE_IP) !== false) || (preg_match('/^[a-zA-Z0-9.-]+$/', $host) === 1);
		if (!$isValidHost || preg_match('/[\s;\'"\\\\\x00-\x1F]/', $host)) {
			$this->_respondError('数据库地址格式不正确');
		}
		if ($port === '' || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
			$this->_respondError('数据库端口必须是 1-65535 之间的整数');
		}
		$portInt = (int)$port;
		if ($user === '' || !preg_match('/^[A-Za-z0-9_@.\-]+$/', $user)) {
			$this->_respondError('数据库账号格式不正确（仅允许字母、数字、_、@、.、-）');
		}
		if (preg_match('/[\x00-\x1F\x7F]/', $password) || strlen($password) > 255) {
			$this->_respondError('数据库密码不能包含换行、回车或控制字符');
		}
		if ($dbname === '' || strlen($dbname) > 64 || !preg_match('/^[A-Za-z0-9_]+$/', $dbname)) {
			$this->_respondError('数据库名只能包含英文字母、数字以及下划线（1-64位）');
		}

		$reserved = array('admin', 'index', 'member', 'product', 'crontab', 'install');
		if (!preg_match('/^[A-Z][a-zA-Z0-9]{4,15}$/', $admindir)) {
			$this->_respondError('后台目录须以大写字母开头，后接 4-15 位字母或数字');
		}
		if (in_array(strtolower($admindir), $reserved, true)) {
			$this->_respondError('后台目录不能使用系统保留模块名');
		}

		$nowAdminDir = $this->_findAdminDir();
		if ($nowAdminDir === '') {
			$this->_respondError('获取当前后台目录失败，请确认 application/modules 下存在后台模块');
		}

		$modulesPath = APP_PATH . '/application/modules';
		if (!is_dir($modulesPath . '/' . $nowAdminDir)) {
			$this->_respondError('当前后台目录不存在');
		}
		foreach (glob($modulesPath . '/*', GLOB_ONLYDIR) as $dir) {
			$name = basename($dir);
			if (strcasecmp($name, $nowAdminDir) === 0) {
				continue;
			}
			if (strcasecmp($name, $admindir) === 0) {
				$this->_respondError('后台目录与现有模块目录冲突，请更换其它名称');
			}
		}
		if (strcasecmp($admindir, $nowAdminDir) !== 0 && file_exists($modulesPath . '/' . $admindir)) {
			$this->_respondError('后台目录已存在，请更换其它名称');
		}

		if ($adminemail === '' || strlen($adminemail) > 150 || !isEmail($adminemail)) {
			$this->_respondError('管理员邮箱格式不正确（长度不超过 150 位）');
		}
		if (strlen($adminpass) < 8 || strlen($adminpass) > 72) {
			$this->_respondError('管理员登录密码长度须为 8-72 位');
		}
		if (!hash_equals($adminpass, $adminpass2)) {
			$this->_respondError('两次输入的管理员登录密码不一致');
		}

		$httpHost = (isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])) ? trim($_SERVER['HTTP_HOST']) : '';
		if ($httpHost === '' || !preg_match('/^[a-zA-Z0-9.-]+(:[0-9]{1,5})?$/', $httpHost)) {
			$this->_respondError('当前访问域名（HTTP_HOST）不合法，请使用正确的域名访问安装页面');
		}
		if (strpos($httpHost, ':') !== false) {
			$hp = explode(':', $httpHost);
			$hpPort = (int)$hp[1];
			if ($hpPort < 1 || $hpPort > 65535) {
				$this->_respondError('当前访问域名端口不合法，请使用正确的域名访问安装页面');
			}
		}
		$weburl = (isHttps() ? 'https' : 'http') . '://' . $httpHost;

		// 2. 权限与源文件前置检查（任何文件改动都放在数据库验证与导入成功之后）
		$iniFile = $this->install_config;
		$initFile = APP_PATH . '/application/init.php';
		if (!file_exists($iniFile)) {
			$this->_respondError('配置文件 conf/application.ini 不存在，请先将 conf/application.ini.new 复制为 conf/application.ini');
		}
		if (!is_readable($iniFile) || !is_writable($iniFile) || !is_writable(dirname($iniFile))) {
			$this->_respondError('配置文件 conf/application.ini 及其所在目录需要可写权限');
		}
		if (!is_file($initFile) || !is_readable($initFile) || !is_writable($initFile) || !is_writable(dirname($initFile))) {
			$this->_respondError('文件 application/init.php 及其所在目录需要可写权限');
		}
		if (!is_writable($modulesPath)) {
			$this->_respondError('目录 application/modules 不可写，无法修改后台目录名');
		}
		if (!is_dir(INSTALL_PATH) || !is_writable(INSTALL_PATH)) {
			$this->_respondError('安装目录 install 不可写，无法写入安装锁定文件');
		}
		if (!file_exists($this->install_sql) || !is_readable($this->install_sql)) {
			$this->_respondError('无法读取 faka.sql 文件，请检查文件是否存在且有读权限');
		}
		$fakaSql = file_get_contents($this->install_sql);
		if (!is_string($fakaSql) || trim($fakaSql) === '') {
			$this->_respondError('无法读取 faka.sql 文件内容');
		}

		$origIni = file_get_contents($iniFile);
		$origInit = file_get_contents($initFile);
		if (!is_string($origIni) || !is_string($origInit) || $origIni === '' || $origInit === '') {
			$this->_respondError('读取原始配置文件失败');
		}

		// 3. 预生成数据库配置段并合并，回读逐字节核对；保留 [common] 常量拼接与其它模块
		$dbValues = array(
			'READ_HOST' => $host,
			'READ_PORT' => $portInt,
			'READ_USER' => $user,
			'READ_PSWD' => $password,
			'WRITE_HOST' => $host,
			'WRITE_PORT' => $portInt,
			'WRITE_USER' => $user,
			'WRITE_PSWD' => $password,
			'Default' => $dbname,
		);
		$sectionText = $this->_generateDbSection($dbValues);
		if ($sectionText === false) {
			$this->_respondError('数据库配置生成或回读校验失败：密码可能包含换行或 ${...} 等特殊插值序列，请检查后重试');
		}
		$newIni = $this->_mergeIni($origIni, $sectionText, $nowAdminDir, $admindir);
		if ($newIni === false || strpos($newIni, 'APP_PATH"/application/"') === false) {
			$this->_respondError('合并数据库配置失败，未修改任何文件');
		}
		$parsedFull = @parse_ini_string($newIni, true);
		if (!is_array($parsedFull)) {
			$this->_respondError('生成的 application.ini 语法校验失败');
		}
		if (preg_match('/^\s*\[\s*product\s*:\s*common\s*\]\s*$(.*?)(?=^\s*\[|\z)/msi', $newIni, $pm)) {
			$secParsed = @parse_ini_string($pm[0], true);
			$secArr = (is_array($secParsed) && isset($secParsed['product : common']) && is_array($secParsed['product : common'])) ? $secParsed['product : common'] : array();
			foreach (array('READ_PSWD' => $password, 'WRITE_PSWD' => $password, 'READ_HOST' => $host, 'Default' => $dbname, 'READ_USER' => $user) as $k => $expect) {
				if (!isset($secArr[$k]) || $secArr[$k] !== $expect) {
					$this->_respondError('数据库配置写入前回读校验不一致，请检查密码是否包含特殊字符');
				}
			}
		} else {
			$this->_respondError('未找到生成的数据库配置段');
		}

		$newInit = preg_replace(
			"/define\(\s*['\"]ADMIN_DIR['\"]\s*,\s*['\"][^'\"]*['\"]\s*\)\s*;/i",
			"define('ADMIN_DIR', '" . $admindir . "');",
			$origInit,
			1,
			$defineCount
		);
		if ($defineCount !== 1 || !is_string($newInit) || strpos($newInit, "define('ADMIN_DIR', '" . $admindir . "');") === false) {
			$this->_respondError('生成 application/init.php 配置失败');
		}

		// 4. 连接数据库、导入 SQL 并核对数据表
		try {
			$pdoOptions = array(
				PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				PDO::ATTR_PERSISTENT => false,
			);
			if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
				$pdoOptions[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4';
			}
			$dsn = 'mysql:host=' . $host . ';port=' . $portInt . ';charset=utf8mb4';
			$pdo = new PDO($dsn, $user, $password, $pdoOptions);
		} catch (\Exception $e) {
			error_log('ZFAKA install DB connect failed: ' . $e->getMessage());
			Helper::response(array('code' => 1001, 'msg' => '数据库连接失败，请检查数据库地址、账号或密码'));
			return;
		}

		try {
			$pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $dbname . '` CHARACTER SET utf8mb4');
			$pdo->exec('USE `' . $dbname . '`');
		} catch (\PDOException $e) {
			error_log('ZFAKA install create/use database failed: ' . $e->getMessage());
			Helper::response(array('code' => 1002, 'msg' => '创建或选择数据库失败，请确认数据库账号具有建库权限'));
			return;
		}

		try {
			$stmt = $pdo->query("SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('t_admin_user', 't_order', 't_config')");
			$existingCore = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : array();
			if (is_array($existingCore) && count($existingCore) > 0) {
				Helper::response(array('code' => 1007, 'msg' => '目标数据库中已存在 t_admin_user / t_order / t_config 数据表。为防止覆盖已有数据已中止安装，请使用空数据库'));
				return;
			}

			$pdo->exec($fakaSql);
		} catch (\PDOException $e) {
			error_log('ZFAKA install import faka.sql failed: ' . $e->getMessage());
			$msg = htmlspecialchars(substr(str_replace(array("\r", "\n"), ' ', $e->getMessage()), 0, 200), ENT_QUOTES, 'UTF-8');
			Helper::response(array('code' => 1004, 'msg' => '数据库导入失败：' . $msg));
			return;
		}

		$expectedTables = array();
		if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([A-Za-z0-9_]+)`/i', $fakaSql, $tm)) {
			$expectedTables = array_values(array_unique($tm[1]));
		}
		$coreTables = array('t_admin_user', 't_config', 't_order', 't_products', 't_products_card');
		$expectedTables = array_values(array_unique(array_merge($expectedTables, $coreTables)));
		try {
			$rows = $pdo->query('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
			$actualMap = array();
			foreach ((array)$rows as $t) {
				$actualMap[strtolower((string)$t)] = true;
			}
		} catch (\PDOException $e) {
			error_log('ZFAKA install verify tables failed: ' . $e->getMessage());
			$this->_respondError('导入后检查数据表失败', 1004);
		}
		foreach ($expectedTables as $table) {
			if (!isset($actualMap[strtolower($table)])) {
				$this->_respondError('导入表异常：数据表 ' . $table . ' 未创建成功，请检查数据库状态后重试', 1004);
			}
		}

		// 5. 写入安装时指定的管理员账号与站点配置（事务）
		try {
			$pwdHash = password_hash($adminpass, PASSWORD_DEFAULT);
			$nowTs = time();
			$pdo->beginTransaction();

			$updAdmin = $pdo->prepare("UPDATE t_admin_user SET email = :email, password = :pwd, secret = '', updatetime = :t WHERE id = 1");
			$updAdmin->execute(array(':email' => $adminemail, ':pwd' => $pwdHash, ':t' => $nowTs));
			if ($updAdmin->rowCount() === 0) {
				$chk = $pdo->prepare('SELECT id FROM t_admin_user WHERE id = 1');
				$chk->execute();
				if (!$chk->fetchColumn()) {
					$insAdmin = $pdo->prepare("INSERT INTO t_admin_user (id, email, password, secret, updatetime) VALUES (1, :email, :pwd, '', :t)");
					$insAdmin->execute(array(':email' => $adminemail, ':pwd' => $pwdHash, ':t' => $nowTs));
				}
			}
			$updCfg = $pdo->prepare('UPDATE t_config SET value = :val, updatetime = :t WHERE name = :name');
			$updCfg->execute(array(':val' => $weburl, ':t' => $nowTs, ':name' => 'weburl'));
			$updCfg->execute(array(':val' => $adminemail, ':t' => $nowTs, ':name' => 'adminemail'));

			$pdo->commit();
		} catch (\PDOException $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			error_log('ZFAKA install init admin/config failed: ' . $e->getMessage());
			$this->_respondError('初始化管理员账号或站点配置失败，请检查数据库后重试', 1004);
		}

		@unlink(TEMP_PATH . 'config.json');

		// 6. 重命名后台目录并原子写入配置文件，失败完整回滚，不写 install.lock
		$oldAdminPath = $modulesPath . '/' . $nowAdminDir;
		$newAdminPath = $modulesPath . '/' . $admindir;
		$renamed = false;
		if (strcasecmp($nowAdminDir, $admindir) !== 0) {
			if (!@rename($oldAdminPath, $newAdminPath)) {
				$this->_respondError('修改后台目录名失败，请检查 application/modules 目录权限', 1005);
			}
			$renamed = true;
		}

		$iniOk = $this->_atomicWrite($iniFile, $newIni, 0644);
		$initOk = $iniOk ? $this->_atomicWrite($initFile, $newInit, 0644) : false;
		if (!$iniOk || !$initOk) {
			$this->_atomicWrite($iniFile, $origIni, 0644);
			$this->_atomicWrite($initFile, $origInit, 0644);
			if ($renamed) {
				@rename($newAdminPath, $oldAdminPath);
			}
			$this->_respondError('写入配置文件失败，已回滚后台目录与配置，请检查目录与文件写权限', 1005);
		}

		$lockResult = @file_put_contents(INSTALL_LOCK, VERSION, LOCK_EX);
		if ($lockResult === false || $lockResult < strlen(VERSION)) {
			$this->_respondError('无法写入安装锁定文件 install.lock，请检查 install 目录写权限', 1004);
		}
		@chmod(INSTALL_LOCK, 0644);
		@unlink(TEMP_PATH . 'config.json');

		$this->setSession('install_completed_once', 1);
		$this->setSession('AdminDir', $admindir);

		Helper::response(array('code' => 1, 'msg' => 'SUCCESS'));
	}

	private function _respondError($msg, $code = 1001)
	{
		Helper::response(array('code' => $code, 'msg' => $msg));
		exit;
	}

	private function _randomAdminDir()
	{
		$reserved = array('admin', 'index', 'member', 'product', 'crontab', 'install');
		for ($i = 0; $i < 10; $i++) {
			$dir = 'Zf' . bin2hex(random_bytes(4));
			if (!in_array(strtolower($dir), $reserved, true) && !is_dir(APP_PATH . '/application/modules/' . $dir)) {
				return $dir;
			}
		}
		return 'Zf' . bin2hex(random_bytes(4));
	}

	private function _findAdminDir()
	{
		$modulesPath = APP_PATH . '/application/modules';
		$nonAdminModules = array('index', 'member', 'product', 'crontab', 'install');
		$candidates = array();
		foreach (glob($modulesPath . '/*', GLOB_ONLYDIR) as $dir) {
			$name = basename($dir);
			if (in_array(strtolower($name), $nonAdminModules, true)) {
				continue;
			}
			if (is_file($dir . '/controllers/Payment.php') && is_file($dir . '/controllers/Login.php')) {
				$candidates[] = $name;
			}
		}
		if (defined('ADMIN_DIR') && in_array(ADMIN_DIR, $candidates, true)) {
			return ADMIN_DIR;
		}
		if (in_array('Admin', $candidates, true)) {
			return 'Admin';
		}
		return !empty($candidates) ? $candidates[0] : '';
	}

	private function _atomicWrite($file, $content, $mode = 0644)
	{
		$dir = dirname($file);
		$tmp = $dir . '/.zfa_' . bin2hex(random_bytes(6)) . '.tmp';
		$len = strlen($content);
		$written = @file_put_contents($tmp, $content, LOCK_EX);
		if ($written === false || $written !== $len) {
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

	private function _generateDbSection(array $values)
	{
		if (!class_exists('WriteiniFile\\WriteiniFile')) {
			$autoload = APP_PATH . '/vendor/autoload.php';
			if (file_exists($autoload)) {
				require_once $autoload;
			}
		}
		if (!class_exists('WriteiniFile\\WriteiniFile')) {
			return false;
		}
		$tmp = sys_get_temp_dir() . '/zfa_sec_' . bin2hex(random_bytes(8)) . '.ini';
		$content = false;
		try {
			$ini = new WriteiniFile($tmp);
			$ini->create(array('product : common' => $values));
			$ini->write();
			$content = file_get_contents($tmp);
		} catch (\Exception $e) {
			error_log('ZFAKA generate ini section error: ' . $e->getMessage());
			$content = false;
		}
		if (file_exists($tmp)) {
			@unlink($tmp);
		}
		if (!is_string($content) || trim($content) === '') {
			return false;
		}
		$parsed = @parse_ini_string($content, true);
		if (!is_array($parsed) || !isset($parsed['product : common']) || !is_array($parsed['product : common'])) {
			return false;
		}
		$sec = $parsed['product : common'];
		foreach ($values as $k => $v) {
			if (!array_key_exists($k, $sec)) {
				return false;
			}
			if (is_string($v) && (!is_string($sec[$k]) || $sec[$k] !== $v)) {
				return false;
			}
		}
		return $content;
	}

	private function _mergeIni($iniContent, $sectionText, $nowAdminDir, $admindir)
	{
		$kv = array();
		$order = array();
		foreach (preg_split('/\r\n|\r|\n/', $sectionText) as $line) {
			if (preg_match('/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.+?)\s*$/', $line, $m)) {
				$kv[$m[1]] = $m[1] . ' = ' . $m[2];
				$order[] = $m[1];
			}
		}
		if (empty($order)) {
			return false;
		}

		$lines = preg_split('/\r\n|\r|\n/', $iniContent);
		$secStart = -1;
		$secEnd = count($lines);
		foreach ($lines as $i => $line) {
			if (preg_match('/^\s*\[\s*product\s*:\s*common\s*\]\s*$/i', $line)) {
				$secStart = $i;
				for ($j = $i + 1; $j < count($lines); $j++) {
					if (preg_match('/^\s*\[/', $lines[$j])) {
						$secEnd = $j;
						break;
					}
				}
				break;
			}
		}

		if ($secStart >= 0) {
			$written = array();
			for ($i = $secStart + 1; $i < $secEnd; $i++) {
				if (preg_match('/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=/', $lines[$i], $m)) {
					foreach ($kv as $key => $lineText) {
						if (strcasecmp($m[1], $key) === 0) {
							$lines[$i] = $lineText;
							$written[$key] = true;
							break;
						}
					}
				}
			}
			$insertLines = array();
			foreach ($order as $key) {
				if (!isset($written[$key])) {
					$insertLines[] = $kv[$key];
				}
			}
			if (!empty($insertLines)) {
				$pos = $secEnd;
				while ($pos > $secStart + 1 && trim($lines[$pos - 1]) === '') {
					$pos--;
				}
				array_splice($lines, $pos, 0, $insertLines);
			}
		} else {
			$block = array('', '[product : common]');
			foreach ($order as $key) {
				$block[] = $kv[$key];
			}
			$block[] = '';
			$lines = array_merge($lines, $block);
		}

		$merged = implode("\n", $lines);
		return $this->_updateModulesLine($merged, $nowAdminDir, $admindir);
	}

	private function _updateModulesLine($iniContent, $nowAdminDir, $admindir)
	{
		$lines = preg_split('/\r\n|\r|\n/', $iniContent);
		$commonStart = -1;
		$commonEnd = count($lines);
		foreach ($lines as $i => $line) {
			if (preg_match('/^\s*\[\s*common\s*\]\s*$/i', $line)) {
				$commonStart = $i;
				for ($j = $i + 1; $j < count($lines); $j++) {
					if (preg_match('/^\s*\[/', $lines[$j])) {
						$commonEnd = $j;
						break;
					}
				}
				break;
			}
		}
		if ($commonStart < 0) {
			return false;
		}

		$modules = array();
		$modLineIdx = -1;
		for ($i = $commonStart + 1; $i < $commonEnd; $i++) {
			if (preg_match('/^\s*application\.modules\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^;\r\n]*))/i', $lines[$i], $m)) {
				$modLineIdx = $i;
				$rawList = ($m[1] !== '') ? $m[1] : (($m[2] !== '') ? $m[2] : (isset($m[3]) ? $m[3] : ''));
				foreach (explode(',', $rawList) as $part) {
					$part = trim($part);
					if ($part !== '' && !in_array($part, $modules, true)) {
						$modules[] = $part;
					}
				}
				break;
			}
		}

		$newModules = array();
		$inserted = false;
		foreach ($modules as $m) {
			if (strcasecmp($m, $nowAdminDir) === 0 || strcasecmp($m, 'Admin') === 0 || strcasecmp($m, $admindir) === 0) {
				if (!$inserted) {
					$newModules[] = $admindir;
					$inserted = true;
				}
				continue;
			}
			if (!in_array($m, $newModules, true)) {
				$newModules[] = $m;
			}
		}
		if (!$inserted) {
			$pos = count($newModules);
			foreach (array('Crontab', 'Install') as $tailMod) {
				foreach ($newModules as $idx => $m) {
					if (strcasecmp($m, $tailMod) === 0) {
						$pos = min($pos, $idx);
						break 2;
					}
				}
			}
			array_splice($newModules, $pos, 0, array($admindir));
		}

		$newLine = 'application.modules = "' . implode(',', $newModules) . '"';
		if ($modLineIdx >= 0) {
			$lines[$modLineIdx] = $newLine;
		} else {
			array_splice($lines, $commonStart + 1, 0, array($newLine));
		}
		return implode("\n", $lines);
	}
}
