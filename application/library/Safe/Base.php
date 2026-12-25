<?php
/**
 * @date 2017-11-23
 * @author zlkb.net
 * @desc 安全模块－基础类
 */

namespace Safe;
class Base
{
    public $value;

    public function __construct($str=null)
    {
        $this->value = $str;
    }

	protected function stringValue()
	{
		if (is_string($this->value)) {
			return $this->value;
		}
		if (is_scalar($this->value) || $this->value === null) {
			return (string)$this->value;
		}
		return '';
	}

	/**
	* 通用函数（仅允许白名单字符串函数，且目标字符串位于第一个参数）
	*
	* return object
	*/
    public function __call($name, $args)
    {
		$allowed = array(
			'strtolower', 'strtoupper', 'ucfirst', 'lcfirst', 'ucwords',
			'ltrim', 'rtrim', 'strip_tags', 'htmlspecialchars', 'htmlentities',
			'addslashes', 'stripslashes', 'nl2br', 'strrev',
			'substr', 'mb_substr', 'mb_strtolower', 'mb_strtoupper'
		);
		if (!is_string($name) || !in_array($name, $allowed, true)) {
			throw new \BadMethodCallException('Method ' . (string)$name . ' is not allowed in Safe\\Base.');
		}
		if (!function_exists($name)) {
			throw new \BadMethodCallException('Function ' . $name . ' is not available.');
		}
		$callArgs = array_merge(array($this->stringValue()), is_array($args) ? $args : array());
		$this->value = call_user_func_array($name, $callArgs);
        return $this;
    }

	/**
	* 获取内容
	*
	* return int
	*/
    public function getValue()
    {
        return $this->value;
    }

	/**
	* 获取长度
	*
	* return int
	*/
    public function strlen()
    {
        return strlen($this->stringValue());
    }

	/**
	* 去除二边的空格
	*
	* return object
	*/
	public function trim()
	{
		$this->value = trim($this->stringValue());
		return $this;
	}

	/**
	* 去除所有的空格
	*
	* return object
	*/
	public function trimall()
	{
		$oldchar = array(" ","　","\t","\n","\r");
		$newchar = array("","","","","");
		$this->value = str_replace($oldchar,$newchar,$this->stringValue());
		return $this;
	}


}
