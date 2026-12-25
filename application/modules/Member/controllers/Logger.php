<?php

/*
 * 功能：会员中心－日志中心
 * Author:资料空白
 * Date:20150902
 */

class LoggerController extends MemberBasicController
{
	private $m_user_login_logs;
    public function init()
    {
        parent::init();
		$this->m_user_login_logs = $this->load('user_login_logs');
    }

    public function indexAction()
    {
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "登录日志";
        $this->getView()->assign($data);
    }

	//登录日志ajax
	public function ajaxAction()
	{
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }

		$where = array('userid'=>(int)$this->userid);
		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1) {
			$limit = 10;
		} elseif ($limit > 100) {
			$limit = 100;
		}

		$total=$this->m_user_login_logs->Where($where)->Total();
		$pagenum = 0;
		if ($total > 0 && $page <= (int)ceil($total / $limit)) {
			$pagenum = ($page - 1) * $limit;
		}

		$items=$this->m_user_login_logs->Field(array('id', 'ip', 'addtime'))->Where($where)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
		if (!is_array($items)) {
			$items = array();
		}
		Helper::response(array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>$total > 0 ? '有数据' : '无数据'));
	}
}
