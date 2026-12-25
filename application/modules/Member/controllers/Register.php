<?php

/*
 * 功能：会员中心－注册类
 * Author:资料空白
 * Date:20180528
 */

class RegisterController extends MemberBasicController
{

    private $m_user;

    public function init()
    {
        parent::init();
        $this->m_user = $this->load('user');
    }

    public function indexAction()
    {
        if (false != $this->login AND false != $this->userid) {
            $this->redirect("/member/");
            return FALSE;
        }
		if (empty($this->config['registerswitch']) || (int)$this->config['registerswitch'] < 1) {
            $this->redirect("/product/");
            return FALSE;
		}
		
		$data = array();
		$data['title'] = "注册";
        $this->getView()->assign($data);
    }

	public function ajaxAction()
	{
		if (empty($this->config['registerswitch']) || (int)$this->config['registerswitch'] < 1) {
			Helper::response(array('code' => 1000, 'msg' => '本系统关闭注册功能'));
		}

		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$emailRaw = $this->getPost('email', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
		$password = $this->getPost('password', false);
		$nicknameRaw = $this->getPost('nickname', false);

		if (!isEmail($email)) {
			Helper::response(array('code' => 1003, 'msg' => '邮箱账户有误!'));
		}
		if (!is_string($password) || strlen($password) < 6 || strlen($password) > 72) {
			Helper::response(array('code' => 1003, 'msg' => '密码长度须为6到72位'));
		}
		$nickname = is_string($nicknameRaw) ? mb_substr(trim(strip_tags($nicknameRaw)), 0, 30, 'UTF-8') : '';
		if ($nickname === '') {
			Helper::response(array('code' => 1006, 'msg' => '昵称不能为空'));
		}

		if (isset($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0) {
			if (!$this->checkCaptcha('register')) {
				Helper::response(array('code' => 1004, 'msg' => '图形验证码错误'));
			}
		}

		if ($this->isRateLimited('register_ip', 10, 3600)) {
			Helper::response(array('code' => 1006, 'msg' => '注册过于频繁，请稍后再试'));
		}
		$this->hitRateLimit('register_ip', 3600);

		$failData = array('code' => 1002, 'msg' => '该邮箱无法完成注册，如已注册请直接登录');
		$checkEmailUser = $this->m_user->checkEmail($email);
		if (!empty($checkEmailUser)) {
			Helper::response($failData);
		}

		$newUser = $this->m_user->newRegister(array('email' => $email, 'password' => $password, 'nickname' => $nickname));
		if ($newUser) {
			Helper::response(array('code' => 1, 'msg' => 'success'));
		}
		Helper::response($failData);
	}

}
