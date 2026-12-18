<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Tests der Kachel der Wecker gegen einen simulierten LMS: Daten der Kachel und Aktionen (Wecker ändern, anlegen, löschen).
 * Die Stubs bilden die Ereignisse von Symcon nicht ab, deshalb liefert der Simulator keine Wecker; die Tests setzen
 * die Wecker direkt in den Puffer der Instanz. Der simulierte LMS schneidet die empfangenen Zeilen mit.
 */
class AlarmTileTest extends ModuleTestCase
{
    private const TestIOID = '{5B0E1D5C-3F0A-4C0B-9E55-0C6A7B0E9A02}';
    private const Player = '00:04:20:00:00:01';

    /** @var resource|bool Prozess des simulierten LMS. */
    private static $Process = false;

    /** @var int Port des simulierten LMS. */
    private static int $Port = 0;

    private int $io;
    private int $splitter;
    private int $iid;

    public static function setUpBeforeClass(): void
    {
        self::$Process = proc_open([PHP_BINARY, __DIR__ . '/FakeLMS/server.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $Pipes);
        self::$Port = (int) trim((string) fgets($Pipes[1]));
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$Process)) {
            proc_terminate(self::$Process);
            proc_close(self::$Process);
        }
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->assertGreaterThan(0, self::$Port, 'Simulierter LMS wurde nicht gestartet');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestLibrary/library.json');
        $this->io = IPS_CreateInstance(self::TestIOID);
        $this->splitter = IPS_CreateInstance(self::SplitterID);
        IPS_ConnectInstance($this->splitter, $this->io);
        IPS_SetConfiguration($this->splitter, json_encode(['Port' => self::$Port]));
        $this->apply($this->splitter);
        $this->iid = IPS_CreateInstance(self::AlarmID);
        IPS_ConnectInstance($this->iid, $this->splitter);
        IPS_SetConfiguration($this->iid, json_encode(['Address' => self::Player]));
        $this->apply($this->iid);
        $this->log();
    }

