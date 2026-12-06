<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

require_once __DIR__.'/sync.php';
aih_ucenter_sync::continueFlow();
