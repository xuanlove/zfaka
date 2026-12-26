<?php

/*
 * 功能：后台中心－支付设置
 * Author:资料空白
 * Date:20180509
 */

class PaymentController extends AdminBasicController
{
	private $m_payment;

	public function init()
	{
		parent::init();
		$this->m_payment = $this->load('payment');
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

		$total = $this->m_payment->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id','payment','payname','alias','app_id','active');
			$items = $this->m_payment->Field($field)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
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
		$item = $id > 0 ? $this->m_payment->SelectByID('', $id) : array();
		if (!is_array($item) || empty($item)) {
			$this->redirect('/'.ADMIN_DIR."/payment");
			return FALSE;
		}

		$data = array('item' => $item);
		$alias = isset($item['alias']) && is_string($item['alias']) ? $item['alias'] : '';
		if (preg_match('/^[a-zA-Z0-9_]+$/', $alias)) {
			$tplDir = realpath(APP_PATH . '/application/modules/' . ADMIN_DIR . '/views/payment/tpl');
			$tplFile = $tplDir ? $tplDir . '/' . $alias . '.html' : '';
			if ($tplDir && is_file($tplFile) && realpath($tplFile) === $tplDir . '/' . $alias . '.html') {
				$this->display('tpl/' . $alias, $data);
				return FALSE;
			}
		}
		$this->getView()->assign($data);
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
		$payname = $this->getPost('payname', false);
		$payimage = $this->getPost('payimage', false);
		$sign_type = $this->getPost('sign_type', false);
		$app_id = $this->getPost('app_id', false);
		$app_secret = $this->getPost('app_secret', false);
		$ali_public_key = $this->getPost('ali_public_key', false);
		$rsa_private_key = $this->getPost('rsa_private_key', false);
		$configure3 = $this->getPost('configure3', false);
		$configure4 = $this->getPost('configure4', false);
		$active = $this->getPost('active', false);
		$overtime = $this->getPost('overtime', false);

		if (!is_string($method) || $method !== 'edit' || $id <= 0 || !is_string($payname) || trim($payname) === '' || !is_numeric($active) || !in_array((int)$active, array(0, 1), true)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$exist = $this->m_payment->SelectByID('id', $id);
		if (!is_array($exist) || empty($exist)) {
			Helper::response(array('code' => 1003, 'msg' => '支付渠道不存在'));
		}

		$m = array(
			'payname'=>trim($payname),
			'app_id'=>is_string($app_id) ? trim($app_id) : '',
			'active'=>(int)$active,
		);

		if (is_string($payimage) && $payimage !== '') {
			if (strlen($payimage) > 255 || preg_match('/[<>\'"\s]/', $payimage) || preg_match('/^(javascript|data|vbscript)\s*:/i', $payimage)) {
				Helper::response(array('code' => 1000, 'msg' => '支付图片地址不合法'));
			}
			$m['payimage'] = $payimage;
		}

		$sign = array('RSA', 'RSA2', 'MD5', 'HMAC-SHA256');
		if (is_string($sign_type) && in_array($sign_type, $sign, true)) {
			$m['sign_type'] = $sign_type;
		}
		if (is_string($app_secret) && $app_secret !== '') {
			$m['app_secret'] = $app_secret;
		}
		if (is_string($ali_public_key) && $ali_public_key !== '') {
			$m['ali_public_key'] = $ali_public_key;
		}
		if (is_string($rsa_private_key) && $rsa_private_key !== '') {
			$m['rsa_private_key'] = $rsa_private_key;
		}
		if (is_string($configure3) && $configure3 !== '') {
			$m['configure3'] = $configure3;
		}
		if (is_string($configure4) && $configure4 !== '') {
			$m['configure4'] = $configure4;
		}
		if (is_numeric($overtime) && (int)$overtime >= 0) {
			$m['overtime'] = (int)$overtime;
		}

		$u = $this->m_payment->UpdateByID($m, $id);
		if ($u !== false) {
			$this->m_payment->getConfig(1);
			Helper::response(array('code' => 1, 'msg' => '更新成功'));
		}
		Helper::response(array('code' => 1003, 'msg' => '更新失败'));
	}
}
