<?php
/**
 * @date 2017-11-23
 * @author zlkb.net
 * @desc 安全模块－字符串类
 */

namespace Safe;
class MyString extends \Safe\Base
{
	private function cleanUtf8()
	{
		$value = $this->stringValue();
		if ($value === '') {
			return '';
		}
		$valid = function_exists('mb_check_encoding')
			? mb_check_encoding($value, 'UTF-8')
			: (preg_match('//u', $value) === 1);
		if (!$valid) {
			$converted = false;
			if (function_exists('iconv')) {
				$converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
			}
			if (!is_string($converted) && function_exists('mb_convert_encoding')) {
				$converted = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
			}
			if (!is_string($converted)) {
				$converted = '';
			}
			$stillValid = function_exists('mb_check_encoding')
				? mb_check_encoding($converted, 'UTF-8')
				: (preg_match('//u', $converted) === 1);
			$value = $stillValid ? $converted : '';
		}
		return $value;
	}

	/**
	* 去除符号（保留汉字、数字、字母）
	*
	* return object
	*/
	public function qufuhao()
	{
		$value = $this->cleanUtf8();
		$result = preg_replace('#[^\x{4e00}-\x{9fa5}A-Za-z0-9]#u', '', $value);
		$this->value = is_string($result) ? $result : '';
		return $this;
	}

	/**
	* 去除符号（保留数字、字母）
	*
	* return object
	*/
	public function qufuhao2()
	{
		$result = preg_replace('/[^0-9a-zA-Z]+/', '', $this->stringValue());
		$this->value = is_string($result) ? $result : '';
		return $this;
	}

}
