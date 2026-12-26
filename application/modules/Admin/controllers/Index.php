<?php

/*
 * 功能：后台中心－首页
 * Author:资料空白
 * Date:20180509
 */

class IndexController extends AdminBasicController
{
	private $github_url = "https://api.github.com/repos/zfaka-plus/zfaka/releases";
	private $remote_version = '';
	private $m_order;

	public function init()
	{
		parent::init();
		$this->m_order = $this->load('order');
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

			$field = array('id', 'orderid', 'email', 'productname', 'addtime', 'status', 'paymoney', 'number');
			$order = $this->m_order->Field($field)->Where(array('isdelete'=>0))
				->Where('(status = ? OR status = ?)', array(1, 3))
				->Order(array('id'=>'DESC'))->Select();
			$this->getView()->assign(array('order' => is_array($order) ? $order : array()));
		} else {
			$this->redirect("/install/");
			return FALSE;
		}
	}

	public function updatecheckajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		$method = $this->getPost('method', false);
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($method) || $method !== 'updatecheck') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$up_version = $this->getSession('up_version');
		if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version)) {
			$up_version = $this->_getUpdateVersion();
			$this->setSession('up_version', $up_version);
		}
		$this->remote_version = is_string($up_version) ? $up_version : VERSION;

		if (preg_match('/^\d+\.\d+\.\d+$/', $this->remote_version) && version_compare(trim(VERSION), trim($this->remote_version), '<')) {
			$params = array(
				'update'=>1,
				'url'=>$this->github_url,
				'zip'=>"https://github.com/zfaka-plus/zfaka/archive/refs/tags/{$this->remote_version}.zip",
				'remote_version'=>$this->remote_version,
			);
			$data = array('code' => 1, 'msg' => '有更新', 'data'=>$params);
		} else {
			$params = array('update'=>0, 'url'=>$this->github_url, 'remote_version'=>$this->remote_version);
			$data = array('code' => 1, 'msg' => '没有更新', 'data'=>$params);
		}
		Helper::response($data);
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
			CURLOPT_USERAGENT => 'ZFAKA-Version-Check/' . VERSION,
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
}
