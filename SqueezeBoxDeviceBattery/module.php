<?php

declare(strict_types=1);

/**
 * @package       Squeezebox
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.20
 *
 */
require_once __DIR__ . '/../libs/LibraryConsts.php';
require_once __DIR__ . '/../libs/DebugHelper.php';
eval('declare(strict_types=1);namespace SqueezeboxBattery {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableHelper.php') . '}');
eval('declare(strict_types=1);namespace SqueezeboxBattery {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableProfileHelper.php') . '}');

$AutoLoader = new AutoLoaderSqueezeboxBatteryPHPSecLib();
$AutoLoader->register();

/**
 * Lädt die Klassen von phpseclib 2 aus libs/phpseclib. Andere Klassen werden nicht angefasst.
 */
class AutoLoaderSqueezeboxBatteryPHPSecLib
{
    public function register(): void
    {
        spl_autoload_register([$this, 'loadClass']);
    }

    public function loadClass(string $className): void
    {
        if (!str_starts_with($className, 'phpseclib\\')) {
            return;
        }
        $LibPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'libs' . DIRECTORY_SEPARATOR . 'phpseclib' . DIRECTORY_SEPARATOR;
        $file = $LibPath . str_replace('\\', DIRECTORY_SEPARATOR, $className) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
}

/**
 * SqueezeboxBattery Klasse für die Stromversorgung einer SqueezeBox als Instanz in IPS.
 * Erweitert IPSModule.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       4.20
 *
 * @method bool SendDebug(string $Message, mixed $Data, int $Format)
 * @method void UnregisterProfile(string $Name)
 * @method void SetValueBoolean(string $Ident, bool $value)
 * @method void SetValueFloat(string $Ident, float $value)
 * @method void SetValueInteger(string $Ident, int $value)
 * @method void SetValueString(string $Ident, string $value)
 * @method bool IORequestAction(string $Ident, mixed $Value)
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 * @method int IORegisterParent()
 */
class SqueezeboxBattery extends IPSModuleStrict
{
    use \SqueezeBox\DebugHelper;
    use \SqueezeboxBattery\VariableProfileHelper;
    use \SqueezeboxBattery\VariableHelper;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->SetReceiveDataFilter('.*"Address":"NOTHING".*');
        $this->RegisterPropertyBoolean(\SqueezeBox\Battery\Property::Active, true);
        $this->RegisterPropertyString(\SqueezeBox\Battery\Property::Address, '');
        $this->RegisterPropertyInteger(\SqueezeBox\Battery\Property::Interval, 30);
        $this->RegisterPropertyString(\SqueezeBox\Battery\Property::Password, '1234');
        $this->RegisterTimer(\SqueezeBox\Battery\Timer::RequestState, 0, 'IPS_RequestAction($_IPS["TARGET"], "RequestState", 0);');
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->SetReceiveDataFilter('.*"Address":"NOTHING".*');
        //Never delete this line!
        parent::ApplyChanges();
        //Status-Variablen anlegen
        $this->RegisterVariableInteger(
            \SqueezeBox\Battery\Variables::State,
            $this->Translate('State'),
            [
                \SqueezeBox\Presentation::Icon                => 'plug',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Digits        => 0,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => '',
                \SqueezeBox\Presentation\Value::IntervalsUsed => true,
                \SqueezeBox\Presentation\Value::Intervals     => json_encode([
                    [
                        \SqueezeBox\Presentation\Value::IntervalMinValue => 0,
                        \SqueezeBox\Presentation\Value::IntervalMaxValue => 2,
                        \SqueezeBox\Presentation\Value::ConstantActive   => true,
                        \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('offline'),
                        \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                        \SqueezeBox\Presentation\Value::IconActive       => true,
                        \SqueezeBox\Presentation\Value::Icon             => 'plug-circle-minus',
                        \SqueezeBox\Presentation\Value::PrefixActive     => false,
                        \SqueezeBox\Presentation\Value::PrefixValue      => '',
                        \SqueezeBox\Presentation\Value::SuffixActive     => false,
                        \SqueezeBox\Presentation\Value::SuffixValue      => '',
                        \SqueezeBox\Presentation\Value::DigitsActive     => false,
                        \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                        \SqueezeBox\Presentation\Value::ColorActive      => false,
                        \SqueezeBox\Presentation\Value::Color            => -1
                    ],
                    [
                        \SqueezeBox\Presentation\Value::IntervalMinValue => 3,
                        \SqueezeBox\Presentation\Value::IntervalMaxValue => 4,
                        \SqueezeBox\Presentation\Value::ConstantActive   => true,
                        \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('on main'),
                        \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                        \SqueezeBox\Presentation\Value::IconActive       => true,
                        \SqueezeBox\Presentation\Value::Icon             => 'plug-circle-bolt',
                        \SqueezeBox\Presentation\Value::PrefixActive     => false,
                        \SqueezeBox\Presentation\Value::PrefixValue      => '',
                        \SqueezeBox\Presentation\Value::SuffixActive     => false,
                        \SqueezeBox\Presentation\Value::SuffixValue      => '',
                        \SqueezeBox\Presentation\Value::DigitsActive     => false,
                        \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                        \SqueezeBox\Presentation\Value::ColorActive      => false,
                        \SqueezeBox\Presentation\Value::Color            => -1
                    ],
                    [
                        \SqueezeBox\Presentation\Value::IntervalMinValue => 5,
                        \SqueezeBox\Presentation\Value::IntervalMaxValue => 6,
                        \SqueezeBox\Presentation\Value::ConstantActive   => true,
                        \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('on battery'),
                        \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                        \SqueezeBox\Presentation\Value::IconActive       => true,
                        \SqueezeBox\Presentation\Value::Icon             => 'battery-full',
                        \SqueezeBox\Presentation\Value::PrefixActive     => false,
                        \SqueezeBox\Presentation\Value::PrefixValue      => '',
                        \SqueezeBox\Presentation\Value::SuffixActive     => false,
                        \SqueezeBox\Presentation\Value::SuffixValue      => '',
                        \SqueezeBox\Presentation\Value::DigitsActive     => false,
                        \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                        \SqueezeBox\Presentation\Value::ColorActive      => false,
                        \SqueezeBox\Presentation\Value::Color            => -1
                    ],
                    [
                        \SqueezeBox\Presentation\Value::IntervalMinValue => 7,
                        \SqueezeBox\Presentation\Value::IntervalMaxValue => 7,
                        \SqueezeBox\Presentation\Value::ConstantActive   => true,
                        \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('on main and battery'),
                        \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                        \SqueezeBox\Presentation\Value::IconActive       => true,
                        \SqueezeBox\Presentation\Value::Icon             => 'charging-station',
                        \SqueezeBox\Presentation\Value::PrefixActive     => false,
                        \SqueezeBox\Presentation\Value::PrefixValue      => '',
                        \SqueezeBox\Presentation\Value::SuffixActive     => false,
                        \SqueezeBox\Presentation\Value::SuffixValue      => '',
                        \SqueezeBox\Presentation\Value::DigitsActive     => false,
                        \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                        \SqueezeBox\Presentation\Value::ColorActive      => false,
                        \SqueezeBox\Presentation\Value::Color            => -1
                    ]
                ])
            ],
            1
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::SysVoltage,
            $this->Translate('Device voltage'),
            [
                \SqueezeBox\Presentation::Icon                => 'Electricity',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 0,
                \SqueezeBox\Presentation\Value::Digits        => 1,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' V',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            2
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::WallVoltage,
            $this->Translate('Line voltage'),
            [
                \SqueezeBox\Presentation::Icon                => 'Electricity',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 0,
                \SqueezeBox\Presentation\Value::Digits        => 1,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' V',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            3
        );
        $this->RegisterVariableInteger(
            \SqueezeBox\Battery\Variables::ChargeState,
            $this->Translate('Charge state'),
            [
                \SqueezeBox\Presentation::Icon                => 'Battery',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 1,
                \SqueezeBox\Presentation\Value::Max           => 35,
                \SqueezeBox\Presentation\Value::Digits        => 0,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => '',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0,
                \SqueezeBox\Presentation\Value::IntervalsUsed => true,
                \SqueezeBox\Presentation\Value::Intervals     => json_encode(
                    [
                        [
                            \SqueezeBox\Presentation\Value::IntervalMinValue => 1,
                            \SqueezeBox\Presentation\Value::IntervalMaxValue => 1,
                            \SqueezeBox\Presentation\Value::ConstantActive   => true,
                            \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('not installed'),
                            \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                            \SqueezeBox\Presentation\Value::IconActive       => true,
                            \SqueezeBox\Presentation\Value::Icon             => 'xmark',
                            \SqueezeBox\Presentation\Value::PrefixActive     => false,
                            \SqueezeBox\Presentation\Value::PrefixValue      => '',
                            \SqueezeBox\Presentation\Value::SuffixActive     => false,
                            \SqueezeBox\Presentation\Value::SuffixValue      => '',
                            \SqueezeBox\Presentation\Value::DigitsActive     => false,
                            \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                            \SqueezeBox\Presentation\Value::ColorActive      => false,
                            \SqueezeBox\Presentation\Value::Color            => -1
                        ],
                        [
                            \SqueezeBox\Presentation\Value::IntervalMinValue => 2,
                            \SqueezeBox\Presentation\Value::IntervalMaxValue => 2,
                            \SqueezeBox\Presentation\Value::ConstantActive   => true,
                            \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('standby'),
                            \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                            \SqueezeBox\Presentation\Value::IconActive       => true,
                            \SqueezeBox\Presentation\Value::Icon             => 'battery-full',
                            \SqueezeBox\Presentation\Value::PrefixActive     => false,
                            \SqueezeBox\Presentation\Value::PrefixValue      => '',
                            \SqueezeBox\Presentation\Value::SuffixActive     => false,
                            \SqueezeBox\Presentation\Value::SuffixValue      => '',
                            \SqueezeBox\Presentation\Value::DigitsActive     => false,
                            \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                            \SqueezeBox\Presentation\Value::ColorActive      => false,
                            \SqueezeBox\Presentation\Value::Color            => -1
                        ],
                        [
                            \SqueezeBox\Presentation\Value::IntervalMinValue => 3,
                            \SqueezeBox\Presentation\Value::IntervalMaxValue => 7,
                            \SqueezeBox\Presentation\Value::ConstantActive   => true,
                            \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('discharging'),
                            \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                            \SqueezeBox\Presentation\Value::IconActive       => true,
                            \SqueezeBox\Presentation\Value::Icon             => 'battery-half',
                            \SqueezeBox\Presentation\Value::PrefixActive     => false,
                            \SqueezeBox\Presentation\Value::PrefixValue      => '',
                            \SqueezeBox\Presentation\Value::SuffixActive     => false,
                            \SqueezeBox\Presentation\Value::SuffixValue      => '',
                            \SqueezeBox\Presentation\Value::DigitsActive     => false,
                            \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                            \SqueezeBox\Presentation\Value::ColorActive      => false,
                            \SqueezeBox\Presentation\Value::Color            => -1
                        ],
                        [
                            \SqueezeBox\Presentation\Value::IntervalMinValue => 8,
                            \SqueezeBox\Presentation\Value::IntervalMaxValue => 24,
                            \SqueezeBox\Presentation\Value::ConstantActive   => true,
                            \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('charging'),
                            \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                            \SqueezeBox\Presentation\Value::IconActive       => true,
                            \SqueezeBox\Presentation\Value::Icon             => 'charging-station',
                            \SqueezeBox\Presentation\Value::PrefixActive     => false,
                            \SqueezeBox\Presentation\Value::PrefixValue      => '',
                            \SqueezeBox\Presentation\Value::SuffixActive     => false,
                            \SqueezeBox\Presentation\Value::SuffixValue      => '',
                            \SqueezeBox\Presentation\Value::DigitsActive     => false,
                            \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                            \SqueezeBox\Presentation\Value::ColorActive      => false,
                            \SqueezeBox\Presentation\Value::Color            => -1
                        ],
                        [
                            \SqueezeBox\Presentation\Value::IntervalMinValue => 25,
                            \SqueezeBox\Presentation\Value::IntervalMaxValue => 34,
                            \SqueezeBox\Presentation\Value::ConstantActive   => true,
                            \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('load cycle wait state'),
                            \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                            \SqueezeBox\Presentation\Value::IconActive       => true,
                            \SqueezeBox\Presentation\Value::Icon             => 'battery-full',
                            \SqueezeBox\Presentation\Value::PrefixActive     => false,
                            \SqueezeBox\Presentation\Value::PrefixValue      => '',
                            \SqueezeBox\Presentation\Value::SuffixActive     => false,
                            \SqueezeBox\Presentation\Value::SuffixValue      => '',
                            \SqueezeBox\Presentation\Value::DigitsActive     => false,
                            \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                            \SqueezeBox\Presentation\Value::ColorActive      => false,
                            \SqueezeBox\Presentation\Value::Color            => -1
                        ],
                        [
                            \SqueezeBox\Presentation\Value::IntervalMinValue => 35,
                            \SqueezeBox\Presentation\Value::IntervalMaxValue => 35,
                            \SqueezeBox\Presentation\Value::ConstantActive   => true,
                            \SqueezeBox\Presentation\Value::ConstantValue    => $this->Translate('warning'),
                            \SqueezeBox\Presentation\Value::ConversionFactor => 1,
                            \SqueezeBox\Presentation\Value::IconActive       => true,
                            \SqueezeBox\Presentation\Value::Icon             => 'battery-empty',
                            \SqueezeBox\Presentation\Value::PrefixActive     => false,
                            \SqueezeBox\Presentation\Value::PrefixValue      => '',
                            \SqueezeBox\Presentation\Value::SuffixActive     => false,
                            \SqueezeBox\Presentation\Value::SuffixValue      => '',
                            \SqueezeBox\Presentation\Value::DigitsActive     => false,
                            \SqueezeBox\Presentation\Value::DigitsValue      => 0,
                            \SqueezeBox\Presentation\Value::ColorActive      => false,
                            \SqueezeBox\Presentation\Value::Color            => -1
                        ]
                    ]
                )
            ],
            4
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::BatteryLevel,
            $this->Translate('Battery level'),
            [
                \SqueezeBox\Presentation::Icon                => 'Battery',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 1,
                \SqueezeBox\Presentation\Value::Digits        => 0,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' %',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => true,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            5
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::BatteryTemperature,
            $this->Translate('Battery temperature'),
            [
                \SqueezeBox\Presentation::Icon                => 'Temperature',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => -30,
                \SqueezeBox\Presentation\Value::Max           => 70,
                \SqueezeBox\Presentation\Value::Digits        => 1,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' °C',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 1
            ],
            6
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::BatteryVoltage,
            $this->Translate('Battery voltage total'),
            [
                \SqueezeBox\Presentation::Icon                => 'Electricity',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 0,
                \SqueezeBox\Presentation\Value::Digits        => 1,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' V',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            7
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::BatteryVMon1,
            $this->Translate('Battery voltage 1'),
            [
                \SqueezeBox\Presentation::Icon                => 'Electricity',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 0,
                \SqueezeBox\Presentation\Value::Digits        => 1,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' V',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            8
        );
        $this->RegisterVariableFloat(
            \SqueezeBox\Battery\Variables::BatteryVMon2,
            $this->Translate('Battery voltage 2'),
            [
                \SqueezeBox\Presentation::Icon                => 'Electricity',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 0,
                \SqueezeBox\Presentation\Value::Digits        => 1,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' V',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            9
        );
        $this->RegisterVariableInteger(
            \SqueezeBox\Battery\Variables::BatteryCapacity,
            $this->Translate('Battery capacity'),
            [
                \SqueezeBox\Presentation::Icon                => 'Intensity',
                \SqueezeBox\Presentation::Type                => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Min           => 0,
                \SqueezeBox\Presentation\Value::Max           => 0,
                \SqueezeBox\Presentation\Value::Digits        => 0,
                \SqueezeBox\Presentation\Value::Prefix        => '',
                \SqueezeBox\Presentation\Value::Suffix        => ' mAh',
                \SqueezeBox\Presentation\Value::IntervalsUsed => false,
                \SqueezeBox\Presentation\Value::Intervals     => '[]',
                \SqueezeBox\Presentation\Value::Percentage    => false,
                \SqueezeBox\Presentation\Value::Type          => 0
            ],
            10
        );
        // Profile entfernen
        $this->UnregisterProfile('LSQB.Power');
        $this->UnregisterProfile('LSQB.mAh');
        $this->UnregisterProfile('LSQB.Charge');
        // Adresse prüfen
        $Address = $this->ReadPropertyString(\SqueezeBox\Battery\Property::Address);
        if (trim($Address) == '') {
            $this->SetStatus(IS_INACTIVE);
            $this->SetTimerInterval(\SqueezeBox\Battery\Timer::RequestState, 0);
            $this->SetSummary('(none)');
            return;
        }
        $this->SetSummary($Address);
        if (!$this->ReadPropertyBoolean(\SqueezeBox\Battery\Property::Active)) {
            $this->SetStatus(IS_INACTIVE);
            $this->SetTimerInterval(\SqueezeBox\Battery\Timer::RequestState, 0);
            return;
        }
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        if ($this->ReadPropertyInteger(\SqueezeBox\Battery\Property::Interval) >= 30) {
            $this->SetStatus(IS_ACTIVE);
            $this->SetTimerInterval(\SqueezeBox\Battery\Timer::RequestState, $this->ReadPropertyInteger(\SqueezeBox\Battery\Property::Interval) * 1000);
            $this->RequestState();
        } else {
            if ($this->ReadPropertyInteger(\SqueezeBox\Battery\Property::Interval) == 0) {
                $this->SetStatus(IS_INACTIVE);
            } else {
                $this->SetStatus(203);
            }
            $this->SetTimerInterval(\SqueezeBox\Battery\Timer::RequestState, 0);
        }
    }

    /**
     * MessageSink
     *
     * @param  int $TimeStamp
     * @param  int $SenderID
     * @param  int $Message
     * @param  array $Data
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->UnregisterMessage(0, IPS_KERNELSTARTED);
                $this->ApplyChanges();
                break;
        }
    }

    /**
     * RequestState
     * IPS-Instanz-Funktion 'LSQB_RequestState'.
     * Aktuellen Status des Devices ermitteln und, wenn verbunden, abfragen.
     *
     * @return bool True wenn erfolgreich.
     */
    public function RequestState(): bool
    {
        if (!$this->ReadPropertyBoolean(\SqueezeBox\Battery\Property::Active)) {
            return false;
        }
        $Error = $this->ReadBatteryState();
        if ($Error !== '') {
            trigger_error($Error, E_USER_NOTICE);
            return false;
        }
        return true;
    }

    /**
     * RequestAction
     * Nur für den Timer: Ein Fehler wird beim ersten Fehlschlag in Folge geloggt, danach nur über den Status angezeigt.
     *
     * @param  string $Ident
     * @param  mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident != 'RequestState') {
            trigger_error($this->Translate('Invalid Ident'), E_USER_NOTICE);
            return;
        }
        if (!$this->ReadPropertyBoolean(\SqueezeBox\Battery\Property::Active)) {
            return;
        }
        $WasFailed = ($this->GetStatus() == IS_EBASE + 1);
        $Error = $this->ReadBatteryState();
        if (($Error !== '') && !$WasFailed) {
            $this->LogMessage($Error, KL_WARNING);
        }
    }

    /**
     * getTime
     * Zeitquelle für Timer. Die Symcon-Stubs der Unit-Tests verlangen diese Methode im Modul.
     *
     * @return int
     */
    protected function getTime(): int
    {
        return time();
    }

    /**
     * ReadBatteryState
     * Liest die Werte per SSH und setzt den Status (201 bei Verbindungs- oder Anmeldefehler).
     * Meldungen von phpseclib landen nur im Debug.
     *
     * @return string Leer bei Erfolg, sonst die Fehlermeldung.
     */
    private function ReadBatteryState(): string
    {
        $Address = trim($this->ReadPropertyString(\SqueezeBox\Battery\Property::Address));
        if ($Address == '') {
            return '';
        }
        set_error_handler(function (int $errno, string $errstr): bool
        {
            $this->SendDebug('phpseclib', $errstr, 0);
            return true;
        }, E_USER_NOTICE | E_USER_WARNING | E_NOTICE | E_WARNING);
        try {
            return $this->ReadBatteryValues($Address);
        } catch (\Throwable $th) {
            $this->SendDebug('SSH', $th->getMessage(), 0);
            $this->SetStatus(IS_EBASE + 1);
            return sprintf($this->Translate('Connection to %s failed.'), $Address);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * ReadBatteryValues
     * Meldet sich per SSH an und schreibt die Werte in die Statusvariablen.
     *
     * @param  string $Address
     * @return string Leer bei Erfolg, sonst die Fehlermeldung.
     */
    private function ReadBatteryValues(string $Address): string
    {
        $ssh = new \phpseclib\Net\SSH2($Address);
        $this->SendDebug('Try to connect', $Address, 0);
        $LoggedIn = $ssh->login('root', $this->ReadPropertyString(\SqueezeBox\Battery\Property::Password));
        if (!$LoggedIn) {
            // Bei fehlgeschlagener Anmeldung behalten die Variablen ihren letzten Wert.
            $this->SendDebug('Login', 'ERROR', 0);
            $this->SetStatus(IS_EBASE + 1);
            return $ssh->isConnected() ? $this->Translate('Login failed.') : sprintf($this->Translate('Connection to %s failed.'), $Address);
        }
        // Werte des MSP430 der Squeezebox Radio (sysfs 1-0010).
        // Belegt durch Squeezeplay (SqueezeboxBabyApplet.lua, Logitech, BSD): Restladung = battery_charge / battery_capacity,
        // charger_state 1 = kein Akku, 2 = Leerlauf, 3 = Entladen, Bit 8 = Laden, 3 | (1 << 5) = Akku fast leer.
        // Annahmen ohne Quelle (plausibel mit Live-Werten und Mitschnitt in Lyrion Bug 12598):
        // power_mode-Bereiche, Spannungen in mV (/1000, Netzteil 18 V), battery_temperature in 1/32 °C.
        // Erst alle Werte einlesen und prüfen, danach gesammelt schreiben. Fehlt ein Pflichtwert, bleiben alle Variablen unverändert.
        $PowerMode = $this->ReadSysfs($ssh, 'power_mode');
        $WallVoltage = null;
        if ($PowerMode !== null && $PowerMode != 5) {
            $WallVoltage = $this->ReadSysfs($ssh, 'wall_voltage');
        }
        $SysVoltage = $this->ReadSysfs($ssh, 'sys_voltage');
        $ChargeState = $this->ReadSysfs($ssh, 'charger_state');
        $Battery = [];
        if ($ChargeState !== null && $ChargeState != 1) {
            foreach (['battery_capacity', 'battery_charge', 'battery_temperature', 'battery_voltage', 'battery_vmon1_voltage', 'battery_vmon2_voltage'] as $Name) {
                $Battery[$Name] = $this->ReadSysfs($ssh, $Name);
            }
        }
        $ssh->disconnect();
        $this->SendDebug('Disconnect', '', 0);

        $Valid = ($PowerMode !== null) && ($SysVoltage !== null) && ($ChargeState !== null);
        if ($Valid && ($PowerMode != 5)) {
            $Valid = ($WallVoltage !== null);
        }
        if ($Valid && ($ChargeState != 1)) {
            $Valid = ($Battery['battery_capacity'] !== null) && ($Battery['battery_capacity'] > 0) && ($Battery['battery_charge'] !== null);
        }
        if (!$Valid) {
            // Variablen behalten ihren letzten Wert.
            $this->SendDebug('Invalid data', 'Required value missing', 0);
            $this->SetStatus(IS_EBASE + 1);
            return sprintf($this->Translate('Invalid data received from %s.'), $Address);
        }

        $this->SendDebug('PowerMode', $PowerMode, 0);
        $this->SetValueInteger(\SqueezeBox\Battery\Variables::State, (int) $PowerMode);
        $this->SetValueFloat(\SqueezeBox\Battery\Variables::WallVoltage, $PowerMode == 5 ? 0.0 : round($WallVoltage / 1000, 1));
        $this->SendDebug('SysVoltage', $SysVoltage, 0);
        $this->SetValueFloat(\SqueezeBox\Battery\Variables::SysVoltage, round($SysVoltage / 1000, 1));
        $this->SendDebug('ChargeState', $ChargeState, 0);
        $this->SetValueInteger(\SqueezeBox\Battery\Variables::ChargeState, (int) $ChargeState);
        if ($ChargeState != 1) {
            $BatteryCapacity = (int) $Battery['battery_capacity'];
            $this->SendDebug('BatteryCapacity', $BatteryCapacity, 0);
            $this->SetValueInteger(\SqueezeBox\Battery\Variables::BatteryCapacity, $BatteryCapacity);
            // Anteil 0 bis 1, die Darstellung zeigt Prozent.
            $BatteryLevel = max(0.0, min($Battery['battery_charge'] / $BatteryCapacity, 1));
            $this->SendDebug('BatteryLevel', $BatteryLevel, 0);
            $this->SetValueFloat(\SqueezeBox\Battery\Variables::BatteryLevel, $BatteryLevel);
            // Optionale Werte: fehlt einer, behält die Variable ihren letzten Wert.
            $Optional = [
                'battery_temperature'   => [\SqueezeBox\Battery\Variables::BatteryTemperature, 32],
                'battery_voltage'       => [\SqueezeBox\Battery\Variables::BatteryVoltage, 1000],
                'battery_vmon1_voltage' => [\SqueezeBox\Battery\Variables::BatteryVMon1, 1000],
                'battery_vmon2_voltage' => [\SqueezeBox\Battery\Variables::BatteryVMon2, 1000]
            ];
            foreach ($Optional as $Name => [$Ident, $Divisor]) {
                if ($Battery[$Name] === null) {
                    continue;
                }
                $Value = round($Battery[$Name] / $Divisor, 1);
                $this->SendDebug($Name, $Value, 0);
                $this->SetValueFloat($Ident, $Value);
            }
        } else {
            $this->SetValueFloat(\SqueezeBox\Battery\Variables::BatteryLevel, 0.0);
            $this->SetValueInteger(\SqueezeBox\Battery\Variables::BatteryCapacity, 0);
            $this->SetValueFloat(\SqueezeBox\Battery\Variables::BatteryTemperature, 0.0);
            $this->SetValueFloat(\SqueezeBox\Battery\Variables::BatteryVoltage, 0.0);
            $this->SetValueFloat(\SqueezeBox\Battery\Variables::BatteryVMon1, 0.0);
            $this->SetValueFloat(\SqueezeBox\Battery\Variables::BatteryVMon2, 0.0);
        }

        $this->SetStatus(IS_ACTIVE);
        return '';
    }

    /**
     * ReadSysfs
     * Liest einen numerischen Wert aus dem sysfs des MSP430.
     *
     * @param  \phpseclib\Net\SSH2 $ssh
     * @param  string $Name Dateiname unterhalb von /sys/class/i2c-adapter/i2c-1/1-0010/.
     * @return ?float Der Wert oder null, wenn die Antwort leer oder nicht numerisch ist.
     */
    private function ReadSysfs(\phpseclib\Net\SSH2 $ssh, string $Name): ?float
    {
        $Raw = trim((string) $ssh->exec('cat /sys/class/i2c-adapter/i2c-1/1-0010/' . $Name));
        if (!is_numeric($Raw)) {
            $this->SendDebug($Name, 'Invalid value: ' . substr($Raw, 0, 40), 0);
            return null;
        }
        return (float) $Raw;
    }
}
