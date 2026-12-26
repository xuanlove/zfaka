<?php

/*
 * 功能：后台中心－商品管理
 * Author:资料空白
 * Date:20180509
 */

class ProductsController extends AdminBasicController
{
	private $m_products;
	private $m_products_type;
	private $m_products_card;

	public function init()
	{
		parent::init();
		$this->m_products = $this->load('products');
		$this->m_products_type = $this->load('products_type');
		$this->m_products_card = $this->load('products_card');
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

		$total = $this->m_products->Where(array('isdelete'=>0))->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$pagenum = (int)$pagenum;
			$limit = (int)$limit;
			$tProducts = '`' . TB_PREFIX . 'products`';
			$tType = '`' . TB_PREFIX . 'products_type`';
			$sql = "SELECT p1.id,p1.name,p1.price,p1.qty,p1.auto,p1.active,p1.stockcontrol,p1.sort_num,p2.name as typename FROM {$tProducts} as p1 left join {$tType} as p2 on p1.typeid = p2.id WHERE p1.isdelete=0 Order by p1.id desc LIMIT {$pagenum},{$limit}";
			$items = $this->m_products->Query($sql);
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
		$product = $id > 0 ? $this->m_products->SelectByID('', $id) : array();
		if (is_array($product) && !empty($product)) {
			$productstype = $this->m_products_type->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
			$data = array(
				'product' => $product,
				'productstype' => is_array($productstype) ? $productstype : array(),
			);
			$this->getView()->assign($data);
		} else {
			$this->redirect('/'.ADMIN_DIR."/products");
			return FALSE;
		}
	}

