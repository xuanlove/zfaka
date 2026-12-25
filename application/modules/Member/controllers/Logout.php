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
        $referer_url = $this->get('referer_url', false);
        $this->unsetSession('uinfo');
        $target = safeLocalUrl($referer_url, '/member/login/');
        // 二次防护：URL 解码后也不允许出现以 // 开头的协议相对地址
        $decodedTarget = is_string($target) ? rawurldecode($target) : '';
        if (!is_string($target) || $target === '' || strpos($decodedTarget, '//') === 0) {
            $target = '/member/login/';
        }
        $this->redirect($target);
        return FALSE;
    }
}
