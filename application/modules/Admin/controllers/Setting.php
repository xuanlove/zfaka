<?php

/*
 * 功能：后台中心－基础设置
 * Author:资料空白
 * Date:20180509
 */

class SettingController extends AdminBasicController
{
	private $m_config;

	public function init()
	{
		parent::init();
		$this->m_config = $this->load('config');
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

		$total = $this->m_config->Total();
		if ($total > 0) {
			$pagenum = 0;
			if ($page <= (int)ceil($total / $limit)) {
				$pagenum = ($page - 1) * $limit;
			}
			$field = array('id','name','updatetime','tag');
			$items = $this->m_config->Field($field)->Limit($pagenum, $limit)->Order(array('id'=>'DESC'))->Select();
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
		$item = $id > 0 ? $this->m_config->SelectByID('', $id) : array();
		if (!is_array($item) || empty($item)) {
			$this->redirect('/'.ADMIN_DIR."/setting");
			return FALSE;
		}

		$item['value'] = htmlspecialchars_decode((string)$item['value'], ENT_QUOTES);
		$item['tag'] = htmlspecialchars_decode((string)$item['tag'], ENT_QUOTES);
		$data = array('item' => $item);

		$name = isset($item['name']) ? (string)$item['name'] : '';
		if (preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
			$tplDir = realpath(APP_PATH . '/application/modules/' . ADMIN_DIR . '/views/setting/tpl');
			$tplFile = $tplDir ? $tplDir . '/' . $name . '.html' : '';
			if ($tplDir && is_file($tplFile) && realpath($tplFile) === $tplDir . '/' . $name . '.html') {
				$this->display('tpl/' . $name, $data);
				return FALSE;
			}
		}
		$this->getView()->assign($data);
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
		$valueRaw = $this->getPost('value', false);
		$tagRaw = $this->getPost('tag', false);

		if (!is_string($method) || $method !== 'edit' || $id <= 0 || !is_string($valueRaw)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数或参数格式错误'));
		}

		$item = $this->m_config->SelectByID('', $id);
		if (!is_array($item) || empty($item) || !isset($item['name'])) {
			Helper::response(array('code' => 1003, 'msg' => '配置项不存在'));
		}

		$name = (string)$item['name'];
		list($ok, $cleanValue, $errMsg) = $this->validateConfigValue($name, $valueRaw);
		if (!$ok) {
			Helper::response(array('code' => 1000, 'msg' => $errMsg));
		}

		$tag = is_string($tagRaw) ? getRawText($tagRaw, false) : (isset($item['tag']) ? (string)$item['tag'] : '');
		$m = array(
			'value'=>$cleanValue,
			'tag'=>$tag,
			'updatetime'=>time(),
		);

		$u = $this->m_config->UpdateByID($m, $id);
		if ($u !== false) {
			$this->m_config->getConfig(1);
			Helper::response(array('code' => 1, 'msg' => '更新成功'));
		}
		Helper::response(array('code' => 1003, 'msg' => '更新失败'));
	}

	private function validateConfigValue($name, $value)
	{
		if (!is_string($value) || strpos($value, "\0") !== false) {
			return array(false, '', '配置值格式不正确');
		}

		$boolSwitches = array(
			'yzmswitch', 'adminyzmswitch', 'loginswitch', 'registerswitch', 'forgetpwdswitch',
			'emailswitch', 'emailsendtypeswitch', 'discountswitch', 'mprodcutdescriptionswitch', 'querycontactswitch',
		);
		if (in_array($name, $boolSwitches, true)) {
			if (!in_array($value, array('0', '1'), true)) {
				return array(false, '', '开关配置值只能是 0 或 1');
			}
			return array(true, $value, '');
		}

		switch ($name) {
			case 'tpl':
				if (!in_array($value, array('hyacinth', 'hibiscus', 'shadan', 'choice'), true)) {
					return array(false, '', '整站模版不在允许范围内');
				}
				return array(true, $value, '');
			case 'tplindex':
			case 'tplproduct':
				if (!preg_match('/^[a-zA-Z0-9_-]+$/', $value)) {
					return array(false, '', '模版参数只能包含字母、数字、下划线或短横线');
				}
				return array(true, $value, '');
			case 'orderinputtype':
				if (!in_array($value, array('1', '2'), true)) {
					return array(false, '', '订单必填输入框只能是 1（邮箱）或 2（QQ）');
				}
				return array(true, $value, '');
			case 'limitorderqty':
				if (!preg_match('/^\d+$/', $value) || (int)$value > 100000) {
					return array(false, '', '单笔订单数量限制必须是非负整数');
				}
				return array(true, (string)(int)$value, '');
			case 'limitiporder':
			case 'limitemailorder':
				if (!preg_match('/^\d+$/', $value) || (int)$value > 1000000) {
					return array(false, '', '下单限制必须是非负整数');
				}
				return array(true, (string)(int)$value, '');
			case 'weburl':
				if (!preg_match('#^https?://#i', $value) || filter_var($value, FILTER_VALIDATE_URL) === false || !parse_url($value, PHP_URL_HOST)) {
					return array(false, '', '网站地址必须是合法的 http/https URL');
				}
				if (preg_match('/[<>\'"\s\\\\]/', $value)) {
					return array(false, '', '网站地址包含非法字符');
				}
				return array(true, $value, '');
			case 'adminemail':
				if (!isEmail($value)) {
					return array(false, '', '管理员邮箱格式不正确');
				}
				return array(true, $value, '');
			case 'orderprefix':
				if (!preg_match('/^[A-Za-z0-9]{0,10}$/', $value)) {
					return array(false, '', '订单前缀只能是 0~10 位英文字母或数字');
				}
				return array(true, $value, '');
			case 'logo':
			case 'shortcuticon':
			case 'backgroundimage':
				if ($value === '' && $name === 'shortcuticon') {
					return array(true, '', '');
				}
				if ($value === '' || strlen($value) > 1000 || preg_match('/[<>\'"\s\\\\]/', $value)) {
					return array(false, '', '地址为空或包含引号、尖括号、空白等非法字符');
				}
				if (preg_match('/^(javascript|data|vbscript)\s*:/i', $value) || !preg_match('#^(https?://|/(?!/))#i', $value)) {
					return array(false, '', '仅支持 http/https 地址或站内相对路径');
				}
				return array(true, $value, '');
			case 'headermenucolor':
				if (!preg_match('/^[a-zA-Z0-9_\-#]{1,50}$/', $value)) {
					return array(false, '', '配色方案格式不正确');
				}
				return array(true, $value, '');
			case 'paysubjectswitch':
				if ($value === '0' || $value === '1') {
					return array(true, $value, '');
				}
				$custom = trim($value);
				if ($custom === '' || preg_match('/[<>\'"]/u', $custom) || preg_match('/[\x00-\x1F]/', $custom)) {
					return array(false, '', '自定义订单说明不能为空且不能包含尖括号、引号或换行');
				}
				$len = function_exists('mb_strlen') ? mb_strlen($custom, 'UTF-8') : strlen($custom);
				if ($len > 100) {
					return array(false, '', '自定义订单说明不能超过 100 个字');
				}
				return array(true, $custom, '');
			case 'qrserver':
				if ($value === '' || strlen($value) > 1000 || preg_match('/[<>\'"\s\\\\]/', $value)) {
					return array(false, '', '二维码服务地址包含非法字符');
				}
				if (preg_match('/^(javascript|data|vbscript)\s*:/i', $value) || !preg_match('#^(https?://|/(?!/))#i', $value)) {
					return array(false, '', '二维码服务地址仅支持 http/https 或站内相对路径');
				}
				return array(true, $value, '');
			case 'webname':
			case 'webdescription':
				$plain = trim($value);
				if ($name === 'webname' && $plain === '') {
					return array(false, '', '站点名称不能为空');
				}
				if (strlen($plain) > 1000 || preg_match('/[<>"\']/u', $plain)) {
					return array(false, '', '站点名称/描述过长或包含尖括号、引号');
				}
				return array(true, $plain, '');
			case 'mousejqtx':
				if (!in_array($value, array('', '0', 'mousejqtxstars'), true)) {
					return array(false, '', '鼠标特效参数不正确');
				}
				return array(true, $value, '');
			default:
				if (strlen($value) > 50000) {
					return array(false, '', '配置内容过长');
				}
				return array(true, $value, '');
		}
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

		$field = array('id', 'name', 'updatetime', 'tag');
		$items = $this->m_config->Field($field)->Order(array('id'=>'DESC'))->Limit(0, 1000)->Select();
		if (!is_array($items) || empty($items)) {
			Helper::response(array('code' => 1004, 'msg' => '无数据，不需要修复'));
		}
		foreach ($items as $item) {
			$tag = htmlspecialchars_decode(getRawText((string)$item['tag'], false), ENT_QUOTES);
			$this->m_config->UpdateByID(array('tag'=>$tag), (int)$item['id']);
		}
		$this->m_config->getConfig(1);
		Helper::response(array('code' => 1, 'msg' => '修复完成'));
	}
}
