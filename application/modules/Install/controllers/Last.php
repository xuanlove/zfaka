<?php

/*
 * 功能：安装模块
 * Author:资料空白
 * Date:20180626
 */

class LastController extends BasicController
{

	public function init()
	{
		parent::init();
	}

	public function indexAction()
	{
		$admindir = $this->getSession('AdminDir');
		$completed = $this->getSession('install_completed_once');

		if (!file_exists(INSTALL_LOCK) || !$completed) {
			$this->redirect('/product/');
			return FALSE;
		}

		// 一次性消费安装完成标记，刷新或再次访问不再展示
		$this->unsetSession('install_completed_once');

		if (!is_string($admindir) || !preg_match('/^[A-Z][a-zA-Z0-9]{4,15}$/', $admindir)) {
			$admindir = defined('ADMIN_DIR') ? ADMIN_DIR : 'Admin';
		}
		$data = array(
			'admindir' => $admindir,
		);
		$this->getView()->assign($data);
	}

}