	public function imgurlAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$id = (int)$this->get('id', false);
		$product = $id > 0 ? $this->m_products->SelectByID('', $id) : array();
		if (is_array($product) && !empty($product)) {
			$this->getView()->assign(array('product' => $product));
		} else {
			$this->redirect('/'.ADMIN_DIR."/products");
			return FALSE;
		}
	}

	public function imgurlajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$pid = (int)$this->getPost('pid', false);
		if ($pid <= 0) {
			Helper::response(array('code' => 1001, 'msg' => '请选择商品', 'data' => array()));
		}

		$file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : null;
		if (!$file || !isset($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_string($file['tmp_name'])) {
			Helper::response(array('code' => 1000, 'msg' => '上传失败或未选择文件', 'data' => array()));
		}

		$tmpFile = $file['tmp_name'];
		if (!is_file($tmpFile) || !is_readable($tmpFile)) {
			Helper::response(array('code' => 1000, 'msg' => '上传临时文件无效', 'data' => array()));
		}
		$maxSize = 4 * 1024 * 1024;
		$actualSize = (int)filesize($tmpFile);
		if ($actualSize <= 0 || $actualSize > $maxSize) {
			Helper::response(array('code' => 1000, 'msg' => '图片大小需在 4MB 以内', 'data' => array()));
		}

		$origName = isset($file['name']) && is_string($file['name']) ? $file['name'] : '';
		$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
		if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif'), true)) {
			Helper::response(array('code' => 1000, 'msg' => '仅支持 jpg、jpeg、png、gif 格式图片', 'data' => array()));
		}

		$product = $this->m_products->SelectByID('id', $pid);
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1001, 'msg' => '商品不存在', 'data' => array()));
		}

		$targetDir = rtrim(UPLOAD_PATH, '/\\') . '/' . CUR_DATE;
		$targetFile = '';
		$src = null;
		$dst = null;

		try {
			$info = @getimagesize($tmpFile);
			if (!is_array($info) || empty($info[0]) || empty($info[1]) || (int)$info[0] > 6000 || (int)$info[1] > 6000) {
				throw new \RuntimeException('图片尺寸无效或超过 6000x6000 像素限制');
			}
			$mime = isset($info['mime']) ? strtolower((string)$info['mime']) : '';
			$outExt = '';
			if ($mime === 'image/jpeg' && ($ext === 'jpg' || $ext === 'jpeg')) {
				$src = @imagecreatefromjpeg($tmpFile);
				$outExt = 'jpg';
			} elseif ($mime === 'image/png' && $ext === 'png') {
				$src = @imagecreatefrompng($tmpFile);
				$outExt = 'png';
			} elseif ($mime === 'image/gif' && $ext === 'gif') {
				$src = @imagecreatefromgif($tmpFile);
				$outExt = 'gif';
			} else {
				throw new \RuntimeException('图片内容格式与扩展名不匹配');
			}
			if (!$src) {
				throw new \RuntimeException('无法解析图片文件');
			}

			$w = (int)$info[0];
			$h = (int)$info[1];
			$dst = @imagecreatetruecolor($w, $h);
			if (!$dst) {
				throw new \RuntimeException('创建图片画布失败');
			}

			if ($outExt === 'png') {
				imagealphablending($dst, false);
				imagesavealpha($dst, true);
				$transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
				imagefilledrectangle($dst, 0, 0, $w - 1, $h - 1, $transparent);
			} elseif ($outExt === 'gif') {
				imagealphablending($dst, false);
				$transparentIndex = imagecolortransparent($src);
				if ($transparentIndex >= 0 && imagecolorsforindex($src, $transparentIndex)) {
					$tc = imagecolorsforindex($src, $transparentIndex);
					$tColor = imagecolorallocate($dst, (int)$tc['red'], (int)$tc['green'], (int)$tc['blue']);
					imagefilledrectangle($dst, 0, 0, $w - 1, $h - 1, $tColor);
					imagecolortransparent($dst, $tColor);
				}
			} else {
				$white = imagecolorallocate($dst, 255, 255, 255);
				imagefilledrectangle($dst, 0, 0, $w - 1, $h - 1, $white);
			}

			if (!imagecopy($dst, $src, 0, 0, 0, 0, $w, $h)) {
				throw new \RuntimeException('图片像素处理失败');
			}
			if ($outExt === 'png') {
				imagesavealpha($dst, true);
			}

			if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
				throw new \RuntimeException('上传目录创建失败');
			}

			$targetFile = $targetDir . '/' . bin2hex(random_bytes(8)) . '.' . $outExt;
			if ($outExt === 'png') {
				$saved = @imagepng($dst, $targetFile, 6);
			} elseif ($outExt === 'gif') {
				$saved = @imagegif($dst, $targetFile);
			} else {
				$saved = @imagejpeg($dst, $targetFile, 90);
			}

			if (PHP_VERSION_ID < 80500) {
				if ($src) @imagedestroy($src);
				if ($dst) @imagedestroy($dst);
			}
			$src = null;
			$dst = null;

			if (!$saved || !is_file($targetFile) || (int)filesize($targetFile) <= 0) {
				throw new \RuntimeException('图片保存失败');
			}

			$imgUrl = '/res/upload/' . CUR_DATE . '/' . basename($targetFile);
			$u = $this->m_products->UpdateByID(array('imgurl'=>$imgUrl), $pid);
			if ($u === false) {
				throw new \RuntimeException('商品图片地址更新失败');
			}
			Helper::response(array('code' => 1, 'msg' => 'success', 'img' => $imgUrl));
		} catch (\Throwable $e) {
			if (PHP_VERSION_ID < 80500) {
				if ($src) @imagedestroy($src);
				if ($dst) @imagedestroy($dst);
			}
			if ($targetFile !== '' && is_file($targetFile)) {
				@unlink($targetFile);
			}
			Helper::response(array('code' => 1000, 'msg' => $e->getMessage(), 'data' => array()));
		}
	}

	public function addAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$productstype = $this->m_products_type->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
		$this->getView()->assign(array('productstype' => is_array($productstype) ? $productstype : array()));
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
		$typeid = (int)$this->getPost('typeid', false);
		$name = $this->getPost('name', false);
		$password = $this->getPost('password', false);
		$description = $this->getPost('description', false);
		$stockcontrol = (int)$this->getPost('stockcontrol', false);
		$qty = (int)$this->getPost('qty', false);
		$qty_switch = (int)$this->getPost('qty_switch', false);
		$qty_virtual = (int)$this->getPost('qty_virtual', false);
		$qty_sell = (int)$this->getPost('qty_sell', false);
		$price = $this->getPost('price', false);
		$price_ori = $this->getPost('price_ori', false);
		$auto = (int)$this->getPost('auto', false);
		$addons = $this->getPost('addons', false);
		$active = (int)$this->getPost('active', false);
		$sort_num = (int)$this->getPost('sort_num', false);

		if (!is_string($method) || !is_string($name) || trim($name) === '' || !is_string($description) || trim(strip_tags($description)) === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数或格式不正确'));
		}
		if ($typeid <= 0 || !is_numeric($price) || (float)$price < 0.01) {
			Helper::response(array('code' => 1000, 'msg' => '商品分类或价格设置错误'));
		}
		if (!in_array($stockcontrol, array(0, 1), true) || !in_array($auto, array(0, 1), true) || !in_array($active, array(0, 1), true)) {
			Helper::response(array('code' => 1000, 'msg' => '开关参数错误'));
		}
		if (!in_array($qty_switch, array(0, 1), true)) {
			$qty_switch = 0;
		}
		$typeExists = $this->m_products_type->SelectByID('id', $typeid);
		if (!is_array($typeExists) || empty($typeExists)) {
			Helper::response(array('code' => 1000, 'msg' => '商品分类不存在'));
		}

		$description = str_replace(array("\r", "\n"), array('', ' '), $description);
		$m = array(
			'typeid'=>$typeid,
			'name'=>trim($name),
			'password'=>is_string($password) ? $password : '',
			'description'=>cleanHtml($description),
			'stockcontrol'=>$stockcontrol,
			'qty'=>max(0, $qty),
			'qty_switch'=>$qty_switch,
			'qty_virtual'=>max(0, $qty_virtual),
			'qty_sell'=>max(0, $qty_sell),
			'price'=>number_format((float)$price, 2, '.', ''),
			'price_ori'=>is_numeric($price_ori) ? number_format(max(0, (float)$price_ori), 2, '.', '') : '0.00',
			'auto'=>$auto,
			'addons'=>is_string($addons) ? getRawText($addons, false) : '',
			'active'=>$active,
			'sort_num'=>$sort_num,
		);

		if ($method === 'edit' && $id > 0) {
			$product = $this->m_products->SelectByID('id', $id);
			if (!is_array($product) || empty($product)) {
				Helper::response(array('code' => 1003, 'msg' => '商品不存在'));
			}
			if ($stockcontrol < 1) {
				$m['qty'] = 0;
			} elseif ($auto > 0) {
				unset($m['qty']);
			}
			$u = $this->m_products->UpdateByID($m, $id);
			if ($u !== false) {
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '更新失败'));
		} elseif ($method === 'add') {
			if ($auto > 0 || $stockcontrol < 1) {
				$m['qty'] = 0;
			}
			$m['addtime'] = time();
			$m['imgurl'] = '';
			$u = $this->m_products->Insert($m);
			if ($u !== false) {
				Helper::response(array('code' => 1, 'msg' => '新增成功'));
			}
			Helper::response(array('code' => 1003, 'msg' => '新增失败'));
		}
		Helper::response(array('code' => 1002, 'msg' => '未知方法'));
	}

	public function updateqtyajaxAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$pid = (int)$this->getPost('pid', false);
		if ($pid <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		$qty = (int)$this->m_products_card->Where(array('pid'=>$pid,'active'=>0,'isdelete'=>0))->Total();
		$u = $this->m_products->Where(array('id'=>$pid,'auto'=>1,'stockcontrol'=>1,'isdelete'=>0))->Update(array('qty' => $qty));
		if ($u !== false) {
			Helper::response(array('code' => 1, 'msg' => '成功'));
		}
		Helper::response(array('code' => 1003, 'msg' => '失败（请确认商品为自动发货且开启了库存控制）'));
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

		$qty = $this->m_products_card->Where(array('pid'=>$id,'active'=>0,'isdelete'=>0))->Total();
		if ($qty > 0) {
			Helper::response(array('code' => 1004, 'msg' => '存在可用卡密，请先导出并删除卡密', 'data' => ''));
		}
		$delete = $this->m_products->Where(array('id'=>$id, 'active'=>0, 'isdelete'=>0))->Update(array('isdelete'=>1));
		if ($delete !== false && $delete > 0) {
			Helper::response(array('code' => 1, 'msg' => '删除成功', 'data' => ''));
		}
		Helper::response(array('code' => 1003, 'msg' => '删除失败', 'data' => ''));
	}

	public function getlistbytidAction()
	{
		if (empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$tid = (int)$this->getPost('tid', false);
		if ($tid <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '参数错误'));
		}
		$field = array('id', 'name');
		$products = $this->m_products->Field($field)->Where(array('typeid'=>$tid,'active'=>1,'isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
		Helper::response(array('code' => 1, 'msg' => 'success', 'data' => array('products' => is_array($products) ? $products : array())));
	}
}
