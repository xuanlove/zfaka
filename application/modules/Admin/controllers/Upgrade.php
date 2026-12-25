<?php

/*
 * 功能：后台中心－升级
 * Author:资料空白
 * Date:20180921
 */
set_time_limit(0);
class UpgradeController extends AdminBasicController
{
	private $github_url = "https://api.github.com/repos/zfaka-plus/zfaka/releases";
	private $remote_version = '';
	private $up_version = '';
    public function init()
    {
        parent::init();
    }

    public function indexAction()
    {
		if(file_exists(INSTALL_LOCK)){
			if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
				$this->redirect('/'.ADMIN_DIR."/login");
				return FALSE;
			}else{
				$version = @file_get_contents(INSTALL_LOCK);
				$version = str_replace(array("\r","\n","\t"), "", (string)$version);
				$version = strlen(trim($version))>0?$version:'1.0.0';
				if(version_compare(trim($version), trim(VERSION), '<' )){
					$this->redirect("/install/upgrade");
					return FALSE;
				}else{
					$up_version = $this->getSession('up_version');
					if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version)) {
						$up_version = $this->_getUpdateVersion();
						$this->setSession('up_version',$up_version);
					}
					if(version_compare(trim(VERSION), trim($up_version), '<' )){
						$data = array(
							'url'=>$this->github_url,
							'up_version'=>$up_version,
							'zip'=>"https://github.com/zfaka-plus/zfaka/archive/refs/tags/{$up_version}.zip"
						);
						$this->getView()->assign($data);
					}else{
						$this->redirect('/'.ADMIN_DIR);
						return FALSE;
					}
				}
			}
		}else{
			$this->redirect("/install/");
			return FALSE;
		}
    }

	public function getremotefileAction()
	{
        if ($this->AdminUser==FALSE OR empty($this->AdminUser['id'])) {
            Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }

		$method = $this->getPost('method',false);
		if (!is_string($method) || $method !== 'download') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$up_version = $this->getSession('up_version');
		if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version)) {
			$up_version = $this->_getUpdateVersion();
			$this->setSession('up_version',$up_version);
		}
		if (!preg_match('/^\d+\.\d+\.\d+$/', (string)$up_version)) {
			Helper::response(array('code' => 1000, 'msg' => '版本号不合法'));
		}
		if (!version_compare(VERSION, $up_version, '<')) {
			Helper::response(array('code' => 1000, 'msg' => '没有可升级的版本包'));
		}

		$zipFile = rtrim(TEMP_PATH, '/\\') . '/zfaka_upgrade_' . $up_version . '.zip';
		@unlink($zipFile);

		$urls = array(
			"https://github.com/zfaka-plus/zfaka/archive/refs/tags/{$up_version}.zip",
			"https://github.com/zfaka-plus/zfaka/archive/refs/tags/v{$up_version}.zip",
		);

		$downOk = false;
		foreach ($urls as $url) {
			if ($this->_download($url, $zipFile)) {
				$downOk = true;
				break;
			}
		}
		if (!$downOk) {
			@unlink($zipFile);
			Helper::response(array('code' => 1000, 'msg' => '升级包下载失败或校验未通过'));
		}

		$extractDir = rtrim(TEMP_PATH, '/\\') . '/upgrade_extract_' . $up_version . '_' . bin2hex(random_bytes(4));
		$ok = false;
		$errMsg = '解压升级包失败';
		try {
			if (!is_dir($extractDir) && !@mkdir($extractDir, 0755, true)) {
				throw new \RuntimeException('无法创建临时解压目录');
			}
			if (!$this->_unzip($zipFile, $extractDir)) {
				throw new \RuntimeException('升级包校验失败或解压失败');
			}

			$srcRoot = $this->findExtractRoot($extractDir);
			if ($srcRoot === '') {
				throw new \RuntimeException('未找到有效的升级包目录');
			}

			$ok = $this->copyWhitelisted($srcRoot, APP_PATH);
			if (!$ok) {
				$errMsg = '覆盖升级文件失败，请检查目录写权限';
			}
		} catch (\Throwable $e) {
			$ok = false;
			$errMsg = $e->getMessage();
		} finally {
			@unlink($zipFile);
			$this->removeDirSafe($extractDir);
		}

		if (!$ok) {
			Helper::response(array('code' => 1000, 'msg' => $errMsg));
		}

		$this->setSession('up_version', '');
		Helper::response(array('code' => 1, 'msg' => 'ok'));
	}

	private function _getUpdateVersion()
	{
		$version = VERSION;
		try{
			$version_json = $this->_get_url_contents($this->github_url);
			if (is_string($version_json) && $version_json !== '') {
				$releases = json_decode($version_json, true);
				if (is_array($releases)) {
					foreach ($releases as $rel) {
						if (!is_array($rel) || empty($rel['tag_name']) || !is_string($rel['tag_name'])) {
							continue;
						}
						if (!empty($rel['draft'])) {
							continue;
						}
						if (preg_match('/^[vV]?(\d+\.\d+\.\d+)$/', trim($rel['tag_name']), $m)) {
							$version = $m[1];
							break;
						}
					}
				}
			}
		} catch (\Throwable $e) {
			$version = VERSION;
		}
		if (!is_string($version) || !preg_match('/^\d+\.\d+\.\d+$/', $version)) {
			$version = VERSION;
		}
		return $version;
	}

	private function _get_url_contents($url,$params='')
	{
		if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
			return false;
		}
		if (strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
			return false;
		}
		if(is_array($params) AND !empty($params)){
			$url .= (strpos($url, '?') !== false ? '&' : '?') . http_build_query($params);
		}

		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_HEADER, 0);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
		if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
			curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
			curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
		}
		curl_setopt($ch, CURLOPT_USERAGENT, 'ZFAKA-Updater/' . VERSION);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/vnd.github+json', 'Accept-Language: zh-CN,zh;q=0.8'));
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
		$html = curl_exec($ch);
		$errno = curl_errno($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($errno !== 0 || !is_string($html) || $code < 200 || $code >= 300) {
			return false;
		}
		return $html;
	}

	private function _download($url, $saveFile)
	{
		if (!is_string($url) || strpos($url, 'https://github.com/') !== 0) {
			return false;
		}
		$dir = dirname($saveFile);
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}

		$fp = @fopen($saveFile, 'wb');
		if (!$fp) {
			return false;
		}

		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_FILE, $fp);
		curl_setopt($ch, CURLOPT_HEADER, 0);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
		curl_setopt($ch, CURLOPT_TIMEOUT, 120);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
		if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
			curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
			curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
		}
		curl_setopt($ch, CURLOPT_USERAGENT, 'ZFAKA-Updater/' . VERSION);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
		$result = curl_exec($ch);
		$errno = curl_errno($ch);
		$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		fclose($fp);

		if (!$result || $errno !== 0 || $httpCode !== 200) {
			@unlink($saveFile);
			return false;
		}
		clearstatcache(true, $saveFile);
		if (!is_file($saveFile) || filesize($saveFile) <= 10240) {
			@unlink($saveFile);
			return false;
		}
		return true;
	}

	private function _unzip($file, $folder)
	{
		if (!is_string($file) || !is_file($file) || !is_dir($folder)) {
			return false;
		}
		$zip = new ZipArchive();
		if ($zip->open($file) !== true) {
			return false;
		}
		if ($zip->numFiles <= 0 || $zip->numFiles > 100000) {
			$zip->close();
			return false;
		}
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = $zip->getNameIndex($i);
			if (!is_string($name) || $name === '' || strpos($name, "\0") !== false) {
				$zip->close();
				return false;
			}
			$norm = str_replace('\\', '/', $name);
			if (preg_match('#(^|/)\.\.(/|$)#', $norm)
				|| strpos($name, '/') === 0
				|| strpos($name, '\\') === 0
				|| strpos($name, ':') !== false) {
				$zip->close();
				return false;
			}
		}
		$ok = $zip->extractTo($folder);
		$zip->close();
		return (bool)$ok;
	}

	private function findExtractRoot($extractDir)
	{
		$baseReal = realpath($extractDir);
		if ($baseReal === false) {
			return '';
		}
		$dirs = glob(rtrim($extractDir, '/\\') . '/zfaka-*', GLOB_ONLYDIR);
		if (is_array($dirs)) {
			foreach ($dirs as $d) {
				if (!is_dir($d) || is_link($d)) {
					continue;
				}
				$real = realpath($d);
				if ($real === false || strpos($real, $baseReal . DIRECTORY_SEPARATOR) !== 0) {
					continue;
				}
				if (is_dir($real . '/application')) {
					return $real;
				}
			}
		}
		return '';
	}

	private function copyWhitelisted($srcRoot, $dstRoot)
	{
		$allowDirs = array('application', 'public', 'templates', 'vendor', 'install');
		$allowFiles = array('composer.json');

		foreach ($allowFiles as $f) {
			$s = rtrim($srcRoot, '/\\') . '/' . $f;
			$d = rtrim($dstRoot, '/\\') . '/' . $f;
			if (is_file($s) && !is_link($s)) {
				if (!@copy($s, $d)) {
					return false;
				}
				@chmod($d, 0644);
			}
		}
		foreach ($allowDirs as $dir) {
			$s = rtrim($srcRoot, '/\\') . '/' . $dir;
			$d = rtrim($dstRoot, '/\\') . '/' . $dir;
			if (is_dir($s) && !is_link($s)) {
				if (!$this->copyDirSafe($s, $d, $dir)) {
					return false;
				}
			}
		}
		return true;
	}

	private function copyDirSafe($src, $dst, $rel = '')
	{
		if (!is_dir($src) || is_link($src)) {
			return false;
		}
		if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
			return false;
		}
		$items = scandir($src);
		if (!is_array($items)) {
			return false;
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..' || $item === '.git') {
				continue;
			}
			$relItem = $rel === '' ? $item : $rel . '/' . $item;
			$relLower = strtolower($relItem);
			if ($relLower === 'conf/application.ini' || $relLower === 'install/install.lock') {
				continue;
			}
			$s = $src . '/' . $item;
			$d = $dst . '/' . $item;
			if (is_link($s)) {
				continue;
			}
			if (is_dir($s)) {
				if (!$this->copyDirSafe($s, $d, $relItem)) {
					return false;
				}
			} else if (is_file($s)) {
				if (!@copy($s, $d)) {
					return false;
				}
				@chmod($d, 0644);
			}
		}
		return true;
	}

	private function removeDirSafe($dir)
	{
		if (!is_string($dir) || $dir === '' || is_link($dir) || !is_dir($dir)) {
			return;
		}
		$items = scandir($dir);
		if (is_array($items)) {
			foreach ($items as $item) {
				if ($item === '.' || $item === '..') {
					continue;
				}
				$p = $dir . '/' . $item;
				if (is_link($p) || is_file($p)) {
					@unlink($p);
				} elseif (is_dir($p)) {
					$this->removeDirSafe($p);
				}
			}
		}
		@rmdir($dir);
	}
}
