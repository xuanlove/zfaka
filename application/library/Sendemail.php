<?php

/*
 * 功能：计发送邮件
 * Author:资料空白
 * Date:20180508
 */
class Sendemail
{
	private $m_email;
    private $m_email_queue;

    public function __construct()
    {
		$this->m_email = \Helper::load('email');
		$this->m_email_queue = \Helper::load('email_queue');
    }

    public function send($params)
    {
		$emainConfig = $this->m_email->getConfig();
		if (!is_array($emainConfig) || empty($emainConfig)
			|| empty($emainConfig['sendmail']) || !is_string($emainConfig['sendmail'])
			|| empty($emainConfig['host']) || !is_string($emainConfig['host'])) {
			return false;
		}

		$config = $this->buildEmailConfig($emainConfig);
		if (empty($config['smtp_host']) || empty($config['sendmail'])) {
			return false;
		}

		if (!is_array($params) || empty($params)) {
			return true;
		}

		foreach ($params as $q) {
			if (is_array($q) && isset($q['email']) && is_string($q['email']) && isEmail($q['email'])) {
				$this->_send($config, $q);
			} elseif (is_array($q) && isset($q['id']) && is_numeric($q['id']) && (int)$q['id'] > 0) {
				$this->m_email_queue->UpdateByID(array('status' => 2, 'sendresult' => '无效收件邮箱', 'sendtime' => time()), (int)$q['id']);
			}
			usleep(200000);
		}
		return true;
    }
	
	private function _send($config, $params)
	{
		$queueId = (isset($params['id']) && is_numeric($params['id']) && (int)$params['id'] > 0) ? (int)$params['id'] : 0;
		if ($queueId <= 0) {
			$insertRow = array(
				'email' => isset($params['email']) ? (string)$params['email'] : '',
				'subject' => isset($params['subject']) ? (string)$params['subject'] : '',
				'content' => isset($params['content']) ? (string)$params['content'] : '',
				'addtime' => time(),
				'sendtime' => time(),
				'sendresult' => '',
				'status' => 4,
				'isdelete' => 0,
			);
			$newId = $this->m_email_queue->Insert($insertRow);
			if ($newId !== false && (int)$newId > 0) {
				$queueId = (int)$newId;
			}
		}

		$sendOk = false;
		$errDetail = '';
		$code = 1007;
		try {
			$lib_email = new Email($config);
			$lib_email->from($config['sendmail'], $config['sendname']);
			$lib_email->to($params['email']);
			$lib_email->subject(isset($params['subject']) ? (string)$params['subject'] : '');
			$lib_email->message(isset($params['content']) ? (string)$params['content'] : '');
			$sendOk = (bool)$lib_email->send();
			if (!$sendOk) {
				$errDetail = getRawText($lib_email->print_debugger());
			}
		} catch (\Exception $e) {
			$code = 1006;
			$errDetail = $e->getMessage();
			$sendOk = false;
		} catch (\Throwable $e) {
			$code = 1006;
			$errDetail = $e->getMessage();
			$sendOk = false;
		}

		$msg = $sendOk ? '邮件发送成功' : trim('失败 ' . $errDetail);
		$msg = $this->cleanResultText($msg);

		if ($queueId > 0) {
			if ($sendOk) {
				$this->m_email_queue->UpdateByID(array('status' => 1, 'sendresult' => $msg, 'sendtime' => time()), $queueId);
			} else {
				$this->m_email_queue->UpdateByID(array('status' => 2, 'sendresult' => $msg, 'sendtime' => time()), $queueId);
			}
		}

		return $sendOk ? array('code' => 1, 'msg' => '邮件发送成功，请稍候！') : array('code' => $code, 'msg' => $msg);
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

	private function cleanResultText($text)
	{
		if (!is_string($text)) {
			$text = is_scalar($text) ? (string)$text : '';
		}
		$text = strip_tags($text);
		$text = str_replace(array("\r", "\n", "\0"), ' ', $text);
		$text = preg_replace('/\s{2,}/', ' ', $text);
		$text = trim((string)$text);
		if (function_exists('mb_substr')) {
			return mb_substr($text, 0, 250, 'UTF-8');
		}
		return substr($text, 0, 250);
	}
}
