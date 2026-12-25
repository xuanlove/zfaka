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
		$data = array('title' => "找回密码");
		$this->getView()->assign($data);
    }
	
	public function resetAction()
	{
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
            $this->redirect("/product/");
            return FALSE;
		}
		$key = $this->get('key', false);
		$data = array(
			'code' => 1000,
			'msg' => '链接无效或已过期，请重新申请找回密码',
			'email' => '',
			'emailcode' => ''
		);
		$parts = $this->decodeResetKey($key);
		if (is_array($parts)) {
			$code = $parts[0];
			$idStr = $parts[1];
			$email = strtolower(trim($parts[2]));
			if ($this->isValidResetCode($code) && ctype_digit($idStr) && (int)$idStr > 0 && isEmail($email)) {
				$id = (int)$idStr;
				$emailCode = $this->m_email_code
					->Where(array('email' => $email, 'id' => $id, 'code' => $code, 'status' => 1, 'action' => 'forgetpwd', 'checkedStatus' => 0))
					->Where('addtime > ?', array(time() - 1800))
					->SelectOne();
				if (is_array($emailCode) && !empty($emailCode)) {
					$data = array(
						'code' => 1,
						'msg' => 'success',
						'email' => $email,
						'emailcode' => $code
					);
				}
			}
		}
		$data['title'] = "找回密码";
		$this->getView()->assign($data);
	}
	
	//找回密码 2.重设
	public function resetajaxAction()
	{
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
			Helper::response(array('code' => 1000, 'msg' => '本系统关闭密码重置功能'));
		}

		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$emailRaw = $this->getPost('email', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
		$code = $this->getPost('code', false);
		$password = $this->getPost('password', false);

		if (!isEmail($email)) {
			Helper::response(array('code' => 1001, 'msg' => '邮箱账户有误!'));
		}
		if (!$this->isValidResetCode($code)) {
			Helper::response(array('code' => 1002, 'msg' => '验证失败'));
		}
		if (!is_string($password) || strlen($password) < 6 || strlen($password) > 72) {
			Helper::response(array('code' => 1000, 'msg' => '密码长度须为6到72位'));
		}

		if ($this->isRateLimited('fp_reset', 15, 3600, $email) || $this->isRateLimited('fp_reset_ip', 30, 3600)) {
			Helper::response(array('code' => 1004, 'msg' => '尝试次数过多，请稍后再试'));
		}

		$where = array('email' => $email, 'code' => $code, 'status' => 1, 'action' => 'forgetpwd', 'checkedStatus' => 0);
		$emailCode = $this->m_email_code
			->Where($where)
			->Where('addtime > ?', array(time() - 1800))
			->SelectOne();

		if (!is_array($emailCode) || empty($emailCode) || empty($emailCode['id']) || empty($emailCode['userid'])) {
			$this->hitResetFailRateLimit($email);
			Helper::response(array('code' => 1002, 'msg' => '验证失败或链接已过期'));
		}

		$codeId = (int)$emailCode['id'];
		// 先原子认领验证码，只有认领成功（受影响行数严格为1）的请求才能改密，防并发重放
		$claimed = $this->m_email_code
			->Where(array('id' => $codeId, 'checkedStatus' => 0))
			->Update(array('checkedStatus' => 1));
		if ($claimed !== 1) {
			$this->hitResetFailRateLimit($email);
			Helper::response(array('code' => 1002, 'msg' => '验证失败'));
		}

		try {
			$change = $this->m_user->changePWD((int)$emailCode['userid'], $password);
		} catch (\Throwable $e) {
			$change = false;
			error_log('[Forgetpwd] changePWD exception: ' . $e->getMessage());
		}

		if ($change === true) {
			$this->unsetSession('uinfo');
			Helper::response(array('code' => 1, 'msg' => 'success'));
		}

		// 改密临时失败则恢复验证码为未使用，允许用户在有效期内重试
		$this->m_email_code
			->Where(array('id' => $codeId, 'checkedStatus' => 1))
			->Update(array('checkedStatus' => 0));
		$this->hitResetFailRateLimit($email);
		Helper::response(array('code' => 1003, 'msg' => '修改失败，请稍后重试'));
	}
	
	//找回密码 1.验证邮箱
	public function ajaxAction()
	{
		if (empty($this->config['forgetpwdswitch']) || (int)$this->config['forgetpwdswitch'] < 1) {
			Helper::response(array('code' => 1000, 'msg' => '本系统关闭密码重置功能'));
		}

		$csrf_token = $this->getPost('csrf_token', false);
		if (!is_string($csrf_token) || $csrf_token === '' || !$this->VerifyCsrfToken($csrf_token)) {
			Helper::response(array('code' => 1001, 'msg' => '页面超时，请刷新页面后重试!'));
		}

		$emailRaw = $this->getPost('email', false);
		$email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
		if (!isEmail($email)) {
			Helper::response(array('code' => 1001, 'msg' => '邮箱账户有误!'));
		}

		if (isset($this->config['yzmswitch']) && (int)$this->config['yzmswitch'] > 0) {
			if (!$this->checkCaptcha('forgetpwd')) {
				Helper::response(array('code' => 1004, 'msg' => '图形验证码错误'));
			}
		}

		$genericSuccess = array('code' => 1, 'msg' => '如果该邮箱已注册，密码重置邮件将发送给您');
		if ($this->isRateLimited('fp_req_ip', 10, 3600)) {
			Helper::response(array('code' => 1002, 'msg' => '操作过于频繁，请稍后再试'));
		}
		if ($this->isRateLimited('fp_req_email', 3, 3600, $email)) {
			$this->hitRateLimit('fp_req_ip', 3600);
			Helper::response($genericSuccess);
		}
		$this->hitRateLimit('fp_req_ip', 3600);
		$this->hitRateLimit('fp_req_email', 3600, $email);

		$weburl = isset($this->config['weburl']) && is_string($this->config['weburl']) ? trim($this->config['weburl']) : '';
		if (!$this->isValidWebUrl($weburl)) {
			error_log('[Forgetpwd] Invalid or missing weburl config; reset link will not be generated from HTTP_HOST.');
			Helper::response(array('code' => 1008, 'msg' => '站点地址未配置，请联系管理员'));
		}

		$checkEmailUser = $this->m_user->checkEmail($email);
		if (!is_array($checkEmailUser) || empty($checkEmailUser['id'])) {
			Helper::response($genericSuccess);
		}
		$userid = (int)$checkEmailUser['id'];

		// 保留每用户每日申请上限，超限静默返回统一提示，避免跨IP邮件轰炸与账号枚举
		$dayStart = strtotime(date('Y-m-d 00:00:00'));
		$todayTotal = $this->m_email_code
			->Where(array('userid' => $userid, 'action' => 'forgetpwd'))
			->Where('addtime > ?', array($dayStart))
			->Total();
		if ($todayTotal >= 5) {
			Helper::response($genericSuccess);
		}

		// 作废该邮箱所有未使用且未失效的旧找回密码记录
		$this->m_email_code
			->Where(array('email' => $email, 'action' => 'forgetpwd', 'checkedStatus' => 0))
			->Update(array('checkedStatus' => 1));

		// 10位 CSPRNG 验证码：31字符无歧义小写字母数字字符集（≈49.5 bit），不受大小写不敏感排序规则影响
		$chars = '23456789abcdefghjkmnpqrstuvwxyz';
		$maxIndex = strlen($chars) - 1;
		$code = '';
		try {
			for ($i = 0; $i < 10; $i++) {
				$code .= $chars[random_int(0, $maxIndex)];
			}
		} catch (\Throwable $e) {
			error_log('[Forgetpwd] random_int failed: ' . $e->getMessage());
			Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
		}

		$m = array(
			'action' => 'forgetpwd',
			'userid' => $userid,
			'email' => $email,
			'code' => $code,
			'ip' => substr((string)getClientIP(), 0, 45),
			'result' => '',
			'addtime' => time(),
			'status' => 0,
			'checkedStatus' => 0
		);
		$recordId = $this->m_email_code->Insert($m);
		if ($recordId === false || (int)$recordId <= 0) {
			error_log('[Forgetpwd] Failed to insert email_code record.');
			Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
		}
		$recordId = (int)$recordId;

		$rawKey = $code . '-' . $recordId . '-' . $email;
		$keyParam = rtrim(strtr(base64_encode($rawKey), '+/', '-_'), '=');
		$url = rtrim($weburl, '/') . '/member/forgetpwd/reset?key=' . rawurlencode($keyParam);
		$content = '<p>用户 ' . h($email) . '，请点击以下链接重置密码（30分钟内有效）：</p>'
			. '<p><a href="' . h($url) . '">' . h($url) . '</a></p>';

		$emainConfig = $this->m_email->getConfig();
		if (!is_array($emainConfig) || empty($emainConfig) || empty($emainConfig['host']) || empty($emainConfig['sendmail'])) {
			error_log('[Forgetpwd] Email SMTP config is missing or incomplete.');
			$this->m_email_code->UpdateByID(array('status' => 0, 'checkedStatus' => 1, 'result' => 'SMTP未配置'), $recordId);
			Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
		}

		$config = $this->buildMailConfig($emainConfig);
		$isSend = false;
		$errMsg = '';
		try {
			$lib_email = new Email($config);
			$lib_email->from($emainConfig['sendmail'], isset($emainConfig['sendname']) ? (string)$emainConfig['sendname'] : '');
			$lib_email->to($email);
			$lib_email->subject('密码重置通知!');
			$lib_email->message($content);
			$isSend = $lib_email->send();
			if (!$isSend) {
				$errMsg = getRawText($lib_email->print_debugger(array()));
			}
		} catch (\Throwable $e) {
			$isSend = false;
			$errMsg = $e->getMessage();
		}

		if ($isSend) {
			$this->m_email_code->UpdateByID(array('status' => 1, 'result' => '邮件发送成功'), $recordId);
			Helper::response($genericSuccess);
		}

		$shortErr = $this->cleanShortText($errMsg !== '' ? $errMsg : '邮件发送失败');
		error_log('[Forgetpwd] Reset email send failed (record ' . $recordId . '): ' . $shortErr);
		$this->m_email_code->UpdateByID(array('status' => 0, 'checkedStatus' => 1, 'result' => $shortErr), $recordId);
		Helper::response(array('code' => 1007, 'msg' => '邮件发送失败，请稍后再试'));
	}

	private function isValidResetCode($code)
	{
		return is_string($code) && $code !== '' && strlen($code) <= 32 && preg_match('/^[a-z0-9]+$/i', $code) === 1;
	}

	private function decodeResetKey($key)
	{
		if (!is_string($key) || $key === '') {
			return false;
		}
		$b64 = strtr($key, '-_', '+/');
		$mod = strlen($b64) % 4;
		if ($mod > 0) {
			$b64 .= str_repeat('=', 4 - $mod);
		}
		$decoded = base64_decode($b64, true);
		if (!is_string($decoded) || $decoded === '') {
			return false;
		}
		$parts = explode('-', $decoded, 3);
		if (count($parts) !== 3) {
			return false;
		}
		return $parts;
	}

	private function isValidWebUrl($weburl)
	{
		if (!is_string($weburl) || $weburl === '' || !preg_match('#^https?://#i', $weburl)) {
			return false;
		}
		if (filter_var($weburl, FILTER_VALIDATE_URL) === false) {
			return false;
		}
		$host = parse_url($weburl, PHP_URL_HOST);
		return is_string($host) && $host !== '';
	}

	private function hitResetFailRateLimit($email)
	{
		$this->hitRateLimit('fp_reset', 3600, $email);
		$this->hitRateLimit('fp_reset_ip', 3600);
	}

	private function buildMailConfig($emainConfig)
	{
		$smtpCrypto = isset($emainConfig['smtp_crypto']) ? (int)$emainConfig['smtp_crypto'] : 0;
		if ($smtpCrypto > 1) {
			$crypto = 'tls';
		} elseif ($smtpCrypto > 0) {
			$crypto = 'ssl';
		} else {
			$crypto = '';
		}
		$port = isset($emainConfig['port']) && (string)$emainConfig['port'] !== ''
			? (string)$emainConfig['port']
			: ($crypto === 'ssl' ? '465' : '25');
		return array(
			'smtp_crypto' => $crypto,
			'smtp_host' => (string)$emainConfig['host'],
			'smtp_user' => isset($emainConfig['mailaddress']) ? (string)$emainConfig['mailaddress'] : '',
			'smtp_pass' => isset($emainConfig['mailpassword']) ? (string)$emainConfig['mailpassword'] : '',
			'smtp_port' => $port
		);
	}

	private function cleanShortText($text)
	{
		$text = is_string($text) ? strip_tags($text) : '';
		if ($text !== '' && function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
			$text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
		}
		$text = trim((string)preg_replace('/\s+/', ' ', $text));
		return mb_substr($text, 0, 250, 'UTF-8');
	}
}
