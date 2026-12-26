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
        if ($this->login == FALSE || !$this->userid) {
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
        if ($this->login == FALSE || !$this->userid) {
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
		
		$total = (int)$this->m_ticket->Where($where)->Total();
		$items = array();
        if ($total > 0) {
			$offset = ($page - 1) * $limit;
			$rows = $this->m_ticket->Where($where)->Order(array('id' => 'DESC'))->Limit($offset, $limit)->Select();
			if (is_array($rows)) {
				$items = $rows;
			}
        }
		$data = array('code' => 0, 'count' => $total, 'data' => $items, 'msg' => empty($items) ? '无数据' : '有数据');
		return Helper::response($data);
	}
	
    public function addAction()
    {
        if ($this->login == FALSE || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "提交工单";
        $this->getView()->assign($data);
    }
	
	public function addajaxAction()
	{
        if ($this->login == FALSE || !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		
		$priorityRaw = $this->getPost('priority', false);
		$subject = $this->getPost('subject', false);
		$typeidRaw = $this->getPost('typeid', false);
		$content = $this->getPost('content', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			return Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_scalar($priorityRaw) || !is_scalar($typeidRaw) || !is_string($subject) || !is_string($content)) {
			return Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$subject = trim($this->normalizeUtf8($subject));
		$content = trim($this->normalizeUtf8($content));
		if ($subject === '' || mb_strlen($subject, 'UTF-8') > 100) {
			return Helper::response(array('code' => 1002, 'msg' => '主题不能为空且不能超过100字'));
		}
		if ($content === '' || mb_strlen($content, 'UTF-8') > 5000) {
			return Helper::response(array('code' => 1003, 'msg' => '问题描述不能为空且不能超过5000字'));
		}

		$priorityStr = (string)$priorityRaw;
		$typeidStr = (string)$typeidRaw;
		if (!ctype_digit($priorityStr) || !ctype_digit($typeidStr)) {
			return Helper::response(array('code' => 1004, 'msg' => '优先级或问题类型不合法'));
		}
		$priority = (int)$priorityStr;
		$typeid = (int)$typeidStr;
		if (!in_array($priority, array(0, 1), true) || !in_array($typeid, array(0, 1, 2, 3, 4), true)) {
			return Helper::response(array('code' => 1004, 'msg' => '优先级或问题类型不合法'));
		}

		if ($this->isRateLimited('member_ticket_add', 5, 60)) {
			return Helper::response(array('code' => 1005, 'msg' => '提交过于频繁，请1分钟后再试'));
		}
		$this->hitRateLimit('member_ticket_add', 60);

		$m = array(
			'userid' => (int)$this->userid,
			'typeid' => $typeid,
			'priority' => $priority,
			'subject' => $subject,
			'content' => $content,
			'status' => 0,
			'addtime' => time(),
		);
		$tid = $this->m_ticket->Insert($m);
		if ($tid === false || (int)$tid <= 0) {
			return Helper::response(array('code' => 1006, 'msg' => '提交失败，请稍后再试'));
		}
		return Helper::response(array('code' => 1, 'msg' => '提交成功', 'data' => array('tid' => (int)$tid)));
	}
	
	public function detailAction()
	{
        if ($this->login == FALSE || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$id = $this->get('id', false);
		$idInt = is_scalar($id) ? (int)$id : 0;
		if ($idInt > 0) {
			$where = array('id' => $idInt, 'userid' => (int)$this->userid);
			$items = $this->m_ticket->Where($where)->SelectOne();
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
