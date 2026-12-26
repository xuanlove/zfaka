<?php

/*
 * 功能：后台中心－订单
 * Author:资料空白
 * Date:20180509
 */

class OrderController extends AdminBasicController
{
	private $m_order;
	private $m_products;
	private $m_email_queue;

	public function init()
	{
		parent::init();
		$this->m_order = $this->load('order');
		$this->m_products = $this->load('products');
		$this->m_email_queue = $this->load('email_queue');
	}

	public function indexAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$products = $this->m_products->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
		$data = array('products' => is_array($products) ? $products : array());
		$this->getView()->assign($data);
	}

	public function ajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}

		$orderid = $this->get('orderid', false);
		$email = $this->get('email', false);
		$status = $this->get('status', false);
		$pid = $this->get('pid', false);

		$params = array(
			'orderid' => is_string($orderid) ? $orderid : '',
			'email' => is_string($email) ? $email : '',
			'status' => $status,
			'pid' => $pid,
		);

		$page = (int)$this->get('page', false);
		if ($page < 1) $page = 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) $limit = 10;

		$this->applyOrderFilters($this->m_order, $params);
		$total = $this->m_order->Total();

		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id','orderid','email','productname','addtime','status','paymoney','number');
			$this->applyOrderFilters($this->m_order, $params);
			$items = $this->m_order->Field($field)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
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

	public function viewAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$id = (int)$this->get('id', false);
		$order = $id > 0 ? $this->m_order->SelectByID('', $id) : array();
		if (is_array($order) && !empty($order)) {
			$this->getView()->assign(array('order' => $order));
		} else {
			$this->redirect('/'.ADMIN_DIR."/order");
			return FALSE;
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

		$id = $this->get('id', false);
		if (is_numeric($id) && (int)$id > 0) {
			$delete = $this->m_order->Where(array('id'=>(int)$id, 'isdelete'=>0))
				->Where('(status = ? OR status = ?)', array(0, 2))
				->Update(array('isdelete'=>1));
			if ($delete !== false && $delete > 0) {
				$data = array('code' => 1, 'msg' => '删除成功', 'data' => '');
			} else {
				$data = array('code' => 1003, 'msg' => '删除失败（仅待付款或已完成订单可删除）', 'data' => '');
			}
			Helper::response($data);
		}

		$ids = is_string($id) ? json_decode($id, true) : (is_array($id) ? $id : array());
		$rawIds = (is_array($ids) && isset($ids['ids']) && is_array($ids['ids'])) ? $ids['ids'] : array();
		$intIds = array();
		foreach ($rawIds as $v) {
			if (is_numeric($v) && (int)$v > 0) {
				$intIds[(int)$v] = (int)$v;
			}
		}
		$intIds = array_values($intIds);
		if (empty($intIds)) {
			Helper::response(array('code' => 1000, 'msg' => '请选中需要删除的订单'));
		}
		if (count($intIds) > 1000) {
			$intIds = array_slice($intIds, 0, 1000);
		}
		$delete = $this->m_order->Where(array('id'=>$intIds, 'isdelete'=>0))
			->Where('(status = ? OR status = ?)', array(0, 2))
			->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			Helper::response(array('code' => 1, 'msg' => '成功删除'.$delete.'笔订单'));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败'));
	}

	public function payAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$id = (int)$this->get('id', false);
		$order = $id > 0 ? $this->m_order->SelectByID('', $id) : array();
		if (is_array($order) && !empty($order)) {
			if ((int)$order['status'] !== 0 || (int)$order['isdelete'] !== 0) {
				$this->redirect('/'.ADMIN_DIR."/order/view/?id=".(int)$order['id']);
				return FALSE;
			}
			$this->getView()->assign(array('order' => $order));
		} else {
			$this->redirect('/'.ADMIN_DIR."/order");
			return FALSE;
		}
	}

	public function payajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$id = (int)$this->getPost('id', false);
		if ($id <= 0) {
			$id = (int)$this->get('id', false);
		}
		if ($id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '缺少字段', 'data' => ''));
		}

		$order = $this->m_order->SelectByID('', $id);
		if (!is_array($order) || empty($order) || (int)$order['isdelete'] !== 0) {
			Helper::response(array('code' => 1002, 'msg' => '订单不存在', 'data' => ''));
		}
		if ((int)$order['status'] > 0) {
			Helper::response(array('code' => 1, 'msg' => '订单已支付', 'data' => ''));
		}

		$notify = new \Pay\notify();
		$data = $notify->run(array(
			'paymethod' => 'admin',
			'tradeid' => 'admin-' . $id,
			'paymoney' => $order['money'],
			'orderid' => $order['orderid'],
		));
		if (!is_array($data) || !isset($data['code']) || (int)$data['code'] !== 1) {
			$data = array('code' => isset($data['code']) ? (int)$data['code'] : 1003, 'msg' => isset($data['msg']) ? (string)$data['msg'] : '处理失败');
		}
		Helper::response($data);
	}

	public function sendAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$id = (int)$this->get('id', false);
		$order = $id > 0 ? $this->m_order->SelectByID('', $id) : array();
		if (is_array($order) && !empty($order)) {
			if (!in_array((int)$order['status'], array(1, 3), true)) {
				$this->redirect('/'.ADMIN_DIR."/order/view/?id=".(int)$order['id']);
				return FALSE;
			}
			$this->getView()->assign(array('order' => $order));
		} else {
			$this->redirect('/'.ADMIN_DIR."/order");
			return FALSE;
		}
	}

	public function sendajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$id = (int)$this->getPost('id', false);
		$kami = $this->getPost('kami', false);
		if ($id <= 0 || !is_string($kami)) {
			Helper::response(array('code' => 1000, 'msg' => '缺少字段或卡密格式错误', 'data' => ''));
		}

		$kamiNormalized = preg_replace('/\s*[\r\n]+\s*/', ',', trim($kami));
		$parts = explode(',', (string)$kamiNormalized);
		$cleanParts = array();
		foreach ($parts as $part) {
			$part = trim($part);
			if ($part !== '') {
				$cleanParts[] = $part;
			}
		}
		$kamiFinal = implode(',', $cleanParts);
		if ($kamiFinal === '') {
			Helper::response(array('code' => 1000, 'msg' => '卡密不能为空', 'data' => ''));
		}

		$order = $this->m_order->SelectByID('', $id);
		if (!is_array($order) || empty($order)) {
			Helper::response(array('code' => 1002, 'msg' => '订单不存在', 'data' => ''));
		}
		if (!in_array((int)$order['status'], array(1, 3), true)) {
			Helper::response(array('code' => 1004, 'msg' => '订单状态不需要处理', 'data' => ''));
		}

		if (!$this->m_order->beginTransaction()) {
			Helper::response(array('code' => 1001, 'msg' => '开启事务失败，请稍后重试'));
		}
		try {
			$locked = $this->m_order->Where(array('id'=>$id, 'isdelete'=>0))->ForUpdate()->SelectOne();
			if (!is_array($locked) || empty($locked)) {
				throw new \RuntimeException('订单不存在');
			}
			if (!in_array((int)$locked['status'], array(1, 3), true)) {
				$this->m_order->rollBack();
				Helper::response(array('code' => 1004, 'msg' => '订单状态已变更，无需重复发卡', 'data' => ''));
			}

			$update = $this->m_order->Where(array('id'=>(int)$id))
				->Where('(status = ? OR status = ?)', array(1, 3))
				->UpdateOne(array('status'=>2, 'kami'=>$kamiFinal));
			if ($update === false || $update < 1) {
				throw new \RuntimeException('订单状态更新失败');
			}

			$m = array();
			$orderEmail = isset($locked['email']) ? $locked['email'] : '';
			$productName = isset($locked['productname']) ? $locked['productname'] : '';
			$adminEmail = isset($this->config['adminemail']) ? $this->config['adminemail'] : '';
			if (isEmail($orderEmail)) {
				$m[] = array(
					'email'=>$orderEmail,
					'subject'=>'商品购买成功',
					'content'=>'用户:' . $orderEmail . ',购买的商品['.$productName.'],卡密是:'.$kamiFinal,
					'addtime'=>time(),
					'status'=>0,
				);
			}
			if (is_string($adminEmail) && isEmail($adminEmail)) {
				$m[] = array(
					'email'=>$adminEmail,
					'subject'=>'用户购买商品',
					'content'=>'用户:' . $orderEmail . ',购买的商品['.$productName.'],卡密发送成功',
					'addtime'=>time(),
					'status'=>0,
				);
			}
			if (!empty($m) && $this->m_email_queue->MultiInsert($m) === false) {
				throw new \RuntimeException('写入邮件队列失败');
			}
			if (!$this->m_order->commit()) {
				throw new \RuntimeException('提交事务失败');
			}
			Helper::response(array('code' => 1, 'msg' => '订单已处理', 'data' => ''));
		} catch (\Throwable $e) {
			$this->m_order->rollBack();
			Helper::response(array('code' => 1004, 'msg' => '处理失败，请稍后重试', 'data' => ''));
		}
	}

	private function applyOrderFilters($model, $params)
	{
		$model->Where(array('isdelete' => 0));
		if (isset($params['orderid']) && is_string($params['orderid']) && trim($params['orderid']) !== '') {
			$model->Where('orderid', 'LIKE', trim($params['orderid']));
		}
		if (isset($params['email']) && is_string($params['email']) && trim($params['email']) !== '') {
			$model->Where('email', 'LIKE', trim($params['email']));
		}
		if (isset($params['status']) && is_numeric($params['status']) && (int)$params['status'] >= 0) {
			$model->Where(array('status' => (int)$params['status']));
		}
		if (isset($params['pid']) && is_numeric($params['pid']) && (int)$params['pid'] > 0) {
			$model->Where(array('pid' => (int)$params['pid']));
		}
	}
}
