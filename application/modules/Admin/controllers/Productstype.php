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

		$page = (int)$this->get('page');
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit');
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$where = array('isdelete'=>0);

		$total=$this->m_products_type->Where($where)->Total();

        if ($total > 0) {
            $maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$items=$this->m_products_type->Where($where)->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();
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
		$id = (int)$this->get('id');
		if($id > 0){
			$data = array();
			$item=$this->m_products_type->SelectByID('',$id);
			if(!is_array($item) || empty($item)){
				$this->redirect('/'.ADMIN_DIR."/productstype");
				return FALSE;
			}
			$data['item'] = $item;
			$this->getView()->assign($data);
		}else{
            $this->redirect('/'.ADMIN_DIR."/productstype");
            return FALSE;
		}
    }

    public function addAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
		$this->getView()->assign($data);
    }

	public function editajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method', false);
		$id = (int)$this->getPost('id', false);
		$name = $this->getPost('name', false);
		$description = $this->getPost('description',false);
		$password = $this->getPost('password',false);
		$sort_num = $this->getPost('sort_num',false);
		$active = $this->getPost('active',false);

		if (!is_string($method) || !in_array($method, array('edit', 'add'), true)) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_string($name) || trim($name) === '' || !is_numeric($sort_num) || !is_numeric($active)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$name = $this->cleanPlainText($name, 55);
		$description = is_string($description) ? $this->cleanPlainText($description, 255) : '';
		$password = is_string($password) ? $this->cleanPlainText($password, 60) : '';
		$sort_num = (int)$sort_num;
		$active = (int)$active;

		if ($name === '' || !in_array($active, array(0, 1), true)) {
			Helper::response(array('code' => 1000, 'msg' => '参数格式错误'));
		}
		if ($method === 'edit' && $id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => 'ID错误'));
		}

		$m = array(
			'name'=>$name,
			'sort_num'=>$sort_num,
			'description'=>$description,
			'password'=>$password,
			'active'=>$active,
		);
		if($method == 'edit'){
			$u = $this->m_products_type->UpdateByID($m, $id);
			if($u !== false){
				$data = array('code' => 1, 'msg' => '更新成功');
			}else{
				$data = array('code' => 1003, 'msg' => '更新失败');
			}
		}else{
			$u = $this->m_products_type->Insert($m);
			if($u !== false){
				$data = array('code' => 1, 'msg' => '新增成功');
			}else{
				$data = array('code' => 1003, 'msg' => '新增失败');
			}
		}
		Helper::response($data);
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
				//检查是否存在可用的商品
				$qty = $this->m_products->Where(array('typeid'=>$id,'active'=>1,'isdelete'=>0))->Total();
				if($qty>0){
					$data = array('code' => 1004, 'msg' => '当前分类下存在可用商品，请先处理', 'data' => '');
				}else{
					//只有未激活的才可以删除
					$delete = $this->m_products_type->Where(array('id'=>$id,'active'=>0,'isdelete'=>0))->UpdateOne(array('isdelete'=>1));
					if($delete !== false && $delete > 0){
						$data = array('code' => 1, 'msg' => '删除成功', 'data' => '');
					}else{
						$data = array('code' => 1003, 'msg' => '删除失败或未满足删除条件', 'data' => '');
					}
				}
			} else {
                $data = array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!');
            }
        } else {
            $data = array('code' => 1001, 'msg' => '缺少字段', 'data' => '');
        }
       Helper::response($data);
    }

	private function cleanPlainText($val, $maxLen = 255)
	{
		if (!is_string($val)) {
			return '';
		}
		$val = stripHTML($val, true);
		$val = str_replace(array('<', '>', "\0"), '', $val);
		$val = trim($val);
		if ($maxLen > 0 && function_exists('mb_substr')) {
			$val = mb_substr($val, 0, $maxLen, 'UTF-8');
		} elseif ($maxLen > 0) {
			$val = substr($val, 0, $maxLen);
		}
		return $val;
	}
}
