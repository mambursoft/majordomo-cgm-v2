<?php
chdir(dirname(__FILE__).'/../');
include_once('./config.php'); include_once('./lib/loader.php'); include_once('./load_settings.php');
include_once(DIR_MODULES.'cgm/cgm.class.php');
$cgm=new cgm();
$cgm->getConfig();
$period=max(1,(int)$cgm->config['POLL_MIN'])*60;
if(!function_exists('sg')){ $cgm->api(array('op'=>'fetch')); }
else{ $last=(int)gg('cgmLastPoll'); if(time()-$last>=$period){ sg('cgmLastPoll',time()); $cgm->api(array('op'=>'fetch')); } }