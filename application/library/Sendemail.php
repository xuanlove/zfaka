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
		if (!is_array($emainConfig) || empty($emainConfig) || empty($emainConfig['host']) || empty($emainConfig['sendmail'])) {
			error_log('Sendemail: email config is empty, abort sending.');
			return false;
		}
		if (!is_array($params) || empty($params)) {
			return true;
		}

		$config = $this->buildMailConfig($emainConfig);
		foreach ($params as $q) {
			if (is_array($q) && isset($q['email']) && isEmail($q['email'])) {
				$this->_send($config, $q);
				usleep(200000);
			}
		}
		return true;
    }

	private function _send($config, $params)
	{
		// 优先按数字主键定位队列记录；无 id 时先写入一条锁定记录再按新 id 更新，绝不把整行拼进 WHERE
		$queueId = 0;
		if (isset($params['id']) && is_numeric($params['id']) && (int)$params['id'] > 0) {
			$queueId = (int)$params['id'];
		} else {
			$insertData = array(
				'email' => isset($params['email']) ? (string)$params['email'] : '',
				'subject' => isset($params['subject']) ? mb_substr((string)$params['subject'], 0, 250, 'UTF-8') : '',
				'content' => isset($params['content']) ? (string)$params['content'] : '',
				'addtime' => time(),
				'sendtime' => time(),
				'sendresult' => '',
				'status' => 4,
				'isdelete' => 0
			);
			$insertId = $this->m_email_queue->Insert($insertData);
			if ($insertId !== false && (int)$insertId > 0) {
				$queueId = (int)$insertId;
			} else {
				error_log('Sendemail: failed to insert queue placeholder record.');
			}
		}

		try {
			$lib_email = new Email($config);
			$lib_email->from($config['sendmail'], $config['sendname']);
			$lib_email->to($params['email']);
			$lib_email->subject(isset($params['subject']) ? (string)$params['subject'] : '');
			$lib_email->message(isset($params['content']) ? (string)$params['content'] : '');
			$isSend = $lib_email->send();
			if ($isSend) {
				$data = array('code' => 1, 'msg' => '邮件发送成功');
			} else {
				$debug = getRawText($lib_email->print_debugger(array()));
				$data = array('code' => 1007, 'msg' => $this->cleanShortText('失败:' . ($debug !== '' ? $debug : '邮件发送失败')));
			}
		} catch (\Throwable $e) {
			$data = array('code' => 1006, 'msg' => $this->cleanShortText($e->getMessage()));
		}

		if ($queueId > 0) {
			if ($data['code'] === 1) {
				$this->m_email_queue->UpdateByID(array('status' => 1, 'sendresult' => $this->cleanShortText($data['msg']), 'sendtime' => time()), $queueId);
			} else {
				$this->m_email_queue->UpdateByID(array('status' => 2, 'sendresult' => $this->cleanShortText($data['msg']), 'sendtime' => time()), $queueId);
			}
		}
		return $data;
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
			'smtp_port' => $port,
			'sendmail' => (string)$emainConfig['sendmail'],
			'sendname' => isset($emainConfig['sendname']) ? (string)$emainConfig['sendname'] : ''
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
