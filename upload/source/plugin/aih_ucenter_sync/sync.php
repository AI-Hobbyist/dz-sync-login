<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

require_once __DIR__.'/SyncProgress.php';

final class aih_ucenter_sync {
	private const ENDPOINT = 'api/uc.php';
	private const CONTINUATION = 'api/discuz-sync-next.php';
	private const TTL = 60;
	private const CACHE_PREFIX = 'dzsync:';
	private const COOKIE = 'discuz_sync_flow';

	private static function config(): array {
		static $config;
		if($config === null) {
			if(getglobal('cache/plugin') === null) {
				loadcache('plugin');
			}
			$settings = getglobal('cache/plugin/aih_ucenter_sync') ?? [];
			if(($settings['identity'] ?? 'shared_uid') !== 'shared_uid') {
				return $config = [];
			}
			$localFile = __DIR__.'/config.local.php';
			$local = is_file($localFile) ? require $localFile : [];
			$config = [
				'ucenter_url' => trim($settings['ucenter_url'] ?? ''),
				'rest_app_id' => trim($settings['rest_app_id'] ?? ''),
				'rest_secret' => $local['rest_secret'] ?? '',
				'sync_background' => trim($settings['sync_background'] ?? ''),
				'callbacks' => self::callbackList(
					preg_split('/\\R/', trim($settings['callback_urls'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)
				),
			];
		}
		return $config;
	}

	public static function startUrl(int $forumUid, bool $logout, string $destination): string {
		$config = self::config();
		if(!$forumUid || empty($config['callbacks']) || !getglobal('config/security/authkey')) {
			return '';
		}
		loaducenter();
		if(UC_STANDALONE) {
			return '';
		}
		$siteUrl = getglobal('siteurl');
		$origin = self::origin($siteUrl);
		if(!$origin) {
			return '';
		}
		if($origin && str_starts_with($destination, $origin.'/')) {
			$destination = substr($destination, strlen($origin));
		}
		$path = self::localPath($destination);
		$base = parse_url($siteUrl, PHP_URL_PATH) ?: '/';
		if($path === null && $destination !== '' && !str_starts_with($destination, '/')
			&& !parse_url($destination, PHP_URL_SCHEME)) {
			$path = self::localPath($base.$destination);
		}
		$pathPart = $path === null ? null : parse_url(rawurldecode($path), PHP_URL_PATH);
		if($pathPart === $base.self::ENDPOINT || $pathPart === $base.self::CONTINUATION) {
			$path = null;
		}
		$path ??= $base;
		$ticket = self::seal(['forum_uid' => $logout ? 0 : $forumUid, 'uid' => $forumUid, 'logout' => $logout, 'path' => $path]);
		return $siteUrl.self::ENDPOINT.'?start='.rawurlencode($ticket);
	}

	public static function handle(): void {
		$config = self::config();
		loaducenter();
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		if(!$config || UC_STANDALONE || !getglobal('config/security/authkey')) {
			self::denied();
		}
		if(isset($_GET['start'])) {
			self::start($config);
		}
		self::receive($config);
	}

	private static function start(array $config): void {
		$message = self::unseal($_GET['start']);
		if(!isset($message['forum_uid']) || $message['forum_uid'] !== (int)getglobal('uid')) {
			self::denied();
		}
		$path = $message['path'];
		$targets = self::targets(self::scripts($config, $message['logout'] ? null : $message['uid']), $config['callbacks']);
		$targets = array_values($targets);
		$progress = AIHUCenterSyncProgress::begin(
			self::origin(getglobal('siteurl')), (string)getglobal('setting/bbname'), $config['callbacks'],
			$targets, $message['logout'] ? null : (string)getglobal('username')
		);
		self::advance($targets, $path, $progress);
	}

	public static function continueFlow(): void {
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
		loaducenter();
		if(!self::config() || UC_STANDALONE || !getglobal('config/security/authkey')) {
			self::denied();
		}
		$token = getglobal(self::COOKIE, 'cookie');
		$flow = is_string($token) ? self::unseal($token) : [];
		if(!isset($flow['key'], $flow['uid']) || $flow['uid'] !== (int)getglobal('uid')) {
			self::denied();
		}
		dsetcookie(self::COOKIE, '', -1, 1, true);
		$table = 'common_syscache';
		$data = DB::fetch_first('SELECT data FROM %t WHERE cname=%s AND dateline>=%d', [$table, $flow['key'], time() - self::TTL]);
		DB::query('DELETE FROM %t WHERE cname=%s', [$table, $flow['key']]);
		if(!$data || DB::affected_rows() !== 1) {
			self::denied();
		}
		$state = json_decode($data['data'], true, flags: JSON_THROW_ON_ERROR);
		$progress = $state['progress'] ?? null;
		if($progress !== null) {
			AIHUCenterSyncProgress::consume($progress, $_GET['uc_result'] ?? null, $_GET['uc_site'] ?? null);
		}
		self::advance($state['targets'], $state['path'], $progress);
	}

	private static function advance(array $targets, string $path, ?array $progress): void {
		$target = array_shift($targets);
		$view = $progress === null ? [] : AIHUCenterSyncProgress::next($progress, $target);
		if($target === null) {
			if($progress !== null) {
				self::hop($path, '', $path, $view);
			}
			self::redirect($path);
		}
		if(!$targets && $progress === null) {
			self::hop($target, $path, $path, []);
		}
		$key = self::CACHE_PREFIX.bin2hex(random_bytes(12));
		if(!self::store($key, json_encode(['targets' => $targets, 'path' => $path, 'progress' => $progress], JSON_THROW_ON_ERROR))) {
			self::redirect($path);
		}
		dsetcookie(self::COOKIE, self::seal(['key' => $key, 'uid' => (int)getglobal('uid')]), self::TTL, 1, true);
		$base = parse_url(getglobal('siteurl'), PHP_URL_PATH) ?: '/';
		self::hop($target, $base.self::CONTINUATION, $path, $view);
	}

	private static function hop(string $target, string $path, string $destination, array $progress): void {
		$url = $target;
		if($path !== '') {
			parse_str(parse_url($target, PHP_URL_QUERY), $query);
			$query['return_path'] = $path;
			$query['_ucenter_direct'] = '1';
			$url = self::origin($target).parse_url($target, PHP_URL_PATH).'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
		}
		$base = (string)getglobal('siteurl');
		$background = self::backgroundPath(self::config()['sync_background'] ?? '', $base)
			?? rtrim((string)parse_url($base, PHP_URL_PATH), '/').'/plugin.php?id=aih_ucenter_sync:background';
		$siteName = (string)getglobal('setting/bbname');
		header('Referrer-Policy: origin');
		header('Content-Type: text/html; charset=utf-8');
		echo AIHUCenterSyncProgress::page(__DIR__.'/sync-progress.html',
			$url, $destination, $siteName, $background, $progress);

		exit;
	}

	public static function backgroundPath(string $value, string $base): ?string
	{
	    $value = trim($value);
	    if ($value === '' || strlen($value) > 2048 || str_starts_with($value, '//')
	        || str_contains($value, '\\') || preg_match('/[\x00-\x20\x7f]/', $value)) {
	        return null;
	    }
	    $parts = parse_url($value);
	    if ($parts === false || empty($parts['path']) && empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
	        return null;
	    }
	    if (isset($parts['scheme'])) {
	        return strtolower($parts['scheme']) === 'https' && !empty($parts['host'])
	            && filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : null;
	    }
	    return str_starts_with($value, '/') ? $value : rtrim($base, '/').'/'.$value;
	}

	private static function receive(array $config): void {
		$code = $_GET['code'] ?? null;
		$key = UC_KEY;
		if(!is_string($code) || strlen($code) > 4096 || $key === '' || !self::canonicalCode($code)) {
			self::denied();
		}
		parse_str(uc_authcode($code, 'DECODE', $key), $message);
		$time = self::positiveInt($message['time'] ?? null);
		if(!$time || abs(time() - $time) > self::TTL) {
			self::denied();
		}
		$action = $message['action'] ?? null;
		if($action === 'test') {
			header('Content-Type: text/plain; charset=utf-8');
			exit('1');
		}
		$origin = self::origin($_SERVER['HTTP_REFERER'] ?? '');
		$path = self::localPath($_GET['return_path'] ?? null);
		$pathPart = $path === null ? null : parse_url(rawurldecode($path), PHP_URL_PATH);
		if(!$origin || !isset($config['callbacks'][$origin]) || $path === null
			|| $origin.$pathPart === $config['callbacks'][$origin] || $time !== self::positiveInt($_GET['time'] ?? null)) {
			self::denied();
		}
		require_once libfile('function/member');
		$active = (int)getglobal('uid');
		if($action === 'synlogin') {
			$uid = self::positiveInt($message['uid'] ?? null);
			if(!$uid || ($active && $active !== $uid)) {
				self::declineLogin($origin, $path);
			}
			$member = getuserbyuid($uid, 1);
			if($member && !self::loginAllowed($member)) {
				self::declineLogin($origin, $path);
			}
			self::claim($code);
			$member = self::syncSharedMember($uid, $member);
			if(!$member || !self::loginAllowed($member)) {
				self::declineLogin($origin, $path);
			}
			if(!$active) {
				setloginstatus($member, 0);
			}
		} elseif($action === 'synlogout') {
			self::claim($code);
			if($active) {
				clearcookies();
			}
		} else {
			self::denied();
		}
		self::redirect(AIHUCenterSyncProgress::report($origin, $path, 'done', (string)getglobal('setting/bbname')));
	}

	private static function declineLogin(string $origin, string $path): void {
		if(($_GET['_ucenter_direct'] ?? '') === '1' && preg_match('~^/(?:api/ucenter-sync-next\?flow=[a-f0-9]{32,48}|user/ucenter/sync/next/[a-f0-9]{32}|api/discuz-sync-next\.php)$~D', $path)) {
			self::redirect(AIHUCenterSyncProgress::report($origin, $path, 'failed', (string)getglobal('setting/bbname')));
		}
		self::denied();
	}

	private static function loginAllowed(array $member): bool {
		$freeze = (int)$member['freeze'];
		return $freeze <= 0 && $freeze !== -2 && (int)$member['groupid'] !== 8;
	}

	private static function syncSharedMember(int $uid, array $member): array {
		$profile = uc_get_user($uid, 1);
		if(!is_array($profile) || (string)($profile[0] ?? '') !== (string)$uid
			|| !is_string($profile[1] ?? null) || !is_string($profile[2] ?? null)) {
			return [];
		}
		[, $name, $email] = $profile;
		$nameValid = strlen($name) >= 3 && strlen($name) <= 22
			&& !preg_match('/[\x00-\x20\x7f%,*"<>\&()\']/u', $name);
		$emailFree = filter_var($email, FILTER_VALIDATE_EMAIL) !== false
			&& !DB::result_first('SELECT uid FROM %t WHERE email = %s AND uid <> %d', ['common_member', $email, $uid])
			&& (!getglobal('setting/membersplit') || !DB::result_first(
				'SELECT uid FROM %t WHERE email = %s AND uid <> %d', ['common_member_archive', $email, $uid]));
		$nameFree = $nameValid && self::memberNameAvailable($uid, $name);
		if($member) {
			return self::syncMemberProfile($uid, $member, $nameFree ? $name : null, $emailFree ? $email : null);
		}

		$settings = getglobal('setting');
		$group = (int)($settings['newusergroupid'] ?? 0);
		if(!$nameFree || !$emailFree || empty($settings['fastactivation']) || !empty($settings['regverify']) || !$group) {
			return [];
		}
		$credits = array_pad(explode(',', (string)$settings['initcredits']), 9, 0);
		require_once __DIR__.'/members.php';
		$created = aih_ucenter_sync_members::create($uid, $name, $email, (string)getglobal('clientip'), $group, $credits);
		return $created ? table_common_member::t()->fetch($uid, true) : [];
	}

	private static function memberNameAvailable(int $uid, string $name): bool {
		$members = table_common_member::t();
		$nameOwner = (int)$members->fetch_uid_by_username($name, 1);
		$loginOwner = (int)$members->fetch_uid_by_loginname($name, 1);
		return (!$nameOwner || $nameOwner === $uid) && (!$loginOwner || $loginOwner === $uid);
	}

	private static function syncMemberProfile(int $uid, array $member, ?string $name, ?string $email): array {
		$table = table_common_member::t()->fetch($uid) ? 'common_member' : 'common_member_archive';
		if($name !== null && ($member['username'] !== $name || $member['loginname'] !== $name)) {
			DB::query('UPDATE %t SET username = %s, loginname = %s WHERE uid = %d', [$table, $name, $name, $uid], true);
		}
		if($email !== null && $member['email'] !== $email) {
			DB::query('UPDATE %t SET email = %s, emailstatus = 0 WHERE uid = %d', [$table, $email, $uid]);
		}
		C::t($table)->clear_cache($uid);
		return C::t($table)->fetch($uid, true);
	}

	private static function scripts(array $config, ?int $uid): string {
		$account = getglobal('setting/ucenter') ?: [];
		$url = rtrim($config['ucenter_url'] ?: ($account['url'] ?? UC_API), '/');
		$appId = $config['rest_app_id'] ?: ($account['appid'] ?? '');
		$secret = $config['rest_secret'] ?: ($account['secret'] ?? '');
		$legacyId = (int)UC_APPID;
		if(!self::origin($url) || str_contains($url, '?') || !$appId || !$secret || $legacyId <= 0 || !function_exists('curl_init')) {
			return '';
		}
		$endpoint = $url.'/api/?';
		$token = json_decode(self::request($endpoint.'/token', $appId, $secret), true)['token'] ?? null;
		if(!is_string($token) || $token === '' || preg_match('/[\r\n]/', $token)) {
			return '';
		}
		$action = $uid === null ? '/user/synlogout/' : '/user/synlogin/';
		return self::request($endpoint.$action.$legacyId, $appId, $secret, $token, $uid === null ? [] : ['uid' => $uid]);
	}

	private static function request(string $url, string $appId, string $secret, ?string $token = null, array $fields = []): string {
		$nonce = bin2hex(random_bytes(16));
		$time = time();
		$headers = [
			'Content-Type: application/x-www-form-urlencoded',
			'appid: '.$appId,
			'nonce: '.$nonce,
			't: '.$time,
			'sign: '.base64_encode(hash('sha256', $nonce.$time.$secret)),
		];
		if($token !== null) {
			$headers[] = 'token: '.$token;
		}
		$handle = curl_init($url);
		curl_setopt_array($handle, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => http_build_query($fields),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT => 6,
			CURLOPT_HTTPHEADER => $headers,
		]);
		$body = curl_exec($handle);
		return is_string($body) && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200 ? $body : '';
	}

	private static function callbackList(mixed $urls): array {
		$callbacks = [];
		if(!is_array($urls) || !array_is_list($urls)) {
			return $callbacks;
		}
		foreach($urls as $url) {
			$endpoint = self::callbackUrl($url);
			if($endpoint === null) {
				return [];
			}
			$origin = self::origin($endpoint);
			if(isset($callbacks[$origin])) {
				return [];
			}
			$callbacks[$origin] = $endpoint;
		}
		return $callbacks;
	}

	private static function callbackUrl(mixed $url, bool $signed = false): ?string {
		if(!is_string($url) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
			return null;
		}
		$origin = self::origin($url);
		$path = parse_url($url, PHP_URL_PATH);
		$query = parse_url($url, PHP_URL_QUERY);
		if(!$origin || !is_string($path) || !preg_match('#^/[A-Za-z0-9._~/-]+$#D', $path)
			|| str_contains($path, '//') || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)
			|| (!$signed && $query !== null)) {
			return null;
		}
		return $origin.$path;
	}

