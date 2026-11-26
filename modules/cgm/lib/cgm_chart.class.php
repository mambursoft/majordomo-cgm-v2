<?php
/** Local GD chart: glucose + food + insulin. No CDN, no Python. */
class cgmChart {
 public function png($hours=24,$width=1200,$height=420){
  if(!function_exists('imagecreatetruecolor'))return '';
  $all=SQLSelect("SELECT TS,SGV FROM cgm_readings ORDER BY TS DESC LIMIT 5000"); $n=count($all); if(!$n)return '';
  $minTs=(int)$all[$n-1]['TS']; $maxTs=(int)$all[0]['TS'];
  $span=max((int)$hours*3600,(int)(($maxTs-$minTs)*1.1)+3600); $from=$maxTs-$span;
  $rows=array(); foreach($all as $r){if((int)$r['TS']>=$from)$rows[]=$r;} $rows=array_reverse($rows);
  $im=imagecreatetruecolor($width,$height); $white=imagecolorallocate($im,255,255,255);
  $grid=imagecolorallocate($im,230,230,230); $band=imagecolorallocate($im,225,245,225);
  $line=imagecolorallocate($im,41,128,185); $food=imagecolorallocate($im,39,174,96);
  $ins=imagecolorallocate($im,192,57,43); $text=imagecolorallocate($im,80,80,80);
  imagefill($im,0,0,$white);
  $top=30;$bottom=$height-40;$left=50;$right=$width-20;
  $yMax=20;$yMin=2;
  $mapY=function($v)use($top,$bottom,$yMin,$yMax){ return $bottom-(($v-$yMin)/($yMax-$yMin))*($bottom-$top); };
  imagefilledrectangle($im,$left,$mapY(10),$right,$mapY(4),$band);
  for($v=4;$v<=20;$v+=2){ $y=$mapY($v); imageline($im,$left,$y,$right,$y,$grid); imagestring($im,2,8,$y-6,$v.' mmol',$text); }
  $x=function($ts)use($left,$right,$from,$hours){ return $left+(($ts-$from)/($hours*3600))*($right-$left); };
  $prev=false; foreach($rows as $r){ $px=$x((int)$r['TS']); $py=$mapY((float)$r['SGV']/18);
   if($prev)imageline($im,$prev[0],$prev[1],$px,$py,$line); $prev=array($px,$py); }
  $tr=SQLSelect("SELECT TS,CARBS,INSULIN FROM cgm_treatments WHERE TS>=".$from);
  foreach(array_merge($tr,SQLSelect("SELECT TS,CARBS,INSULIN FROM cgm_injections WHERE TS>=".$from)) as $t){
   $px=$x((int)$t['TS']); if((float)$t['CARBS']>0){imagefilledellipse($im,$px,$bottom,8,8,$food);} if((float)$t['INSULIN']>0){imagefilledrectangle($im,$px-4,$bottom-8,$px+4,$bottom,$ins);} }
  imagestring($im,2,$left,$height-20,date('H:i',$from).' - '.date('H:i'),$text);
  ob_start();imagepng($im);$bin=ob_get_clean();imagedestroy($im);return $bin;
 }
}