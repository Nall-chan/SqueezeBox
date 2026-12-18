<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';
require_once __DIR__ . '/LMSSimulator.php';

/**
 * Tests der Instanz „Squeezebox Playlist“ unter einem Splitter mit simuliertem LMS: Abfragen laufen über eine eigene
 * TCP-Verbindung (tests/FakeLMS/server.php), Befehle über den Splitter und den TestIO.
 */
class PlaylistTest extends ModuleTestCase
{
    private const TestIOID = '{5B0E1D5C-3F0A-4C0B-9E55-0C6A7B0E9A02}';
    /** Adresse des Players, wie sie das Modul sendet bzw. wie sie der LMS in Ereignissen nennt. */
    private const Player = '00:04:20:00:00:01 ';
    private const Event = '00%3A04%3A20%3A00%3A00%3A01 ';

    /** @var resource|false Prozess des simulierten LMS. */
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
        $this->iid = $this->createPlaylist(self::PlayerAddress);
        $this->Errors = [];
        $this->PhpErrors = [];
    }

    /** Verbundener Player: aktiv, Stand der Playlist gelesen, Zusammenfassung zeigt die Adresse. */
    public function testConnected(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->iid)['InstanceStatus']);
        $Data = $this->invoke('GetTileData');
        $this->assertTrue($Data['online']);
        $this->assertSame(3, $Data['count']);
        $this->assertSame(1, $Data['cur']);
        $this->assertSame(['t' => 'Titel B', 's' => 'Interpret B'], $Data['now']);
        $this->assertSame([], IPS_GetChildrenIDs($this->iid), 'keine Statusvariablen');
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Ein Player, den der LMS nicht kennt, ist inaktiv; eine ungültige Adresse ist ein Fehler. */
    public function testNotConnected(): void
    {
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($this->createPlaylist('00:04:20:00:00:02'))['InstanceStatus']);
        $this->assertSame(IS_EBASE + 2, IPS_GetInstance($this->createPlaylist('keine Adresse'))['InstanceStatus']);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($this->createPlaylist(''))['InstanceStatus']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testTileHtml(): void
    {
        $Html = $this->call($this->iid, 'GetVisualizationTile');
        $this->assertStringContainsString('LMS.browser = options', $Html);
        $this->assertStringContainsString("tabs: () => [['playlist'", $Html);
        $this->assertStringContainsString('"plrev":', $Html);
        $this->assertNoPhpErrors();
    }

    /** Alle Texte der Kachel stehen in der locale.json des Moduls. */
    public function testTileTextsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../SqueezeBoxPlaylist/locale.json'), true)['translations']['de'];
        $Keys = array_merge($this->invoke('GetTileTextKeys'), ['Entries', 'All', 'Search', 'Cancel', 'OK']);
        $this->assertSame([], array_values(array_diff($Keys, array_keys($Locale))));
        // Texte, die nur im Skript stehen
        preg_match_all("/\\bT\\('([^']+)'\\)/", file_get_contents(__DIR__ . '/../SqueezeBoxPlaylist/tile.js') . file_get_contents(__DIR__ . '/../libs/tile/browser.js') . file_get_contents(__DIR__ . '/../libs/tile/tile.js'), $Matches);
        $this->assertSame([], array_values(array_diff(array_unique($Matches[1]), $Keys)), 'Text fehlt in GetTileTextKeys');
    }

    /** Die Playlist kommt seitenweise; Streams zeigen ihren Namen statt der Adresse. */
    public function testPlaylistPage(): void
    {
        $Page = $this->invoke('GetTilePage', 'playlist', '', '', 0, 50);
        $this->assertSame(3, $Page['total']);
        $this->assertSame(['Titel A', 'Titel B', 'Sender C'], array_column($Page['items'], 't'));
        $this->assertSame('Interpret A · Album A', $Page['items'][0]['s']);
        $this->assertSame([180, 200, 0], array_column($Page['items'], 'd'));
        $Page = $this->invoke('GetTilePage', 'playlist', '', '', 1, 1);
        $this->assertSame(3, $Page['total']);
        $this->assertSame(['Titel B'], array_column($Page['items'], 't'));
        $this->assertFalse($this->invoke('GetTilePage', 'playlist', 'x', '', 0, 50));
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Ansichten der Datenbank: Übersicht, Alben eines Interpreten, Titel eines Albums. */
    public function testLibraryPages(): void
    {
        $Home = $this->invoke('GetTilePage', 'home', '', '', 0, 50);
        $this->assertSame(['artists', 'albums', 'songs', 'genres', 'playlists', 'folder', 'menu', 'radios', 'apps'], array_column($Home['items'], 'open'));
        $this->assertSame('favorites|', $Home['items'][6]['to']);

        $Albums = $this->invoke('GetTilePage', 'albums', 'artist_id:14672', '', 0, 2);
        $this->assertSame(4, $Albums['total']);
        $this->assertSame(
            ['k' => 'album', 'id' => '11849', 't' => 'Eins', 's' => 'Interpret A · 2002', 'img' => 'music/ac704a96/cover', 'open' => 'songs', 'to' => 'album_id:11849', 'queue' => true],
            $Albums['items'][0]
        );
        $Songs = $this->invoke('GetTilePage', 'songs', 'album_id:11956', '', 0, 2);
        $this->assertSame(7, $Songs['total']);
        $this->assertSame(['Erster Titel', 708, 1], [$Songs['items'][0]['t'], $Songs['items'][0]['d'], $Songs['items'][0]['no']]);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Playlisten, Ordner, Suche und Favoriten. */
    public function testMorePages(): void
    {
        $Playlists = $this->invoke('GetTilePage', 'playlists', '', '', 0, 2);
        $this->assertSame(['k' => 'playlist', 'id' => '241857', 't' => 'Morgens', 'open' => 'tracks', 'to' => '241857', 'queue' => true], $Playlists['items'][0]);
        $Tracks = $this->invoke('GetTilePage', 'tracks', '241857', '', 1, 2);
        $this->assertSame(['Titel B', 'Titel C'], array_column($Tracks['items'], 't'));

        $Folder = $this->invoke('GetTilePage', 'folder', '5', '', 0, 2);
        $this->assertSame(['folder', 'song'], array_column($Folder['items'], 'k'));
        $this->assertSame('folder', $Folder['items'][0]['open']);
        $this->assertArrayNotHasKey('open', $Folder['items'][1]);

        $Search = $this->invoke('GetTilePage', 'home', '', 'lion', 0, 2);
        $this->assertSame(['Albums', 'Albums', 'Tracks', 'Tracks'], array_column($Search['items'], 'h'));
        $this->assertSame(4, $Search['total']);

        $Favorites = $this->invoke('GetTilePage', 'menu', 'favorites|', '', 0, 2);
        $this->assertSame(13, $Favorites['total']);
        $this->assertSame(['k' => 'menu', 'id' => 'favorites|0', 't' => 'Lied', 'img' => 'music/220161/cover.png', 'queue' => true], $Favorites['items'][0]);
        $this->assertSame(['menu', 'favorites|1'], [$Favorites['items'][1]['open'], $Favorites['items'][1]['to']]);
        $Radio = $this->invoke('GetTilePage', 'menu', 'local|', '', 0, 2);
        $this->assertSame(['Sender Eins', 'Mehr'], array_column($Radio['items'], 't'));
        // Ein Sucheintrag einer App öffnet eine Ebene, die erst nach einer Eingabe anfragt (ask)
        $Search = $this->invoke('GetTilePage', 'menu', 'search|', '', 0, 3);
        $this->assertSame(['k' => 'menu', 'id' => 'search|0', 't' => 'Neue Suche', 'img' => '', 'open' => 'menu', 'to' => 'search|0', 'ask' => true, 'i' => 'magnifying-glass'], $Search['items'][0]);
        $this->assertArrayNotHasKey('ask', $Search['items'][1]);
        $this->assertSame('search|1', $Search['items'][1]['to']);
        $this->assertTrue($Search['items'][2]['off']);
        // Episoden eines Podcasts liefern title statt name
        $this->assertSame('Hinweis', $Search['items'][2]['t']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Unbekannte Ansichten und Kennungen, die keine sind, gehen nicht an den LMS. */
    public function testInvalidViews(): void
    {
        foreach ([['nothing', ''], ['albums', 'artist_id:1 x'], ['albums', 'foo:1'], ['songs', '7'], ['tracks', 'abc'], ['folder', '1.5'], ['menu', 'favorites'], ['menu', 'bad cmd|1'], ['artists', '1'], ['home', '1']] as [$View, $Id]) {
            $this->assertFalse($this->invoke('GetTilePage', $View, $Id, '', 0, 2), $View . ' ' . $Id);
        }
        $this->assertSame([], $this->Errors);
    }

    /** Abspielen ersetzt die Playlist, Anhängen und Als Nächstes fügen ein. */
    public function testPlayItems(): void
    {
        $Cases = [
            ['TileStart', ['album', '11849'], 'playlistcontrol cmd:load album_id:11849'],
            ['TileQueue', ['song', '216046'], 'playlistcontrol cmd:add track_id:216046'],
            ['TileNext', ['playlist', '241857'], 'playlistcontrol cmd:insert playlist_id:241857'],
            ['TileQueue', ['folder', '-213980688'], 'playlistcontrol cmd:add folder_id:-213980688'],
            ['TileStart', ['menu', 'favorites|1.0'], 'favorites playlist play item_id:1.0'],
            ['TileQueue', ['menu', 'local|0'], 'local playlist add item_id:0'],
            ['TileNext', ['menu', 'local|3_such text.1'], 'local playlist insert item_id:3_such text.1']
        ];
        foreach ($Cases as [$Mode, $Request, $Expected]) {
            $Command = $this->invoke('GetLibraryTileCommand', $Mode, $Request);
            $this->assertSame($Expected, implode(' ', array_map('rawurldecode', array_merge($Command->Command, $Command->Data))));
            // Diese Befehle gehen über die eigene Verbindung, nicht über den Splitter
            $this->assertSame([], $this->act($Mode, json_encode($Request)));
        }
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testInvalidItems(): void
    {
        foreach ([['album', 'x'], ['view', 'albums'], ['app', 'local'], ['menu', 'favorites|'], ['menu', 'favorites'], ['song', '1; clear']] as $Request) {
            $this->Errors = [];
            $this->assertSame([], $this->act('TileStart', json_encode($Request)), implode(' ', $Request));
            $this->assertSame(['Invalid Value.'], $this->Errors);
        }
    }

    /** Springen, Entfernen und Verschieben prüfen vorher, ob an der Stelle noch derselbe Titel steht. */
    public function testTrackActions(): void
    {
        $Start = $this->invoke('GetTileData')['plrev'];
        $this->assertSame([self::Player . 'playlist index 0'], $this->act('TileGoTo', json_encode([0, 'Titel A'])));
        $this->assertSame($Start, $this->invoke('GetTileData')['plrev']);
        $this->assertSame([self::Player . 'playlist delete 2'], $this->act('TileRemove', json_encode([2, 'Sender C'])));
        $this->assertSame([self::Player . 'playlist move 0 2'], $this->act('TileMove', json_encode([0, 2, 'Titel A'])));
        // Nach einer eigenen Änderung liest die Kachel neu, auch wenn die Anzahl der Titel gleich bleibt
        $this->assertSame($Start + 2, $this->invoke('GetTileData')['plrev']);
        $this->assertSame([], $this->Errors);

        // Die Kachel zeigt eine ältere Liste: nichts ausführen, neu lesen lassen
        $Before = $this->invoke('GetTileData')['plrev'];
        $this->assertSame([], $this->act('TileRemove', json_encode([0, 'Titel B'])));
        $this->assertSame([], $this->act('TileMove', json_encode([7, 0, 'Titel A'])));
        $this->assertSame($Before + 2, $this->invoke('GetTileData')['plrev']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testShuffle(): void
    {
        $Before = $this->invoke('GetTileData')['plrev'];
        $this->assertSame([self::Player . 'playlist shuffle 2'], $this->act('TileShuffle', 2));
        // Die Reihenfolge hat sich geändert: Die Kachel liest neu
        $this->assertSame($Before + 1, $this->invoke('GetTileData')['plrev']);
        $this->assertSame([], $this->Errors);
        foreach ([3, -1, '1', true] as $Value) {
            $this->Errors = [];
            $this->assertSame([], $this->act('TileShuffle', $Value));
            $this->assertSame(['Invalid Value.'], $this->Errors);
        }
        $this->assertNoPhpErrors();
    }

    public function testInvalidTrackRequests(): void
    {
        $Invalid = [['TileGoTo', 'x'], ['TileGoTo', json_encode([-1, 'Titel A'])], ['TileGoTo', json_encode(['0', 'Titel A'])], ['TileRemove', json_encode([0])], ['TileRemove', 3],
            ['TileMove', json_encode([0, 'Titel A'])], ['TileMove', json_encode([1, 1, 'Titel B'])], ['TileSave', ''], ['TileSave', "a\nb"], ['TileSave', '../x'], ['TileSave', str_repeat('a', 101)], ['TileSave', ['x']]];
        foreach ($Invalid as [$Ident, $Value]) {
            $this->Errors = [];
            $this->assertSame([], $this->act($Ident, $Value), $Ident);
            $this->assertSame(['Invalid Value.'], $this->Errors, $Ident);
        }
        $this->Errors = [];
        $this->act('Unknown', true);
        $this->assertSame(['Invalid Ident'], $this->Errors);
    }

    public function testClearAndSave(): void
    {
        $this->assertSame([self::Player . 'playlist clear'], $this->act('TileClear', true));
        $this->assertSame([self::Player . 'playlist save Mein%20Mix silent%3A1'], $this->act('TileSave', ' Mein Mix '));
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Ereignisse der Playlist starten nur den Timer; erst er liest den Stand neu. */
    public function testPlaylistEvent(): void
    {
        $this->receive($this->iid, self::Event . 'playlist newsong Titel%20B 1');
        $this->assertSame(\SqueezeBox\Playlist\Timer::Delay, $this->invoke('GetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged));
        $this->act('TileChanged', true);
        $this->assertSame(0, $this->invoke('GetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged));
        $this->assertSame(1, $this->invoke('GetTileData')['cur']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Meldet sich der Player ab, ist die Instanz inaktiv und die Kachel bietet keine Bedienung an. */
    public function testClientEvents(): void
    {
        $this->receive($this->iid, self::Event . 'client disconnect');
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($this->iid)['InstanceStatus']);
        $this->assertFalse($this->invoke('GetTileData')['online']);
        $this->assertSame(0, $this->invoke('GetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged));
        $this->receive($this->iid, self::Event . 'client reconnect');
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->iid)['InstanceStatus']);
        $this->assertSame(\SqueezeBox\Playlist\Timer::Delay, $this->invoke('GetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged));
        $this->assertNoPhpErrors();
    }

    /** Der Datenfluss-Filter lässt nur playlist und client des eigenen Players durch. */
    public function testReceiveFilter(): void
    {
        $Code = file_get_contents(__DIR__ . '/../SqueezeBoxPlaylist/module.php');
        $this->assertStringContainsString('\'","Command":\["(?:playlist|client|sync|prefset)"\'', $Code);
        $Pattern = '/.*"Address":"' . preg_quote(self::PlayerAddress) . '","Command":\["(?:playlist|client|sync|prefset)".*/';
        $Json = fn (string $Line): string => (new \SqueezeBox\LMSResponse($Line))->ToJSONStringForDevice();
        $this->assertMatchesRegularExpression($Pattern, $Json(self::Event . 'playlist clear'));
        $this->assertMatchesRegularExpression($Pattern, $Json(self::Event . 'client disconnect'));
        $this->assertDoesNotMatchRegularExpression($Pattern, $Json(self::Event . 'mixer volume 42'));
        $this->assertDoesNotMatchRegularExpression($Pattern, $Json('00%3A04%3A20%3A00%3A00%3A02 playlist clear'));
    }

    /** In einer Sync-Gruppe meldet der LMS Titelwechsel nur für den Master: dessen Playlist-Ereignisse kommen mit an. */
    public function testSyncGroupFilter(): void
    {
        $Other = '00%3A04%3A20%3A00%3A00%3A02 ';
        $Json = fn (string $Line): string => (new \SqueezeBox\LMSResponse($Line))->ToJSONStringForDevice();
        $this->invoke('SetEventFilter', ['00:04:20:00:00:02']);
        $Pattern = '/' . $this->invoke('GetReceiveDataFilter') . '/';
        $this->assertMatchesRegularExpression($Pattern, $Json($Other . 'playlist newsong Titel 3'));
        $this->assertMatchesRegularExpression($Pattern, $Json(self::Event . 'playlist index %2B1'));
        $this->assertMatchesRegularExpression($Pattern, $Json(self::Event . 'prefset server syncgroupid 1'));
        $this->assertDoesNotMatchRegularExpression($Pattern, $Json($Other . 'client disconnect'));
        $this->assertDoesNotMatchRegularExpression($Pattern, $Json('00%3A04%3A20%3A00%3A00%3A03 playlist newsong Titel 3'));

        // Das Ereignis des Masters startet das Neulesen, die Abmeldung eines anderen Players ändert den Status nicht
        $this->receive($this->iid, $Other . 'playlist newsong Titel 3');
        $this->assertSame(\SqueezeBox\Playlist\Timer::Delay, $this->invoke('GetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged));
        $this->callReceiveData($this->iid, $Json($Other . 'client disconnect'));
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->iid)['InstanceStatus']);
        // Andere Einstellungen des Players lösen nichts aus
        $this->invoke('SetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged, 0);
        $this->callReceiveData($this->iid, $Json(self::Event . 'prefset server volume 30'));
        $this->assertSame(0, $this->invoke('GetTimerInterval', \SqueezeBox\Playlist\Timer::TileChanged));

        // Ohne Gruppe nur der eigene Player
        $this->invoke('SetEventFilter', []);
        $this->assertDoesNotMatchRegularExpression('/' . $this->invoke('GetReceiveDataFilter') . '/', $Json($Other . 'playlist newsong Titel 3'));
        $this->assertNoPhpErrors();
    }

    /** Der Konfigurator bietet für jeden Player eine Playlist an. */
    public function testConfiguratorOffersPlaylists(): void
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/../LMSConfigurator/form.json'), true);
        $this->assertSame('Playlists', $Form['actions'][3]['items'][0]['name']);
        $Code = file_get_contents(__DIR__ . '/../LMSConfigurator/module.php');
        $this->assertStringContainsString("\$Form['actions'][3]['items'][0]['values'] = \$PlaylistValues;", $Code);
        $this->assertStringContainsString('\SqueezeBox\GUID::Playlist', $Code);
        $this->assertSame(self::PlaylistID, \SqueezeBox\GUID::Playlist);
    }

    private function createPlaylist(string $Address): int
    {
        $iid = IPS_CreateInstance(self::PlaylistID);
        IPS_ConnectInstance($iid, $this->splitter);
        IPS_SetConfiguration($iid, json_encode(['Address' => $Address]));
        $this->apply($iid);
        return $iid;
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

    /** Zeilen, die seit dem letzten Aufruf über den Splitter an den LMS gingen. */
    private function sent(): array
    {
        $IO = IPS\InstanceManager::getInstanceInterface($this->io);
        $Lines = $IO->Sent;
        $IO->Sent = [];
        return $Lines;
    }

    private function act(string $Ident, mixed $Value): array
    {
        $this->sent();
        $this->call($this->iid, 'RequestAction', $Ident, $Value);
        return $this->sent();
    }
}
