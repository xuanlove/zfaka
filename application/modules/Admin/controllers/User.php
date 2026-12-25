<?php

/*
 * 功能：后台中心－用户
 * Author:资料空白
 * Date:20180509
 */

class UserController extends AdminBasicController
{
	private $m_user;
    public function init()
    {
        parent::init();
		$this->m_user = $this->load('user');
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

		$total=$this->m_user->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			// 字段白名单：绝不返回 password 哈希等敏感字段
			$field = array('id','groupid','nickname','email','qq','mobilephone','money','integral','createtime');
			$items=$this->m_user->Field($field)->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();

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


    public function deleteAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$id = (int)$this->get('id', false);

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!'));
		}
        if ($id > 0) {
			$delete = $this->m_user->DeleteByID($id);
			if ($delete !== false && $delete > 0) {
				$data = array('code' => 1, 'msg' => '删除成功', 'data' => '');
			} else {
				$data = array('code' => 1003, 'msg' => '删除失败', 'data' => '');
			}
        } else {
            $data = array('code' => 1001, 'msg' => '缺少字段', 'data' => '');
        }
       Helper::response($data);
    }
}
