<?php
/*
 * 功能：图形验证码
 */
class CaptchaController extends BasicController
{
    public function init()
	{
		\Yaf\Dispatcher::getInstance()->disableView();
    }

    public function indexAction()
	{
        $t = $this->get('t', false);
		$allowed = array('login', 'adminlogin', 'register', 'forgetpwd', 'productquery');
		if (!is_string($t) || !in_array($t, $allowed, true)) {
			$t = 'login';
		}
		$l_captcha = new \Captcha\Captcha();
		$code = $l_captcha->getPhrase();
		$this->setSession($t . 'Captcha', (string)$code);
		header('Content-Type: image/jpeg');
		header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
		$l_captcha->build()->output();
		exit();
    }

    public function checkAction()
	{
		$t = $this->get('t', false);
		if (!is_string($t) || !in_array($t, array('login', 'adminlogin', 'register', 'forgetpwd', 'productquery'), true)) {
			Helper::response(array('code' => 0, 'msg' => '参数错误'));
		}
		if ($this->checkCaptcha($t)) {
			$data = array('code' => 1, 'msg' => 'success');
		} else {
			$data = array('code' => 0, 'msg' => 'failed');
		}
		Helper::response($data);
    }
}
