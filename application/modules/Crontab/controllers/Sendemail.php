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
        $emainConfig = $this->m_email->getConfig();
        if (!is_array($emainConfig) || empty($emainConfig)
            || empty($emainConfig['sendmail']) || !is_string($emainConfig['sendmail'])
            || empty($emainConfig['host']) || !is_string($emainConfig['host'])) {
            $this->writeLog('email config is empty or missing sendmail/host, abort without touching queue');
            exit();
        }

        $this->writeLog('start');

        $now = time();
        $this->m_email_queue->Where(array('status' => 4, 'isdelete' => 0))
            ->Where('sendtime < ?', array($now - 600))
            ->Update(array('status' => 0));

        $config = $this->buildEmailConfig($emainConfig);
        if (empty($config['smtp_host']) || empty($config['sendmail'])) {
            $this->writeLog('email smtp host/sendmail invalid after parse, abort');
            exit();
        }

        $candidates = $this->m_email_queue->Field(array('id'))
            ->Where(array('status' => 0, 'isdelete' => 0))
            ->Order(array('id' => 'ASC'))
            ->Limit(0, 10)
            ->Select();

        $summary = array();
        if (is_array($candidates) && !empty($candidates)) {
            foreach ($candidates as $candidate) {
                $id = isset($candidate['id']) ? (int)$candidate['id'] : 0;
                if ($id <= 0) {
                    continue;
                }
                $claimed = $this->m_email_queue->Where(array('id' => $id, 'status' => 0))
                    ->Update(array('status' => 4, 'sendtime' => time()));
                if ($claimed !== 1) {
                    continue;
                }

                $row = $this->m_email_queue->Where(array('id' => $id, 'status' => 4, 'isdelete' => 0))->SelectOne();
                if (!is_array($row) || empty($row)) {
                    usleep(200000);
                    continue;
                }

                if (empty($row['email']) || !is_string($row['email']) || !isEmail($row['email'])) {
                    $msg = '无效收件邮箱';
                    $this->m_email_queue->UpdateByID(array('status' => 2, 'sendresult' => $msg, 'sendtime' => time()), $id);
                    $summary[] = array('id' => $id, 'code' => 1007, 'msg' => $msg);
                    usleep(200000);
                    continue;
                }

                $res = $this->_send($config, $row);
                $summary[] = array('id' => $id, 'code' => $res['code'], 'msg' => $res['msg']);
                usleep(200000);
            }
        }

        if (!empty($summary)) {
            $this->writeLog('results: ' . json_encode($summary, JSON_UNESCAPED_UNICODE));
        }
        $this->writeLog('end');
        exit();
    }

    private function _send($config, $params)
    {
        $id = (int)$params['id'];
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

        if ($sendOk) {
            $msg = '邮件发送成功';
            $data = array('code' => 1, 'msg' => '邮件发送成功，请稍候！');
            $this->m_email_queue->UpdateByID(array('sendtime' => time(), 'status' => 1, 'sendresult' => $this->cleanResultText($msg)), $id);
        } else {
            $msg = trim('失败 ' . $errDetail);
            $data = array('code' => $code, 'msg' => $this->cleanResultText($msg));
            $this->m_email_queue->UpdateByID(array('status' => 2, 'sendresult' => $this->cleanResultText($msg), 'sendtime' => time()), $id);
        }
        return $data;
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

    private function writeLog($message)
    {
        $logFile = defined('CRONTAB_FILE') ? CRONTAB_FILE : (APP_PATH . '/log/crontab/' . date('Y-m-d') . '.log');
        $dir = dirname($logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $message = str_replace(array("\r", "\n"), ' ', (string)$message);
        $line = date('Y-m-d H:i:s') . '-' . $message . PHP_EOL;
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}
