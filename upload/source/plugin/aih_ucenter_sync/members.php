<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

final class aih_ucenter_sync_members {
	public static function create(int $uid, string $name, string $email, string $ip, int $group, array $credits): bool {
		$records = [
			'common_member' => [
				'uid' => $uid,
				'loginname' => $name,
				'username' => $name,
				'password' => md5(random(10)),
				'email' => $email,
				'groupid' => $group,
				'regdate' => TIMESTAMP,
				'emailstatus' => 0,
				'credits' => dintval($credits[0]),
				'timeoffset' => 9999,
			],
			'common_member_status' => [
				'uid' => $uid,
				'regip' => $ip,
				'lastip' => $ip,
				'lastvisit' => TIMESTAMP,
				'lastactivity' => TIMESTAMP,
			],
			'common_member_count' => ['uid' => $uid],
			'common_member_profile' => ['uid' => $uid, 'bio' => '', 'interest' => '', 'fields' => '{}'],
			'common_member_field_forum' => [
				'uid' => $uid,
				'medals' => '',
				'sightml' => '',
				'groupterms' => '',
				'groups' => '',
			],
			'common_member_field_home' => [
				'uid' => $uid,
				'spacecss' => '',
				'blockposition' => '',
				'recentnote' => '',
				'spacenote' => '',
				'privacy' => '',
				'feedfriend' => '',
				'acceptemail' => '',
				'magicgift' => '',
				'stickblogs' => '',
			],
		];
		for($index = 1; $index <= 8; $index++) {
			$records['common_member_count']['extcredits'.$index] = dintval($credits[$index]);
			$records['common_member_profile']['field'.$index] = '';
		}
		DB::query('START TRANSACTION');
		foreach($records as $table => $row) {
			if(!DB::insert($table, $row, false, false, true)) {
				DB::query('ROLLBACK');
				return false;
			}
		}
		DB::query('COMMIT');
		table_common_member::t()->clear_cache($uid);
		return true;
	}
}
