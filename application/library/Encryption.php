<?php
/**
 * Authenticated symmetric encryption (AES-256-CBC + HMAC-SHA256, random IV).
 * Default key is bound to the server-side session so encrypted cookies cannot be forged offline.
 */
class Encryption
{
	private $key;

	public function __construct($key = null)
	{
		if (is_string($key) && $key !== '') {
			$this->key = hash('sha256', 'zfaka-enc:' . $key, true);
		} else {
			$this->key = $this->sessionKey();
		}
	}

	private function sessionKey()
	{
		try {
			if (class_exists('Yaf\\Session')) {
				$session = \Yaf\Session::getInstance();
				$k = $session->__get('oid_enc_key');
				if (!is_string($k) || strlen($k) < 32) {
					$k = bin2hex(random_bytes(32));
					$session->__set('oid_enc_key', $k);
				}
				return hash('sha256', 'zfaka-enc:' . $k, true);
			}
		} catch (\Exception $e) {
			// fallback below
		}
		$fallback = defined('URL_KEY') ? URL_KEY : 'zfaka-fallback';
		return hash('sha256', 'zfaka-enc-fallback:' . $fallback, true);
	}

	public function encrypt($data)
	{
		$data = (string)$data;
		if (function_exists('openssl_encrypt')) {
			$iv = random_bytes(16);
			$cipher = openssl_encrypt($data, 'AES-256-CBC', $this->key, OPENSSL_RAW_DATA, $iv);
			if ($cipher !== false) {
				$mac = hash_hmac('sha256', $iv . $cipher, $this->key, true);
				return rtrim(strtr(base64_encode($iv . $cipher . $mac), '+/', '-_'), '=');
			}
		}
		// 无 openssl 时的 HMAC 认证流加密兜底
		$nonce = random_bytes(16);
		$stream = '';
		$counter = 0;
		while (strlen($stream) < strlen($data)) {
			$stream .= hash_hmac('sha256', $nonce . ':' . $counter++, $this->key, true);
		}
		$cipher = $data ^ substr($stream, 0, strlen($data));
		$mac = hash_hmac('sha256', $nonce . $cipher, $this->key, true);
		return rtrim(strtr(base64_encode($nonce . $cipher . $mac), '+/', '-_'), '=');
	}

	public function decrypt($data)
	{
		if (!is_string($data) || $data === '') {
			return '';
		}
		$raw = base64_decode(strtr($data, '-_', '+/'), true);
		if ($raw === false || strlen($raw) < 48) {
			return '';
		}
		if (function_exists('openssl_encrypt')) {
			$iv = substr($raw, 0, 16);
			$mac = substr($raw, -32);
			$cipher = substr($raw, 16, -32);
			$calc = hash_hmac('sha256', $iv . $cipher, $this->key, true);
			if (!hash_equals($calc, $mac)) {
				return '';
			}
			$plain = openssl_decrypt($cipher, 'AES-256-CBC', $this->key, OPENSSL_RAW_DATA, $iv);
			return $plain === false ? '' : $plain;
		}
		$nonce = substr($raw, 0, 16);
		$mac = substr($raw, -32);
		$cipher = substr($raw, 16, -32);
		$calc = hash_hmac('sha256', $nonce . $cipher, $this->key, true);
		if (!hash_equals($calc, $mac)) {
			return '';
		}
		$stream = '';
		$counter = 0;
		while (strlen($stream) < strlen($cipher)) {
			$stream .= hash_hmac('sha256', $nonce . ':' . $counter++, $this->key, true);
		}
		return $cipher ^ substr($stream, 0, strlen($cipher));
	}
}
