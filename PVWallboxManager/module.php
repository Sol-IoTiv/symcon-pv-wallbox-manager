<?php
require_once __DIR__ . "/ChargingControl.php";
require_once __DIR__ . "/QuarterHourLimit.php";
class PVWallboxManager extends IPSModule
{
    use ChargingControl;
    use QuarterHourLimit;
    // =========================================================================
    // 1. KONSTANTEN
    // =========================================================================

    private const MODE_KEEP_CURRENT = -1;
    private const MODE_PVONLY = 0;
    private const MODE_PV2CAR = 1;
    private const MODE_MANUELL = 2;
    private const MODE_HYBRID = 5;

    private const PHASE_MODE_1P = 1;
    private const PHASE_MODE_3P = 2;

    private const NO_POWER_THRESHOLD_W = 300;
    private const CHARGE_END_MIN_SAMPLES = 3;
    private const CHARGE_END_OBSERVATION_S = 180;
    private const PHASE_UP_STABILITY_S = 90;
    private const PHASE_UP_MIN_GAIN_W = 700;
    private const STOP_SETTLE_SECONDS = 15;


    // =========================================================================
    // 2. CREATE / APPLYCHANGES / FORM
    // =========================================================================

    public function Create()
    {
        parent::Create();

        $this->RegisterCustomProfiles();
        $this->registerAttributes([
            'EnergyMeasurementState'        => '{}',
            'QuarterHourState'              => '{}',
            'VehiclePhaseObservation'       => '{}',
            'MarketPricesTimerInterval'      => 0,
            'MarketPricesActive'             => false,
            'Phasen1Zaehler'                 => 0,
            'Phasen3Zaehler'                 => 0,
            'LadeStartZaehler'               => 0,
            'LadeStopZaehler'                => 0,
            'HausverbrauchAbzWallboxBuffer'  => '[]',
            'HausverbrauchAbzWallboxLast'    => 0.0,
            'NoPowerCounter'                 => 0,
            'ChargingPowerObserved'          => false,
            'SessionPowerObserved'           => false,
            'ChargeEndObservedSince'         => 0,
            'ChargeEndObservedLast'          => 0,
            'ChargeEndConfirmed'             => false,
            'PhaseDecisionObservation'       => '{}',
            'GoEPauseSince'                  => 0,
            'LastTimerStatus'                => -1,
            'NeutralModeUntil'               => 0,
            'LetztePhasenUmschaltung'        => 0,
            'LastStatusInfoHTML'             => '',
            'LastNoChargeReason'             => '',
            'LoggedStates'                   => '{}',
            'LastChargingCurrent'            => 0,
            'LastChargingCurrentChange'      => 0,
            'LastSentChargingCurrent'        => 0,
            'SmoothedSurplus'                => 0.0,
            'LastCarConnected'               => false,
            'StartupTimestamp'               => 0,
            'HybridLowPvSince'               => 0,
            'NetzlimitInitialisiert'         => false,
            'PhaseTransitionState'          => 'idle',
            'PhaseTransitionTarget'         => 1,
            'PhaseTransitionDeadline'       => 0,
            'PhaseTransitionSamples'        => 0,
            'PhaseTransitionSampleTime'     => 0,
            'PhaseTransitionError'          => '',
            'PhaseResumePending'            => false,
            'ReleaseFailures'               => 0,
            'ReleaseRetryAfter'             => 0,
            'ReleaseRecovery'               => '{}',
            'ControlStopRequested'          => false,
            'WallboxLimits'                 => '{}',
            'HouseSpikeCount'               => 0,
        ]);

        $this->registerProperties([
            'WallboxIP'             => ['type'=>'string',  'default'=>'0.0.0.0'],
            'WallboxAPIKey'         => ['type'=>'string',  'default'=>''],
            'RefreshInterval'       => ['type'=>'integer', 'default'=>30],
            'ModulAktiv'            => ['type'=>'boolean', 'default'=>true],
            'ModeAfterUnplug'       => ['type'=>'integer', 'default'=>0],
            'DebugLogging'          => ['type'=>'boolean', 'default'=>false],
            'MinAmpere'             => ['type'=>'integer', 'default'=>6],
            'MaxAmpere'             => ['type'=>'integer', 'default'=>16],
            'Phasen1Schwelle'       => ['type'=>'integer', 'default'=>3680],
            'Phasen3Schwelle'       => ['type'=>'integer', 'default'=>4140],
            'HausakkuSOCID'         => ['type'=>'integer', 'default'=>0],
            'HausakkuSOCVollSchwelle'=>['type'=>'integer',  'default'=>95],
            'CarSOCID'              => ['type'=>'integer', 'default'=>0],
            'CarTargetSOCID'        => ['type'=>'integer', 'default'=>0],
            'CarMaxPhases'          => ['type'=>'integer', 'default'=>3],
            'CarBatteryCapacity'    => ['type'=>'float',   'default'=>0],
            'Phasen1Limit'          => ['type'=>'integer', 'default'=>3],
            'Phasen3Limit'          => ['type'=>'integer', 'default'=>3],
            'MinLadeWatt'           => ['type'=>'integer', 'default'=>1400],
            'MinStopWatt'           => ['type'=>'integer', 'default'=>1100],
            'StartLadeHysterese'    => ['type'=>'integer', 'default'=>3],
            'StopLadeHysterese'     => ['type'=>'integer', 'default'=>3],
            'InitialCheckInterval'  => ['type'=>'integer', 'default'=>10],

            'PVErzeugungID'         => ['type'=>'integer', 'default'=>0],
            'PVErzeugungEinheit'    => ['type'=>'string',  'default'=>'W'],
            'HausverbrauchID'       => ['type'=>'integer', 'default'=>0],
            'HausverbrauchEinheit'  => ['type'=>'string',  'default'=>'W'],
            'InvertHausverbrauch'   => ['type'=>'boolean', 'default'=>false],
            'BatterieladungID'      => ['type'=>'integer', 'default'=>0],
            'BatterieladungEinheit' => ['type'=>'string',  'default'=>'W'],
            'InvertBatterieladung'  => ['type'=>'boolean', 'default'=>false],

            'PhaseSwitchCooldown'    => ['type'=>'integer', 'default'=>180],
            'PhaseSwitchTimeout'     => ['type'=>'integer', 'default'=>60],
            'InvertNetzleistung'     => ['type'=>'boolean', 'default'=>false],
            'GridMeasurementMaxAge'  => ['type'=>'integer', 'default'=>120],
            'NetzleistungID'         => ['type'=>'integer', 'default'=>0],
            'NetzleistungEinheit'    => ['type'=>'string',  'default'=>'W'],
            'NetzlimitStartAktiv'    => ['type'=>'boolean', 'default'=>false],
            'MaxGridLoadWatt'        => ['type'=>'integer', 'default'=>0],
            'QuarterHourEnabled'     => ['type'=>'boolean', 'default'=>false],
            'QuarterHourTargetW'     => ['type'=>'integer', 'default'=>10000],
            'QuarterHourReserveW'    => ['type'=>'integer', 'default'=>200],
            'QuarterHourImportWhID'  => ['type'=>'integer', 'default'=>0],
            'QuarterHourGridWID'     => ['type'=>'integer', 'default'=>0],

            'UseMarketPrices'       => ['type'=>'boolean', 'default'=>false],
            'MarketPriceProvider'   => ['type'=>'string',  'default'=>'awattar_at'],
            'MarketPriceAPI'        => ['type'=>'string',  'default'=>''],
            'MarketPriceBasePrice'  => ['type'=>'float',   'default'=>0.00],
            'MarketPriceSurcharge'  => ['type'=>'float',   'default'=>0.00],
            'MarketPriceTaxRate'    => ['type'=>'float',   'default'=>0.00],
            'SmoothingAlpha'        => ['type'=>'float',   'default'=>0.5],
            'MaxRampDeltaAmp'       => ['type'=>'integer', 'default'=>2],

            'HybridEndMode'          => ['type'=>'integer', 'default'=>0],
            'HybridEndAmpere'        => ['type'=>'integer', 'default'=>6],
            'HybridEndDelaySeconds'  => ['type'=>'integer', 'default'=>600],
        ]);

        $this->RegisterVariableBoolean('ModulAktiv_Switch', '✅ Modul aktiv', '~Switch', 900);

        $this->registerVariables([
            ['integer', 'Status',                       'Status',                                   'PVWM.CarStatus',            1,  'Car'],
            ['integer', 'AccessStateV2',                'Wallbox Modus',                            'PVWM.AccessStateV2',        2,  'LockOpen'],
            ['float',   'Leistung',                     'Aktuelle Ladeleistung zum Fahrzeug (W)',   'PVWM.Watt',                 3,  'Flash'],
            ['integer', 'Ampere',                       'Max. Ladestrom (A)',                       'PVWM.Ampere',               4,  'Energy'],
            ['boolean', 'Freigabe',                     'Ladefreigabe',                             'PVWM.ALW',                  6,  'Power'],
            ['integer', 'Kabelstrom',                   'Kabeltyp (A)',                             'PVWM.AmpereCable',          7,  'Energy'],
            ['float',   'Energie',                      'Geladene Energie (Wh)',                    'PVWM.Wh',                   8,  null],
            ['integer', 'Fehlercode',                   'Fehlercode',                               'PVWM.ErrorCode',            9,  null],
            ['float',   'PV_Ueberschuss',               '☀️ PV-Überschuss (W)',                     'PVWM.Watt',                10, 'solar-panel'],
            ['integer', 'PV_Ueberschuss_A',             '⚡ PV-Überschuss (A)',                     'PVWM.Ampere',              12, 'Energy'],
            ['float',   'Hausverbrauch_W',              '🏠 Hausverbrauch (W)',                     'PVWM.Watt',                13, 'home'],
            ['float',   'Hausverbrauch_abz_Wallbox',    '🏠 Hausverbrauch abzügl. Wallbox (W)',     'PVWM.Watt',                15, 'home'],
            ['float',   'CurrentSpotPrice',             'Aktueller Börsenpreis (ct/kWh)',           'PVWM.CentPerKWh',          30, 'Euro'],
            ['boolean', 'MarketPricesValid',            'Strompreise aktuell gültig',              '~Switch',                 33, null],
            ['string',  'MarketPrices',                 'Börsenpreis-Vorschau',                     '',                         31, null],
            ['string',  'MarketPricesPreview',          '📊 Börsenpreis-Vorschau (HTML)',           '~HTMLBox',                 32, null],
            ['integer', 'TargetTime',                   'Zielzeit',                                 '~UnixTimestampTime',       20, 'clock'],
            ['integer', 'LademodusAuswahl',             '🔁 Lademodus',                             'PVWM.Lademodus',           39, 'Shuffle'],
            ['integer', 'PVAnteil',                     'PV-Anteil (%)',                            'PVWM.Percent',             43, 'Percent'],
            ['integer', 'ManuellAmpere',                '🔌 Ampere (manuell)',                      'PVWM.Ampere',              44, null],
            ['integer', 'ManuellPhasen',                '🔀 Phasen (manuell)',                      'PVWM.PSM',                 45, null],
            ['boolean', 'NetzlimitAktiv',               '🌐 Netzbegrenzung aktiv',                  '~Switch',                  46, 'Switch'],
            ['integer', 'MaxNetzbezugWatt',             '⚡ Maximale Netzbelastung',                'PVWM.GridLimitWatt',       47, 'Flash'],
            ['integer', 'PhasenmodusEinstellung',       '🟢 Wallbox Phasen (Soll)',                 'PVWM.PSM',                 50, 'Lightning'],
            ['integer', 'Phasenmodus',                  '🔵 Fahrzeug nutzt Phasen (Ist)',           'PVWM.PhasenText',          51, 'Lightning'],
            ['string',  'StatusInfo',                   'ℹ️ Status-Info',                            '~HTMLBox',                70,  null],
            ['string',  'ChargeTime',                   '⏳ Ladezeit',                              '',                         80 , null],
        ]);

        $this->EnableAction('ModulAktiv_Switch');
        $this->EnableAction('LademodusAuswahl');
        $this->EnableAction('ManuellAmpere');
        $this->EnableAction('ManuellPhasen');
        $this->EnableAction('PVAnteil');
        $this->EnableAction('NetzlimitAktiv');
        $this->EnableAction('MaxNetzbezugWatt');

        $this->RegisterTimer('PVWM_PhaseTransition', 0, 'IPS_RequestAction('.$this->InstanceID.',"UpdateStatus","phase");');
        $this->RegisterTimer('PVWM_UpdateStatus',       0, 'IPS_RequestAction('.$this->InstanceID.',"UpdateStatus","pvonly");');
        $this->RegisterTimer('PVWM_UpdateMarketPrices', 0, 'IPS_RequestAction('.$this->InstanceID.',"UpdateMarketPrices","");');
        $this->RegisterTimer('PVWM_InitialCheck',       0, 'IPS_RequestAction('.$this->InstanceID.',"UpdateStatus","pvonly");');

        $this->SetTimerNachModusUndAuto();
    }

    public function ApplyChanges()
    {
        return $this->controlled(function () { $this->applyChangesControlled(); });
    }

