<?php

declare(strict_types=1);

require_once __DIR__ . '/../../LMSSimulator.php';

/**
 * IO für Unit-Tests anstelle des Client Socket: Jede gesendete Zeile wird sofort über LMSSimulator beantwortet.
 * Die Antwort liegt damit schon vor, wenn die Warteschleife des Splitters beginnt.
 */
class SqueezeboxTestIO extends IPSModuleStrict
{
    /** @var string[] Alle vom Splitter gesendeten Zeilen. */
    public array $Sent = [];

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyBoolean('Open', true);
        $this->RegisterPropertyString('Host', '127.0.0.1');
        $this->RegisterPropertyInteger('Port', 9090);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetStatus($this->ReadPropertyBoolean('Open') ? IS_ACTIVE : IS_INACTIVE);
    }

    public function ForwardData(string $JSONString): string
    {
        $Line = rtrim(hex2bin(json_decode($JSONString, true)['Buffer']), "\r");
        $this->Sent[] = $Line;
        $this->Push(LMSSimulator::answer($Line));
        return '';
    }

    /**
     * Sendet eine Zeile an den Splitter, wie sie vom LMS kommt (Antwort oder Ereignis).
     */
    public function Push(string $Line): void
    {
        $this->SendDataToChildren(json_encode([
            'DataID' => '{018EF6B5-AB94-40C6-AA53-46943E824ACF}',
            'Buffer' => bin2hex($Line . "\r")
        ]));
    }
}
