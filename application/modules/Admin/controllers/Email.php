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

		$where = array('isdelete'=>0);

		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$total=$this->m_email->Where($where)->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			// 字段白名单：绝不返回 mailpassword 等敏感凭据
			$field = array('id','sendmail','sendname','protocol','port','isactive','host');
			$items=$this->m_email->Field($field)->Where($where)->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();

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
			$email = $this->m_email->SelectByID('',$id);
			if (!is_array($email) || empty($email)) {
				$this->redirect('/'.ADMIN_DIR."/email");
				return FALSE;
			}
			// 密码不回填明文到页面
			$email['mailpassword'] = '';
			$data['email'] = $email;
			$this->getView()->assign($data);
		}else{
            $this->redirect('/'.ADMIN_DIR."/email");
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

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$method = $this->getPost('method',false);
		$id = (int)$this->getPost('id',false);
		$sendmail = $this->getPost('sendmail',false);
		$sendname = $this->getPost('sendname',false);
		$protocol = $this->getPost('protocol',false);

		if (!is_string($method) || !in_array($method, array('edit', 'add'), true)) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!is_string($sendmail) || !isEmail($sendmail)) {
			Helper::response(array('code' => 1000, 'msg' => '发件人邮箱格式不正确'));
		}
		if (!is_string($sendname) || trim($sendname) === '') {
			Helper::response(array('code' => 1000, 'msg' => '请填写发件人昵称'));
		}
		if (!is_string($protocol) || !in_array($protocol, array('smtp', 'mail', 'sendmail'), true)) {
			Helper::response(array('code' => 1000, 'msg' => '不支持的邮件协议'));
		}
		if ($method === 'edit' && $id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => 'ID错误'));
		}

		$sendname = $this->cleanPlainText($sendname, 100);
		$m = array(
			'sendmail' => strtolower(trim($sendmail)),
			'sendname' => $sendname,
			'protocol' => $protocol
		);

		if($protocol == "smtp"){
			$mailaddress = $this->getPost('mailaddress',false);
			$mailpassword = $this->getPost('mailpassword',false);
			$host = $this->getPost('host',false);
			$port = $this->getPost('port',false);
			$smtp_crypto = $this->getPost('smtp_crypto',false);

			if (!is_string($mailaddress) || trim($mailaddress) === '' || !is_string($host) || trim($host) === '' || !is_numeric($port) || !is_numeric($smtp_crypto)) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP参数不完整'));
			}
			$host = trim($host);
			if (!preg_match('/^[a-zA-Z0-9\.\-]+$/', $host) || strlen($host) > 255) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP服务器地址格式不正确'));
			}
			$portInt = (int)$port;
			if ($portInt < 1 || $portInt > 65535) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP端口号超出有效范围(1-65535)'));
			}
			$cryptoInt = (int)$smtp_crypto;
			if (!in_array($cryptoInt, array(0, 1, 2), true)) {
				Helper::response(array('code' => 1000, 'msg' => 'SMTP加密方式不正确'));
			}
			if (!is_string($mailpassword)) {
				$mailpassword = '';
			}
			if ($method === 'add' && $mailpassword === '') {
				Helper::response(array('code' => 1000, 'msg' => '请输入邮箱密码或授权码'));
			}
			if (strlen($mailpassword) > 255) {
				Helper::response(array('code' => 1000, 'msg' => '邮箱密码长度超出限制'));
			}

			$m['mailaddress'] = trim($mailaddress);
			// 编辑时密码留空则保留原密码，不覆盖该字段
			if ($mailpassword !== '') {
				$m['mailpassword'] = $mailpassword;
			}
			$m['host'] = $host;
			$m['port'] = (string)$portInt;
			$m['smtp_crypto'] = $cryptoInt;
		}

		if($method == 'edit'){
			$exist = $this->m_email->Where(array('id'=>$id,'isdelete'=>0))->SelectOne();
			if (!is_array($exist) || empty($exist)) {
				Helper::response(array('code' => 1003, 'msg' => '邮箱配置不存在'));
			}
			$isactiveRaw = $this->getPost('isactive',false);
			$isactive = is_numeric($isactiveRaw) ? (int)$isactiveRaw : -1;
			if (!in_array($isactive, array(0, 1), true)) {
				Helper::response(array('code' => 1000, 'msg' => '激活状态参数错误'));
			}
			$m['isactive'] = $isactive;
			$u = $this->m_email->UpdateByID($m,$id);
			if($u !== false){
				$this->refreshEmailCache();
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}else{
				Helper::response(array('code' => 1003, 'msg' => '更新失败'));
			}
		}else{
			$m['isactive'] = 1;
			$m['isdelete'] = 0;
			$newId = $this->m_email->Insert($m);
			if($newId !== false){
				$this->refreshEmailCache();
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
		$id = (int)$this->get('id', false);
        if ($id > 0) {
			if ($this->VerifyCsrfToken()) {
				$delete = $this->m_email->Where(array('id'=>$id,'isdelete'=>0))->UpdateOne(array('isdelete'=>1, 'isactive'=>0));
				if($delete !== false && $delete > 0){
					$this->refreshEmailCache();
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

	private function refreshEmailCache()
	{
		// M_Email 无独立清缓存方法；直接清除缓存文件使下次读取重新查库（不触发随机选号写缓存）
		@unlink(TEMP_PATH.'email.json');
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
