<?php

declare(strict_types=1);

include_once __DIR__ . '/ModuleTestCase.php';

/**
 * Tests der gemeinsamen Kachel-Traits (libs/SqueezeBoxTile.php, libs/SqueezeBoxTileBrowser.php) und der Dateien unter libs/tile.
 * Das Testmodul tests/TestLibrary/TestTile liefert feste Daten und sammelt die Nachrichten an die Kachel.
 */
class TileTest extends ModuleTestCase
{
    private const TestTileID = '{5B0E1D5C-3F0A-4C0B-9E55-0C6A7B0E9A03}';

    private int $iid;

    public function setUp(): void
    {
        parent::setUp();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestLibrary/library.json');
        $this->iid = IPS_CreateInstance(self::TestTileID);
    }

    /** Die Kachel enthält Gerüst, Stil, beide Skripte, das Modulskript und die Daten; kein Platzhalter bleibt stehen. */
    public function testTileHtml(): void
    {
        $Html = $this->call($this->iid, 'GetVisualizationTile');
        $this->assertStringContainsString('window.LMS_CONFIG = {"instance":' . $this->iid, $Html);
        $this->assertStringContainsString('window.LMS = {', $Html);
        $this->assertStringContainsString('LMS.browser = options', $Html);
        $this->assertStringContainsString("tabs: () => [['albums'", $Html);
        $this->assertStringContainsString('"online":true', $Html);
        foreach (['/*CONFIG*/', '/*STYLE*/', '/*CORE*/', '/*MODULE*/'] as $Placeholder) {
            $this->assertStringNotContainsString($Placeholder, $Html, $Placeholder);
        }
        $this->assertNoPhpErrors();
    }

    /** Eingebettete Daten können das Skript nicht verlassen. */
    public function testEmbeddedJsonIsEscaped(): void
    {
        $Html = $this->call($this->iid, 'GetVisualizationTile');
        preg_match('/window\.LMS_CONFIG = (.*?);<\/script>/s', $Html, $Match);
        $this->assertNotEmpty($Match);
        $this->assertStringNotContainsString('<', $Match[1]);
        $this->assertIsArray(json_decode($Match[1], true));
    }

    public function testReloadSendsState(): void
    {
        $Messages = $this->act('TileReload', true);
        $this->assertCount(1, $Messages);
        $this->assertSame('state', $Messages[0]['type']);
        $this->assertSame(['online', 'count', 'rev'], array_keys($Messages[0]['data']));
        $this->assertSame([], $this->Errors);
    }

