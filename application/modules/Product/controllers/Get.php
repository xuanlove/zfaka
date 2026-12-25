<?php
/*
 * 功能：前台商品/分类数据接口
 */

class GetController extends ProductBasicController
{
	private $m_products;
	private $m_products_type;
	private $m_products_pifa;
    public function init()
    {
        parent::init();
		$this->m_products = $this->load('products');
		$this->m_products_type = $this->load('products_type');
		$this->m_products_pifa = $this->load('products_pifa');
    }

	private function pageParams()
	{
		$page = $this->get('page');
		$limit = $this->get('limit');
		$page = is_numeric($page) ? max(1, (int)$page) : 1;
		$limit = is_numeric($limit) ? (int)$limit : 10;
		$limit = max(1, min(50, $limit));
		return array($page, $limit);
	}

	private function maskPasswords($items)
	{
		if (!is_array($items)) return array();
		foreach ($items as $k => $p) {
			if (isset($p['password']) && strlen((string)$p['password']) > 0) {
				$items[$k]['password'] = 'hidden';
			} elseif (array_key_exists('password', $items[$k])) {
				$items[$k]['password'] = '';
			}
			if (isset($p['qty_switch']) && $p['qty_switch'] > 0 && isset($p['qty_virtual'])) {
				$items[$k]['qty'] = $p['qty_virtual'];
			}
		}
		return $items;
	}

    public function indexAction()
    {
		$tid = $this->get('tid');
		$tid = is_numeric($tid) ? (int)$tid : 0;
		if ($tid > 0) {
			$products_type = $this->m_products_type->Where(array('id' => $tid, 'active' => 1, 'isdelete' => 0))->SelectOne();
			if (!is_array($products_type) || empty($products_type)) {
				Helper::response(array('code' => 1000, 'count' => 0, 'data' => array(), 'msg' => '分类不存在'));
			}
			if (strlen((string)$products_type['password']) > 0 && !$this->hasPasswordAccess('group', $tid, $products_type['password'])) {
				$password = $this->get('password', false);
				if (!is_string($password) || $password === '') {
					Helper::response(array('code' => 1000, 'count' => 0, 'data' => array(), 'msg' => '请输入分类访问密码'));
				}
				if ($this->isPasswordRateLimited('group', $tid)) {
					Helper::response(array('code' => 1000, 'count' => 0, 'data' => array(), 'msg' => '密码错误次数过多，请稍后再试'));
				}
				if (!$this->verifyPasswordWithLimit('group', $tid, $password, (string)$products_type['password'])) {
					Helper::response(array('code' => 1000, 'count' => 0, 'data' => array(), 'msg' => '密码错误'));
				}
			}

			$where = array('active' => 1, 'isdelete' => 0, 'typeid' => $tid);
			$total = $this->m_products->Where($where)->Total();
			if ($total > 0) {
				list($page, $limit) = $this->pageParams();
				$pagenum = ($page - 1) * $limit;
				if ($pagenum >= $total) $pagenum = 0;
				$sql = 'SELECT p1.* FROM `t_products` as p1 inner join t_products_type as p2 on p1.typeid = p2.id WHERE p1.active=1 AND p1.isdelete=0 AND p2.active=1 AND p2.isdelete=0 AND p1.typeid = :tid ORDER BY p2.sort_num DESC, p1.sort_num DESC LIMIT ' . (int)$pagenum . ', ' . (int)$limit;
				$items = $this->m_products->Query($sql, array('tid' => $tid));
				if (empty($items)) {
					Helper::response(array('code' => 0, 'count' => 0, 'data' => array(), 'msg' => '无数据'));
				}
				Helper::response(array('code' => 0, 'count' => $total, 'data' => $this->maskPasswords($items), 'msg' => '有数据'));
			}
			Helper::response(array('code' => 0, 'count' => 0, 'data' => array(), 'msg' => '无数据'));
		}

		// 全部分类列表：排除密码分类商品泄露
		$total = $this->m_products->Query('SELECT COUNT(*) AS total FROM `t_products` p1 inner join `t_products_type` p2 on p1.typeid = p2.id WHERE p1.active=1 AND p1.isdelete=0 AND p2.active=1 AND p2.isdelete=0 AND (p2.password IS NULL OR p2.password = \'\')');
		$totalCount = is_array($total) && isset($total[0]['total']) ? (int)$total[0]['total'] : 0;
		if ($totalCount > 0) {
			list($page, $limit) = $this->pageParams();
			$pagenum = ($page - 1) * $limit;
			if ($pagenum >= $totalCount) $pagenum = 0;
			$sql = 'SELECT p1.* FROM `t_products` as p1 inner join `t_products_type` p2 on p1.typeid = p2.id WHERE p1.active=1 AND p1.isdelete=0 AND p2.active=1 AND p2.isdelete=0 AND (p2.password IS NULL OR p2.password = \'\') ORDER BY p2.sort_num DESC, p1.sort_num DESC LIMIT ' . (int)$pagenum . ', ' . (int)$limit;
			$items = $this->m_products->Query($sql);
			Helper::response(array('code' => 0, 'count' => $totalCount, 'data' => $this->maskPasswords($items), 'msg' => '有数据'));
		}
		Helper::response(array('code' => 0, 'count' => 0, 'data' => array(), 'msg' => '无数据'));
    }

