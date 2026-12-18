<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Tests der Kachel des Splitters gegen einen simulierten LMS: Liste der Player, Abspielen auf den gewählten Playern
 * mit Synchronisierung. Der simulierte LMS (tests/FakeLMS/server.php) schneidet die empfangenen Zeilen mit.
 * Im Simulator bilden die Player 01 und 03 eine Sync-Gruppe, Player 02 spielt allein und ist nicht verbunden.
 */
class SplitterTileTest extends ModuleTestCase
{
    private const TestIOID = '{5B0E1D5C-3F0A-4C0B-9E55-0C6A7B0E9A02}';
    private const P1 = '00:04:20:00:00:01';
    private const P2 = '00:04:20:00:00:02';
    private const P3 = '00:04:20:00:00:03';

    /** @var resource|bool Prozess des simulierten LMS. */
    private static $Process = false;

    /** @var int Port des simulierten LMS. */
    private static int $Port = 0;

    private int $io;
    private int $iid;

    /** @var int[] Instanzen der Player je Adresse. */
    private array $devices = [];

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
        $this->iid = IPS_CreateInstance(self::SplitterID);
        IPS_ConnectInstance($this->iid, $this->io);
        // Die Kachel zeigt nur Player mit Instanz, mit dem Namen der Instanz.
        // Die Adresse wird vor dem Verbinden übernommen: so fragen die Player den LMS nicht ab.
        foreach ([self::P1 => 'Küche', self::P2 => 'Bad', self::P3 => 'Wohnzimmer'] as $Address => $Name) {
            $Device = IPS_CreateInstance(self::DeviceID);
            IPS_SetName($Device, 'Instanz ' . $Name);
            IPS_SetProperty($Device, 'Address', $Address);
            ob_start();
            try {
                IPS_ApplyChanges($Device);
            } finally {
                ob_end_clean();
            }
            IPS_ConnectInstance($Device, $this->iid);
            $this->devices[$Address] = $Device;
        }
        IPS_SetConfiguration($this->iid, json_encode(['Port' => self::$Port]));
        ob_start();
        try {
            IPS_ApplyChanges($this->iid);
        } finally {
            ob_end_clean();
        }
        $this->log();
        $this->Errors = [];
        $this->PhpErrors = [];
    }

    /** Nach dem Verbinden kennt die Kachel alle Player des LMS, die Anzahl zählt nur die verbundenen. */
    public function testTileData(): void
    {
        $Data = $this->invoke('GetTileData');
        $this->assertTrue($Data['online']);
        $this->assertSame(2, $Data['count']);
        $this->assertSame([
            ['id' => self::P1, 'n' => 'Instanz Küche', 'on' => true],
            ['id' => self::P2, 'n' => 'Instanz Bad', 'on' => false],
            ['id' => self::P3, 'n' => 'Instanz Wohnzimmer', 'on' => true]
        ], $Data['players']);

        // Ohne Instanz erscheint ein Player des LMS nicht, ein neuer Name der Instanz kommt beim Neulesen an
        IPS_DisconnectInstance($this->devices[self::P2]);
        IPS_SetName($this->devices[self::P3], 'Stube');
        $this->assertTrue($this->invoke('UpdateTilePlayers', false));
        $this->assertSame([
            ['id' => self::P1, 'n' => 'Instanz Küche', 'on' => true],
            ['id' => self::P3, 'n' => 'Stube', 'on' => true]
        ], $this->invoke('GetTileData')['players']);
        $this->assertSame(2, $this->invoke('GetTileData')['count']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testTileHtml(): void
    {
        $Html = $this->call($this->iid, 'GetVisualizationTile');
        $this->assertStringContainsString('LMS.browser = options', $Html);
        $this->assertStringContainsString('LMS.handlers.player', $Html);
        $this->assertStringContainsString('"players":', $Html);
        $this->assertNoPhpErrors();
    }

    /** Alle Texte der Kachel stehen in der locale.json des Moduls. */
    public function testTileTextsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../LMSSplitter/locale.json'), true)['translations']['de'];
        $Keys = array_merge($this->invoke('GetTileTextKeys'), ['Entries', 'All', 'Search', 'Cancel', 'OK']);
        $this->assertSame([], array_values(array_diff($Keys, array_keys($Locale))));
        // Texte, die nur im Skript stehen (auch T(a ? 'x' : 'y'))
        $Script = file_get_contents(__DIR__ . '/../LMSSplitter/tile.js') . file_get_contents(__DIR__ . '/../libs/tile/browser.js') . file_get_contents(__DIR__ . '/../libs/tile/tile.js');
        preg_match_all("/\\bT\\((?:[^()']*\\? *)?'([^']+)'(?: *: *'([^']+)')?/", $Script, $Matches);
        $Used = array_unique(array_filter(array_merge($Matches[1], $Matches[2]), static fn (string $Text): bool => $Text !== ''));
        $this->assertContains('No players', $Used);
        $this->assertSame([], array_values(array_diff($Used, $Keys)), 'Text fehlt in GetTileTextKeys');
    }

    /** Die Ansichten der Datenbank kommen über denselben Weg wie die seitenweisen Funktionen. */
    public function testLibraryPage(): void
    {
        $Page = $this->invoke('GetTilePage', 'genres', '', '', 0, 2);
        $this->assertSame(81, $Page['total']);
        $this->assertSame('A capella', $Page['items'][0]['t']);
        $this->assertFalse($this->invoke('GetTilePage', 'playlist', '', '', 0, 2), 'Die Playlist eines Players kennt der Splitter nicht');
        $this->assertSame([], $this->Errors);
    }

    /** Ein Player: Er wird aus seiner Sync-Gruppe gelöst und lädt den Eintrag. */
    public function testPlayOnOnePlayer(): void
    {
        $this->act('TileStart', ['album', '11849', [self::P1]]);
        $this->assertSame([
            self::P1 . ' sync ?',
            self::P3 . ' sync -',
            self::P1 . ' playlistcontrol cmd:load album_id:11849'
        ], $this->log());
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Mehrere Player: Der zuerst gewählte wird Master, die übrigen folgen ihm; nicht gewählte verlassen die Gruppe. */
    public function testPlayOnSeveralPlayers(): void
    {
        $this->act('TileQueue', ['song', '216046', [self::P2, self::P1]]);
        $this->assertSame([
            self::P2 . ' sync ?',
            self::P1 . ' sync ?',
            self::P3 . ' sync -',
            self::P2 . ' sync ' . self::P1,
            self::P2 . ' playlistcontrol cmd:add track_id:216046'
        ], $this->log());
        $this->assertSame([], $this->Errors);
    }

    /** Bereits synchronisierte Player bleiben zusammen, Favoriten, Radios und Apps nutzen ihren eigenen Befehl. */
    public function testPlayOnSyncedPlayers(): void
    {
        $this->act('TileNext', ['menu', 'favorites|1.0', [self::P1, self::P3]]);
        $this->assertSame([
            self::P1 . ' sync ?',
            self::P3 . ' sync ?',
            self::P1 . ' favorites playlist insert item_id:1.0'
        ], $this->log());
        $this->assertSame([], $this->Errors);
    }

    /** Ohne gewählten Player gibt es einen Hinweis, es wird nichts gesendet. */
    public function testNoPlayerSelected(): void
    {
        $this->act('TileStart', ['album', '11849', []]);
        $this->assertSame(['No Player selected'], $this->Errors);
        $this->assertSame([], $this->log());
    }

    /** Unbekannte Player und unzulässige Angaben werden abgelehnt, bevor etwas gesendet wird. */
    public function testInvalidRequests(): void
    {
        $Requests = [
            ['album', '11849'],
            ['album', '11849', self::P1],
            ['album', '11849', ['00:04:20:00:00:09']],
            ['album', '11849', [self::P1, 'clear']],
            ['album', '11849', [1]],
            ['album', '11849', ['a' => self::P1]],
            ['album', 'x', [self::P1]],
            ['album', '11849', [self::P1], 'mehr']
        ];
        foreach ($Requests as $Request) {
            $this->Errors = [];
            $this->act('TileStart', $Request);
            $this->assertSame(['Invalid Value.'], $this->Errors, json_encode($Request));
        }
        $this->assertSame([], $this->log());
        $this->assertNoPhpErrors();
    }

    /** Meldet sich ein Player an oder ab, liest der Splitter die Liste entkoppelt neu. */
    public function testClientEventRefreshesPlayers(): void
    {
        IPS\InstanceManager::getInstanceInterface($this->io)->Push('00%3A04%3A20%3A00%3A00%3A02 client reconnect');
        $this->assertSame(\SqueezeBox\Splitter\Timer::TilePlayersDelay, $this->invoke('GetTimerInterval', \SqueezeBox\Splitter\Timer::TilePlayers));
        $this->log();
        $this->call($this->iid, 'RequestAction', \SqueezeBox\Splitter\Timer::TilePlayers, 0);
        $this->assertSame(0, $this->invoke('GetTimerInterval', \SqueezeBox\Splitter\Timer::TilePlayers));
        $this->assertSame(['players 0 100'], $this->log());
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Die Kachel fordert beim Laden ihre Daten an; dabei wird auch die Liste der Player neu gelesen. */
    public function testReloadReadsPlayers(): void
    {
        $this->call($this->iid, 'RequestAction', 'TileReload', true);
        $this->assertSame(['players 0 100'], $this->log());
        $this->assertSame([], $this->Errors);
    }

    /** Ohne Verbindung zum LMS ist die Kachel offline und sendet nichts. */
    public function testOffline(): void
    {
        IPS_SetConfiguration($this->iid, json_encode(['Port' => 1]));
        ob_start();
        try {
            IPS_ApplyChanges($this->iid);
        } finally {
            ob_end_clean();
        }
        $this->Errors = [];
        $this->PhpErrors = [];
        $Data = $this->invoke('GetTileData');
        $this->assertFalse($Data['online']);
        $this->assertSame([], $Data['players']);
        $this->call($this->iid, 'RequestAction', 'TileReload', true);
        $this->assertSame([], $this->Errors, 'Das Neuladen der Kachel meldet keinen Fehler');
        $this->assertNoPhpErrors();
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

    private function act(string $Ident, array $Request): void
    {
        $this->call($this->iid, 'RequestAction', $Ident, json_encode($Request));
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
