<?php
// Standalone observer for an empty, dedicated Dummy Module. No device interface.
$config = ['parent'=>0, 'archive'=>0, 'importWh'=>0, 'gridW'=>0, 'sofarKW'=>0, 'evW'=>0];

$budget = static function(float $limit, float $usedWh, int $elapsed, float $gridW, ?float $evW): array {
    $left = $limit * 250 - $usedWh;
    $seconds = 900 - $elapsed;
    $allowed = max(0, $left * 3600 / $seconds);
    return [
        'usedWh'=>$usedWh, 'leftWh'=>$left,
        'meanKW'=>$elapsed ? $usedWh * 3.6 / $elapsed : null,
        'allowedW'=>$allowed,
        'forecastKW'=>($usedWh + max(0, $gridW) * $seconds / 3600) / 250,
        // Existing EV power is already included at the point of connection.
        'evBudgetW'=>$evW === null ? null : max(0, $allowed - ($gridW - $evW))
    ];
};

// Only reduce the measured EV load. No extra charging or battery dispatch is assumed.
$simulate = static function(array $prev, int $now, int $wh, ?float $ev, float $limit) use ($budget): ?float {
    $dt = $now - $prev['time'];
    $inc = $wh - $prev['wh'];
    if ($prev['sim'] === null || $prev['ev'] === null || $ev === null ||
        $dt <= 0 || $dt > 15 || $inc < 0 || $inc > 30 * $dt || $prev['limit'] !== $limit) return null;
    $allow = $budget($limit, $prev['sim'], $prev['time'] % 900, 0, null)['allowedW'];
    $removable = min($prev['ev'], $ev) * $dt / 3600;
    $reduce = min($removable, max(0, $inc - $allow * $dt / 3600));
    return $prev['sim'] + $inc - $reduce;
};

// Match by Symcon timestamp, never by the inverter's local clock.
$pair = static function(array $rows, int $stamp): ?array {
    $best = null;
    foreach ($rows as $row) {
        $lag = $row['TimeStamp'] - $stamp;
        if (!is_numeric($row['Value']) || abs($lag) > 2 || ($best && abs($lag) >= abs($best[1]))) continue;
        $best = [(int)round($row['Value']), $lag];
    }
    return $best;
};

// Aggregation 8 can place the entire increment after a telemetry outage in one bucket.
// This is an input-quality check for a residential 1 Hz Wh source, not a power limit.
$plausible = static fn(array $row): bool => isset($row['Max']) && is_numeric($row['Max'])
    && $row['Max'] >= 0 && $row['Max'] <= 100;

