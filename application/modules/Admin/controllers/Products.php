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
		$total = $this->m_products->Where($where)->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$limits = (int)$pagenum . ',' . (int)$limit;
			$sql = "SELECT p1.id,p1.name,p1.price,p1.qty,p1.auto,p1.active,p1.stockcontrol,p1.sort_num,p2.name as typename FROM `t_products` as p1 left join `t_products_type` as p2 on p1.typeid = p2.id WHERE p1.isdelete=0 Order by p1.id desc LIMIT {$limits}";
			$items = $this->m_products->Query($sql);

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
			$product=$this->m_products->SelectByID('',$id);
			if(!is_array($product) || empty($product)){
				$this->redirect('/'.ADMIN_DIR."/products");
				return FALSE;
			}
			$data['product'] = $product;

			$productstype=$this->m_products_type->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
			$data['productstype'] = is_array($productstype) ? $productstype : array();

			$this->getView()->assign($data);
		}else{
            $this->redirect('/'.ADMIN_DIR."/products");
            return FALSE;
		}
    }

	//图片管理
    public function imgurlAction()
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

	public function imgurlajaxAction()
	{
        if ($this->AdminUser==FALSE OR empty($this->AdminUser['id'])) {
			Helper::response(array('code' => 1000, 'msg' => '请登录'));
        }
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$pid = (int)$this->getPost('pid');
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
			Helper::response(array('code' => 1000, 'msg' => '上传失败，错误码:' . (int)$file['error']));
		}
		if (!isset($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
			Helper::response(array('code' => 1000, 'msg' => '上传文件无效'));
		}
		$size = (isset($file['size']) && !is_array($file['size'])) ? (int)$file['size'] : 0;
		if ($size <= 0 || $size > 4 * 1024 * 1024) {
			Helper::response(array('code' => 1000, 'msg' => '图片大小不能超过4MB'));
		}

		$origName = isset($file['name']) && is_string($file['name']) ? $file['name'] : '';
		$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
		$allowedExt = array('jpg', 'jpeg', 'png', 'gif');
		if (!in_array($ext, $allowedExt, true)) {
			Helper::response(array('code' => 1000, 'msg' => '仅支持 jpg、jpeg、png、gif 格式图片'));
		}

		$tmpName = $file['tmp_name'];
		$imginfo = @getimagesize($tmpName);
		if (!is_array($imginfo) || !isset($imginfo[0], $imginfo[1], $imginfo[2])) {
			Helper::response(array('code' => 1000, 'msg' => '文件不是有效的图片'));
		}
		$width = (int)$imginfo[0];
		$height = (int)$imginfo[1];
		$type = (int)$imginfo[2];
		if ($width < 1 || $height < 1 || $width > 6000 || $height > 6000) {
			Helper::response(array('code' => 1000, 'msg' => '图片尺寸超出允许范围(最大6000x6000)'));
		}

		$src = false;
		$targetExt = '.jpg';
		if ($type === IMAGETYPE_JPEG && in_array($ext, array('jpg', 'jpeg'), true)) {
			$src = @imagecreatefromjpeg($tmpName);
			$targetExt = '.jpg';
		} elseif ($type === IMAGETYPE_PNG && $ext === 'png') {
			$src = @imagecreatefrompng($tmpName);
			$targetExt = '.png';
		} elseif ($type === IMAGETYPE_GIF && $ext === 'gif') {
			$src = @imagecreatefromgif($tmpName);
			$targetExt = '.gif';
		} else {
			Helper::response(array('code' => 1000, 'msg' => '图片格式与扩展名不匹配'));
		}

		if (!$src) {
			Helper::response(array('code' => 1000, 'msg' => '图片解析失败'));
		}

		$targetDir = rtrim(UPLOAD_PATH, '/\\') . '/' . CUR_DATE;
		if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
			imagedestroy($src);
			Helper::response(array('code' => 1000, 'msg' => '上传目录创建失败'));
		}

		$newFileName = bin2hex(random_bytes(8)) . $targetExt;
		$targetFile = $targetDir . '/' . $newFileName;

		$writeOk = false;
		if ($type === IMAGETYPE_JPEG) {
			$writeOk = @imagejpeg($src, $targetFile, 90);
		} elseif ($type === IMAGETYPE_PNG) {
			$writeOk = @imagepng($src, $targetFile, 6);
		} elseif ($type === IMAGETYPE_GIF) {
			$writeOk = @imagegif($src, $targetFile);
		}
		imagedestroy($src);

		if (!$writeOk || !is_file($targetFile) || filesize($targetFile) <= 0) {
			@unlink($targetFile);
			Helper::response(array('code' => 1000, 'msg' => '图片处理失败'));
		}
		@chmod($targetFile, 0644);

		$img = '/res/upload/' . CUR_DATE . '/' . $newFileName;
		$u = $this->m_products->UpdateByID(array('imgurl' => $img), $pid);
		if ($u === false) {
			@unlink($targetFile);
			Helper::response(array('code' => 1003, 'msg' => '保存图片地址失败'));
		}

		Helper::response(array('code' => 1, 'msg' => 'success', 'img' => $img));
	}


    public function addAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }

		$data = array();
		$productstype=$this->m_products_type->Where(array('isdelete'=>0))->Order(array('sort_num'=>'DESC'))->Select();
		$data['productstype'] = is_array($productstype) ? $productstype : array();
		$this->getView()->assign($data);
    }

	public function editajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$method = $this->getPost('method',false);
		$id = (int)$this->getPost('id',false);
		$typeid = (int)$this->getPost('typeid',false);
		$name = $this->getPost('name',false);
		$password = $this->getPost('password',false);
		$description = $this->getPost('description',false);
		$stockcontrol = $this->getPost('stockcontrol',false);
		$qty = $this->getPost('qty',false);
		$qty_switch = $this->getPost('qty_switch',false);
		$qty_virtual = $this->getPost('qty_virtual',false);
		$qty_sell = $this->getPost('qty_sell',false);
		$price = $this->getPost('price',false);
		$price_ori = $this->getPost('price_ori',false);
		$auto = $this->getPost('auto',false);
		$addons = $this->getPost('addons',false);
		$active = $this->getPost('active',false);
		$sort_num = $this->getPost('sort_num',false);

		if (!is_string($method) || !in_array($method, array('edit', 'add'), true)) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		if ($typeid <= 0 || !is_string($name) || trim($name) === '' || !is_string($description) || trim($description) === '') {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		if (($qty === null || $qty === '') && is_numeric($stockcontrol) && (int)$stockcontrol < 1) {
			$qty = 0;
		}
		if (!is_numeric($stockcontrol) || !is_numeric($qty) || !is_numeric($qty_switch) || !is_numeric($qty_virtual) || !is_numeric($qty_sell)
			|| !is_numeric($price) || !is_numeric($price_ori) || !is_numeric($auto) || !is_numeric($active) || !is_numeric($sort_num)) {
			Helper::response(array('code' => 1000, 'msg' => '数值参数格式错误'));
		}
		$price = (float)$price;
		$price_ori = (float)$price_ori;
		if ($price < 0.01 || $price > 99999999 || $price_ori < 0 || $price_ori > 99999999) {
			Helper::response(array('code' => 1000, 'msg' => '价格设置错误'));
		}
		$stockcontrol = (int)$stockcontrol;
		$qty = (int)$qty;
		$qty_switch = (int)$qty_switch;
		$qty_virtual = (int)$qty_virtual;
		$qty_sell = (int)$qty_sell;
		$auto = (int)$auto;
		$active = (int)$active;
		$sort_num = (int)$sort_num;
		if (!in_array($stockcontrol, array(0, 1), true) || !in_array($auto, array(0, 1), true) || !in_array($active, array(0, 1), true)
			|| !in_array($qty_switch, array(0, 1), true) || $qty < 0 || $qty_virtual < 0 || $qty_sell < 0) {
			Helper::response(array('code' => 1000, 'msg' => '库存或开关参数超出范围'));
		}
		if ($method === 'edit' && $id <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '商品ID错误'));
		}

		$name = $this->cleanPlainText($name, 255);
		if ($name === '') {
			Helper::response(array('code' => 1000, 'msg' => '商品名称不能为空'));
		}
		$password = is_string($password) ? $this->cleanPlainText($password, 60) : '';
		$description = str_replace(array("\r", "\n", "\t"), '', $description);
		$description = cleanHtml($description);
		$addonsClean = '';
		if (is_string($addons) && $addons !== '') {
			$parts = array();
			foreach (explode(',', $addons) as $part) {
				$part = $this->cleanPlainText($part, 50);
				if ($part !== '') {
					$parts[] = $part;
				}
			}
			$addonsClean = implode(',', $parts);
		}

		$m = array(
			'typeid'=>$typeid,
			'name'=>$name,
			'password'=>$password,
			'description'=>htmlspecialchars($description, ENT_QUOTES, 'UTF-8'),
			'stockcontrol'=>$stockcontrol,
			'qty'=>$qty,
			'qty_switch'=>$qty_switch,
			'qty_virtual'=>$qty_virtual,
			'qty_sell'=>$qty_sell,
			'price'=>$price,
			'price_ori'=>$price_ori,
			'auto'=>$auto,
			'addons'=>$addonsClean,
			'active'=>$active,
			'sort_num'=>$sort_num,
		);

		if($method == 'edit'){
			//修正库存问题,如果不控制库存，库存默认为０
			if($stockcontrol < 1){
				$m['qty'] = 0;
			}else{
				//修正库存问题,在更新商品时,如果是自动发货商品,库存不能修改
				if($auto > 0){
					unset($m['qty']);
				}
			}
			$u = $this->m_products->UpdateByID($m, $id);
			if($u !== false){
				Helper::response(array('code' => 1, 'msg' => '更新成功'));
			}else{
				Helper::response(array('code' => 1003, 'msg' => '更新失败'));
			}
		}else{
			//修正库存问题,在添加新商品时,如果是自动发货商品,库存默认为0
			if($auto > 0 OR $stockcontrol < 1){
				$m['qty'] = 0;
			}
			$m['addtime'] = time();
			$m['imgurl'] = "";
			$u = $this->m_products->Insert($m);
			if($u !== false){
				Helper::response(array('code' => 1, 'msg' => '新增成功'));
			}else{
				Helper::response(array('code' => 1003, 'msg' => '新增失败'));
			}
		}
	}

	public function updateqtyajaxAction()
	{
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$pid = (int)$this->getPost('pid',false);

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($pid <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}
		$qty = $this->m_products_card->Where(array('pid'=>$pid,'active'=>0,'isdelete'=>0))->Total();
		$qty_m = array('qty' => (int)$qty);
		$u = $this->m_products->Where(array('id'=>$pid,'auto'=>1,'stockcontrol'=>1))->Update($qty_m);
		if($u !== false){
			Helper::response(array('code' => 1, 'msg' => '成功'));
		}else{
			Helper::response(array('code' => 1003, 'msg' => '失败'));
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
				//检查是否存在可用的卡密
				$qty = $this->m_products_card->Where(array('pid'=>$id,'active'=>0,'isdelete'=>0))->Total();
				if($qty>0){
					$data = array('code' => 1004, 'msg' => '存在可用卡密，请先导出并删除卡密', 'data' => '');
				}else{
					//只有未激活的才可以删除
					$delete = $this->m_products->Where(array('id'=>$id,'active'=>0,'isdelete'=>0))->UpdateOne(array('isdelete'=>1));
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

    public function getlistbytidAction()
    {
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $data = array('code' => 1000, 'msg' => '请登录');
			Helper::response($data);
        }
		$tid = (int)$this->getPost('tid');

		if (!$this->VerifyCsrfToken()) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if ($tid <= 0) {
			Helper::response(array('code' => 1000, 'msg' => '参数错误'));
		}
		$order = array('sort_num' => 'DESC');
		$field = array('id', 'name');
		$products = $this->m_products->Field($field)->Where(array('typeid'=>$tid,'active'=>1,'isdelete'=>0))->Order($order)->Select();
		$data = array('products' => is_array($products) ? $products : array());
		Helper::response(array('code' => 1, 'msg' => 'success','data'=>$data));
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
