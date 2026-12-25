<?php

/*
 * 功能：后台中心－基础设置
 * Author:资料空白
 * Date:20180509
 */

class ProfilesController extends AdminBasicController
{
    private $m_admin_user;

	public function init()
    {
        parent::init();
		$this->m_admin_user = $this->load('admin_user');
    }

    public function indexAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
        $this->getView()->assign($data);
    }


	public function passwordAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
        $this->getView()->assign($data);
	}

	public function emailajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$emailRaw = $this->getPost('email', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
		$oldpassword = $this->getPost('oldpassword', false);
		if (!is_string($oldpassword) || $oldpassword === '') {
			$oldpassword = $this->getPost('password', false);
		}

		$data = array();

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if ($email === '' || !isEmail($email)) {
			Helper::response(array('code' => 1000, 'msg' => '邮箱格式不正确'));
		}
		if (!is_string($oldpassword) || $oldpassword === '') {
			Helper::response(array('code' => 1000, 'msg' => '请输入当前密码'));
		}

		$adminId = (int)$this->AdminUser['id'];
		$currentEmail = strtolower((string)$this->AdminUser['email']);

		if ($email === $currentEmail) {
			Helper::response(array('code' => 1001, 'msg' => '您没有进行任何有效的修改'));
		}

		$check = $this->m_admin_user->checkLogin($this->AdminUser['email'], $oldpassword);
		if (!$check) {
			Helper::response(array('code' => 1003, 'msg' => '当前密码不正确'));
		}

		$exists = $this->m_admin_user->Where('LOWER(email) = ?', array($email))->Where('id <> ?', array($adminId))->SelectOne();
		if (is_array($exists) && !empty($exists)) {
			Helper::response(array('code' => 1002, 'msg' => '该邮箱已被使用'));
		}

		$m = array('email' => $email, 'updatetime' => time());
		$u = $this->m_admin_user->Where(array('id' => $adminId))->UpdateOne($m);
		if ($u !== FALSE) {
			$this->unsetSession('AdminUser');
			$data = array('code' => 1, 'msg' => '修改邮箱成功，请重新登录');
		} else {
			$data = array('code' => 1004, 'msg' => '数据更新异常');
		}
		Helper::response($data);
	}

	public function passwordajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$password = $this->getPost('password',false);
		$oldpassword = $this->getPost('oldpassword',false);

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if (!is_string($password) || !is_string($oldpassword) || $password === '' || $oldpassword === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		if ($oldpassword !== $password) {
			$len = strlen($password);
			if ($len < 6 || $len > 72) {
				$data = array('code' => 1002, 'msg' => '密码长度须为6到72位');
			} else {
				$check = $this->m_admin_user->checkLogin($this->AdminUser['email'], $oldpassword);
				if ($check) {
					$update = $this->m_admin_user->changePWD($this->AdminUser['id'], $password);
					if ($update) {
						$this->unsetSession('AdminUser');
						$this->AdminUser = array();
						$data = array('code' => 1, 'msg' => '修改密码成功，请重新登录');
					} else {
						$data = array('code' => 1004, 'msg' => '数据更新异常');
					}
				} else {
					$data = array('code' => 1003, 'msg' => '原始密码不正确');
				}
			}
		} else {
			$data = array('code' => 1001, 'msg' => '新旧密码不能相同');
		}
		Helper::response($data);
	}

}
