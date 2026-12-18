<?php

declare(strict_types=1);

namespace SqueezeBox;

/**
 * Instanz-Kachel zum Durchsuchen der Datenbank des LMS.
 *
 * Ergänzt den Trait Tile: Die Kachel fordert jede Ansicht seitenweise an (`TileBrowse`) und erhält sie als Nachricht `page`.
 * Alle geöffneten Kacheln einer Instanz erhalten jede Nachricht. Welche Ansicht offen ist, weiß deshalb nur die Kachel,
 * sie übernimmt nur Antworten auf ihre eigene Anfrage (Skript: `libs/tile/browser.js`).
 * Pfade der Bilder bleiben im Modul, die Kachel erhält dafür Kennungen (`RegisterTilePaths`).
 *
 * Das Modul muss die Traits BufferHelper und Semaphore (lock/unlock) aus `libs/helper` einbinden.
 *
 * Übernommen aus der Library Kodi (`libs/KodiTileBrowser.php`, gleicher Autor, gleiche Lizenz) und angepasst.
 *
 * @package       Squeezebox
 * @file          SqueezeBoxTileBrowser.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.30
 *
 * @property array $Multi_TilePaths Pfade der Bilder je Kennung, die zuletzt verwendeten am Ende
 * @property null|int $TileCount Anzahl für die kleinste Kachel, null = unbekannt
 * @property int $TileRevision Ändert sich, sobald offene Kacheln ihre Ansicht neu lesen müssen
 */
trait TileBrowser
{
    use Tile;

    /**
     * Texte des gemeinsamen Skripts (browser.js).
     *
     * @var string[]
     */
    private static array $TileBrowserTexts = ['Back', 'Add to playlist', 'Reload', 'Loading …', 'Could not be loaded', 'No entries', 'No matches', 'LMS unreachable', 'Play', 'Append', 'Play next', 'Entry', 'Track', 'Tracks'];

    /**
     * Initialisiert die Puffer. Aus Create und ApplyChanges aufrufen.
     *
     * @return void
     */
    protected function RegisterTileBrowser(): void
    {
        $this->Multi_TilePaths = [];
        $this->TileCount = null;
        $this->TileRevision = time();
    }

    /**
     * Verarbeitet die Aktionen der Kachel. Aus RequestAction aufrufen.
     *
     * @param string $Ident Der Ident der Aktion.
     * @param mixed $Value Der Wert der Aktion.
     * @return bool true, wenn es eine Aktion der Kachel war.
     */
    protected function ProcessTileAction(string $Ident, mixed $Value): bool
    {
        switch ($Ident) {
            case \SqueezeBox\TileActions::Reload:
                $this->PushTile();
                return true;
            case \SqueezeBox\TileActions::Image:
                $this->SendTileImage($Value);
                return true;
            case \SqueezeBox\TileActions::Browse:
                $this->SendTilePage($Value);
                return true;
            case \SqueezeBox\TileActions::Start:
            case \SqueezeBox\TileActions::Queue:
            case \SqueezeBox\TileActions::Next:
                $this->RunTileItem($Ident, $Value);
                return true;
        }
        return false;
    }

    /**
     * Daten für die Kachel. Den Inhalt der Ansicht fordert die Kachel selbst an.
     *
     * @return array Die Daten der Kachel.
     */
    protected function GetTileData(): array
    {
        return [
            'online' => $this->IsTileOnline(),
            'count'  => $this->TileCount,
            'rev'    => $this->TileRevision
        ];
    }

    /**
     * Skript der Kachel: gemeinsames Skript zum Durchsuchen und das des Moduls.
     *
     * @return string
     */
    protected function GetTileScript(): string
    {
        return (string) file_get_contents(__DIR__ . '/tile/browser.js') . $this->GetTileModuleScript();
    }

    /**
     * Pfad eines Bildes, das in einer der letzten Ansichten vorkam.
     *
     * @param mixed $Id Kennung des Bildes.
     * @return string Pfad beim LMS, leer wenn unbekannt.
     */
    protected function GetTileImagePath(mixed $Id): string
    {
        return is_string($Id) ? ($this->GetTilePaths()[$Id] ?? '') : '';
    }

    /**
     * Merkt sich Pfade von Bildern und liefert ihre Kennungen.
     *
     * @param string[] $Paths Pfade beim LMS, leere bleiben leer.
     * @return string[] Kennungen mit denselben Schlüsseln.
     */
    protected function RegisterTilePaths(array $Paths): array
    {
        $Ids = array_map(fn (string $Path): string => $Path === '' ? '' : $this->GetTileImageId($Path), $Paths);
        $New = [];
        foreach ($Ids as $Key => $Id) {
            if ($Id !== '') {
                $New[$Id] = $Paths[$Key];
            }
        }
        if ((count($New) > 0) && $this->lock(\SqueezeBox\TileTypes::LockPaths)) {
            try {
                // Verwendete Einträge ans Ende, die ältesten entfallen
                $Known = array_diff_key($this->Multi_TilePaths ?: [], $New);
                $this->Multi_TilePaths = array_slice($Known + $New, -\SqueezeBox\TileTypes::MaxPaths, null, true);
            } finally {
                $this->unlock(\SqueezeBox\TileTypes::LockPaths);
            }
        }
        return $Ids;
    }

