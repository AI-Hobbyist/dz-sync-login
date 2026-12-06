<?php

if(!defined('IN_DISCUZ') || !defined('IN_ADMINCP')) {
	exit('Access Denied');
}

if(($operation ?? '') === 'upgrade') {
	foreach(table_common_pluginvar::t()->fetch_all_by_pluginid($plugin['pluginid']) as $setting) {
		if($setting['variable'] === 'identity' && $setting['value'] !== 'shared_uid') {
			cpmsg('当前论坛使用账号绑定模式。请先确认论坛与外部 UCenter 已经共用同一 UID，再在旧版插件设置中切换为「共享 UID」并重新升级。', '', 'error');
		}
	}
}
