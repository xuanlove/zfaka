<?php

/*
 * 功能：帮助文档
 * Author:资料空白
 * Date:20180508
 */

class HelpController extends MemberBasicController
{

    private $m_help;
	public function init()
    {
        parent::init();
		$this->m_help = $this->load('help');
    }

    public function indexAction()
    {
        if ($this->login==FALSE AND !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "帮助中心";
        $this->getView()->assign($data);
    }
	
	public function ajaxAction()
	{
        if ($this->login==FALSE OR !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		
		$where = array('isactive' => 1);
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
		
		$total = (int)$this->m_help->Where($where)->Total();
		$items = array();
        if ($total > 0) {
			$offset = ($page - 1) * $limit;
			$rows = $this->m_help->Field(array('id', 'title', 'addtime'))
				->Where($where)->Order(array('id' => 'DESC'))->Limit($offset, $limit)->Select();
			if (is_array($rows)) {
				$items = $rows;
			}
        }
		$data = array('code' => 0, 'count' => $total, 'data' => $items, 'msg' => empty($items) ? '无数据' : '有数据');
		return Helper::response($data);
	}
	
	public function detailAction()
	{
        if ($this->login==FALSE OR !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$id = $this->get('id', false);
		$idInt = is_scalar($id) ? (int)$id : 0;
		if ($idInt > 0) {
			$where = array('id' => $idInt, 'isactive' => 1);
			$items = $this->m_help->Where($where)->SelectOne();
			if (is_array($items) && !empty($items)) {
				$data = array();
				$data['items'] = $items;
				$data['title'] = "帮助中心";
				$this->getView()->assign($data);
				return;
			}
		}
        $this->redirect("/member/help/");
        return FALSE;
	}
}
