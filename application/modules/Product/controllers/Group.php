<?php
/*
 * 功能：商品－分组
 */

class GroupController extends ProductBasicController
{
	private $m_products_type;
    public function init()
    {
        parent::init();
		$this->m_products_type = $this->load('products_type');
    }

    public function indexAction()
    {
		$tid = $this->get('tid');
		if ($tid && is_numeric($tid) && (int)$tid > 0) {
			$tid = (int)$tid;
			$products_type = $this->m_products_type->Where(array('id' => $tid, 'active' => 1, 'isdelete' => 0))->SelectOne();
			if (is_array($products_type) && !empty($products_type)) {
				$data = array();
				if (strlen((string)$products_type['password']) > 0) {
					// 若本会话已通过密码验证可直接进入普通列表，否则展示密码分类页
					if ($this->hasPasswordAccess('group', $tid, $products_type['password'])) {
						$data['products_type'] = $products_type;
						$data['title'] = $products_type['name'] . '_分类下的商品列表';
						$this->getView()->assign($data);
						return;
					}
					$data['products_type'] = $products_type;
					$data['title'] = $products_type['name'] . '_分类下的商品列表';
					$this->getView()->assign($data);
					// 模板路径统一使用 password（对应 templates/<theme>/group/password.html）
					$this->display('password', $data);
					return FALSE;
				}

				$data['products_type'] = $products_type;
				$data['title'] = $products_type['name'] . '_分类下的商品列表';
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
