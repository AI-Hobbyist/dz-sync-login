<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

class plugin_aih_ucenter_sync_member {
	private int $initialUid = 0;
	private int $logoutUid = 0;

	public function logging(): void {
		$this->initialUid = (int)getglobal('uid');
		if(($_GET['action'] ?? '') === 'logout' && ($_GET['formhash'] ?? '') === getglobal('formhash')) {
			$this->logoutUid = $this->initialUid;
		}
	}

	public function logging_message(array $hook): void {
		if(defined('IN_RESTFUL') || getgpc('ajaxdata') === 'json') {
			return;
		}
		[$message, $destination, $values] = $hook['param'];
		$uid = (int)getglobal('uid');
		$action = $_GET['action'] ?? '';
		$login = !$this->initialUid && $uid && in_array($action, ['login', 'login_mobile'], true)
			&& in_array($message, ['login_succeed', 'location_login_succeed'], true);
		$logout = $this->logoutUid && !$uid && $action === 'logout'
			&& in_array($message, ['logout_succeed', 'location_logout_succeed_mobile'], true);
		if(!$login && !$logout) {
			return;
		}

		require_once __DIR__.'/sync.php';
		$url = aih_ucenter_sync::startUrl($logout ? $this->logoutUid : $uid, $logout, (string)$destination);
		if($url === '') {
			return;
		}
		if(getglobal('inajax')) {
			showmessage($message, $url, $values, ['location' => true, 'clean_msgforward' => true]);
			return;
		}
		dheader('Location: '.$url, true, 303);
	}
}

class mobileplugin_aih_ucenter_sync_member extends plugin_aih_ucenter_sync_member {
}
