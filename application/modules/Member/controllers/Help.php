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
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "帮助中心";
        $this->getView()->assign($data);
    }
	
	public function ajaxAction()
	{
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }

		$where = array('isactive'=>1);
		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1) {
			$limit = 10;
		} elseif ($limit > 100) {
			$limit = 100;
		}

		$total=$this->m_help->Where($where)->Total();
		$pagenum = 0;
		if ($total > 0 && $page <= (int)ceil($total / $limit)) {
			$pagenum = ($page - 1) * $limit;
		}

		$items=$this->m_help->Field(array('id', 'title', 'addtime'))->Where($where)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
		if (!is_array($items)) {
			$items = array();
		}
		Helper::response(array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>$total > 0 ? '有数据' : '无数据'));
	}
	
	public function detailAction()
	{
        if (!$this->login || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$id = (int)$this->get('id', false);
		if ($id > 0) {
			$where = array('isactive'=>1);
			$items=$this->m_help->Where($where)->SelectByID('', $id);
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
