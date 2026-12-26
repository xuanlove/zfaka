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

	protected function toStringValue()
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
	* 通用函数（仅允许安全的字符串处理函数白名单）
	* 
	* return object
	*/
    public function __call($name, $args)
    {
		$allowed = array(
			'strtolower', 'strtoupper', 'ucfirst', 'lcfirst', 'ucwords',
			'trim', 'ltrim', 'rtrim', 'strip_tags', 'nl2br', 'strrev',
			'htmlspecialchars', 'htmlentities', 'htmlspecialchars_decode', 'html_entity_decode',
			'mb_strtolower', 'mb_strtoupper', 'mb_substr', 'mb_strpos', 'mb_strrpos',
			'substr', 'strpos', 'strrpos', 'strstr', 'strchr', 'wordwrap'
		);
		$method = strtolower((string)$name);
		if (!in_array($method, $allowed, true) || !function_exists($method)) {
			throw new \BadMethodCallException('Method ' . (string)$name . ' is not allowed');
		}
		if (!is_array($args)) {
			$args = array();
		}
        array_unshift($args, $this->toStringValue());
        $this->value = call_user_func_array($method, $args);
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
        return strlen($this->toStringValue());
    }
	
	/**
	* 去除二边的空格
	* 
	* return object
	*/	
	public function trim()
	{
		$this->value = trim($this->toStringValue());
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
		$this->value = str_replace($oldchar,$newchar,$this->toStringValue());
		return $this;
	}
	
	
}
