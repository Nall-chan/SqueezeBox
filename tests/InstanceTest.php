<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Anlegen der Instanzen aller Module im Stub-Kernel.
 */
class InstanceTest extends ModuleTestCase
{
    /**
     * Splitter und Batterie registrieren Timer; die Stubs verlangen dafür getTime() im Modul.
     * Diese Module werden daher nur über ihre Lib-Klassen getestet.
     */
    public function testCreateModules(): void
    {
        foreach ([self::DiscoveryID, self::ConfiguratorID, self::SplitterID, self::DeviceID, self::AlarmID, self::BatteryID, self::PlaylistID] as $ModuleID) {
            $iid = $this->createInstance($ModuleID);
            $this->assertTrue(IPS_InstanceExists($iid), $ModuleID);
        }
        $this->assertSame([], $this->Errors);
    }

    public function testDeviceWithAddress(): void
    {
        $iid = $this->createInstance(self::DeviceID, ['Address' => self::PlayerAddress]);
        $this->assertArrayHasKey('Volume', $this->values($iid));
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($iid)['InstanceStatus']);
    }

    public function testAlarmWithAddress(): void
    {
        $iid = $this->createInstance(self::AlarmID, ['Address' => self::PlayerAddress]);
        $this->assertArrayHasKey('EnableAll', $this->values($iid));
    }

    /** Idents der Wecker-Variablen werden in Präfix und Index zerlegt. */
    public function testAlarmSplitIdent(): void
    {
        $iid = $this->createInstance(self::AlarmID, ['Address' => self::PlayerAddress]);
        $Split = new ReflectionMethod(IPS\InstanceManager::getInstanceInterface($iid), 'SplitAlarmIdent');
        $Module = IPS\InstanceManager::getInstanceInterface($iid);
        foreach ([\SqueezeBox\Alarm\Variables::AlarmPlaylistName, \SqueezeBox\Alarm\Variables::AlarmRepeat, \SqueezeBox\Alarm\Variables::AlarmShuffle, \SqueezeBox\Alarm\Variables::AlarmState, \SqueezeBox\Alarm\Variables::AlarmVolume] as $Prefix) {
            foreach ([0, 5, 9] as $Index) {
                $this->assertSame([$Prefix, $Index], $Split->invoke($Module, $Prefix . $Index));
            }
        }
        foreach (['AlarmRepeat', 'AlarmRepeat10', 'AlarmRepeatX', 'XAlarmRepeat1', 'Timeout', ''] as $Invalid) {
            $this->assertNull($Split->invoke($Module, $Invalid), $Invalid);
        }
    }

    /** RequestState: ungültige und vom LMS nicht unterstützte Idents werden gemeldet. */
    public function testAlarmRequestStateIdents(): void
    {
        $iid = $this->createInstance(self::AlarmID, ['Address' => self::PlayerAddress]);
        $this->assertFalse($this->call($iid, 'RequestState', 'Unbekannt'));
        $this->assertFalse($this->call($iid, 'RequestState', 'AlarmShuffle3'));
        $this->assertFalse($this->call($iid, 'RequestState', 'AlarmState0'));
        $this->assertCount(3, $this->Errors);
    }
}
