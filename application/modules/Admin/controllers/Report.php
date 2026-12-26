<?php

/*
 * 功能：后台中心－统计报表
 * Author:资料空白
 * Date:20180509
 */

class ReportController extends AdminBasicController
{
	private $m_order;

	public function init()
	{
		parent::init();
		$this->m_order = $this->load('order');
	}

	public function indexAction()
	{
		if (empty($this->AdminUser['id'])) {
			$this->redirect('/'.ADMIN_DIR."/login");
			return FALSE;
		}
		$data = array();
		$data['title'] = '统计报表';

		$todayStart = strtotime(date('Y-m-d 00:00:00'));
		$todayEnd = strtotime(date('Y-m-d 23:59:59'));
		$data['today_report'] = $this->buildReport($todayStart, $todayEnd);

		$yesterdayStart = strtotime('-1 day', $todayStart);
		$yesterdayEnd = strtotime(date('Y-m-d 23:59:59', $yesterdayStart));
		$data['preday_report'] = $this->buildReport($yesterdayStart, $yesterdayEnd);

		$sevenStart = strtotime('-6 day', $todayStart);
		$sevenEnd = $todayEnd;
		$data['seven_day_report'] = $this->buildReport($sevenStart, $sevenEnd);

		$dow = (int)date('N', $todayStart);
		$weekStart = strtotime('-' . ($dow - 1) . ' day', $todayStart);
		$data['week_report'] = $this->buildReport($weekStart, $todayEnd);

		$monthStart = strtotime(date('Y-m-01 00:00:00'));
		$monthEnd = strtotime(date('Y-m-t 23:59:59'));
		$data['month_report'] = $this->buildReport($monthStart, $monthEnd);

		$totalResult = $this->m_order->Query('SELECT count(*) AS total, COALESCE(SUM(money),0) AS shouru FROM `' . TB_PREFIX . 'order` WHERE isdelete=0 AND status>0');
		$data['total_report'] = $this->formatReport($totalResult);

		$this->getView()->assign($data);
	}

	private function buildReport($starttime, $endtime)
	{
		$starttime = (int)$starttime;
		$endtime = (int)$endtime;
		$sql = 'SELECT count(*) AS total, COALESCE(SUM(money),0) AS shouru FROM `' . TB_PREFIX . 'order` WHERE isdelete=0 AND status>0 AND addtime>=:starttime AND addtime<=:endtime';
		$result = $this->m_order->Query($sql, array('starttime'=>$starttime, 'endtime'=>$endtime));
		return $this->formatReport($result);
	}

	private function formatReport($result)
	{
		if (is_array($result) && isset($result[0]) && is_array($result[0])) {
			return array(
				'total' => (int)$result[0]['total'],
				'money' => number_format((float)$result[0]['shouru'], 2, '.', ','),
			);
		}
		return array('total' => 0, 'money' => '0.00');
	}
}
