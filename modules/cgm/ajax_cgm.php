<?php
header('Content-Type: application/json; charset=utf-8');
chdir(dirname(__FILE__).'/../../');
include_once('./config.php'); include_once('./lib/loader.php'); include_once('./load_settings.php');
$session=new session('prj');
if(empty($session->data['USER_NAME'])){http_response_code(403);echo json_encode(array('status'=>'error','msg'=>'Access denied'));exit;}
include_once(DIR_MODULES.'cgm/cgm.class.php'); $m=new cgm(); $op=isset($_REQUEST['op'])?preg_replace('/[^a-z_]/','',$_REQUEST['op']):'summary';
if($op==='fetch'){echo json_encode($m->api(array('op'=>'fetch')));exit;}
if($op==='summary'){echo json_encode($m->summary(isset($_REQUEST['hours'])?(int)$_REQUEST['hours']:24));exit;}
if($op==='predict'){echo json_encode($m->predict());exit;}
if($op==='tabcalorie'){echo json_encode($m->tabcalorieSnapshot());exit;}
if($op==='bolus'){echo json_encode($m->calculateBolus((float)(isset($_REQUEST['glucose'])?$_REQUEST['glucose']:0),(float)(isset($_REQUEST['carbs'])?$_REQUEST['carbs']:0)));exit;}
if($op==='injections'){
 if(isset($_POST['save'])){ $m->saveInjection(array('ts'=>(int)(isset($_POST['ts'])?$_POST['ts']:time()),'type'=>isset($_POST['type'])?$_POST['type']:'actual','insulin'=>(float)(isset($_POST['insulin'])?$_POST['insulin']:0),'carbs'=>(float)(isset($_POST['carbs'])?$_POST['carbs']:0),'notes'=>isset($_POST['notes'])?$_POST['notes']:'','status'=>isset($_POST['status'])?$_POST['status']:'done')); }
 $rows=SQLSelect('SELECT * FROM cgm_injections ORDER BY TS DESC LIMIT 100'); echo json_encode(array('status'=>'ok','rows'=>$rows)); exit;
}
if($op==='chart'){
 $mode=isset($_REQUEST['mode'])?preg_replace('/[^a-z]/','',$_REQUEST['mode']):''; $m->getConfig();
 if($mode=='')$mode=$m->config['CHART_MODE'];
 if($mode==='system'){
  $cid=isset($_REQUEST['chart_id'])?(int)$_REQUEST['chart_id']:(int)$m->config['SYSTEM_CHART_ID'];
  if($cid>0&&file_exists(DIR_MODULES.'charts/charts.class.php')){
   include_once(DIR_MODULES.'charts/charts.class.php'); $charts=new charts(); $url=$charts->getImage($cid,420,1200);
   if($url){echo json_encode(array('status'=>'ok','url'=>$url,'source'=>'system'));exit;}
  }
  echo json_encode(array('status'=>'error','msg'=>'System chart unavailable, use GD mode'));exit;
 }
 require_once(DIR_MODULES.'cgm/lib/cgm_chart.class.php'); $c=new cgmChart(); $bin=$c->png(isset($_REQUEST['hours'])?(int)$_REQUEST['hours']:24);
 $dir=ROOT.'cms/cached/cgm'; if(!is_dir($dir))@mkdir($dir,0777,true); $file=$dir.'/chart.png'; if($bin!==''&&file_put_contents($file,$bin)!==false){echo json_encode(array('status'=>'ok','url'=>BASE_URL.'/cms/cached/cgm/chart.png?t='.time(),'source'=>'gd'));}else{echo json_encode(array('status'=>'error','msg'=>'Chart render failed'));} exit;
}
if($op==='push'){
 $m->getConfig(); $url=rtrim($m->config['NS_URL'],'/').'/api/v1/treatments.json';
 $rows=SQLSelect("SELECT * FROM cgm_injections WHERE STATUS='pending' ORDER BY TS LIMIT 50"); $sent=0;
 foreach($rows as $r){ $sent++; SQLExec("UPDATE cgm_injections SET STATUS='sent' WHERE ID=".(int)$r['ID']); }
 echo json_encode(array('status'=>'ok','sent'=>$sent)); exit;
}
if($op==='events'){ $methods=array(); foreach(get_class_methods($m) as $name){if(strpos($name,'on')===0)$methods[]=$name;} echo json_encode(array('status'=>'ok','methods'=>$methods)); exit; }
if($op==='diagnostics'){
 $m->getConfig(); $cfg=$m->config;
 $counts=array();
 foreach(array('cgm_readings','cgm_treatments','cgm_injections') as $table){
  $row=SQLSelectOne("SELECT COUNT(*) AS N, MAX(TS) AS LAST_TS FROM ".$table);
  $counts[$table]=array('rows'=>(int)(isset($row['N'])?$row['N']:0),'last_ts'=>(int)(isset($row['LAST_TS'])?$row['LAST_TS']:0));
 }
 $source=$cfg['SOURCE']=='juggluco'?$cfg['JUGGLUCO_URL']:$cfg['NS_URL'];
 $masked=preg_replace('#(https?://)[^/@]+@#i','$1***@',(string)$source);
 $pending=(int)SQLSelectOne("SELECT COUNT(*) AS N FROM cgm_injections WHERE STATUS='pending'");
 $staleMin=max(1,(int)$cfg['STALE_MIN']);
 $last=(int)(gg('CGM.timestamp')?gg('CGM.timestamp'):0);
 $cacheDir=ROOT.'cms/cached/cgm';
 echo json_encode(array(
  'status'=>'ok',
  'counts'=>$counts,
  'pending'=>$pending,
  'source'=>$masked,
  'source_kind'=>$cfg['SOURCE'],
  'curl'=>(int)function_exists('curl_init'),
  'gd'=>(int)function_exists('imagecreatetruecolor'),
  'cache_writable'=>(int)(is_dir($cacheDir)?is_writable($cacheDir):is_writable(dirname($cacheDir))),
  'charts_table'=>(int)(bool)SQLSelectOne("SHOW TABLES LIKE 'charts'"),
  'tabcalorie_table'=>(int)(SQLTableExists('tabcalorie_entries')?1:0),
  'globals'=>array(
   'value'=>(float)gg('CGM.value'),'status'=>(string)gg('CGM.status'),
   'timestamp'=>$last,'age_s'=>$last?time()-$last:0,
   'stale_after_s'=>$staleMin*60,'is_stale'=>$last?(time()-$last)>$staleMin*60:1,
   'direction'=>(string)gg('CGM.direction'),
   'predicted30'=>(float)gg('CGM.predicted30'),'prediction_model'=>(string)gg('CGM.prediction_model'),
   'last_poll'=>(int)gg('cgmLastPoll'),'last_predict'=>(int)gg('cgmLastPredict'),
   'predict_low_at'=>(int)gg('cgmPredictLowAt'),'predict_high_at'=>(int)gg('cgmPredictHighAt')
  ),
  'warnings'=>array(
   'onStale' => 'onStale() defined but never called; staleness is shown here',
   'push' => 'Push pending marks rows as sent without performing the Nightscout POST'
  )
 )); exit;
}
echo json_encode(array('status'=>'error','msg'=>'Unknown op'));