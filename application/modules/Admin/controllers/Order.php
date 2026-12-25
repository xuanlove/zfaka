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
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
		$products=$this->m_products->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
		$data['products'] = is_array($products) ? $products : array();
		$this->getView()->assign($data);
    }

	//ajax
	public function ajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		$orderidRaw = $this->get('orderid', false);
		$emailRaw = $this->get('email', false);
		$statusRaw = $this->get('status', false);
		$pidRaw = $this->get('pid', false);

		$filters = array(
			'orderid' => is_string($orderidRaw) ? trim($orderidRaw) : '',
			'email' => is_string($emailRaw) ? trim($emailRaw) : '',
			'status' => is_numeric($statusRaw) ? (int)$statusRaw : -1,
			'pid' => is_numeric($pidRaw) ? (int)$pidRaw : 0,
		);

		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$this->applyOrderFilters($this->m_order, $filters);
		$total = $this->m_order->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$field = array('id','orderid','email','productname','addtime','status','paymoney','number');
			$this->applyOrderFilters($this->m_order, $filters);
			$items = $this->m_order->Field($field)->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();

            if (!is_array($items) || empty($items)) {
                $data = array('code'=>1002,'count'=>0,'data'=>array(),'msg'=>'无数据');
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
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$id = (int)$this->get('id', false);
		if($id > 0){
			$data = array();
			$order = $this->m_order->SelectByID('',$id);
			if(is_array($order) AND !empty($order)){
				$data['order'] = $order;
				$this->getView()->assign($data);
			}else{
				$this->redirect('/'.ADMIN_DIR."/order");
				return FALSE;
			}
		}else{
            $this->redirect('/'.ADMIN_DIR."/order");
            return FALSE;
		}
    }

    public function deleteAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$idParam = $this->get('id', false);
		if (!is_string($idParam) && !is_numeric($idParam)) {
			Helper::response(array('code' => 1000, 'msg' => '参数错误', 'data' => ''));
		}
		$idStr = (string)$idParam;

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if (is_numeric($idStr) AND (int)$idStr > 0) {
			$id = (int)$idStr;
			$delete = $this->m_order->Where(array('id' => $id))
				->Where('(status = ? OR status = ?)', array(0, 2))
				->Where(array('isdelete' => 0))
				->Update(array('isdelete' => 1));
			if($delete !== false AND $delete > 0){
				$data = array('code' => 1, 'msg' => '删除成功', 'data' => '');
			}else{
				$data = array('code' => 1003, 'msg' => '删除失败', 'data' => '');
			}
		}else{
			$decoded = json_decode($idStr, true);
			$intIds = array();
			if (is_array($decoded) AND isset($decoded['ids']) AND is_array($decoded['ids'])) {
				foreach ($decoded['ids'] AS $v) {
					if (is_numeric($v) AND (int)$v > 0) {
						$intIds[] = (int)$v;
					}
				}
			}
			$intIds = array_values(array_unique($intIds));
			if(!empty($intIds)){
				$delete = $this->m_order->Where(array('id' => $intIds))
					->Where('(status = ? OR status = ?)', array(0, 2))
					->Where(array('isdelete' => 0))
					->Update(array('isdelete' => 1));
				if($delete !== false){
					$data = array('code' => 1, 'msg' => '成功');
				}else{
					$data = array('code' => 1003, 'msg' => '删除失败');
				}
			}else{
				$data = array('code' => 1000, 'msg' => '请选中需要删除的订单');
			}
		}
       Helper::response($data);
    }

	public function payAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$id = (int)$this->get('id', false);
		if($id > 0){
			$data = array();
			$order = $this->m_order->SelectByID('',$id);
			if(is_array($order) AND !empty($order)){
				if($order['status']>0){
					$this->redirect('/'.ADMIN_DIR."/order/view/?id=".$order['id']);
					return FALSE;
				}else{
					$data['order'] = $order;
					$this->getView()->assign($data);
				}
			}else{
				$this->redirect('/'.ADMIN_DIR."/order");
				return FALSE;
			}
		}else{
            $this->redirect('/'.ADMIN_DIR."/order");
            return FALSE;
		}
    }

    public function payajaxAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$idRaw = $this->getPost('id', false);
		if ($idRaw === null || $idRaw === '') {
			$idRaw = $this->get('id', false);
		}
		$id = (is_string($idRaw) || is_numeric($idRaw)) && is_numeric($idRaw) ? (int)$idRaw : 0;

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '缺少字段', 'data' => ''));
		}

		$order = $this->m_order->SelectByID('',$id);
		if(is_array($order) AND !empty($order)){
			if($order['status']>0){
				$data = array('code' => 1, 'msg' => '订单已支付', 'data' => '');
			}else{
				//业务处理（Pay\notify 内部事务幂等）
				$config = array('paymethod'=>'admin','tradeid'=>0,'paymoney'=>$order['money'],'orderid'=>$order['orderid'] );
				$notify = new \Pay\notify();
				$data = $notify->run($config);
				if (!is_array($data)) {
					$data = array('code' => 1003, 'msg' => '支付处理异常', 'data' => '');
				}
			}
		}else{
			$data = array('code' => 1002, 'msg' => '订单不存在', 'data' => '');
		}
       Helper::response($data);
    }

	public function sendAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$id = (int)$this->get('id', false);
		if($id > 0){
			$data = array();
			$order = $this->m_order->SelectByID('',$id);
			if(is_array($order) AND !empty($order)){
				if($order['status']=='1' OR $order['status']=='3'){
					$data['order'] = $order;
					$this->getView()->assign($data);
				}else{
					$this->redirect('/'.ADMIN_DIR."/order/view/?id=".$order['id']);
					return FALSE;
				}
			}else{
				$this->redirect('/'.ADMIN_DIR."/order");
				return FALSE;
			}
		}else{
            $this->redirect('/'.ADMIN_DIR."/order");
            return FALSE;
		}
    }

    public function sendajaxAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$idRaw = $this->getPost('id', false);
		$id = is_numeric($idRaw) ? (int)$idRaw : 0;
		$kamiRaw = $this->getPost('kami', false);

		if ($id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '缺少字段', 'data' => ''));
		}
		if (!is_string($kamiRaw) || trim($kamiRaw) === '') {
			Helper::response(array('code' => 1000, 'msg' => '卡密不能为空', 'data' => ''));
		}

		// 换行规范为逗号分隔，去除空段与控制字符，避免多张卡密粘连或夹带换行
		$kamiNorm = preg_replace('/\s*[\r\n]+\s*/', ',', trim($kamiRaw));
		$kamiParts = array();
		foreach (explode(',', $kamiNorm) as $part) {
			$part = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $part));
			if ($part !== '') {
				$kamiParts[] = $part;
			}
		}
		$kami = implode(',', $kamiParts);
		if ($kami === '') {
			Helper::response(array('code' => 1000, 'msg' => '卡密内容无效', 'data' => ''));
		}

		$order = $this->m_order->SelectByID('',$id);
		if (!is_array($order) || empty($order)) {
			Helper::response(array('code' => 1002, 'msg' => '订单不存在', 'data' => ''));
		}
		if ((int)$order['status'] !== 1 && (int)$order['status'] !== 3) {
			Helper::response(array('code' => 1004, 'msg' => '订单状态不需要处理', 'data' => ''));
		}

		if (!$this->m_order->beginTransaction()) {
			Helper::response(array('code' => 1004, 'msg' => '开启事务失败', 'data' => ''));
		}

		try {
			$lockedOrder = $this->m_order->Where(array('id' => $id))->ForUpdate()->SelectOne();
			if (!is_array($lockedOrder) || empty($lockedOrder)) {
				$this->m_order->rollBack();
				Helper::response(array('code' => 1002, 'msg' => '订单不存在', 'data' => ''));
			}
			$curStatus = (int)$lockedOrder['status'];
			if ($curStatus !== 1 && $curStatus !== 3) {
				$this->m_order->rollBack();
				Helper::response(array('code' => 1004, 'msg' => '订单状态已变更，无需处理', 'data' => ''));
			}

			$update = $this->m_order->Where(array('id'=>$id))
				->Where('(status = ? OR status = ?)', array(1, 3))
				->UpdateOne(array('status'=>2, 'kami'=>$kami));
			if ($update === false || (int)$update < 1) {
				$this->m_order->rollBack();
				Helper::response(array('code' => 1004, 'msg' => '处理失败', 'data' => ''));
			}

			$m = array();
			//通知用户,定时任务去执行
			if(isEmail($lockedOrder['email'])){
				$content = '用户:' . $lockedOrder['email'] . ',购买的商品['.$lockedOrder['productname'].'],卡密是:'.$kami;
				$m[]=array('email'=>$lockedOrder['email'],'subject'=>'商品购买成功','content'=>$content,'addtime'=>time(),'status'=>0);
			}
			//通知管理员,定时任务去执行
			$adminEmail = isset($this->config['adminemail']) ? $this->config['adminemail'] : '';
			if(isEmail($adminEmail)){
				$content = '用户:' . $lockedOrder['email'] . ',购买的商品['.$lockedOrder['productname'].'],卡密发送成功';
				$m[]=array('email'=>$adminEmail,'subject'=>'用户购买商品','content'=>$content,'addtime'=>time(),'status'=>0);
			}
			if(!empty($m) && $this->m_email_queue->MultiInsert($m) === false){
				$this->m_order->rollBack();
				Helper::response(array('code' => 1004, 'msg' => '邮件队列写入失败', 'data' => ''));
			}

			if (!$this->m_order->commit()) {
				Helper::response(array('code' => 1004, 'msg' => '提交事务失败', 'data' => ''));
			}
			Helper::response(array('code' => 1, 'msg' => '订单已处理', 'data' => ''));
		} catch (\Throwable $e) {
			$this->m_order->rollBack();
			Helper::response(array('code' => 1004, 'msg' => '处理异常', 'data' => ''));
		}
    }

    private function applyOrderFilters($model, $params)
    {
        $model->Where(array('isdelete' => 0));
        if (isset($params['orderid']) && is_string($params['orderid']) && $params['orderid'] !== '') {
            $model->Where('orderid', 'LIKE', $params['orderid']);
        }
        if (isset($params['email']) && is_string($params['email']) && $params['email'] !== '') {
            $model->Where('email', 'LIKE', $params['email']);
        }
        if (isset($params['status']) && is_numeric($params['status']) && (int)$params['status'] >= 0) {
            $model->Where(array('status' => (int)$params['status']));
        }
        if (isset($params['pid']) && is_numeric($params['pid']) && (int)$params['pid'] > 0) {
            $model->Where(array('pid' => (int)$params['pid']));
        }
        return $model;
    }
}