    private function applyChangesControlled(): void
    {
        parent::ApplyChanges();
        $this->WriteAttributeString('WallboxLimits', '{}');
        $this->WriteAttributeString('EnergyMeasurementState', '{}');
        $this->WriteAttributeString('VehiclePhaseObservation', '{}');
        if (in_array($this->phaseState(), ['stopping','confirming'], true)) $this->phaseFault('Konfiguration während Phasenwechsel geändert');
        $this->WriteAttributeFloat('SmoothedSurplus', 0.0);

        $aktiv = $this->ReadPropertyBoolean('ModulAktiv');
        $this->WriteAttributeBoolean('ControlStopRequested', !$aktiv);
        $this->SetValue('ModulAktiv_Switch', $aktiv);

        /*
        * Die Werte aus der Modulkonfiguration werden nur einmal übernommen.
        * Danach sind ausschließlich die bedienbaren Instanzvariablen maßgeblich.
        */
        if (!$this->ReadAttributeBoolean('NetzlimitInitialisiert')) {
            $startAktiv = $this->ReadPropertyBoolean('NetzlimitStartAktiv');
            $startWatt  = max(0, (int)$this->ReadPropertyInteger('MaxGridLoadWatt'));

            $this->SetValue('NetzlimitAktiv', $startAktiv);
            $this->SetValue('MaxNetzbezugWatt', $startWatt);

            $this->WriteAttributeBoolean('NetzlimitInitialisiert', true);

            $this->LogTemplate(
                'info',
                'Netzbegrenzung initialisiert',
                sprintf(
                    '%s, Grenzwert=%d W',
                    $startAktiv ? 'aktiv' : 'deaktiviert',
                    $startWatt
                )
            );
        }

        $this->SetTimerInterval('PVWM_UpdateStatus', 0);
        $this->SetTimerInterval('PVWM_UpdateMarketPrices', 0);
        $this->SetTimerInterval('PVWM_InitialCheck', 0);

        $this->SetTimerNachModusUndAuto();
        $this->SetMarketPriceTimerZurVollenStunde();
        $this->UpdateHausverbrauchEvent();
        $this->validateAmpereConfiguration();

        $this->WriteAttributeInteger('LadeStartZaehler', 0);
        $this->WriteAttributeInteger('LadeStopZaehler', 0);
        $this->WriteAttributeInteger('Phasen1Zaehler', 0);
        $this->WriteAttributeInteger('Phasen3Zaehler', 0);
        $this->WriteAttributeInteger('LastSentChargingCurrent', 0);
        $this->WriteAttributeInteger('LastChargingCurrent', 0);
        $this->WriteAttributeBoolean('LastCarConnected', false);
        $this->resetNoPowerCounter();
        $this->resetPhaseDecisionObservation();

        if ($aktiv) {
            $this->WriteAttributeInteger('StartupTimestamp', $this->now());
            $this->UpdateStatus('startup');
        } else {
            $this->stopCharging();
            $this->SetTimerInterval('PVWM_UpdateMarketPrices', 0);
            $this->SetNoChargeReason('Modul deaktiviert – Ladestop angefordert');
            $this->UpdateStatusAnzeige();
        }
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);

        $version = 'unbekannt';
        $name = 'PVWallboxManager';

        $moduleFile = __DIR__ . '/module.json';
        if (file_exists($moduleFile)) {
            $moduleJson = json_decode(file_get_contents($moduleFile), true);
            if (is_array($moduleJson)) {
                if (isset($moduleJson['version'])) {
                    $version = (string) $moduleJson['version'];
                }
                if (isset($moduleJson['name'])) {
                    $name = (string) $moduleJson['name'];
                }
            }
        }

        array_unshift($form['elements'], [
            'type'    => 'ExpansionPanel',
            'caption' => 'ℹ️ Modulinfo',
            'items'   => [
                [
                    'type'    => 'Label',
                    'caption' => $name . ' – Version ' . $version . ' · Experimental · Viertelstundenbegrenzung'
                ]
            ]
        ]);

