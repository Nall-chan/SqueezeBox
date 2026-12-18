<?php

declare(strict_types=1);

/**
 * TCP-Server für Unit-Tests: nimmt Verbindungen auf 127.0.0.1 an und antwortet über LMSSimulator.
 * Gibt den gewählten Port als erste Zeile aus. Wird von SplitterTest als eigener Prozess gestartet,
 * weil der Splitter Anmeldung und Abfragen über eine eigene, blockierende TCP-Verbindung sendet.
 * Nur für die Tests: Die Zeile "testlog" liefert alle seit der letzten Abfrage empfangenen Zeilen (dekodiert, als JSON).
 */
require __DIR__ . '/../LMSSimulator.php';

$Server = stream_socket_server('tcp://127.0.0.1:0', $ErrNo, $ErrStr);
if (!$Server) {
    fwrite(STDERR, $ErrStr . PHP_EOL);
    exit(1);
}
echo explode(':', stream_socket_get_name($Server, false))[1] . PHP_EOL;
$Clients = [];
$Buffers = [];
$Log = [];
$End = time() + 120; // Sicherheitsnetz, falls der Test den Prozess nicht beendet.
while (time() < $End) {
    $Read = array_merge([$Server], $Clients);
    $Write = $Except = null;
    if (@stream_select($Read, $Write, $Except, 1) < 1) {
        continue;
    }
    foreach ($Read as $Stream) {
        if ($Stream === $Server) {
            $Client = stream_socket_accept($Server, 0);
            if ($Client) {
                $Clients[(int) $Client] = $Client;
                $Buffers[(int) $Client] = '';
            }
            continue;
        }
        $Id = (int) $Stream;
        $Data = fread($Stream, 8192);
        if (($Data === false) || ($Data === '')) {
            fclose($Stream);
            unset($Clients[$Id], $Buffers[$Id]);
            continue;
        }
        $Buffers[$Id] .= $Data;
        while (($Pos = strpos($Buffers[$Id], "\r")) !== false) {
            $Line = substr($Buffers[$Id], 0, $Pos);
            $Buffers[$Id] = substr($Buffers[$Id], $Pos + 1);
            if (trim($Line) === 'testlog') {
                fwrite($Stream, 'testlog ' . rawurlencode(json_encode($Log)) . "\r");
                $Log = [];
                continue;
            }
            $Log[] = implode(' ', array_map('rawurldecode', explode(' ', trim($Line))));
            fwrite($Stream, LMSSimulator::answer($Line) . "\r");
        }
    }
}
