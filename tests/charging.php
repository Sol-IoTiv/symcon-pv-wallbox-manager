<?php
require __DIR__.'/bootstrap.php';
require __DIR__.'/../PVWallboxManager/module.php';
class SimulatedManager extends PVWallboxManager {
    public $clock = 1000;
    public $commands = [];
    public $requests = 0;
    public $reject = null;
    public $rejectEnable = false;
    public $status;
    public $statusResponse = null;
    public $offline = false;
    public $prices = null;
    public $stopOnAmp = false;
    public $afterCommand = null;
    public $commandOffline = false;
    public function __construct() {
        parent::__construct();
        $this->status=['car'=>3,'psm'=>1,'frc'=>1,'alw'=>false,'amp'=>6,'err'=>0,'var'=>11,'ama'=>16,'nrg'=>array_fill(0,12,0)];
    }
    protected function now(): int { return $this->clock; }
    protected function simpleCurlGet($url) {
        if (strpos($url,'/api/status')!==false) {
            $this->requests++;
            return $this->statusResponse ?? ['result'=>$this->offline ? false : json_encode($this->status),'httpcode'=>$this->offline ? 503 : 200,'error'=>''];
        }
        if (strpos($url,'/api/set?')!==false) {
            parse_str(parse_url($url,PHP_URL_QUERY),$args);
            $key=key($args); $this->commands[]=[$key,(int)$args[$key]];
            if ($key==='amp' && $this->stopOnAmp) $this->attributes['ControlStopRequested']=true;
            if ($this->afterCommand !== null) ($this->afterCommand)($this, $key, (int)$args[$key]);
            if ($this->commandOffline) return ['result'=>false,'httpcode'=>0,'error'=>'Connection timed out'];
            return ['result'=>json_encode([$key=>($this->reject===$key || ($this->rejectEnable && $key==='frc' && (int)$args[$key]===2)) ? 'rejected' : true]),'httpcode'=>200,'error'=>''];
        }
        return ['result'=>json_encode($this->prices),'httpcode'=>200,'error'=>''];
    }
    public function plan($phase,$amp,$enable=true) {
        $this->clock+=2;
        return invoke($this,'controlled',function () use ($phase,$amp,$enable) {
            return invoke($this,'executeChargingPlan',$phase,$amp,$enable);
        });
    }
    public function grid($watts,$limit=2000) {
        $this->SetValue('NetzlimitAktiv',true); $this->SetValue('MaxNetzbezugWatt',$limit);
        $this->properties['NetzleistungID']=42; SetValue(42,$watts);
        $GLOBALS['metadata'][42]=['VariableType'=>2,'VariableUpdated'=>$this->clock,'VariableProfile'=>'','VariableCustomProfile'=>''];
    }
    public function updateWithGrid(int $watts, int $seconds=16): void {
        $this->clock+=$seconds;
        $this->grid($watts,10000);
        $this->UpdateStatus();
    }
}
$tests=[];
$tests['start writes current before enabling'] = function () {
    $m=new SimulatedManager(); $m->plan(1,16);
    expect($m->commands===[['amp',16],['frc',2]],'Current must precede enable');
    expect($m->requests===1,'Exactly one status request per control cycle');
};
$tests['invalid charger status logs cause and still stops then resumes'] = function () {
    $m = new SimulatedManager();
    $m->status['car'] = 4;
    $m->status['amp'] = 16;
    $missing = $m->status;
    unset($missing['err']);
    $negative = $m->status;
    $negative['nrg'][11] = -1;

    $cases = [
        [0, 28, false, 'Transportfehler'],
        [503, 0, '{private-test-value', 'Unerwarteter HTTP-Status'],
        [200, 0, '', 'Leere Statusantwort'],
        [200, 0, '{private-test-value', 'JSON=Syntax error'],
        [200, 0, 'null', 'JSON enthält keine Statusfelder'],
        [200, 0, json_encode($missing), 'Feld err fehlt'],
        [200, 0, json_encode(array_replace($m->status, ['err' => 'private-test-value'])), 'Feld err: string statt Integer'],
        [200, 0, json_encode(array_replace($m->status, ['car' => 6])), 'Feld car: unerwarteter Wert 6'],
        [200, 0, json_encode($negative), 'Feld nrg[11]: negative Wirkleistung']
    ];
    $m->properties['DebugLogging'] = false;
    foreach ($cases as [$httpCode, $errno, $body, $problem]) {
        $m->statusResponse = ['result' => $body, 'httpcode' => $httpCode, 'errno' => $errno, 'durationMs' => 125];
        $m->commands = [];
        $GLOBALS['logMessages'] = [];
        $m->UpdateStatus();
        $log = implode("\n", $GLOBALS['logMessages']);
        $detail = "Wallboxstatus ungültig | HTTP=$httpCode, cURL=$errno, Dauer=125 ms | $problem";
        expect(str_contains($log, $detail), 'Include the cause without debug logging: ' . $detail);
        expect(!str_contains($log, 'private-test-value'), 'Do not include response text');
        expect($m->commands === [['frc', 1]], 'An invalid status must still request a stop');
    }

    $m->statusResponse = null;
    $m->commands = [];
    $GLOBALS['logMessages'] = [];
    $m->UpdateStatus();
    expect($m->commands === [['frc', 2]], 'A valid status should allow charging again');
    expect(!str_contains(implode("\n", $GLOBALS['logMessages']), 'Wallboxstatus ungültig'), 'A valid status must not log an error');
};
$tests['negative grid power still limits requested load'] = function () {
    $m=new SimulatedManager(); $m->grid(-500); $m->plan(2,16);
    expect($m->commands===[['amp',10],['frc',2]],'2500 W budget should stay at 1P/10A');
};
$tests['zero grid power still limits requested load'] = function () {
    $m=new SimulatedManager(); $m->grid(0); $m->plan(2,16);
    expect($m->commands===[['amp',8],['frc',2]],'2000 W budget should stay at 1P/8A');
};
$tests['invalid meter never releases charging'] = function () {
    $m=new SimulatedManager(); $m->SetValue('NetzlimitAktiv',true); $m->SetValue('MaxNetzbezugWatt',2000); $m->plan(2,16);
    expect($m->commands===[],'Stopped wallbox must not be enabled');
};
$tests['stale meter blocks charging'] = function () {
    $m=new SimulatedManager(); $m->grid(0); $m->clock+=121; $m->plan(1,16);
    expect($m->commands===[],'Stale values cannot authorize a start');
};
$tests['inverted kW grid input'] = function () {
    $m=new SimulatedManager(); $m->grid(0.5); $m->properties['NetzleistungEinheit']='kW'; $m->properties['InvertNetzleistung']=true; $m->plan(1,16);
    expect($m->commands===[['amp',10],['frc',2]],'Inverted kW must normalize to -500 W');
};
$tests['phase change waits for stop and readback'] = function () {
    $m=new SimulatedManager(); $m->status['frc']=2; $m->status['car']=2; $m->status['alw']=true; $m->status['nrg'][11]=3000; $m->status['nrg'][4]=13;
    $m->plan(2,6); $m->plan(2,6);
    expect(!in_array(['psm',2],$m->commands,true),'No psm while current flows');
    $m->status['frc']=1; $m->status['car']=3; $m->status['alw']=false; $m->status['nrg']=array_fill(0,12,0);
    $m->plan(2,6); $m->plan(2,6);
    expect(end($m->commands)===['psm',2],'Two stopped samples precede psm');
    $m->plan(2,6);
    expect(!in_array(['frc',2],$m->commands,true),'No enable before phase readback');
    $m->status['psm']=2; $m->plan(2,6); $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='idle','Readback completes transition');
    expect(!in_array(['frc',2],$m->commands,true),'Completion does not immediately resume');
    $m->plan(2,6); expect(end($m->commands)===['frc',2],'New cycle may resume');
};
$tests['load spike during phase confirmation keeps charger stopped and recovers'] = function () {
    $m=new SimulatedManager();
    $m->properties['CarMaxPhases']=2;
    $m->status['psm']=2;
    $m->status['amp']=8;
    $m->grid(8234,10000);
    for ($i=0; $i<3; $i++) {
        $m->clock+=2;
        $m->UpdateStatus();
    }
    expect($m->commands===[['psm',1]],'Available budget authorizes a switch to one phase');
    expect($m->attributes['PhaseTransitionState']==='confirming','Wait for phase readback');

    $m->status['psm']=1;
    $m->clock+=2;
    $m->grid(8622,10000);
    $m->UpdateStatus();
    expect($m->attributes['PhaseTransitionState']==='confirming','A load spike cannot cancel phase readback');
    expect($m->attributes['PhaseTransitionSamples']===1,'A single reading cannot confirm the switch');

    $m->clock+=2;
    $m->grid(8663,10000);
    $m->UpdateStatus();
    expect($m->attributes['PhaseTransitionState']==='idle','Two stopped readings confirm the switch under low budget');
    expect($m->commands===[['psm',1]],'Confirmation cannot write current, release charging or repeat the phase command');

    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1]],'A new cycle still requires enough budget to charge');

    $m->clock+=2;
    $m->grid(8300,10000);
    $m->UpdateStatus();
    expect($m->commands===[['psm',1],['amp',7],['frc',2]],'Charging restarts within the fresh budget without a reset');
};
$tests['low budget cannot clear an unconfirmed phase command'] = function () {
    $m=new SimulatedManager();
    $m->plan(2,6); $m->plan(2,6); $m->plan(2,6);
    $m->grid(9000,10000);
    $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='confirming','Keep waiting when the phase has not changed');
    expect($m->attributes['PhaseTransitionSamples']===0,'The previous phase is not a confirmation');
    $m->clock=$m->attributes['PhaseTransitionDeadline'];
    $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Missing phase confirmation still times out');
    expect($m->commands===[['psm',2]],'No repeat or release after an unconfirmed phase command');
};
function confirmedOnePhaseAfterGridDrop(): SimulatedManager {
    $m=new SimulatedManager();
    $m->properties['ModeAfterUnplug']=2;
    $m->SetValue('ManuellPhasen',2);
    $m->status['psm']=2;
    $m->status['amp']=7;
    $m->grid(8396,10000);
    for ($i=0; $i<3; $i++) {
        $m->clock+=2;
        $m->UpdateStatus();
    }
    $m->status['psm']=1;
    $m->status['car']=4;
    for ($i=0; $i<2; $i++) {
        $m->clock+=2;
        $m->UpdateStatus();
    }
    expect($m->commands===[['psm',1]],'Confirmation cannot release charging in the same cycle');
    expect($m->attributes['PhaseTransitionState']==='idle','Two stopped readings confirm the new phase');
    return $m;
}
$tests['confirmed phase can restart while cooldown defers the return switch'] = function () {
    $m=confirmedOnePhaseAfterGridDrop();
    $m->grid(5731,10000);
    $m->clock+=16;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1],['amp',16],['frc',2]],'November 23 replay can release on the confirmed phase');
    expect($m->attributes['PhaseResumePending']===true,'An accepted command is not proof of charging');

    $m->status['frc']=2;
    $m->status['amp']=16;
    $m->clock+=16;
    $m->UpdateStatus();
    expect(count($m->commands)===3,'Do not revoke or repeat the release while the car is starting');

    $m->status['car']=2;
    $m->status['alw']=true;
    $m->status['nrg'][4]=15;
    $m->status['nrg'][11]=3450;
    $m->grid(9181,10000);
    $m->clock+=16;
    $m->UpdateStatus();
    expect($m->attributes['PhaseResumePending']===false,'Observed charging completes the restart');
    expect(count($m->commands)===3,'Keep charging on the same phase during cooldown');
};
$tests['restart on the confirmed phase always rechecks the grid budget'] = function () {
    $m=confirmedOnePhaseAfterGridDrop();
    $m->grid(5731,10000);
    $m->clock+=121;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1]],'Stale grid readings cannot authorize restart');
    $m->grid(9000,10000);
    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1]],'Insufficient grid budget cannot authorize restart');
    $m->grid(5731,10000);
    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1],['amp',16],['frc',2]],'The next valid budget allows a restart');
    $m->status['amp']=16;
    $m->status['frc']=2;
    $m->grid(9000,10000);
    $m->clock+=2;
    $m->UpdateStatus();
    expect(end($m->commands)===['frc',1],'Revoke the release immediately if budget is lost during startup');
};
$tests['unplug after phase confirmation cancels the restart and replug plans anew'] = function () {
    $m=confirmedOnePhaseAfterGridDrop();
    $m->status['car']=1;
    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->attributes['PhaseResumePending']===false,'An unplug clears the previous session even when the charger was stopped');
    expect($m->commands===[['psm',1]],'An unplug cannot release or switch phases');

    $m->status['car']=3;
    $m->grid(5731,10000);
    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1]],'A fresh connection waits for the requested phase during cooldown');

    $m->clock+=180;
    $m->grid(5731,10000);
    for ($i=0; $i<3; $i++) {
        $m->clock+=2;
        $m->UpdateStatus();
    }
    expect($m->commands===[['psm',1],['psm',2]],'A new phase command follows the newly evaluated plan');
    $m->status['psm']=2;
    for ($i=0; $i<2; $i++) {
        $m->clock+=2;
        $m->UpdateStatus();
    }
    expect(count($m->commands)===2,'Wait for readback before releasing the reconnected car');

    $m->clock+=16;
    $m->UpdateStatus();
    expect(array_slice($m->commands,-2)===[['amp',6],['frc',2]],'The reconnected car starts normally at the safe current');
    $m->status['car']=2;
    $m->status['frc']=2;
    $m->status['alw']=true;
    $m->status['amp']=6;
    $m->status['nrg'][4]=5.8;
    $m->status['nrg'][5]=5.8;
    $m->status['nrg'][11]=2600;
    $m->grid(8331,10000);
    $m->clock+=16;
    $m->UpdateStatus();
    expect((float)$m->GetValue('Leistung')===2600.0 && $m->attributes['PhaseTransitionState']==='idle','The new session reports charging without a fault');
};
$tests['replug can start immediately when its new plan fits the current phase'] = function () {
    $m=confirmedOnePhaseAfterGridDrop();
    $m->status['car']=1;
    $m->clock+=2;
    $m->UpdateStatus();
    $m->status['car']=3;
    $m->grid(8300,10000);
    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1],['frc',2]],'No switch or wait is needed for a fresh 7 A plan on the current phase');
    expect($m->attributes['PhaseResumePending']===false,'Changing plugs must not carry over the old restart');
};
$tests['PV mode can resume a confirmed phase while a return decision settles'] = function () {
    $m=confirmedOnePhaseAfterGridDrop();
    $m->SetValue('LademodusAuswahl',1);
    $m->properties['PVErzeugungID']=43;
    $m->properties['Phasen3Limit']=5;
    SetValue(43,8000.0);
    $m->attributes['LastChargingCurrent']=6;
    $m->grid(5731,10000);
    $m->clock+=16;
    $m->UpdateStatus();
    expect($m->commands===[['psm',1],['amp',8],['frc',2]],'Wait for the return decision while allowing safe charging on the confirmed phase');
};
$tests['HTTP 200 API error prevents release'] = function () {
    $m=new SimulatedManager(); $m->reject='amp'; $m->plan(1,16);
    expect($m->attributes['PhaseTransitionState']==='fault','API rejection must latch fault');
    expect(!in_array(['frc',2],$m->commands,true),'No enable after current rejection');
};
$tests['stop rejection prevents phase command'] = function () {
    $m=new SimulatedManager(); $m->status['frc']=2; $m->reject='frc'; $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Stop rejection faults');
    expect(!in_array(['psm',2],$m->commands,true),'No psm after stop rejection');
};
$tests['timeout remains latched across repeated updates'] = function () {
    $m=new SimulatedManager(); $m->status['frc']=2; $m->plan(2,6); $m->clock+=61; $m->plan(2,6); $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Timeout remains fault');
    expect(!in_array(['frc',2],$m->commands,true),'No resume after timeout');
};
$tests['cooldown does not force unsafe phase fallback'] = function () {
    $m=new SimulatedManager(); $m->status['psm']=2; $m->attributes['LetztePhasenUmschaltung']=990; $m->grid(500);
    $m->plan(2,16);
    expect($m->commands===[],'1P budget during 3P cooldown must remain stopped');
};
$tests['disabled module never enables'] = function () {
    $m=new SimulatedManager(); $m->properties['ModulAktiv']=false;
    $m->plan(2,16); $m->RequestAction('ManuellAmpere',16);
    expect(!in_array(['frc',2],$m->commands,true),'Disabled action cannot restart charging');
};
$tests['invalid charger payload never confirms standstill'] = function () {
    $m=new SimulatedManager(); unset($m->status['nrg']); $m->plan(2,16);
    expect($m->attributes['PhaseTransitionState']==='fault','Missing currents cannot mean stopped');
    expect(!in_array(['psm',2],$m->commands,true),'No phase switch on incomplete status');
};
$tests['semaphore prevents overlapping update and releases after exception'] = function () {
    $m=new SimulatedManager(); $GLOBALS['locks']['PVWM.Control.123']=true;
    $m->UpdateStatus(); expect($m->requests===0,'Busy timer performs no I/O');
    $GLOBALS['locks']['PVWM.Control.123']=false;
    try { invoke($m,'controlled',function () { throw new RuntimeException('test'); }); } catch (RuntimeException $e) {}
    expect(!$GLOBALS['locks']['PVWM.Control.123'],'finally releases semaphore');
};
$tests['manual full update routes through safe executor'] = function () {
    $m=new SimulatedManager(); $m->UpdateStatus();
    expect($m->commands===[['amp',16],['frc',2]],'Full UpdateStatus controls manual safely');
};
$tests['empty and malformed prices retain previous values'] = function () {
    $m=new SimulatedManager(); $m->properties['UseMarketPrices']=true; $m->SetValue('CurrentSpotPrice',25.0);
    foreach ([['data'=>[]],['data'=>'bad'],['data'=>[['marketprice'=>12]]]] as $payload) { $m->prices=$payload; invoke($m,'AktualisiereMarktpreise'); }
    expect($m->GetValue('CurrentSpotPrice')===25.0,'Invalid prices must not overwrite last valid price');
};
$tests['min current above hardware limit does not crash or charge'] = function () {
    $m=new SimulatedManager(); $m->properties['MinAmpere']=20; $m->plan(1,32);
    expect(!in_array(['frc',2],$m->commands,true),'Impossible minimum must stop');
};
$tests['phase rejection after a successful stop cannot resume'] = function () {
    $m=new SimulatedManager(); $m->reject='psm';
    $m->plan(2,6); $m->plan(2,6); $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Rejected psm latches a fault');
    expect(!in_array(['frc',2],$m->commands,true),'Rejected psm never releases');
};
$tests['lost connection during switching remains blocked'] = function () {
    $m=new SimulatedManager(); $m->plan(2,6); $m->offline=true; $m->plan(2,6);
    $m->offline=false; $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Recovery alone cannot release fault');
};
$tests['fault reset requires confirmed standstill'] = function () {
    $m=new SimulatedManager(); $m->attributes['PhaseTransitionState']='fault'; $m->status['frc']=2;
    expect($m->ResetPhaseFault()===false,'Cannot reset while not stopped');
    $m->status['frc']=1;
    expect($m->ResetPhaseFault()===true,'Stopped wallbox permits explicit reset');
};
$tests['stop during unconfirmed switch latches fault'] = function () {
    $m=new SimulatedManager(); $m->plan(2,6); $m->plan(2,6); $m->plan(2,6);
    $m->SetForceState(1);
    expect($m->attributes['PhaseTransitionState']==='fault','An unconfirmed switch cannot be silently discarded');
};
$tests['persisted phase transition resumes without duplicate psm'] = function () {
    $m=new SimulatedManager(); $m->plan(2,6); $m->plan(2,6); $m->plan(2,6);
    $restored=new SimulatedManager(); $restored->attributes=$m->attributes; $restored->clock=$m->clock; $restored->status['psm']=2;
    $restored->plan(2,6); $restored->plan(2,6);
    expect($restored->commands===[],'Readback after worker recreation must not repeat psm');
    expect($restored->attributes['PhaseResumePending']===true,'Resume intent persists until new plan is applied');
};
$tests['repeated same-second calls do not count as separate confirmations'] = function () {
    $m=new SimulatedManager(); $m->plan(2,6); $m->clock-=2; $m->plan(2,6); $m->clock-=2; $m->plan(2,6);
    expect(!in_array(['psm',2],$m->commands,true),'Distinct samples need time separation');
};
$tests['PV start respects configured hysteresis'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',0); $m->properties['PVErzeugungID']=43; SetValue(43,3000.0);
    $m->UpdateStatus(); $m->UpdateStatus();
    expect(!in_array(['frc',2],$m->commands,true),'No unconditional fast start');
    $m->UpdateStatus(); expect(in_array(['frc',2],$m->commands,true),'Third stable cycle starts');
};
$tests['PV demand for 3P cannot override a 1P grid budget'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',0); $m->properties['PVErzeugungID']=43; SetValue(43,9000.0); $m->grid(-500);
    for($i=0;$i<5;$i++) $m->UpdateStatus();
    expect(!in_array(['psm',2],$m->commands,true),'PV demand cannot command 3P before budget check');
    foreach($m->commands as $c) if($c[0]==='amp') expect($c[1]<=10,'Grid budget bounds current');
};
$tests['PV share mode obeys net budget'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->SetValue('PVAnteil',50); $m->properties['PVErzeugungID']=43; SetValue(43,9000.0); $m->grid(-500);
    for($i=0;$i<5;$i++) $m->UpdateStatus();
    expect(!in_array(['psm',2],$m->commands,true),'PV share mode cannot override grid budget');
};
$tests['forced Hybrid 3P end charging obeys grid budget'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',5); $m->status['frc']=2; $m->properties['HybridEndMode']=2;
    $m->attributes['HybridLowPvSince']=1; $m->grid(-500);
    $m->UpdateStatus(); expect(!in_array(['psm',2],$m->commands,true),'Forced Hybrid still honors 1P budget');
};
$tests['forced Hybrid obeys cooldown'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',5); $m->status['frc']=2; $m->properties['HybridEndMode']=2;
    $m->attributes['HybridLowPvSince']=1; $m->attributes['LetztePhasenUmschaltung']=990;
    $m->UpdateStatus(); expect(!in_array(['psm',2],$m->commands,true),'Forced Hybrid cannot bypass cooldown');
};
$tests['target SoC stops even manual requests'] = function () {
    $m=new SimulatedManager(); $m->properties['CarSOCID']=44; $m->properties['CarTargetSOCID']=45; SetValue(44,80); SetValue(45,80);
    $m->plan(1,16); expect(!in_array(['frc',2],$m->commands,true),'Target SoC has priority');
};
$tests['disconnected car cancels pending stop'] = function () {
    $m=new SimulatedManager(); $m->plan(2,6); $m->status['car']=1; $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='idle','Disconnect cancels before psm');
    expect(!in_array(['psm',2],$m->commands,true),'No psm after disconnect');
};
$tests['wallbox limits cache is bound to IP and expires'] = function () {
    $m=new SimulatedManager();
    invoke($m,'controlled',function () use($m) { expect(invoke($m,'clampAmpere',32)===16,'16A hardware limit'); expect(invoke($m,'clampAmpere',32)===16,'Cached hardware limit'); });
    expect($m->requests===1,'Clamp does not repeat HTTP');
    $m->properties['WallboxIP']='192.0.2.2'; $m->status['var']=22; $m->status['ama']=32; $m->properties['MaxAmpere']=32;
    invoke($m,'controlled',function () use($m) { expect(invoke($m,'clampAmpere',32)===32,'New IP invalidates limit cache'); });
    $m->clock+=301; $m->offline=true;
    invoke($m,'controlled',function () use($m) { expect(invoke($m,'clampAmpere',32)===0,'Expired unavailable limit cannot authorize charging'); });
};
$tests['two-phase vehicle remains distinct from configured 3P'] = function () {
    $m=new SimulatedManager(); $m->status['psm']=2; $m->status['nrg'][4]=6; $m->status['nrg'][5]=6;
    expect(invoke($m,'determinePhases',$m->status)===2,'Measured vehicle phases remain two');
    $m->plan(2,6); expect(!in_array(['psm',1],$m->commands,true),'Two used phases do not imply 1P mode');
};
$tests['public phase command cannot bypass automatic mode'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',0);
    expect($m->SetPhaseMode(2)===false,'External direct phase call cannot bypass PV mode');
    expect($m->commands===[],'No raw command');
};
$tests['current price selects matching interval including negative prices'] = function () {
    $m=new SimulatedManager(); $m->properties['UseMarketPrices']=true;
    $m->prices=['data'=>[
        ['start_timestamp'=>1100000,'end_timestamp'=>1200000,'marketprice'=>200],
        ['start_timestamp'=>900000,'end_timestamp'=>1100000,'marketprice'=>-50],
        ['start_timestamp'=>800000,'end_timestamp'=>900000,'marketprice'=>100]
    ]];
    invoke($m,'AktualisiereMarktpreise');
    expect($m->GetValue('CurrentSpotPrice')===-5.0,'Use matching interval, not first row');
    expect($m->GetValue('MarketPricesValid')===true,'Valid response is marked current');
};
$tests['deactivation arriving during current command prevents release'] = function () {
    $m=new SimulatedManager(); $m->stopOnAmp=true; $m->plan(1,16);
    expect(!in_array(['frc',2],$m->commands,true),'Pending deactivation wins before frc=2');
};
$tests['deactivation during active current change requests stop'] = function () {
    $m=new SimulatedManager(); $m->status['frc']=2; $m->stopOnAmp=true; $m->plan(1,16);
    expect(end($m->commands)===['frc',1],'Already active charging must also stop');
};
$tests['sanitized user V4 firmware 60.6 snapshot is accepted without assuming stop confirmation'] = function () {
    $m=new SimulatedManager();
    $m->status=json_decode(file_get_contents(__DIR__.'/fixtures/go-e-v4-60.6-sanitized.json'),true,512,JSON_THROW_ON_ERROR);
    expect(invoke($m,'chargerStatusProblem',$m->status)===null,'Actual field types must be accepted');
    expect(invoke($m,'getHardwareMaxAmpereFromStatus',$m->status)===16,'11 kW variant maps to 16 A');
    expect(invoke($m,'determinePhases',$m->status)===0,'No measured charging current');
    expect(!invoke($m,'chargerStopped',$m->status),'frc=0 is not an acknowledged frc=1 stop');
    $m->plan(2,16);
    expect($m->commands===[['frc',1]],'Disconnected car must not receive phase or enable commands');
};
$tests['automatic phase learning and vehicle change'] = function () {
    foreach ([1=>16,2=>13,3=>9] as $count=>$expected) {
        $m=new SimulatedManager(); $m->properties['CarMaxPhases']=1; // Legacy value must not decide.
        $m->status['psm']=2; $m->status['car']=2; $m->status['alw']=true;
        $m->status['amp']=6; $m->status['nrg'][11]=3330;
        for($i=0;$i<$count;$i++) $m->status['nrg'][4+$i]=6;
        $m->grid(3040,6000);
        $m->plan(2,16);
        expect(in_array(['amp',9],$m->commands,true),'First sample must assume 3 phases');
        $m->plan(2,16); $m->commands=[]; $m->plan(2,16);
        expect(in_array(['amp',$expected],$m->commands,true),'Stable actual phases determine budget');
        $m->status['car']=1; $m->plan(2,16);
        expect(invoke($m,'vehiclePhaseCount',3)===3,'Unplug resets learned vehicle');
        $m->status['car']=2; $m->status['nrg'][6]=6; $m->commands=[]; $m->plan(2,16);
        expect(in_array(['amp',9],$m->commands,true),'Next vehicle starts conservatively');
    }
};
$tests['phase learning discards pauses and phase increases immediately'] = function () {
    $m=new SimulatedManager();
    $s=$m->status; $s['car']=2; $s['alw']=true; $s['psm']=2; $s['nrg'][4]=6; $s['nrg'][5]=6;
    for($i=0;$i<3;$i++) { invoke($m,'observeVehiclePhases',$s,'192.168.1.2'); $m->clock+=2; }
    expect(invoke($m,'vehiclePhaseCount',3)===2,'Two phases learned');
    expect(invoke($m,'vehiclePhaseCount',1)===1,'1P mode stays single phase');
    $s['nrg'][6]=6; invoke($m,'observeVehiclePhases',$s,'192.168.1.2');
    expect(invoke($m,'vehiclePhaseCount',3)===3,'Third phase immediately restores conservative budget');
    $s['car']=3; invoke($m,'observeVehiclePhases',$s,'192.168.1.2');
    expect(invoke($m,'vehiclePhaseCount',3)===3,'Pause resets detection');
};
$tests['repeated samples and taper cannot establish fewer phases'] = function () {
    $m=new SimulatedManager(); $s=$m->status; $s['car']=2; $s['alw']=true; $s['psm']=2; $s['nrg'][4]=6;
    for($i=0;$i<4;$i++) invoke($m,'observeVehiclePhases',$s,'192.168.1.2');
    expect(invoke($m,'vehiclePhaseCount',3)===3,'Same time samples do not qualify');
    $s['amp']=16;
    for($i=0;$i<4;$i++) { $m->clock+=2; invoke($m,'observeVehiclePhases',$s,'192.168.1.2'); }
    expect(invoke($m,'vehiclePhaseCount',3)===3,'Tapering is not capability evidence');
};
$tests['PV share phase selection uses allocated power'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->SetValue('PVAnteil',25);
    $m->properties['PVErzeugungID']=43; SetValue(43,8000.0);
    $m->properties['Phasen3Limit']=1; $m->properties['StartLadeHysterese']=1;
    $m->attributes['LastChargingCurrent']=16;
    $m->UpdateStatus();
    expect($m->attributes['PhaseTransitionState']==='idle','2000 W allocation must not request 3P for 8000 W total');
};
$tests['zero PV share stops even with long hysteresis'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->SetValue('PVAnteil',0);
    $m->status['frc']=2; $m->status['car']=2; $m->status['alw']=true; $m->status['nrg'][11]=2000;
    $m->properties['StopLadeHysterese']=10; $m->attributes['LastChargingCurrent']=10;
    $m->UpdateStatus();
    expect(in_array(['frc',1],$m->commands,true),'Explicit zero share must stop immediately');
};
$tests['Hybrid preserves missing grid reason'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',5);
    $m->properties['PVErzeugungID']=43; SetValue(43,3000.0); $m->properties['StartLadeHysterese']=1;
    $m->attributes['LastChargingCurrent']=16;
    $m->SetValue('NetzlimitAktiv',true); $m->SetValue('MaxNetzbezugWatt',4000);
    $m->UpdateStatus();
    expect(strpos($m->attributes['LastNoChargeReason'],'Messvariable fehlt')!==false,'Hybrid must preserve grid failure reason');
};
$tests['mode change resets prior surplus and phase counters'] = function () {
    $m=new SimulatedManager(); $m->attributes['SmoothedSurplus']=10000;
    $m->attributes['Phasen3Zaehler']=20; $m->attributes['HybridLowPvSince']=1;
    $m->RequestAction('LademodusAuswahl',1);
    expect($m->attributes['SmoothedSurplus']==0,'Old surplus must not authorize new mode');
    expect($m->attributes['HybridLowPvSince']===0,'Old Hybrid delay must not survive mode changes');
    expect(!in_array(['psm',2],$m->commands,true),'No stale 3P request');
};
$tests['invalid configured house SoC cannot authorize PV start'] = function () {
    foreach([0,5] as $mode) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode); $m->properties['HausakkuSOCID']=999;
        $m->properties['PVErzeugungID']=43; SetValue(43,3000.0); $m->properties['StartLadeHysterese']=1;
        $m->attributes['LastChargingCurrent']=16; $m->UpdateStatus();
        expect(!in_array(['frc',2],$m->commands,true),'Missing configured house SoC must block PV/Hybrid');
    }
};
$tests['numeric string energy source is rejected before float read'] = function () {
    $m=new SimulatedManager(); $m->properties['PVErzeugungID']=43; SetValue(43,'3000');
    $GLOBALS['metadata'][43]=['VariableType'=>3,'VariableUpdated'=>1000];
    $m->UpdateStatus();
    expect(!in_array(['frc',2],$m->commands,true),'String source must not reach numeric Symcon getter');
    unset($GLOBALS['metadata'][43]);
};
foreach ([0=>'PV',1=>'PV share',2=>'manual',5=>'Hybrid'] as $mode=>$label) {
    $tests[$label.' obeys stop conditions'] = function () use ($mode) {
        foreach (['grid','quarter','soc','disabled','offline'] as $condition) {
            $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode);
            $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1380;
            $m->properties['PVErzeugungID']=43; SetValue(43,9000.0);
            if ($condition==='grid') $m->grid(9000,1000);
            if ($condition==='quarter') $m->properties['QuarterHourEnabled']=true; // Missing counter must block.
            if ($condition==='soc') { $m->properties['CarSOCID']=44; $m->properties['CarTargetSOCID']=45; SetValue(44,80); SetValue(45,80); }
            if ($condition==='disabled') $m->properties['ModulAktiv']=false;
            if ($condition==='offline') $m->offline=true;
            $m->UpdateStatus();
            expect(in_array(['frc',1],$m->commands,true),$condition.' must request stop');
            foreach($m->commands as $c) expect($c[0]==='frc' && $c[1]===1,'Stop condition must not change phase or current');
        }
    };
    $tests[$label.' uses automatically detected two phase budget'] = function () use ($mode) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode); $m->SetValue('ManuellPhasen',2);
        $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['psm']=2;
        $m->status['amp']=6; $m->status['nrg'][4]=6; $m->status['nrg'][5]=6; $m->status['nrg'][11]=2760;
        $m->properties['PVErzeugungID']=43; SetValue(43,9000.0); $m->grid(3000,5000);
        $m->attributes['LastChargingCurrent']=16;
        for($i=0;$i<5;$i++) { $m->clock+=2; $m->commands=[]; $m->UpdateStatus(); }
        expect(in_array(['amp',10],$m->commands,true),'4760 W budget supports two phases at 10 A');
        expect($m->attributes['PhaseTransitionState']==='idle','No unnecessary switching');
    };
}
$tests['PV start is blocked by low house battery but PV share ignores that gate'] = function () {
    foreach([0,1,5] as $mode) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode); $m->properties['HausakkuSOCID']=46; SetValue(46,20);
        $m->properties['PVErzeugungID']=43; SetValue(43,3000.0); $m->properties['StartLadeHysterese']=1;
        $m->attributes['LastChargingCurrent']=16; $m->UpdateStatus();
        expect(in_array(['frc',2],$m->commands,true)===($mode===1),'House SoC gate must match mode semantics');
    }
};
$tests['PV stops after configured hysteresis while Hybrid holds minimum'] = function () {
    foreach([0,5] as $mode) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode);
        $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1380;
        $m->properties['StopLadeHysterese']=1; $m->UpdateStatus();
        expect(in_array(['frc',1],$m->commands,true)===($mode===0),'PV stops, Hybrid maintains minimum');
    }
};
$tests['invalid vehicle SoC cannot crash or release charging'] = function () {
    $m=new SimulatedManager(); $m->properties['CarSOCID']=44; $m->properties['CarTargetSOCID']=45;
    SetValue(44,'offline'); SetValue(45,80); $m->UpdateStatus();
    expect(!in_array(['frc',2],$m->commands,true),'Invalid configured vehicle SoC must block');
    expect(invoke($m,'BerechneVerbleibendeLadezeit')==='n/a','Invalid SoC has no time estimate');
};
$tests['PV stop hysteresis survives zero surplus'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',0);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1380;
    $m->properties['StopLadeHysterese']=3;
    $m->UpdateStatus(); $m->UpdateStatus();
    expect(!in_array(['frc',1],$m->commands,true),'Stop hysteresis must not be bypassed by zero current calculation');
    $m->UpdateStatus(); expect(in_array(['frc',1],$m->commands,true),'Third low cycle stops');
};
$tests['Hybrid end delay uses minimum then configured current'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',5);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1380;
    $m->properties['HybridEndMode']=1; $m->properties['HybridEndAmpere']=10; $m->properties['HybridEndDelaySeconds']=60;
    $m->UpdateStatus(); expect(!in_array(['amp',10],$m->commands,true),'End current must wait');
    $m->clock+=60; $m->UpdateStatus(); expect(in_array(['amp',10],$m->commands,true),'End current starts after delay');
};
$tests['invalid infinite market values preserve prior price'] = function () {
    $m=new SimulatedManager(); $m->properties['UseMarketPrices']=true; $m->SetValue('CurrentSpotPrice',25);
    $m->prices=['data'=>[['start_timestamp'=>0,'end_timestamp'=>2000000,'marketprice'=>'1e999']]];
    invoke($m,'AktualisiereMarktpreise');
    expect($m->GetValue('MarketPricesValid')===false && $m->GetValue('CurrentSpotPrice')===25,'Infinite numeric strings are not valid prices');
};
$tests['PV share automatically increases at house battery target'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->SetValue('PVAnteil',70);
    $m->properties['HausakkuSOCID']=46; $m->properties['HausakkuSOCVollSchwelle']=93;
    $m->properties['PVErzeugungID']=43; SetValue(43,3000.0);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true;
    $m->status['amp']=6; $m->status['nrg'][11]=1380; $m->attributes['LastChargingCurrent']=16;
    foreach([92,93,100,92] as $soc) {
        SetValue(46,$soc); $m->commands=[]; $m->clock+=30; $m->UpdateStatus();
        expect(!in_array(['frc',1],$m->commands,true),'House SoC crossing must not stop PV share');
        $expected = $soc >= 93 ? 14 : 10;
        // Current increases are ramped; allow another cycle to reach the requested power.
        $m->clock+=30; $m->UpdateStatus();
        expect(in_array(['amp',$expected],$m->commands,true),'Effective share follows house SoC');
        expect($m->GetValue('PVAnteil')===70,'User share must remain stored');
        $text=invoke($m,'collectStatusData')['modusText'];
        expect((strpos($text,'wirksam 100 %')!==false)===($soc>=93),'Status must explain effective share');
    }
};
$tests['70 percent of 1500 W can stop below house target'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->SetValue('PVAnteil',70);
    $m->properties['PVErzeugungID']=43; SetValue(43,1500.0);
    $m->properties['HausakkuSOCID']=46; SetValue(46,20);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1380;
    for($i=0;$i<max(1,$m->properties['StopLadeHysterese']);$i++) { $m->clock+=30; $m->UpdateStatus(); }
    expect(in_array(['frc',1],$m->commands,true),'1050 W share is below default stop threshold');
    SetValue(46,100); $m->SetValue('LademodusAuswahl',0); $m->status['car']=3; $m->status['frc']=1; $m->status['alw']=false; $m->status['nrg'][11]=0; $m->commands=[];
    for($i=0;$i<max(3,$m->properties['StartLadeHysterese']);$i++) { $m->clock+=30; $m->UpdateStatus(); }
    expect(in_array(['frc',2],$m->commands,true),'1500 W full surplus meets default start threshold');
};
$tests['automatic PV share preserves zero and falls back on unavailable house SoC'] = function () {
    $m=new SimulatedManager(); $m->SetValue('PVAnteil',70);
    expect(invoke($m,'effectivePvShare')===70,'No assigned meter keeps requested share');
    $m->properties['HausakkuSOCID']=46;
    foreach (['offline',-1,101] as $value) {
        SetValue(46,$value); expect(invoke($m,'effectivePvShare')===70,'Invalid SoC must not authorize full share');
    }
    SetValue(46,100); $m->SetValue('PVAnteil',0);
    expect(invoke($m,'effectivePvShare')===0,'Full house battery cannot override explicit zero');
};
$tests['automatic full PV share still obeys grid limit'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->SetValue('PVAnteil',70);
    $m->properties['HausakkuSOCID']=46; SetValue(46,100);
    $m->properties['PVErzeugungID']=43; SetValue(43,9000.0); $m->grid(0,1000);
    for($i=0;$i<5;$i++) $m->UpdateStatus();
    expect(!in_array(['frc',2],$m->commands,true),'Full share must not bypass insufficient net budget');
};
$tests['PV share waiting vehicle does not fall back to manual'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->properties['ModeAfterUnplug']=2;
    $m->properties['PVErzeugungID']=43; SetValue(43,3000.0);
    $m->status['car']=4; $m->status['frc']=2; $m->status['alw']=false;
    for($i=0;$i<12;$i++) { $m->clock+=16; $m->UpdateStatus(); }
    expect($m->GetValue('LademodusAuswahl')===1,'A release without observed charging is not a charge end');
};
$tests['actual completed charging still applies configured end mode'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->properties['ModeAfterUnplug']=2;
    $m->properties['PVErzeugungID']=43; SetValue(43,3000.0);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=2000;
    $m->UpdateStatus(); $m->status['car']=4; $m->status['nrg'][11]=0;
    for($i=0;$i<7;$i++) { $m->clock+=30; $m->UpdateStatus(); }
    expect($m->GetValue('LademodusAuswahl')===2,'Confirmed charging followed by completion applies configured mode');
    expect($m->attributes['ChargeEndConfirmed']===true,'The mode change must not restart the completed session');
};
$tests['manual charge end freezes the phase and a replug starts a new session'] = function () {
    $m=new SimulatedManager();
    $m->properties['ModeAfterUnplug']=2;
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['amp']=16;
    $m->status['nrg'][4]=15; $m->status['nrg'][11]=3450;
    $m->updateWithGrid(5500);
    $m->SetValue('ManuellPhasen',2);
    $m->status['car']=4; $m->status['nrg']=array_fill(0,12,0);
    for ($i=0; $i<12; $i++) $m->updateWithGrid(800);
    expect($m->commands===[],'Do not switch phase or toggle release during the observation');
    expect($m->attributes['ChargeEndConfirmed']===false,'Allow at least three minutes to draw power again');
    $m->updateWithGrid(800);
    expect($m->commands===[['frc',1]],'After confirmation issue only a stop command');
    expect($m->attributes['ChargeEndConfirmed']===true,'Remember the charge end for this plug session');

    $m->status['frc']=1; $m->status['alw']=false;
    $m->updateWithGrid(2000);
    expect($m->commands===[['frc',1]],'Fresh budget cannot reopen a completed session');
    $m->status['car']=1;
    $m->updateWithGrid(2000);
    expect($m->attributes['ChargeEndConfirmed']===false,'Unplug clears the session result');
    $m->status['car']=3;
    $m->SetValue('ManuellPhasen',1);
    $m->updateWithGrid(800);
    expect($m->commands===[['frc',1],['frc',2]],'Replug starts normally on the available phase');
};
$tests['budget loss interrupts the charge end check and allows normal phase planning'] = function () {
    $m=new SimulatedManager();
    $m->status['psm']=2; $m->SetValue('ManuellPhasen',2);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['amp']=6;
    $m->status['nrg'][4]=6; $m->status['nrg'][5]=6; $m->status['nrg'][11]=2700;
    $m->updateWithGrid(8500);
    $m->status['car']=4; $m->status['nrg']=array_fill(0,12,0);
    $m->updateWithGrid(4000);
    expect($m->attributes['ChargeEndObservedSince']>0,'Valid release and sufficient budget start the check');
    $m->updateWithGrid(8200);
    expect(end($m->commands)===['frc',1],'Stop promptly when the current phase cannot sustain its minimum');
    expect($m->attributes['ChargeEndObservedSince']===0 && !$m->attributes['ChargeEndConfirmed'],'An own grid stop clears the check');
    $m->status['frc']=1; $m->status['alw']=false;
    $m->updateWithGrid(8200);
    $m->updateWithGrid(8200);
    expect($m->attributes['PhaseTransitionState']==='stopping','After stable low budget normal planning can switch to 1P');
};
$tests['automatic upshift waits for sustained and useful additional power'] = function () {
    $m=new SimulatedManager();
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['amp']=16;
    $m->status['nrg'][4]=15; $m->status['nrg'][11]=3450;
    $m->updateWithGrid(5500);
    $m->SetValue('ManuellPhasen',2);
    for ($i=0; $i<7; $i++) $m->updateWithGrid(9200);
    expect($m->commands===[],'A possible gain of 460 W cannot justify an upshift');
    for ($i=0; $i<5; $i++) $m->updateWithGrid(5500);
    expect($m->commands===[],'Keep charging during an insufficiently long surplus');
    $m->updateWithGrid(9200);
    for ($i=0; $i<6; $i++) $m->updateWithGrid(5500);
    expect($m->commands===[],'A drop in the gain resets the observation');
    $m->updateWithGrid(5500);
    expect($m->commands===[['frc',1]],'After 90 s of sufficient gain begin switching with a stop');
    expect($m->attributes['PhaseTransitionState']==='stopping','Stillstand must be confirmed before the phase command');
};
$tests['temporary grid drop keeps the phase and a lasting drop uses fresh samples'] = function () {
    $m=new SimulatedManager();
    $m->status['psm']=2; $m->SetValue('ManuellPhasen',2);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['amp']=6;
    $m->status['nrg'][4]=6; $m->status['nrg'][5]=6; $m->status['nrg'][11]=2700;
    $m->updateWithGrid(8500);
    $m->updateWithGrid(10900);
    expect($m->commands===[['frc',1]],'The grid safeguard takes effect on the first low budget');
    $m->clock+=2;
    $m->UpdateStatus();
    expect($m->attributes['PhaseTransitionState']==='idle','Reading the same grid sample cannot qualify a switch');
    expect(count(array_filter($m->commands, fn($command)=>$command!==['frc',1]))===0,'Only stop may be requested while waiting for fresh data');

    $m->status['car']=4; $m->status['frc']=1; $m->status['alw']=false;
    $m->status['nrg']=array_fill(0,12,0);
    $m->commands=[];
    $m->updateWithGrid(5700);
    expect($m->commands===[['frc',2]],'After a short dip restart in the original phase');
    expect($m->attributes['PhaseTransitionState']==='idle','No phase change is necessary');

    $m->updateWithGrid(8200);
    expect($m->attributes['PhaseTransitionState']==='idle','Wait for a second fresh measurement');
    $m->updateWithGrid(8200);
    expect($m->attributes['PhaseTransitionState']==='stopping','A stable drop warrants the switch');
    for ($i=0; $i<2; $i++) $m->updateWithGrid(8200,2);
    expect(end($m->commands)===['psm',1],'The actual phase command still requires two standstill readings');
    $m->status['psm']=1;
    for ($i=0; $i<2; $i++) $m->updateWithGrid(8200,2);
    expect($m->timers['PVWM_PhaseTransition']===2000,'Schedule a fresh cycle promptly after confirmation');
    $m->clock+=2;
    $m->UpdateStatus('phase');
    expect($m->timers['PVWM_PhaseTransition']===0 && end($m->commands)===['frc',2],'One fresh cycle resumes and ends the phase timer');
};
$tests['temporary low charging power is not completion'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->properties['ModeAfterUnplug']=2;
    $m->properties['PVErzeugungID']=43; SetValue(43,3000.0);
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=2000;
    $m->UpdateStatus(); $m->status['nrg'][11]=100;
    for($i=0;$i<6;$i++) { $m->clock+=30; $m->UpdateStatus(); }
    expect($m->GetValue('LademodusAuswahl')===1,'Low power with charging status must not change mode');
};
$tests['intentional stop resets completed session evidence'] = function () {
    $m=new SimulatedManager(); $m->attributes['ChargingPowerObserved']=true; $m->attributes['NoPowerCounter']=2;
    $m->plan(1,6,false);
    expect($m->attributes['ChargingPowerObserved']===false && $m->attributes['NoPowerCounter']===0,'Each restart needs fresh charging evidence');
};
$tests['PV start waits for phase decision before release'] = function () {
    foreach([0,1,5] as $mode) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode);
        $m->status['psm']=2; $m->properties['PVErzeugungID']=43; SetValue(43,2800.0);
        $m->properties['StartLadeHysterese']=1; $m->properties['Phasen1Limit']=5;
        for($i=0;$i<4;$i++) { $m->clock+=16; $m->UpdateStatus(); }
        expect(!in_array(['frc',2],$m->commands,true),'Do not briefly release in old 3P mode');
        $m->clock+=16; $m->UpdateStatus();
        expect($m->attributes['PhaseTransitionState']==='stopping','Stable 1P choice starts controlled transition');
    }
};
$tests['waiting car with prior release settles phase choice first'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1);
    $m->status['car']=4; $m->status['frc']=2; $m->status['psm']=2;
    $m->properties['PVErzeugungID']=43; SetValue(43,2800.0); $m->properties['Phasen1Limit']=5;
    $m->UpdateStatus();
    expect(in_array(['frc',1],$m->commands,true),'Waiting car must not remain released with unresolved phase choice');
};
$tests['cooldown does not start stopped car in wrong phase mode'] = function () {
    $m=new SimulatedManager(); $m->status['psm']=1; $m->attributes['LetztePhasenUmschaltung']=990;
    $m->plan(2,6);
    expect(!in_array(['frc',2],$m->commands,true),'Wait for target phase instead of starting briefly during cooldown');
};
$tests['PV startup releases only after target phase readback'] = function () {
    foreach([[2,1,2800],[1,2,9000]] as [$initial,$target,$surplus]) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->status['psm']=$initial;
        $m->properties['PVErzeugungID']=43; SetValue(43,(float)$surplus);
        $m->properties['StartLadeHysterese']=1; $m->properties['Phasen1Limit']=3; $m->properties['Phasen3Limit']=3;
        for($i=0;$i<5;$i++) { $m->clock+=2; $m->UpdateStatus(); }
        expect(in_array(['psm',$target],$m->commands,true),'Stable choice must command target phase while stopped');
        expect(!in_array(['frc',2],$m->commands,true),'No release before phase readback');
        $m->status['psm']=$target;
        for($i=0;$i<4;$i++) { $m->clock+=2; $m->UpdateStatus(); }
        expect(in_array(['frc',2],$m->commands,true),'Confirmed target allows charging');
    }
};
$tests['running PV charge keeps phase hysteresis without immediate stop'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1); $m->status['psm']=2;
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=2760;
    $m->properties['PVErzeugungID']=43; SetValue(43,2800.0); $m->properties['Phasen1Limit']=5;
    $m->UpdateStatus();
    expect(!in_array(['frc',1],$m->commands,true),'Running charge retains hysteresis while threshold settles');
};
$tests['delayed house source cannot cause PV increase or corrupt displayed net consumption'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1);
    $m->properties['PVErzeugungID']=43; SetValue(43,6000.0);
    $m->properties['HausverbrauchID']=47; SetValue(47,3430.0);
    $GLOBALS['metadata'][47]=['VariableType'=>2,'VariableUpdated'=>$m->clock];
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1000;
    $m->UpdateStatus(); $net=$m->GetValue('Hausverbrauch_abz_Wallbox'); $smooth=$m->attributes['SmoothedSurplus'];
    $m->clock+=16; $m->status['nrg'][11]=2599; $m->commands=[]; $m->UpdateStatus();
    expect($m->GetValue('Hausverbrauch_abz_Wallbox')===$net,'Last coherent display must stay intact');
    expect($m->attributes['SmoothedSurplus']===$smooth,'Delayed snapshot must not enter smoothing');
    expect($m->commands===[],'No higher current or PV phase switch on mismatched measurements');
    SetValue(47,5029.0); $m->clock+=16; $GLOBALS['metadata'][47]['VariableUpdated']=$m->clock; $m->UpdateStatus();
    expect($m->commands===[],'One fresh update is not sufficient');
    $m->clock+=16; $GLOBALS['metadata'][47]['VariableUpdated']=$m->clock; $m->UpdateStatus();
    $state=json_decode($m->attributes['EnergyMeasurementState'],true);
    expect(!isset($state['waitingSince']),'Two fresh plausible updates resume regulation');
    expect($m->GetValue('Hausverbrauch_abz_Wallbox')===2430.0,'Resumed calculation uses matching house and wallbox values');
};
$tests['house guard counts updates not polls and times out safely'] = function () {
    $m=new SimulatedManager();
    expect(invoke($m,'checkEnergyMeasurement',47,1000,2430.0,0.0),'Initial plausible snapshot');
    $m->clock=1016;
    expect(!invoke($m,'checkEnergyMeasurement',47,1000,2430.0,2599.0),'Delayed impossible net power rejected');
    $m->clock=1032;
    expect(!invoke($m,'checkEnergyMeasurement',47,1032,5029.0,2599.0),'First new update');
    for($i=0;$i<5;$i++) { $m->clock+=2; expect(!invoke($m,'checkEnergyMeasurement',47,1032,5029.0,2599.0),'Repeated polls cannot confirm freshness'); }
    $m->clock=1140; $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true;
    invoke($m,'holdForHouseMeasurement',$m->status);
    expect(in_array(['frc',1],$m->commands,true),'Unresolved mismatch stops after bounded wait');
};
$tests['house guard still enforces grid stop'] = function () {
    $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1);
    $m->properties['PVErzeugungID']=43; SetValue(43,6000.0);
    $m->properties['HausverbrauchID']=47; SetValue(47,3430.0); $GLOBALS['metadata'][47]=['VariableType'=>2,'VariableUpdated'=>1000];
    $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['nrg'][11]=1000;
    $m->UpdateStatus(); $m->clock+=16; $m->status['nrg'][11]=2599; $m->grid(9000,1000); $m->commands=[];
    $m->UpdateStatus(); expect(in_array(['frc',1],$m->commands,true),'Grid safety must not wait for house synchronization');
};
$tests['managed house events are retired without deleting unrelated events'] = function () {
    $m=new SimulatedManager(); $GLOBALS['events']=['UpdateHausverbrauchW'=>true,'UpdateHausverbrauchAbzWallbox'=>true,'CustomEvent'=>true];
    invoke($m,'UpdateHausverbrauchEvent');
    expect($GLOBALS['events']===['UpdateHausverbrauchW'=>false,'UpdateHausverbrauchAbzWallbox'=>false,'CustomEvent'=>true],'Disable exactly the managed legacy events');
};
$tests['house guard respects explicit zero share and target SoC'] = function () {
    foreach(['zero','target'] as $condition) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',1);
        $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true;
        if ($condition==='zero') $m->SetValue('PVAnteil',0);
        else { $m->properties['CarSOCID']=44; $m->properties['CarTargetSOCID']=45; SetValue(44,80); SetValue(45,80); }
        invoke($m,'holdForHouseMeasurement',$m->status);
        expect(in_array(['frc',1],$m->commands,true),'Explicit stop condition wins while waiting');
    }
};
$tests['house wait allows phase confirmation but never releases before fresh measurements'] = function () {
    $m=new SimulatedManager(); $m->plan(2,6);
    $m->attributes['EnergyMeasurementState']=json_encode(['waitingSince'=>$m->clock]);
    for($i=0;$i<2;$i++) { $m->clock+=2; invoke($m,'controlled',function()use($m){invoke($m,'holdForHouseMeasurement',$m->status);}); }
    expect(in_array(['psm',2],$m->commands,true),'Authorized transition can finish while stopped');
    $m->status['psm']=2;
    for($i=0;$i<3;$i++) { $m->clock+=2; invoke($m,'controlled',function()use($m){invoke($m,'holdForHouseMeasurement',$m->status);}); }
    expect($m->attributes['PhaseTransitionState']==='idle','Readback completes transition');
    expect(!in_array(['frc',2],$m->commands,true),'House wait still prevents resume');
};
$tests['release retry is delayed and bounded independently of phase faults'] = function () {
    $m=new SimulatedManager(); $m->rejectEnable=true; $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='idle','Release failure must not become a phase fault');
    expect($m->commands===[['frc',2],['frc',1]],'Unconfirmed release requests stop');
    $m->plan(1,6); expect(count($m->commands)===2,'No immediate retry');
    for ($i=0;$i<2;$i++) { $m->clock+=30; $m->plan(1,6); }
    expect($m->attributes['ReleaseFailures']===3,'Three attempts exhaust retry budget');
    $m->clock+=60; $m->plan(1,6);
    expect(count($m->commands)===6,'Exhausted retries cannot enable again');
    expect($m->ResetPhaseFault(),'Confirmed standstill permits reset');
    $m->rejectEnable=false; $m->plan(1,6);
    expect(end($m->commands)===['frc',2],'Reset allows a newly checked plan');
};
$tests['release retry rechecks target SOC and deactivation'] = function () {
    foreach (['soc','inactive'] as $condition) {
        $m=new SimulatedManager(); $m->rejectEnable=true; $m->plan(1,6);
        $m->rejectEnable=false; $m->clock+=30;
        if ($condition==='inactive') $m->properties['ModulAktiv']=false;
        else { $m->properties['CarSOCID']=91; $m->properties['CarTargetSOCID']=92; SetValue(91,100); SetValue(92,100); }
        $m->plan(1,6);
        expect(count(array_filter($m->commands,function($c){return $c===['frc',2];}))===1,'Changed conditions must prevent retry');
    }
};
$tests['fresh standstill confirms stop after release failure'] = function () {
    $m=new SimulatedManager(); $m->reject='frc'; $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='idle','Fresh confirmed standstill resolves missing stop acknowledgement');
    expect($m->requests===2,'Must read fresh status after both failed acknowledgements');
};
$tests['lost release and stop acknowledgements recover only after fresh standstill'] = function () {
    $m=new SimulatedManager(); $m->reject='frc'; $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='idle','Confirmed stop must not latch phase fault');
    $m->plan(1,6); expect(count($m->commands)===2,'Still respect retry delay');
    $m->reject=null; $m->clock+=30; $m->plan(1,6);
    expect(end($m->commands)===['frc',2],'Freshly checked retry can proceed without reset');
};
$tests['failed stop cannot use pre-command cached standstill'] = function () {
    $m=new SimulatedManager(); $m->reject='frc';
    $m->afterCommand=function($manager,$key,$value) {
        if ($key==='frc' && $value===2) {
            $manager->status['frc']=2; $manager->status['alw']=true;
            $manager->status['car']=2; $manager->status['nrg'][11]=3000;
        }
    };
    $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Actual running charger must remain faulted');
    expect($m->requests===2,'Cached stopped status is insufficient');
};
$tests['unavailable stop readback remains latched'] = function () {
    $m=new SimulatedManager(); $m->reject='frc';
    $m->afterCommand=function($manager,$key,$value) { if ($key==='frc' && $value===1) $manager->offline=true; };
    $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Missing fresh status cannot confirm stop');
};
$tests['transient release failure recovers without a manual reset'] = function () {
    $m=new SimulatedManager(); $m->rejectEnable=true; $m->plan(1,6);
    $m->rejectEnable=false; $m->clock+=30; $m->plan(1,6);
    expect(end($m->commands)===['frc',2],'Valid fresh plan retries release');
    expect($m->attributes['ReleaseFailures']===0,'Acknowledged release clears retry budget');
};
$tests['release retry respects a newly exhausted grid budget'] = function () {
    $m=new SimulatedManager(); $m->rejectEnable=true; $m->plan(1,6);
    $m->rejectEnable=false; $m->clock+=30; $m->grid(3000,2000); $m->plan(1,6);
    expect(count($m->commands)===2,'No further release when grid budget is exhausted');
};
function recoveryManager() {
    $m=new SimulatedManager(); $m->commandOffline=true;
    $m->afterCommand=function($manager,$key,$value) { if ($key==='frc' && $value===1) $manager->offline=true; };
    $m->plan(1,6);
    expect($m->attributes['ReleaseRecovery']!=='{}','Timeout starts persistent recovery');
    expect($m->attributes['PhaseTransitionState']==='idle','Transport loss is not yet a phase fault');
    return $m;
}
$tests['recovery suppresses release phase and current commands until two fresh stops'] = function () {
    $m=recoveryManager(); $m->afterCommand=null; $m->offline=false; $m->commandOffline=false;
    $m->commands=[];
    $m->plan(2,16); expect($m->commands===[],'No commands before recovery delay');
    foreach([1,2] as $i) {
        $m->clock+=30; $m->plan(2,16);
        expect($m->commands===array_fill(0,$i,['frc',1]),'Only stop is permitted');
    }
    expect($m->attributes['ReleaseRecovery']==='{}','Two distinct readbacks finish recovery');
    expect($m->attributes['ReleaseFailures']===1,'Do not reset the release budget');
    expect($m->attributes['PhaseTransitionState']==='idle','Never switch phases in completion cycle');
};
$tests['recovery works through full update while status is offline'] = function () {
    $m=recoveryManager(); $m->clock+=30; $m->UpdateStatus();
    expect(json_decode($m->attributes['ReleaseRecovery'],true)['attempts']===1,'Unavailable-status early return must not bypass recovery');
};
$tests['persistent outage exhausts recovery and requires reset'] = function () {
    $m=recoveryManager();
    for($i=0;$i<4;$i++) { $m->clock+=30; $m->UpdateStatus(); }
    expect($m->attributes['PhaseTransitionState']==='fault','Bounded recovery must eventually latch');
    expect(count(array_filter($m->commands,fn($c)=>$c===['frc',2]))===1,'Outage must never retry release');
};
$tests['late restart expires recovery instead of extending deadline'] = function () {
    $m=recoveryManager(); $attrs=$m->attributes;
    $n=new SimulatedManager(); $n->attributes=$attrs; $n->clock=$m->clock+121; $n->UpdateStatus();
    expect($n->attributes['PhaseTransitionState']==='fault','Persistent deadline survives recreation');
};
$tests['recovery fresh readback rejects neutral running malformed and wallbox error'] = function () {
    foreach(['neutral','running','malformed','error'] as $kind) {
        $m=recoveryManager(); $m->afterCommand=null; $m->offline=false; $m->commandOffline=false;
        if($kind==='neutral') $m->status['frc']=0;
        if($kind==='running') { $m->status['car']=2; $m->status['nrg'][11]=3000; }
        if($kind==='malformed') unset($m->status['nrg'][4]);
        if($kind==='error') $m->status['err']=9;
        $m->clock+=30; $m->plan(1,6);
        expect($m->attributes['ReleaseRecovery']!=='{}' || $m->attributes['PhaseTransitionState']==='fault','No false success: '.$kind);
        expect(count(array_filter($m->commands,fn($c)=>$c===['frc',2]))===1,'No re-enable: '.$kind);
    }
};
$tests['recovery does not erase an existing phase fault'] = function () {
    $m=recoveryManager(); $m->attributes['PhaseTransitionState']='fault'; $m->attributes['PhaseTransitionError']='Phasenbefehl abgelehnt';
    $m->offline=false; $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Existing true fault stays latched');
};
$tests['recovery respects deactivation target SOC and grid limit after completion'] = function () {
    foreach(['inactive','soc','grid'] as $kind) {
        $m=recoveryManager(); $m->afterCommand=null; $m->offline=false; $m->commandOffline=false;
        for($i=0;$i<2;$i++) { $m->clock+=30; $m->UpdateStatus(); }
        if($kind==='inactive') $m->properties['ModulAktiv']=false;
        if($kind==='soc') { $m->properties['CarSOCID']=91; $m->properties['CarTargetSOCID']=92; SetValue(91,100); SetValue(92,100); }
        if($kind==='grid') $m->grid(4000,2000);
        $m->clock+=30; $m->UpdateStatus();
        expect(count(array_filter($m->commands,fn($c)=>$c===['frc',2]))===1,'New plan obeys '.$kind);
    }
};
$tests['explicit stop rejection during recovery remains a true fault'] = function () {
    $m=recoveryManager(); $m->afterCommand=null; $m->offline=false; $m->commandOffline=false; $m->reject='frc';
    $m->clock+=30; $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='fault','API rejection cannot auto recover');
};
$tests['recovery resumes only a later revalidated plan'] = function () {
    $m=recoveryManager(); $m->afterCommand=null; $m->offline=false; $m->commandOffline=false;
    for($i=0;$i<2;$i++) { $m->clock+=30; $m->plan(1,6); }
    $m->plan(1,6);
    expect(count(array_filter($m->commands,fn($c)=>$c===['frc',2]))===1,'Completion is followed by retry delay');
    $m->clock+=30; $m->plan(1,6);
    expect(end($m->commands)===['frc',2],'Later valid plan resumes');
    expect($m->attributes['ReleaseFailures']===0,'Acknowledged new release clears failures');
};
$tests['interrupted stop samples cannot finish recovery'] = function () {
    $m=recoveryManager(); $m->afterCommand=null; $m->offline=false; $m->commandOffline=false;
    $m->clock+=30; $m->plan(1,6);
    $m->offline=true; $m->clock+=30; $m->plan(1,6);
    $m->offline=false; $m->clock+=30; $m->plan(1,6);
    expect($m->attributes['ReleaseRecovery']!=='{}','Separated single samples are insufficient');
    $m->clock+=30; $m->plan(1,6);
    expect($m->attributes['PhaseTransitionState']==='fault','No unbounded extra attempts');
};
$tests['recovery state and command gate survive recreation'] = function () {
    $m=recoveryManager(); $n=new SimulatedManager(); $n->attributes=$m->attributes; $n->clock=$m->clock+5;
    expect(!invoke($n,'sendChargerCommand','psm',2),'Persisted recovery gates direct phase writes');
    expect(!invoke($n,'sendChargerCommand','frc',2),'Persisted recovery gates direct release');
    expect($n->commands===[],'No writes after recreation before scheduled check');
    $n->clock+=30; $n->plan(1,6);
    expect(json_decode($n->attributes['ReleaseRecovery'],true)['attempts']===1,'Continue original attempt budget');
};
$tests['repeated recovery never replenishes three release attempts'] = function () {
    $m=recoveryManager();
    for($failure=1;$failure<=3;$failure++) {
        $m->afterCommand=null; $m->offline=false; $m->commandOffline=false;
        for($i=0;$i<2;$i++) { $m->clock+=30; $m->plan(1,6); }
        expect($m->attributes['ReleaseFailures']===$failure,'Recovery preserves failure count');
        if($failure<3) {
            $m->commandOffline=true;
            $m->afterCommand=function($manager,$key,$value) { if($key==='frc' && $value===1) $manager->offline=true; };
        }
        $m->clock+=30; $m->plan(1,6);
    }
    expect(count(array_filter($m->commands,fn($c)=>$c===['frc',2]))===3,'Never more than three unconfirmed releases');
};
$tests['PV ramp catches up only after two fresh house updates in all PV modes'] = function () {
    foreach ([0,1,5] as $mode) {
        $m=new SimulatedManager(); $m->SetValue('LademodusAuswahl',$mode); $m->SetValue('PVAnteil',100);
        $m->properties['RefreshInterval']=60; $m->properties['SmoothingAlpha']=1.0;
        $m->properties['PVErzeugungID']=43; SetValue(43,3500.0);
        $m->properties['HausverbrauchID']=47; SetValue(47,1800.0);
        $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; $m->status['amp']=6;
        $m->attributes['LastChargingCurrent']=6; $m->attributes['LastSentChargingCurrent']=6;
        $m->attributes['LastChargingCurrentChange']=1000;
        $m->attributes['EnergyMeasurementState']=json_encode(['source'=>47,'wallbox'=>0]);
        $m->status['nrg'][11]=1300;
        foreach ([1060,1120,1180] as $time) {
            $m->clock=$time; $GLOBALS['metadata'][47]=['VariableType'=>2,'VariableUpdated'=>$time];
            $m->commands=[]; $m->UpdateStatus();
            if ($time<1180) expect($m->commands===[],'No increase before two later house updates');
        }
        expect(in_array(['amp',12],$m->commands,true),'After 180 s allow 6 A instead of only 2 A');
        expect($m->attributes['LastChargingCurrentChange']===1180,'Actual command resets ramp time');
    }
};
$tests['elapsed ramp preserves initial step reductions and power budget'] = function () {
    $m=new SimulatedManager(); $m->properties['RefreshInterval']=60;
    $m->clock=10000; $m->attributes['LastChargingCurrentChange']=1000;
    expect(invoke($m,'currentRampAllowance')===2,'Stopped or initial start cannot accumulate ramp credit');
    $m->attributes['LastSentChargingCurrent']=6; $m->attributes['LastChargingCurrent']=6;
    $m->attributes['LastChargingCurrentChange']=9940;
    expect(invoke($m,'currentRampAllowance')===2,'Normal interval keeps configured step');
    $m->clock=10120;
    $energy=['pv'=>2000,'hausFiltered'=>500,'batt'=>0];
    $result=invoke($m,'calculateSurplus',$energy,1,false);
    expect($result['ueberschuss_a']===7,'Elapsed allowance cannot exceed calculated target');
    $m->attributes['LastChargingCurrent']=16;
    $result=invoke($m,'calculateSurplus',$energy,1,false);
    expect($result['ueberschuss_a']===7,'Reduction is immediate');
};
function phaseStopTimeoutManager($midTransition=false) {
    $m=new SimulatedManager(); $m->status['frc']=2; $m->status['alw']=true;
    if ($midTransition) {
        $m->plan(2,6); $m->commands=[];
    }
    $m->commandOffline=true; $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='stopping','Timeout keeps transition blocked without a fault');
    expect(json_decode($m->attributes['ReleaseRecovery'],true)['context']==='phase','Persistent recovery context');
    expect(!in_array(['psm',2],$m->commands,true),'No phase command after unconfirmed stop');
    return $m;
}
$tests['phase stop timeouts recover at start and during transition with two fresh stops'] = function () {
    foreach ([false,true] as $mid) {
        $m=phaseStopTimeoutManager($mid); $m->commandOffline=false;
        $m->status['frc']=1; $m->status['alw']=false; $m->commands=[];
        $m->plan(2,16); expect($m->commands===[],'No early retry');
        $m->clock+=30; $m->plan(2,16);
        expect($m->commands===[['frc',1]],'First fresh confirmation cannot switch or release');
        $m->clock+=30; $m->plan(2,16);
        expect($m->commands===[['frc',1],['frc',1]],'Completion cycle still stop-only');
        expect($m->attributes['ReleaseRecovery']==='{}','Two fresh samples finish recovery');
        expect($m->attributes['PhaseTransitionState']==='idle','Old transition and deadline discarded');
        $m->clock+=30; $m->plan(2,16);
        expect($m->attributes['PhaseTransitionState']==='stopping','Later plan starts a newly checked transition');
    }
};
$tests['phase stop outage stays bounded across recreation and normal update'] = function () {
    $m=phaseStopTimeoutManager(); $n=new SimulatedManager(); $n->attributes=$m->attributes;
    $n->clock=$m->clock; $n->offline=true; $n->commandOffline=true; $n->commands=[];
    for ($i=0;$i<3;$i++) { $n->clock+=30; $n->UpdateStatus(); }
    expect($n->commands===array_fill(0,3,['frc',1]),'Exactly three stop retries');
    $n->clock+=30; $n->UpdateStatus();
    expect($n->attributes['PhaseTransitionState']==='fault','Deadline requires explicit reset');
    expect(!in_array(['psm',2],$n->commands,true),'Never switch during outage');
};
$tests['phase stop explicit rejection remains a fault and no recovery'] = function () {
    $m=new SimulatedManager(); $m->status['frc']=2; $m->status['alw']=true; $m->reject='frc';
    $m->plan(2,6);
    expect($m->attributes['PhaseTransitionState']==='fault','Actual API rejection latches fault');
    expect($m->attributes['ReleaseRecovery']==='{}','Do not retry explicit rejection');
};
$tests['phase recovery never resumes disabled target SOC or exhausted release plans'] = function () {
    foreach (['inactive','soc','attempts','grid'] as $kind) {
        $m=phaseStopTimeoutManager(); $m->commandOffline=false; $m->status['frc']=1; $m->status['alw']=false;
        for($i=0;$i<2;$i++) { $m->clock+=30; $m->plan(2,6); }
        if($kind==='inactive') $m->properties['ModulAktiv']=false;
        if($kind==='soc') { $m->properties['CarSOCID']=91; $m->properties['CarTargetSOCID']=92; SetValue(91,100); SetValue(92,100); }
        if($kind==='attempts') $m->attributes['ReleaseFailures']=3;
        if($kind==='grid') $m->grid(9000,1000);
        $m->commands=[]; $m->clock+=30; $m->plan(2,16);
        expect(!in_array(['psm',2],$m->commands,true) && !in_array(['frc',2],$m->commands,true),'Later revalidation enforces '.$kind);
    }
};
$tests['phase reset logs request and outcome without debug logging'] = function () {
    foreach (['ok','running','offline','busy'] as $kind) {
        $m=new SimulatedManager(); $m->attributes['PhaseTransitionState']='fault'; $m->attributes['PhaseTransitionError']='test';
        $m->properties['DebugLogging']=false; $GLOBALS['logMessages']=[];
        if($kind==='running') { $m->status['car']=2; $m->status['frc']=2; $m->status['alw']=true; }
        if($kind==='offline') $m->offline=true;
        if($kind==='busy') $GLOBALS['locks']['PVWM.Control.123']=true;
        try { $result=$m->ResetPhaseFault(); }
        catch (Throwable $e) { expect($kind==='busy','Only busy may throw'); $result=false; }
        finally { $GLOBALS['locks']['PVWM.Control.123']=false; }
        $log=implode('\n',$GLOBALS['logMessages']);
        expect(strpos($log,'Phasenfehler-Reset angefordert')!==false,'Always log the click');
        $outcome=$kind==='ok' ? 'Fehlersperre zurückgesetzt' : ($kind==='busy' ? 'Fehlerreset nicht ausgeführt' : 'Fehlerreset abgelehnt');
        expect(strpos($log,$outcome)!==false,'Log explicit result: '.$kind);
        expect($result===($kind==='ok'),'Reset only when stopped and reachable');
    }
};
require __DIR__.'/quarter-hour.php';
$failures=0;
foreach ($tests as $name=>$test) {
    try { $test(); echo "PASS $name\n"; }
    catch (Throwable $e) { ++$failures; echo "FAIL $name: {$e->getMessage()} at {$e->getFile()}:{$e->getLine()}\n"; }
}
exit($failures ? 1 : 0);
