<?php

/*
 * 功能：后台中心－卡密管理
 * Author:资料空白
 * Date:20180509
 */

class ProductscardController extends AdminBasicController
{
	private $m_products_card;
	private $m_products_type;
	private $m_products;
    public function init()
    {
        parent::init();
		$this->m_products_card = $this->load('products_card');
		$this->m_products = $this->load('products');
		$this->m_products_type = $this->load('products_type');
    }

    public function indexAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }

		$data = array();
		$products = $this->m_products->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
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

		$cardRaw = $this->get('card', false);
		$activeRaw = $this->get('active', false);
		$pidRaw = $this->get('pid', false);

		$card = is_string($cardRaw) ? trim($cardRaw) : '';
		if (function_exists('mb_substr')) {
			$card = mb_substr($card, 0, 100, 'UTF-8');
		} else {
			$card = substr($card, 0, 100);
		}
		$active = is_numeric($activeRaw) ? (int)$activeRaw : -1;
		$pid = is_numeric($pidRaw) ? (int)$pidRaw : 0;

		$conds = array('p1.isdelete = 0');
		$bind = array();
		if ($card !== '') {
			$conds[] = 'p1.card LIKE :card';
			$bind['card'] = '%' . $card . '%';
		}
		if ($active >= 0) {
			$conds[] = 'p1.active = :active';
			$bind['active'] = $active;
		}
		if ($pid > 0) {
			$conds[] = 'p1.pid = :pid';
			$bind['pid'] = $pid;
		}
		$whereSql = implode(' AND ', $conds);

		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$countSql = "SELECT COUNT(*) AS total FROM `t_products_card` AS p1 WHERE {$whereSql}";
		$countRes = $this->m_products_card->Query($countSql, $bind);
		$total = (is_array($countRes) && isset($countRes[0]['total'])) ? (int)$countRes[0]['total'] : 0;

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$limits = (int)$pagenum . ',' . (int)$limit;
			$sql = "SELECT p1.*,p2.name FROM `t_products_card` as p1 left join `t_products` as p2 on p1.pid=p2.id WHERE {$whereSql} Order by p1.id desc LIMIT {$limits}";
			$items = $this->m_products_card->Query($sql, $bind);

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

    public function addAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();

		$order = array('sort_num' => 'DESC');
		$products_type = $this->m_products_type->Where(array('active'=>1,'isdelete'=>0))->Order($order)->Select();
		$data['products_type'] = is_array($products_type) ? $products_type : array();

		$this->getView()->assign($data);
    }

    public function addplusAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();

		$order = array('sort_num' => 'DESC');
		$products_type = $this->m_products_type->Where(array('active'=>1,'isdelete'=>0))->Order($order)->Select();
		$data['products_type'] = is_array($products_type) ? $products_type : array();

		$this->getView()->assign($data);
    }

	public function addajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method',false);
		$pid = (int)$this->getPost('pid',false);
		$cardRaw = $this->getPost('card',false);

		if (!is_string($method) || !in_array($method, array('add', 'addplus'), true)) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($pid <= 0 || !is_string($cardRaw) || trim($cardRaw) === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$product = $this->m_products->Where(array('id' => $pid, 'isdelete' => 0))->SelectOne();
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1001, 'msg' => '商品不存在'));
		}

		if ($method === 'add') {
			$line = $this->cleanCardLine($cardRaw);
			if ($line === '') {
				Helper::response(array('code' => 1003, 'msg' => '卡密内容无效'));
			}
			$rows = array(array('pid'=>$pid, 'card'=>$line, 'addtime'=>time()));
		} else {
			$lines = preg_split('/\r\n|\r|\n/', $cardRaw);
			$rows = array();
			if (is_array($lines)) {
				$now = time();
				foreach ($lines as $line) {
					$clean = $this->cleanCardLine($line);
					if ($clean !== '') {
						$rows[] = array('pid'=>$pid, 'card'=>$clean, 'addtime'=>$now);
					}
				}
			}
		}

		if (empty($rows)) {
			Helper::response(array('code' => 1003, 'msg' => '没有卡密存在', 'data'=>array()));
		}

		$totalCount = count($rows);
		if ($totalCount > 50000) {
			Helper::response(array('code' => 1004, 'msg' => '单次添加卡密数量过多，请分批添加', 'data'=>array()));
		}

		if (!$this->m_products_card->beginTransaction()) {
			Helper::response(array('code' => 1004, 'msg' => '开启事务失败', 'data'=>array()));
		}
		try {
			foreach (array_chunk($rows, 500) as $chunk) {
				if ($this->m_products_card->MultiInsert($chunk) === false) {
					throw new \RuntimeException('Insert cards failed');
				}
			}
			$qtyUp = $this->m_products->Where(array('id'=>$pid,'stockcontrol'=>1))->Update(array('qty' => 'qty+' . (int)$totalCount), true);
			if ($qtyUp === false) {
				throw new \RuntimeException('Update qty failed');
			}
			if (!$this->m_products_card->commit()) {
				throw new \RuntimeException('Commit failed');
			}
			Helper::response(array('code' => 1, 'msg' => $method === 'add' ? '新增成功' : '成功'));
		} catch (\Throwable $e) {
			$this->m_products_card->rollBack();
			Helper::response(array('code' => 1004, 'msg' => '操作失败', 'data'=>array()));
		}
	}

	public function deleteAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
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
			Helper::response(array('code' => 1000, 'msg' => '请选中需要删除的卡密'));
		}
		if (count($intIds) > 5000) {
			$intIds = array_slice($intIds, 0, 5000);
		}

		// 仅允许删除未使用(active=0)且未删除(isdelete=0)的卡密，事务内行锁确保库存扣减与实际删除一致
		if (!$this->m_products_card->beginTransaction()) {
			Helper::response(array('code' => 1003, 'msg' => '开启事务失败'));
		}

		try {
			$deletedAny = false;
			foreach (array_chunk($intIds, 500) as $idChunk) {
				$candidates = $this->m_products_card->Field(array('id', 'pid'))
					->Where(array('id' => $idChunk, 'active' => 0, 'isdelete' => 0))
					->ForUpdate()->Select();
				if (!is_array($candidates) || empty($candidates)) {
					continue;
				}

				$byPid = array();
				foreach ($candidates as $row) {
					$p = (int)$row['pid'];
					$byPid[$p][] = (int)$row['id'];
				}

				foreach ($byPid as $pid => $cardIds) {
					$affected = $this->m_products_card->Where(array('id' => $cardIds, 'active' => 0, 'isdelete' => 0))
						->Update(array('isdelete' => 1));
					if ($affected === false) {
						throw new \RuntimeException('Delete card failed');
					}
					$dec = (int)$affected;
					if ($dec > 0) {
						$deletedAny = true;
						// 带下界保护扣减商品库存，避免扣成负数
						$uq = $this->m_products->Where(array('id' => (int)$pid, 'stockcontrol' => 1))
							->Where('qty >= ?', array($dec))
							->Update(array('qty' => 'qty-' . $dec), true);
						if ($uq === false) {
							throw new \RuntimeException('Deduct stock failed');
						}
					}
				}
			}

			if (!$deletedAny) {
				$this->m_products_card->rollBack();
				Helper::response(array('code' => 1003, 'msg' => '无可删除的未使用卡密（已使用或已删除的卡密不可删除）'));
			}

			if (!$this->m_products_card->commit()) {
				throw new \RuntimeException('Commit failed');
			}
			Helper::response(array('code' => 1, 'msg' => '成功'));
		} catch (\Throwable $e) {
			$this->m_products_card->rollBack();
			Helper::response(array('code' => 1003, 'msg' => '删除失败'));
		}
	}

	public function deleteemptyAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method', false);

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if($method === "empty"){
			$res = $this->m_products_card->Query("DELETE FROM `t_products_card` WHERE `isdelete` = 1");
			if ($res !== false) {
				Helper::response(array('code' => 1, 'msg' => '清空已删除卡密'));
			}
			Helper::response(array('code' => 1003, 'msg' => '清空失败'));
		}else{
			Helper::response(array('code' => 1002, 'msg' => '方法错误'));
		}
	}

    public function importAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
		$order = array('sort_num' => 'DESC');
		$products_type = $this->m_products_type->Where(array('active'=>1,'isdelete'=>0))->Order($order)->Select();
		$data['products_type'] = is_array($products_type) ? $products_type : array();
		$this->getView()->assign($data);
    }

	public function importajaxAction(){
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1005, 'msg' => '页面超时，请刷新页面后重试!','data'=>array()));
		}

		$pid = (int)$this->getPost('pid', false);
		if ($pid <= 0) {
			Helper::response(array('code' => 1001, 'msg' => '请选择商品','data'=>array()));
		}
		$product = $this->m_products->Where(array('id' => $pid, 'isdelete' => 0))->SelectOne();
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1001, 'msg' => '商品不存在','data'=>array()));
		}

		if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
			Helper::response(array('code' => 1000, 'msg' => '上传内容为空,请重新上传','data'=>array()));
		}
		$file = $_FILES['file'];
		if (isset($file['error']) && (is_array($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK)) {
			Helper::response(array('code' => 1000, 'msg' => '上传失败','data'=>array()));
		}
		if (!isset($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
			Helper::response(array('code' => 1000, 'msg' => '上传文件无效','data'=>array()));
		}
		$origName = isset($file['name']) && is_string($file['name']) ? $file['name'] : '';
		if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'txt') {
			Helper::response(array('code' => 1000, 'msg' => '仅支持txt文本文件','data'=>array()));
		}
		$fsize = (isset($file['size']) && !is_array($file['size'])) ? (int)$file['size'] : 0;
		if ($fsize <= 0 || $fsize > 2 * 1024 * 1024) {
			Helper::response(array('code' => 1000, 'msg' => '文件大小需在2MB以内','data'=>array()));
		}

		try{
			$txtFileData = @file_get_contents($file['tmp_name']);
			if (!is_string($txtFileData) || $txtFileData === '') {
				Helper::response(array('code' => 1003, 'msg' => '文件内容为空','data'=>array()));
			}
			//处理编码问题
			$encoding = mb_detect_encoding($txtFileData, array('UTF-8', 'GB18030', 'GB2312', 'GBK', 'UTF-16', 'UCS-2', 'BIG5', 'ASCII'), true);
			if($encoding != false){
				if($encoding === 'UTF-8' || $encoding === 'ASCII'){
					// 保持 UTF-8
				}else{
					$conv = @iconv($encoding, 'UTF-8//IGNORE', $txtFileData);
					if (is_string($conv)) {
						$txtFileData = $conv;
					}
				}
			}

			$lines = preg_split('/\r\n|\r|\n/', $txtFileData);
			$rows = array();
			$now = time();
			if (is_array($lines)) {
				foreach ($lines as $line) {
					$clean = $this->cleanCardLine($line);
					if ($clean !== '') {
						$rows[] = array('pid'=>$pid, 'card'=>$clean, 'addtime'=>$now);
					}
				}
			}

			if(empty($rows)){
				Helper::response(array('code' => 1003, 'msg' => '没有卡密存在','data'=>array()));
			}
			if (count($rows) > 50000) {
				Helper::response(array('code' => 1004, 'msg' => '单次导入卡密数量过多，请分批导入','data'=>array()));
			}

			$totalCount = count($rows);
			if (!$this->m_products_card->beginTransaction()) {
				Helper::response(array('code' => 1004, 'msg' => '开启事务失败','data'=>array()));
			}
			try {
				foreach (array_chunk($rows, 500) as $chunk) {
					if ($this->m_products_card->MultiInsert($chunk) === false) {
						throw new \RuntimeException('Import cards failed');
					}
				}
				$qtyUp = $this->m_products->Where(array('id'=>$pid,'stockcontrol'=>1))->Update(array('qty' => 'qty+' . (int)$totalCount), true);
				if ($qtyUp === false) {
					throw new \RuntimeException('Update qty failed');
				}
				if (!$this->m_products_card->commit()) {
					throw new \RuntimeException('Commit failed');
				}
				Helper::response(array('code' => 1, 'msg' => '成功'));
			} catch (\Throwable $e) {
				$this->m_products_card->rollBack();
				Helper::response(array('code' => 1004, 'msg' => '导入失败','data'=>array()));
			}
		}catch(\Exception $e) {
			Helper::response(array('code' => 1002, 'msg' => '导入失败','data'=>array()));
		}
	}

    public function downloadAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
		$products=$this->m_products->Where(array('auto'=>1,'isdelete'=>0))->Order(array('id'=>'DESC'))->Select();
		$data['products'] = is_array($products) ? $products : array();
		$this->getView()->assign($data);
    }

	public function downloadajaxAction(){
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$pid = (int)$this->getPost('pid', false);
		$activeRaw = $this->getPost('active', false);
		$active = is_numeric($activeRaw) ? (int)$activeRaw : -1;

		if (!$this->VerifyCsrfToken()) {
			$data = array('code' => 1003, 'msg' => '页面超时，请刷新页面后重试!','data'=>array());
		} elseif($pid > 0){
			try{
				$model = $this->m_products_card->Where(array('isdelete'=>0, 'pid'=>$pid));
				if ($active >= 0) {
					$model->Where(array('active' => $active));
				}
				$cards = $model->Order(array('id' => 'ASC'))->Select();
				if(is_array($cards) && !empty($cards)){
					$content = '';
					foreach($cards AS $card){
						$content .= $card['card']."\r\n";
					}
					$data = array('code' => 1, 'msg' => 'success','data'=>$content);
				}else{
					$data = array('code' => 1002, 'msg' => '没有卡密存在','data'=>array());
				}
			}catch(\Exception $e) {
				$data = array('code' => 1002, 'msg' => '导出失败','data'=>array());
			}
		}else{
			$data = array('code' => 1001, 'msg' => '请选择商品','data'=>array());
		}

		$filename = 'kami_'.date("YmdHis").'.txt';
		if($data['code']>1){
			$content = '下载失败,失败原因：'.$data['msg'];
		}else{
			$content = $data['data'];
		}
		header("Content-Type:application/force-download");
		header("Accept-Ranges:bytes");
		header("Content-Disposition:attachment;filename=".$filename);
		header("Expires: 0");
		header("Cache-Control:must-revalidate,post-check=0,pre-check=0");
		header("Pragma:public");
		echo $content;
		exit();
	}

	public function repairajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method',false);

		if (!is_string($method) || $method === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$field = array('id','card');
		$items = $this->m_products_card->Field($field)->Where(array('isdelete'=>0))->Order(array('id'=>'DESC'))->Limit(5000)->Select();
		if (!is_array($items) || empty($items)) {
			Helper::response(array('code' => 1004, 'msg' => '无数据，不需要修复'));
		}
		foreach($items AS $item){
			$card = $this->cleanCardLine((string)$item['card']);
			if ($card !== (string)$item['card']) {
				$this->m_products_card->UpdateByID(array('card'=>$card), (int)$item['id']);
			}
		}
		Helper::response(array('code' => 1, 'msg' => '修复完成'));
	}

	private function cleanCardLine($str)
	{
		if (!is_string($str)) {
			return '';
		}
		$str = trim(strip_tags($str));
		$str = preg_replace('/[\x00-\x1F\x7F]/', '', $str);
		return is_string($str) ? trim($str) : '';
	}
}
