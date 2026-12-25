<?php

/*
 * 功能：计划任务-定时发送邮件
 * Author:资料空白
 * Date:20180508
 */
class SendemailController extends BasicController
{
	private $m_email;
    private $m_email_queue;

    public function init()
    {
        parent::init();
        $iscli = $this->getRequest()->isCli();
        if ($iscli) {
            Yaf\Dispatcher::getInstance()->disableView();
			$this->m_email = $this->load('email');
			$this->m_email_queue = $this->load('email_queue');
        } else {
            exit();
        }
    }

    public function indexAction()
    {
		$this->writeLog('start');

		// 0.处理超过10分钟未完成更新的僵尸发送锁（status=4 为发送中锁定）
		$this->m_email_queue
			->Where(array('status' => 4, 'isdelete' => 0))
			->Where('sendtime < ?', array(time() - 600))
			->Update(array('status' => 0));

		// 1.邮箱配置为空时直接退出本次任务，绝不消费/误判队列数据
		$emainConfig = $this->m_email->getConfig();
		if (!is_array($emainConfig) || empty($emainConfig) || empty($emainConfig['host']) || empty($emainConfig['sendmail'])) {
			$this->writeLog('email config is empty, skip queue processing');
			exit();
		}
		$config = $this->buildMailConfig($emainConfig);

		// 2.取一批候选主键，再逐条原子占位认领，只有占位成功的进程负责发送
		$candidates = $this->m_email_queue
			->Field(array('id'))
			->Where(array('status' => 0, 'isdelete' => 0))
			->Order(array('id' => 'ASC'))
			->Limit(10)
			->Select();

		$results = array();
        if (is_array($candidates)) {
			foreach ($candidates as $candidate) {
				$id = isset($candidate['id']) ? (int)$candidate['id'] : 0;
				if ($id <= 0) {
					continue;
				}
				$locked = $this->m_email_queue
					->Where(array('id' => $id, 'status' => 0, 'isdelete' => 0))
					->Update(array('status' => 4, 'sendtime' => time()));
				if ($locked !== 1) {
					continue;
				}

				$q = $this->m_email_queue
					->Where(array('id' => $id, 'status' => 4, 'isdelete' => 0))
					->SelectOne();
				if (!is_array($q) || empty($q)) {
					$this->m_email_queue->Where(array('id' => $id, 'status' => 4))->Update(array('status' => 0));
					continue;
				}

				if (!isset($q['email']) || !isEmail($q['email'])) {
					$this->m_email_queue
						->Where(array('id' => $id, 'status' => 4))
						->Update(array('status' => 2, 'sendtime' => time(), 'sendresult' => '无效的收件邮箱'));
					$results[] = array('id' => $id, 'code' => 1007, 'msg' => '无效的收件邮箱');
					continue;
				}

				$results[] = $this->_send($config, $q);
				usleep(200000);
			}
        }
        if (!empty($results)) {
            $this->writeLog(json_encode($results, JSON_UNESCAPED_UNICODE));
        }
        $this->writeLog('end');
        exit();
    }

	private function _send($config, $params)
	{
		$id = isset($params['id']) ? (int)$params['id'] : 0;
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

		// 按主键更新结果；失败标记 status=2 停止无限重试
		if ($id > 0) {
			$status = ($data['code'] === 1) ? 1 : 2;
			$this->m_email_queue->UpdateByID(array(
				'status' => $status,
				'sendtime' => time(),
				'sendresult' => $this->cleanShortText($data['msg'])
			), $id);
		}
		$data['id'] = $id;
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

	private function writeLog($message)
	{
		$file = defined('CRONTAB_FILE') ? CRONTAB_FILE : (sys_get_temp_dir() . '/zfaka_crontab.log');
		$dir = dirname($file);
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		$line = (defined('CUR_DATETIME') ? CUR_DATETIME : date('Y-m-d H:i:s')) . '-' . (string)$message . PHP_EOL;
		@file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
	}
}
