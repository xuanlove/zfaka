<?php

/*
 * 功能：会员中心－退出类
 * Author:资料空白
 * Date:20150902
 */

class LogoutController extends MemberBasicController
{

    public function init()
    {
        parent::init();
        \Yaf\Dispatcher::getInstance()->disableView();
    }

    public function indexAction()
    {
        $this->unsetSession('uinfo');
        $referer_url = $this->get('referer_url', false);
        $target = safeLocalUrl($referer_url, '/member/login/');
        $this->redirect($target);
        return FALSE;
    }
}
