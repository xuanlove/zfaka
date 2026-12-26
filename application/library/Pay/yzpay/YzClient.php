<?php
namespace Pay\yzpay;

class YzClient
{
	protected $clientid;
	protected $clientsecret;
	protected $kdtid;
	protected $qrprice;
	protected $qrname;

	public function setclientid($clientid)
	{
		$this->clientid = (string)$clientid;
	}
	public function setclientsecret($clientsecret)
	{
		$this->clientsecret = (string)$clientsecret;
	}
	public function setkdtid($kdtid)
	{
		$this->kdtid = (string)$kdtid;
	}
	public function setqrprice($qrprice)
	{
		$this->qrprice = (int)round(((float)$qrprice) * 100);
	}
	public function setqrname($qrname)
	{
		$this->qrname = (string)$qrname;
	}

	public function YzQrPayServie()
	{
		$CommonConfigs = array(
			'client_id' => $this->clientid,
			'client_secret' => $this->clientsecret,
			'kdt_id' => $this->kdtid,
			'grant_type' => 'silent'
		);
		$token = $this->curlPost('https://open.youzan.com/oauth/token', $CommonConfigs);
		$token = json_decode((string)$token, true);
		if (!is_array($token) || empty($token['access_token'])) {
			return array();
		}

		$Configs = array(
			'access_token' => $token['access_token'],
			'qr_name' => $this->qrname,
			'qr_price' => $this->qrprice,
			'qr_type' => 'QR_TYPE_DYNAMIC'
		);
		$result = $this->curlPost('https://open.youzan.com/api/oauthentry/youzan.pay.qrcode/3.0.0/create', $Configs);
		return json_decode((string)$result, true);
	}

	public function curlPost($url = '', $postData = '')
	{
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query((array)$postData));
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
		$data = curl_exec($ch);
		if (PHP_VERSION_ID < 80500) curl_close($ch);
		return $data;
	}
}
