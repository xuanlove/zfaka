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
        if ($this->AdminUser==FALSE AND empty($this->AdminUser)) {
            $this->redirect('/'.ADMIN_DIR."/login");
            return FALSE;
        }
		$data = array();
		$data['title'] = "统计报表";

		//当日统计
		$todayStart = strtotime(date("Y-m-d"));
		$todayEnd = strtotime(date("Y-m-d 23:59:59"));
		$data['today_report'] = $this->queryRangeReport($todayStart, $todayEnd);

		//昨日统计
		$yesterdayStart = strtotime(date("Y-m-d 00:00:00", strtotime("-1 day")));
		$yesterdayEnd = strtotime(date("Y-m-d 23:59:59", $yesterdayStart));
		$data['preday_report'] = $this->queryRangeReport($yesterdayStart, $yesterdayEnd);

		//近7日统计
		$sevenStart = strtotime(date("Y-m-d 00:00:00", strtotime("-6 day")));
		$sevenEnd = strtotime(date("Y-m-d 23:59:59"));
		$data['seven_day_report'] = $this->queryRangeReport($sevenStart, $sevenEnd);

		//本周统计
		$weekStart = mktime(0, 0, 0, (int)date('m'), (int)date('d') - (int)date('w') + 1, (int)date('Y'));
		$weekEnd = strtotime(date("Y-m-d 23:59:59"));
		$data['week_report'] = $this->queryRangeReport($weekStart, $weekEnd);

		//当月统计
		$firstday = strtotime(date('Y-m-01'));
		$lastday = strtotime(date("Y-m-d 23:59:59", strtotime("+1 month -1 day", $firstday)));
		$data['month_report'] = $this->queryRangeReport($firstday, $lastday);

		//总计
		$sql = "SELECT count(*) AS total, COALESCE(sum(money), 0) AS shouru FROM `t_order` WHERE isdelete=0 AND status>0";
		$total_result = $this->m_order->Query($sql, array());
		$data['total_report'] = $this->formatReportRow($total_result);

        $this->getView()->assign($data);
    }

	private function queryRangeReport($starttime, $endtime)
	{
		$sql = "SELECT count(*) AS total, COALESCE(sum(money), 0) AS shouru FROM `t_order` WHERE isdelete=0 AND status>0 AND addtime >= :starttime AND addtime <= :endtime";
		$result = $this->m_order->Query($sql, array(
			'starttime' => (int)$starttime,
			'endtime' => (int)$endtime,
		));
		return $this->formatReportRow($result);
	}

	private function formatReportRow($result)
	{
		$report = array('total' => 0, 'money' => '0.00');
		if (is_array($result) && !empty($result) && isset($result[0])) {
			$report['total'] = (int)$result[0]['total'];
			$report['money'] = number_format((float)$result[0]['shouru'], 2, '.', '');
		}
		return $report;
	}
}
