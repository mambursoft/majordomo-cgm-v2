<?php
/** CGM module: Nightscout + Juggluco + TabCalorie + injections. PHP 7.3, no Python. */
class cgm extends module
{
 function __construct(){ $this->name='cgm'; $this->title='CGM / Nightscout'; $this->module_category='<#LANG_SECTION_APPLICATIONS#>'; $this->checkInstalled(); }
 function getConfig(){ include_once(ROOT.'config.php'); $this->config=array(); if(SQLSelectOne("SHOW TABLES LIKE 'modules'")){$rec=SQLSelectOne("SELECT ID,DATA FROM modules WHERE NAME='".$this->name."'"); $this->module_id=isset($rec['ID'])?(int)$rec['ID']:0; if(!empty($rec['DATA'])){$this->config=@unserialize($rec['DATA']);}} if(!is_array($this->config))$this->config=array();
  $def=array('SOURCE'=>'nightscout','NS_URL'=>'','NS_SECRET'=>'','JUGGLUCO_URL'=>'http://127.0.0.1:17580','LOW'=>4.0,'VERY_LOW'=>3.0,'TARGET'=>7.0,'HIGH'=>10.0,'VERY_HIGH'=>13.9,'ICR'=>10,'ISF'=>3,'NOTIFY_SCRIPT'=>'','CALENDAR_SCRIPT'=>'','STALE_MIN'=>5,'TABCALORIE_ENABLED'=>1,'TABCALORIE_TABLE'=>'tabcalorie_days','TABCALORIE_DATE_COL'=>'DAY_DATE','POLL_MIN'=>5,'CHART_MODE'=>'gd','SYSTEM_CHART_ID'=>0,'PREDICT_ENABLED'=>1,'PREDICT_WINDOW_MIN'=>20,'PREDICT_LOW_MIN'=>40,'PREDICT_HIGH_MIN'=>60,'PREDICT_HORIZON'=>99);
  foreach($def as $k=>$v){ if(!isset($this->config[$k]))$this->config[$k]=$v; }
 }
 function saveConfig(){ if(!$this->module_id)$this->getConfig(); if(!$this->module_id||!SQLSelectOne("SHOW TABLES LIKE 'modules'"))return; SQLUpdate('modules',array('ID'=>$this->module_id,'DATA'=>serialize($this->config))); }
 function admin(&$out){ $this->getConfig(); foreach($this->config as $k=>$v)$out[$k]=$v; $labels=array('SOURCE'=>'Source','NS_URL'=>'Nightscout URL','NS_SECRET'=>'Nightscout API secret','JUGGLUCO_URL'=>'Juggluco URL','LOW'=>'Low mmol/l','VERY_LOW'=>'Very low mmol/l','TARGET'=>'Target mmol/l','HIGH'=>'High mmol/l','VERY_HIGH'=>'Very high mmol/l','ICR'=>'Insulin/carbs ratio (g per unit)','ISF'=>'Insulin sensitivity (mmol per unit)','NOTIFY_SCRIPT'=>'Notify script','CALENDAR_SCRIPT'=>'Google Calendar script','STALE_MIN'=>'Stale alert minutes','TABCALORIE_ENABLED'=>'TabCalorie integration','TABCALORIE_TABLE'=>'TabCalorie daily table','TABCALORIE_DATE_COL'=>'TabCalorie date column','POLL_MIN'=>'Poll minutes','CHART_MODE'=>'Chart mode (gd/system)','SYSTEM_CHART_ID'=>'Existing system chart ID','PREDICT_ENABLED'=>'Prediction enabled','PREDICT_WINDOW_MIN'=>'Prediction window (minutes)','PREDICT_LOW_MIN'=>'Predict low alert (minutes)','PREDICT_HIGH_MIN'=>'Predict high alert (minutes)','PREDICT_HORIZON'=>'Prediction horizon (minutes)'); foreach($this->config as $k=>$v){$out['CONFIG'][]=array('KEY'=>$k,'TITLE'=>isset($labels[$k])?$labels[$k]:$k,'VALUE'=>$v);} if(SQLSelectOne("SHOW TABLES LIKE 'charts'")){$out['SYSTEM_CHARTS']=SQLSelect('SELECT ID,TITLE FROM charts ORDER BY TITLE');} if($this->mode=='update'){ foreach(array_keys($this->config) as $k){ $v=gr(strtolower($k)); if($v!==''||isset($_POST[strtolower($k)])) $this->config[$k]=$v; } $this->saveConfig(); $this->redirect('?md=panel&action=cgm'); } }
 function usual(&$out){ $this->admin($out); }
  function run(){
   $out=array();
   if($this->action=='admin'){$this->admin($out);}else{$this->usual($out);}
   $out['ACTION']=$this->action;
   $templates=array();
   if(defined('DIR_TEMPLATES')){$templates[]=DIR_TEMPLATES.'cgm/action_admin.html';}
   if(defined('ROOT')){$templates[]=ROOT.'templates/cgm/action_admin.html';}
   $templates[]=dirname(dirname(__FILE__)).'/templates/cgm/action_admin.html';
   $template='';
   foreach($templates as $candidate){if(is_file($candidate)){$template=$candidate;break;}}
   if($template===''){$this->result='CGM: template action_admin.html not found';return;}
   $parser=new parser($template,$out,$this);
   $this->result=$parser->result;
  }
 function api($params){ $op=isset($params['op'])?$params['op']:''; if($op=='fetch')return $this->updateFromSource(); if($op=='summary')return $this->summary(24); if($op=='predict')return $this->predict(); if($op=='tabcalorie')return $this->tabcalorieSnapshot(); if($op=='bolus')return $this->calculateBolus((float)(isset($params['glucose'])?$params['glucose']:0),(float)(isset($params['carbs'])?$params['carbs']:0)); return array('status'=>'error','msg'=>'Unknown op'); }
 function request($url,$secret=''){ if(!$url)return ''; $ch=curl_init(); curl_setopt($ch,CURLOPT_URL,$url); curl_setopt($ch,CURLOPT_RETURNTRANSFER,1); curl_setopt($ch,CURLOPT_TIMEOUT,15); $h=array('Accept: application/json'); if($secret!=='')$h[]='API-SECRET: '.sha1($secret); curl_setopt($ch,CURLOPT_HTTPHEADER,$h); $body=curl_exec($ch); $err=curl_error($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); mjdCurlClose($ch); if($err||$code<200||$code>=300)return ''; return $body; }
 function sourceUrl($path){ $src=$this->config['SOURCE']; $base=($src=='juggluco')?rtrim($this->config['JUGGLUCO_URL'],'/'):rtrim($this->config['NS_URL'],'/'); if(!$base)return ''; return $base.$path; }
 function updateFromSource(){ $this->getConfig(); $body=$this->request($this->sourceUrl('/api/v1/entries.json?count=288'),$this->config['NS_SECRET']); $entries=json_decode($body,true); if(!is_array($entries))return array('status'=>'error','msg'=>'No entries'); $n=0; $last=false; foreach($entries as $e){ if(!is_array($e)||!isset($e['sgv']))continue; $ts=isset($e['date'])?(int)($e['date']/1000):time(); SQLExec("INSERT INTO cgm_readings (TS,SGV,DELTA,DIRECTION,RAW) VALUES (".$ts.",".(float)$e['sgv'].",".(float)(isset($e['delta'])?$e['delta']:0).",'".DBSafe(isset($e['direction'])?$e['direction']:'')."','".DBSafe(json_encode($e))."') ON DUPLICATE KEY UPDATE SGV=VALUES(SGV)"); $n++; $last=$e; }
  if($last)$this->processEntry($last); $this->syncTreatments(); $tc=$this->tabcalorieSync(); return array('status'=>'ok','saved'=>$n,'tabcalorie_treatments'=>$tc,'last'=>$last); }
 function syncTreatments(){ $body=$this->request($this->sourceUrl('/api/v1/treatments.json?count=100'),$this->config['NS_SECRET']); $treatments=json_decode($body,true); if(!is_array($treatments))return 0; $n=0; foreach($treatments as $t){ if(!is_array($t)||!isset($t['created_at']))continue; $ts=strtotime($t['created_at']); if(!$ts)continue; SQLExec("INSERT INTO cgm_treatments (TS,EVENT,CARBS,INSULIN,RAW) VALUES (".$ts.",'".DBSafe(isset($t['eventType'])?$t['eventType']:'')."',".(float)(isset($t['carbs'])?$t['carbs']:0).",".(float)(isset($t['insulin'])?$t['insulin']:0).",'".DBSafe(json_encode($t))."') ON DUPLICATE KEY UPDATE RAW=VALUES(RAW)"); $n++; } return $n; }
 function statusName($v){ if($v<$this->config['VERY_LOW'])return 'critical_low'; if($v<$this->config['LOW'])return 'low'; if($v<=$this->config['HIGH'])return 'normal'; if($v<$this->config['VERY_HIGH'])return 'high'; return 'critical_high'; }
 function processEntry($e){ $v=(float)$e['sgv']/18; $status=$this->statusName($v); $ts=!empty($e['date'])?(int)($e['date']/1000):time(); $prev=SQLSelectOne("SELECT SGV FROM cgm_readings WHERE TS<".$ts." ORDER BY TS DESC LIMIT 1"); $prev_v=!empty($prev['SGV'])?((float)$prev['SGV']/18):0; $prev_status=$prev_v>0?$this->statusName($prev_v):''; setGlobal('CGM.value',round($v,1)); setGlobal('CGM.status',$status); setGlobal('CGM.timestamp',time()); setGlobal('CGM.direction',isset($e['direction'])?$e['direction']:''); if($status!==$prev_status && $prev_v>0){ $method='on'.$status; if(method_exists($this,$method))$this->$method($v,$e); $this->notify('CGM: '.$status.' '.round($v,1).' mmol/l',$status); $this->calendarSync($status,round($v,1)); } if($status=='low'||$status=='critical_low')$this->onLow($v,$e); if($status=='high'||$status=='critical_high')$this->onHigh($v,$e); }
 function onCriticalLow($v,$e){ $this->notify('Критична гіпоглікемія: '.$v,'critical'); }
 function onLow($v,$e){ $this->notify('Гіпоглікемія: '.$v,'warning'); }
 function onNormal($v,$e){ }
 function onHigh($v,$e){ $this->notify('Гіперглікемія: '.$v,'warning'); }
 function onCriticalHigh($v,$e){ $this->notify('Критична гіперглікемія: '.$v,'critical'); }
 function onStale($minutes){ $this->notify('Немає даних CGM '.$minutes.' хв','critical'); }
 function notify($msg,$level){ $script=trim($this->config['NOTIFY_SCRIPT']); if($script!=='' && function_exists('runScript')){ runScript($script,array('msg'=>$msg,'level'=>$level,'source'=>'cgm')); } DebMes($msg,'cgm'); }
 function calendarSync($status,$v){ $script=trim($this->config['CALENDAR_SCRIPT']); if($script!=='' && function_exists('runScript')){ runScript($script,array('summary'=>date('H:i').' '.$v.' mmol/l','description'=>$status,'colorId'=>$status=='normal'?2:($status=='critical_low'||$status=='critical_high'?11:6))); } }
 function calculateBolus($glucose,$carbs){ $target=(float)$this->config['TARGET']; $isf=(float)$this->config['ISF']; $icr=(float)$this->config['ICR']; if($isf<=0)$isf=3; if($icr<=0)$icr=10; $correction=($glucose-$target)/$isf; $food=$carbs/$icr; return array('status'=>'ok','correction'=>round($correction,1),'food'=>round($food,1),'total'=>round(max(0,$correction+$food),1)); }
 function tabcalorieCarbs($date){ if(empty($this->config))$this->getConfig(); if(empty($this->config['TABCALORIE_ENABLED']))return 0; $table=preg_replace('/[^a-zA-Z0-9_]/','',$this->config['TABCALORIE_TABLE']); $col=preg_replace('/[^a-zA-Z0-9_]/','',$this->config['TABCALORIE_DATE_COL']); if(!$table||!$col||!SQLTableExists($table))return 0; $t=SQLSelectOne("SELECT SUM(CARBOHYDRATE) AS CARBS FROM ".$table." WHERE ".$col."='".DBSafe($date)."'"); return (float)(!empty($t['CARBS'])?$t['CARBS']:0); }
 function tabcalorieSnapshot(){ if(empty($this->config))$this->getConfig(); $date=date('Y-m-d'); $carbs=$this->tabcalorieCarbs($date); $xe=round($carbs/max(1,(float)gg('TabCalorie.GRAMS_PER_XE')?:(float)gg('TabCalorieGramsPerXe')?:10),1); return array('status'=>empty($this->config['TABCALORIE_ENABLED'])?'off':'ok','date'=>$date,'carbs'=>round($carbs,1),'xe'=>$xe,'globals'=>array('carbs'=>(float)gg('TabCalorie.TotalCarbs'),'xe'=>(float)gg('TabCalorie.TotalXE'))); }
 function tabcalorieSync(){ if(empty($this->config))$this->getConfig(); if(empty($this->config['TABCALORIE_ENABLED'])||!SQLTableExists('tabcalorie_entries'))return 0; $from=date('Y-m-d 00:00:00',strtotime('-2 days')); $rows=SQLSelect("SELECT ENTRY_DATE,CARBOHYDRATE,TITLE FROM tabcalorie_entries WHERE ENTRY_DATE>='".DBSafe($from)."' AND CARBOHYDRATE>0 ORDER BY ENTRY_DATE"); $n=0; foreach($rows as $r){$ts=strtotime($r['ENTRY_DATE']); if(!$ts)continue; SQLExec("INSERT INTO cgm_treatments (TS,EVENT,CARBS,INSULIN,RAW) VALUES (".$ts.",'Meal Bolus',".(float)$r['CARBOHYDRATE'].",0,'".DBSafe(json_encode(array('source'=>'tabcalorie','title'=>$r['TITLE'],'date'=>$r['ENTRY_DATE'])))."') ON DUPLICATE KEY UPDATE RAW=VALUES(RAW),CARBS=VALUES(CARBS)"); $n++;} return $n; }
 function predict(){
  if(empty($this->config))$this->getConfig(); if(empty($this->config['PREDICT_ENABLED']))return array('status'=>'off');
  $window=max(5,min(240,(int)$this->config['PREDICT_WINDOW_MIN'])); $horizon=max(10,min(120,(int)$this->config['PREDICT_HORIZON']));
  $rows=SQLSelect('SELECT TS,SGV FROM cgm_readings ORDER BY TS DESC LIMIT 60'); if(count($rows)<3)return array('status'=>'error','msg'=>'Not enough readings');
  $rows=array_reverse($rows); $last=(int)$rows[count($rows)-1]['TS']; $from=$last-$window*60; $pts=array(); $t0=0;
  foreach($rows as $r){$ts=(int)$r['TS'];if($ts<$from)continue;if(!$t0)$t0=$ts;$pts[]=array('x'=>($ts-$t0)/60,'y'=>(float)$r['SGV']/18);}
  if(count($pts)<3)return array('status'=>'error','msg'=>'Not enough points in window');
  require_once(DIR_MODULES.'cgm/lib/cgm_predict.class.php'); $p=new cgmPredict(); $p->setOrigin(($last-$t0)/60);
  if(!$p->best($pts))return array('status'=>'error','msg'=>'Forecast fit failed');
  $lowIn=$p->crossing((float)$this->config['LOW'],false,$horizon); $highIn=$p->crossing((float)$this->config['HIGH'],true,$horizon);
  $result=array('status'=>'ok','model'=>$p->info(),'now'=>round($p->predict(0),1),'in15'=>round($p->predict(15),1),'in30'=>round($p->predict(30),1),'in60'=>round($p->predict(60),1),'low_in'=>$lowIn,'high_in'=>$highIn);
  setGlobal('CGM.predicted30',$result['in30']); setGlobal('CGM.prediction_model',$result['model']['model']); setGlobal('cgmLastPredict',time());
  if($lowIn>0&&$lowIn<=(float)$this->config['PREDICT_LOW_MIN'])$this->onPredictedLow($result);
  if($highIn>0&&$highIn<=(float)$this->config['PREDICT_HIGH_MIN'])$this->onPredictedHigh($result);
  return $result;
 }
 function onPredictedLow($p){ if((int)gg('cgmPredictLowAt')+1800>time())return; sg('cgmPredictLowAt',time()); $this->notify('Прогноз: гіпоглікемія через '.$p['low_in'].' хв','warning'); }
 function onPredictedHigh($p){ if((int)gg('cgmPredictHighAt')+3600>time())return; sg('cgmPredictHighAt',time()); $this->notify('Прогноз: гіперглікемія через '.$p['high_in'].' хв','warning'); }
 function summary($hours=24){ $this->getConfig(); $from=time()-(int)$hours*3600; $rows=SQLSelect("SELECT SGV,TS FROM cgm_readings WHERE TS>=".$from); $n=count($rows); if(!$n)return array('status'=>'error','msg'=>'No readings'); $low=0;$normal=0;$high=0;$sum=0; foreach($rows as $r){$v=(float)$r['SGV']/18;$sum+=$v;if($v<$this->config['LOW'])$low++;elseif($v<=$this->config['HIGH'])$normal++;else $high++;} return array('status'=>'ok','count'=>$n,'average'=>round($sum/$n,1),'tir'=>round($normal/$n*100,1),'tbr'=>round($low/$n*100,1),'tar'=>round($high/$n*100,1),'gmi'=>round(3.31+0.02392*($sum/$n*18.018),1),'carbs_today'=>round($this->tabcalorieCarbs(date('Y-m-d')),1)); }
 function saveInjection($data){ $ts=isset($data['ts'])?(int)$data['ts']:time(); $type=in_array(isset($data['type'])?$data['type']:'',array('actual','planned'),true)?$data['type']:'actual'; SQLExec("INSERT INTO cgm_injections (TS,TYPE,INSULIN,CARBS,NOTES,STATUS) VALUES (".$ts.",'".$type."',".(float)(isset($data['insulin'])?$data['insulin']:0).",".(float)(isset($data['carbs'])?$data['carbs']:0).",'".DBSafe(isset($data['notes'])?$data['notes']:'')."','".(isset($data['status'])?DBSafe($data['status']):'done')."')"); return array('status'=>'ok'); }
 function install($data=''){ parent::install(); }
 function uninstall(){ SQLDropTable('cgm_readings'); SQLDropTable('cgm_treatments'); SQLDropTable('cgm_injections'); parent::uninstall(); }
 function dbInstall($data){ $data=<<<EOD
cgm_readings: TS int(11) NOT NULL DEFAULT '0'
cgm_readings: SGV float NOT NULL DEFAULT '0'
cgm_readings: DELTA float NOT NULL DEFAULT '0'
cgm_readings: DIRECTION varchar(50) NOT NULL DEFAULT ''
cgm_readings: RAW text
cgm_treatments: TS int(11) NOT NULL DEFAULT '0'
cgm_treatments: EVENT varchar(100) NOT NULL DEFAULT ''
cgm_treatments: CARBS float NOT NULL DEFAULT '0'
cgm_treatments: INSULIN float NOT NULL DEFAULT '0'
cgm_treatments: RAW text
cgm_injections: ID int(10) unsigned NOT NULL auto_increment
cgm_injections: TS int(11) NOT NULL DEFAULT '0'
cgm_injections: TYPE varchar(20) NOT NULL DEFAULT 'actual'
cgm_injections: INSULIN float NOT NULL DEFAULT '0'
cgm_injections: CARBS float NOT NULL DEFAULT '0'
cgm_injections: NOTES varchar(255) NOT NULL DEFAULT ''
cgm_injections: STATUS varchar(50) NOT NULL DEFAULT 'done'
EOD; parent::dbInstall($data); }
}