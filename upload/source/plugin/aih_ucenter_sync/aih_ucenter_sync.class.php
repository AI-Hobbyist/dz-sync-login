<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

class plugin_aih_ucenter_sync_member {
	private int $initialUid = 0;
	private int $logoutUid = 0;

	public function register(): void {
		if(defined('IN_RESTFUL') || getglobal('uid') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
			|| array_diff(array_keys($_GET), ['app', 'mod', 'mobile', 'referer'])) {
			return;
		}

		$settings = getglobal('cache/plugin/aih_ucenter_sync') ?? [];
		if(($settings['external_registration_enabled'] ?? '0') !== '1') {
			return;
		}
		$url = trim($settings['external_registration_url'] ?? '');
		if(strlen($url) > 2048 || str_contains($url, '\\') || filter_var($url, FILTER_VALIDATE_URL) === false) {
			return;
		}
		$target = parse_url($url);
		$site = parse_url((string)getglobal('siteurl'));
		if(strtolower($target['scheme']) !== 'https' || isset($target['user']) || isset($target['pass'])
			|| (strcasecmp($target['host'], $site['host'] ?? '') === 0 && ($target['port'] ?? 443) === ($site['port'] ?? 443))) {
			return;
		}

		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		header('Location: '.$url, true, 302);
		exit;
	}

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
