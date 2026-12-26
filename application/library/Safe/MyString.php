<?php
/**
 * @date 2017-11-23
 * @author zlkb.net
 * @desc 安全模块－字符串类
 */

namespace Safe;
class MyString extends \Safe\Base
{
	protected function utf8Value()
	{
		$str = $this->toStringValue();
		if ($str === '') {
			return '';
		}
		if (function_exists('mb_check_encoding') && !mb_check_encoding($str, 'UTF-8')) {
			$converted = false;
			if (function_exists('iconv')) {
				$converted = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
			}
			if (is_string($converted)) {
				$str = $converted;
			} elseif (function_exists('mb_convert_encoding')) {
				$str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
			}
			if (function_exists('mb_check_encoding') && !mb_check_encoding($str, 'UTF-8')) {
				$ascii = preg_replace('/[\x80-\xFF]+/', '', $str);
				if (is_string($ascii)) {
					$str = $ascii;
				}
			}
		}
		return $str;
	}
	
	/**
	* 去除符号（保留汉字、数字、字母）
	* 
	* return object
	*/	
	public function qufuhao()
	{
		$str = $this->utf8Value();
		$out = preg_replace('#[^\x{4e00}-\x{9fa5}A-Za-z0-9]#u','',$str);
		if (!is_string($out)) {
			$out = preg_replace('/[^A-Za-z0-9]/', '', $str);
		}
		$this->value = is_string($out) ? $out : $str;
		return $this;
	}
	 
	/**
	* 去除符号（保留数字、字母）
	* 
	* return object
	*/	
	public function qufuhao2()
	{
		$str = $this->toStringValue();
		$out = preg_replace('/[^0-9a-zA-Z]+/', '', $str);
		$this->value = is_string($out) ? $out : $str;
		return $this;
	}	 
	
}
