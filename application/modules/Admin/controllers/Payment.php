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
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }

		$data = array();
		$this->getView()->assign($data);
    }

	//ajax
	public function ajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$total=$this->m_payment->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$items=$this->m_payment->Field(array('id','payment','alias','app_id','active'))->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();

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

    public function editAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$id = (int)$this->get('id', false);
		if($id > 0){
			$data = array();
			$item=$this->m_payment->SelectByID('',$id);
			if (!is_array($item) || empty($item) || empty($item['alias']) || !preg_match('/^[a-zA-Z0-9_]+$/', $item['alias'])) {
				$this->redirect('/'.ADMIN_DIR."/payment");
				return FALSE;
			}
			$data['item'] = $item;
			if(file_exists(APP_PATH.'/application/modules/'.ADMIN_DIR.'/views/payment/tpl/'.$item['alias'].'.html')){
				$tpl = 'tpl_'.$item['alias'];
				$this->display($tpl, $data);
				return FALSE;
			}else{
				$this->getView()->assign($data);
			}
		}else{
            $this->redirect('/'.ADMIN_DIR."/payment");
            return FALSE;
		}
    }

	public function editajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$method = $this->getPost('method',false);
		$id = (int)$this->getPost('id',false);
		$payname = $this->getPost('payname',false);
		$payimage = $this->getPost('payimage',false);
		$sign_type = $this->getPost('sign_type',false);
		$app_id = $this->getPost('app_id',false);
		$app_secret = $this->getPost('app_secret',false);
		$ali_public_key = $this->getPost('ali_public_key',false);
		$rsa_private_key = $this->getPost('rsa_private_key',false);
		$configure3 = $this->getPost('configure3',false);
		$configure4 = $this->getPost('configure4',false);
		$active = $this->getPost('active',false);
		$overtime = $this->getPost('overtime',false);

		if (!is_string($method) || $method !== 'edit' || $id <= 0) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!is_string($payname) || trim($payname) === '' || !is_numeric($active)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$activeInt = (int)$active;
		if (!in_array($activeInt, array(0, 1), true)) {
			Helper::response(array('code' => 1000, 'msg' => '激活状态不正确'));
		}
		$exist = $this->m_payment->SelectByID('',$id);
		if (!is_array($exist) || empty($exist)) {
			Helper::response(array('code' => 1003, 'msg' => '支付渠道不存在'));
		}

		$payname = stripHTML($payname, true);
		$payname = trim(str_replace(array('<', '>', "\0"), '', $payname));
		if (function_exists('mb_substr')) {
			$payname = mb_substr($payname, 0, 55, 'UTF-8');
		} else {
			$payname = substr($payname, 0, 55);
		}
		if ($payname === '') {
			Helper::response(array('code' => 1000, 'msg' => '显示名称不能为空'));
		}

		$m=array(
			'payname'=>$payname,
			'active'=>$activeInt,
		);

		if (is_string($app_id) && strlen($app_id) <= 255) {
			$m['app_id'] = $app_id;
		}
		if(isset($payimage) && is_string($payimage) && strlen($payimage)>0){
			if (strlen($payimage) > 255 || preg_match('/[<>"\'\x00-\x20]/', $payimage)) {
				Helper::response(array('code' => 1000, 'msg' => '支付图片地址格式不正确'));
			}
			$m['payimage']=$payimage;
		}

		$sign=array('RSA','RSA2','MD5','HMAC-SHA256');
		if(isset($sign_type) AND is_string($sign_type) AND strlen($sign_type)>0 AND in_array($sign_type,$sign,true)){
			$m['sign_type']=$sign_type;
		}
		if(isset($app_secret) AND is_string($app_secret) AND strlen($app_secret)>0 AND strlen($app_secret)<=255){
			$m['app_secret']=$app_secret;
		}
		if(isset($ali_public_key) AND is_string($ali_public_key) AND strlen($ali_public_key)>0){
			$m['ali_public_key']=$ali_public_key;
		}
		if(isset($rsa_private_key) AND is_string($rsa_private_key) AND strlen($rsa_private_key)>0){
			$m['rsa_private_key']=$rsa_private_key;
		}
		if(isset($configure3) AND is_string($configure3) AND strlen($configure3)>0){
			$m['configure3']=$configure3;
		}
		if(isset($configure4) AND is_string($configure4) AND strlen($configure4)>0){
			$m['configure4']=$configure4;
		}
		if(isset($overtime) AND is_numeric($overtime)){
			$ot = (int)$overtime;
			if ($ot < 0 || $ot > 864000) {
				Helper::response(array('code' => 1000, 'msg' => '超时设置范围不正确'));
			}
			$m['overtime'] = $ot;
		}

		$u = $this->m_payment->UpdateByID($m,$id);
		if($u !== false){
			//更新缓存
			$this->m_payment->getConfig(1);
			Helper::response(array('code' => 1, 'msg' => '更新成功'));
		}else{
			Helper::response(array('code' => 1003, 'msg' => '更新失败'));
		}
	}
}
