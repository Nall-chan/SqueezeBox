<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Eine fehlgeschlagene Bedienaktion nennt immer ihren Grund: Ohne Verbindung zum LMS meldet jede Aktion
 * genau einen Fehler per echo. Die frühere Auffangmeldung „Error on Execute Action“ gibt es nicht mehr.
 */
class ActionMessageTest extends ModuleTestCase
{
    /** Player: alle bedienbaren Statusvariablen, auch die optionalen. */
    public function testDeviceActionsReportWithoutConnection(): void
    {
        $iid = $this->createInstance(self::DeviceID, [
            'Address'           => self::PlayerAddress,
            'enableBass'        => true,
            'enableTreble'      => true,
            'enablePitch'       => true,
            'enableRandomplay'  => true,
            'enablePreset'      => true,
            'enableSleepTimer'  => true,
            'showSyncControl'   => true,
            'showTilePlaylist'  => true
        ]);
        // Sync 0 hebt die Synchronisierung auf; eine Instanz-ID als Wert würde im Stub-Kernel eine Ausnahme auslösen.
        $this->assertActionsReport($iid, ['TilePlaylist' => json_encode(['current' => 0, 'entries' => []]), 'Sync' => 0]);
    }

    /** Wecker: die Einstellungen ohne einzelne Wecker. */
    public function testAlarmActionsReportWithoutConnection(): void
    {
        $iid = $this->createInstance(self::AlarmID, ['Address' => self::PlayerAddress]);
        $this->assertActionsReport($iid, []);
    }

    /** Ein unbekannter Ident wird gemeldet. */
    public function testUnknownIdentReports(): void
    {
        foreach ([self::DeviceID, self::AlarmID] as $ModuleID) {
            $iid = $this->createInstance($ModuleID, ['Address' => self::PlayerAddress]);
            $this->call($iid, 'RequestAction', 'DoesNotExist', 1);
            $this->assertSame(1, substr_count($this->Output, PHP_EOL), $ModuleID . ': ' . $this->Output);
        }
        $this->assertNoPhpErrors();
    }

    /**
     * Löst die Aktion jeder bedienbaren Statusvariable aus und erwartet genau eine Meldung.
     *
     * @param int   $InstanceID Die Instanz ohne Verbindung.
     * @param array $Values     Ident → Wert für Variablen, die einen besonderen Wert brauchen.
     */
    private function assertActionsReport(int $InstanceID, array $Values): void
    {
        $Tested = 0;
        foreach (IPS_GetChildrenIDs($InstanceID) as $ChildID) {
            $Object = IPS_GetObject($ChildID);
            if (($Object['ObjectType'] != OBJECTTYPE_VARIABLE) || (IPS_GetVariable($ChildID)['VariableAction'] == 0)) {
                continue;
            }
            $Ident = $Object['ObjectIdent'];
            $Value = $Values[$Ident] ?? match (IPS_GetVariable($ChildID)['VariableType']) {
                VARIABLETYPE_BOOLEAN => true,
                VARIABLETYPE_INTEGER => 1,
                VARIABLETYPE_FLOAT   => 1.0,
                default              => ''
            };
            $this->call($InstanceID, 'RequestAction', $Ident, $Value);
            $this->assertSame(1, substr_count($this->Output, PHP_EOL), $Ident . ': ' . var_export($this->Output, true));
            $Tested++;
        }
        $this->assertGreaterThan(4, $Tested);
        $this->assertNoPhpErrors();
    }
}
