<?php
// PHP CLI only, no Symcon connection.
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/observer.php';
$check=static function($actual,$expected){
    if (is_float($expected) ? !is_numeric($actual) || abs($actual-$expected)>1e-6 : $actual!==$expected) {
        throw new RuntimeException(json_encode([$actual,$expected]));
    }
};
$check($budget(8,0,0,0,0)['leftWh'],2000.0);
$check($budget(8,1000,600,13200,7200)['allowedW'],12000.0);
$check($budget(8,1000,600,13200,7200)['evBudgetW'],6000.0);
$check($budget(8,1000,600,13200,7200)['forecastKW'],8.4);
$check($budget(8,1000,600,-500,0)['forecastKW'],4.0);
$check($budget(8,1000,600,-500,0)['evBudgetW'],12500.0);
$check($budget(8,2050,899,1000,null)['allowedW'],0.0);
$check($budget(8,2050,899,1000,null)['evBudgetW'],null);
$check($pair([['TimeStamp'=>101,'Value'=>'4900'],['TimeStamp'=>100,'Value'=>'-230']],100),[-230,0]);
$check($pair([['TimeStamp'=>103,'Value'=>5000]],100),null);
$prev=['time'=>900,'wh'=>500,'sim'=>0.0,'limit'=>8.0,'ev'=>7200];
$check($simulate($prev,909,533,7200,8),20.0);
$check($simulate($prev,909,533,0,8),33.0);
$check($simulate($prev,909,533,7200,9),null);
$check($simulate($prev,916,533,7200,8),null);
$check($simulate($prev,909,450,7200,8),null);
$check($simulate($prev,909,533,null,8),null);
for ($i=1;$i<=100;$i++) {
    $wh=500+33*$i;
    $now=900+9*$i;
    $prev['sim']=$simulate($prev,$now,$wh,7200,8);
    $prev['wh']=$wh;
    $prev['time']=$now;
}
$check($prev['sim']/250,8.0);
$check(($prev['wh']-500)/250,13.2);
$check($plausible(['Max'=>38274,'Avg'=>38512]),false);
$check($plausible(['Max'=>9,'Avg'=>3540]),true);
$check($plausible(['Avg'=>0]),false);
echo "21 checks passed\n";
