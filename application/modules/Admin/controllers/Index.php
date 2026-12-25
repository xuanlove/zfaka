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
					//这里要查询待处理的订单
					$data = array();
					$field = array('id','orderid','email','productname','addtime','status','paymoney','number');
					$order = $this->m_order->Field($field)->Where(array('isdelete'=>0))
						->Where('(status = ? OR status = ?)', array(1, 3))
						->Order(array('id'=>'DESC'))->Select();
					$data['order'] = is_array($order) ? $order : array();
					$this->getView()->assign($data);
				}
			}
		}else{
			$this->redirect("/install/");
			return FALSE;
		}
    }

	public function updatecheckajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method',false);
		if(is_string($method) AND $method=='updatecheck'){
			$csrf_token = $this->getPost('csrf_token', false);
			if ($this->VerifyCsrfToken($csrf_token)) {
				$up_version = $this->getSession('up_version');
				if (!is_string($up_version) || !preg_match('/^\d+\.\d+\.\d+$/', $up_version)) {
					$up_version = $this->_getUpdateVersion();
					$this->setSession('up_version',$up_version);
				}
				if(preg_match('/^\d+\.\d+\.\d+$/', (string)$up_version) && version_compare(trim(VERSION), trim($up_version), '<' )){
					$params = array(
						'update'=>1,
						'url'=>$this->github_url,
						'remote_version'=>$up_version,
						'zip'=>"https://github.com/zfaka-plus/zfaka/archive/refs/tags/{$up_version}.zip"
					);
					$data = array('code' => 1, 'msg' => '有更新','data'=>$params);
				}else{
					$params = array('update'=>0,'url'=>$this->github_url,'remote_version'=>$up_version);
					$data = array('code' => 1, 'msg' => '没有更新','data'=>$params);
				}
			} else {
                $data = array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!');
            }
		}else{
			$data = array('code' => 1000, 'msg' => '丢失参数');
		}
		Helper::response($data);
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
}
