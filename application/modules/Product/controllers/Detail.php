<?php
/*
 * 功能：商品模块－商品独立页
 */

class DetailController extends ProductBasicController
{
	private $m_products;
	private $m_products_pifa;
    public function init()
    {
        parent::init();
		$this->m_products = $this->load('products');
		$this->m_products_pifa = $this->load('products_pifa');
    }

    public function indexAction()
    {
		$pid = $this->get('pid');
		if ($pid && is_numeric($pid) && (int)$pid > 0) {
			$pid = (int)$pid;
			$product = $this->m_products->Where(array('id' => $pid, 'active' => 1, 'isdelete' => 0))->SelectOne();
			if (is_array($product) && !empty($product)) {
				$category = $this->load('products_type')->Where(array('id' => (int)$product['typeid'], 'active' => 1, 'isdelete' => 0))->SelectOne();
				if (!is_array($category) || empty($category)) {
					$this->redirect('/product/');
					return FALSE;
				}
				if (strlen((string)$category['password']) > 0 && !$this->hasPasswordAccess('group', (int)$category['id'], $category['password'])) {
					$this->redirect('/product/group/?tid=' . (int)$category['id']);
					return FALSE;
				}
				$data = array();
				$data['pifa'] = '';
				if (!empty($this->config['discountswitch'])) {
					$pifa = $this->m_products_pifa->getPifa($pid);
					if (!empty($pifa)) {
						$data['pifa'] = json_encode($pifa, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
					}
				}
				if ($product['addons']) {
					$addons = array();
					foreach (explode(',', (string)$product['addons']) as $a) {
						$a = trim($a);
						if ($a !== '') $addons[] = $a;
					}
					$data['addons'] = $addons;
				} else {
					$data['addons'] = array();
				}
				if ($product['qty_switch'] > 0) {
					$product['qty'] = $product['qty_virtual'];
				}

				$data['product'] = $product;
				$data['title'] = $product['name'] . '_购买商品';
				if (strlen((string)$product['password']) > 0) {
					$this->display('password', $data);
					return FALSE;
				}
				$this->getView()->assign($data);
			} else {
				$this->redirect('/product/');
				return FALSE;
			}
		} else {
			$this->redirect('/product/');
			return FALSE;
		}
    }
}
