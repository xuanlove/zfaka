<?php

/*
 * 功能：会员中心－个人中心
 * Author:资料空白
 * Date:20180509
 */

class ProfilesController extends MemberBasicController
{
    private $m_user;
	
	public function init()
    {
        parent::init();
		$this->m_user = $this->load('user');
    }

    public function indexAction()
    {
        if ($this->login == FALSE || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$uinfo = $this->m_user->SelectByID('nickname,email,qq,tag,createtime', $this->userid);
		$defaults = array('nickname' => '', 'email' => '', 'qq' => '', 'tag' => '');
		$data = array();
		$data['uinfo'] = $this->uinfo = array_merge($this->uinfo, $defaults, is_array($uinfo) ? $uinfo : array());
		$data['title'] = "我的资料";
        $this->getView()->assign($data);
    }

	public function profilesajaxAction()
	{
        if ($this->login == FALSE || !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		$nicknameRaw = $this->getPost('nickname', false);
		$qqRaw = $this->getPost('qq', false);
		$tagRaw = $this->getPost('tag', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			return Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_string($nicknameRaw) || ($qqRaw !== null && !is_string($qqRaw)) || ($tagRaw !== null && !is_string($tagRaw))) {
			return Helper::response(array('code' => 1000, 'msg' => '参数格式错误'));
		}

		$nickname = $this->normalizeUtf8($nicknameRaw);
		$nickname = trim(strip_tags($nickname));
		$nickname = mb_substr($nickname, 0, 30, 'UTF-8');
		if (trim(str_replace('　', '', $nickname)) === '') {
			return Helper::response(array('code' => 1000, 'msg' => '昵称不能为空'));
		}

		$qq = $qqRaw === null ? '' : trim($this->normalizeUtf8($qqRaw));
		if ($qq !== '' && !preg_match('/^\d{1,12}$/', $qq)) {
			return Helper::response(array('code' => 1003, 'msg' => 'QQ号码仅限12位以内纯数字'));
		}

		$tag = $tagRaw === null ? '' : trim($this->normalizeUtf8($tagRaw));
		$tag = mb_substr($tag, 0, 100, 'UTF-8');

		$update = $this->m_user->UpdateByID(array('nickname' => $nickname, 'qq' => $qq, 'tag' => $tag), $this->userid);
		if ($update === false) {
			return Helper::response(array('code' => 1004, 'msg' => '数据更新异常'));
		}
		$sessionUinfo = $this->uinfo;
		$sessionUinfo['nickname'] = $nickname;
		$this->uinfo = $sessionUinfo;
		$this->setSession('uinfo', $sessionUinfo);

		return Helper::response(array('code' => 1, 'msg' => '更新成功'));
	}
	
	
	
	public function passwordAction()
	{
        if ($this->login == FALSE || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "密码";
        $this->getView()->assign($data);
	}
	
	public function passwordajaxAction()
	{
        if ($this->login == FALSE || !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		$password = $this->getPost('password', false);
		$oldpassword = $this->getPost('oldpassword', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			return Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_string($password) || !is_string($oldpassword) || $password === '' || $oldpassword === '') {
			return Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if ($password === $oldpassword) {
			return Helper::response(array('code' => 1001, 'msg' => '新旧密码不能相同'));
		}
		if (strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false || strpos($oldpassword, "\0") !== false) {
			return Helper::response(array('code' => 1002, 'msg' => '密码长度须为6到72个字符'));
		}

		$check = $this->m_user->checkLogin($this->uinfo['email'], $oldpassword);
		if (!$check) {
			return Helper::response(array('code' => 1003, 'msg' => '原始密码不正确'));
		}

		$update = $this->m_user->changePWD($this->userid, $password);
		if ($update === true) {
			$this->unsetSession('uinfo');
			return Helper::response(array('code' => 1, 'msg' => '修改密码成功，请重新登录'));
		}
		return Helper::response(array('code' => 1004, 'msg' => '数据更新异常'));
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