	private static function targets(string $html, array $callbacks): array {
		if($html === '' || !class_exists(DOMDocument::class)) {
			return [];
		}
		$doc = new DOMDocument();
		if(!$doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
			return [];
		}
		$targets = [];
		foreach($doc->getElementsByTagName('script') as $script) {
			$url = $script->getAttribute('src');
			$origin = self::origin($url);
			if(!$origin || !isset($callbacks[$origin]) || self::callbackUrl($url, true) !== $callbacks[$origin]) {
				continue;
			}
			parse_str(parse_url($url, PHP_URL_QUERY) ?: '', $query);
			if(self::positiveInt($query['time'] ?? null) && is_string($query['code'] ?? null) && $query['code'] !== '') {
				$targets[$origin] ??= $url;
			}
		}
		$ordered = [];
		foreach($callbacks as $origin => $callback) {
			if(isset($targets[$origin])) {
				$ordered[$callback] = $targets[$origin];
			}
		}
		return $ordered;
	}

	private static function origin(string $url): ?string {
		$parts = parse_url($url);
		if(strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
			return null;
		}
		$port = $parts['port'] ?? 443;
		return 'https://'.strtolower($parts['host']).($port === 443 ? '' : ':'.$port);
	}

	private static function localPath(mixed $path): ?string {
		if(!is_string($path) || strlen($path) > 2000 || !str_starts_with($path, '/')) {
			return null;
		}
		$decoded = rawurldecode($path);
		$pathPart = parse_url($decoded, PHP_URL_PATH) ?: '';
		if(str_starts_with($decoded, '//') || str_contains($decoded, '\\') || preg_match('/[\x00-\x1f\x7f]/', $decoded)
			|| preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $pathPart)) {
			return null;
		}
		return $path;
	}

	private static function positiveInt(mixed $value): int {
		return is_string($value) && ctype_digit($value) && (string)(int)$value === $value ? (int)$value : 0;
	}

	private static function canonicalCode(string $code): bool {
		$salt = substr($code, 0, 4);
		$payload = substr($code, 4);
		$binary = base64_decode($payload, true);
		return strlen($salt) === 4 && ctype_xdigit($salt) && $binary !== false && strlen($binary) > 26
			&& rtrim(base64_encode($binary), '=') === $payload;
	}

	private static function claim(string $code): void {
		$key = self::CACHE_PREFIX.substr(hash('sha256', $code), 0, 25);
		if(!self::store($key, '')) {
			self::denied();
		}
	}

	private static function store(string $key, string $data): bool {
		$table = 'common_syscache';
		DB::query('DELETE FROM %t WHERE cname LIKE %s AND dateline<%d', [$table, self::CACHE_PREFIX.'%', time() - 2 * self::TTL]);
		DB::query('INSERT IGNORE INTO %t (cname, ctype, dateline, data) VALUES (%s, 0, %d, %s)', [$table, $key, time(), $data]);
		return DB::affected_rows() === 1;
	}

	private static function seal(array $data): string {
		return authcode(json_encode($data, JSON_THROW_ON_ERROR), 'ENCODE', getglobal('config/security/authkey').':discuz-sync', self::TTL);
	}

	private static function unseal(mixed $value): array {
		if(!is_string($value) || strlen($value) > 4096) {
			return [];
		}
		return json_decode(authcode($value, 'DECODE', getglobal('config/security/authkey').':discuz-sync'), true) ?: [];
	}

	private static function redirect(string $url): void {
		header('Location: '.$url, true, 303);
		exit;
	}

	private static function denied(): void {
		http_response_code(403);
		header('Content-Type: text/plain; charset=utf-8');
		exit('-1');
	}
}