    /** Die Antwort enthält die Anfrage, damit nur die anfragende Kachel sie übernimmt. */
    public function testPageEchoesRequest(): void
    {
        $Messages = $this->browse(['v' => 'albums', 'id' => '', 'q' => '', 's' => 50, 'n' => 50]);
        $this->assertCount(1, $Messages);
        $Page = $Messages[0];
        $this->assertSame(['page', 'albums', '', '', 50, 50], [$Page['type'], $Page['v'], $Page['id'], $Page['q'], $Page['s'], $Page['n']]);
        $this->assertSame(SqueezeboxTestTile::Albums, $Page['total']);
        $this->assertCount(50, $Page['items']);
        $this->assertSame('Album 51', $Page['items'][0]['t']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    public function testSearch(): void
    {
        $Page = $this->browse(['v' => 'albums', 'id' => '', 'q' => ' Album 12 ', 's' => 0, 'n' => 50])[0];
        // Der Suchtext geht unverändert zurück (Zuordnung in der Kachel), gesucht wird ohne Leerzeichen am Rand.
        $this->assertSame(' Album 12 ', $Page['q']);
        $this->assertSame(['Album 12', 'Album 120'], array_column($Page['items'], 't'));
        $this->assertSame(2, $Page['total']);
    }

    /** Die Seitengröße ist begrenzt, ein negativer Start beginnt vorn. */
    public function testPageLimits(): void
    {
        $Page = $this->browse(['v' => 'albums', 'id' => '', 'q' => '', 's' => -5, 'n' => 100000])[0];
        $this->assertCount(SqueezeboxTestTile::Albums, $Page['items']);
        $this->assertSame('Album 1', $Page['items'][0]['t']);
        $this->assertLessThanOrEqual(500, \SqueezeBox\TileTypes::MaxPage);
    }

    /** Pfade der Bilder bleiben im Modul, die Kachel erhält nur Kennungen. */
    public function testImagePathsStayInModule(): void
    {
        $Page = $this->browse(['v' => 'albums', 'id' => '', 'q' => '', 's' => 0, 'n' => 5])[0];
        $this->assertStringNotContainsString('music/', json_encode($Page));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $Page['items'][0]['img']);
        $this->assertSame('', $Page['items'][2]['img'], 'Eintrag ohne Bild');
        $this->assertNotSame($Page['items'][0]['img'], $Page['items'][1]['img']);
    }

    public function testImage(): void
    {
        $Page = $this->browse(['v' => 'albums', 'id' => '', 'q' => '', 's' => 0, 'n' => 5])[0];
        $Messages = $this->act('TileImage', $Page['items'][0]['img']);
        $this->assertCount(1, $Messages);
        $this->assertSame('image', $Messages[0]['type']);
        $this->assertSame($Page['items'][0]['img'], $Messages[0]['id']);
        $this->assertMatchesRegularExpression('/^data:image\/(webp|png);base64,[A-Za-z0-9+\/=]+$/', $Messages[0]['data']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Ein fehlendes Bild ist kein Fehler: leere Daten, keine Meldung. */
    public function testMissingImage(): void
    {
        $Page = $this->browse(['v' => 'albums', 'id' => '', 'q' => '', 's' => 0, 'n' => 5])[0];
        $Messages = $this->act('TileImage', $Page['items'][1]['img']);
        $this->assertSame('', $Messages[0]['data']);
        $this->assertSame([], $this->Errors);
        $this->assertNoPhpErrors();
    }

    /** Unbekannte Kennungen (z.B. eine ältere Liste) werden still übergangen. */
    public function testUnknownImage(): void
    {
        $this->assertSame([], $this->act('TileImage', '0123456789abcdef'));
        $this->assertSame([], $this->act('TileImage', ['x']));
        $this->assertSame([], $this->Errors);
    }

    public function testUnknownViewIsGone(): void
    {
        $Page = $this->browse(['v' => 'nothing', 'id' => '', 'q' => '', 's' => 0, 'n' => 50])[0];
        $this->assertTrue($Page['gone']);
        $this->assertArrayNotHasKey('items', $Page);
        $this->assertSame([], $this->Errors);
    }

    /** Ein vom Modul bereits gemeldeter Fehler kommt als error bei der Kachel an. */
    public function testErrorPage(): void
    {
        $Page = $this->browse(['v' => 'songs', 'id' => 'error', 'q' => '', 's' => 0, 'n' => 50])[0];
        $this->assertTrue($Page['error']);
        $this->assertArrayNotHasKey('gone', $Page);
    }

    /** Ungültige Anfragen (falscher Typ, fehlendes Feld, kein JSON) lehnt das Modul mit einer Meldung ab. */
    public function testInvalidBrowseRequests(): void
    {
        $Valid = ['v' => 'albums', 'id' => '', 'q' => '', 's' => 0, 'n' => 50];
        $Invalid = ['kein JSON', 42, json_encode(['albums']), json_encode(['s' => '0'] + $Valid), json_encode(['n' => 1.5] + $Valid), json_encode(['id' => 7] + $Valid), json_encode(array_diff_key($Valid, ['q' => 1]))];
        foreach ($Invalid as $Value) {
            $this->Errors = [];
            $this->assertSame([], $this->act('TileBrowse', $Value), is_string($Value) ? $Value : 'Zahl');
            $this->assertSame(['Invalid Value.'], $this->Errors);
        }
        $this->assertNoPhpErrors();
    }

    public function testStartQueueNext(): void
    {
        foreach (['TileStart', 'TileQueue', 'TileNext'] as $Ident) {
            $this->act($Ident, json_encode(['album', '12', 'extra']));
        }
        $this->assertSame([['TileStart', ['album', '12', 'extra']], ['TileQueue', ['album', '12', 'extra']], ['TileNext', ['album', '12', 'extra']]], $this->module()->Executed);
        $this->assertSame([], $this->Errors);
    }

    public function testInvalidItems(): void
    {
        foreach (['kein JSON', json_encode(['album']), json_encode(['album', 12]), json_encode(['k' => 'album', 'id' => '12']), json_encode(['folder', '12']), true] as $Value) {
            $this->Errors = [];
            $this->act('TileStart', $Value);
            $this->assertSame(['Invalid Value.'], $this->Errors);
        }
        $this->assertSame([], $this->module()->Executed);
    }

    /** Nach einer Änderung der Datenbank lesen die Kacheln neu: neue Revision und Anzahl. */
    public function testRefreshRaisesRevision(): void
    {
        $Before = $this->act('TileReload', true)[0]['data'];
        $this->assertNull($Before['count']);
        $this->module()->Messages = [];
        $this->call($this->iid, 'Changed');
        $After = $this->module()->Messages[0]['data'];
        $this->assertSame($Before['rev'] + 1, $After['rev']);
        $this->assertSame(SqueezeboxTestTile::Albums, $After['count']);
    }

    /** Ohne Verbindung bleibt die bekannte Anzahl stehen. */
    public function testOfflineKeepsCount(): void
    {
        $this->call($this->iid, 'Changed');
        $this->module()->Online = false;
        $this->module()->Messages = [];
        $this->call($this->iid, 'Changed');
        $Data = $this->module()->Messages[0]['data'];
        $this->assertFalse($Data['online']);
        $this->assertSame(SqueezeboxTestTile::Albums, $Data['count']);
    }

    /** Regeln aus kachel-html-sdk.md und kachel-design.md, die sich am Quelltext prüfen lassen. */
    public function testTileSourceRules(): void
    {
        $Css = file_get_contents(__DIR__ . '/../libs/tile/tile.css');
        $Js = file_get_contents(__DIR__ . '/../libs/tile/tile.js');
        // color-scheme nie an der ganzen Seite, sonst zeichnet der Browser das iframe im dunklen Design deckend.
        $this->assertDoesNotMatchRegularExpression('/(html|:root|body)[^{}]*\{[^}]*color-scheme/', $Css);
        $this->assertStringNotContainsString('colorScheme', $Js);
        // Workaround für Browser-„Zurück“ steht vor allem anderen.
        $this->assertLessThan(strpos($Js, 'window.LMS = {'), strpos($Js, "nav.type === 'back_forward'"));
        // Erst mit den Daten aus TileReload zeichnen.
        $this->assertStringContainsString("LMS.act('TileReload', true)", $Js);
        // Feste Farben nur als Rückfallwert in var(--…, #…) bzw. in den Variablen von :root.
        $Rules = preg_replace('/:root\s*\{[^}]*\}/', '', $Css);
        $Rules = preg_replace('/var\(--[a-z-]+,\s*#[0-9a-fA-F]{3,8}\)/', '', $Rules);
        // Schatten sind halbtransparentes Schwarz und keine Farbe des Designs.
        $Rules = preg_replace('/box-shadow:[^;}]*/', '', $Rules);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $Rules, 'feste Farbe außerhalb von :root');
        // Keine Reste der Vorlage.
        foreach (['tile.html', 'tile.css', 'tile.js', 'browser.js'] as $File) {
            $this->assertDoesNotMatchRegularExpression('/kodi/i', file_get_contents(__DIR__ . '/../libs/tile/' . $File), $File);
        }
    }

    /** Die Aktionen im Skript heißen wie die Konstanten des Moduls. */
    public function testActionNamesMatchScripts(): void
    {
        $Js = file_get_contents(__DIR__ . '/../libs/tile/tile.js') . file_get_contents(__DIR__ . '/../libs/tile/browser.js');
        preg_match_all("/(?:LMS\.act\('|data-act=\")(Tile[A-Za-z]+)/", $Js, $Matches);
        $Known = (new ReflectionClass(\SqueezeBox\TileActions::class))->getConstants();
        $this->assertNotEmpty($Matches[1]);
        foreach (array_unique($Matches[1]) as $Ident) {
            $this->assertContains($Ident, $Known, $Ident);
        }
    }

    private function module(): SqueezeboxTestTile
    {
        return IPS\InstanceManager::getInstanceInterface($this->iid);
    }

    /** Sendet eine Aktion der Kachel und liefert die dabei entstandenen Nachrichten. */
    private function act(string $Ident, mixed $Value): array
    {
        $this->module()->Messages = [];
        $this->call($this->iid, 'RequestAction', $Ident, $Value);
        return $this->module()->Messages;
    }

    private function browse(array $Request): array
    {
        return $this->act('TileBrowse', json_encode($Request));
    }
}
