<?php

/*
 * 功能：后台中心－配置中心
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

		$page = (int)$this->get('page', false);
		$page = $page >= 1 ? $page : 1;

		$limit = (int)$this->get('limit', false);
		if ($limit < 1 || $limit > 100) {
			$limit = 10;
		}

		$total=$this->m_config->Total();

        if ($total > 0) {
			$maxPage = (int)ceil($total / $limit);
			if ($page <= $maxPage) {
				$pagenum = ($page - 1) * $limit;
			} else {
				$pagenum = 0;
			}

			$field = array('id','name','updatetime','tag');
			$items=$this->m_config->Field($field)->Limit((int)$pagenum, (int)$limit)->Order(array('id'=>'DESC'))->Select();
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
			$item=$this->m_config->SelectByID('',$id);
			if (!is_array($item) || empty($item) || empty($item['name']) || !preg_match('/^[a-zA-Z0-9_]+$/', $item['name'])) {
				$this->redirect('/'.ADMIN_DIR."/setting");
				return FALSE;
			}
			// 历史数据可能做过一次 htmlspecialchars 入库，回显时解码一次，保存时统一存原文纯文本
			$item['value'] = htmlspecialchars_decode((string)$item['value'], ENT_QUOTES);
			$item['tag'] = htmlspecialchars_decode((string)$item['tag'], ENT_QUOTES);
			$data['item'] = $item;
			if($item['name'] AND file_exists(APP_PATH.'/application/modules/'.ADMIN_DIR.'/views/setting/tpl/'.$item['name'].'.html')){
				$tpl = 'tpl_'.$item['name'];
				$this->display($tpl, $data);
				return FALSE;
			}else{
				$this->getView()->assign($data);
			}
		}else{
            $this->redirect('/'.ADMIN_DIR."/setting");
            return FALSE;
		}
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
		$value = $this->getPost('value',false);
		$tagRaw = $this->getPost('tag',false);

		if ($method !== 'edit' || $id <= 0) {
			Helper::response(array('code' => 1002, 'msg' => '未知方法'));
		}
		if (!is_string($value)) {
			Helper::response(array('code' => 1000, 'msg' => '丢失参数'));
		}

		// 按 id 查出原配置行，完全忽略客户端提交的 name，禁止重命名或越权改其它配置项
		$orig = $this->m_config->SelectByID('', $id);
		if (!is_array($orig) || empty($orig) || empty($orig['name'])) {
			Helper::response(array('code' => 1003, 'msg' => '配置项不存在'));
		}
		$name = (string)$orig['name'];

		$check = $this->validateConfigValue($name, $value);
		if (!$check['ok']) {
			Helper::response(array('code' => 1000, 'msg' => $check['msg']));
		}
		$cleanValue = $check['value'];

		if (is_string($tagRaw)) {
			$tagClean = htmlspecialchars_decode($tagRaw, ENT_QUOTES);
		} else {
			$tagClean = htmlspecialchars_decode((string)$orig['tag'], ENT_QUOTES);
		}
		$tagClean = str_replace(array("\0", '<', '>'), '', $tagClean);

		$m = array(
			'value' => $cleanValue,
			'tag' => $tagClean,
			'updatetime' => time(),
		);

		$u = $this->m_config->UpdateByID($m, $id);
		if($u !== false){
			//更新缓存
			$this->m_config->getConfig(1);
			Helper::response(array('code' => 1, 'msg' => '更新成功'));
		}else{
			Helper::response(array('code' => 1003, 'msg' => '更新失败'));
		}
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

		$field = array('id','name','updatetime','tag');
		$items = $this->m_config->Field($field)->Order(array('id'=>'DESC'))->Select();
		if (!is_array($items) || empty($items)) {
			Helper::response(array('code' => 1004, 'msg' => '无数据，不需要修复'));
		}
		foreach($items AS $item){
			$tag = htmlspecialchars_decode((string)$item['tag'], ENT_QUOTES);
			$tag = str_replace(array("\0", '<', '>'), '', $tag);
			$this->m_config->UpdateByID(array('tag'=>$tag), (int)$item['id']);
		}
		$this->m_config->getConfig(1);
		Helper::response(array('code' => 1, 'msg' => '修复完成'));
	}

	/**
	 * 按配置 name 校验并规范化 value，返回 array('ok'=>bool, 'value'=>..., 'msg'=>...)
	 */
	private function validateConfigValue($name, $value)
	{
		$value = trim($value);

		$switch01 = array(
			'registerswitch', 'yzmswitch', 'adminyzmswitch', 'loginswitch', 'forgetpwdswitch',
			'discountswitch', 'emailswitch', 'emailsendtypeswitch', 'querycontactswitch', 'mprodcutdescriptionswitch'
		);
		if (in_array($name, $switch01, true)) {
			if (in_array($value, array('0', '1'), true)) {
				return array('ok' => true, 'value' => $value);
			}
			return array('ok' => false, 'msg' => '开关值只能是0或1');
		}

		$intNonNegative = array('limitiporder', 'limitemailorder', 'limitorderqty');
		if (in_array($name, $intNonNegative, true)) {
			if (is_numeric($value) && (float)$value >= 0 && (float)$value == (int)$value && (float)$value <= 1000000) {
				return array('ok' => true, 'value' => (string)(int)$value);
			}
			return array('ok' => false, 'msg' => '该配置必须为非负整数');
		}

		switch ($name) {
			case 'orderinputtype':
				if (in_array($value, array('1', '2'), true)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '订单必填输入框只能是1或2');

			case 'tpl':
				if (in_array($value, array('hyacinth', 'hibiscus', 'shadan', 'choice'), true)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '不支持的模板名称');

			case 'tplindex':
				if (in_array($value, array('default', 'list', 'listgroup', 'listproducttwo'), true)
					&& preg_match('/^[a-zA-Z0-9_-]+$/', $value)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '不支持的首页模板模式');

			case 'tplproduct':
				if (in_array($value, array('default', 'two'), true)
					&& preg_match('/^[a-zA-Z0-9_-]+$/', $value)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '不支持的商品详情模板模式');

			case 'mousejqtx':
				if (in_array($value, array('0', 'mousejqtxstars'), true)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '不支持的效果参数');

			case 'weburl':
				if (!preg_match('#^https?://#i', $value)) {
					return array('ok' => false, 'msg' => '网站地址必须以 http:// 或 https:// 开头');
				}
				if (!filter_var($value, FILTER_VALIDATE_URL) || empty(parse_url($value, PHP_URL_HOST))) {
					return array('ok' => false, 'msg' => '网站地址格式不正确');
				}
				if (preg_match('/[\s<>"\'`]/', $value)) {
					return array('ok' => false, 'msg' => '网站地址不能包含引号、尖括号或空白字符');
				}
				return array('ok' => true, 'value' => $value);

			case 'adminemail':
				if (!isEmail($value)) {
					return array('ok' => false, 'msg' => '管理员邮箱格式不正确');
				}
				return array('ok' => true, 'value' => strtolower($value));

			case 'orderprefix':
				if (preg_match('/^[A-Za-z0-9]{0,10}$/', $value)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '订单前缀只能由0到10位字母或数字组成');

			case 'backgroundimage':
			case 'logo':
			case 'shortcuticon':
			case 'headermenucolor':
				if ($value === '' && in_array($name, array('backgroundimage', 'shortcuticon'), true)) {
					return array('ok' => true, 'value' => '');
				}
				if ($value !== ''
					&& preg_match('/^[a-zA-Z0-9_\-\.\/\:\#\(\)\,\s]+$/', $value)
					&& !preg_match('/[<>\'"]/', $value)
					&& !preg_match('/(javascript|vbscript|data)\s*:/i', preg_replace('/\s+/', '', $value))) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '参数包含非法字符');

			case 'paysubjectswitch':
				// 允许 '0'/'1' 或自定义订单说明字符串
				if (in_array($value, array('0', '1'), true)) {
					return array('ok' => true, 'value' => $value);
				}
				if (preg_match('/^[^<>"\'\x00-\x1F]{1,32}$/', $value)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '订单说明只能是0、1或不含引号尖括号的32字以内自定义文本');

			case 'webname':
				$clean = trim(str_replace(array('<', '>'), '', $value));
				$len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
				if ($clean !== '' && $len <= 100) {
					return array('ok' => true, 'value' => $clean);
				}
				return array('ok' => false, 'msg' => '站点名称不能为空且不能超过100字符');

			case 'webdescription':
				$clean = trim(str_replace(array('<', '>'), '', $value));
				$len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
				if ($len <= 255) {
					return array('ok' => true, 'value' => $clean);
				}
				return array('ok' => false, 'msg' => '站点描述不能超过255字符');

			case 'qrserver':
				if ($value !== '' && preg_match('#^(https?://|/)[^\s<>"\'`]+$#i', $value)) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '二维码服务地址格式不正确');

			case 'notice':
			case 'ad':
			case 'layerad':
			case 'tongji':
				// 富文本/公告类配置按原文存储（后台视图用 h() 转义展示），M_Config 读取时仅解码一次
				if (strlen($value) <= 50000) {
					return array('ok' => true, 'value' => $value);
				}
				return array('ok' => false, 'msg' => '内容长度超出限制');

			default:
				$clean = str_replace(array('<', '>', "\0"), '', $value);
				if (strlen($clean) <= 2000) {
					return array('ok' => true, 'value' => $clean);
				}
				return array('ok' => false, 'msg' => '配置值长度超出限制');
		}
	}
}
