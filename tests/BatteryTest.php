<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Tests der Batterie-Instanz ohne Gerät.
 *
 * Geprüft werden Status, Statusvariablen und Meldungen. Die SSH-Abfrage selbst braucht eine Squeezebox Radio
 * und wird hier nicht ausgelöst (keine Konfiguration mit Adresse, aktivem Abruf und gültigem Intervall).
 */
class BatteryTest extends ModuleTestCase
{
    /** Adresse aus dem Dokumentationsnetz, wird in keinem Test angesprochen. */
    private const Address = '192.0.2.10';

    public function testVariablesExist(): void
    {
        $iid = $this->createInstance(self::BatteryID);
        $Values = $this->values($iid);
        foreach (['State', 'WallVoltage', 'SysVoltage', 'ChargeState', 'BatteryCapacity', 'BatteryLevel', 'BatteryTemperature', 'BatteryVoltage', 'BatteryVMon1', 'BatteryVMon2'] as $Ident) {
            $this->assertArrayHasKey($Ident, $Values, $Ident);
        }
        $this->assertNoPhpErrors();
    }

    public function testWithoutAddressIsInactive(): void
    {
        $iid = $this->createInstance(self::BatteryID);
        $this->assertSame(IS_INACTIVE, $this->instanceStatus($iid));
        // Ohne Adresse gibt es nichts abzufragen, das ist kein Fehler.
        $this->assertTrue($this->call($iid, 'RequestState'));
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testNotActiveIsInactive(): void
    {
        $iid = $this->createInstance(self::BatteryID, ['Address' => self::Address, 'Active' => false]);
        $this->assertSame(IS_INACTIVE, $this->instanceStatus($iid));
        $this->assertNoPhpErrors();
    }

    public function testRequestStateReportsInactive(): void
    {
        $iid = $this->createInstance(self::BatteryID, ['Address' => self::Address, 'Active' => false]);
        $this->assertFalse($this->call($iid, 'RequestState'));
        $this->assertSame(['Instance inactive.'], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Der Timer ruft RequestAction auf; bei inaktiver Instanz bleibt er still. */
    public function testTimerIsSilentWhenInactive(): void
    {
        $iid = $this->createInstance(self::BatteryID, ['Address' => self::Address, 'Active' => false]);
        $this->call($iid, 'RequestAction', 'RequestState', 0);
        $this->assertSame([], $this->Errors);
        $this->assertSame(IS_INACTIVE, $this->instanceStatus($iid));
    }

    public function testIntervalTooSmall(): void
    {
        $iid = $this->createInstance(self::BatteryID, ['Address' => self::Address, 'Interval' => 10]);
        $this->assertSame(203, $this->instanceStatus($iid));
        $this->assertNoPhpErrors();
    }

    public function testIntervalZeroIsInactive(): void
    {
        $iid = $this->createInstance(self::BatteryID, ['Address' => self::Address, 'Interval' => 0]);
        $this->assertSame(IS_INACTIVE, $this->instanceStatus($iid));
        $this->assertNoPhpErrors();
    }

    public function testUnknownIdentIsReported(): void
    {
        $iid = $this->createInstance(self::BatteryID);
        $this->call($iid, 'RequestAction', 'Unknown', 0);
        $this->assertSame(['Invalid Ident'], $this->Errors);
    }

    private function instanceStatus(int $iid): int
    {
        return IPS_GetInstance($iid)['InstanceStatus'];
    }
}
