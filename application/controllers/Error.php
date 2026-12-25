<?php
/*
 * 功能：异常处理
 */
class ErrorController extends BasicController
{

    public function errorAction($exception)
	{
		$msg = $exception instanceof \Throwable || $exception instanceof \Exception ? $exception->getMessage() : 'Unknown error';
		$msg = str_replace(array("\r", "\n"), ' ', (string)$msg);
		$ip = getClientIP();
		$time = date('Y-m-d H:i:s');
		$file = defined('LOG_FILE') ? LOG_FILE : sys_get_temp_dir() . '/zfaka-error.log';
		if (defined('REQUEST_FILE')) {
			$dir = dirname(REQUEST_FILE);
			if (!is_dir($dir)) @mkdir($dir, 0755, true);
			@file_put_contents(REQUEST_FILE, $time . '-' . $ip . '-' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
		}
		@file_put_contents($file, $time . '-' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
		// 不向页面输出异常原文，避免泄露内部路径/SQL
		$data = array('title' => '系统异常');
		$view = $this->getView();
		if (is_object($view)) {
			$view->assign($data);
		}
	}
}
