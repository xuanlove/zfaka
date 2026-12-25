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
        if (!$this->login || !$this->userid) {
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
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }

		// 仅查询本人名下订单，绝不按邮箱认领游客订单，防止冒名注册窃取卡密
		$where = array('userid'=>(int)$this->userid,'isdelete'=>0);
		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1) {
			$limit = 10;
		} elseif ($limit > 100) {
			$limit = 100;
		}
		
		$total=$this->m_order->Where($where)->Total();
		$pagenum = 0;
		if ($total > 0 && $page <= (int)ceil($total / $limit)) {
			$pagenum = ($page - 1) * $limit;
		}

		$fields = array('id', 'orderid', 'productname', 'price', 'number', 'money', 'addtime', 'status');
		$items = $this->m_order->Field($fields)->Where($where)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
		if (!is_array($items)) {
			$items = array();
		}
		$data = array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>$total > 0 ? '有数据' : '无数据');
		Helper::response($data);
	}
	
    public function deleteAction()
    {
        if (!$this->login || !$this->userid) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }

		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$ids = array();
		$rawIds = $this->getPost('ids', false);
		if (!is_array($rawIds)) {
			$rawIds = $this->get('ids', false);
		}
		$id = $this->getPost('id', false);
		if ($id === null || $id === '') {
			$id = $this->get('id', false);
		}
		if (!is_array($rawIds) && is_array($id)) {
			$rawIds = $id;
		}
		if (is_array($rawIds)) {
			foreach ($rawIds as $v) {
				if (is_scalar($v) && (int)$v > 0) {
					$ids[] = (int)$v;
				}
			}
		} elseif (is_scalar($id) && (int)$id > 0) {
			$ids[] = (int)$id;
		}
		$ids = array_slice(array_values(array_unique($ids)), 0, 100);
		if (empty($ids)) {
			Helper::response(array('code' => 1001, 'msg' => '参数错误', 'data' => ''));
		}

		// 强制本人归属；已完成和未支付的才可以删
		$where = array('id'=>$ids,'userid'=>(int)$this->userid,'isdelete'=>0);
		$delete = $this->m_order->Where($where)->Where('(status = 0 OR status = 2)')->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			Helper::response(array('code' => 1, 'msg' => '删除成功', 'data' => ''));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败', 'data' => ''));
    }
}
