<?php

/*
 * 功能：后台中心－邮箱设置
 * Author:资料空白
 * Date:20180509
 */

class EmailController extends AdminBasicController
{
	private $m_email;

	public function init()
	{
		parent::init();
		$this->m_email = $this->load('email');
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

		$where = array('isdelete'=>0);
		$total = $this->m_email->Where($where)->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id', 'sendmail', 'sendname', 'protocol', 'port', 'isactive', 'host');
			$items = $this->m_email->Field($field)->Where($where)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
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
		$email = $id > 0 ? $this->m_email->Where(array('id'=>$id, 'isdelete'=>0))->SelectOne() : array();
		if (is_array($email) && !empty($email)) {
			unset($email['mailpassword']);
			$this->getView()->assign(array('email' => $email));
		} else {
			$this->redirect('/'.ADMIN_DIR."/email");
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
		$sendmail = $this->getPost('sendmail', false);
		$sendname = $this->getPost('sendname', false);
		$protocol = $this->getPost('protocol', false);

		if (!is_string($method) || ($method !== 'edit' && $method !== 'add') || !is_string($sendmail) || !isEmail($sendmail) || !is_string($sendname) || trim($sendname) === '' || !is_string($protocol) || !in_array($protocol, array('smtp', 'mail', 'sendmail'), true)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数或邮箱/协议格式不正确'));
		}
		if ($method === 'edit' && $id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '邮箱配置ID错误'));
		}

		$sendname = str_replace(array("\r", "\n"), '', trim($sendname));
		$m = array(
			'sendmail'=>trim($sendmail),
			'sendname'=>$sendname,
			'protocol'=>$protocol,
		);

		if ($protocol === 'smtp') {
			$mailaddress = $this->getPost('mailaddress', false);
			$mailpassword = $this->getPost('mailpassword', false);
			$host = $this->getPost('host', false);
			$port = $this->getPost('port', false);
			$smtpCrypto = $this->getPost('smtp_crypto', false);

			if (!is_string($mailaddress) || $mailaddress === '' || preg_match('/\s/', $mailaddress)) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP邮箱账号格式不正确'));
			}
			if (!is_string($host) || !preg_match('/^[A-Za-z0-9.\-]{1,255}$/', $host)) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP服务器地址不正确'));
			}
			if (!is_numeric($port) || (int)$port < 1 || (int)$port > 65535) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP端口号不正确'));
			}
			if (!is_numeric($smtpCrypto) || !in_array((int)$smtpCrypto, array(0, 1, 2), true)) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP加密方式不正确'));
			}
			if ($method === 'add' && (!is_string($mailpassword) || $mailpassword === '')) {
				Helper::response(array('code' => 1000, 'msg' => '新增SMTP邮箱必须填写邮箱密码/授权码'));
			}

			$m['mailaddress'] = $mailaddress;
			$m['host'] = $host;
			$m['port'] = (string)(int)$port;
			$m['smtp_crypto'] = (int)$smtpCrypto;
			if (is_string($mailpassword) && $mailpassword !== '') {
				if (strlen($mailpassword) > 255) {
					Helper::response(array('code' => 1000, 'msg' => '邮箱密码长度不能超过255字符'));
				}
				$m['mailpassword'] = $mailpassword;
			}
		}

		if ($method === 'edit') {
			$exist = $this->m_email->Where(array('id'=>$id, 'isdelete'=>0))->SelectOne();
			if (!is_array($exist) || empty($exist)) {
				Helper::response(array('code' => 1003, 'msg' => '邮箱配置不存在'));
			}
			$isactive = (int)$this->getPost('isactive', false);
			$m['isactive'] = in_array($isactive, array(0, 1), true) ? $isactive : 0;
			$u = $this->m_email->UpdateByID($m, $id);
			if ($u !== false) {
				$this->clearEmailCache();
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '更新失败'));
		}

		$m['isactive'] = 1;
		$m['isdelete'] = 0;
		$newId = $this->m_email->Insert($m);
		if ($newId !== false && $newId > 0) {
			$this->clearEmailCache();
			Helper::response(array('code' => 1, 'msg' => '新增成功'));
		}
		Helper::response(array('code' => 1003, 'msg' => '新增失败'));
	}

	private function clearEmailCache()
	{
		@unlink(TEMP_PATH . 'email.json');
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
		$delete = $this->m_email->Where(array('id'=>$id, 'isdelete'=>0))->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			$this->clearEmailCache();
			Helper::response(array('code' => 1, 'msg' => '删除成功', 'data' => ''));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败', 'data' => ''));
	}
}
