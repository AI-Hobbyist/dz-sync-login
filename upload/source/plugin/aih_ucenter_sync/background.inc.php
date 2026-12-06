<?php

if(!defined('IN_DISCUZ')) {
	exit('Access Denied');
}

header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=86400');
readfile(__DIR__.'/img/ucenter-sync-portrait-v2.jpg');
exit;
