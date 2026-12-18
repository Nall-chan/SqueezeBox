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

/**
 * LyrionMusicServerDiscovery Klasse implementiert.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.20
 *
 * @property array $Devices
 */
class LyrionMusicServerDiscovery extends IPSModuleStrict
{
    use \SqueezeBox\DebugHelper;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
    }

    /**
     * GetConfigurationForm
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        // Vor KR_READY sind fremde Instanzen (GetIPSInstances) noch nicht lesbar.
        if (($this->GetStatus() == IS_CREATING) || (IPS_GetKernelRunlevel() != KR_READY)) {
            return json_encode($Form);
        }
        $Devices = $this->DiscoverDevices();
        if ((count($Devices) == 0) && IPS_GetOption('NATSupport')) {
            $Form['actions'][2]['visible'] = true;
            $this->SendDebug('FORM', json_encode($Form), 0);
            $this->SendDebug('FORM', json_last_error_msg(), 0);
            return json_encode($Form);
        }

        $IPSDevices = $this->GetIPSInstances();

        $Values = [];

        foreach ($Devices as $IPAddress => $Device) {
            // Nicht jede Antwort enthält alle Felder
            $Device += ['ENAME' => '', 'VERS' => '', 'JSON' => '9000', 'Host' => (string) $IPAddress];
            $AddValue = [
                'IPAddress'  => $IPAddress,
                'servername' => $Device['ENAME'],
                'name'       => 'Lyrion Music Server (' . $Device['ENAME'] . ')',
                'version'    => $Device['VERS'],
                'instanceID' => 0
            ];
            $InstanceID = array_search($IPAddress, $IPSDevices);
            if ($InstanceID === false) {
                $InstanceID = array_search(strtolower($Device['Host']), $IPSDevices);
                if ($InstanceID !== false) {
                    $AddValue['IPAddress'] = $Device['Host'];
                }
            }
            if ($InstanceID !== false) {
                unset($IPSDevices[$InstanceID]);
                $AddValue['name'] = IPS_GetLocation($InstanceID);
                $AddValue['instanceID'] = $InstanceID;
            }

            $AddValue['create'] = [
                [
                    'moduleID'      => \SqueezeBox\GUID::Configurator,
                    'configuration' => new stdClass()
                ],
                [
                    'moduleID'      => \SqueezeBox\GUID::Splitter,
                    'configuration' => [
                        \SqueezeBox\Splitter\Property::Webport => (int) $Device['JSON']
                    ]
                ],
                [
                    'moduleID'      => \SqueezeBox\GUID::IO,
                    'configuration' => [
                        \SqueezeBox\IO\Property::Host => $AddValue['IPAddress'],
                        \SqueezeBox\IO\Property::Port => 9090
                    ]
                ]
            ];
            $Values[] = $AddValue;
        }

        foreach ($IPSDevices as $InstanceID => $IPAddress) {
            $Values[] = [
                'IPAddress'  => $IPAddress,
                'version'    => '',
                'servername' => '',
                'name'       => IPS_GetLocation($InstanceID),
                'instanceID' => $InstanceID
            ];
        }
        $Form['actions'][1]['values'] = $Values;
        $this->SendDebug('FORM', json_encode($Form), 0);
        $this->SendDebug('FORM', json_last_error_msg(), 0);
        return json_encode($Form);
    }

    /**
     * GetIPSInstances
     *
     * @return array
     */
    private function GetIPSInstances(): array
    {
        $InstanceIDList = IPS_GetInstanceListByModuleID(\SqueezeBox\GUID::Configurator);
        $Devices = [];
        foreach ($InstanceIDList as $InstanceID) {
            $Splitter = IPS_GetInstance($InstanceID)['ConnectionID'];
            if ($Splitter > 0) {
                $IO = IPS_GetInstance($Splitter)['ConnectionID'];
                if ($IO > 0) {
                    $Devices[$InstanceID] = strtolower(IPS_GetProperty($IO, \SqueezeBox\IO\Property::Host));
                }
            }
        }
        $this->SendDebug('IPS Devices', $Devices, 0);
        return $Devices;
    }

    /**
     * DiscoverDevices
     *
     * @return array
     */
    private function DiscoverDevices(): array
    {
        $socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if (!$socket) {
            $this->SendDebug('Discover', $this->Translate('Error on create socket'), 0);
            return [];
        }
        socket_set_option($socket, SOL_SOCKET, SO_BROADCAST, 1);
        socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
        socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 1, 'usec' => 100000]);
        socket_bind($socket, '0.0.0.0', 0);
        $message = "\x65\x49\x50\x41\x44\x00\x4e\x41\x4d\x45\x00\x4a\x53\x4f\x4e\x00\x56\x45\x52\x53\x00\x55\x55\x49\x44\x00\x4a\x56\x49\x44\x06\x12\x34\x56\x78\x12\x34";
        $this->SendDebug('Search', $message, 1);
        if (@socket_sendto($socket, $message, strlen($message), 0, '255.255.255.255', 3483) === false) {
            return [];
        }
        usleep(100000);
        $i = 50;
        $buf = '';
        $IPAddress = '';
        $Port = 0;
        $DeviceData = [];
        while ($i) {
            $ret = @socket_recvfrom($socket, $buf, 2048, 0, $IPAddress, $Port);
            if ($ret === false) {
                break;
            }
            if ($ret === 0) {
                $i--;
                continue;
            }
            $this->SendDebug('Receive', $buf, 0);
            $Serach = ['UUID', 'ENAME', 'VERS', 'JSON'];
            foreach ($Serach as $Key) {
                $start = strpos($buf, $Key);
                if ($start !== false) {
                    $DeviceData[$IPAddress][$Key] = substr($buf, $start + strlen($Key) + 1, ord($buf[$start + strlen($Key)]));
                }
            }
            $DeviceData[$IPAddress]['Host'] = gethostbyaddr($IPAddress);
        }
        socket_close($socket);
        $this->SendDebug('Found', $DeviceData, 0);
        return $DeviceData;
    }
}
