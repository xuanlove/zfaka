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
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$uinfo = $this->m_user->SelectByID('nickname,email,qq,tag,createtime',$this->userid);
		$uinfo = is_array($uinfo) ? $uinfo : array();
		$data['uinfo'] = $this->uinfo = array_merge(is_array($this->uinfo) ? $this->uinfo : array(), $uinfo);
		$data['title'] = "我的资料";
        $this->getView()->assign($data);
    }

	public function profilesajaxAction()
	{
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$nicknameRaw = $this->getPost('nickname', false);
		$qqRaw = $this->getPost('qq', false);
		$tagRaw = $this->getPost('tag', false);

		$nickname = is_string($nicknameRaw) ? trim(strip_tags($nicknameRaw)) : '';
		$nickname = mb_substr($nickname, 0, 30, 'UTF-8');
		if ($nickname === '') {
			Helper::response(array('code' => 1002, 'msg' => '昵称不能为空或仅包含符号'));
		}

		$qq = is_string($qqRaw) ? preg_replace('/\D/', '', $qqRaw) : '';
		$qq = substr((string)$qq, 0, 12);
		$tag = is_string($tagRaw) ? mb_substr(trim(strip_tags($tagRaw)), 0, 100, 'UTF-8') : '';

		$result = $this->m_user->UpdateByID(array('nickname'=>$nickname,'qq'=>$qq,'tag'=>$tag),$this->userid);
		if ($result === false) {
			Helper::response(array('code' => 1003, 'msg' => '更新失败，请稍后重试'));
		}

		$uinfo = $this->getSession('uinfo');
		if (is_array($uinfo)) {
			$uinfo['nickname'] = $nickname;
			$this->setSession('uinfo', $uinfo);
		}
		Helper::response(array('code' => 1, 'msg' => '更新成功'));
	}
	
	public function passwordAction()
	{
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "密码";
        $this->getView()->assign($data);
	}
	
	public function passwordajaxAction()
	{
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$password = $this->getPost('password',false);
		$oldpassword = $this->getPost('oldpassword',false);
		if (!is_string($password) || !is_string($oldpassword) || $password === '' || $oldpassword === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (strlen($password) < 6 || strlen($password) > 72) {
			Helper::response(array('code' => 1002, 'msg' => '密码长度须为6到72位'));
		}
		if ($oldpassword === $password) {
			Helper::response(array('code' => 1001, 'msg' => '新旧密码不能相同'));
		}

		$email = isset($this->uinfo['email']) ? (string)$this->uinfo['email'] : '';
		$check = $this->m_user->checkLogin($email, $oldpassword);
		if (!$check) {
			Helper::response(array('code' => 1003, 'msg' => '原始密码不正确'));
		}

		$update = $this->m_user->changePWD($this->userid, $password);
		if ($update === true) {
			$this->unsetSession('uinfo');
			Helper::response(array('code' => 1, 'msg' => '修改密码成功，请重新登录'));
		}
		Helper::response(array('code' => 1004, 'msg' => '数据更新异常'));
	}

}