    /**
     * Liest die Anzahl neu und lässt alle offenen Kacheln ihre Ansicht neu anfordern.
     * Aufrufen, wenn sich die Datenbank geändert hat (z.B. nach einem Scan) oder die Verbindung wieder steht.
     *
     * @return void
     */
    protected function RefreshTileViews(): void
    {
        $this->TileCount = $this->GetTileTotal() ?? $this->TileCount;
        $this->TileRevision = $this->TileRevision + 1;
        $this->PushTile();
    }

    /**
     * Ist der LMS erreichbar? Ohne Verbindung bietet die Kachel keine Bedienung an.
     *
     * @return bool
     */
    abstract protected function IsTileOnline(): bool;

    /**
     * Liefert eine Seite einer Ansicht.
     *
     * @param string $View Die Ansicht.
     * @param string $Id Der geöffnete Eintrag, leer in der obersten Ebene.
     * @param string $Query Suchtext, leer = alle.
     * @param int $Start Erster Eintrag.
     * @param int $Count Anzahl der Einträge.
     * @return null|array|false Array mit 'total' und 'items', false bei unbekannter Ansicht, null bei einem bereits gemeldeten Fehler.
     *   Felder eines Eintrags: k Art, id, t Name; optional s Nebenzeile, d Dauer, no Nummer, n Anzahl der Titel, h Überschrift,
     *   img Pfad des Bildes, open Ansicht beim Anklicken, queue an die Playlist anhängen möglich
     */
    abstract protected function GetTilePage(string $View, string $Id, string $Query, int $Start, int $Count): null|array|false;

    /**
     * Anzahl für die kleinste Kachel.
     *
     * @return null|int Die Anzahl oder null bei Fehler.
     */
    abstract protected function GetTileTotal(): ?int;

    /**
     * Spielt einen Eintrag ab bzw. fügt ihn in die Playlist ein.
     *
     * @param string $Mode Start (Playlist ersetzen und abspielen), Queue (anhängen) oder Next (als Nächstes), siehe TileActions.
     * @param array $Request Angabe der Kachel: [Art, Kennung, …].
     * @return null|bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    abstract protected function ExecuteTileItem(string $Mode, array $Request): ?bool;

    /**
     * Alle bekannten Pfade. Puffer dieser Größe sind geteilt und werden deshalb nur mit Sperre gelesen.
     *
     * @return array Pfade je Kennung.
     */
    private function GetTilePaths(): array
    {
        if (!$this->lock(\SqueezeBox\TileTypes::LockPaths)) {
            return [];
        }
        try {
            return $this->Multi_TilePaths ?: [];
        } finally {
            $this->unlock(\SqueezeBox\TileTypes::LockPaths);
        }
    }

    /**
     * Beantwortet die Anfrage der Kachel nach einer Seite. Die Antwort enthält die Anfrage, damit nur die richtige Kachel sie
     * übernimmt, und kommt auch bei einem Fehler.
     *
     * @param mixed $Value JSON-Text mit v Ansicht, id, q Suchtext, s erster Eintrag und n Anzahl.
     * @return void
     */
    private function SendTilePage(mixed $Value): void
    {
        $Request = is_string($Value) ? json_decode($Value, true) : null;
        if (!is_array($Request) || !is_string($Request['v'] ?? null) || !is_string($Request['id'] ?? null) || !is_string($Request['q'] ?? null) ||
            !is_int($Request['s'] ?? null) || !is_int($Request['n'] ?? null)) {
            echo $this->Translate('Invalid Value.') . PHP_EOL;
            return;
        }
        $Start = max(0, $Request['s']);
        $Count = max(1, min(\SqueezeBox\TileTypes::MaxPage, $Request['n']));
        $Page = $this->GetTilePage($Request['v'], $Request['id'], trim($Request['q']), $Start, $Count);
        $Message = ['type' => 'page', 'v' => $Request['v'], 'id' => $Request['id'], 'q' => $Request['q'], 's' => $Request['s'], 'n' => $Request['n']];
        if (!is_array($Page)) {
            // Unbekannte Ansicht, z.B. ein Ordner nach dem Neuladen des Moduls: Die Kachel beginnt wieder oben
            $this->PushTileMessage($Message + [$Page === false ? 'gone' : 'error' => true]);
            return;
        }
        $Images = $this->RegisterTilePaths(array_map(static fn (array $Item): string => (string) ($Item['img'] ?? ''), $Page['items']));
        foreach ($Page['items'] as $Index => &$Item) {
            $Item['img'] = $Images[$Index];
        }
        unset($Item);
        $this->PushTileMessage($Message + ['total' => $Page['total'], 'items' => $Page['items']]);
    }

    /**
     * Prüft die Angabe der Kachel und führt sie aus.
     *
     * @param string $Mode Ident der Aktion.
     * @param mixed $Value JSON-Text [Art, Kennung, …].
     * @return void
     */
    private function RunTileItem(string $Mode, mixed $Value): void
    {
        $Request = is_string($Value) ? json_decode($Value, true) : null;
        $Valid = is_array($Request) && array_is_list($Request) && is_string($Request[0] ?? null) && is_string($Request[1] ?? null);
        if (!$Valid || ($this->ExecuteTileItem($Mode, $Request) === false)) {
            echo $this->Translate('Invalid Value.') . PHP_EOL;
        }
    }
}
