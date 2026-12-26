<?php
/**
 * File: wxh5.php
 * Functionality: 微信h5支付
 * Author: 资料空白
 * Date: 2018-09-05
 */
namespace Pay\wxh5;

use \Payment\Client\Charge;
use \Payment\Common\PayException;
use \Payment\Client\Notify;
use \Payment\Config;

use \Pay\wxh5\callback;

class wxh5
{
	private $paymethod ="wxh5";
	//处理请求
	public function pay($payconfig,$params)
	{
		$config = [
			'use_sandbox' => false,
			'app_id' => $payconfig['app_id'],
			'mch_id' => $payconfig['configure3'],
			'md5_key' => $payconfig['app_secret'],
			'sign_type' => $payconfig['sign_type'],
			'app_cert_pem' => LIB_PATH.'Pay/'.$this->paymethod.'/pem/weixin_app_cert.pem',
			'app_key_pem' => LIB_PATH.'Pay/'.$this->paymethod.'/pem/weixin_app_key.pem',
			'fee_type'  => 'CNY',
			'redirect_url' => $params['weburl']. "/query/auto/{$params['orderid']}.html",
			'notify_url' => $params['weburl'] . "/notify/{$this->paymethod}.html",
			'return_raw' => true
		];

		$data = [
			'body'    => $this->paymethod, 
			'subject'    => $params['productname'],
			'order_no'    => $params['orderid'],
			'timeout_express' => time() + 600,// 表示必须 600s 内付款
			'amount'    => $params['money'],
			'return_param' => '',
			'client_ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1',// 客户地址
			'scene_info' => [
				'type' => 'Wap',// IOS  Android  Wap  腾讯建议 IOS  ANDROID 采用app支付
				'wap_url' => $params['weburl'],//自己的 wap 地址
				'wap_name' => 'WAP',
			],
		];
		try {
			$qr = Charge::run(Config::WX_CHANNEL_WAP, $config, $data);
			if(is_array($qr) AND !empty($qr)){
				if(isset($qr['return_code']) AND $qr['return_code']=="SUCCESS"){
					if($qr['result_code']=="SUCCESS"){
						$result_params = array('type'=>0,'subjump'=>0,'paymethod'=>$this->paymethod,'qr'=>$params['qrserver'].$qr['code_url'],'payname'=>$payconfig['payname'],'overtime'=>$payconfig['overtime'],'money'=>$params['money']);
						return array('code'=>1,'msg'=>'success','data'=>$result_params);
					}else{
						return array('code'=>1002,'msg'=>$qr['err_code_des'],'data'=>'');
					}
				}else{
					return array('code'=>1002,'msg'=>$qr['return_msg'],'data'=>'');
				}
			}else{
				return array('code'=>1002,'msg'=>'支付接口请求失败','data'=>'');
			}
		} catch (PayException $e) {
			return array('code'=>1001,'msg'=>$e->errorMessage(),'data'=>'');
		} catch (\Exception $e) {
			return array('code'=>1000,'msg'=>$e->getMessage(),'data'=>'');
		}
	}
	
	public function notify(array $payconfig)
	{
		try {
			file_put_contents(YEWU_FILE, CUR_DATETIME.'-params:'.json_encode($_POST).PHP_EOL, FILE_APPEND | LOCK_EX);
			$webcfg = \Helper::load('config')->getConfig();
			$weburl = !empty($webcfg['weburl']) ? rtrim((string)$webcfg['weburl'], '/') : 'http://localhost';
			$config = [
				'use_sandbox' => false,
				'app_id' => $payconfig['app_id'],
				'mch_id' => $payconfig['configure3'],
				'md5_key' => $payconfig['app_secret'],
				'sign_type' => !empty($payconfig['sign_type']) ? $payconfig['sign_type'] : 'MD5',
				'fee_type'  => 'CNY',
				'notify_url' => $weburl . "/notify/{$this->paymethod}.html",
				'return_raw' => true
			];
			$callback = new \Pay\wxh5\callback($payconfig['configure3'], $payconfig['app_id']);
			return Notify::run("wx_charge", $config, $callback);
		} catch (\Throwable $e) {
			file_put_contents(YEWU_FILE, CUR_DATETIME.'-notify err:'.$e->getMessage().PHP_EOL, FILE_APPEND | LOCK_EX);
			return '<xml><return_code><![CDATA[FAIL]]></return_code><return_msg><![CDATA[处理异常]]></return_msg></xml>';
		}
	}
	
}