    /** Nach dem Verbinden stehen die allgemeinen Einstellungen in den Daten der Kachel. */
    public function testTileData(): void
    {
        $this->assertSame([], $this->Errors);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->iid)['InstanceStatus']);
        $this->assertSame(
            ['online' => true, 'all' => true, 'vol' => 50, 'fade' => true, 'timeout' => 3600, 'snooze' => 540, 'max' => 10, 'alarms' => []],
            $this->invoke('GetTileData')
        );
        $this->assertNoPhpErrors();
    }

    /** Wecker: Wochentage als Zahlen des LMS, die aktuelle Playlist als leere Adresse, der Weckton mit Namen. */
    public function testAlarmsInTileData(): void
    {
        $this->setAlarms();
        $Alarms = $this->invoke('GetTileData')['alarms'];
        $this->assertSame(
            ['i' => 0, 'on' => true, 'time' => 25200, 'dow' => [1, 2, 3, 4, 5], 'vol' => 40, 'rep' => true, 'shuf' => 0, 'url' => '', 'sound' => 'Aktuelle Playlist', 'state' => 0],
            $Alarms[0]
        );
        $this->assertSame(
            ['i' => 1, 'on' => false, 'time' => 30600, 'dow' => [], 'vol' => 55, 'rep' => false, 'shuf' => 2, 'url' => 'loop://bach.mp3', 'sound' => 'Bach', 'state' => 0],
            $Alarms[1]
        );
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testTileHtml(): void
    {
        $Html = $this->call($this->iid, 'GetVisualizationTile');
        $this->assertStringContainsString('TileAlarmLists', $Html);
        $this->assertStringContainsString('"snooze":540', $Html);
        $this->assertNoPhpErrors();
    }

    /** Alle Texte der Kachel stehen in der locale.json des Moduls. */
    public function testTileTextsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../SqueezeBoxAlarm/locale.json'), true)['translations']['de'];
        $Keys = array_merge($this->invoke('GetTileTextKeys'), ['Entries', 'All', 'Search', 'Cancel', 'OK']);
        $this->assertSame([], array_values(array_diff($Keys, array_keys($Locale))));
        // Texte, die nur im Skript stehen (auch T(a ? 'x' : 'y'))
        $Script = file_get_contents(__DIR__ . '/../SqueezeBoxAlarm/tile.js') . file_get_contents(__DIR__ . '/../libs/tile/tile.js');
        preg_match_all("/\\bT\\((?:[^()']*\\? *)?'([^']+)'(?: *: *'([^']+)')?/", $Script, $Matches);
        // Die Zeilen der Einstellungen übersetzen ihre Beschriftung selbst: line('Text', …)
        preg_match_all("/\\bline\\('([^']+)'/", $Script, $Lines);
        $Used = array_unique(array_filter(array_merge($Matches[1], $Matches[2], $Lines[1]), static fn (string $Text): bool => $Text !== ''));
        $this->assertContains('Next alarm', $Used);
        $this->assertContains('Snoozetime', $Used);
        $this->assertSame([], array_values(array_diff($Used, $Keys)), 'Text fehlt in GetTileTextKeys');
        $this->assertSame([], array_values(array_diff($this->invoke('GetTileTextKeys'), $Used)), 'Text wird in der Kachel nicht verwendet');
    }

    /** Die Wecktöne kommen in der Reihenfolge des LMS mit ihrer Kategorie. */
    public function testSounds(): void
    {
        $this->assertSame([
            ['c' => 'Aktuelle Playlist', 't' => 'Aktuelle Playlist', 'u' => ''],
            ['c' => 'Favoriten', 't' => 'Sender', 'u' => 'http://stream.example.org/radio'],
            ['c' => 'Natürliche Klänge', 't' => 'Bach', 'u' => 'loop://bach.mp3']
        ], $this->invoke('GetTileSounds'));
        $this->act('TileAlarmLists', true);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Jede Änderung der Kachel geht als ein Befehl an den LMS. */
    public function testChangeAlarm(): void
    {
        $this->setAlarms();
        $Cases = [
            [[0, 'on', false], 'alarm update id:aaaa1111 enabled:0'],
            [[1, 'on', true], 'alarm update id:cccc3333 enabled:1'],
            [[0, 'time', 27000], 'alarm update id:aaaa1111 time:27000'],
            [[0, 'time', 0], 'alarm update id:aaaa1111 time:0'],
            [[0, 'dow', [5, 1, 1, 0]], 'alarm update id:aaaa1111 dow:0,1,5'],
            [[0, 'dow', []], 'alarm update id:aaaa1111 dow:'],
            [[0, 'vol', 30], 'alarm update id:aaaa1111 volume:30'],
            [[0, 'rep', false], 'alarm update id:aaaa1111 repeat:0'],
            [[0, 'shuf', 2], 'alarm update id:aaaa1111 shufflemode:2'],
            [[0, 'url', 'loop://bach.mp3'], 'alarm update id:aaaa1111 playlisturl:loop://bach.mp3'],
            [[1, 'url', ''], 'alarm update id:cccc3333 playlisturl:CURRENT_PLAYLIST'],
            [[1, 'delete', true], 'alarm delete id:cccc3333']
        ];
        foreach ($Cases as [$Request, $Expected]) {
            $this->act('TileAlarm', json_encode($Request));
            $this->assertSame([self::Player . ' ' . $Expected], $this->log(), json_encode($Request));
        }
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Unzulässige Angaben werden abgelehnt, bevor etwas gesendet wird. */
    public function testInvalidRequests(): void
    {
        $this->setAlarms();
        $Requests = [
            [0, 'time', 86400], [0, 'time', -1], [0, 'time', '7'], [0, 'dow', [7]], [0, 'dow', '1'], [0, 'dow', [1, 'x']], [0, 'dow', ['a' => 1]],
            [0, 'url', 'http://stream.example.org/fremd'], [0, 'url', 1], [0, 'x', 1], [10, 'on', true], [-1, 'on', true], ['0', 'on', true],
            [0, 'on', 1], [0, 'rep', 1], [0, 'vol', '30'], [0, 'shuf', true], [0, 'delete', false], [0, 'on'], [0, 'on', true, 1]
        ];
        foreach ($Requests as $Request) {
            $this->Errors = [];
            $this->act('TileAlarm', json_encode($Request));
            $this->assertSame(['Invalid Value.'], $this->Errors, json_encode($Request));
        }
        $this->Errors = [];
        $this->act('TileAlarm', 'kein JSON');
        $this->act('TileAlarm', 5);
        $this->assertSame(['Invalid Value.', 'Invalid Value.'], $this->Errors);
        $this->assertSame([], $this->log());
        $this->assertNoPhpErrors();
    }

    /** Ein Wecker, den es nicht gibt, und Werte außerhalb des Bereichs werden einmal gemeldet. */
    public function testReportedErrors(): void
    {
        $this->setAlarms();
        foreach ([[5, 'on', true], [5, 'time', 60], [5, 'vol', 10], [0, 'vol', 101], [0, 'shuf', 3]] as $Request) {
            $this->Errors = [];
            $this->act('TileAlarm', json_encode($Request));
            $this->assertCount(1, $this->Errors, json_encode($Request));
            $this->assertNotSame('Invalid Value.', $this->Errors[0]);
        }
        $this->assertSame([], $this->log());
    }

    /** Hinzufügen legt beim LMS einen Wecker an. */
    public function testAddAlarm(): void
    {
        $this->act('TileAlarmAdd', true);
        $this->assertSame([self::Player . ' alarm add enabled:1 time:25200 repeat:1 playlisturl:CURRENT_PLAYLIST'], $this->log());
        $this->assertSame([], $this->Errors);
    }

    /** Die allgemeinen Einstellungen bedient die Kachel über die Statusvariablen. */
    public function testSettings(): void
    {
        $this->act('DefaultVolume', 35);
        $this->act('Timeout', 600);
        $this->act('SnoozeSeconds', 300);
        $Log = implode('|', $this->log());
        foreach (['alarmDefaultVolume 35', 'alarmTimeoutSeconds 600', 'alarmSnoozeSeconds 300'] as $Expected) {
            $this->assertStringContainsString($Expected, $Log);
        }
        $this->assertSame([], $this->Errors);
    }

    /** Ohne Verbindung zum Player ist die Kachel offline; das Neuladen meldet keinen Fehler. */
    public function testOffline(): void
    {
        IPS_SetConfiguration($this->iid, json_encode(['Address' => '00:04:20:00:00:02']));
        $this->apply($this->iid);
        $this->Errors = [];
        $this->assertFalse($this->invoke('GetTileData')['online']);
        $this->act('TileReload', true);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Setzt zwei Wecker in den Puffer der Instanz, so wie sie der LMS liefert. */
    private function setAlarms(): void
    {
        IPS\InstanceManager::getInstanceInterface($this->iid)->Alarms = new LSA_AlarmList([
            ['Id' => 'aaaa1111', 'Dow' => '1,2,3,4,5', 'Enabled' => true, 'Repeat' => true, 'Shufflemode' => 0, 'Time' => 25200, 'Volume' => 40, 'Url' => 'CURRENT_PLAYLIST'],
            ['Id' => 'cccc3333', 'Dow' => '', 'Enabled' => false, 'Repeat' => false, 'Shufflemode' => 2, 'Time' => 30600, 'Volume' => 55, 'Url' => 'loop://bach.mp3']
        ]);
    }

    private function apply(int $InstanceID): void
    {
        ob_start();
        try {
            IPS_ApplyChanges($InstanceID);
        } finally {
            foreach (preg_split('/\R/', (string) ob_get_clean()) as $Line) {
                if ($Line !== '') {
                    $this->Errors[] = $Line;
                }
            }
        }
    }

    /** Ruft eine geschützte Methode der Instanz auf und schneidet Ausgaben mit. */
    private function invoke(string $Method, mixed ...$Params): mixed
    {
        $Module = IPS\InstanceManager::getInstanceInterface($this->iid);
        $Reflection = new ReflectionMethod($Module, $Method);
        ob_start();
        try {
            return $Reflection->invoke($Module, ...$Params);
        } finally {
            foreach (preg_split('/\R/', (string) ob_get_clean()) as $Line) {
                if ($Line !== '') {
                    $this->Errors[] = $Line;
                }
            }
        }
    }

    private function act(string $Ident, mixed $Value): void
    {
        $this->call($this->iid, 'RequestAction', $Ident, $Value);
    }

    /**
     * Zeilen, die der simulierte LMS seit der letzten Abfrage über die direkte Verbindung erhalten hat (ohne Anmeldung).
     *
     * @return string[]
     */
    private function log(): array
    {
        $Socket = fsockopen('127.0.0.1', self::$Port, $ErrNo, $ErrStr, 2);
        $this->assertNotFalse($Socket, 'Simulierter LMS nicht erreichbar');
        stream_set_timeout($Socket, 2);
        fwrite($Socket, "testlog\r");
        $Answer = (string) stream_get_line($Socket, 1048576, "\r");
        fclose($Socket);
        $Lines = json_decode(rawurldecode(substr($Answer, 8)), true);
        $this->assertIsArray($Lines);
        return array_values(array_filter($Lines, static fn (string $Line): bool => !str_starts_with($Line, 'login') && !str_starts_with($Line, 'can login')));
    }
}
