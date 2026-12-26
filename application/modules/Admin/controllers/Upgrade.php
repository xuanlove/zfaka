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

	public function init()
	{
		parent::init();
	}

	public function indexAction()
	{
		if (file_exists(INSTALL_LOCK)) {
			if (empty($this->AdminUser['id'])) {
				$this->redirect('/'.ADMIN_DIR."/login");
				return FALSE;
			}
			$version = @file_get_contents(INSTALL_LOCK);
			$version = is_string($version) ? str_replace(array("\r", "\n", "\t"), "", $version) : '1.0.0';
			$version = strlen(trim($version)) > 0 ? trim($version) : '1.0.0';
			if (version_compare($version, trim(VERSION), '<')) {
				$this->redirect("/install/upgrade");
				return FALSE;
			}

			$up_version = $this->getSession('up_version');
			if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version)) {
				$up_version = $this->_getUpdateVersion();
				$this->setSession('up_version', $up_version);
			}
			if (preg_match('/^\d+\.\d+\.\d+$/', $up_version) && version_compare(trim(VERSION), trim($up_version), '<')) {
				$data = array(
					'url'=>$this->github_url,
					'up_version'=>$up_version,
					'zip'=>"https://github.com/zfaka-plus/zfaka/archive/refs/tags/{$up_version}.zip",
				);
				$this->getView()->assign($data);
			} else {
				$this->redirect('/'.ADMIN_DIR);
				return FALSE;
			}
		} else {
			$this->redirect("/install/");
			return FALSE;
		}
	}

	public function getremotefileAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$method = $this->getPost('method', false);
		if (!is_string($method) || $method !== 'download') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$up_version = $this->getSession('up_version');
		if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version)) {
			$up_version = $this->_getUpdateVersion();
			$this->setSession('up_version', $up_version);
		}
		if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version) || !version_compare(VERSION, $up_version, '<')) {
			Helper::response(array('code' => 1000, 'msg' => '没有可升级的版本或版本号不合法'));
		}

		$tempBase = rtrim(TEMP_PATH, '/\\');
		if (!is_dir($tempBase) && !@mkdir($tempBase, 0755, true) && !is_dir($tempBase)) {
			Helper::response(array('code' => 1000, 'msg' => '临时目录不可用'));
		}
		$zipFile = $tempBase . '/zfaka_upgrade_' . $up_version . '.zip';
		$extractDir = $tempBase . '/upgrade_extract_' . $up_version . '_' . bin2hex(random_bytes(4));

		$urls = array(
			"https://github.com/zfaka-plus/zfaka/archive/refs/tags/{$up_version}.zip",
			"https://github.com/zfaka-plus/zfaka/archive/refs/tags/v{$up_version}.zip",
		);

		$response = array('code' => 1000, 'msg' => '升级失败');
		try {
			$downloaded = false;
			foreach ($urls as $url) {
				if ($this->_download($url, $zipFile)) {
					$downloaded = true;
					break;
				}
			}
			if (!$downloaded || !is_file($zipFile) || (int)filesize($zipFile) <= 10240) {
				throw new \RuntimeException('下载失败或升级包不完整');
			}

			$zip = new ZipArchive();
			if ($zip->open($zipFile) !== true) {
				throw new \RuntimeException('升级包不是有效的 ZIP 文件');
			}
			$zip->close();

			if (!@mkdir($extractDir, 0755, true) && !is_dir($extractDir)) {
				throw new \RuntimeException('无法创建临时解压目录');
			}
			if (!$this->_unzip($zipFile, $extractDir)) {
				throw new \RuntimeException('升级包解压失败或包含非法路径');
			}

			$srcRoot = $this->findExtractedRoot($extractDir, $up_version);
			if ($srcRoot === false) {
				throw new \RuntimeException('未找到有效的升级包目录');
			}

			$whitelist = array('application', 'public', 'templates', 'vendor', 'install', 'composer.json');
			if (!is_dir($srcRoot . '/application') || !is_dir($srcRoot . '/install')) {
				throw new \RuntimeException('升级包目录结构不完整');
			}
			foreach ($whitelist as $name) {
				$src = $srcRoot . '/' . $name;
				if (!file_exists($src) || is_link($src)) {
					continue;
				}
				$dst = rtrim(APP_PATH, '/\\') . '/' . $name;
				if (!$this->copyDirSafe($src, $dst, $name)) {
					throw new \RuntimeException('复制文件失败：' . $name);
				}
			}

			$response = array('code' => 1, 'msg' => '升级文件已更新，请继续进行数据库升级');
		} catch (\Throwable $e) {
			$response = array('code' => 1000, 'msg' => '升级失败：' . $e->getMessage());
		} finally {
			if (is_dir($extractDir)) {
				$this->removeExtractDir($extractDir, $tempBase);
			}
			if (is_file($zipFile)) {
				@unlink($zipFile);
			}
		}
		Helper::response($response);
	}

	private function _getUpdateVersion()
	{
		$version = VERSION;
		try {
			$versionJson = $this->_get_url_contents($this->github_url);
			if (!is_string($versionJson) || $versionJson === '') {
				return $version;
			}
			$releases = json_decode($versionJson, true);
			if (!is_array($releases)) {
				return $version;
			}
			$count = 0;
			foreach ($releases as $release) {
				if (++$count > 20) break;
				if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
					continue;
				}
				$tag = isset($release['tag_name']) && is_string($release['tag_name']) ? trim($release['tag_name']) : '';
				if (preg_match('/^[vV]?(\d+\.\d+\.\d+)$/', $tag, $m)) {
					return $m[1];
				}
			}
		} catch (\Throwable $e) {
			return $version;
		}
		return $version;
	}

	private function _get_url_contents($url, $params = '')
	{
		if (!is_string($url) || stripos($url, 'https://') !== 0) {
			return false;
		}
		if (is_array($params) && !empty($params)) {
			$url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($params, '', '&');
		}

		$ch = curl_init();
		if (!$ch) {
			return false;
		}
		$opts = array(
			CURLOPT_URL => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER => 0,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_USERAGENT => 'ZFAKA-Upgrade/' . VERSION,
			CURLOPT_HTTPHEADER => array('Accept: application/vnd.github+json', 'Accept-Language: zh-CN,zh;q=0.8,en;q=0.5'),
		);
		if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
			$opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
			$opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
		}
		curl_setopt_array($ch, $opts);
		$html = curl_exec($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		if (PHP_VERSION_ID < 80500) {
			curl_close($ch);
		}
		if (!is_string($html) || $status !== 200) {
			return false;
		}
		return $html;
	}

	private function _download($url, $target = '')
	{
		if (!is_string($url) || stripos($url, 'https://') !== 0 || $target === '' || !is_string($target)) {
			return false;
		}
		if (is_dir($target) || substr($target, -1) === '/' || substr($target, -1) === '\\') {
			$target = rtrim($target, '/\\') . '/zfaka_upgrade_download.zip';
		}
		$dir = dirname($target);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			return false;
		}
		$partFile = $target . '.part';
		$fp = @fopen($partFile, 'wb');
		if (!$fp) {
			return false;
		}

		$ch = curl_init();
		if (!$ch) {
			fclose($fp);
			@unlink($partFile);
			return false;
		}
		$opts = array(
			CURLOPT_URL => $url,
			CURLOPT_FILE => $fp,
			CURLOPT_HEADER => 0,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 120,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 5,
			CURLOPT_USERAGENT => 'ZFAKA-Upgrade/' . VERSION,
		);
		if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
			$opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
			$opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
		}
		curl_setopt_array($ch, $opts);
		$ok = curl_exec($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		if (PHP_VERSION_ID < 80500) {
			curl_close($ch);
		}
		fclose($fp);

		if ($ok === false || $status !== 200 || !is_file($partFile) || (int)filesize($partFile) <= 10240) {
			@unlink($partFile);
			return false;
		}
		@unlink($target);
		if (!@rename($partFile, $target)) {
			@unlink($partFile);
			return false;
		}
		return is_file($target) && (int)filesize($target) > 10240;
	}

	private function _unzip($file = '1.1.4.zip', $folder = "")
	{
		if (!is_string($file) || !is_file($file) || !is_string($folder) || $folder === '') {
			return false;
		}
		if (!is_dir($folder) && !@mkdir($folder, 0755, true) && !is_dir($folder)) {
			return false;
		}
		$zip = new ZipArchive();
		if ($zip->open($file) !== true) {
			return false;
		}

		$numFiles = (int)$zip->numFiles;
		$totalUncompressed = 0;
		for ($i = 0; $i < $numFiles; $i++) {
			$name = $zip->getNameIndex($i);
			if (!is_string($name) || $name === '' || strpos($name, "\0") !== false) {
				$zip->close();
				return false;
			}
			if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $name)) {
				$zip->close();
				return false;
			}
			if ($name[0] === '/' || $name[0] === '\\' || strpos($name, ':') !== false) {
				$zip->close();
				return false;
			}
			$opsys = 0;
			$attr = 0;
			if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
				if ((($attr >> 16) & 0170000) === 0120000) {
					$zip->close();
					return false;
				}
			}
			$stat = $zip->statIndex($i);
			if (is_array($stat) && isset($stat['size'])) {
				$totalUncompressed += (int)$stat['size'];
				if ($totalUncompressed > 1024 * 1024 * 1024) {
					$zip->close();
					return false;
				}
			}
		}

		$ok = $zip->extractTo($folder);
		$zip->close();
		return (bool)$ok;
	}

	private function copyDirSafe($src, $dst, $rel = '')
	{
		$rel = str_replace('\\', '/', (string)$rel);
		if ($rel === '.git' || strpos($rel, '.git/') === 0 || substr($rel, -5) === '/.git' || strpos($rel, '/.git/') !== false) {
			return true;
		}
		if (in_array($rel, array('conf/application.ini', 'install/install.lock'), true)) {
			return true;
		}
		if (is_link($src)) {
			return true;
		}

		if (is_dir($src)) {
			if (is_link($dst)) {
				return false;
			}
			if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
				return false;
			}
			$entries = @scandir($src);
			if (!is_array($entries)) {
				return false;
			}
			foreach ($entries as $entry) {
				if ($entry === '.' || $entry === '..' || $entry === '.git') {
					continue;
				}
				$childRel = $rel === '' ? $entry : $rel . '/' . $entry;
				if (!$this->copyDirSafe($src . '/' . $entry, $dst . '/' . $entry, $childRel)) {
					return false;
				}
			}
			return true;
		}

		if (is_file($src)) {
			if (is_link($dst)) {
				return false;
			}
			$parent = dirname($dst);
			if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
				return false;
			}
			return @copy($src, $dst);
		}

		return false;
	}

	private function findExtractedRoot($extractDir, $up_version)
	{
		$entries = @scandir($extractDir);
		if (!is_array($entries)) {
			return false;
		}
		$candidates = array();
		foreach ($entries as $entry) {
			if ($entry === '.' || $entry === '..') continue;
			if (!preg_match('/^zfaka-[A-Za-z0-9._-]+$/', $entry)) continue;
			$full = $extractDir . '/' . $entry;
			if (is_link($full) || !is_dir($full)) continue;
			$candidates[] = $full;
		}
		if (empty($candidates)) {
			return false;
		}
		foreach (array('zfaka-' . $up_version, 'zfaka-v' . $up_version) as $preferred) {
			$p = $extractDir . '/' . $preferred;
			if (is_dir($p) && !is_link($p)) {
				$candidates = array($p);
				break;
			}
		}
		$realRoot = realpath($candidates[0]);
		$realExtract = realpath($extractDir);
		if ($realRoot === false || $realExtract === false || strpos($realRoot, $realExtract . DIRECTORY_SEPARATOR) !== 0) {
			return false;
		}
		return $realRoot;
	}

	private function removeExtractDir($dir, $tempBase)
	{
		$realDir = realpath($dir);
		$realTemp = realpath($tempBase);
		if ($realDir === false || $realTemp === false || strpos($realDir, $realTemp . DIRECTORY_SEPARATOR) !== 0) {
			return;
		}
		if ($realDir === $realTemp) {
			return;
		}
		$this->removeTree($realDir);
	}

	private function removeTree($realDir)
	{
		$items = @scandir($realDir);
		if (!is_array($items)) {
			return;
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') continue;
			$path = $realDir . '/' . $item;
			if (is_link($path) || is_file($path)) {
				@unlink($path);
			} elseif (is_dir($path)) {
				$this->removeTree($path);
			}
		}
		@rmdir($realDir);
	}
}
