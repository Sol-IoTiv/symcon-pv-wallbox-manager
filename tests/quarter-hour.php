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
