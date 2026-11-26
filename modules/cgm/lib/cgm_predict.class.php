<?php
/** PHP-only glucose forecast inspired by xDrip momentum models. No medical advice. */
class cgmPredict {
 private $model='linear'; private $a=0; private $b=0; private $err=PHP_INT_MAX; private $origin=0;
 public function setOrigin($x){$this->origin=(float)$x;}
 private function tx($x,$type){ if($type==='log'||$type==='power')return log($x+1); return $x; }
 private function fy($y,$type){ if($type==='exp'||$type==='power')return log(max(1e-6,$y)); return $y; }
 private function unfy($y,$type){ if($type==='exp'||$type==='power')return exp($y); return $y; }
 private function fitPoints($pts,$type){
  $n=count($pts); if($n<2)return false; $sx=0;$sy=0;$sxx=0;$sxy=0;
  foreach($pts as $p){$x=$this->tx((float)$p['x'],$type);$y=$this->fy((float)$p['y'],$type);$sx+=$x;$sy+=$y;$sxx+=$x*$x;$sxy+=$x*$y;}
  $den=$n*$sxx-$sx*$sx; if(abs($den)<1e-9)return false;
  $b=($n*$sxy-$sx*$sy)/$den; $a=($sy-$b*$sx)/$n;
  $err=0; foreach($pts as $p){$pred=$this->unfy($a+$b*$this->tx((float)$p['x'],$type),$type);$err+=pow($pred-(float)$p['y'],2);} $err/=$n;
  return array('a'=>$a,'b'=>$b,'err'=>$err);
 }
 public function best($pts){
  foreach(array('linear','log','exp','power') as $type){
   $fit=$this->fitPoints($pts,$type); if(!$fit)continue;
   if($fit['err']<$this->err){$this->err=$fit['err'];$this->model=$type;$this->a=$fit['a'];$this->b=$fit['b'];}
  }
  return $this->err<PHP_INT_MAX;
 }
 public function predict($minutes){$v=$this->unfy($this->a+$this->b*$this->tx($this->origin+(float)$minutes,$this->model),$this->model);return max(0,min(100,$v));}
 public function crossing($threshold,$above=false,$horizon=99,$step=2.5){
  $start=$this->predict(0); if($above?($start>=$threshold):($start<=$threshold))return 0;
  for($m=$step;$m<=$horizon;$m+=$step){$v=$this->predict($m);if($above?($v>=$threshold):($v<=$threshold))return round($m,1);} return -1;
 }
 public function info(){return array('model'=>$this->model,'error'=>round($this->err,3));}
}