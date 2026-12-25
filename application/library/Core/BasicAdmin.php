<?php
/**
 * File: BasicAdmin.php
 * Admin base controller with session-bound CSRF and global session invalidation on credential change.
 */
class AdminBasicController extends BasicController
{
	protected $AdminUser = array();
	protected $csrfSessionKey = 'csrf_token_admin';

	public function init() {
		parent::init();
		$sysvars = $data = array();
		$data['config'] = $this->config = $this->load('config')->getConfig();
		$sysvars['isHttps'] = $this->isHttps = isHttps();
		$sysvars['isAjax'] = $this->isAjax = isAjax();
		$sysvars['isGet'] = $this->isGet = isGet();
		$sysvars['isPost'] = $this->isPost = isPost();
		$sysvars['currentUrl'] = stripHTML(str_replace('//', '/', isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'));
		$data['sysvars'] = $sysvars;

		$AdminUser = $this->getSession('AdminUser');
		if (is_array($AdminUser) && !empty($AdminUser) && !empty($AdminUser['id']) && isset($AdminUser['expiretime']) && $AdminUser['expiretime'] > time()) {
			// 校验密码哈希版本：修改密码后其它已登录会话立即失效
			$pwdHash = $this->load('admin_user')->SelectFieldByID('password', (int)$AdminUser['id']);
			$expectedVer = is_string($pwdHash) ? substr(md5($pwdHash), 0, 16) : '';
			if (empty($AdminUser['auth_ver']) || !hash_equals($expectedVer, (string)$AdminUser['auth_ver'])) {
				$this->unsetSession('AdminUser');
				$this->AdminUser = array();
				$data['AdminUser'] = array();
			} else {
				$AdminUser['expiretime'] = time() + 15 * 60;
				$this->setSession('AdminUser', $AdminUser);
				$data['AdminUser'] = $this->AdminUser = $AdminUser;
			}
		} else {
			$this->unsetSession('AdminUser');
			$this->AdminUser = array();
		}
		$data['csrf_token'] = $this->createCsrfToken();
		$this->getView()->assign($data);
	}

	public function show_message($code = '', $msg = '', $url = '/') {
		$this->forward('Index', 'Showmsg', 'index', array('code' => $code, 'msg' => $msg, 'url' => $url));
		return FALSE;
	}

	public function checkLogin() {
		if (!empty($this->AdminUser['id'])) {
			return true;
		}
		jsRedirect('/' . ADMIN_DIR . '/login');
		return false;
	}

	public function setLogin($AdminUser) {
		$m_admin_user = $this->load('admin_user');
		$m_admin_login_log = $this->load('admin_login_log');

		$pwdHash = $m_admin_user->SelectFieldByID('password', (int)$AdminUser['id']);
		unset($AdminUser['secret'], $AdminUser['password'], $AdminUser['status']);

		$this->regenerateSessionId();
		$AdminUser['auth_ver'] = substr(md5((string)$pwdHash), 0, 16);
		$AdminUser['expiretime'] = time() + 15 * 60;
		Yaf\Session::getInstance()->__set('AdminUser', $AdminUser);
		$this->AdminUser = $AdminUser;
		$m_admin_login_log->logLogin($AdminUser['id']);
		return TRUE;
	}
}
