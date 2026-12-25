<?php
/**
 * File: Helper.php
 * Functionality:Model, function loader, raiseError, generateSign, response(再整理)
 * Author: 资料空白
 * Date: 2018-6-8
 */
abstract class Helper {

	private static $obj;

	/**
	 * Import function
	 *
	 * @param string file to be imported
	 * @return null
	 */
	public static function import($file) {
		$function = 'F_'.ucfirst($file);
		$f_file   = FUNC_PATH.'/'.$function.'.php';

		if(file_exists($f_file)){
			Yaf\Loader::import($f_file);
			unset($file, $function, $f_file);
		}else{
			$traceInfo = debug_backtrace();
			$error = 'Function '.$file.' NOT FOUND !';
			self::raiseError($traceInfo, $error);
		}
	}
	
	/**
	 * Load model
	 * <br />After loading a model, the new instance will be added into $obj immediately,
	 * <br />which is used to make sure that the same model is only loaded once per request !
	 *
	 * @param string => model to be loaded
	 * @return new instance of $model or raiseError on failure !
	 */
	public static function load($model) {
		$path = '';

		//分组功能
		if(strpos($model, '/') !== FALSE){
			list($category, $model) = explode('/', $model);
			$path = '/'. $category;
		}
		
		$hash = md5($path . $model);

		if(isset(self::$obj[$hash])) {
			return self::$obj[$hash];
		}

		$default = FALSE;
		$file = MODEL_PATH .$path .'/M_'.ucfirst($model).'.php';
		
		if(!file_exists($file)) {
			// 加载默认模型, 减少没啥通用方法的模型
			$default = TRUE;
			$table   = strtolower($model);
			$model   = 'M_Default';
			$file    = MODEL_PATH.'/'.$model.'.php';
		}

		if(PHP_OS == 'Linux'){
			Yaf\Loader::import($file);
		}else{
			require_once $file;
		}

		try{
			if($default){
				self::$obj[$hash] = new $model($table);
			}else{
				$model = 'M_'.$model;
				self::$obj[$hash] = new $model;	
			}
			
			unset($model, $default, $table, $file, $path, $category);
			return self::$obj[$hash];
		}catch(Exception $error) {
			$traceInfo = debug_backtrace();
			$error = 'Load model '.$model.' FAILED !';
			Helper::raiseError($traceInfo, $error);
		}
	}

	/**
     * Generate sign
     * @param array $parameters
     * @return new sign
     */
    public static function generateSign($parameters){
        $signPars = '';
        foreach($parameters as $k => $v) {
            if(isset($v) && 'sign' != $k) {
                $signPars .= $k . '=' . $v . '&';
            }
        }

        $signPars .= 'key='.API_KEY;
        return strtolower(md5($signPars));
    }
	
	
	/**
	 * Response
	 * 
	 * @param string $format : json, xml, jsonp, string
	 * @param array $data: 
	 * @param boolean $die: die if set to true, default is true
	 */
	public static function response($data, $format = 'json', $die = TRUE) {
		$flags = JSON_UNESCAPED_UNICODE;
		if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}
		switch($format){
			case 'jsonp':
				$cb = isset($_GET['jsoncallback']) && is_string($_GET['jsoncallback']) ? $_GET['jsoncallback'] : '';
				if (!preg_match('/^[a-zA-Z_$][0-9a-zA-Z_$]*$/', $cb)) {
					$cb = 'callback';
				}
				if (!headers_sent()) {
					header('Content-Type: application/javascript; charset=utf-8');
					header('X-Content-Type-Options: nosniff');
				}
				$out = $cb . '(' . json_encode($data, $flags) . ')';
			break;

			case 'string':
				if (!headers_sent()) {
					header('Content-Type: text/plain; charset=utf-8');
					header('X-Content-Type-Options: nosniff');
				}
				$out = is_string($data) ? $data : (string)$data;
			break;

			default:
			case 'json':
				if (!headers_sent()) {
					header('Content-Type: application/json; charset=utf-8');
					header('X-Content-Type-Options: nosniff');
				}
				$out = json_encode($data, $flags);
				if ($out === false) {
					$out = '{"code":1000,"msg":"response encode error"}';
				}
			break;
		}

		echo $out;

		if($die){
            exit;
		}
	}


	/**
	 * Raise error and halt if it is under DEV
	 *
	 * @param string debug back trace info
	 * @param string error to display
	 * @param string error SQL statement
	 * @return null
	 */
	public static function raiseError($trace, $error, $sql = '') {
		$logDir = APP_PATH . '/log/php/';
		if (!is_dir($logDir)) {
			@mkdir($logDir, 0755, true);
		}
		$logLine = date('Y-m-d H:i:s') . ' | ' . getClientIP() . ' | SQL: ' . str_replace(array("\r", "\n"), ' ', (string)$sql) . ' | Error: ' . str_replace(array("\r", "\n"), ' ', (string)$error) . PHP_EOL;
		foreach ((array)$trace as $v) {
			$logLine .= '  at ' . (isset($v['function']) ? $v['function'] : '') . ' in ' . (isset($v['file']) ? basename($v['file']) : '') . ':' . (isset($v['line']) ? $v['line'] : 0) . PHP_EOL;
		}
		@file_put_contents($logDir . date('Y-m-d') . '-error.log', $logLine, FILE_APPEND | LOCK_EX);
		// 绝不向浏览器输出 SQL、内部路径或调用栈
		if (!headers_sent()) {
			header('HTTP/1.1 500 Internal Server Error');
		}
		exit('系统繁忙，请稍后再试');
	}

	public static function getConfig($file){
		$f = APP_PATH.'/conf/'.$file;
		if(file_exists($f)){
			return include $f;
		}else{
			$traceInfo = debug_backtrace();
			$error = 'File '.$f.' NOT FOUND ';
			self::raiseError($traceInfo, $error);
		}
	}
}