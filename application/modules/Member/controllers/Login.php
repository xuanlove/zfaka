<?php

/*
 * 功能：会员中心－登录类
 * Author:资料空白
 * Date:20180528
 */

class LoginController extends MemberBasicController
{
	private $m_user;
	private $m_user_login_logs;
	
    public function init()
    {
        parent::init();
		$this->m_user = $this->load('user');
		$this->m_user_login_logs = $this->load('user_login_logs');
    }

    public function indexAction()
    {
        if (false != $this->login AND $this->userid) {
            $this->redirect("/member/");
            return FALSE;
        }
		if (empty($this->config['loginswitch']) || (int)$this->config['loginswitch'] < 1) {
            $this->redirect("/product/");
            return FALSE;
		}
		$data = array();
		$data['title'] = "登录";
        $this->getView()->assign($data);
    }

	public function ajaxAction()
	{
		if (empty($this->config['loginswitch']) || (int)$this->config['loginswitch'] < 1) {
			Helper::response(array('code' => 1000, 'msg' => '本系统关闭登录功能'));
		}

		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$emailRaw = $this->getPost('email', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
		$password = $this->getPost('password', false);

		if ($email === '' || !is_string($password) || $password === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!isEmail($email)) {
			Helper::response(array('code' => 1003, 'msg' => '邮箱账户有误!'));
		}

		if ($this->isRateLimited('member_login', 10, 600, $email) || $this->isRateLimited('member_login_ip', 30, 600)) {
			Helper::response(array('code' => 1005, 'msg' => '登录失败次数过多，请10分钟后再试'));
		}

		if (isset($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0) {
			if (!$this->checkCaptcha('login')) {
				Helper::response(array('code' => 1004, 'msg' => '图形验证码错误'));
			}
		}

		$checkUser = $this->m_user->checkLogin($email, $password);
		if (is_array($checkUser) && !empty($checkUser)) {
			$this->resetRateLimit('member_login', $email);
			$m = array(
				'userid' => (int)$checkUser['id'],
				'ip' => substr((string)getClientIP(), 0, 45),
				'addtime' => time()
			);
			$logResult = $this->m_user_login_logs->Insert($m);
			if ($logResult === false) {
				error_log('Member login log insert failed for userid ' . (int)$checkUser['id']);
			}
			$data = array('code' => 1, 'msg' => 'success');
		} else {
			$this->hitRateLimit('member_login', 600, $email);
			$this->hitRateLimit('member_login_ip', 600);
			$data = array('code' => 1002, 'msg' => '账户密码错误');
		}
		Helper::response($data);
	}

}
