<?php

/*
 * 功能：后台中心－邮件队列
 * Author:资料空白
 * Date:20180509
 */

class EmailqueueController extends AdminBasicController
{
	private $m_email_queue;

	public function init()
	{
		parent::init();
		$this->m_email_queue = $this->load('email_queue');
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

		$where = array('isdelete'=>0);
		$status = $this->get('status', false);
		if (is_numeric($status) && (int)$status >= 0) {
			$where['status'] = (int)$status;
		}

		$page = (int)$this->get('page', false);
		if ($page < 1) $page = 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) $limit = 10;

		$total = $this->m_email_queue->Where($where)->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id', 'email', 'subject', 'addtime', 'status', 'sendtime', 'sendresult');
			$items = $this->m_email_queue->Field($field)->Where($where)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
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
			$intIds = array((int)$id);
		} else {
			$decoded = is_string($id) ? json_decode($id, true) : (is_array($id) ? $id : array());
			$rawIds = (is_array($decoded) && isset($decoded['ids']) && is_array($decoded['ids'])) ? $decoded['ids'] : array();
			$intIds = array();
			foreach ($rawIds as $v) {
				if (is_numeric($v) && (int)$v > 0) {
					$intIds[(int)$v] = (int)$v;
				}
			}
			$intIds = array_values($intIds);
		}
		if (empty($intIds)) {
			Helper::response(array('code' => 1000, 'msg' => '请选中需要删除的消息'));
		}
		if (count($intIds) > 1000) {
			$intIds = array_slice($intIds, 0, 1000);
		}

		$delete = $this->m_email_queue->Where(array('id'=>$intIds, 'isdelete'=>0))->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			Helper::response(array('code' => 1, 'msg' => '成功删除' . $delete . '条消息'));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败'));
	}
}
