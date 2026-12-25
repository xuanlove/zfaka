<?php

/*
 * 功能：后台中心－登录类
 * Author:资料空白
 * Date:20180528
 */

class LoginController extends AdminBasicController
{
	private $m_admin_user;

    public function init()
    {
        parent::init();
		$this->m_admin_user = Helper::load('admin_user');
    }

    public function indexAction()
    {
		if(file_exists(INSTALL_LOCK)){
			if ($this->AdminUser) {
				$this->redirect('/'.ADMIN_DIR);
				return FALSE;
			}
			$data = array();
			$this->getView()->assign($data);
		}else{
			$this->redirect("/install/");
			return FALSE;
		}
    }

	public function ajaxAction()
	{
		$emailRaw = $this->getPost('email', false);
		$password = $this->getPost('password', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';

		if ($this->isRateLimited('admin_login', 10, 600) || ($email !== '' && $this->isRateLimited('admin_login', 10, 600, $email))) {
			Helper::response(array('code' => 1005, 'msg' => '登录失败次数过多，请10分钟后再试'));
		}

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if ($email === '' || !is_string($password) || $password === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		if (!isEmail($email)) {
			$this->hitRateLimit('admin_login', 600);
			Helper::response(array('code' => 1003, 'msg' => '邮箱账户有误!'));
		}

		if (isset($this->config['adminyzmswitch']) AND $this->config['adminyzmswitch'] > 0) {
			if (!$this->checkCaptcha('adminlogin')) {
				$this->hitRateLimit('admin_login', 600);
				Helper::response(array('code' => 1004, 'msg' => '图形验证码错误'));
			}
		}

		$resultAdminUser = $this->m_admin_user->checkLogin($email, $password);
		if ($resultAdminUser) {
			$this->resetRateLimit('admin_login');
			$this->resetRateLimit('admin_login', $email);
			$this->setLogin($resultAdminUser);
			$data = array('code' => 1, 'msg' => 'success');
		} else {
			$this->hitRateLimit('admin_login', 600);
			$this->hitRateLimit('admin_login', 600, $email);
			$data = array('code' => 1002, 'msg' => '账户密码错误');
		}
		Helper::response($data);
	}

}
