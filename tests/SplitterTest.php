<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Tests der Splitter-Instanz gegen einen simulierten LMS.
 *
 * Der Splitter nutzt zwei Wege: Befehle über den IO (hier TestIO, das sofort antwortet) und eine eigene
 * TCP-Verbindung für Anmeldung und Abfragen (hier tests/FakeLMS/server.php als eigener Prozess auf 127.0.0.1).
 */
class SplitterTest extends ModuleTestCase
{
    private const TestIOID = '{5B0E1D5C-3F0A-4C0B-9E55-0C6A7B0E9A02}';

    /** @var resource|null Prozess des simulierten LMS. */
    private static $Process = null;

    /** @var int Port des simulierten LMS. */
    private static int $Port = 0;

    private int $io;
    private int $iid;

    public static function setUpBeforeClass(): void
    {
        self::$Process = proc_open(
            [PHP_BINARY, __DIR__ . '/FakeLMS/server.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $Pipes
        );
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
    }

    /** Verbinden: Anmeldung, Version und Anzahl der Player werden gelesen, die Instanz ist aktiv. */
    public function testConnect(): void
    {
        $this->assertSame('', $this->connect(self::$Port));
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->iid)['InstanceStatus']);
        $Values = $this->values($this->iid);
        $this->assertSame('9.1.1', $Values['Version']);
        $this->assertSame(2, $Values['Players']);
        $Sent = IPS\InstanceManager::getInstanceInterface($this->io)->Sent;
        $this->assertSame('login', $Sent[0], 'Anmeldung über den IO (ohne Zugangsdaten)');
        $this->assertContains('listen 1', $Sent);
        $this->assertNoPhpErrors();
    }

    /** Ist der LMS nicht erreichbar, meldet ApplyChanges den Fehler und setzt den Fehlerstatus. */
    public function testConnectFails(): void
    {
        // Port 1 ist auf dem lokalen Rechner geschlossen.
        $Output = $this->connect(1);
        $this->assertStringStartsWith('No answer from LMS', $Output);
        $this->assertSame(1, substr_count($Output, PHP_EOL), $Output);
        $this->assertSame(IS_EBASE + 4, IPS_GetInstance($this->iid)['InstanceStatus']);
        // Eine inaktive Instanz meldet bei jeder Abfrage den Grund.
        $this->assertFalse($this->call($this->iid, 'GetGenres'));
        $this->assertSame('Instance inactive.' . PHP_EOL, $this->Output);
        $this->assertNoPhpErrors();
    }

    /** Abfragen über die direkte Verbindung liefern die Daten nach ID geschlüsselt. */
    public function testGetGenres(): void
    {
        $this->connect(self::$Port);
        $this->assertEquals([3 => 'Rock', 1 => 'Pop'], $this->call($this->iid, 'GetGenres'));
        $this->assertSame('', $this->Output);
        $this->assertNoPhpErrors();
    }

    /** Befehle über den IO: Die Antwort wird der Anfrage zugeordnet. */
    public function testSendViaIO(): void
    {
        $this->connect(self::$Port);
        $this->assertTrue($this->call($this->iid, 'KeepAlive'));
        $this->assertTrue($this->call($this->iid, 'Rescan'));
        $this->assertSame('', $this->Output);
        $this->assertNoPhpErrors();
    }

    /** Ereignisse des Servers aktualisieren die Statusvariablen. */
    public function testServerEvents(): void
    {
        $this->connect(self::$Port);
        $IO = IPS\InstanceManager::getInstanceInterface($this->io);
        $IO->Push('rescan');
        $this->assertSame(2, $this->values($this->iid)['RescanState']);
        $IO->Push('rescan done');
        $this->assertSame(0, $this->values($this->iid)['RescanState']);
        $this->assertNoPhpErrors();
    }

    /** Ein Ereignis eines Players wird an die Player-Instanz mit dieser Adresse weitergereicht. */
    public function testPlayerEventIsForwarded(): void
    {
        $this->connect(self::$Port);
        $Player = $this->createInstance(self::DeviceID, ['Address' => self::PlayerAddress]);
        IPS_ConnectInstance($Player, $this->iid);
        IPS\InstanceManager::getInstanceInterface($this->io)->Push('00%3A04%3A20%3A00%3A00%3A01 mixer volume 42');
        $this->assertSame(42, $this->values($Player)['Volume']);
        $this->assertNoPhpErrors();
    }

    /** Seitenweise Liste: Gesamtzahl hinter den Einträgen, 'rescan:1' gehört nicht zu einem Eintrag, Reihenfolge des LMS bleibt. */
    public function testGenresPage(): void
    {
        $this->connect(self::$Port);
        $this->assertSame(
            ['Start' => 0, 'Total' => 81, 'Items' => [['Id' => 516, 'Genre' => 'A capella'], ['Id' => 559, 'Genre' => 'Alternative']]],
            $this->call($this->iid, 'GetGenresPage', '', 0, 2)
        );
        // Letzte Seite: weniger Einträge als angefragt.
        $Page = $this->call($this->iid, 'GetGenresPage', '', 80, 2);
        $this->assertSame(80, $Page['Start']);
        $this->assertSame([['Id' => 570, 'Genre' => 'World']], $Page['Items']);
        $this->assertSame('', $this->Output);
        $this->assertNoPhpErrors();
    }

    public function testPageWithoutHits(): void
    {
        $this->connect(self::$Port);
        $this->assertSame(['Start' => 0, 'Total' => 0, 'Items' => []], $this->call($this->iid, 'GetArtistsPage', 'nobody', 0, 2));
        $this->assertSame('', $this->Output);
    }

    public function testAlbumsPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetAlbumsPage', 14672, '', 0, 2);
        $this->assertSame(4, $Page['Total']);
        $this->assertSame(
            ['Id' => 11849, 'Album' => 'Eins', 'Year' => 2002, 'Artwork_track_id' => 'ac704a96', 'Artist_id' => 14672, 'Artist' => 'Interpret A'],
            $Page['Items'][0]
        );
        $this->assertSame('Zwei: Teil 2', $Page['Items'][1]['Album']);
        $this->assertNoPhpErrors();
    }

    /** Titel eines Albums werden nach Titelnummer angefragt. */
    public function testSongsPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetSongsPage', 0, 0, 11956, '', 0, 2);
        $this->assertSame(7, $Page['Total']);
        $this->assertCount(2, $Page['Items']);
        $this->assertSame('Erster Titel', $Page['Items'][0]['Title']);
        $this->assertSame(708, $Page['Items'][0]['Duration']);
        $this->assertSame(2, $Page['Items'][1]['Tracknum']);
        $this->assertNoPhpErrors();
    }

    public function testPlaylistsPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetPlaylistsPage', '', 0, 2);
        $this->assertSame(30, $Page['Total']);
        $this->assertSame(['Id' => 241857, 'Playlist' => 'Morgens', 'Url' => 'file:///music/Playlist/Morgens.m3u'], $Page['Items'][0]);
        $this->assertNoPhpErrors();
    }

    /** Titel einer Playlist tragen ihre Position, auch während eines Scans. */
    public function testPlaylistPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetPlaylistPage', 241857, 1, 2);
        $this->assertSame(56, $Page['Total']);
        $this->assertSame([1, 2], array_column($Page['Items'], 'Index'));
        $this->assertSame(['Titel B', 'Titel C'], array_column($Page['Items'], 'Title'));
        $this->assertNoPhpErrors();
    }

    public function testDirectoryPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetDirectoryPage', 5, 0, 2);
        $this->assertSame(259, $Page['Total']);
        $this->assertSame([-213980688, 240001], array_column($Page['Items'], 'Id'));
        $this->assertSame(['folder', 'track'], array_column($Page['Items'], 'Type'));
        $this->assertNoPhpErrors();
    }

    /** Suche: je Kategorie eigene Trefferzahl, Kategorien ohne Treffer sind leer. */
    public function testSearchPage(): void
    {
        $this->connect(self::$Port);
        $Result = $this->call($this->iid, 'SearchPage', 'lion', 0, 2);
        $this->assertSame(7, $Result['Total']);
        $this->assertSame(['Total' => 0, 'Items' => []], $Result['Contributors']);
        $this->assertSame(3, $Result['Albums']['Total']);
        $this->assertSame([['Album_id' => 13304, 'Album' => 'Album Eins'], ['Album_id' => 11498, 'Album' => 'Album Zwei']], $Result['Albums']['Items']);
        $this->assertSame(4, $Result['Tracks']['Total']);
        $this->assertSame('SPACE LION', $Result['Tracks']['Items'][1]['Track']);
        $this->assertNoPhpErrors();
        $this->assertFalse($this->call($this->iid, 'SearchPage', '', 0, 2));
        $this->assertSame(['Value can not be empty.'], $this->Errors);
    }

    /** Favoriten sind verschachtelt: Ordner haben Hasitems, ihre Einträge eine Id mit Punkt. */
    public function testFavoritesPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetFavoritesPage', '', 0, 2);
        $this->assertSame(13, $Page['Total']);
        $this->assertSame('music/220161/cover.png', $Page['Items'][0]['Image']);
        $this->assertTrue($Page['Items'][0]['Isaudio']);
        $this->assertSame(1, $Page['Items'][1]['Id']);
        $this->assertTrue($Page['Items'][1]['Hasitems']);
        $Folder = $this->call($this->iid, 'GetFavoritesPage', '1', 0, 2);
        $this->assertSame(1, $Folder['Total']);
        $this->assertSame('1.0', $Folder['Items'][0]['Id']);
        $this->assertNoPhpErrors();
    }

    /** Radios und Apps: Die Gesamtzahl steht vor den Einträgen. */
    public function testRadioPage(): void
    {
        $this->connect(self::$Port);
        $Page = $this->call($this->iid, 'GetRadioOrAppDataPage', 'local', '', '', 0, 2);
        $this->assertSame(9, $Page['Total']);
        $this->assertSame(['Sender Eins', 'Mehr'], array_column($Page['Items'], 'Name'));
        $this->assertNoPhpErrors();
        $this->assertFalse($this->call($this->iid, 'GetRadioOrAppDataPage', '', '', '', 0, 2));
        $this->assertSame(['Cmd can not be empty.'], $this->Errors);
    }

    /** Start und Anzahl werden geprüft, bevor etwas gesendet wird. */
    public function testPageLimits(): void
    {
        $this->connect(self::$Port);
        $this->assertFalse($this->call($this->iid, 'GetGenresPage', '', -1, 2));
        $this->assertFalse($this->call($this->iid, 'GetGenresPage', '', 0, 0));
        $this->assertFalse($this->call($this->iid, 'GetGenresPage', '', 0, 501));
        $this->assertSame(['Start out of range.', 'Count out of range.', 'Count out of range.'], $this->Errors);
    }

    /**
     * Verbindet den Splitter mit dem simulierten LMS.
     *
     * @param int $Port Port des LMS; ein geschlossener Port simuliert einen nicht erreichbaren Server.
     * @return string Ausgaben von ApplyChanges.
     */
    private function connect(int $Port): string
    {
        IPS_SetConfiguration($this->iid, json_encode(['Port' => $Port]));
        ob_start();
        try {
            IPS_ApplyChanges($this->iid);
        } finally {
            $Output = (string) ob_get_clean();
        }
        return $Output;
    }
}
