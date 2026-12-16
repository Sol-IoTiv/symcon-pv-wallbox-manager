<?php
// Included by charging.php so the same command transport and phase machine are exercised.
function IPS_GetInstanceListByModuleID($id) { return [12]; }
function AC_GetLoggingStatus($archive, $id) { return $GLOBALS['qhLogging']; }
function AC_GetAggregationType($archive, $id) { return 1; }
function AC_GetLoggedValues($archive, $id, $from, $to, $count) {
    $GLOBALS['qhReads'][] = [$archive, $id, $from, $to, $count];
    if ($GLOBALS['qhRows'] === false) throw new Exception('Archive unavailable');
    return array_slice(array_filter($GLOBALS['qhRows'], function ($r) use ($to) {
        return $r['TimeStamp'] <= $to;
    }), 0, $count);
}
function meterSample($m, $second, $used, $grid) {
    $m->clock = 9000 + $second;
    SetValue(51, 100000 + $used);
    SetValue(52, (string)$grid);
    $GLOBALS['metadata'][51] = ['VariableType'=>1, 'VariableUpdated'=>$m->clock];
    $GLOBALS['metadata'][52] = ['VariableType'=>3, 'VariableUpdated'=>$m->clock];
}
function quarterManager() {
    $m = new SimulatedManager();
    $m->properties['QuarterHourEnabled'] = true;
    $m->properties['QuarterHourImportWhID'] = 51;
    $m->properties['QuarterHourGridWID'] = 52;
    $GLOBALS['qhLogging'] = true;
    $GLOBALS['qhReads'] = [];
    $GLOBALS['qhRows'] = [['TimeStamp'=>9000,'Value'=>100001],['TimeStamp'=>8999,'Value'=>100000]];
    meterSample($m, 600, 333, 2000);
    return $m;
}
function quarterRunning($phases = 2) {
    $m = quarterManager();
    $m->SetValue('ManuellPhasen',2);
    $m->status = array_replace($m->status,['car'=>2,'alw'=>true,'frc'=>2,'amp'=>7,'psm'=>$phases]);
    $m->status['nrg'][4] = 6.5;
    $m->status['nrg'][5] = $phases === 2 ? 6.5 : 0;
    $m->status['nrg'][11] = $phases === 2 ? 2800 : 1400;
    foreach ([125,130,135] as $t) {
        meterSample($m,$t, (int)($t * 2.5), 6500 + $m->status['nrg'][11]);
        $m->UpdateStatus();
    }
    $m->commands = [];
    return $m;
}
$tests['quarter brief load step keeps two active phases at minimum using earned headroom'] = function () {
    $m = quarterRunning();
    meterSample($m,140,350,10250);
    $m->grid(10250,22000);
    $m->UpdateStatus();
    expect($m->commands === [['amp',6]],'Reduce current without stopping');
    expect(str_contains($m->GetValue('StatusInfo'),'angespartem Budget'),'Show temporary minimum');
    $m->status['amp'] = 6;
    $m->status['nrg'][11] = 2500;
    meterSample($m,145,364,9250);
    $m->grid(9250,22000);
    $m->UpdateStatus();
    expect($m->attributes['PhaseDecisionObservation']==='{}','Spike cleared');
    expect(!in_array(['frc',1],$m->commands,true),'No interruption');
};
$tests['quarter headroom never overrides instant limit, reserve, selected phase, or window end'] = function () {
    foreach (['instant','reserve','boundary','manual'] as $case) {
        $m = quarterRunning();
        meterSample($m,$case==='boundary'?890:140,$case==='boundary'?2443:($case==='reserve'?381:350),10250);
        $m->grid(10250,$case==='instant'?10000:22000);
        if ($case==='manual') $m->SetValue('ManuellPhasen',1);
        $m->UpdateStatus();
        expect($m->commands === [['frc',1]], 'No extra power on '.$case);
    }
};
$tests['quarter sustained shortage requires a minute and fresh samples before switching down'] = function () {
    $m = quarterRunning();
    for ($s=0;$s<=60;$s+=5) {
        meterSample($m,140+$s,340+(int)($s*2.85),10250);
        $m->UpdateStatus();
        if ($s<60) expect($m->attributes['PhaseTransitionState']==='idle' && !in_array(['frc',1],$m->commands,true),'Avoid premature switch');
    }
    expect($m->attributes['PhaseTransitionState']==='stopping' && end($m->commands)===['frc',1], 'Controlled stop at 60 s');
    $m = quarterRunning();
    foreach ([140,145,200,205] as $t) {
        meterSample($m,$t,340+(int)(($t-140)*2.85),10250);
        $m->UpdateStatus();
    }
    expect($m->attributes['PhaseTransitionState']==='idle','Missing observations do not count as stable');
};
$tests['quarter one phase avoids a return switch funded only by earlier pauses'] = function () {
    $m = quarterRunning(1);
    $m->status['amp']=16;
    $m->status['nrg'][4]=15;
    $m->status['nrg'][11]=3360;
    for ($s=450;$s<=690;$s+=5) {
        meterSample($m,$s,900+(int)(($s-450)*2.9),10420);
        $m->UpdateStatus();
    }
    expect($m->attributes['PhaseTransitionState']==='idle' && !in_array(['frc',1],$m->commands,true),'Keep 1P when the next window cannot support 3P');
};
$tests['quarter sustained gain permits a return after three minutes'] = function () {
    $m = quarterRunning(1);
    for ($s=140;$s<=320;$s+=5) {
        meterSample($m,$s,350+($s-140),3000);
        $m->UpdateStatus();
        if ($s<320) expect($m->attributes['PhaseTransitionState']==='idle','Observe continuous gain first');
    }
    expect($m->attributes['PhaseTransitionState']==='stopping','Return to multiple phases');
};
$tests['go-e pause codes distinguish requested and actual charging without a false charge end'] = function () {
    $m = quarterRunning(1);
    $m->status = array_replace($m->status,['car'=>4,'alw'=>false,'frc'=>2,'mcpd'=>120000,'nrg'=>array_fill(0,12,0)]);
    foreach ([24=>'Mindestladepause',22=>'simuliertes Abstecken',23=>'Phasenwechsel',29=>'Wartezeit vor Wiederverbindung'] as $code=>$reason) {
        $m->status['modelStatus']=$code;
        meterSample($m, $m->clock-9000+5,350,6900);
        $m->UpdateStatus();
        $html=$m->GetValue('StatusInfo');
        expect(str_contains($html,$reason) && str_contains($html,'Pause seit') && !str_contains($html,'Ladung beendet') && !str_contains($html,'warte auf Leistungsaufnahme'),'Reason '.$code);
        expect($code!==24 || str_contains($html,'120 s'),'Report configured duration');
        expect(!$m->attributes['ChargeEndConfirmed'] && $m->attributes['PhaseTransitionState']==='idle','No second switch during pause');
    }
    $m->status['modelStatus']=3;
    $m->status['alw']=true;
    $m->UpdateStatus();
    expect($m->attributes['GoEPauseSince']===0 && !str_contains($m->GetValue('StatusInfo'),'Pause seit'),'Clear pause when released');
};
$tests['quarter cold start assumes three phases until the vehicle has been measured'] = function () {
    $m = quarterManager();
    $m->SetValue('ManuellPhasen',2);
    $m->status = array_replace($m->status,['car'=>2,'alw'=>true,'frc'=>2,'amp'=>7,'psm'=>2]);
    $m->status['nrg'][4]=$m->status['nrg'][5]=7;
    $m->status['nrg'][11]=2870;
    meterSample($m,0,0,9220);
    $m->UpdateStatus();
    expect($m->commands===[['frc',1]],'No headroom or confirmed phase count at startup');
};
$tests['quarter full load trace absorbs a short spike without a single stop or phase command'] = function () {
    $m = quarterManager();
    $m->SetValue('ManuellPhasen',2);
    $m->status = array_replace($m->status,['car'=>2,'alw'=>true,'frc'=>2,'amp'=>7,'psm'=>2]);
    $wh = 0.0;
    $bridged = false;
    for ($s=0;$s<900;$s+=5) {
        $amp = $m->status['amp'];
        $m->status['nrg'][4] = $m->status['nrg'][5] = $amp;
        $ev = $m->status['nrg'][11] = $amp * 410;
        // Start below the conservative 3P minimum until two phases are observed.
        $house = $s < 15 ? 5200 : ($s>=140 && $s<155 ? 7450 : ($s<140 ? 6350 : 6500));
        $grid = $ev + $house;
        meterSample($m,$s,(int)floor($wh),$grid);
        $m->grid($grid,22000);
        $m->commands = [];
        $m->UpdateStatus();
        foreach ($m->commands as [$k,$v]) {
            expect($k==='amp' && $v>=6 && $v<=16,"Unexpected $k=$v at $s s");
            $m->status['amp']=$v;
        }
        if ($s===145) $bridged = $m->status['amp']===6;
        $wh += $grid/720;
    }
    expect($bridged && $wh<=2450 && $wh>2300,'Keep reserve and use the window');
};
$tests['quarter off by default leaves timer and commands alone'] = function () {
    $m = new SimulatedManager();
    expect(!$m->properties['QuarterHourEnabled'], 'Must opt in');
    invoke($m, 'SetTimerNachModusUndAuto');
    expect($m->timers['PVWM_UpdateStatus'] === 30000, 'Existing refresh time');
    $m->plan(1,16);
    expect($m->commands === [['amp',16],['frc',2]], 'No counter required');
};
$tests['quarter reconstructs first ten minutes on connection and allows full current'] = function () {
    $m = quarterManager();
    invoke($m, 'SetTimerNachModusUndAuto');
    expect($m->timers['PVWM_UpdateStatus'] === 5000, 'Fast control while connected');
    expect(invoke($m,'quarterHourBudget',0.0) === 23404.0, '2450 - 333 Wh over five minutes, less house');
    $m->grid(2000,22000);
    $m->status['psm'] = 2;
    $m->plan(2,16);
    expect($m->commands === [['amp',16],['frc',2]], 'Late start at full power');
    expect($GLOBALS['qhReads'] === [[12,51,0,8999,1]], 'One pre-boundary sample per window');
};
$tests['quarter responds to heat pump, counts EV once and resumes after load falls'] = function () {
    $m = quarterManager();
    $m->status = array_replace($m->status,['car'=>2,'alw'=>true,'frc'=>2,'amp'=>16]);
    $m->status['nrg'][11] = 3680;
    meterSample($m, 450, 1225, 11680);
    $m->plan(1,16);
    expect($m->commands === [['amp',7]], '9800 - 8000 W leaves 7 whole amps');
    $m->status['amp'] = 7;
    $m->status['nrg'][11] = 1610;
    meterSample($m, 455, 1239, 3610);
    $m->plan(1,16);
    expect(end($m->commands) === ['amp',16], 'Restore available charging power');
    meterSample($m, 460, 1253, 11000);
    $m->plan(1,16);
    expect(end($m->commands) === ['frc',1], 'Pause below minimum');
};
$tests['quarter complete two-phase session with delayed heat pump feedback'] = function () {
    $m = quarterManager();
    $m->SetValue('ManuellPhasen',2);
    $m->status = array_replace($m->status,['car'=>2,'alw'=>true,'frc'=>2,'amp'=>16,'psm'=>2]);
    $energy = 0.0;
    $amps = [];
    for ($t=0; $t<900; $t+=5) {
        $amp = $m->status['amp'];
        $m->status['nrg'][4] = $m->status['nrg'][5] = $amp;
        $m->status['nrg'][11] = $amp * 460;
        $house = 900 + ($t>=120 && $t<720 ? 6000 : 0);
        $grid = $house + $amp * 460;
        meterSample($m, $t, (int)floor($energy), $grid);
        $m->grid($grid,22000);
        $m->commands = [];
        $m->UpdateStatus();
        foreach ($m->commands as [$key,$value]) {
            expect($key === 'amp', 'Sufficient budget to stay on two phases');
            $m->status['amp'] = $value;
        }
        $amps[$t] = $m->status['amp'];
        $energy += $grid * 5 / 3600; // command takes effect on next sample
    }
    expect($amps[115] === 16 && $amps[120] < 16 && $amps[720] === 16, 'Throttle and restore on load changes');
    expect($energy <= 2500 && $energy > 2150, 'Use available budget while respecting 10 kW average');
    expect(str_contains($m->GetValue('StatusInfo'),'Wh übrig'), 'Show remaining energy');
};
$tests['quarter target and instantaneous limit are independent ceilings'] = function () {
    $m = quarterManager();
    $m->grid(2000,4000);
    $m->plan(1,16);
    expect($m->commands[0] === ['amp',8], 'Instantaneous limit wins');
    $m = quarterManager();
    $m->properties['QuarterHourTargetW'] = 8000;
    $m->properties['QuarterHourReserveW'] = 0;
    meterSample($m, 450, 1000, 6000);
    $m->grid(6000,22000);
    $m->plan(1,16);
    expect($m->commands[0] === ['amp',8], 'Quarter wins');
};
$tests['quarter rollover, export and exhausted budget'] = function () {
    $m = quarterManager();
    meterSample($m, 890, 2445, -1000);
    expect(invoke($m,'quarterHourBudget',0.0) === 2800.0, 'Only current export helps');
    meterSample($m, 895, 2450, 0);
    expect(invoke($m,'quarterHourBudget',0.0) === 0.0, 'Budget spent');
    array_unshift($GLOBALS['qhRows'], ['TimeStamp'=>9899,'Value'=>102450]);
    meterSample($m, 900, 2451, 2000);
    expect(invoke($m,'quarterHourBudget',0.0) === 7796.0, 'First Wh at boundary belongs to new interval');
    $m = quarterManager();
    meterSample($m, 896, 333, 2000);
    expect(invoke($m,'quarterHourBudget',0.0) === 7800.0, 'Anticipate next quarter');
};
$tests['quarter blocks invalid meter, time, archive, settings and counter rollback'] = function () {
    foreach (['stale','future','missing','text','counter','logging','archive','empty','reserve','reset'] as $fault) {
        $m = quarterManager();
        $m->status = array_replace($m->status,['car'=>2,'alw'=>true,'frc'=>2,'amp'=>16]);
        $m->status['nrg'][11] = 3680;
        switch ($fault) {
            case 'stale': $GLOBALS['metadata'][51]['VariableUpdated'] -= 11; break;
            case 'future': $GLOBALS['metadata'][52]['VariableUpdated'] += 30; break;
            case 'missing': $m->properties['QuarterHourImportWhID'] = 0; break;
            case 'text': SetValue(52,'offline'); break;
            case 'counter': SetValue(51,1); break;
            case 'logging': $GLOBALS['qhLogging'] = false; break;
            case 'archive': $GLOBALS['qhRows'] = false; break;
            case 'empty': $GLOBALS['qhRows'] = []; break;
            case 'reserve': $m->properties['QuarterHourReserveW'] = 10000; break;
            case 'reset':
                invoke($m,'quarterHourBudget',0.0);
                meterSample($m, 605, 300, 2000);
                expect(invoke($m,'quarterHourBudget',0.0) === null, 'Reset detected');
                meterSample($m, 610, 340, 2000);
                break;
        }
        $m->plan(1,16);
        expect($m->commands === [['frc',1]], 'Stop on ' . $fault);
        expect(str_contains($m->attributes['LastNoChargeReason'],'Viertelstunde'), 'Explain ' . $fault);
    }
};
