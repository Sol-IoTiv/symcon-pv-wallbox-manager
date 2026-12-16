<?php

/** Fixed Symcon-time buckets. Only the EV setpoint is adjustable. */
trait QuarterHourLimit
{
    private const QUARTER_POLL_S = 5;
    private const QUARTER_MAX_AGE_S = 10;
    private const QUARTER_DOWN_S = 60;
    private const QUARTER_UP_S = 180;
    private $quarterHourInfo = '';
    private $quarterSustainableW = 0.0;
    private $quarterBridgeW = 0.0;

    private function quarterReading(int $id, string $label, int $now, bool $counter): array
    {
        if ($id <= 0 || !IPS_VariableExists($id)) throw new RuntimeException($label . ' fehlt');
        $meta = IPS_GetVariable($id);
        $raw = GetValue($id);
        $stamp = (int)($meta['VariableUpdated'] ?? 0);
        if (!in_array($meta['VariableType'] ?? null, $counter ? [1,2] : [1,2,3], true)
            || !is_numeric($raw) || !is_finite((float)$raw) || ($counter && (float)$raw < 0)) {
            throw new RuntimeException($label . ' ungültig');
        }
        if ($stamp > $now || $now - $stamp > self::QUARTER_MAX_AGE_S) {
            throw new RuntimeException($label . ' veraltet oder Zeitstempel ungültig');
        }
        return [(float)$raw, $stamp];
    }

    private function quarterImportWh(int $id, int $start, float $current): float
    {
        $state = json_decode($this->ReadAttributeString('QuarterHourState'), true) ?: [];
        if (($state['start'] ?? null) !== $start || ($state['id'] ?? null) !== $id) {
            $archive = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}')[0] ?? 0;
            if (!$archive || !AC_GetLoggingStatus($archive, $id) || AC_GetAggregationType($archive, $id) !== 1) {
                throw new RuntimeException('Bezugszähler muss als Zähler archiviert werden');
            }
            // A delta stamped exactly at :00/:15/:30/:45 belongs to the new bucket.
            // Unchanged readings during export may have no recent archive row.
            $row = AC_GetLoggedValues($archive, $id, 0, $start - 1, 1)[0] ?? null;
            if (!$row || ($row['TimeStamp'] ?? 0) <= 0 || $row['TimeStamp'] >= $start
                || !is_numeric($row['Value'] ?? null) || !is_finite((float)$row['Value']) || $row['Value'] < 0) {
                throw new RuntimeException('Zählerstand vor Fensterbeginn fehlt');
            }
            $state = ['id'=>$id, 'start'=>$start, 'base'=>(float)$row['Value'], 'last'=>(float)$row['Value']];
        }
        if ($current < $state['last'] || !empty($state['reset'])) {
            $state['reset'] = true;
            $this->WriteAttributeString('QuarterHourState', json_encode($state));
            throw new RuntimeException('Zählerrückgang – Pause bis zur nächsten Viertelstunde');
        }
        $state['last'] = $current;
        $this->WriteAttributeString('QuarterHourState', json_encode($state));
        return $current - $state['base'];
    }

    private function quarterHourBudget(float $evWatts): ?float
    {
        $this->quarterSustainableW = $this->quarterBridgeW = 0.0;
        try {
            $target = $this->ReadPropertyInteger('QuarterHourTargetW');
            $reserve = $this->ReadPropertyInteger('QuarterHourReserveW');
            if ($target > 100000 || $reserve < 0 || $target <= $reserve) {
                throw new RuntimeException('Ziel muss größer als die Reserve sein und darf höchstens 100.000 W betragen');
            }
            $now = $this->now();
            $start = $now - $now % 900;
            $end = $start + 900;
            $counter = $this->ReadPropertyInteger('QuarterHourImportWhID');
            $meter = $this->ReadPropertyInteger('QuarterHourGridWID');
            if ($meter > 0 && $meter === $counter) throw new RuntimeException('Getrennte Werte für Wh und W wählen');
            [$wh, $stamp] = $this->quarterReading($counter, 'Bezugszähler', $now, true);
            [$grid, $sample] = $this->quarterReading($meter, 'Netzleistung', $now, false);
            $this->gridSampleTime = min($this->gridSampleTime ?? $sample, $sample);
            $used = $this->quarterImportWh($counter, $start, $wh);
            $effective = $target - $reserve;
            $remaining = max(0.0, $effective / 4 - $used);
            // Do not turn the age of a delayed measurement into extra headroom.
            $allowed = $remaining * 3600 / ($end - max($start, $stamp));
            if ($end - $now <= self::QUARTER_POLL_S) $allowed = min($allowed, $effective);
            // Grid includes the actual (not requested) EV draw. Export helps now,
            // but never subtracts energy from the cumulative import register.
            $budget = $remaining > 0 ? max(0.0, $allowed - ($grid - $evWatts)) : 0.0;
            // A surplus near the end of one window does not justify changing
            // phases for the next. Keep the existing reserve in both budgets.
            $this->quarterSustainableW = $effective - ($grid - $evWatts);
            $elapsed = max(0, $stamp - $start);
            $savedWs = $elapsed * $effective - $used * 3600;
            $horizon = self::QUARTER_DOWN_S + self::QUARTER_POLL_S + ($now - $stamp);
            if ($savedWs > 0 && $budget > 0 && $end - $now >= $horizon) {
                $this->quarterBridgeW = $this->quarterSustainableW + $savedWs / $horizon;
            }
            $this->quarterHourInfo = sprintf('%s–%s · %.0f Wh bezogen · %.0f Wh übrig · bis %.0f W fürs Auto vor weiteren Grenzen',
                date('H:i', $start), date('H:i', $end), $used, $remaining, floor($budget));
            return $budget;
        } catch (Throwable $e) {
            $reason = $e instanceof RuntimeException ? $e->getMessage() : 'Zähler oder Archiv nicht lesbar';
            $this->SetNoChargeReason('Viertelstunde: ' . $reason);
            return null;
        }
    }
}
