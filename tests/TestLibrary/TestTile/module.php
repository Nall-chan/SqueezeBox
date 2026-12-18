<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace SqueezeboxTestTile {?>' . file_get_contents(__DIR__ . '/../../../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace SqueezeboxTestTile {?>' . file_get_contents(__DIR__ . '/../../../libs/helper/SemaphoreHelper.php') . '}');
require_once __DIR__ . '/../../../libs/LibraryConsts.php';
require_once __DIR__ . '/../../../libs/SqueezeBoxTile.php';
require_once __DIR__ . '/../../../libs/SqueezeBoxTileBrowser.php';

/**
 * Modul für Unit-Tests der gemeinsamen Kachel-Traits: liefert feste Daten statt eines LMS und sammelt die Nachrichten an die Kachel.
 *
 * @property array $Multi_TilePaths
 * @property null|int $TileCount
 * @property int $TileRevision
 */
class SqueezeboxTestTile extends IPSModuleStrict
{
    use \SqueezeBox\TileBrowser;
    use \SqueezeboxTestTile\BufferHelper;
    use \SqueezeboxTestTile\Semaphore;

    /** Anzahl der Alben der Testdaten. */
    public const Albums = 120;

    /** Kleinstes gültiges PNG (1 × 1 Pixel). */
    public const Png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var array[] Alle an die Kachel gesendeten Nachrichten. */
    public array $Messages = [];

    /** @var array[] Alle ausgeführten Einträge: [Modus, Angabe]. */
    public array $Executed = [];

    /** @var bool Simuliert die Verbindung zum LMS. */
    public bool $Online = true;

    public function Create(): void
    {
        parent::Create();
        $this->RegisterTileBrowser();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->RegisterTileBrowser();
        $this->RegisterTile();
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if (!$this->ProcessTileAction($Ident, $Value)) {
            echo $this->Translate('Invalid Ident') . PHP_EOL;
        }
    }

    /** Für Tests: Die Datenbank hat sich geändert. */
    public function Changed(): void
    {
        $this->RefreshTileViews();
    }

    protected function PushTileMessage(array $Message): void
    {
        $this->Messages[] = $Message;
    }

    protected function IsTileOnline(): bool
    {
        return $this->Online;
    }

    protected function GetTileTextKeys(): array
    {
        return array_merge(self::$TileBrowserTexts, ['Albums']);
    }

    protected function GetTileTotal(): ?int
    {
        return $this->Online ? self::Albums : null;
    }

    protected function GetTilePage(string $View, string $Id, string $Query, int $Start, int $Count): null|array|false
    {
        if ($View === 'albums') {
            $Items = [];
            for ($i = 1; $i <= self::Albums; $i++) {
                $Items[] = ['k' => 'album', 'id' => (string) $i, 't' => 'Album ' . $i, 's' => 'Interpret', 'img' => ($i == 3) ? '' : 'music/' . $i . '/cover', 'open' => 'songs', 'queue' => true];
            }
            if ($Query !== '') {
                $Items = array_values(array_filter($Items, static fn (array $Item): bool => stripos($Item['t'], $Query) !== false));
            }
            return ['total' => count($Items), 'items' => array_slice($Items, $Start, $Count)];
        }
        if (($View === 'songs') && ($Id === 'error')) {
            return null;
        }
        if (($View === 'songs') && ctype_digit($Id)) {
            return ['total' => 1, 'items' => [['k' => 'song', 'id' => '900' . $Id, 't' => '<Titel> "A" & B', 'd' => 61, 'no' => 1, 'queue' => true]]];
        }
        return false;
    }

    protected function ExecuteTileItem(string $Mode, array $Request): ?bool
    {
        if (!in_array($Request[0], ['album', 'song']) || !ctype_digit($Request[1])) {
            return false;
        }
        $this->Executed[] = [$Mode, $Request];
        return true;
    }

    protected function GetTileImageRaw(string $Path, int $Size): string|false
    {
        if ($Path === 'music/2/cover') {
            // Kein Bild beim LMS: erzeugt wie ein fehlgeschlagener Abruf eine Warnung, die nicht nach außen dringen darf.
            trigger_error('no image', E_USER_WARNING);
            return false;
        }
        return base64_decode(self::Png);
    }
}
