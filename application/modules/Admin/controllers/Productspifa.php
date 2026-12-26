<?php

/*
 * 功能：后台中心－商品批发折扣管理
 * Author:资料空白
 * Date:20180509
 */

class ProductspifaController extends AdminBasicController
{
	private $m_products;
	private $m_products_pifa;

	public function init()
	{
		parent::init();
		$this->m_products = $this->load('products');
		$this->m_products_pifa = $this->load('products_pifa');
	}

	public function indexAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$id = (int)$this->get('id', false);
		$product = $id > 0 ? $this->m_products->SelectByID('', $id) : array();
		if (is_array($product) && !empty($product)) {
			$this->getView()->assign(array('product' => $product));
		} else {
			$this->redirect('/'.ADMIN_DIR."/products");
			return FALSE;
		}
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
		$pid = (int)$this->get('pid', false);

		if ($pid <= 0) {
			Helper::response(array('code'=>1001,'count'=>0,'data'=>array(),'msg'=>'参数错误'));
		}

		$where = array('pid'=>$pid,'isdelete'=>0);
		$total = $this->m_products_pifa->Where($where)->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id', 'pid', 'qty', 'discount', 'tag', 'addtime');
			$items = $this->m_products_pifa->Field($field)->Where($where)->Limit($pagenum, $limit)->Order(array('qty'=>'ASC'))->Select();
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
		$pifa = $id > 0 ? $this->m_products_pifa->SelectByID('', $id) : array();
		if (is_array($pifa) && !empty($pifa)) {
			$product = $this->m_products->SelectByID('', (int)$pifa['pid']);
			if (is_array($product) && !empty($product)) {
				$this->getView()->assign(array('pifa' => $pifa, 'product' => $product));
				return;
			}
		}
		$this->redirect('/'.ADMIN_DIR."/products");
		return FALSE;
	}

	public function addAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$pid = (int)$this->get('pid', false);
		$product = $pid > 0 ? $this->m_products->SelectByID('', $pid) : array();
		if (is_array($product) && !empty($product)) {
			$this->getView()->assign(array('product' => $product, 'pid' => $pid));
		} else {
			$this->redirect('/'.ADMIN_DIR."/products");
			return FALSE;
		}
	}

	public function editajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$method = $this->getPost('method', false);
		$qtyRaw = $this->getPost('qty', false);
		$discountRaw = $this->getPost('discount', false);
		$id = (int)$this->getPost('id', false);
		$pid = (int)$this->getPost('pid', false);
		$tagRaw = $this->getPost('tag', false);

		if (!is_string($method) || !is_numeric($qtyRaw) || !is_numeric($discountRaw)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$qty = (int)$qtyRaw;
		$discount = (float)$discountRaw;
		if ($qty < 1) {
			Helper::response(array('code' => 1001, 'msg' => '批发数量必须大于0'));
		}
		if ($discount <= 0.00 || $discount >= 1.00) {
			Helper::response(array('code' => 1002, 'msg' => '折扣有误（需在 0~1 之间）'));
		}
		$tag = is_string($tagRaw) ? getRawText($tagRaw, false) : '';

		$m = array(
			'qty'=>$qty,
			'discount'=>number_format($discount, 2, '.', ''),
			'tag'=>$tag,
		);

		if ($method === 'edit' && $id > 0) {
			$record = $this->m_products_pifa->Where(array('id'=>$id, 'isdelete'=>0))->SelectOne();
			if (!is_array($record) || empty($record)) {
				Helper::response(array('code' => 1003, 'msg' => '折扣记录不存在'));
			}
			$realPid = (int)$record['pid'];
			$u = $this->m_products_pifa->Where(array('id'=>$id, 'isdelete'=>0))->Update($m);
			if ($u !== false) {
				$this->syncProductDiscountFlag($realPid);
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '更新失败'));
		} elseif ($method === 'add') {
			if ($pid <= 0) {
				Helper::response(array('code' => 1001, 'msg' => '商品ID错误'));
			}
			$product = $this->m_products->Where(array('id'=>$pid, 'isdelete'=>0))->SelectOne();
			if (!is_array($product) || empty($product)) {
				Helper::response(array('code' => 1001, 'msg' => '商品不存在'));
			}
			$m['addtime'] = time();
			$m['pid'] = $pid;
			$m['isdelete'] = 0;
			$u = $this->m_products_pifa->Insert($m);
			if ($u !== false) {
				$this->syncProductDiscountFlag($pid);
				Helper::response(array('code' => 1, 'msg' => '新增成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '新增失败'));
		}
		Helper::response(array('code' => 1002, 'msg' => '未知方法'));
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

		$record = $this->m_products_pifa->Where(array('id'=>$id, 'isdelete'=>0))->SelectOne();
		if (!is_array($record) || empty($record)) {
			Helper::response(array('code' => 1003, 'msg' => '记录不存在或已删除', 'data' => ''));
		}
		$pid = (int)$record['pid'];
		$delete = $this->m_products_pifa->Where(array('id'=>$id, 'isdelete'=>0))->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			$this->syncProductDiscountFlag($pid);
			Helper::response(array('code' => 1, 'msg' => '删除成功', 'data' => ''));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败', 'data' => ''));
	}

	private function syncProductDiscountFlag($pid)
	{
		$pid = (int)$pid;
		if ($pid <= 0) {
			return;
		}
		$total = $this->m_products_pifa->Where(array('pid'=>$pid, 'isdelete'=>0))->Total();
		$this->m_products->Where(array('id'=>$pid))->Update(array('iszhekou' => $total > 0 ? 1 : 0));
	}
}
