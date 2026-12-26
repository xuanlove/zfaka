<?php

/*
 * 功能：后台中心－个人资料设置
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
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$this->getView()->assign(array());
	}

	public function passwordAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$this->getView()->assign(array());
	}

	public function profilesajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$emailRaw = $this->getPost('email', false);
		$oldpassword = $this->getPost('oldpassword', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
		if (!isEmail($email) || !is_string($oldpassword) || $oldpassword === '') {
			Helper::response(array('code' => 1000, 'msg' => '邮箱或当前密码格式不正确'));
		}

		$adminId = (int)$this->AdminUser['id'];
		$currentEmail = isset($this->AdminUser['email']) ? (string)$this->AdminUser['email'] : '';
		if (strtolower($currentEmail) === $email) {
			Helper::response(array('code' => 1001, 'msg' => '您没有进行任何有效的修改'));
		}

		$check = $this->m_admin_user->checkLogin($currentEmail, $oldpassword);
		if (!$check) {
			Helper::response(array('code' => 1003, 'msg' => '当前密码不正确'));
		}

		$exists = $this->m_admin_user->Where(array('email'=>$email))->Where('id <> ?', array($adminId))->SelectOne();
		if (is_array($exists) && !empty($exists)) {
			Helper::response(array('code' => 1005, 'msg' => '该邮箱已被其它管理员占用'));
		}

		$u = $this->m_admin_user->UpdateByID(array('email'=>$email), $adminId);
		if ($u !== false && $u > 0) {
			$this->unsetSession('AdminUser');
			Helper::response(array('code' => 1, 'msg' => '邮箱修改成功，请重新登录'));
		}
		Helper::response(array('code' => 1004, 'msg' => '数据更新异常'));
	}

	public function emailajaxAction()
	{
		return $this->profilesajaxAction();
	}

	public function passwordajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$password = $this->getPost('password', false);
		$oldpassword = $this->getPost('oldpassword', false);
		if (!is_string($password) || !is_string($oldpassword) || $oldpassword === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$passLen = strlen($password);
		if ($passLen < 6 || $passLen > 72) {
			Helper::response(array('code' => 1002, 'msg' => '新密码长度必须为 6 到 72 位'));
		}
		if ($oldpassword === $password) {
			Helper::response(array('code' => 1001, 'msg' => '新旧密码不能相同'));
		}

		$check = $this->m_admin_user->checkLogin($this->AdminUser['email'], $oldpassword);
		if (!$check) {
			Helper::response(array('code' => 1003, 'msg' => '原始密码不正确'));
		}

		$update = $this->m_admin_user->changePWD((int)$this->AdminUser['id'], $password);
		if ($update === true) {
			$this->unsetSession('AdminUser');
			Helper::response(array('code' => 1, 'msg' => '修改密码成功，请重新登录'));
		}
		Helper::response(array('code' => 1004, 'msg' => '数据更新异常'));
	}
}
