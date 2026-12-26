<?php

/*
 * 功能：会员中心－忘记密码类
 * Author:资料空白
 * Date:20150909
 */

class ForgetpwdController extends MemberBasicController
{
	private $m_user;
	private $m_email_code;
    private $m_email;
	
	public function init()
    {
        parent::init();
		$this->m_user = $this->load('user');
		$this->m_email_code = $this->load('email_code');
		$this->m_email = $this->load('email');
    }

    public function indexAction()
    {
        if (false != $this->login AND $this->userid) {
            $this->redirect("/member/");
            return FALSE;
        }
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
            $this->redirect("/product/");
            return FALSE;
		}
		$data = array();
		$data['title'] = "找回密码";
		$this->getView()->assign($data);
    }
	
	public function resetAction()
	{
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
            $this->redirect("/product/");
            return FALSE;
		}
		$data = array(
			'title' => '找回密码',
			'code' => 1001,
			'msg' => '链接无效、已过期或已使用，请重新申请找回密码',
			'email' => '',
			'emailcode' => '',
		);
        $key = $this->get('key', false);
        if (is_string($key) && $key !== '') {
			$parsed = $this->parseResetKey($key);
			if ($parsed !== false) {
				list($code, $id, $email) = $parsed;
				$where = array(
					'email' => $email,
					'id' => $id,
					'code' => $code,
					'status' => 1,
					'action' => 'forgetpwd',
					'checkedStatus' => 0,
				);
				$emailCode = $this->m_email_code->Where($where)->Where('addtime > ?', array(time() - 1800))->SelectOne();
				if (is_array($emailCode) && !empty($emailCode)) {
					$data['code'] = 1;
					$data['msg'] = 'success';
					$data['email'] = $email;
					$data['emailcode'] = $code;
				}
			}
        }
		$this->getView()->assign($data);
    }
	
	//找回密码 2.重设
	public function resetajaxAction()
	{
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
			$data = array('code' => 1000, 'msg' => '本系统关闭密码重置功能');
			return Helper::response($data);
		}
		$emailRaw = $this->getPost('email', false);
		$code = $this->getPost('code', false);
		$password = $this->getPost('password', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			return Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_string($emailRaw)) {
			return Helper::response(array('code' => 1001, 'msg' => '邮箱账户有误!'));
		}
		$email = strtolower(trim($emailRaw));
		if (!isEmail($email)) {
			return Helper::response(array('code' => 1001, 'msg' => '邮箱账户有误!'));
		}
		if (!is_string($code) || $code === '' || strlen($code) > 32 || !preg_match('/^[a-z0-9]+$/i', $code)) {
			return Helper::response(array('code' => 1002, 'msg' => '验证失败'));
		}
		if (!is_string($password) || strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false) {
			return Helper::response(array('code' => 1003, 'msg' => '密码长度须为6到72个字符'));
		}

		if ($this->isRateLimited('fp_reset', 15, 3600, $email) || $this->isRateLimited('fp_reset_ip', 30, 3600)) {
			return Helper::response(array('code' => 1004, 'msg' => '重置尝试过于频繁，请稍后再试'));
		}

		$where = array(
			'email' => $email,
			'code' => $code,
			'status' => 1,
			'action' => 'forgetpwd',
			'checkedStatus' => 0,
		);
		$emailCode = $this->m_email_code->Where($where)->Where('addtime > ?', array(time() - 1800))->SelectOne();
		if (!is_array($emailCode) || empty($emailCode)) {
			$this->hitRateLimit('fp_reset', 3600, $email);
			$this->hitRateLimit('fp_reset_ip', 3600);
			return Helper::response(array('code' => 1002, 'msg' => '链接无效、已过期或已被使用'));
		}

		$rowId = (int)$emailCode['id'];
		$claimed = $this->m_email_code->Where(array('id' => $rowId, 'checkedStatus' => 0))->Update(array('checkedStatus' => 1));
		if ($claimed !== 1) {
			$this->hitRateLimit('fp_reset', 3600, $email);
			$this->hitRateLimit('fp_reset_ip', 3600);
			return Helper::response(array('code' => 1002, 'msg' => '链接无效或已被使用'));
		}

		$change = $this->m_user->changePWD((int)$emailCode['userid'], $password);
		if ($change === true) {
			$this->unsetSession('uinfo');
			return Helper::response(array('code' => 1, 'msg' => '密码重置成功，请使用新密码登录'));
		}

		$this->m_email_code->UpdateByID(array('checkedStatus' => 0), $rowId);
		$this->hitRateLimit('fp_reset', 3600, $email);
		$this->hitRateLimit('fp_reset_ip', 3600);
		return Helper::response(array('code' => 1003, 'msg' => '修改失败，请稍后再试'));
	}
	
	//找回密码 1.验证邮箱
	public function ajaxAction()
	{
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
			$data = array('code' => 1000, 'msg' => '本系统关闭密码重置功能');
			return Helper::response($data);
		}
		$emailRaw = $this->getPost('email', false);
		$csrf_token = $this->getPost('csrf_token', false);

		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			return Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}
		if (!is_string($emailRaw)) {
			return Helper::response(array('code' => 1001, 'msg' => '邮箱账户有误!'));
		}
		$email = strtolower(trim($emailRaw));
		if (!isEmail($email)) {
			return Helper::response(array('code' => 1001, 'msg' => '邮箱账户有误!'));
		}
		if (!empty($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0) {
			if (!$this->checkCaptcha('forgetpwd')) {
				return Helper::response(array('code' => 1004, 'msg' => '图形验证码错误或已失效'));
			}
		}

		$uniformOk = array('code' => 1, 'msg' => '如果该邮箱已注册，密码重置邮件将发送给您');

		$ipLimited = $this->isRateLimited('fp_req_ip', 10, 3600);
		$this->hitRateLimit('fp_req_ip', 3600);
		if ($ipLimited) {
			return Helper::response($uniformOk);
		}

		$now = time();
		$hourlyCount = $this->m_email_code->Where(array('email' => $email, 'action' => 'forgetpwd'))->Where('addtime > ?', array($now - 3600))->Total();
		if ((int)$hourlyCount >= 3) {
			return Helper::response($uniformOk);
		}

		$checkEmailUser = $this->m_user->checkEmail($email);
		if (!is_array($checkEmailUser) || empty($checkEmailUser) || empty($checkEmailUser['id'])) {
			return Helper::response($uniformOk);
		}

		$startTime = strtotime(date('Y-m-d 0:0:0'));
		$userId = (int)$checkEmailUser['id'];
		$dailyCount = $this->m_email_code->Where(array('userid' => $userId, 'action' => 'forgetpwd'))->Where('addtime >= ?', array($startTime))->Total();
		if ((int)$dailyCount > 4) {
			return Helper::response($uniformOk);
		}

		$weburl = isset($this->config['weburl']) && is_string($this->config['weburl']) ? trim($this->config['weburl']) : '';
		if (!$this->isValidWebUrl($weburl)) {
			$this->writeServerLog('Forgetpwd disabled: invalid weburl config');
			return Helper::response(array('code' => 1000, 'msg' => '站点链接配置异常，请联系管理员'));
		}

		$emainConfig = $this->m_email->getConfig();
		if (!is_array($emainConfig) || empty($emainConfig) || empty($emainConfig['sendmail']) || empty($emainConfig['host'])) {
			$this->writeServerLog('Forgetpwd mail config is empty or missing sendmail/host');
			return Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
		}

		$this->m_email_code->Where('(email = ? OR userid = ?)', array($email, $userId))
			->Where(array('action' => 'forgetpwd', 'checkedStatus' => 0))
			->Update(array('checkedStatus' => 1));

		$chars = '23456789abcdefghjkmnpqrstuvwxyz';
		$maxIdx = strlen($chars) - 1;
		$code = '';
		for ($i = 0; $i < 10; $i++) {
			$code .= $chars[random_int(0, $maxIdx)];
		}

		$m = array(
			'action' => 'forgetpwd',
			'userid' => $userId,
			'email' => $email,
			'code' => $code,
			'ip' => substr((string)getClientIP(), 0, 45),
			'result' => '',
			'addtime' => $now,
			'status' => 0,
			'checkedStatus' => 0,
		);
		$insertId = $this->m_email_code->Insert($m);
		if ($insertId === false || (int)$insertId <= 0) {
			$this->writeServerLog('Forgetpwd failed to insert email_code row');
			return Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
		}
		$codeId = (int)$insertId;

		$keyRaw = $code . '-' . $codeId . '-' . $email;
		$keyParam = rtrim(strtr(base64_encode($keyRaw), '+/', '-_'), '=');
		$url = rtrim($weburl, '/') . '/member/forgetpwd/reset/?key=' . rawurlencode($keyParam);
		$content = '用户 ' . h($email) . '，请点击此链接重置密码（30分钟内有效）：<a href="' . h($url) . '">' . h($url) . '</a>';

		$isSend = false;
		$errDetail = '';
		try {
			$config = $this->buildEmailConfig($emainConfig);
			$lib_email = new Email($config);
			$lib_email->from($config['sendmail'], $config['sendname']);
			$lib_email->to($email);
			$lib_email->subject('密码重置通知!');
			$lib_email->message($content);
			$isSend = (bool)$lib_email->send();
			if (!$isSend) {
				$errDetail = getRawText($lib_email->print_debugger());
			}
		} catch (\Exception $e) {
			$errDetail = $e->getMessage();
			$isSend = false;
		} catch (\Throwable $e) {
			$errDetail = $e->getMessage();
			$isSend = false;
		}

		if ($isSend) {
			$this->m_email_code->UpdateByID(array('status' => 1, 'result' => '邮件发送成功'), $codeId);
			return Helper::response($uniformOk);
		}

		$this->m_email_code->UpdateByID(array('status' => 0, 'checkedStatus' => 1, 'result' => '邮件发送失败'), $codeId);
		$this->writeServerLog('Forgetpwd mail send failed to ' . $email . ': ' . substr((string)$errDetail, 0, 500));
		return Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
	}

	private function isValidWebUrl($url)
	{
		if (!is_string($url) || $url === '') {
			return false;
		}
		if (preg_match('#^https?://#i', $url) !== 1 || preg_match('/[\x00-\x20]/', $url)) {
			return false;
		}
		if (filter_var($url, FILTER_VALIDATE_URL) === false) {
			return false;
		}
		$host = parse_url($url, PHP_URL_HOST);
		return is_string($host) && $host !== '';
	}

	private function parseResetKey($key)
	{
		if (!is_string($key) || $key === '' || strlen($key) > 2048) {
			return false;
		}
		$b64 = strtr(str_replace(' ', '+', $key), '-_', '+/');
		$rem = strlen($b64) % 4;
		if ($rem === 1) {
			return false;
		}
		if ($rem > 0) {
			$b64 .= str_repeat('=', 4 - $rem);
		}
		$decoded = base64_decode($b64, true);
		if (!is_string($decoded) || $decoded === '') {
			return false;
		}
		$parts = explode('-', $decoded, 3);
		if (count($parts) !== 3) {
			return false;
		}
		$code = $parts[0];
		$idStr = $parts[1];
		$email = strtolower(trim($parts[2]));
		if (strlen($code) < 1 || strlen($code) > 32 || !preg_match('/^[a-z0-9]+$/i', $code)) {
			return false;
		}
		if (!ctype_digit($idStr) || (int)$idStr <= 0) {
			return false;
		}
		if (!isEmail($email)) {
			return false;
		}
		return array($code, (int)$idStr, $email);
	}

	private function buildEmailConfig($emainConfig)
	{
		$host = isset($emainConfig['host']) ? trim((string)$emainConfig['host']) : '';
		$host = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $host);
		$slashPos = strpos($host, '/');
		if ($slashPos !== false) {
			$host = substr($host, 0, $slashPos);
		}
		$embeddedPort = 0;
		if (substr($host, 0, 1) === '[') {
			$endBracket = strpos($host, ']');
			if ($endBracket !== false && isset($host[$endBracket + 1]) && $host[$endBracket + 1] === ':') {
				$embeddedPort = (int)substr($host, $endBracket + 2);
			}
		} elseif (substr_count($host, ':') === 1) {
			$parts = explode(':', $host, 2);
			$host = $parts[0];
			$embeddedPort = (int)$parts[1];
		}

		$cryptoVal = isset($emainConfig['smtp_crypto']) ? (int)$emainConfig['smtp_crypto'] : 0;
		if ($cryptoVal >= 2) {
			$smtpCrypto = 'tls';
		} elseif ($cryptoVal === 1) {
			$smtpCrypto = 'ssl';
		} else {
			$smtpCrypto = '';
		}

		$port = isset($emainConfig['port']) ? (int)$emainConfig['port'] : 0;
		if ($port <= 0 || $port > 65535) {
			$port = ($embeddedPort > 0 && $embeddedPort <= 65535) ? $embeddedPort : ($smtpCrypto === 'ssl' ? 465 : ($smtpCrypto === 'tls' ? 587 : 25));
		}

		return array(
			'protocol' => 'smtp',
			'smtp_host' => $host,
			'smtp_crypto' => $smtpCrypto,
			'smtp_port' => $port,
			'smtp_user' => isset($emainConfig['mailaddress']) ? (string)$emainConfig['mailaddress'] : '',
			'smtp_pass' => isset($emainConfig['mailpassword']) ? (string)$emainConfig['mailpassword'] : '',
			'sendmail' => isset($emainConfig['sendmail']) ? trim((string)$emainConfig['sendmail']) : '',
			'sendname' => isset($emainConfig['sendname']) ? (string)$emainConfig['sendname'] : '',
		);
	}

	private function writeServerLog($msg)
	{
		$msg = str_replace(array("\r", "\n"), ' ', (string)$msg);
		if (function_exists('log_message')) {
			log_message('error', $msg);
		} else {
			error_log($msg);
		}
	}
}
