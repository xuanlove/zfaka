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
			$data = array('code' => 1000, 'msg' => '本系统关闭注册功能');
			return Helper::response($data);
		}
		$emailRaw = $this->getPost('email', false);
		$password = $this->getPost('password', false);
		$nicknameRaw = $this->getPost('nickname', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($emailRaw) || !is_string($password) || !is_string($nicknameRaw) || !is_string($csrf_token) || $emailRaw === '' || $password === '' || $csrf_token === '') {
			$data = array('code' => 1000, 'msg' => '丢失参数');
			return Helper::response($data);
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			$data = array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!');
			return Helper::response($data);
		}

		if ($this->isRateLimited('member_register_ip', 10, 3600)) {
			$data = array('code' => 1006, 'msg' => '注册请求过于频繁，请稍后再试');
			return Helper::response($data);
		}
		$this->hitRateLimit('member_register_ip', 3600);

		$email = strtolower(trim($emailRaw));
		if (!isEmail($email)) {
			$data = array('code' => 1003, 'msg' => '邮箱账户有误!');
			return Helper::response($data);
		}
		if (strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false) {
			$data = array('code' => 1000, 'msg' => '密码长度须为6到72个字符');
			return Helper::response($data);
		}

		$nickname = $this->normalizeUtf8($nicknameRaw);
		$nickname = trim(strip_tags($nickname));
		$nickname = mb_substr($nickname, 0, 30, 'UTF-8');
		if (trim(str_replace('　', '', $nickname)) === '') {
			$data = array('code' => 1000, 'msg' => '昵称不能为空');
			return Helper::response($data);
		}

		if (!empty($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0) {
			if (!$this->checkCaptcha('register')) {
				$data = array('code' => 1004, 'msg' => '图形验证码错误或已失效');
				return Helper::response($data);
			}
		}

		$failData = array('code' => 1002, 'msg' => '该邮箱无法完成注册，如已注册请直接登录');
		$checkEmailUser = $this->m_user->checkEmail($email);
		if (!empty($checkEmailUser)) {
			return Helper::response($failData);
		}

		$m = array('email' => $email, 'password' => $password, 'nickname' => $nickname);
		$newUser = $this->m_user->newRegister($m);
		if ($newUser !== true) {
			return Helper::response($failData);
		}
		$data = array('code' => 1, 'msg' => 'success');
		return Helper::response($data);
	}

	private function normalizeUtf8($str)
	{
		if (!is_string($str) || $str === '') {
			return '';
		}
		if (function_exists('mb_check_encoding') && !mb_check_encoding($str, 'UTF-8')) {
			if (function_exists('iconv')) {
				$converted = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
				if (is_string($converted)) {
					return $converted;
				}
			}
			return mb_convert_encoding($str, 'UTF-8', 'UTF-8');
		}
		return $str;
	}
}
