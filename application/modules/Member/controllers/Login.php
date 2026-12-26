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
			$data = array('code' => 1000, 'msg' => '本系统关闭登录功能');
			return Helper::response($data);
		}
		$emailRaw = $this->getPost('email', false);
		$password = $this->getPost('password', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($emailRaw) || !is_string($password) || !is_string($csrf_token) || $emailRaw === '' || $password === '' || $csrf_token === '') {
			$data = array('code' => 1000, 'msg' => '丢失参数');
			return Helper::response($data);
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			$data = array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!');
			return Helper::response($data);
		}

		$email = strtolower(trim($emailRaw));
		if (!isEmail($email)) {
			$data = array('code' => 1003, 'msg' => '邮箱账户有误!');
			return Helper::response($data);
		}
		if (strpos($password, "\0") !== false) {
			$data = array('code' => 1002, 'msg' => '账户密码错误');
			return Helper::response($data);
		}

		if ($this->isRateLimited('member_login', 10, 600, $email) || $this->isRateLimited('member_login_ip', 30, 600)) {
			$data = array('code' => 1005, 'msg' => '登录尝试过于频繁，请稍后再试');
			return Helper::response($data);
		}

		if (!empty($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0) {
			if (!$this->checkCaptcha('login')) {
				$this->hitRateLimit('member_login', 600, $email);
				$this->hitRateLimit('member_login_ip', 600);
				$data = array('code' => 1004, 'msg' => '图形验证码错误或已失效');
				return Helper::response($data);
			}
		}

		$checkUser = $this->m_user->checkLogin($email, $password);
		if ($checkUser) {
			$this->resetRateLimit('member_login', $email);
			try {
				$m = array('userid' => (int)$checkUser['id'], 'ip' => substr((string)getClientIP(), 0, 45), 'addtime' => time());
				$this->m_user_login_logs->Insert($m);
			} catch (\Exception $e) {
				if (function_exists('log_message')) {
					log_message('error', 'Member login log insert failed: ' . $e->getMessage());
				}
			}
			$data = array('code' => 1, 'msg' => 'success');
		} else {
			$this->hitRateLimit('member_login', 600, $email);
			$this->hitRateLimit('member_login_ip', 600);
			$data = array('code' => 1002, 'msg' => '账户密码错误');
		}
		return Helper::response($data);
	}
	
}
