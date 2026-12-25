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
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$id = (int)$this->get('id');
		if($id > 0){
			$data = array();
			$product=$this->m_products->SelectByID('',$id);
			if(!is_array($product) || empty($product)){
				$this->redirect('/'.ADMIN_DIR."/products");
				return FALSE;
			}
			$data['product'] = $product;
			$this->getView()->assign($data);
		}else{
            $this->redirect('/'.ADMIN_DIR."/products");
            return FALSE;
		}
    }

	//ajax
	public function ajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		$page = (int)$this->get('page');
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit');
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$pid = (int)$this->get('pid');

		if($pid > 0){
			$where = array('pid'=>$pid,'isdelete'=>0);
			$total = $this->m_products_pifa->Where($where)->Total();
			if ($total > 0) {
				$maxPage = (int)ceil($total / $limit);
				if ($page <= $maxPage) {
					$pagenum = ($page - 1) * $limit;
				} else {
					$pagenum = 0;
				}
				$items = $this->m_products_pifa->Where($where)->Limit((int)$pagenum, (int)$limit)->Order(array('qty'=>'ASC'))->Select();
				if (!is_array($items) || empty($items)) {
					$data = array('code'=>1002,'count'=>0,'data'=>array(),'msg'=>'无数据');
				} else {
					$data = array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>'有数据');
				}
			} else {
				$data = array('code'=>1001,'count'=>0,'data'=>array(),'msg'=>'无数据');
			}
		}else{
			$data = array('code'=>1001,'count'=>0,'data'=>array(),'msg'=>'参数错误');
		}
		Helper::response($data);
	}

    public function editAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$id = (int)$this->get('id');
		if($id > 0){
			$data = array();
			$pifa = $this->m_products_pifa->SelectByID('',$id);
			if(is_array($pifa) && !empty($pifa)){
				$product = $this->m_products->SelectByID('',$pifa['pid']);
				if(is_array($product) && !empty($product)){
					$data['pifa'] = $pifa;
					$data['product'] = $product;
					$this->getView()->assign($data);
					return;
				}
			}
		}
		$this->redirect('/'.ADMIN_DIR."/products");
		return FALSE;
    }


    public function addAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$pid = (int)$this->get('pid');
		if($pid > 0){
			$data = array();
			$product = $this->m_products->SelectByID('',$pid);
			if(is_array($product) && !empty($product)){
				$data['product'] = $product;
				$data['pid'] = $pid;
				$this->getView()->assign($data);
				return;
			}
		}
		$this->redirect('/'.ADMIN_DIR."/products");
		return FALSE;
    }

	public function editajaxAction()
	{
		if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method',false);
		$qty = $this->getPost('qty',false);
		$discount = $this->getPost('discount',false);
		$id = (int)$this->getPost('id',false);
		$pid = (int)$this->getPost('pid',false);
		$tag = $this->getPost('tag',false);

		if (!is_string($method) || !in_array($method, array('edit', 'add'), true)) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if (!is_numeric($qty) || (float)$qty != (int)$qty || (int)$qty < 1) {
			Helper::response(array('code' => 1001, 'msg' => '数量有误'));
		}
		if (!is_numeric($discount) || (float)$discount <= 0.0 || (float)$discount >= 1.0) {
			Helper::response(array('code' => 1002, 'msg' => '折扣有误'));
		}

		$qty = (int)$qty;
		$discount = (float)$discount;
		$tagClean = $tag;
		if (!is_string($tagClean)) {
			$tagClean = '';
		}
		$tagClean = trim(str_replace(array('<', '>', "\0"), '', stripHTML($tagClean, true)));
		if (function_exists('mb_substr')) {
			$tagClean = mb_substr($tagClean, 0, 255, 'UTF-8');
		} else {
			$tagClean = substr($tagClean, 0, 255);
		}

		$m = array(
			'qty'=>$qty,
			'discount'=>$discount,
			'tag'=>$tagClean,
		);

		if($method == 'edit'){
			if ($id <= 0) {
				Helper::response(array('code' => 1001, 'msg' => 'ID错误'));
			}
			$pifaRow = $this->m_products_pifa->Where(array('id'=>$id,'isdelete'=>0))->SelectOne();
			if (!is_array($pifaRow) || empty($pifaRow)) {
				Helper::response(array('code' => 1003, 'msg' => '记录不存在'));
			}
			$u = $this->m_products_pifa->Where(array('id'=>$id,'isdelete'=>0))->UpdateOne($m);
			if($u !== false){
				$this->syncProductDiscountFlag((int)$pifaRow['pid']);
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}else{
				Helper::response(array('code' => 1003, 'msg' => '更新失败'));
			}
		}else{
			if ($pid <= 0) {
				Helper::response(array('code' => 1001, 'msg' => '商品ID错误'));
			}
			$product = $this->m_products->Where(array('id'=>$pid,'isdelete'=>0))->SelectOne();
			if (!is_array($product) || empty($product)) {
				Helper::response(array('code' => 1001, 'msg' => '商品不存在'));
			}
			$m['addtime'] = time();
			$m['pid'] = $pid;
			$u = $this->m_products_pifa->Insert($m);
			if($u !== false){
				$this->syncProductDiscountFlag($pid);
				Helper::response(array('code' => 1, 'msg' => '新增成功'));
			}else{
				Helper::response(array('code' => 1003, 'msg' => '新增失败'));
			}
		}
	}

    public function deleteAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$id = (int)$this->get('id');
        if ($id > 0) {
			if ($this->VerifyCsrfToken()) {
				$pifaRow = $this->m_products_pifa->Where(array('id'=>$id,'isdelete'=>0))->SelectOne();
				if (!is_array($pifaRow) || empty($pifaRow)) {
					Helper::response(array('code' => 1003, 'msg' => '记录不存在或已删除', 'data' => ''));
				}
				$pid = (int)$pifaRow['pid'];
				$delete = $this->m_products_pifa->Where(array('id'=>$id,'isdelete'=>0))->UpdateOne(array('isdelete'=>1));
				if($delete !== false){
					$this->syncProductDiscountFlag($pid);
					$data = array('code' => 1, 'msg' => '删除成功', 'data' => '');
				}else{
					$data = array('code' => 1003, 'msg' => '删除失败', 'data' => '');
				}
			} else {
                $data = array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!');
            }
        } else {
            $data = array('code' => 1001, 'msg' => '缺少字段', 'data' => '');
        }
       Helper::response($data);
    }

	private function syncProductDiscountFlag($pid)
	{
		$pid = (int)$pid;
		if ($pid <= 0) {
			return;
		}
		$total = $this->m_products_pifa->Where(array('pid'=>$pid,'isdelete'=>0))->Total();
		$this->m_products->UpdateByID(array('iszhekou' => $total > 0 ? 1 : 0), $pid);
	}

}