if (!isset($_IPS['SELF'])) return;
$self = (int)$_IPS['SELF'];
$parent = $config['parent'];
if (min($config) <= 0 || IPS_GetParent($self) !== $parent ||
    IPS_GetInstance($parent)['ModuleInfo']['ModuleID'] !== '{485D0419-BE97-4548-AA9C-C083EB82E61E}' ||
    IPS_GetObject($parent)['ObjectIdent'] !== 'PVWMExperimental') {
    throw new RuntimeException('Eigene Testinstanz und Quellen prüfen');
}
$lock = 'PeakShadow.'.$self;
if (!IPS_SemaphoreEnter($lock, 0)) return;
try {
    $definitions = [
        'LimitKW'=>[2,'Monatsziel je Viertelstunde (kW)'],
        'Status'=>[3,'Messstatus · nur Simulation'],
        'Window'=>[3,'Laufende Viertelstunde'],
        'Used'=>[2,'Bisheriger Bezug (Wh)'],
        'Remaining'=>[2,'Verbleibendes Budget (Wh)'],
        'Mean'=>[2,'Bisheriger Mittelwert (kW)'],
        'Forecast'=>[2,'Prognose bei gleicher Leistung (kW)'],
        'Allowed'=>[1,'Restzeit · möglicher mittlerer Netzbezug (W)'],
        'EV'=>[3,'go-e · Ist und rechnerisches Budget'],
        'Peak'=>[2,'Monatsspitze im Archiv (kW)'],
        'PeakTime'=>[3,'Spitzenzeit und Archivabdeckung'],
        'Comparison'=>[3,'Monat · vergleichbare Intervalle seit Testbeginn'],
        'Last'=>[3,'Letzte Viertelstunde · Ist und Simulation'],
        'Meter'=>[1,'Smart Meter · momentan (W)'],
        'Sofar'=>[1,'SOFAR · Bezug positiv (W)'],
        'Pair'=>[3,'Zeitvergleich · Smart Meter und SOFAR'],
        'Delta'=>[3,'Differenz Smart Meter minus SOFAR'],
        'Cache'=>[3,'Interner Rechenstand']
    ];
    $setup = ($_IPS['SETUP'] ?? '') === 'init';
    $ids = [];
    foreach ($definitions as $key=>[$type,$name]) {
        $id = @IPS_GetObjectIDByIdent('Shadow'.$key, $parent);
        if (!$id && $setup) {
            $id = IPS_CreateVariable($type);
            IPS_SetParent($id, $parent);
            IPS_SetIdent($id,'Shadow'.$key);
            IPS_SetName($id,$name);
            IPS_SetPosition($id,10 + count($ids));
            if ($key==='Cache') IPS_SetHidden($id,true);
            if ($key==='LimitKW') SetValue($id,8.0);
        }
        if (!$id || IPS_GetParent($id)!==$parent || IPS_GetVariable($id)['VariableType']!==$type ||
            in_array($id,$config,true)) throw new RuntimeException('Testvariable prüfen · '.$key);
        $ids[$key]=$id;
    }
    $put=static function(string $key,$value) use ($ids){
        if (GetValue($ids[$key]) !== $value) SetValue($ids[$key],$value);
    };
    if ($setup) echo json_encode($ids);
    $limit=(float)GetValue($ids['LimitKW']);
    $now=time();
    $archive=$config['archive'];
    $read=static function(string $key,int $age) use ($config,$now){
        $id=$config[$key];
        $stamp=IPS_GetVariable($id)['VariableUpdated'];
        $v=GetValue($id);
        return [$stamp, ($stamp>$now || $now-$stamp>$age || !is_numeric($v) || !is_finite((float)$v)) ? null : (float)$v];
    };
    [$time,$wh]=$read('importWh',10);
    [$gt,$grid]=$read('gridW',10);
    [$st,$sofar]=$read('sofarKW',45);
    [$et,$ev]=$read('evW',30);
    if ($ev!==null && $ev<0) $ev=null;
    $c=json_decode(GetValue($ids['Cache']),true) ?: [];
    if ($grid!==null) $put('Meter',(int)round($grid));
    if ($sofar!==null) $put('Sofar',(int)round(-1000*$sofar));
    $aligned=null;
    if ($grid!==null && $sofar!==null) {
        $aligned=$pair(AC_GetLoggedValues($archive,$config['gridW'],$st-2,min($now,$st+2),0),$st);
        if (!$aligned && abs($gt-$st)<=2) $aligned=[(int)round($grid),$gt-$st];
    }
    if ($aligned) {
        $wr=(int)round(-1000*$sofar);
        $put('Pair',sprintf('%s · Smart Meter %d W / SOFAR %d W · Versatz %+d s',date('H:i:s',$st),$aligned[0],$wr,$aligned[1]));
        $put('Delta',sprintf('%+d W',$aligned[0]-$wr));
    } else {
        $put('Pair','Kein aktuelles Wertepaar innerhalb von 2 s · Einzelwerte ggf. letzter Stand');
        $put('Delta','–');
    }
    if ($limit<=0 || !is_finite($limit) || $wh===null || $wh<0 || $grid===null || abs($time-$gt)>4) {
        $put('Status','Pausiert · Monatsziel oder Smart Meter prüfen · letzte Werte ungültig');
        $put('EV','Keine Empfehlung');
        $put('Allowed',0);
        return;
    }
    $wh=(int)$wh;
    $q=$time-$time%900;
    $elapsed=$time-$q;
    $month=strtotime(date('Y-m-01 00:00:00',$q));
    if (($c['month']??0)!==$month) $c=['month'=>$month,'cursor'=>$month,'peak'=>0,'count'=>0,'gaps'=>0];
    if (!isset($c['suspect'])) {
        $c['cursor']=$month;
        $c['peak']=0;
        $c['gaps']=0;
        $c['suspect']=0;
        unset($c['peakAt'],$c['scanAt']);
    }
    $prev=$c['prev']??null;
    $put('Window',date('d.m. H:i',$q).'–'.date('H:i',$q+900).' · Stand '.date('H:i:s',$time));
    // Backfill at most one day per scan. Use completed quarter-hours only.
    if (($c['scanAt']??0)<=$now && $c['cursor']<$q) {
        $end=min($q,$c['cursor']+86400);
        $rows=AC_GetAggregatedValues($archive,$config['importWh'],8,$c['cursor'],$end-1,0);
        $seen=[];
        foreach ($rows as $row) {
            $ts=$row['TimeStamp'];
            if ($ts<$c['cursor'] || $ts>=$end || $ts%900 || $row['Duration']!==900 ||
                !is_numeric($row['Avg']) || $row['Avg']<0) continue;
            $seen[$ts]=true;
            $kw=$row['Avg']/250;
            if (!$plausible($row)) {
                $c['suspect']++;
                if ($kw>($c['outlier']??0)) {
                    $c['outlier']=$kw;
                    $c['outlierAt']=$ts;
                }
                continue;
            }
            if ($kw>$c['peak']) {
                $c['peak']=$kw;
                $c['peakAt']=$ts;
            }
        }
        $c['gaps']+=intdiv($end-$c['cursor'],900)-count($seen);
        $c['cursor']=$end;
        $c['scanAt']=$now+8;
    }
    $put('Peak',(float)$c['peak']);
    $put('PeakTime',(isset($c['peakAt'])?date('d.m. H:i',$c['peakAt']):'–').' · bis '.date('d.m. H:i',$c['cursor']).
        ($c['cursor']<$q?' · wird ergänzt':'').' · ohne Aggregat '.$c['gaps'].
        ($c['suspect']?' · '.$c['suspect'].' auffällige Intervalle ausgenommen · höchster Rohwert '.
            ($c['outlier']??0).' kW am '.date('d.m. H:i',$c['outlierAt']??$month).' · Monat unvollständig':''));
    if (($c['q']??null)!==$q || !isset($c['start']) || empty($c['exclusive'])) {
        $c['exclusive']=true;
        $c['q']=$q;
        $c['start']=null;
        // Deltas timestamped exactly at the boundary belong to the NEW bucket.
        $boundary=AC_GetLoggedValues($archive,$config['importWh'],$q-10,$q-1,0);
        foreach ($boundary as $row) {
            if ($row['TimeStamp']<$q && $row['TimeStamp']>=$q-10) {
                $c['start']=(int)$row['Value'];
                $c['age']=$q-1-$row['TimeStamp'];
                break;
            }
        }
        // Unchanged counters may not have a new archive entry around midnight.
        if ($c['start']===null && $prev && $prev['time']<=$q && $prev['time']>=$q-10 && $prev['wh']===$wh) {
            $c['start']=$wh;
            $c['age']=0;
        }
    }
    $ok=isset($c['start']) && $wh>=$c['start'] && (!$prev || $wh>=$prev['wh']);
    $sim=null;
    if (!$ok) {
        $put('Status','Keine verlässliche Zählerbasis · letzte Werte ungültig · auf nächste Viertelstunde warten');
        $put('Allowed',0);
        $put('EV','Keine Empfehlung');
    } else {
        $used=$wh-$c['start'];
        $b=$budget($limit,$used,$elapsed,$grid,$ev);
        $put('Used',(float)$used);
        $put('Remaining',round($b['leftWh'],1));
        $put('Mean',round($b['meanKW']??0,3));
        $put('Forecast',round($b['forecastKW'],3));
        $put('Allowed',(int)floor($b['allowedW']));
        $put('EV',$ev===null ? 'Messung veraltet · keine Empfehlung' :
            sprintf('Ist %.0f W · rechnerisch bis %d W · ohne technische Limits',$ev,floor($b['evBudgetW'])));
        $put('Status',($b['leftWh']<0?'Ziel überschritten':($b['forecastKW']>$limit?'Überschreitung prognostiziert':'Im Budget')).
            ($c['age']?' · Startwert '.($c['age']+1).' s vor Grenze':'').' · Schätzung nach Symcon-Zeit · Zählerzeit ungeprüft');
        if (!$prev || $prev['time']<$q) {
            if ($prev && $prev['time']>=$q-15) {
                $endSim=$simulate($prev,$q,$c['start'],$c['age']<=2 ? $ev : null,$limit);
                $actual=($c['start']-$prev['base'])/250;
                if ($endSim!==null && $actual>=0) {
                    $c['count']++;
                    $c['realMax']=max($c['realMax']??0,$actual);
                    $c['modelMax']=max($c['modelMax']??0,$endSim/250);
                    $put('Last',sprintf('%s · Ist %.3f kW · simuliert %.3f kW',date('H:i',$q-900),$actual,$endSim/250));
                } else $put('Last','Unvollständig oder Ziel geändert · kein Vergleich');
            }
            if ($elapsed<=10 && $ev!==null && $c['age']<=2) $sim=(float)$used;
        } elseif ($prev['time']===$time) {
            $sim=$prev['sim'];
        } else {
            $sim=$simulate($prev,$time,$wh,$ev,$limit);
        }
    }
    $put('Comparison',$c['count']?sprintf('%d Intervalle · höchste Werte %.3f kW / simuliert %.3f kW',
        $c['count'],$c['realMax'],$c['modelMax']):'Noch kein vollständiges Vergleichsintervall');
    $c['prev']=['time'=>$time,'wh'=>$wh,'ev'=>$ev,'sim'=>$sim,'limit'=>$limit,'base'=>$c['start']];
    $put('Cache',json_encode($c,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
} finally {
    IPS_SemaphoreLeave($lock);
}