	public function grouplistAction()
	{
		$where = array('active' => 1, 'isdelete' => 0);
		$total = $this->m_products_type->Where($where)->Total();
		if ($total > 0) {
			list($page, $limit) = $this->pageParams();
			$pagenum = ($page - 1) * $limit;
			if ($pagenum >= $total) $pagenum = 0;
			$items = $this->m_products_type->Where($where)->Order(array('sort_num' => 'DESC'))->Limit($pagenum, $limit)->Select();
			$items = $this->maskPasswords($items);
			Helper::response(array('code' => 0, 'count' => $total, 'data' => is_array($items) ? $items : array(), 'msg' => '有数据'));
		}
		Helper::response(array('code' => 0, 'count' => 0, 'data' => array(), 'msg' => '无数据'));
	}

	public function proudctlistAction()
	{
		$tidRaw = $this->getPost('tid', false);
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_scalar($tidRaw) || !is_numeric($tidRaw) || (int)$tidRaw <= 0 || !is_string($csrf_token) || $csrf_token === '') {
			Helper::response(array('code' => 1000, 'msg' => '参数错误'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$tid = (int)$tidRaw;
		$products_type = $this->m_products_type->Where(array('id' => $tid, 'active' => 1, 'isdelete' => 0))->SelectOne();
		if (!is_array($products_type) || empty($products_type)) {
			Helper::response(array('code' => 1002, 'msg' => '分类不存在'));
		}
		if (strlen((string)$products_type['password']) > 0 && !$this->hasPasswordAccess('group', $tid, $products_type['password'])) {
			$password = $this->getPost('password', false);
			if (!is_string($password) || $password === '') {
				Helper::response(array('code' => 1000, 'msg' => '请输入密码'));
			}
			if ($this->isPasswordRateLimited('group', $tid)) {
				Helper::response(array('code' => 1000, 'msg' => '密码错误次数过多，请稍后再试'));
			}
			if (!$this->verifyPasswordWithLimit('group', $tid, $password, (string)$products_type['password'])) {
				Helper::response(array('code' => 1002, 'msg' => '密码错误'));
			}
		}

		$field = array('id', 'name', 'password');
		$products = $this->m_products->Field($field)->Where(array('typeid' => $tid, 'active' => 1, 'isdelete' => 0))->Order(array('sort_num' => 'DESC'))->Select();
		$products = $this->maskPasswords($products);
		Helper::response(array('code' => 1, 'msg' => 'success', 'data' => array('products' => $products)));
	}

	public function proudctinfoAction()
	{
		$pidRaw = $this->getPost('pid', false);
		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_scalar($pidRaw) || !is_numeric($pidRaw) || (int)$pidRaw <= 0 || !is_string($csrf_token) || $csrf_token === '') {
			Helper::response(array('code' => 1000, 'msg' => '参数错误'));
		}
		if (!$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		$pid = (int)$pidRaw;
		$field = array('id', 'typeid', 'name', 'price', 'auto', 'qty', 'stockcontrol', 'description', 'addons', 'password', 'active', 'isdelete');
		$product = $this->m_products->Field($field)->Where(array('id' => $pid, 'active' => 1, 'isdelete' => 0))->SelectOne();
		if (!is_array($product) || empty($product)) {
			Helper::response(array('code' => 1002, 'msg' => '商品不存在'));
		}
		$category = $this->m_products_type->Where(array('id' => (int)$product['typeid'], 'active' => 1, 'isdelete' => 0))->SelectOne();
		if (!is_array($category) || empty($category)) {
			Helper::response(array('code' => 1002, 'msg' => '商品所属分类未开放'));
		}
		// 若分类有密码且会话未验证过，先校验分类密码（支持调用方同时携带 grouppassword）
		if (strlen((string)$category['password']) > 0 && !$this->hasPasswordAccess('group', (int)$category['id'], $category['password'])) {
			$gp = $this->getPost('grouppassword', false);
			if (!is_string($gp) || $gp === '' || !$this->verifyPasswordWithLimit('group', (int)$category['id'], $gp, (string)$category['password'])) {
				Helper::response(array('code' => 1000, 'msg' => '需要验证分类访问密码'));
			}
		}
		if (strlen((string)$product['password']) > 0 && !$this->hasPasswordAccess('product', $pid, $product['password'])) {
			$password = $this->getPost('password', false);
			if (!is_string($password) || $password === '') {
				Helper::response(array('code' => 1000, 'msg' => '请输入密码'));
			}
			if ($this->isPasswordRateLimited('product', $pid)) {
				Helper::response(array('code' => 1000, 'msg' => '密码错误次数过多，请稍后再试'));
			}
			if (!$this->verifyPasswordWithLimit('product', $pid, $password, (string)$product['password'])) {
				Helper::response(array('code' => 1002, 'msg' => '密码错误'));
			}
		}

		unset($product['password'], $product['active'], $product['isdelete'], $product['typeid']);
		$product['description'] = self::renderDescriptionHtml($product['description']);
		$product['price'] = number_format((float)$product['price'], 2, '.', '');

		$data = array('product' => $product, 'pifa' => '');
		if (!empty($this->config['discountswitch'])) {
			$pifa = $this->m_products_pifa->getPifa($pid);
			if (!empty($pifa)) $data['pifa'] = $pifa;
		}
		if (!empty($product['addons'])) {
			$addons = array();
			foreach (explode(',', (string)$product['addons']) as $a) {
				$a = trim($a);
				if ($a !== '') $addons[] = $a;
			}
			$data['addons'] = $addons;
		} else {
			$data['addons'] = array();
		}
		Helper::response(array('code' => 1, 'msg' => 'success', 'data' => $data));
	}
}
