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
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$products = $this->m_products->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
		$this->getView()->assign(array('products' => is_array($products) ? $products : array()));
	}

	public function ajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}

		$card = $this->get('card', false);
		$active = $this->get('active', false);
		$pid = $this->get('pid', false);

		$clauses = array('p1.isdelete = 0');
		$params = array();
		if (is_string($card) && $card !== '') {
			$clauses[] = 'p1.card LIKE :card';
			$params['card'] = '%' . $card . '%';
		}
		if (is_numeric($active) && (int)$active >= 0) {
			$clauses[] = 'p1.active = :active';
			$params['active'] = (int)$active;
		}
		if (is_numeric($pid) && (int)$pid > 0) {
			$clauses[] = 'p1.pid = :pid';
			$params['pid'] = (int)$pid;
		}
		$whereSql = implode(' AND ', $clauses);

		$page = (int)$this->get('page', false);
		if ($page < 1) $page = 1;
		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) $limit = 10;

		$tCard = '`' . TB_PREFIX . 'products_card`';
		$tProducts = '`' . TB_PREFIX . 'products`';
		$countResult = $this->m_products_card->Query("SELECT COUNT(*) AS total FROM {$tCard} AS p1 WHERE {$whereSql}", $params);
		$total = (is_array($countResult) && isset($countResult[0]['total'])) ? (int)$countResult[0]['total'] : 0;

		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$pagenum = (int)$pagenum;
			$limit = (int)$limit;
			$sql = "SELECT p1.*,p2.name FROM {$tCard} as p1 left join {$tProducts} as p2 on p1.pid=p2.id Where {$whereSql} Order by p1.id desc LIMIT {$pagenum},{$limit}";
			$items = $this->m_products_card->Query($sql, $params);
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

	public function addAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$products_type = $this->m_products_type->Where(array('active'=>1,'isdelete'=>0))->Order(array('sort_num' => 'DESC'))->Select();
		$this->getView()->assign(array('products_type' => is_array($products_type) ? $products_type : array()));
	}

	public function addplusAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$products_type = $this->m_products_type->Where(array('active'=>1,'isdelete'=>0))->Order(array('sort_num' => 'DESC'))->Select();
		$this->getView()->assign(array('products_type' => is_array($products_type) ? $products_type : array()));
	}

	public function addajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$method = $this->getPost('method', false);
		$pid = (int)$this->getPost('pid', false);
		$card = $this->getPost('card', false);
		if ($pid <= 0 || !is_string($method) || !is_string($card)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$product = $this->m_products->Where(array('id'=>$pid, 'isdelete'=>0))->SelectOne();
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1003, 'msg' => '商品不存在'));
		}

		$rows = array();
		$now = time();
		if ($method === 'add') {
			$line = getRawText($card, false);
			if ($line !== '') {
				$rows[] = array('pid'=>$pid, 'card'=>$line, 'addtime'=>$now);
			}
		} elseif ($method === 'addplus') {
			$lines = preg_split('/\r\n|\r|\n/', $card);
			if (is_array($lines)) {
				foreach ($lines as $line) {
					if (!is_string($line)) continue;
					$clean = getRawText($line, false);
					if ($clean !== '') {
						$rows[] = array('pid'=>$pid, 'card'=>$clean, 'addtime'=>$now);
					}
				}
			}
		} else {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}

		if (empty($rows)) {
			Helper::response(array('code' => 1003, 'msg' => '没有卡密存在', 'data' => array()));
		}
		if (count($rows) > 20000) {
			Helper::response(array('code' => 1003, 'msg' => '单次导入卡密数量过多，请分批导入'));
		}

		$this->importCardRows($rows, $pid, '成功');
	}

	private function importCardRows($rows, $pid, $okMsg)
	{
		$pid = (int)$pid;
		$product = $this->m_products->Field(array('id', 'stockcontrol'))->Where(array('id'=>$pid, 'isdelete'=>0))->SelectOne();
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1003, 'msg' => '商品不存在或已删除'));
		}

		if (!$this->m_products_card->beginTransaction()) {
			Helper::response(array('code' => 1004, 'msg' => '开启事务失败'));
		}
		try {
			$inserted = 0;
			foreach (array_chunk($rows, 500) as $chunk) {
				$u = $this->m_products_card->MultiInsert($chunk);
				if ($u === false) {
					throw new \RuntimeException('卡密写入失败');
				}
				$inserted += count($chunk);
			}
			if ((int)$product['stockcontrol'] === 1 && $inserted > 0) {
				$uq = $this->m_products->Where(array('id'=>$pid, 'stockcontrol'=>1, 'isdelete'=>0))
					->Update(array('qty' => 'qty+' . (int)$inserted), true);
				if ($uq === false) {
					throw new \RuntimeException('库存更新失败');
				}
			}
			if (!$this->m_products_card->commit()) {
				throw new \RuntimeException('提交事务失败');
			}
			Helper::response(array('code' => 1, 'msg' => $okMsg . '（新增' . $inserted . '张）'));
		} catch (\Throwable $e) {
			$this->m_products_card->rollBack();
			Helper::response(array('code' => 1004, 'msg' => '卡密保存失败，请稍后重试', 'data' => array()));
		}
	}

	public function deleteAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$id = $this->get('id', false);
		$intIds = array();
		if (is_numeric($id) && (int)$id > 0) {
			$intIds[] = (int)$id;
		} else {
			$decoded = is_string($id) ? json_decode($id, true) : (is_array($id) ? $id : array());
			$rawIds = array();
			if (is_array($decoded)) {
				$rawIds = isset($decoded['ids']) && is_array($decoded['ids']) ? $decoded['ids'] : $decoded;
			}
			foreach ($rawIds as $v) {
				if (is_numeric($v) && (int)$v > 0) {
					$intIds[(int)$v] = (int)$v;
				}
			}
			$intIds = array_values($intIds);
		}
		if (empty($intIds)) {
			Helper::response(array('code' => 1000, 'msg' => '请选中需要删除的卡密'));
		}
		if (count($intIds) > 1000) {
			$intIds = array_slice($intIds, 0, 1000);
		}

		if (!$this->m_products_card->beginTransaction()) {
			Helper::response(array('code' => 1003, 'msg' => '开启事务失败'));
		}
		try {
			$cards = $this->m_products_card->Where(array('id'=>$intIds, 'active'=>0, 'isdelete'=>0))
				->Order(array('id'=>'ASC'))->ForUpdate()->Select();
			if (!is_array($cards) || empty($cards)) {
				$this->m_products_card->rollBack();
				Helper::response(array('code' => 1003, 'msg' => '删除失败：仅未使用且未删除的卡密允许删除'));
			}

			$byPid = array();
			foreach ($cards as $c) {
				$cpid = (int)$c['pid'];
				$byPid[$cpid][] = (int)$c['id'];
			}

			$totalDeleted = 0;
			foreach ($byPid as $cpid => $cardIds) {
				$u = $this->m_products_card->Where(array('id'=>$cardIds, 'active'=>0, 'isdelete'=>0))
					->Update(array('isdelete'=>1));
				if ($u === false) {
					throw new \RuntimeException('删除卡密失败');
				}
				$u = (int)$u;
				if ($u < 1) {
					continue;
				}
				$totalDeleted += $u;

				$product = $this->m_products->Field(array('id', 'stockcontrol', 'qty'))
					->Where(array('id'=>(int)$cpid))->ForUpdate()->SelectOne();
				if (is_array($product) && !empty($product) && (int)$product['stockcontrol'] === 1) {
					$uq = $this->m_products->Where(array('id'=>(int)$cpid, 'stockcontrol'=>1))
						->Where('qty >= ?', array($u))
						->Update(array('qty' => 'qty-' . $u), true);
					if ($uq === false || $uq < 1) {
						throw new \RuntimeException('库存扣减失败或库存不足');
					}
				}
			}

			if ($totalDeleted < 1) {
				throw new \RuntimeException('没有卡密被删除');
			}
			if (!$this->m_products_card->commit()) {
				throw new \RuntimeException('提交事务失败');
			}
			Helper::response(array('code' => 1, 'msg' => '成功删除' . $totalDeleted . '张未使用卡密'));
		} catch (\Throwable $e) {
			$this->m_products_card->rollBack();
			Helper::response(array('code' => 1003, 'msg' => '删除失败（卡密状态或库存已变化）'));
		}
	}

	public function deleteemptyAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$method = $this->getPost('method', false);
		if ($method !== 'empty') {
			Helper::response(array('code' => 1002, 'msg' => '方法错误'));
		}
		$u = $this->m_products_card->Where(array('isdelete' => 1))->Delete();
		if ($u !== false) {
			Helper::response(array('code' => 1, 'msg' => '清空已删除卡密完成'));
		}
		Helper::response(array('code' => 1003, 'msg' => '清空失败'));
	}

	public function importAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$products_type = $this->m_products_type->Where(array('active'=>1,'isdelete'=>0))->Order(array('sort_num' => 'DESC'))->Select();
		$this->getView()->assign(array('products_type' => is_array($products_type) ? $products_type : array()));
	}

	public function importajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1005, 'msg' => '页面超时，请刷新页面后重试!', 'data' => array()));
		}

		$pid = (int)$this->getPost('pid', false);
		if ($pid <= 0) {
			Helper::response(array('code' => 1001, 'msg' => '请选择商品', 'data' => array()));
		}
		$file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : null;
		if (!$file || !isset($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_string($file['tmp_name']) || !is_file($file['tmp_name'])) {
			Helper::response(array('code' => 1000, 'msg' => '上传内容为空,请重新上传', 'data' => array()));
		}
		if ((int)filesize($file['tmp_name']) <= 0 || (int)filesize($file['tmp_name']) > 2 * 1024 * 1024) {
			Helper::response(array('code' => 1000, 'msg' => '导入文件大小需在 2MB 以内', 'data' => array()));
		}
		$ext = isset($file['name']) && is_string($file['name']) ? strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) : '';
		if ($ext !== 'txt') {
			Helper::response(array('code' => 1000, 'msg' => '仅允许导入 txt 文件', 'data' => array()));
		}

		try {
			$txtFileData = @file_get_contents($file['tmp_name']);
			if (!is_string($txtFileData)) {
				throw new \RuntimeException('读取文件失败');
			}
			if (substr($txtFileData, 0, 3) === "\xEF\xBB\xBF") {
				$txtFileData = substr($txtFileData, 3);
			}
			if (function_exists('mb_detect_encoding')) {
				$encoding = mb_detect_encoding($txtFileData, array('UTF-8', 'GB18030', 'GB2312', 'GBK', 'UTF-16', 'UCS-2', 'BIG5', 'ASCII'), true);
				if ($encoding !== false && !in_array($encoding, array('UTF-8', 'ASCII'), true)) {
					$converted = @iconv($encoding, 'UTF-8//IGNORE', $txtFileData);
					if (is_string($converted)) {
						$txtFileData = $converted;
					}
				}
			}

			$rows = array();
			$now = time();
			$lines = preg_split('/\r\n|\r|\n/', (string)$txtFileData);
			if (is_array($lines)) {
				foreach ($lines as $line) {
					if (!is_string($line)) continue;
					$clean = getRawText($line, false);
					if ($clean !== '') {
						$rows[] = array('pid'=>$pid, 'card'=>$clean, 'addtime'=>$now);
					}
				}
			}
			if (empty($rows)) {
				Helper::response(array('code' => 1003, 'msg' => '没有卡密存在', 'data' => array()));
			}
			if (count($rows) > 50000) {
				Helper::response(array('code' => 1003, 'msg' => '文件内卡密数量过多，请拆分导入'));
			}
			$this->importCardRows($rows, $pid, '导入成功');
		} catch (\Throwable $e) {
			Helper::response(array('code' => 1002, 'msg' => '导入文件处理失败', 'data' => array()));
		}
	}

	public function downloadAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$products = $this->m_products->Where(array('auto'=>1,'isdelete'=>0))->Order(array('id'=>'DESC'))->Select();
		$this->getView()->assign(array('products' => is_array($products) ? $products : array()));
	}

	public function downloadajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$pid = (int)$this->getPost('pid', false);
		$active = $this->getPost('active', false);
		if ($pid <= 0 || !$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1003, 'msg' => '参数或页面令牌错误，请刷新页面后重试'));
		}

		$where = array('isdelete'=>0, 'pid'=>$pid);
		if (is_numeric($active) && (int)$active >= 0) {
			$where['active'] = (int)$active;
		}
		$cards = $this->m_products_card->Field(array('card'))->Where($where)->Order(array('id'=>'ASC'))->Limit(0, 50000)->Select();

		if (!is_array($cards) || empty($cards)) {
			$content = '下载失败：没有符合条件的卡密存在';
		} else {
			$lines = array();
			foreach ($cards as $card) {
				$lines[] = (string)$card['card'];
			}
			$content = implode("\r\n", $lines) . "\r\n";
		}

		$filename = 'cards_' . date('YmdHis') . '.txt';
		if (!headers_sent()) {
			header('Content-Type: text/plain; charset=utf-8');
			header('Accept-Ranges: bytes');
			header('Content-Disposition: attachment; filename="' . $filename . '"');
			header('Content-Length: ' . strlen($content));
			header('Expires: 0');
			header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
			header('Pragma: public');
		}
		echo $content;
		exit();
	}

	public function repairajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$method = $this->getPost('method', false);
		if (!is_string($method) || $method === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$field = array('id', 'card');
		$items = $this->m_products_card->Field($field)->Order(array('id'=>'DESC'))->Limit(0, 50000)->Select();
		if (!is_array($items) || empty($items)) {
			Helper::response(array('code' => 1004, 'msg' => '无数据，不需要修复'));
		}
		foreach ($items as $item) {
			$card = getRawText((string)$item['card'], false);
			if ($card !== (string)$item['card']) {
				$this->m_products_card->UpdateByID(array('card'=>$card), (int)$item['id']);
			}
		}
		Helper::response(array('code' => 1, 'msg' => '修复完成'));
	}
}
