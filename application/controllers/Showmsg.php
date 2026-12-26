<?php
/*
 * 功能：消息处理
 */
class ShowmsgController extends BasicController
{
 	public function init()
	{
        parent::init();
	}

	public function indexAction()
	{
		$code = $this->getParam('code', false);
		if (!in_array($code, array('error', 'success', 'warning'), true)) {
			$code = 'warning';
		}
		$msg = $this->getParam('msg', false);
		$url = $this->getParam('url', false);
		$data = array(
			'code' => $code,
			'msg' => is_string($msg) ? mb_substr($msg, 0, 200, 'UTF-8') : '',
			'url' => safeLocalUrl(is_string($url) ? $url : '/', '/'),
			'title' => '操作提示',
		);
		$this->getView()->assign($data);
	}
}