        return json_encode($form);
    }

    // =========================================================================
    // 3. REGISTRIERUNG: PROFILES / ATTRIBUTES / PROPERTIES / VARIABLES
    // =========================================================================

    private function RegisterCustomProfiles()
    {
        $create = function($name, $type, $digits, $suffix, $icon = '', $associations = null) {
            if (!IPS_VariableProfileExists($name)) IPS_CreateVariableProfile($name, $type);
            IPS_SetVariableProfileDigits($name, $digits);
            IPS_SetVariableProfileText($name, '', $suffix);
            if (!empty($icon)) {
                IPS_SetVariableProfileIcon($name, $icon);
            }
            if (is_array($associations)) {
                foreach ($associations as $idx => $a) {
                    IPS_SetVariableProfileAssociation($name, $a[0], $a[1], $a[2] ?? '', $a[3] ?? -1);
                }
            }
        };

        $create('PVWM.CarStatus', VARIABLETYPE_INTEGER, 0,  '', 'Car', [
            [0, 'Unbekannt/Firmwarefehler',                 'Question',     0x888888],
            [1, 'Bereit, kein Fahrzeug',                    'Parking',      0xAAAAAA],
            [2, 'Fahrzeug lädt',                            'Lightning',    0x00FF00],
            [3, 'Fahrzeug verbunden / Bereit zum Laden',    'Car',          0x0088FF],
            [4, 'Ladung beendet, Fahrzeug noch verbunden',  'Check',        0xFFFF00],
            [5, 'Fehler',                                   'Alert',        0xFF0000]
        ]);

        $create('PVWM.ErrorCode', VARIABLETYPE_INTEGER, 0, '', 'Alert', [
            [0,  'Kein Fehler',                 '', 0x44FF44],
            [1,  'FI AC',                       '', 0xFFAA00],
            [2,  'FI DC',                       '', 0xFFAA00],
            [3,  'Phasenfehler',                '', 0xFF4444],
            [4,  'Überspannung',                '', 0xFF4444],
            [5,  'Überstrom',                   '', 0xFF4444],
            [6,  'Diodenfehler',                '', 0xFF4444],
            [7,  'PP ungültig',                 '', 0xFF4444],
            [8,  'GND ungültig',                '', 0xFF4444],
            [9,  'Schütz hängt',                '', 0xFF4444],
            [10, 'Schütz fehlt',                '', 0xFF4444],
            [11, 'FI unbekannt',                '', 0xFF4444],
            [12, 'Unbekannter Fehler',          '', 0xFF4444],
            [13, 'Übertemperatur',              '', 0xFF4444],
            [14, 'Keine Kommunikation',         '', 0xFF4444],
            [15, 'Verriegelung klemmt offen',   '', 0xFF4444],
            [16, 'Verriegelung klemmt verriegelt', '', 0xFF4444],
            [20, 'Reserviert 20',               '', 0xAAAAAA],
            [21, 'Reserviert 21',               '', 0xAAAAAA],
            [22, 'Reserviert 22',               '', 0xAAAAAA],
            [23, 'Reserviert 23',               '', 0xAAAAAA],
            [24, 'Reserviert 24',               '', 0xAAAAAA]
        ]);

        $create('PVWM.AccessStateV2', VARIABLETYPE_INTEGER, 0, '', 'Lock', [
            [0, 'Neutral (Wallbox entscheidet)', 'LockOpen',    0xAAAAAA],
            [1, 'Nicht Laden (gesperrt)',        'Lock',        0xFF4444],
            [2, 'Laden (erzwungen)',             'Power',       0x44FF44]
        ]);

        $create('PVWM.PSM', VARIABLETYPE_INTEGER, 0, '', 'Lightning', [
//            [0, 'Auto',     'Gears', 0xAAAAAA],
            [1, '1-phasig', 'Plug', 0x00ADEF],
            [2, '3-phasig', 'Plug', 0xFF9900]
        ]);

        $create('PVWM.Lademodus', VARIABLETYPE_INTEGER, 0, '', 'Shuffle', [
            [0, 'Nur PV',       'SolarPanel',   0x44AA44],
            [1, 'PV-Anteil',    'Sun',          0xFFCC00],
            [2, 'Manuell',      'Power',        0xFF8800],
            [5, 'Hybrid-Laden', 'Plug',         0x33B5E5]
        ]);

        $create('PVWM.PhasenText', VARIABLETYPE_INTEGER, 0, '', 'Lightning', [
            [0, 'Keine Ladung', '', 0xAAAAAA],
            [1, '1-phasig',     '', 0x2186eb],
            [2, '2-phasig',     '', 0x2186eb],
            [3, '3-phasig',     '', 0x2186eb]
        ]);

        $create('PVWM.ALW', VARIABLETYPE_BOOLEAN, 0, '', 'Power', [
            [false, 'Nicht freigegeben', 'Close', 0xFF4444],
            [true,  'Laden freigegeben', 'Power', 0x44FF44]
        ]);

        $create('PVWM.AmpereCable', VARIABLETYPE_INTEGER, 0, ' A', 'Energy');
        
        $create('PVWM.Ampere', VARIABLETYPE_INTEGER, 0, ' A', 'Energy');
        IPS_SetVariableProfileValues('PVWM.Ampere', 6, 32, 1);

        $create('PVWM.Percent', VARIABLETYPE_INTEGER, 0, ' %', 'Percent');
        IPS_SetVariableProfileValues('PVWM.Percent', 0, 100, 1);

        $create('PVWM.GridLimitWatt', VARIABLETYPE_INTEGER, 0, ' W', 'Flash');
        IPS_SetVariableProfileValues('PVWM.GridLimitWatt', 0, 22000, 100);

        $create('PVWM.Watt', VARIABLETYPE_FLOAT, 0, ' W', 'Flash');
        $create('PVWM.W',    VARIABLETYPE_FLOAT, 0, ' W', 'Flash');

        $create('PVWM.CentPerKWh',  VARIABLETYPE_FLOAT,   3, ' ct/kWh', 'Euro');
        $create('PVWM.Wh',          VARIABLETYPE_FLOAT,   0, ' Wh',     'Lightning');

    }

    private function GetProfileText($ident)
    {
        $vid = @$this->GetIDForIdent($ident);
        if (!$vid) return '';
        $val = GetValue($vid);
        $v = IPS_GetVariable($vid);
        $profile = $v['VariableCustomProfile'] ?: $v['VariableProfile'];
        if (!$profile || !IPS_VariableProfileExists($profile)) return (string)$val;

        $assos = IPS_GetVariableProfile($profile)['Associations'];
        foreach ($assos as $a) {
            if ($a['Value'] == $val) return $a['Name'];
        }
        return (string)$val;
    }

    private function registerAttributes(array $list): void
    {
        foreach ($list as $ident => $default) {
            switch (gettype($default)) {
                case 'boolean': $this->RegisterAttributeBoolean($ident, $default); break;
                case 'integer': $this->RegisterAttributeInteger($ident, $default); break;
                case 'double':  $this->RegisterAttributeFloat($ident,   $default); break;
                case 'string':  $this->RegisterAttributeString($ident,  $default); break;
            }
        }
    }

    private function registerProperties(array $list): void
    {
        foreach ($list as $ident => $cfg) {
            switch ($cfg['type']) {
                case 'string':  $this->RegisterPropertyString($ident, $cfg['default']); break;
                case 'integer': $this->RegisterPropertyInteger($ident, $cfg['default']); break;
                case 'boolean': $this->RegisterPropertyBoolean($ident, $cfg['default']); break;
                case 'float':   $this->RegisterPropertyFloat($ident,   $cfg['default']); break;
            }
        }
    }

    private function registerVariables(array $list): void
    {
        foreach ($list as $cfg) {
            list($type, $ident, $name, $profile, $position, $icon) = $cfg + [null,null,null,null,null,null];
            switch ($type) {
                case 'integer': $this->RegisterVariableInteger($ident, $name, $profile, $position); break;
                case 'float':   $this->RegisterVariableFloat($ident,   $name, $profile, $position); break;
                case 'boolean': $this->RegisterVariableBoolean($ident, $name, $profile, $position); break;
                case 'string':  $this->RegisterVariableString($ident,  $name, $profile, $position); break;
            }
            if (!empty($icon)) {
                IPS_SetIcon($this->GetIDForIdent($ident), $icon);
            }
        }
    }

    // =========================================================================
    // 4. REQUESTACTION / UI-EINGABEN / BEDIENLOGIK
    // =========================================================================

    public function RequestAction($Ident, $Value)
    {
        // IPS_ApplyChanges may enter the module in another execution context.
        if ($Ident === 'ModulAktiv_Switch') {
            $this->handleModulAktivSwitch((bool)$Value);
            return;
        }
        if ($Ident === 'UpdateStatus') { $this->UpdateStatus((string)$Value); return; }
        return $this->controlled(function () use ($Ident, $Value) {
            $this->requestActionControlled($Ident, $Value);
        });
    }

    private function requestActionControlled($Ident, $Value)
    {
        switch ($Ident) {
            case 'ResetPhaseFault':
                $this->ResetPhaseFault();
                return;
            case 'ModulAktiv_Switch':
                $this->handleModulAktivSwitch((bool) $Value);
                return;

            case 'UpdateStatus':
                $this->UpdateStatus((string) $Value);
                return;

            case 'UpdateMarketPrices':
                $this->AktualisiereMarktpreise();
                $this->SetTimerInterval('PVWM_UpdateMarketPrices', 3600000);
                return;

            case 'LademodusAuswahl':
                $this->handleLademodusAuswahl((int) $Value);
                return;

            case 'PVAnteil':
                $this->handlePVAnteilChange((int) $Value);
                return;

            case 'ManuellAmpere':
                $this->handleManuellAmpereChange((int) $Value);
                return;

            case 'ManuellPhasen':
                $this->handleManuellPhasenChange((int) $Value);
                return;

            case 'NetzlimitAktiv':
                $this->handleNetzlimitAktivChange((bool) $Value);
                return;

            case 'MaxNetzbezugWatt':
                $this->handleMaxNetzbezugChange((int) $Value);
                return;

            default:
                throw new Exception("Invalid Ident: $Ident");
        }
    }

    private function handleModulAktivSwitch(bool $active): void
    {
        // Publish deactivation before waiting for an in-flight control cycle.
        if (!$active) $this->WriteAttributeBoolean('ControlStopRequested', true);
        IPS_SetProperty($this->InstanceID, 'ModulAktiv', $active);
        IPS_ApplyChanges($this->InstanceID);
    }

    private function handleLademodusAuswahl(int $mode): void
    {
        if (!in_array($mode, [self::MODE_PVONLY, self::MODE_PV2CAR, self::MODE_MANUELL, self::MODE_HYBRID], true)) {
            throw new Exception("Ungültiger Wert für LademodusAuswahl: $mode");
        }

        $this->applyChargingMode($this->mapSelectionToMode($mode));
    }

    private function handlePVAnteilChange(int $value): void
    {
        $value = max(0, min(100, $value));
        $this->SetValue('PVAnteil', $value);
        $this->LogTemplate('info', "PV-Anteil geändert", "{$value}%");

        if ($this->getCurrentModeKey() === 'pv2car') {
            $this->UpdateStatus('pv2car');
        }
    }

    private function handleManuellAmpereChange(int $amp): void
    {
        $amp = max(
            $this->ReadPropertyInteger('MinAmpere'),
            min($this->ReadPropertyInteger('MaxAmpere'), $amp)
        );

        $this->SetValue('ManuellAmpere', $amp);

        if ($this->getCurrentModeKey() === 'manuell') {
            $this->UpdateStatus('manuell');
        }
    }

    private function handleManuellPhasenChange(int $phases): void
    {
        $phases = ($phases == 2) ? 2 : 1;
        $this->SetValue('ManuellPhasen', $phases);

        if ($this->getCurrentModeKey() === 'manuell') {
            $this->UpdateStatus('manuell');
        }
    }

    private function handleNetzlimitAktivChange(bool $active): void
    {
        $this->SetValueAndLogChange(
            'NetzlimitAktiv',
            $active,
            'Netzbegrenzung'
        );

        if ($active && (int)$this->GetValue('MaxNetzbezugWatt') <= 0) {
            $this->LogTemplate(
                'warn',
                'Netzbegrenzung ohne Grenzwert',
                'Maximale Netzbelastung ist 0 W – Begrenzung bleibt technisch deaktiviert'
            );
        }

        if ($this->ReadPropertyBoolean('ModulAktiv')) {
            $this->UpdateStatus('netzlimit');
        }
    }

    private function handleMaxNetzbezugChange(int $watt): void
    {
        $watt = max(0, min(50000, $watt));

        $this->SetValueAndLogChange(
            'MaxNetzbezugWatt',
            $watt,
            'Maximale Netzbelastung',
            'W'
        );

        if ($this->GetValue('NetzlimitAktiv') && $watt <= 0) {
            $this->LogTemplate(
                'warn',
                'Netzbegrenzung ohne Grenzwert',
                '0 W bedeutet: Begrenzung technisch deaktiviert'
            );
        }

        if (
            $this->ReadPropertyBoolean('ModulAktiv') &&
            $this->GetValue('NetzlimitAktiv')
        ) {
            $this->UpdateStatus('netzlimit');
        }
    }

    private function applyChargingMode(string $mode): void
    {
        $allowedModes = ['pvonly', 'pv2car', 'manuell', 'hybrid'];
        if (!in_array($mode, $allowedModes, true)) {
            throw new Exception("Ungültiger Modus: $mode");
        }

        $oldMode      = $this->getCurrentModeKey();
        $oldSelection = $this->getCurrentModeSelection();
        $newSelection = $this->mapModeToSelection($mode);

        $this->resetConfirmedChargeEnd();
        if ($oldSelection === $newSelection) {
            $this->SetTimerNachModusUndAuto();
            $this->UpdateStatus($mode);
            return;
        }

        $this->stopCharging();
        $this->SetValue('LademodusAuswahl', $newSelection);
        $this->resetModeControlHistory();

        switch ($mode) {
            case 'pvonly':
                $this->LogTemplate('info', 'Lademodus geändert', 'Nur PV');
                break;
            case 'pv2car':
                $this->LogTemplate('info', 'Lademodus geändert', 'PV-Anteil');
                break;
            case 'manuell':
                $this->LogTemplate('info', 'Lademodus geändert', 'Manuell');
                break;
            case 'hybrid':
                $this->LogTemplate('info', 'Lademodus geändert', 'Hybrid-Laden');
                break;
        }

        if ($mode === 'pvonly') {
            $this->resetToPvOnlyBaseState($oldMode === 'manuell');
        }

        $this->SetTimerNachModusUndAuto();
        $this->UpdateStatus($mode);
    }

    private function resetModeControlHistory(): void
    {
        foreach (['LadeStartZaehler','LadeStopZaehler','Phasen1Zaehler','Phasen3Zaehler','HybridLowPvSince','NoPowerCounter','LastChargingCurrent'] as $name) {
            $this->WriteAttributeInteger($name, 0);
        }
        $this->WriteAttributeFloat('SmoothedSurplus', 0.0);
    }

    private function resetToPvOnlyBaseState(bool $fromManual = false): void
    {
        $this->WriteAttributeInteger('LadeStartZaehler', 0);
        $this->WriteAttributeInteger('LadeStopZaehler', 0);
        $this->WriteAttributeInteger('Phasen1Zaehler', 0);
        $this->WriteAttributeInteger('Phasen3Zaehler', 0);
        $this->SetValue('PV_Ueberschuss_A', 0);
    }

    public function UpdateStatus(string $triggerMode = '')
    {
        return $this->controlled(function () use ($triggerMode) {
            $this->updateStatusControlled($triggerMode);
        }, false);
    }

    private function updateStatusControlled(string $triggerMode): void
    {
        if ($triggerMode === 'phase' && $this->phaseState() === 'idle') {
            $this->SetTimerInterval('PVWM_PhaseTransition', 0);
        }
        // Recovery runs before mode selection and unavailable-status early returns.
        if ($this->recoverReleaseStop()) {
            $this->UpdateStatusAnzeige();
            return;
        }
        if (!$this->ReadPropertyBoolean('ModulAktiv') || $this->ReadAttributeBoolean('ControlStopRequested')) {
            $this->stopCharging();
            $this->SetTimerNachModusUndAuto();
            $this->SetNoChargeReason('Modul deaktiviert – Ladestop angefordert');
            $this->UpdateStatusAnzeige();
            return;
        }
        $activeMode = $this->getCurrentModeKey();
        $this->LogTemplate('debug', 'UpdateStatus', "Modus={$activeMode}, Zeit=" . date('H:i:s'));

        if ($this->handleNeutralMode()) {
            return;
        }

        $this->handleInitialCheck();

        $data = $this->getStatusFromCharger();
        if ($data === false) {
            $this->handleChargerUnavailable();
            return;
        }

        $phasen = $this->determinePhases($data);
        $this->desiredPhaseMode = $data['psm'] === 2 ? 2 : 1;
        $this->observeGoEPause($data);
        $vars = $this->extractChargerVariables($data);
        $this->syncChargerVariables($vars, $phasen);
        if ($data['car'] === 1) {
            $this->resetConfirmedChargeEnd();
            $this->WriteAttributeBoolean('SessionPowerObserved', false);
            $this->resetPhaseDecisionObservation();
            if ($this->phaseState() === 'stopping') {
                $this->clearTransition();
            } else {
                $this->WriteAttributeBoolean('PhaseResumePending', false);
            }
        }
        if ($data['car'] === 1 || $data['frc'] !== 2) {
            $this->WriteAttributeBoolean('ChargingPowerObserved', false);
        } elseif ($data['car'] === 2 && $data['alw'] && $data['nrg'][11] >= self::NO_POWER_THRESHOLD_W) {
            $this->WriteAttributeBoolean('ChargingPowerObserved', true);
            $this->WriteAttributeBoolean('SessionPowerObserved', true);
        }
        if (!$this->isChargeEndCandidate($data)) $this->resetNoPowerCounter();
        $this->LogTemplate('debug', 'Laderegelung Rückmeldung', sprintf(
            'car=%d, frc=%d, alw=%s, psm=%d, amp=%d A, Leistung=%.0f W, Ströme=%.2f/%.2f/%.2f A',
            $data['car'], $data['frc'], $data['alw'] ? 'true' : 'false', $data['psm'], $data['amp'],
            $data['nrg'][11], $data['nrg'][4], $data['nrg'][5], $data['nrg'][6]));
        try {
            $energyRaw = $this->gatherEnergyData();
        } catch (RuntimeException $e) {
            $this->SetNoChargeReason($e->getMessage());
            $this->stopCharging();
            $this->UpdateStatusAnzeige();
            return;
        }

        if ($triggerMode === 'startup') {
            $startupTs = $this->ReadAttributeInteger('StartupTimestamp');

            if ($startupTs > 0 && ($this->now() - $startupTs) < 5) {

                if ($energyRaw['pv'] === 0 || $energyRaw['haus'] === 0) {
                    $this->LogTemplate(
                        'debug',
                        'Startup-Run übersprungen',
                        'Energiewerte noch nicht valide'
                    );

                    $this->SetTimerNachModusUndAuto();
                    return;
                }
            }
        }

        $this->updateHousePower($energyRaw);

        if (!$this->isCarConnected($data) && $energyRaw['coherent']) {
            $this->updateSurplusDisplayWithoutCar($energyRaw);
        }

        if ($this->PruefeLadeendeAutomatisch()) {
            $this->UpdateStatusAnzeige();
            $this->HandleLadezeitLogging();
            $this->SetTimerNachModusUndAuto();
            return;
        }

        if ($this->phaseState() === 'fault') {
            $this->SetNoChargeReason('Phasensteuerung gesperrt: ' . $this->ReadAttributeString('PhaseTransitionError'));
            $this->stopCharging(false);
        } elseif (!$energyRaw['coherent'] && $activeMode !== 'manuell' && $this->isCarConnected($data)) {
            $this->holdForHouseMeasurement($data);
        } else {
            $this->routeChargingMode($data, max(1, $this->phaseModeToPhaseCount($data['psm'])));
        }
        $this->SetTimerNachModusUndAuto();
        $this->UpdateStatusAnzeige();
        $this->HandleLadezeitLogging();
    }

    private function collectStatusData(): array
    {
        $socVarID    = $this->ReadPropertyInteger('CarSOCID');
        $socAktuell  = ($socVarID > 0 && @IPS_VariableExists($socVarID))
            ? GetValue($socVarID) . '%'
            : 'n/a';

        $targetVarID = $this->ReadPropertyInteger('CarTargetSOCID');
        $socZiel     = ($targetVarID > 0 && @IPS_VariableExists($targetVarID))
            ? GetValue($targetVarID) . '%'
            : 'n/a';

        $status     = $this->GetValue('Status');
        $inInitial  = ($status === false || $status <= 1);
        $initialInt = $this->ReadPropertyInteger('InitialCheckInterval');

        $until         = intval($this->ReadAttributeInteger('NeutralModeUntil'));
        $neutralActive = ($until > $this->now());

        $modeKey = $this->getCurrentModeKey();

        switch ($modeKey) {
            case 'manuell':
                $modusText = sprintf(
                    '🔌 Manuell: Vollladen (%d-phasig, %d A)',
                    $this->phaseModeToPhaseCount((int)$this->GetValue('ManuellPhasen')),
                    $this->GetValue('ManuellAmpere')
                );
                break;

            case 'pv2car':
                $modusText = '🌞 PV-Anteil (' . $this->GetValue('PVAnteil') . '%)';
                if ($this->effectivePvShare() > (int)$this->GetValue('PVAnteil')) {
                    $modusText .= ' – wirksam 100 %: Hausakku-Ziel erreicht';
                }
                break;

            case 'hybrid':
                $modusText = '🔋 Hybrid-Laden';
                break;

            case 'pvonly':
            default:
                $modusText = '☀️ Nur PV (PV-Überschuss)';
                break;
        }

        $moduleActive = $this->ReadPropertyBoolean('ModulAktiv');

        $psmSollTxt = $this->GetProfileText('PhasenmodusEinstellung');
        $psmIstTxt  = $this->GetProfileText('Phasenmodus');
        $statusTxt  = $this->GetProfileText('Status');
        $frcTxt     = $this->GetProfileText('AccessStateV2');

        $noChargeReason = trim((string)$this->GetNoChargeReason());
        $pause = $this->goEPauseText($this->chargerSnapshot);
        if ($pause !== '') {
            $statusTxt = 'Fahrzeug verbunden · Ladepause';
            $frcTxt = $pause;
            if (str_starts_with($noChargeReason, 'Ladefreigabe angefordert')) $noChargeReason = '';
        }

        $carConnected  = stripos($statusTxt, 'kein fahrzeug') === false;
        $wallboxLocked = ((int)$this->GetValue('AccessStateV2') === 1);

        $letzteUmschaltung = (int)$this->ReadAttributeInteger('LetztePhasenUmschaltung');
        $phaseCooldownRest = 0;

        if ($letzteUmschaltung > 0) {
            $phaseCooldownRest = $this->configuredPhaseCooldown() - ($this->now() - $letzteUmschaltung);
        }

        $phaseCooldownRest = max(0, $phaseCooldownRest);

        $isPhaseReason =
            strpos($noChargeReason, 'Cooldown nach Phasenumschaltung') === 0
            || strpos($noChargeReason, 'Phasenumschaltung') !== false;

        if ($phaseCooldownRest > 0 && ($noChargeReason === '' || $isPhaseReason)) {
            $noChargeReason = "Cooldown nach Phasenumschaltung aktiv ({$phaseCooldownRest}s)";
        }

        if ($phaseCooldownRest <= 0 && strpos($noChargeReason, 'Cooldown nach Phasenumschaltung') === 0) {
            $noChargeReason = '';
        }

        if ($noChargeReason === '' && $carConnected && $wallboxLocked) {
            $noChargeReason = 'Wallbox gesperrt – keine Ladefreigabe aktiv';
        }

        return [
            'socAktuell'     => $socAktuell,
            'socZiel'        => $socZiel,
            'inInitial'      => $inInitial,
            'initialInt'     => $initialInt,
            'neutralActive'  => $neutralActive,
            'neutralUntil'   => $until,
            'modusText'      => $modusText,
            'psmSollTxt'     => $psmSollTxt,
            'psmIstTxt'      => $psmIstTxt,
            'statusTxt'      => $statusTxt,
            'frcTxt'         => $frcTxt,
            'moduleActive'   => $moduleActive,
            'noChargeReason' => $noChargeReason,
        ];
    }

    private function routeChargingMode(array $data, int $phasen): void
    {
        $handlers = [
            'manuell' => 'ModusManuellVollladen',
            'pv2car'  => 'ModusPV2CarLaden',
            'pvonly'  => 'ModusPVonlyLaden',
            'hybrid'  => 'ModusHybridLaden',
        ];

        if (!$this->handleCarConnectionState($data)) {
            $this->handleNoCarConnected();
            $this->SetTimerNachModusUndAuto();
            return;
        }

        $key = $this->getCurrentModeKey();

        $this->ClearNoChargeReason();

        if (!isset($handlers[$key])) {
            $this->LogTemplate('warn', 'Unbekannter Lademodus', $key);
            return;
        }

        $method = $handlers[$key];

        if (in_array($key, ['pvonly', 'hybrid'], true)) {
            $this->$method($data, $phasen);
            return;
        }

        $this->$method($data);
    }

    private function handleNeutralMode(): bool
    {
        $until = $this->ReadAttributeInteger('NeutralModeUntil');
        if ($until > $this->now()) {
            $this->LogTemplate('debug', 'Neutralmodus aktiv', 'Ladefreigabe gesperrt bis ' . date('H:i:s', $until));
            $this->SetForceState(1);
            return true;
        }
        return false;
    }

    private function handleInitialCheck(): bool
    {
        $status    = $this->GetValue('Status');
        $inInitial = ($status === false || $status <= 1);
        if ($inInitial) {
            $this->LogTemplate('debug', 'Initial-Check aktiv', "Status={$status}");
        }
        return $inInitial;
    }

    // =========================================================================
    // 6. LADEMODI
    // =========================================================================

    private function ModusPVonlyLaden(array $data, int $anzPhasenAlt, ?array $prepared = null)
    {
        if (!$this->isCarConnected($data)) {
            $this->handleNoCarConnected();
            return;
        }

        if (!$this->isHausakkuVoll()) {

            $this->LogStateOnce(
                'pvonly_battery_not_full',
                'stop',
                'PVonly blockiert',
                'Hausspeicher noch nicht voll'
            );

            $this->WriteAttributeInteger('LadeStartZaehler', 0);
            $this->WriteAttributeInteger('LadeStopZaehler', 0);

            $this->SetForceState(1);
            $this->SetValue('PV_Ueberschuss_A', 0);

            return;
        }

        $this->ResetStateLog('pvonly_battery_not_full');

        $energy = $prepared[0] ?? $this->applyFilters($this->gatherEnergyData());
        $surplus = $prepared[1] ?? $this->calculateSurplus($energy, $anzPhasenAlt, true);
        $pvUeberschuss = $surplus['ueberschuss_w'];
        $ampere        = $surplus['ueberschuss_a'];

        $this->PruefeUndSetzePhasenmodus($pvUeberschuss);

        $desiredFRC = $this->BerechneLadefreigabeMitHysterese($pvUeberschuss);
        if ($desiredFRC === 2 && $this->hasChargingIntent()) {
            // Keep minimum charging during the configured stop hysteresis; grid/SoC checks still take priority.
            $ampere = max($ampere, max(6, $this->ReadPropertyInteger('MinAmpere')));
        }

        $phaseModeSoll = $this->desiredPhaseMode;
        $anzPhasenNeu  = $this->phaseModeToPhaseCount($phaseModeSoll);

        if ($anzPhasenNeu !== $anzPhasenAlt) {
            // Recalculate once for the target phase without applying smoothing/ramping twice.
            $ampere = (int)floor($pvUeberschuss / (230 * $this->vehiclePhaseCount($anzPhasenNeu)));
            $ampere = max($this->ReadPropertyInteger('MinAmpere'), min($this->ReadPropertyInteger('MaxAmpere'), $ampere));

            $this->LogTemplate(
                'debug',
                'Ampere nach Phasenwechsel neu berechnet',
                "Phasen={$anzPhasenNeu}, Strom={$ampere} A"
            );
        }

        $this->SteuerungLadefreigabe(
            $pvUeberschuss,
            'pvonly',
            $ampere,
            $anzPhasenNeu,
            $desiredFRC
        );
    }

    private function ModusHybridLaden(array $data, int $anzPhasenAlt)
    {
        if (!$this->isCarConnected($data)) {
            $this->handleNoCarConnected();
            return;
        }

        if (!$this->isHausakkuVoll()) {

            $this->LogStateOnce(
                'hybrid_battery_not_full',
                'stop',
                'Hybrid-Laden blockiert',
                'Hausspeicher noch nicht voll'
            );

            $this->WriteAttributeInteger('LadeStartZaehler', 0);
            $this->WriteAttributeInteger('LadeStopZaehler', 0);
            $this->WriteAttributeInteger('HybridLowPvSince', 0);

            $this->SetForceState(1);
            $this->SetValue('PV_Ueberschuss_A', 0);
            return;
        }

        $this->ResetStateLog('hybrid_battery_not_full');

        $phaseModeAlt = (int)$this->GetValue('PhasenmodusEinstellung');
        $anzPhasenAlt = $this->phaseModeToPhaseCount($phaseModeAlt);

        $energy = $this->gatherEnergyData();
        $energy = $this->applyFilters($energy);

        $aktFRC                 = $this->hasChargingIntent() ? 2 : 1;
        $minStopWatt            = (int)$this->ReadPropertyInteger('MinStopWatt');
        $minAmpere              = max(6, (int)$this->ReadPropertyInteger('MinAmpere'));
        $hybridEndMode          = (int)$this->ReadPropertyInteger('HybridEndMode');
        $hybridEndDelaySeconds  = max(0, (int)$this->ReadPropertyInteger('HybridEndDelaySeconds'));
        $hybridEndAmpere        = max(6, min(
            (int)$this->ReadPropertyInteger('MaxAmpere'),
            (int)$this->ReadPropertyInteger('HybridEndAmpere')
        ));

        $surplus       = $this->calculateSurplus($energy, $anzPhasenAlt, true);
        $pvUeberschuss = (float)$surplus['ueberschuss_w'];
        $pvErzeugung   = (float)$energy['pv'];

        if ($pvUeberschuss > $minStopWatt) {
            $this->WriteAttributeInteger('HybridLowPvSince', 0);
            $this->ResetStateLog('hybrid_end_charge_active');

            $this->ModusPVonlyLaden($data, $anzPhasenAlt, [$energy, $surplus]);
            return;
        }

        if ($aktFRC !== 2) {
            $this->WriteAttributeInteger('HybridLowPvSince', 0);
            $this->ResetStateLog('hybrid_end_charge_active');

            $this->ModusPVonlyLaden($data, $anzPhasenAlt, [$energy, $surplus]);
            return;
        }

        $this->WriteAttributeInteger('LadeStartZaehler', 0);
        $this->WriteAttributeInteger('LadeStopZaehler', 0);

        $now = $this->now();
        $hybridLowPvSince = (int)$this->ReadAttributeInteger('HybridLowPvSince');

        if ($hybridLowPvSince <= 0) {
            $hybridLowPvSince = $now;
            $this->WriteAttributeInteger('HybridLowPvSince', $hybridLowPvSince);
        }

        $hybridLowPvDuration = $now - $hybridLowPvSince;
        $hybridEndAllowed = (
            $hybridEndMode > 0 &&
            $hybridEndDelaySeconds > 0 &&
            $hybridLowPvDuration >= $hybridEndDelaySeconds
        );

        if (!$hybridEndAllowed) {
            $this->PruefeUndSetzePhasenmodus($pvUeberschuss, false);

            $phaseMode = $this->desiredPhaseMode;
            $anzPhasen = $this->phaseModeToPhaseCount($phaseMode);

            $restSeconds = max(0, $hybridEndDelaySeconds - $hybridLowPvDuration);

            $this->SetNoChargeReason(
                "Hybrid-Laden: PV zu gering, Minimumladung {$anzPhasen}P / {$minAmpere}A aktiv" .
                ($hybridEndMode > 0 ? ", Endladung in {$restSeconds}s" : "")
            );

            $this->SteuerungLadefreigabe(
                $pvUeberschuss,
                'hybrid',
                $minAmpere,
                $anzPhasen,
                2
            );

            return;
        }

        if ($hybridEndMode === 2) {
            $this->PruefeUndSetzePhasenmodus($pvUeberschuss, true);
            $anzPhasen = 3;
        } else {
            $this->PruefeUndSetzePhasenmodus($pvUeberschuss, false, true);
            $anzPhasen = 1;
        }

        $this->LogStateOnce(
            'hybrid_end_charge_active',
            'info',
            'Hybrid-Endladung aktiv',
            "PV-Überschuss {$pvUeberschuss} W ≤ {$minStopWatt} W, PV-Erzeugung {$pvErzeugung} W → {$hybridEndAmpere} A / {$anzPhasen}-phasig"
        );

        $this->SetNoChargeReason("Hybrid-Laden: PV zu gering, Endladung {$anzPhasen}P / {$hybridEndAmpere}A aktiv");

        $this->SteuerungLadefreigabe(
            $pvUeberschuss,
            'hybrid',
            $hybridEndAmpere,
            $anzPhasen,
            2
        );
    }

    private function effectivePvShare(): int
    {
        $requested = max(0, min(100, (int)$this->GetValue('PVAnteil')));
        // An explicit 0 % remains a stop request, even when the house battery is full.
        if ($requested === 0) return 0;
        $socID = $this->ReadPropertyInteger('HausakkuSOCID');
        if ($this->validSocValue($socID)
            && (float)GetValue($socID) >= $this->ReadPropertyInteger('HausakkuSOCVollSchwelle')) return 100;
        return $requested;
    }

    private function ModusPV2CarLaden(array $data)
    {
        if (!$this->isCarConnected($data)) {
            $this->handleNoCarConnected();
            return;
        }

        $anteil = $this->effectivePvShare();
        if ($anteil === 0) {
            $this->resetModeControlHistory();
            $this->SetNoChargeReason('PV-Anteil ist 0 %');
            $this->SetValue('PV_Ueberschuss_A', 0);
            $this->stopCharging();
            return;
        }

        $oldPhaseMode = (int)$this->GetValue('PhasenmodusEinstellung');
        $oldPhasen    = $this->phaseModeToPhaseCount($oldPhaseMode);

        $energy     = $this->gatherEnergyData();
        $filtered   = $this->applyFilters($energy);
        $rawSurplus = max(0, $energy['pv'] - $filtered['hausFiltered']);

        $alpha      = $this->ReadPropertyFloat('SmoothingAlpha');
        $lastSmooth = $this->ReadAttributeFloat('SmoothedSurplus');

        if ($lastSmooth <= 0) {
            $smooth = $rawSurplus;
        } else {
            $smooth = $alpha * $rawSurplus + (1 - $alpha) * $lastSmooth;
        }

        $this->WriteAttributeFloat('SmoothedSurplus', $smooth);

        $anteilWatt = intval(round($smooth * $anteil / 100));

        $this->PruefeUndSetzePhasenmodus($anteilWatt);

        $newPhaseMode = $this->desiredPhaseMode;
        $newPhasen    = $this->phaseModeToPhaseCount($newPhaseMode);

        $minAmp   = $this->ReadPropertyInteger('MinAmpere');
        $maxAmp   = $this->ReadPropertyInteger('MaxAmpere');

        $desiredA = (int)ceil($anteilWatt / (230 * $this->vehiclePhaseCount($newPhasen)));
        $desiredA = max($minAmp, min($maxAmp, $desiredA));

        $lastA    = $this->ReadAttributeInteger('LastChargingCurrent');
        $maxDelta = $this->currentRampAllowance();
        // Increases ramp up; reductions respect the new power budget immediately.
        $ampere = min($desiredA, $lastA + max(1,$maxDelta));

        $this->WriteAttributeInteger('LastChargingCurrent', $ampere);

        $this->SetValueAndLogChange('PV_Ueberschuss',   round($smooth), 'PV-Überschuss',     'W', 'debug');
        $this->SetValueAndLogChange('PV_Ueberschuss_A', $ampere,         'PV-Überschuss (A)', 'A', 'debug');

        $desiredFRC = $this->BerechneLadefreigabeMitHysterese($anteilWatt);

        $this->SteuerungLadefreigabe(
            $smooth,
            'pv2car',
            $ampere,
            $newPhasen,
            $desiredFRC
        );
    }

    private function ModusManuellVollladen(array $data)
    {
        $this->executeChargingPlan((int)$this->GetValue('ManuellPhasen') === 2 ? 2 : 1,
            (int)$this->GetValue('ManuellAmpere'), true);
    }

    private function BerechneLadefreigabeMitHysterese(int $pvUeberschuss): int
    {
        $minLadeWatt  = $this->ReadPropertyInteger('MinLadeWatt');
        $minStopWatt  = $this->ReadPropertyInteger('MinStopWatt');
        $startHys     = $this->ReadPropertyInteger('StartLadeHysterese');
        $stopHys      = $this->ReadPropertyInteger('StopLadeHysterese');
        $startZ       = $this->ReadAttributeInteger('LadeStartZaehler');
        $stopZ        = $this->ReadAttributeInteger('LadeStopZaehler');

        $aktFRC     = $this->hasChargingIntent() ? 2 : 1;
        $desiredFRC = $aktFRC;

        // 🛑 Sperre nach Moduswechsel – kein Start erlaubt
        if ($aktFRC === 2 && $this->VerhindereStopHystereseKurzNachModuswechsel(self::STOP_SETTLE_SECONDS)) {
            return $aktFRC;
        }

        // 🟢 Start-Hysterese NUR wenn aktuell noch NICHT lädt (FRC=1)
        if ($aktFRC === 1) {
            if ($pvUeberschuss >= $minLadeWatt) {
                $startZ++;
                $this->WriteAttributeInteger('LadeStartZaehler', $startZ);
                $this->WriteAttributeInteger('LadeStopZaehler', 0);
                $this->LogTemplate('debug', 'Start-Hysterese', "{$startZ}/{$startHys} ≥ {$minLadeWatt} W");
                if ($startZ >= $startHys) {
                    $this->LogTemplate('start', 'Ladefreigabe aktiviert', "{$pvUeberschuss} W verfügbar");
                    $desiredFRC = 2;
                    $this->WriteAttributeInteger('LadeStartZaehler', 0);
                }
            } else {
                // Nur zurücksetzen, wenn wir noch nicht laden
                $this->WriteAttributeInteger('LadeStartZaehler', 0);
            }
        }

        // 🔴 Stop-Hysterese nur wenn bereits geladen wird (FRC=2)
        if ($aktFRC === 2) {
            if ($pvUeberschuss <= $minStopWatt) {
                $stopZ++;
                $this->WriteAttributeInteger('LadeStopZaehler', $stopZ);
                $this->WriteAttributeInteger('LadeStartZaehler', 0);
                $this->LogTemplate('debug', 'Stop-Hysterese', "{$stopZ}/{$stopHys} ≤ {$minStopWatt} W");
                if ($stopZ >= $stopHys) {
                    $this->LogTemplate('stop', 'Ladefreigabe beendet', "{$pvUeberschuss} W verfügbar");
                    $desiredFRC = 1;
                    $this->WriteAttributeInteger('LadeStopZaehler', 0);
                }
            } else {
                $this->WriteAttributeInteger('LadeStopZaehler', 0);
            }
        }

        return $desiredFRC;
    }

    private function VerhindereStopHystereseKurzNachModuswechsel(int $cooldownSekunden): bool
    {
        $letzte = $this->ReadAttributeInteger('LetztePhasenUmschaltung');
        if ($letzte <= 0) {
            return false;
        }
        $vergangen = $this->now() - $letzte;
        if ($vergangen < $cooldownSekunden) {
            $this->LogTemplate(
                'debug',
                'Stop-Hysterese unterdrückt',
                "{$vergangen}s seit Phasenwechsel < {$cooldownSekunden}s"
            );
            return true;
        }
        return false;
    }

    private function resetNoPowerCounter(): void
    {
        if ($this->ReadAttributeInteger('ChargeEndObservedSince') === 0 && $this->ReadAttributeInteger('NoPowerCounter') === 0) return;
        $this->WriteAttributeInteger('NoPowerCounter', 0);
        $this->WriteAttributeInteger('ChargeEndObservedSince', 0);
        $this->WriteAttributeInteger('ChargeEndObservedLast', 0);
    }

    private function resetConfirmedChargeEnd(): void
    {
        if ($this->ReadAttributeBoolean('ChargeEndConfirmed')) {
            $this->WriteAttributeBoolean('ChargeEndConfirmed', false);
            $this->WriteAttributeBoolean('ChargingPowerObserved', false);
        }
        $this->resetNoPowerCounter();
    }

    private function isChargeEndCandidate(array $data): bool
    {
        if ($data['car'] !== 4 || $data['frc'] !== 2 || !$data['alw'] || $data['err'] !== 0
            || (float)$data['nrg'][11] > 30 || !in_array($data['psm'], [1,2], true)
            || !$this->ReadAttributeBoolean('ChargingPowerObserved')
            || $this->phaseState() !== 'idle' || $this->ReadAttributeBoolean('PhaseResumePending')) return false;
        foreach ([4,5,6] as $index) {
            if (abs((float)$data['nrg'][$index]) > 0.2) return false;
        }
        return true;
    }

    private function observeChargeEnd(): bool
    {
        $now = $this->now();
        $since = $this->ReadAttributeInteger('ChargeEndObservedSince');
        $last = $this->ReadAttributeInteger('ChargeEndObservedLast');
        $samples = $this->ReadAttributeInteger('NoPowerCounter');
        $maxGap = max(30, 2 * $this->ReadPropertyInteger('RefreshInterval') + 5);
        if ($since <= 0 || $now < $last || $now - $last > $maxGap) {
            $since = $now;
            $last = 0;
            $samples = 0;
            $this->WriteAttributeInteger('ChargeEndObservedSince', $since);
        }
        if ($now - $last >= 2) {
            $this->WriteAttributeInteger('ChargeEndObservedLast', $now);
            $samples = min(self::CHARGE_END_MIN_SAMPLES, $samples + 1);
            $this->WriteAttributeInteger('NoPowerCounter', $samples);
        }
        if ($samples < self::CHARGE_END_MIN_SAMPLES || $now - $since < self::CHARGE_END_OBSERVATION_S) return false;

        $this->WriteAttributeBoolean('ChargeEndConfirmed', true);
        $this->stopCharging();
        $this->ResetModiNachLadeende();
        $this->SetNoChargeReason('Fahrzeug fordert keine Ladung an');
        $this->LogTemplate('stop', 'Ladeende erkannt', 'Nach vorheriger Ladung keine Stromaufnahme trotz Freigabe und verfügbarem Ladebudget');
        return true;
    }

    private function PruefeLadeendeAutomatisch(): bool
    {
        if ($this->vehicleSocInvalid()) {
            $this->SetNoChargeReason('Fahrzeug-SoC oder Ziel-SoC ungültig');
            $this->stopCharging();
            return true;
        }
        if (!in_array($this->getCurrentModeKey(), ['pvonly', 'pv2car', 'manuell', 'hybrid'], true)) return false;
        if ($this->targetSocReached()) {
            $this->SetNoChargeReason('Ziel-SoC erreicht');
            $this->LogStateOnce('target_soc_reached', 'stop', 'Ziel-SOC erreicht');
            $this->stopCharging();
            $this->ResetModiNachLadeende();
            return true;
        }
        $this->ResetStateLog('target_soc_reached');
        // Retain the session result until disconnect or an explicit start.
        if ($this->ReadAttributeBoolean('ChargeEndConfirmed') && $this->phaseState() !== 'fault') {
            $this->SetNoChargeReason('Fahrzeug fordert keine Ladung an');
            $this->stopCharging();
            return true;
        }
        return false;
    }

    private function ResetModiNachLadeende()
    {
        $this->WriteAttributeFloat('SmoothedSurplus', 0.0);
        $this->ApplyModeAfterDisconnectOrChargeEnd('Ladeende');
    }

    private function handleCarConnectionState(array $data): bool
    {
        $carConnected = $this->isCarConnected($data);
        $wasConnected = (bool) $this->ReadAttributeBoolean('LastCarConnected');

        if ($wasConnected && !$carConnected) {
            $this->resetModeControlHistory();
            $this->ApplyModeAfterDisconnectOrChargeEnd('🚗 Fahrzeug abgesteckt');
        }

        $this->WriteAttributeBoolean('LastCarConnected', $carConnected);

        return $carConnected;
    }

    private function ApplyModeAfterDisconnectOrChargeEnd(string $reason): void
    {
        $modeAfterUnplug = (int) $this->ReadPropertyInteger('ModeAfterUnplug');
        $aktuellerModus  = (int) $this->GetValue('LademodusAuswahl');

        if ($modeAfterUnplug === self::MODE_KEEP_CURRENT) {
            $this->LogTemplate('info', 'Lademodus bleibt erhalten', $reason);
            return;
        }

        if (!in_array($modeAfterUnplug, [self::MODE_PVONLY, self::MODE_PV2CAR, self::MODE_MANUELL], true)) {
            $this->LogTemplate('warn', 'Ungültiger ModeAfterUnplug-Wert', "{$modeAfterUnplug} → Fallback auf Nur PV");
            $modeAfterUnplug = 0;
        }

        if ($aktuellerModus === $modeAfterUnplug) {
            $this->LogTemplate('debug', 'Lademodus bleibt unverändert', $reason);
            return;
        }

        $this->SetValue('LademodusAuswahl', $modeAfterUnplug);
        $this->resetModeControlHistory();
        $this->LogTemplate(
            'info',
            'Lademodus gewechselt',
            sprintf(
                '%s | %s → %s',
                $reason,
                $this->getModeSelectionLabel($aktuellerModus),
                $this->getModeSelectionLabel($modeAfterUnplug)
            )
        );
    }

    private function handleNoCarConnected(): void
    {
        $this->SetNoChargeReason('Kein Fahrzeug verbunden');

        if ($this->GetValue('AccessStateV2') != 1) {
            $this->SetForceState(1);
            $this->LogTemplate('info', 'Kein Fahrzeug verbunden', 'Wallbox gesperrt');
        }

        $this->ResetWallboxVisualisierungKeinFahrzeug();
    }

    private function isCarConnected(array $data): bool
    {
        return (isset($data['car']) && intval($data['car']) > 1);
    }

    // =========================================================================
    // 8. PHASENLOGIK
    // =========================================================================

    private function determinePhases(array $data): int
    {
        $cnt = 0;
        foreach ([$data['nrg'][4] ?? 0, $data['nrg'][5] ?? 0, $data['nrg'][6] ?? 0] as $strom) {
            if (abs(floatval($strom)) > 1.5) {
                $cnt++;
            }
        }
        return $cnt;
    }

    private function PruefeUndSetzePhasenmodus($pvUeberschuss = null, $forceThreePhase = false, $forceOnePhase = false)
    {
        $this->phaseDecisionPending = false;
        $current = (int)$this->GetValue('PhasenmodusEinstellung') === 2 ? 2 : 1;
        if ($forceOnePhase || $forceThreePhase) {
            $this->desiredPhaseMode = $forceThreePhase ? 2 : 1;
            return;
        }
        if (in_array($this->phaseState(), ['stopping','confirming'], true)) {
            $this->desiredPhaseMode = $this->ReadAttributeInteger('PhaseTransitionTarget');
            return;
        }
        $this->desiredPhaseMode = $current;
        $up = $current === 1 && $pvUeberschuss >= $this->ReadPropertyInteger('Phasen3Schwelle');
        $down = $current === 2 && $pvUeberschuss <= $this->ReadPropertyInteger('Phasen1Schwelle');
        $this->WriteAttributeInteger('Phasen3Zaehler', $up ? $this->ReadAttributeInteger('Phasen3Zaehler') + 1 : 0);
        $this->WriteAttributeInteger('Phasen1Zaehler', $down ? $this->ReadAttributeInteger('Phasen1Zaehler') + 1 : 0);
        if ($up && $this->ReadAttributeInteger('Phasen3Zaehler') >= max(1,$this->ReadPropertyInteger('Phasen3Limit'))) $this->desiredPhaseMode = 2;
        if ($down && $this->ReadAttributeInteger('Phasen1Zaehler') >= max(1,$this->ReadPropertyInteger('Phasen1Limit'))) $this->desiredPhaseMode = 1;
        $this->phaseDecisionPending = ($up || $down) && $this->desiredPhaseMode === $current;
        $this->LogTemplate('debug', 'Phasenplanung', sprintf(
            'Budget=%.0f W, aktuell=%dP, Ziel=%dP, Entscheidung=%s, Zähler 1P=%d/%d, 3P=%d/%d',
            $pvUeberschuss, $this->phaseModeToPhaseCount($current), $this->phaseModeToPhaseCount($this->desiredPhaseMode),
            $this->phaseDecisionPending ? 'ausstehend' : 'stabil', $this->ReadAttributeInteger('Phasen1Zaehler'),
            max(1,$this->ReadPropertyInteger('Phasen1Limit')), $this->ReadAttributeInteger('Phasen3Zaehler'),
            max(1,$this->ReadPropertyInteger('Phasen3Limit'))));
    }

    private function SteuerungLadefreigabe($pvUeberschuss, $modus = 'pvonly', $ampere = 0, $anzPhasen = 1, $overrideFRC = null)
    {
        $enabled = $overrideFRC !== null ? $overrideFRC === 2 : $pvUeberschuss >= $this->ReadPropertyInteger('MinLadeWatt');
        $status = $this->chargerSnapshot;
        if ($enabled && $this->phaseDecisionPending && $status !== null
            && !$this->awaitingConfirmedPhaseResume($status) && !$this->isChargeEndCandidate($status)
            && ($status['car'] !== 2 || !$status['alw'] || (float)$status['nrg'][11] <= 30)) {
            $this->SetNoChargeReason('Ladestart wartet auf stabile Phasenentscheidung');
            $this->stopCharging();
            return;
        }
        $this->executeChargingPlan($anzPhasen === 3 ? 2 : 1, (int)$ampere, $enabled && $ampere > 0);
    }

    private function applyMaxGridLoadLimit(int $ampere, int &$anzPhasen, bool &$canBridge = false): int
    {
        $canBridge = false;
        $instant = $this->GetValue('NetzlimitAktiv') && (int)$this->GetValue('MaxNetzbezugWatt') > 0;
        $quarter = $this->ReadPropertyBoolean('QuarterHourEnabled');
        if (!$instant && !$quarter) return $ampere;
        $power = $this->chargerSnapshot !== null ? (float)$this->chargerSnapshot['nrg'][11] : (float)$this->GetValue('Leistung');
        $budget = INF;
        $reason = 'Netzlimit: kein freies Ladebudget';
        if ($instant) {
            $grid = $this->readGridPower();
            if ($grid === null) {
                $this->LogStateOnce('invalid_grid', 'error', 'Netzbegrenzung sperrt Ladung', $this->GetNoChargeReason());
                return 0;
            }
            $this->ResetStateLog('invalid_grid');
            $budget = max(0,$power) + (int)$this->GetValue('MaxNetzbezugWatt') - $grid;
        }
        if ($quarter) {
            $instantBudget = $budget;
            $available = $this->quarterHourBudget(max(0, $power));
            if ($available === null) return 0;
            if ($available <= $budget) {
                $budget = $available;
                $reason = 'Viertelstunde: Budget reicht nicht für den Mindestladestrom';
            }
        }
        $minimum = max(6,$this->ReadPropertyInteger('MinAmpere'));
        $anzPhasen = $anzPhasen === 3 ? 3 : 1;
        $minimumW = 230 * $minimum * $this->vehiclePhaseCount($anzPhasen);
        if ($budget < $minimumW && $budget >= 230 * $minimum) {
            $canBridge = $quarter && $anzPhasen === 3 && $ampere >= $minimum
                && $minimumW <= $instantBudget && $minimumW <= $this->quarterBridgeW;
            $anzPhasen = 1;
        }
        $limited = min($ampere, (int)floor(max(0,$budget) / (230 * $this->vehiclePhaseCount($anzPhasen))));
        if ($limited < $minimum) { $this->SetNoChargeReason($reason); return 0; }
        return $limited;
    }

    private function gatherEnergyData(): array
    {
        if ($this->energySnapshot !== null) return $this->energySnapshot;
        $pvID  = $this->ReadPropertyInteger('PVErzeugungID');
        foreach (['PVErzeugungID','HausverbrauchID','BatterieladungID'] as $property) {
            $id = $this->ReadPropertyInteger($property);
            if ($id > 0 && (!IPS_VariableExists($id) || !in_array(IPS_GetVariable($id)['VariableType'], [1,2], true) || !is_numeric(GetValue($id)) || !is_finite((float)GetValue($id)))) {
                throw new RuntimeException('Energiedaten ungültig: ' . $property);
            }
        }
        $pv    = $pvID > 0 ? (float)GetValue($pvID) : 0;
        if ($this->ReadPropertyString('PVErzeugungEinheit') === 'kW') {
            $pv *= 1000;
        }

        $wb = round($this->GetValue('Leistung'));

        $hvID = $this->ReadPropertyInteger('HausverbrauchID');
        $hv   = $hvID > 0 ? (float)GetValue($hvID) : 0;
        if ($this->ReadPropertyString('HausverbrauchEinheit') === 'kW') {
            $hv *= 1000;
        }
        if ($this->ReadPropertyBoolean('InvertHausverbrauch')) {
            $hv = -$hv;
        }

        $batID = $this->ReadPropertyInteger('BatterieladungID');
        $bat   = $batID > 0 ? (float)GetValue($batID) : 0;
        if ($this->ReadPropertyString('BatterieladungEinheit') === 'kW') {
            $bat *= 1000;
        }
        if ($this->ReadPropertyBoolean('InvertBatterieladung')) {
            $bat = -$bat;
        }

        $houseUpdated = $hvID > 0 ? (int)IPS_GetVariable($hvID)['VariableUpdated'] : 0;
        $this->LogTemplate('debug', 'Energiebilanz Messwerte', sprintf(
            'PV=%.0f W, Haus inkl. Wallbox=%.0f W, Wallbox=%.0f W, Haus netto roh=%.0f W, Haus-Messalter=%d s',
            $pv, $hv, $wb, $hv - $wb, $houseUpdated > 0 ? $this->now() - $houseUpdated : -1));
        if ($hvID > 0 && $hv + 100 < $wb) {
            $this->LogStateOnce('house_wallbox_inconsistent', 'warn', 'Hausverbrauch kleiner als Wallboxleistung',
                'Zeitversatz oder Messquelle prüfen: Hausverbrauch muss die Wallbox enthalten.');
        } else {
            $this->ResetStateLog('house_wallbox_inconsistent');
        }
        $coherent = $this->checkEnergyMeasurement($hvID, $houseUpdated, (float)$hv, (float)$wb);
        return $this->energySnapshot = [
            'coherent' => $coherent,
            'pv'      => round($pv),
            'wallbox' => $wb,
            'haus'    => round($hv),
            'batt'    => round($bat),
        ];
    }

    private function applyFilters(array $data): array 
    {
        $raw = max(0, $data['haus'] - $data['wallbox']);

        $buf = json_decode($this->ReadAttributeString('HausverbrauchAbzWallboxBuffer'), true) ?: [];
        $last = floatval($this->ReadAttributeFloat('HausverbrauchAbzWallboxLast'));

        $threshold = 1.5 * $this->ReadPropertyInteger('MaxAmpere') * 230;

        /*
        * Nur starke Anstiege als Spike blockieren.
        * Starke Abfälle sind erlaubt, damit z.B. Wärmepumpe/Boiler
        * nach dem Abschalten nicht künstlich im Filter hängen bleiben.
        */
        if ($last > 0 && ($raw - $last) > $threshold) {
            $count = $this->ReadAttributeInteger('HouseSpikeCount') + 1;
            $this->WriteAttributeInteger('HouseSpikeCount', $count);
            $filtered = $count >= 3 ? $raw : $last;
            if ($count >= 3) {
                $this->WriteAttributeFloat('HausverbrauchAbzWallboxLast', (float)$raw);
                $this->WriteAttributeString('HausverbrauchAbzWallboxBuffer', json_encode([$raw]));
                $this->WriteAttributeInteger('HouseSpikeCount', 0);
            }
            $this->LogTemplate('warn', 'Spike erkannt', "{$raw} W → {$last} W beibehalten");
        } else {
            $this->WriteAttributeInteger('HouseSpikeCount', 0);
            $buf[] = $raw;

            if (count($buf) > 3) {
                array_shift($buf);
            }

            $mean = array_sum($buf) / count($buf);

            $filtered = $mean;

            $this->WriteAttributeString('HausverbrauchAbzWallboxBuffer', json_encode($buf));
            $this->WriteAttributeFloat('HausverbrauchAbzWallboxLast', $mean);
        }

        $data['hausFiltered'] = round($filtered);
        return $data;
    }

    private function isHausakkuVoll(): bool
    {
        $socID         = $this->ReadPropertyInteger('HausakkuSOCID');
        $vollSchwelle = $this->ReadPropertyInteger('HausakkuSOCVollSchwelle');

        if ($socID <= 0) return true;
        if (!IPS_VariableExists($socID) || !in_array(IPS_GetVariable($socID)['VariableType'], [1,2], true)
            || !is_numeric(GetValue($socID)) || !is_finite((float)GetValue($socID))
            || GetValue($socID) < 0 || GetValue($socID) > 100) {
            $this->SetNoChargeReason('Hausakku-SoC: konfigurierte Messvariable fehlt oder ist ungültig');
            return false;
        }
        $soc = (float)GetValue($socID);

        if ($this->hasChargingIntent()) {
            return true;
        }

        if ($soc >= $vollSchwelle) {
            return true;
        }

        $this->LogTemplate(
            'debug',
            'Hausspeicher SOC',
            round($soc, 1) . '% < ' . $vollSchwelle . '%'
        );

        return false;
    }

    private function currentRampAllowance(): int
    {
        $step = max(1, $this->ReadPropertyInteger('MaxRampDeltaAmp'));
        $lastChange = $this->ReadAttributeInteger('LastChargingCurrentChange');
        // Measurement synchronization may skip regulation cycles. Count elapsed normal
        // intervals only after an actual current command, never for the initial start.
        $interval = max(15, $this->ReadPropertyInteger('RefreshInterval'));
        $periods = $lastChange > 0 && $this->ReadAttributeInteger('LastSentChargingCurrent') > 0
            ? max(1, (int)floor(max(0, $this->now() - $lastChange) / $interval)) : 1;
        // No useful allowance exceeds the configured current range.
        return (int)min(max(1, $this->ReadPropertyInteger('MaxAmpere')), $step * $periods);
    }
    private function calculateSurplus(array $data, int $anzPhasen, bool $log = true): array
    {
        $battRaw = $data['batt'];
        $batLoad = max(0, $battRaw);

        $cons = $data['hausFiltered'] + $batLoad;

        $socID = $this->ReadPropertyInteger('HausakkuSOCID');
        $voll  = $this->ReadPropertyInteger('HausakkuSOCVollSchwelle');
        $soc   = ($socID > 0 && IPS_VariableExists($socID)) ? GetValue($socID) : null;

        if ($soc !== null && $soc >= $voll) {
            $cons = $data['hausFiltered'];
        }

        $rawSurplus = max(0, $data['pv'] - $cons);

        if (abs($rawSurplus) < 1) {
            $rawSurplus = 0;
        }

        $alpha      = $this->ReadPropertyFloat('SmoothingAlpha');
        $lastSmooth = $this->ReadAttributeFloat('SmoothedSurplus');

        if ($lastSmooth <= 0) {
            $smoothed = $rawSurplus;
        } else {
            $smoothed = $alpha * $rawSurplus + (1 - $alpha) * $lastSmooth;
        }

        $this->WriteAttributeFloat('SmoothedSurplus', $smoothed);
        $useSurplus = $smoothed;

        $cutoff     = 250;
        $desiredAmp = 0;

        if ($useSurplus >= $cutoff) {
            $desiredAmp = (int)ceil($useSurplus / (230 * $this->vehiclePhaseCount($anzPhasen)));
            $desiredAmp = max(
                $this->ReadPropertyInteger('MinAmpere'),
                min($this->ReadPropertyInteger('MaxAmpere'), $desiredAmp)
            );
        } elseif ($log) {
            $this->LogTemplate('debug', 'PV-Überschuss unter Cutoff', "< {$cutoff} W → 0 W");
        }

        $lastAmp  = $this->ReadAttributeInteger('LastChargingCurrent');
        $maxDelta = $this->currentRampAllowance();
        $amp      = min($desiredAmp, $lastAmp + max(1,$maxDelta));
        $delta    = $amp - $lastAmp;

        $this->WriteAttributeInteger('LastChargingCurrent', $amp);

        if ($log) {
            $this->LogTemplate(
                'debug',
                'Berechnung geglättet',
                sprintf(
                    'PV=%d W, Haus=%d W, Batt=%d W, Überschuss≈%.0f W, Strom=%d A, Δ%+d A, Phasen=%d',
                    $data['pv'],
                    $data['hausFiltered'],
                    $batLoad,
                    $useSurplus,
                    $amp,
                    $delta,
                    $anzPhasen
                )
            );

            $this->SetValueAndLogChange('PV_Ueberschuss', round($useSurplus), 'PV-Überschuss', 'W', 'debug');
            $this->SetValueAndLogChange('PV_Ueberschuss_A', $amp, 'PV-Überschuss (A)', 'A', 'debug');
        } else {
            $this->SetValue('PV_Ueberschuss', round($useSurplus));
            $this->SetValue('PV_Ueberschuss_A', $amp);
        }

        return [
            'ueberschuss_w' => round($useSurplus),
            'ueberschuss_a' => $amp,
        ];
    }

    private function updateHousePower(array $energyRaw): void
    {
        if (!$energyRaw['coherent']) return;
        $this->SetValueAndLogChange('Hausverbrauch_W', $energyRaw['haus'], 'Hausverbrauch (W)');
        $this->SetValueAndLogChange(
            'Hausverbrauch_abz_Wallbox',
            max(0, $energyRaw['haus'] - $energyRaw['wallbox']),
            'Hausverbrauch abzgl. Wallbox (W)'
        );
    }

    private function UpdateHausverbrauchEvent()
    {
        // Retire only our two known event identities. Preserve objects for rollback/history.
        foreach (['UpdateHausverbrauchW','UpdateHausverbrauchAbzWallbox'] as $ident) {
            $id = @$this->GetIDForIdent($ident);
            if ($id && IPS_EventExists($id)) IPS_SetEventActive($id, false);
        }
    }

    private function updateSurplusDisplayWithoutCar(array $energyRaw): void
    {
        $filtered = $this->applyFilters($energyRaw);
        $surplus  = $this->calculateSurplus($filtered, 1, false);
        $this->SetValue('PV_Ueberschuss',   $surplus['ueberschuss_w']);
        $this->SetValue('PV_Ueberschuss_A', $surplus['ueberschuss_a']);
    }

    // =========================================================================
    // 10. WALLBOX / API / CHARGER-ZUGRIFF
    // =========================================================================

    private function getStatusFromCharger()
    {
        if ($this->chargerSnapshot !== null) return $this->chargerSnapshot;
        $ip = trim($this->ReadPropertyString('WallboxIP'));
        if (!filter_var($ip, FILTER_VALIDATE_IP) || $ip === '0.0.0.0') return false;
        $response = $this->simpleCurlGet('http://' . $ip . '/api/status');
        $httpCode = (int)$response['httpcode'];
        $curlError = (int)($response['errno'] ?? 0);
        $body = $response['result'];
        $data = null;
        if ($httpCode === 0 || ($curlError !== 0 && !is_string($body))) {
            $problem = 'Transportfehler';
        } elseif ($httpCode !== 200) {
            $problem = 'Unerwarteter HTTP-Status';
        } elseif (!is_string($body) || $body === '') {
            $problem = 'Leere Statusantwort';
        } else {
            $data = json_decode($body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $problem = 'JSON=' . json_last_error_msg();
            } else {
                $problem = is_array($data) ? $this->chargerStatusProblem($data) : 'JSON enthält keine Statusfelder';
            }
        }
        if ($problem !== null) {
            $this->WriteAttributeInteger('GoEPauseSince', 0);
            $this->resetPhaseDecisionObservation();
            $this->WriteAttributeString('VehiclePhaseObservation', '{}');
            $duration = isset($response['durationMs']) ? $response['durationMs'] . ' ms' : 'unbekannt';
            $this->LogTemplate('error', 'Wallboxstatus ungültig',
                'HTTP=' . $httpCode . ', cURL=' . $curlError . ', Dauer=' . $duration . ' | ' . $problem);
            return false;
        }
        $this->observeVehiclePhases($data, $ip);
        $this->chargerSnapshot = $data;
        $this->WriteAttributeString('WallboxLimits', json_encode(['ip'=>$ip, 'time'=>$this->now(),
            'max'=>min($this->getHardwareMaxAmpereFromStatus($data),$this->getConfiguredWallboxMaxAmpereFromStatus($data))]));
        return $data;
    }

    protected function simpleCurlGet($url)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);

        $result = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        $durationMs = (int)round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
        curl_close($ch);

        return [
            'result'     => $result,
            'httpcode'   => $httpcode,
            'error'      => $error,
            'errno'      => $errno,
            'durationMs' => $durationMs
        ];
    }



    public function SetChargingCurrent(int $ampere)
    {
        return $this->controlled(function () use ($ampere) {
            if ($this->getCurrentModeKey() !== 'manuell' || $ampere < 6 || $ampere > 32) return false;
            $this->SetValue('ManuellAmpere', $ampere);
            $this->UpdateStatus('external');
            return $this->phaseState() !== 'fault';
        });
    }

    public function SetPhaseMode(int $mode)
    {
        if (!in_array($mode, [1,2], true)) return false;
        return $this->controlled(function () use ($mode) {
            if ($this->getCurrentModeKey() !== 'manuell') return false;
            // Accepted preference, not a synchronous assertion that switching has completed.
            $this->SetValue('ManuellPhasen', $mode);
            $this->UpdateStatus('external');
            return $this->phaseState() !== 'fault';
        });
    }

    public function SetForceState(int $state)
    {
        if (!in_array($state, [1,2], true)) return false;
        return $this->controlled(function () use ($state) {
            if ($state === 1) return $this->stopCharging();
            // Enabling always re-evaluates the selected mode and its constraints.
            $this->resetConfirmedChargeEnd();
            $this->UpdateStatus('external');
            return $this->chargerSnapshot !== null && $this->phaseState() !== 'fault' && $this->ReadPropertyBoolean('ModulAktiv');
        });
    }

    public function SetChargingEnabled(bool $enabled)
    {
        return $this->SetForceState($enabled ? 2 : 1);
    }

    private function extractChargerVariables(array $data): array
    {
        return [
            'psm'      => intval($data['psm']   ?? 0),
            'car'      => intval($data['car']   ?? 0),
            'leistung' => $data['nrg'][11]      ?? 0.0,
            'ampereWB' => $data['amp']          ?? 0,
            'energie'  => $data['wh']           ?? 0,
            'freigabe' => (bool)($data['alw']   ?? false),
            'kabel'    => $data['cbl']          ?? 0,
            'err'      => $data['err']          ?? 0,
            'frcRaw'   => $data['frc']          ?? null,
            'stateRaw' => $data['accessStateV2']?? null,
        ];
    }

    private function syncChargerVariables(array $vars, int $phasen): void
    {
        $this->SetValueAndLogChange(
            'PhasenmodusEinstellung',
            $vars['psm'],
            'Wallbox-Phasen Soll',
            '',
            'debug'
        );

        $this->SetValueAndLogChange(
            'Phasenmodus',
            $phasen,
            'Genutzte Phasen',
            '',
            'debug'
        );

        $accessStateV2 = (int)$vars['frcRaw'];
        $this->SetValueAndLogChange('Status',                $vars['car'],               'Status');
        $this->SetValueAndLogChange('AccessStateV2',         $accessStateV2,             'Wallbox Modus');
        $this->SetValueAndLogChange('Leistung',              $vars['leistung'],          'Aktuelle Ladeleistung (W)',  'W');
        $this->SetValueAndLogChange('Ampere',                $vars['ampereWB'],          'Max. Ladestrom',             'A');
        $this->SetValueAndLogChange('Energie',               $vars['energie'],           'Geladene Energie',           'Wh');
        $this->SetValueAndLogChange('Freigabe',              $vars['freigabe'],          'Ladefreigabe');
        $this->SetValueAndLogChange('Kabelstrom',            $vars['kabel'],             'Kabeltyp');
        $this->SetValueAndLogChange('Fehlercode',            $vars['err'],               'Fehlercode', '', 'warn');
    }

    private function handleChargerUnavailable(): void
    {
        if (in_array($this->phaseState(), ['stopping','confirming'], true)) $this->phaseFault('Wallbox während Phasenwechsel nicht erreichbar');
        $this->stopCharging(false);
        $this->SetNoChargeReason('Wallbox nicht erreichbar; Ladestop nicht bestätigt');
        $this->LogTemplate('debug', 'Wallbox nicht erreichbar – Visualisierung zurückgesetzt');
        $this->UpdateStatusAnzeige();
    }

    // =========================================================================
    // 11. WALLBOX-GRENZEN / AMPERE-VALIDIERUNG
    // =========================================================================

    private function validateAmpereConfiguration(): void
    {
        $configuredMaxAmpere = (int) $this->ReadPropertyInteger('MaxAmpere');
        $wallboxMaxAmpere = $this->getEffectiveWallboxMaxAmpere();

        if ($configuredMaxAmpere > $wallboxMaxAmpere) {
            $this->LogTemplate(
                'warn',
                sprintf(
                    'MaxAmpere (%d A) überschreitet das erkannte Wallbox-Limit (%d A). Es wird intern auf %d A begrenzt.',
                    $configuredMaxAmpere,
                    $wallboxMaxAmpere,
                    $wallboxMaxAmpere
                )
            );
        }
    }

    private function getEffectiveWallboxMaxAmpere(): int
    {
        $cached = json_decode($this->ReadAttributeString('WallboxLimits'),true);
        if (is_array($cached) && ($cached['ip'] ?? '') === trim($this->ReadPropertyString('WallboxIP'))
            && isset($cached['time'],$cached['max']) && $this->now() >= $cached['time'] && $this->now() - $cached['time'] <= 300) return (int)$cached['max'];
        $status = $this->getStatusFromCharger();
        if ($status === false) return 0;
        return min($this->getHardwareMaxAmpereFromStatus($status),$this->getConfiguredWallboxMaxAmpereFromStatus($status));
    }

    private function getHardwareMaxAmpereFromStatus(array $status): int
    {
        $variant = isset($status['var']) ? (int) $status['var'] : 0;

        return ($variant === 22) ? 32 : 16;
    }

    private function getConfiguredWallboxMaxAmpereFromStatus(array $status): int
    {
        if (isset($status['ama'])) {
            $ama = (int) $status['ama'];
            if ($ama >= 6 && $ama <= 32) {
                return $ama;
            }
        }

        return 32;
    }

    private function clampAmpere(int $ampere): int
    {
        $minAmpere = max(6, (int) $this->ReadPropertyInteger('MinAmpere'));
        $maxAmpere = max($minAmpere, (int) $this->ReadPropertyInteger('MaxAmpere'));
        $effectiveMaxAmpere = min($maxAmpere, $this->getEffectiveWallboxMaxAmpere());

        if ($minAmpere > $effectiveMaxAmpere) {
            $this->LogTemplate(
                'warn', 'clampAmpere',
                sprintf(
                    'MinAmpere (%dA) liegt über effectiveMaxAmpere (%dA) und wird begrenzt.',
                    $minAmpere,
                    $effectiveMaxAmpere
                )
            );
        }
        
        if ($minAmpere > $effectiveMaxAmpere) return 0;

        return max($minAmpere, min($ampere, $effectiveMaxAmpere));
    }

    // =========================================================================
    // 12. TIMER / ZEITLOGIK / ZIELZEIT
    // =========================================================================

    private function GetInitialCheckInterval() {
        $val = intval($this->ReadPropertyInteger('InitialCheckInterval'));
        if ($val === 0) return 0;
        if ($val < 5 || $val > 60) $val = 5;
        return $val;
    }

    private function SetTimerNachModusUndAuto()
    {
        if (!@is_int($this->ReadAttributeInteger('MarketPricesTimerInterval'))) {
            $this->WriteAttributeInteger('MarketPricesTimerInterval', 0);
        }
        if (!@is_bool($this->ReadAttributeBoolean('MarketPricesActive'))) {
            $this->WriteAttributeBoolean('MarketPricesActive', false);
        }

        $car        = @$this->GetValue('Status');
        $lastStatus = $this->ReadAttributeInteger('LastTimerStatus');
        if ($car !== $lastStatus) {
            $this->LogTemplate('debug', 'SetTimerNachModusUndAuto', "Status={$car}");
            $this->WriteAttributeInteger('LastTimerStatus', $car);
        }

        $this->SetTimerInterval('PVWM_UpdateStatus', 0);
        $this->SetTimerInterval('PVWM_InitialCheck', 0);

        if (!$this->ReadPropertyBoolean('ModulAktiv')) {
            $this->SetTimerInterval('PVWM_UpdateMarketPrices', 0);
            return;
        }

        $mainInterval    = max(15, min(600, intval($this->ReadPropertyInteger('RefreshInterval'))));
        $initialInterval = $this->GetInitialCheckInterval();

        if ($car === false || $car <= 1) {
            if ($initialInterval > 0) {
                $this->SetTimerInterval('PVWM_InitialCheck', $initialInterval * 1000);
            }
        } else {
            if ($this->ReadPropertyBoolean('QuarterHourEnabled')) $mainInterval = self::QUARTER_POLL_S;
            $this->SetTimerInterval('PVWM_UpdateStatus', $mainInterval * 1000);
        }
    }

    private function SetMarketPriceTimerZurVollenStunde()
    {
        if (!$this->ReadPropertyBoolean('UseMarketPrices') || !$this->ReadPropertyBoolean('ModulAktiv')) {
            $this->SetTimerInterval('PVWM_UpdateMarketPrices', 0);
            $this->WriteAttributeBoolean('MarketPricesActive', false);
            return;
        }

        $this->AktualisiereMarktpreise();

        $now = $this->now();
        $sekBisNaechsteStunde = (60 - date('i', $now)) * 60 - date('s', $now);
        if ($sekBisNaechsteStunde <= 0) $sekBisNaechsteStunde = 3600;

        $this->SetTimerInterval('PVWM_UpdateMarketPrices', $sekBisNaechsteStunde * 1000);
        $this->WriteAttributeBoolean('MarketPricesActive', true);
    }

    private function BerechneVerbleibendeLadezeit(): string
    {
        $socID       = $this->ReadPropertyInteger('CarSOCID');
        $socTargetID = $this->ReadPropertyInteger('CarTargetSOCID');
        if (!$this->validSocValue($socID) || !$this->validSocValue($socTargetID)) {
            return 'n/a';
        }

        $socAktuell = GetValue($socID);
        $socZiel    = GetValue($socTargetID);
        $deltaSoc   = $socZiel - $socAktuell;
        if ($deltaSoc <= 0) {
            return '00h 00min';
        }

        $kapazitaet = $this->ReadPropertyFloat('CarBatteryCapacity');
        if ($kapazitaet <= 0) {
            return 'n/a';
        }

        $leistungW = $this->GetValue('Leistung');
        if ($leistungW <= 0) {
            return '00h 00min';
        }

        $bedarfKwh = ($deltaSoc / 100) * $kapazitaet;
        $hours     = $bedarfKwh / ($leistungW / 1000);

        $h = floor($hours);
        $m = floor(($hours - $h) * 60);

        return sprintf('%02dh %02dmin', $h, $m);
    }

    private function BerechneFertigZeit(string $restTime): string
    {
        if ($restTime === 'n/a' || $restTime === '00h 00min') {
            return 'n/a';
        }
        list($h, $m) = sscanf($restTime, '%dh %dmin');
        $finish = new \DateTime();
        $finish->add(new \DateInterval(sprintf('PT%dH%dM', $h, $m)));
        return $finish->format('H:i');
    }

    private function HandleLadezeitLogging(): void
    {
        $restTime = $this->BerechneVerbleibendeLadezeit();

        $finishTime = '00:00';
        if ($restTime !== 'n/a') {
            $finishTime = $this->BerechneFertigZeit($restTime);
            if ($finishTime === 'n/a') {
                $finishTime = '00:00';
            }
        }

        $chargeString = "{$restTime} –> {$finishTime} Uhr";

        $this->SetValueAndLogChange('ChargeTime', $chargeString, '⏳ Ladezeit/Fertigzeit:');

        if ($restTime === 'n/a') {
            $this->LogStateOnce(
                'remaining_charge_time_not_calculable',
                'warn',
                'Verbleibende Ladezeit nicht berechenbar',
                'fehlende Daten'
            );
        } elseif ($restTime !== '00h 00min') {
            $this->ResetStateLog('remaining_charge_time_not_calculable');

            $this->LogTemplate(
                'debug',
                "⏳ Geschätzte Ladezeit: {$restTime} / ⏰ Voraussichtliche Fertigzeit: {$finishTime} Uhr"
            );
        }
    }

    // =========================================================================
    // 13. STROMPREISE / FORECAST
    // =========================================================================

    private function AktualisiereMarktpreise()
    {
        $this->SetValue('MarketPricesValid', false);
        $this->LogTemplate('debug', 'AktualisiereMarktpreise', 'aufgerufen');

        if (!$this->ReadPropertyBoolean('UseMarketPrices') || !$this->ReadPropertyBoolean('ModulAktiv')) {
            $this->LogTemplate('debug', 'Börsenpreis-Update übersprungen', 'deaktiviert');
            return;
        }

        $provider = $this->ReadPropertyString('MarketPriceProvider');
        $apiUrl = '';
        if ($provider == 'awattar_at') {
            $apiUrl = 'https://api.awattar.at/v1/marketdata';
        } elseif ($provider == 'awattar_de') {
            $apiUrl = 'https://api.awattar.de/v1/marketdata';
        } elseif ($provider == 'custom') {
            $apiUrl = $this->ReadPropertyString('MarketPriceAPI');
        }
        if ($apiUrl == '') {
            $this->LogTemplate('error', 'Keine gültige API-URL', 'Strompreis-Provider');
            return;
        }

        $response = $this->simpleCurlGet($apiUrl);
        if ($response['result'] === false || $response['httpcode'] != 200) {
            $this->LogTemplate(
                'error',
                'Abruf der Börsenpreise fehlgeschlagen',
                "HTTP={$response['httpcode']}, cURL={$response['error']}, URL={$apiUrl}"
            );
            return;
        }
        $json = $response['result'];
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['data']) || !is_array($data['data']) || count($data['data']) === 0) {
            $this->LogTemplate('error', 'Fehlerhafte API-Antwort', "Feld 'data' fehlt");
            return;
        }

        foreach ($data['data'] as $item) {
            if (!is_array($item) || !isset($item['start_timestamp'], $item['end_timestamp'], $item['marketprice'])
                || !is_numeric($item['start_timestamp']) || !is_numeric($item['end_timestamp']) || !is_numeric($item['marketprice'])
                || !is_finite((float)$item['start_timestamp']) || !is_finite((float)$item['end_timestamp']) || !is_finite((float)$item['marketprice'])
                || $item['end_timestamp'] <= $item['start_timestamp']) {
                $this->LogTemplate('error', 'Ungültiger Strompreiseintrag');
                return;
            }
        }
        usort($data['data'], function ($a,$b) { return $a['start_timestamp'] <=> $b['start_timestamp']; });
        $current = null;
        foreach ($data['data'] as $item) {
            if ($item['start_timestamp'] <= $this->now()*1000 && $this->now()*1000 < $item['end_timestamp']) $current=$item;
        }
        if ($current === null) { $this->LogTemplate('warn','Kein aktuelles Strompreisintervall'); return; }
        $preise = array_map(function($item) {
            return [
                'timestamp' => intval($item['start_timestamp'] / 1000),
                'price'     => floatval($item['marketprice'] / 10.0)
            ];
        }, $data['data']);

        $grundpreis   = $this->ReadPropertyFloat('MarketPriceBasePrice');
        $aufschlagPct = $this->ReadPropertyFloat('MarketPriceSurcharge') / 100;
        $steuersatz   = $this->ReadPropertyFloat('MarketPriceTaxRate') / 100;

        $aktuellerNetto = (float)$current['marketprice'] / 10;

        $preisVorAufschlag = $aktuellerNetto + $grundpreis;

        $preisNachAufschlag = $preisVorAufschlag * (1 + $aufschlagPct);

        $preisBrutto = round($preisNachAufschlag * (1 + $steuersatz), 3);

        $this->SetValueAndLogChange('CurrentSpotPrice', $preisBrutto);

        foreach ($preise as &$p) {
            $nettoVor = $p['price'] + $grundpreis;
            $nettoMitAufschlag = $nettoVor * (1 + $aufschlagPct);
            $p['price'] = round($nettoMitAufschlag * (1 + $steuersatz), 3);
        }
        unset($p);

        $this->SetValueAndLogChange('MarketPrices', json_encode($preise));
        $this->SetValue('MarketPricesValid', true);
        $this->LogTemplate('debug', 'MarketPrices gesetzt', substr(json_encode($preise), 0, 100) . '...');

        $this->SetValue('MarketPricesPreview', $this->FormatMarketPricesPreviewHTML(24));

        $this->LogTemplate(
            'ok',
            'Börsenpreise aktualisiert',
            "{$preisBrutto} ct/kWh aktuell, " . count($preise) . ' Preispunkte gespeichert'
        );
    }

    private function FormatMarketPricesPreviewHTML($max = 24)
    {
        $preiseRaw = @$this->GetValue('MarketPrices');
        $preise    = json_decode($preiseRaw, true);
        if (!is_array($preise) || count($preise) === 0) {
            return '<span style="color:#888;">Keine Preisdaten verfügbar.</span>';
        }

        $hourStart = strtotime(date('Y-m-d H:00:00'));
        $future = array_filter($preise, static function($p) use ($hourStart) {
            return ($p['timestamp'] ?? 0) >= $hourStart;
        });
        $slice = array_slice(array_values($future), 0, $max);

        if (count($slice) === 0) {
            return '<span style="color:#888;">Keine zukünftigen Preisdaten verfügbar.</span>';
        }

        $allePreise = array_column($slice, 'price');
        $min        = min($allePreise);
        $maxPrice   = max($allePreise);

        $html = <<<EOT
    <style>
    .pvwm-row {
        display: flex; align-items: center;
        margin: 7px 0 0 0;
    }
    .pvwm-hour {
        width: 28px; min-width: 28px;
        font-weight: 600;
        font-size: 1.07em;
        text-align: right;
        padding-right: 8px;
    }
    .pvwm-bar-wrap {
        flex: 1;
        display: flex; align-items: center;
    }
    .pvwm-bar {
        display: flex; align-items: center; justify-content: left;
        height: 22px;
        border-radius: 7px;
        font-weight: 700;
        font-size: 1.10em;
        box-shadow: 0 1px 2.5px #0002;
        padding-left: 18px;
        letter-spacing: 0.02em;
        min-width: 62px;
        background: #eee;
        transition: width 0.35s;
    }
    </style>
    <div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;max-width:540px;">
    <b style="font-size:1.07em;">Börsenpreis-Vorschau:</b>
    EOT;

        foreach ($slice as $i => $dat) {
            $time = date('H', $dat['timestamp']);
            $price = number_format($dat['price'], 3, ',', '.');
            $percent = ($dat['price'] - $min) / max(0.001, ($maxPrice - $min));

            if ($percent <= 0.5) {
                // #38b000 (grün) bis #ffcc00 (gelb)
                $t = $percent / 0.5;
                $r = intval(56 + (255-56) * $t);
                $g = intval(176 + (204-176) * $t);
                $b = 0;
            } else {
                // #ffcc00 (gelb) bis #ff6a00 (orange)
                $t = ($percent-0.5)/0.5;
                $r = 255;
                $g = intval(204 - (204-106) * $t);
                $b = 0;
            }
            $color = sprintf("#%02x%02x%02x", $r, $g, $b);

            // Balkenbreite von 38% bis 100%
            $barWidth = 38 + intval($percent * 62);

            $html .= "<div class='pvwm-row'>
                <span class='pvwm-hour'>$time</span>
                <span class='pvwm-bar-wrap'>
                    <span class='pvwm-bar' style='background:$color; width:{$barWidth}%;'>{$price} ct</span>
                </span>
            </div>";
        }
        $html .= '</div>';
        return $html;
    }

    // =========================================================================
    // 14. STATUSANZEIGE / HTML / WEBFRONT-DARSTELLUNG
    // =========================================================================

    private function renderStatusHtml(array $d): string
    {
        $html  = '<div style="font-size:15px; line-height:1.75em;">';

        if (!$d['moduleActive']) {
            $html .= '<div style="color:red; font-weight:bold; margin-bottom:6px;">● Modul deaktiviert</div>';
        }

        if ($d['inInitial']) {
            $html .= "🔄 <b>Initial-Check:</b> Aktiv ({$d['initialInt']} s)<br>";
        }

        if ($d['neutralActive']) {
            $t = date('H:i:s', $d['neutralUntil']);
            $html .= "⏸️ <b>Neutralmodus:</b> aktiv bis {$t}<br>";
        }

        $html .= "☀️ <b>Lademodus:</b> {$d['modusText']}<br>";
        if ($this->ReadPropertyBoolean('QuarterHourEnabled')) {
            $html .= '<b>Viertelstunde:</b> ' . $this->ReadPropertyInteger('QuarterHourTargetW') . ' W Ziel · '
                . $this->ReadPropertyInteger('QuarterHourReserveW') . ' W Reserve<br>';
            if ($this->quarterHourInfo !== '') $html .= htmlspecialchars($this->quarterHourInfo) . '<br>';
        }

        $html .= '<div style="height:6px;"></div>';

        $html .= "🚗 <b>Fahrzeug:</b> {$d['statusTxt']}<br>";
        $html .= "🔌 <b>Wallbox:</b> {$d['frcTxt']}<br>";

        $noChargeReason = trim((string)$d['noChargeReason']);
        $carConnected   = stripos($d['statusTxt'], 'kein fahrzeug') === false;

        if ($carConnected && $noChargeReason === 'Kein Fahrzeug verbunden') {
            $noChargeReason = '';
        }

        if ($noChargeReason !== '' && $carConnected) {
            $html .= '<div style="color:#2563eb; font-weight:bold;">ℹ️ <b>Ladehinweis:</b> '
                . htmlspecialchars($noChargeReason)
                . '</div>';
        }

        $html .= '<div style="height:6px;"></div>';

        $html .= "⚡ <b>Wallbox-Phasen:</b> {$d['psmSollTxt']}<br>";
        $html .= "🚘 <b>Fahrzeug-Phasen:</b> {$d['psmIstTxt']}<br>";

        $html .= '<div style="height:6px;"></div>';

        $html .= "🔋 <b>SOC:</b> {$d['socAktuell']} / Ziel: {$d['socZiel']}";

        $html .= '</div>';

        return $html;
    }

    private function UpdateStatusAnzeige(): void
    {
        $data = $this->collectStatusData();
        $html = $this->renderStatusHtml($data);

        $last = $this->ReadAttributeString('LastStatusInfoHTML');
        if ($last !== $html) {
            SetValue($this->GetIDForIdent('StatusInfo'), $html);
            $this->WriteAttributeString('LastStatusInfoHTML', $html);
            $this->LogTemplate('debug', 'Status-Info HTMLBox', 'aktualisiert');
        }
        else {
            $this->LogTemplate('debug', 'Status-Info HTMLBox', 'unverändert');
        }
    }

    private function ResetWallboxVisualisierungKeinFahrzeug()
    {
        $this->WriteAttributeFloat('SmoothedSurplus', 0.0);

        $this->SetValue('Leistung', 0);
        $this->SetValue('Freigabe', false);
        $this->SetValue('AccessStateV2', 1);
        $this->SetValue('Status', 1);
        $this->SetTimerNachModusUndAuto();
    }

    private function SetValueAndLogChange($ident, $newValue, $caption = '', $unit = '', $level = 'info')
    {
        $varID = @$this->GetIDForIdent($ident);
        if ($varID === false || $varID === 0) {
            $this->LogTemplate('warn', 'Variable nicht gefunden', "Ident={$ident}");
            return;
        }

        try {
            $oldValue = GetValue($varID);
        } catch (Exception $e) {
            $oldValue = null;
        }

        if (is_string($oldValue) || is_string($newValue)) {
            if ((string)$oldValue === (string)$newValue) return;
        } else {
            if (round(floatval($oldValue), 2) == round(floatval($newValue), 2)) return;
        }

        $formatValue = function($value) use ($varID) {
            $varInfo = @IPS_GetVariable($varID);
            if (!$varInfo) return strval($value);
            $profile = $varInfo['VariableCustomProfile'] ?: $varInfo['VariableProfile'];

            switch ($profile) {
                case 'PVWM.CarStatus':
                    $map = [
                        0 => 'Unbekannt/Firmwarefehler',
                        1 => 'Bereit, kein Fahrzeug',
                        2 => 'Fahrzeug lädt',
                        3 => 'Fahrzeug verbunden / Bereit zum Laden',
                        4 => 'Ladung beendet, Fahrzeug noch verbunden',
                        5 => 'Fehler'
                    ];
                    return $map[intval($value)] ?? $value;

                case 'PVWM.PSM':
                    $map = [0 => 'Auto', 1 => '1-phasig', 2 => '3-phasig'];
                    return $map[intval($value)] ?? $value;

                case 'PVWM.ALW':
                    return ($value ? 'Laden freigegeben' : 'Nicht freigegeben');

                case 'PVWM.AccessStateV2':
                    $map = [
                        0 => 'Neutral (Wallbox entscheidet)',
                        1 => 'Nicht Laden (gesperrt)',
                        2 => 'Laden (erzwungen)'
                    ];
                    return $map[intval($value)] ?? $value;

                case 'PVWM.ErrorCode':
                    $map = [
                        0 => 'Kein Fehler', 1 => 'FI AC', 2 => 'FI DC', 3 => 'Phasenfehler', 4 => 'Überspannung',
                        5 => 'Überstrom', 6 => 'Diodenfehler', 7 => 'PP ungültig', 8 => 'GND ungültig', 9 => 'Schütz hängt',
                        10 => 'Schütz fehlt', 11 => 'FI unbekannt', 12 => 'Unbekannter Fehler', 13 => 'Übertemperatur',
                        14 => 'Keine Kommunikation', 15 => 'Verriegelung klemmt offen', 16 => 'Verriegelung klemmt verriegelt',
                        20 => 'Reserviert 20', 21 => 'Reserviert 21', 22 => 'Reserviert 22', 23 => 'Reserviert 23', 24 => 'Reserviert 24'
                    ];
                    return $map[intval($value)] ?? $value;

                case 'PVWM.Ampere':
                case 'PVWM.AmpereCable':
                    return number_format($value, 0, ',', '.') . ' A';

                case 'PVWM.Watt':
                case 'PVWM.W':
                    return number_format($value, 0, ',', '.') . ' W';

                case 'PVWM.Wh':
                    return number_format($value, 0, ',', '.') . ' Wh';

                case 'PVWM.Percent':
                    return number_format($value, 0, ',', '.') . ' %';

                case 'PVWM.CentPerKWh':
                    return number_format($value, 3, ',', '.') . ' ct/kWh';

                default:
                    if (is_bool($value)) return $value ? 'ja' : 'nein';
                    if (is_numeric($value)) return number_format($value, 0, ',', '.');
                    return strval($value);
            }
        };

        $oldText = $formatValue($oldValue);
        $newText = $formatValue($newValue);

        if ($caption) {
            $msg = "$caption geändert: $oldText → $newText";
        } else {
            $msg = "Wert geändert: $oldText → $newText";
        }

        $debugOnlyIdents = [
            'Leistung',
            'Energie',
            'Ampere',
            'PV_Ueberschuss',
            'PV_Ueberschuss_A',
            'Hausverbrauch_W',
            'Hausverbrauch_abz_Wallbox',
            'ChargeTime',
            'CurrentSpotPrice',
            'CheapestHoursInfo',
            'MarketPriceInfo'
        ];

        if (in_array($ident, $debugOnlyIdents, true)) {
            $level = 'debug';
        }

        SetValue($varID, $newValue);

        $this->LogTemplate($level, $msg);
    }

    // =========================================================================
    // 15. MODUS-MAPPING / LABELS / STATUS-HILFEN
    // =========================================================================

    private function getCurrentModeSelection(): int
    {
        return intval($this->GetValue('LademodusAuswahl'));
    }

    private function mapSelectionToMode(int $selection): string
    {
        switch ($selection) {
            case self::MODE_PV2CAR:
                return 'pv2car';
            case self::MODE_MANUELL:
                return 'manuell';
            case self::MODE_HYBRID:
                return 'hybrid';
            case self::MODE_PVONLY:
            default:
                return 'pvonly';
        }
    }

    private function mapModeToSelection(string $mode): int
    {
        switch ($mode) {
            case 'pv2car':
                return self::MODE_PV2CAR;
            case 'manuell':
                return self::MODE_MANUELL;
            case 'hybrid':
                return self::MODE_HYBRID;
            case 'pvonly':
            default:
                return self::MODE_PVONLY;
        }
    }

    private function getCurrentModeKey(): string
    {
        return $this->mapSelectionToMode($this->getCurrentModeSelection());
    }

    private function getModeSelectionLabel(int $mode): string
    {
        switch ($mode) {
            case self::MODE_KEEP_CURRENT:
                return 'Beibehalten';
            case self::MODE_PVONLY:
                return 'Nur PV';
            case self::MODE_PV2CAR:
                return 'PV-Anteil';
            case self::MODE_MANUELL:
                return 'Manuell';
            case self::MODE_HYBRID:
                return 'Hybrid-Laden';
            default:
                return 'Unbekannt';
        }
    }

    private function SetNoChargeReason(string $reason): void
    {
        $this->WriteAttributeString('LastNoChargeReason', $reason);
    }

    private function ClearNoChargeReason(): void
    {
        $this->WriteAttributeString('LastNoChargeReason', '');
    }

    private function GetNoChargeReason(): string
    {
        return $this->ReadAttributeString('LastNoChargeReason');
    }

    // Learn only from sustained charging in 3P mode; never carry a fixed vehicle limit.
    private function observeVehiclePhases(array $data, string $ip): void
    {
        $count = $this->determinePhases($data);
        if ($data['car'] !== 2 || !$data['alw'] || $data['psm'] !== 2 || $data['err'] !== 0 || $count === 0) {
            $this->WriteAttributeString('VehiclePhaseObservation', '{}');
            return;
        }
        // Low-current ramp-up and tapering are not reliable evidence of vehicle capability.
        foreach ([4,5,6] as $index) {
            $current = abs((float)$data['nrg'][$index]);
            if ($current > 0.2 && $current < max(1.5, $data['amp'] * 0.7)) {
                $this->WriteAttributeString('VehiclePhaseObservation', '{}');
                return;
            }
        }
        $previous = json_decode($this->ReadAttributeString('VehiclePhaseObservation'), true) ?: [];
        $now = $this->now();
        $maxGap = max(15, $this->ReadPropertyInteger('RefreshInterval')) * 2 + 5;
        if (($previous['ip'] ?? '') !== $ip || ($previous['count'] ?? 0) !== $count
            || $now - ($previous['time'] ?? 0) > $maxGap || $now < ($previous['time'] ?? 0)) {
            $previous = ['ip'=>$ip, 'count'=>$count, 'samples'=>1, 'time'=>$now];
        } elseif ($now - $previous['time'] >= 2) {
            $previous['samples'] = min(3, $previous['samples'] + 1);
            $previous['time'] = $now;
        }
        $this->WriteAttributeString('VehiclePhaseObservation', json_encode($previous));
    }

    private function vehiclePhaseCount(int $wallboxPhases): int
    {
        if ($wallboxPhases !== 3) return 1;
        $observed = json_decode($this->ReadAttributeString('VehiclePhaseObservation'), true) ?: [];
        return ($observed['samples'] ?? 0) >= 3 ? (int)$observed['count'] : 3;
    }

    private function phaseModeToPhaseCount(int $phaseMode): int
    {
        return ($phaseMode === self::PHASE_MODE_3P) ? 3 : 1;
    }

    // =========================================================================
    // 16. LOGGING / ALLGEMEINE HILFSFUNKTIONEN
    // =========================================================================

    private function LogStateOnce(string $key, string $type, string $short, string $detail = ''): void
    {
        $states = json_decode($this->ReadAttributeString('LoggedStates'), true);

        if (!is_array($states)) {
            $states = [];
        }

        if (isset($states[$key])) {
            return;
        }

        $states[$key] = true;
        $this->WriteAttributeString('LoggedStates', json_encode($states));

        $this->LogTemplate($type, $short, $detail);
    }

    private function ResetStateLog(string $key): void
    {
        $states = json_decode($this->ReadAttributeString('LoggedStates'), true);

        if (!is_array($states)) {
            return;
        }

        if (isset($states[$key])) {
            unset($states[$key]);
            $this->WriteAttributeString('LoggedStates', json_encode($states));
        }
    }

    private function LogTemplate(string $type, string $short, string $detail = ''): void
    {
        $debugActive = $this->ReadPropertyBoolean('DebugLogging');

        if ($type === 'debug' && !$debugActive) {
            return;
        }

        $emojis = [
            'info'  => 'ℹ️',
            'warn'  => '⚠️',
            'error' => '❌',
            'ok'    => '✅',
            'debug' => '🐞',
            'start' => '🚀',
            'stop'  => '⏹️'
        ];

        $icon = $emojis[$type] ?? 'ℹ️';

        $msg = trim($icon . ' ' . $short);

        if ($detail !== '') {
            $msg .= ' | ' . $detail;
        }

        // normales Log (wie bisher)
        IPS_LogMessage('[PVWM]', $msg);

        // NEU: Debug-Fenster
        if ($debugActive) {
            $this->SendDebug($type . ' | ' . $short, $detail !== '' ? $detail : '-', 0);
        }
    }
    
}
