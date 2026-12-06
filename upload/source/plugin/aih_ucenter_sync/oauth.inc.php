<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

if(!account_base::validatorSign()) {
	dheader('Location: '.getglobal('siteurl'));
}

if(!getglobal('uid')) {
	require_once __DIR__.'/sync.php';
	header_register_callback(static function (): void {
		$uid = (int)getglobal('uid');
		if(!$uid || http_response_code() !== 302) {
			return;
		}
		foreach(headers_list() as $header) {
			if(strncasecmp($header, 'Location:', 9) !== 0) {
				continue;
			}
			$url = aih_ucenter_sync::startUrl($uid, false, trim(substr($header, 9)));
			if($url !== '') {
				header('Location: '.$url, true, 303);
			}
			return;
		}
	});
}

(new account_ucenter())->getLoginUser();
