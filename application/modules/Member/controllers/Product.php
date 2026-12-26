<?php

/*
 * 功能：会员中心－个人中心
 * Author:资料空白
 * Date:20180509
 */

class ProductController extends MemberBasicController
{
	private $m_order;
    public function init()
    {
        parent::init();
		$this->m_order = $this->load('order');
    }

    public function indexAction()
    {
        if ($this->login == FALSE || !$this->userid) {
            $this->redirect("/member/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "我的产品";
        $this->getView()->assign($data);
    }
	
	//我的产品ajax
	public function ajaxAction()
	{
        if ($this->login == FALSE || !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		
		$where = array('userid' => (int)$this->userid, 'isdelete' => 0);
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
		
		$total = (int)$this->m_order->Where($where)->Total();
		$items = array();
        if ($total > 0) {
			$offset = ($page - 1) * $limit;
			$rows = $this->m_order->Field(array('id', 'orderid', 'productname', 'price', 'number', 'money', 'addtime', 'status'))
				->Where($where)->Order(array('id' => 'DESC'))->Limit($offset, $limit)->Select();
			if (is_array($rows)) {
				$items = $rows;
			}
        }
		$data = array('code' => 0, 'count' => $total, 'data' => $items, 'msg' => empty($items) ? '无数据' : '有数据');
		return Helper::response($data);
	}
	
    public function deleteAction()
    {
        if ($this->login == FALSE || !$this->userid) {
            $data = array('code' => 1000, 'msg' => '请登录');
			return Helper::response($data);
        }
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			return Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!', 'data' => ''));
		}

		$rawIds = $this->getPost('ids', false);
		if ($rawIds === null || $rawIds === '') {
			$rawIds = $this->getPost('id', false);
		}
		if ($rawIds === null || $rawIds === '') {
			$rawIds = $this->get('id', false);
		}

		$ids = array();
		if (is_array($rawIds)) {
			foreach ($rawIds as $v) {
				if (is_scalar($v) && (int)$v > 0) {
					$ids[] = (int)$v;
				}
			}
		} elseif (is_scalar($rawIds)) {
			foreach (explode(',', (string)$rawIds) as $v) {
				$v = trim($v);
				if ($v !== '' && ctype_digit($v) && (int)$v > 0) {
					$ids[] = (int)$v;
				}
			}
		}
		$ids = array_values(array_unique($ids));
		if (empty($ids) || count($ids) > 100) {
			return Helper::response(array('code' => 1001, 'msg' => '参数错误', 'data' => ''));
		}

		$where = array('userid' => (int)$this->userid, 'isdelete' => 0, 'id' => $ids);
		$delete = $this->m_order->Where($where)->Where('status', 'IN', array(0, 2))->Update(array('isdelete' => 1));
		if ($delete !== false && (int)$delete > 0) {
			$data = array('code' => 1, 'msg' => '删除成功', 'data' => '');
		} else {
			$data = array('code' => 1003, 'msg' => '删除失败', 'data' => '');
		}
		return Helper::response($data);
    }
}
