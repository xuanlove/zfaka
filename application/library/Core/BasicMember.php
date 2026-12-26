<?php
/**
 * File: BasicMember.php
 * Member base controller.
 */
class MemberBasicController extends BasicController
{
	protected $uinfo = array();
	protected $userid = 0;
	protected $login = FALSE;
	protected $tplBase = '';
	protected $csrfSessionKey = 'csrf_token_member';

	public function init() {
		parent::init();
		$sysvars = $data = array();
		$this->config = $this->load('config')->getConfig();
		if (!isset($this->config['web_name']) || (string)$this->config['web_name'] === '') {
			$this->config['web_name'] = WEB_NAME;
		}
		$data['config'] = $this->config;
		$sysvars['isHttps'] = $this->isHttps = isHttps();
		$sysvars['isAjax'] = $this->isAjax = isAjax();
		$sysvars['isGet'] = $this->isGet = isGet();
		$sysvars['isPost'] = $this->isPost = isPost();
		$sysvars['currentUrl'] = stripHTML(str_replace('//', '/', isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'));
		$sysvars['currentUrlSign'] = md5(URL_KEY . $sysvars['currentUrl']);
		$data['sysvars'] = $sysvars;

		$uinfo = $this->getSession('uinfo');
		if (is_array($uinfo) && !empty($uinfo) && !empty($uinfo['id']) && isset($uinfo['expiretime']) && $uinfo['expiretime'] > time()) {
			$pwdHash = $this->load('user')->SelectFieldByID('password', (int)$uinfo['id']);
			$expectedVer = is_string($pwdHash) ? substr(md5($pwdHash), 0, 16) : '';
			if (!empty($uinfo['auth_ver']) && hash_equals($expectedVer, (string)$uinfo['auth_ver'])) {
				$groupName = $this->load('user_group')->getConfig();
				$uinfo['groupName'] = isset($groupName[$uinfo['groupid']]) ? $groupName[$uinfo['groupid']] : '';
				$uinfo['expiretime'] = time() + 15 * 60;
				$this->setSession('uinfo', $uinfo);
				$data['login'] = $this->login = true;
				$data['uinfo'] = $this->uinfo = $uinfo;
				$this->userid = (int)$uinfo['id'];
			} else {
				$this->unsetSession('uinfo');
				$data['login'] = $this->login = false;
			}
		} else {
			$data['login'] = $this->login = false;
			$this->unsetSession('uinfo');
		}
		$data['csrf_token'] = $this->createCsrfToken();
		$this->getView()->assign($data);
	}

	public function show_message($code = '', $msg = '', $url = '/') {
		$this->forward('Index', 'Showmsg', 'index', array('code' => $code, 'msg' => $msg, 'url' => $url));
		return FALSE;
	}
}
