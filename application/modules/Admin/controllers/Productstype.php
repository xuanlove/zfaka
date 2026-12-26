<?php

/*
 * 功能：后台中心－产品分组
 * Author:资料空白
 * Date:20180509
 */

class ProductstypeController extends AdminBasicController
{
	private $m_products_type;
	private $m_products;

	public function init()
	{
		parent::init();
		$this->m_products_type = $this->load('products_type');
		$this->m_products = $this->load('products');
	}

	public function indexAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$this->getView()->assign(array());
	}

	public function ajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}

		$page = (int)$this->get('page', false);
		if ($page < 1) $page = 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) $limit = 10;

		$total = $this->m_products_type->Where(array('isdelete'=>0))->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id', 'name', 'description', 'sort_num', 'active');
			$items = $this->m_products_type->Field($field)->Where(array('isdelete'=>0))->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
			if (!is_array($items) || empty($items)) {
				$data = array('code'=>1002,'count'=>$total,'data'=>array(),'msg'=>'无数据');
			} else {
				$data = array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>'有数据');
			}
		} else {
			$data = array('code'=>1001,'count'=>0,'data'=>array(),'msg'=>'无数据');
		}
		Helper::response($data);
	}

	public function editAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$id = (int)$this->get('id', false);
		$item = $id > 0 ? $this->m_products_type->SelectByID('', $id) : array();
		if (is_array($item) && !empty($item)) {
			$this->getView()->assign(array('item' => $item));
		} else {
			$this->redirect('/'.ADMIN_DIR."/productstype");
			return FALSE;
		}
	}

	public function addAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$this->getView()->assign(array());
	}

	public function editajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$method = $this->getPost('method', false);
		$id = (int)$this->getPost('id', false);
		$name = $this->getPost('name', false);
		$description = $this->getPost('description', false);
		$password = $this->getPost('password', false);
		$sort_num = $this->getPost('sort_num', false);
		$active = $this->getPost('active', false);

		if (!is_string($method) || !is_string($name) || trim($name) === '' || !is_numeric($sort_num) || !is_numeric($active)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$activeInt = (int)$active;
		if (!in_array($activeInt, array(0, 1), true)) {
			Helper::response(array('code' => 1000, 'msg' => '激活状态错误'));
		}

		$m = array(
			'name'=>trim($name),
			'sort_num'=>(int)$sort_num,
			'description'=>is_string($description) ? getRawText($description, false) : '',
			'password'=>is_string($password) ? $password : '',
			'active'=>$activeInt,
		);

		if ($method === 'edit' && $id > 0) {
			$item = $this->m_products_type->SelectByID('id', $id);
			if (!is_array($item) || empty($item)) {
				Helper::response(array('code' => 1003, 'msg' => '分类不存在'));
			}
			$u = $this->m_products_type->UpdateByID($m, $id);
			if ($u !== false) {
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '更新失败'));
		} elseif ($method === 'add') {
			$m['isdelete'] = 0;
			$u = $this->m_products_type->Insert($m);
			if ($u !== false) {
				Helper::response(array('code' => 1, 'msg' => '新增成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '新增失败'));
		} else {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
	}

	public function deleteAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$id = (int)$this->get('id', false);
		if ($id <= 0) {
			Helper::response(array('code' => 1001, 'msg' => '缺少字段', 'data' => ''));
		}

		$qty = $this->m_products->Where(array('typeid'=>$id,'isdelete'=>0))->Total();
		if ($qty > 0) {
			Helper::response(array('code' => 1004, 'msg' => '当前分类下存在商品，请先处理', 'data' => ''));
		}
		$delete = $this->m_products_type->Where(array('id'=>$id, 'active'=>0, 'isdelete'=>0))->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			Helper::response(array('code' => 1, 'msg' => '删除成功', 'data' => ''));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败（仅未激活分类可删除）', 'data' => ''));
	}
}
