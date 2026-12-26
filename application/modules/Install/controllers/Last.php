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
		if (file_exists(INSTALL_LOCK) && $this->getSession('install_completed_once')) {
			$adminDir = $this->getSession('AdminDir');
			$this->unsetSession('install_completed_once');
			$this->unsetSession('AdminDir');
			$data = array();
			$data['admindir'] = (is_string($adminDir) && $adminDir !== '') ? $adminDir : (defined('ADMIN_DIR') ? ADMIN_DIR : '');
			$this->getView()->assign($data);
			return;
		}
		$this->redirect('/product/');
		return FALSE;
	}

}
