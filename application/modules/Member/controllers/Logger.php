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
        if ($this->login==FALSE AND !$this->userid) {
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
        if ($this->login==FALSE OR !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		
		$where = array('userid' => (int)$this->userid);
		$pageRaw = $this->get('page', false);
		$limitRaw = $this->get('limit', false);
		$page = is_scalar($pageRaw) ? (int)$pageRaw : 1;
		$limit = is_scalar($limitRaw) ? (int)$limitRaw : 10;
		if ($page < 1) {
			$page = 1;
		}
		if ($limit < 1) {
			$limit = 10;
		} elseif ($limit > 100) {
			$limit = 100;
		}
		
		$total = (int)$this->m_user_login_logs->Where($where)->Total();
		$items = array();
        if ($total > 0) {
			$offset = ($page - 1) * $limit;
			$rows = $this->m_user_login_logs->Field(array('id', 'ip', 'addtime'))
				->Where($where)->Order(array('id' => 'DESC'))->Limit($offset, $limit)->Select();
			if (is_array($rows)) {
				$items = $rows;
			}
        }
		$data = array('code' => 0, 'count' => $total, 'data' => $items, 'msg' => empty($items) ? '无数据' : '有数据');
		return Helper::response($data);
	}
}
