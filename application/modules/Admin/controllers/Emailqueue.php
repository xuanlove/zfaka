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

		$statusRaw = $this->get('status', false);
		$status = is_numeric($statusRaw) ? (int)$statusRaw : -1;

		$where = array('isdelete'=>0);

		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		// 字段白名单：不返回 content（含卡密正文）
		$field = array('id','email','subject','addtime','status','sendtime','sendresult');

		$countModel = $this->m_email_queue->Where($where);
		if ($status >= 0) {
			$countModel->Where(array('status' => $status));
		}
		$total = $countModel->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$listModel = $this->m_email_queue->Field($field)->Where($where);
			if ($status >= 0) {
				$listModel->Where(array('status' => $status));
			}
			$items = $listModel->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();

            if (!is_array($items) || empty($items)) {
                $data = array('code'=>1001,'count'=>0,'data'=>array(),'msg'=>'无数据');
            } else {
                $data = array('code'=>0,'count'=>$total,'data'=>$items,'msg'=>'有数据');
            }
        } else {
            $data = array('code'=>1000,'count'=>0,'data'=>array(),'msg'=>'无数据');
        }
		Helper::response($data);
	}

    public function deleteAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1002, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$idPost = $this->getPost('id', false);
		$idParam = ($idPost !== null && $idPost !== '') ? $idPost : $this->get('id', false);

		$intIds = array();
		if (is_numeric($idParam) && (int)$idParam > 0) {
			$intIds = array((int)$idParam);
		} elseif (is_string($idParam) && $idParam !== '') {
			$decoded = json_decode($idParam, true);
			if (is_array($decoded) && isset($decoded['ids']) && is_array($decoded['ids'])) {
				foreach ($decoded['ids'] as $v) {
					if (is_numeric($v) && (int)$v > 0) {
						$intIds[] = (int)$v;
					}
				}
			}
		}
		$intIds = array_values(array_unique($intIds));

		if (empty($intIds)) {
			Helper::response(array('code' => 1000, 'msg' => '请选中需要删除的消息'));
		}

		$delete = $this->m_email_queue->Where(array('id' => $intIds, 'isdelete' => 0))->Update(array('isdelete' => 1));
		if ($delete !== false) {
			Helper::response(array('code' => 1, 'msg' => '删除成功', 'data' => ''));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败', 'data' => ''));
    }
}
