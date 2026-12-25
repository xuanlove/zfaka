<?php

/*
 * 功能：帮助工单
 * Author:资料空白
 * Date:20180508
 */

class TicketController extends MemberBasicController
{

    private $m_ticket;
	public function init()
    {
        parent::init();
		$this->m_ticket = $this->load('ticket');
    }

	//工单列表
    public function indexAction()
    {
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "我的工单";
        $this->getView()->assign($data);
    }
	
	//工单列表ajax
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

		$total=$this->m_ticket->Where($where)->Total();
		$pagenum = 0;
		if ($total > 0 && $page <= (int)ceil($total / $limit)) {
			$pagenum = ($page - 1) * $limit;
		}

		$fields = array('id', 'subject', 'status', 'typeid', 'priority', 'addtime');
		$items=$this->m_ticket->Field($fields)->Where($where)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
		if (!is_array($items)) {
			$items = array();
		}
		Helper::response(array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>$total > 0 ? '有数据' : '无数据'));
	}
	
    public function addAction()
    {
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "提交工单";
        $this->getView()->assign($data);
    }
	
	public function addajaxAction()
	{
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }

		if ($this->isRateLimited('ticket_add', 5, 60)) {
			Helper::response(array('code' => 1004, 'msg' => '提交工单过于频繁，请1分钟后再试'));
		}

		$priorityRaw = $this->getPost('priority',false);
		$subjectRaw = $this->getPost('subject',false);
		$typeidRaw = $this->getPost('typeid',false);
		$contentRaw = $this->getPost('content',false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_numeric($priorityRaw) || !is_numeric($typeidRaw)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$priority = (int)$priorityRaw;
		$typeid = (int)$typeidRaw;
		if (!in_array($priority, array(0, 1), true) || !in_array($typeid, array(0, 1, 2, 3, 4), true)) {
			Helper::response(array('code' => 1002, 'msg' => '优先级或问题类型不正确'));
		}

		$subject = is_string($subjectRaw) ? trim($subjectRaw) : '';
		$content = is_string($contentRaw) ? trim($contentRaw) : '';
		$subjectLen = mb_strlen($subject, 'UTF-8');
		$contentLen = mb_strlen($content, 'UTF-8');
		if ($subject === '' || $subjectLen > 100) {
			Helper::response(array('code' => 1003, 'msg' => '工单主题不能为空且不能超过100字'));
		}
		if ($content === '' || $contentLen > 5000) {
			Helper::response(array('code' => 1003, 'msg' => '问题描述不能为空且不能超过5000字'));
		}

		$this->hitRateLimit('ticket_add', 60);
		$m = array('userid'=>(int)$this->userid,'typeid'=>$typeid,'priority'=>$priority,'subject'=>$subject,'content'=>$content,'status'=>0,'addtime'=>time());
		$tid=$this->m_ticket->Insert($m);
		if ($tid !== false && (int)$tid > 0) {
			Helper::response(array('code' => 1, 'msg' => '提交成功','data'=>array('tid'=>(int)$tid)));
		}
		Helper::response(array('code' => 1005, 'msg' => '提交失败，请稍后重试'));
	}
	
	public function detailAction()
	{
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$id = (int)$this->get('id', false);
		if ($id > 0) {
			$where = array('userid'=>(int)$this->userid);
			$items=$this->m_ticket->Where($where)->SelectByID('', $id);
			if (is_array($items) && !empty($items)) {
				$data = array();
				$data['items'] = $items;
				$data['title'] = "查看工单";
				$this->getView()->assign($data);
				return;
			}
		}
		$this->redirect("/member/ticket/");
		return FALSE;
	}
}
