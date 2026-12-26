<?php
/*
 * 功能：产品中心-支付回调(异步处理)
 */
class NotifyController extends ProductBasicController
{
	private $m_payment;
    public function init()
    {
        parent::init();
		$this->m_payment = $this->load('payment');
    }

    public function indexAction()
    {
		$paymethod = $this->get('paymethod');
		if (!is_string($paymethod) || !preg_match('/^[a-zA-Z0-9_]+$/', $paymethod)) {
			http_response_code(400);
			echo 'error|Invalid paymethod';
			exit();
		}
		$payconfig = $this->m_payment->getNotifyConfig($paymethod);
		if (empty($payconfig)) {
			file_put_contents(YEWU_FILE, CUR_DATETIME.'-Paymethod is null: '.$paymethod.PHP_EOL, FILE_APPEND | LOCK_EX);
			http_response_code(400);
			echo 'error|Paymethod is null';
			exit();
		}
		$payclass = "\\Pay\\" . $paymethod . "\\" . $paymethod;
		try {
			if (!class_exists($payclass)) {
				throw new \RuntimeException('支付类不存在');
			}
			$PAY = new $payclass();
			if (!method_exists($PAY, 'notify')) {
				throw new \RuntimeException('该支付方式不支持异步回调');
			}
			$result = $PAY->notify($payconfig);
			$result = is_string($result) ? $result : '';
			if (strpos($result, 'error|') === 0) {
				http_response_code(500);
			}
			if (!headers_sent()) {
				if (stripos($result, '<xml>') === 0) {
					header('Content-Type: text/xml; charset=utf-8');
				} else {
					header('Content-Type: text/plain; charset=utf-8');
				}
			}
			echo $result;
			file_put_contents(YEWU_FILE, CUR_DATETIME.'-result:'.$result.PHP_EOL, FILE_APPEND | LOCK_EX);
			exit();
		} catch (\Throwable $e) {
			file_put_contents(YEWU_FILE, CUR_DATETIME.'-result error:'.str_replace(array("\r","\n"), '', $e->getMessage()).PHP_EOL, FILE_APPEND | LOCK_EX);
			http_response_code(500);
			echo 'error|Internal error';
			exit();
		}
	}
}
