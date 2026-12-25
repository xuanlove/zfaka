<?php

/*
 * 功能：后台中心－退出类
 * Author:资料空白
 * Date:20150902
 */

class LogoutController extends AdminBasicController
{

    public function init()
    {
        parent::init();
        Yaf\Dispatcher::getInstance()->disableView();
    }

    public function indexAction()
    {
        $this->unsetSession('AdminUser');
        $this->AdminUser = array();
        $this->redirect('/'.ADMIN_DIR.'/login');
        return FALSE;
    }

}
