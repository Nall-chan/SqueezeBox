<?php

declare(strict_types=1);

namespace SqueezeBox;

/**
 * Datenbank, Favoriten, Radios und Apps des LMS als Ansichten des Kachel-Browsers (libs/tile/browser.js).
 * Gemeinsam für alle Kacheln, die etwas zum Abspielen auswählen lassen.
 *
 * Ansichten: home (Übersicht, mit Suchtext die Suche über die Datenbank), artists, albums, songs, genres, playlists,
 * tracks (Titel einer Server-Playlist), folder, menu (Favoriten, Radio oder App; Kennung „Kommando|Eintrag“), radios, apps.
 *
 * Das Modul bindet LMSPages ein und liefert GetTileWebAccess().
 *
 * @package       Squeezebox
 * @file          SqueezeBoxTileLibrary.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.30
 */
trait TileLibrary
{
    /**
     * Texte der Ansichten (übersetzt die Kachel).
     *
     * @var string[]
     */
    private static array $TileLibraryTexts = ['Artists', 'Albums', 'Tracks', 'Genres', 'Playlists', 'Folders', 'Favorites', 'Radios', 'Apps'];

    /**
     * Übersicht: Ansicht, Text, Kennung der Ansicht, Symbol.
     *
     * @var array[]
     */
    private static array $TileLibraryHome = [
        ['artists', 'Artists', '', 'user-music'],
        ['albums', 'Albums', '', 'record-vinyl'],
        ['songs', 'Tracks', '', 'music'],
        ['genres', 'Genres', '', 'guitar'],
        ['playlists', 'Playlists', '', 'list-music'],
        ['folder', 'Folders', '', 'folder'],
        ['menu', 'Favorites', 'favorites|', 'star'],
        ['radios', 'Radios', '', 'radio'],
        ['apps', 'Apps', '', 'grid-2']
    ];

    /**
     * Adresse und Anmeldung der Weboberfläche des LMS (für Bilder).
     *
     * @return ?array Url (http://host:port), User, Password; NULL ohne Verbindung.
     */
    abstract protected function GetTileWebAccess(): ?array;

    /**
     * Liefert eine Seite einer Ansicht.
     *
     * @param string $View Die Ansicht.
     * @param string $Id Der geöffnete Eintrag, leer in der obersten Ebene.
     * @param string $Query Suchtext, leer = alle.
     * @param int $Start Erster Eintrag.
     * @param int $Count Anzahl der Einträge.
     * @param string $Address MAC des Players für Radios und Apps, leer = ohne Player.
     * @return null|array|false Array mit 'total' und 'items', false bei unbekannter Ansicht, null bei einem bereits gemeldeten Fehler.
     */
    protected function GetLibraryTilePage(string $View, string $Id, string $Query, int $Start, int $Count, string $Address): null|array|false
    {
        $Filter = ($Id === '') ? [] : [$Id];
        switch ($View) {
            case 'home':
                return ($Id !== '') ? false : (($Query === '') ? $this->GetLibraryTileHome($Start, $Count) : $this->GetLibraryTileSearch($Query, $Count));
            case 'artists':
                if ($Id !== '') {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadArtistsPage([], $Query, $Start, $Count), static fn (array $Item): array => [
                    'k' => 'artist', 'id' => (string) $Item['Id'], 't' => (string) ($Item['Artist'] ?? ''), 'open' => 'albums', 'to' => 'artist_id:' . $Item['Id'], 'queue' => true
                ]);
            case 'genres':
                if ($Id !== '') {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadGenresPage($Query, $Start, $Count), static fn (array $Item): array => [
                    'k' => 'genre', 'id' => (string) $Item['Id'], 't' => (string) ($Item['Genre'] ?? ''), 'open' => 'albums', 'to' => 'genre_id:' . $Item['Id'], 'queue' => true
                ]);
            case 'albums':
                if (preg_match('/^((artist|genre)_id:\d+)?$/', $Id) !== 1) {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadAlbumsPage($Filter, $Query, $Start, $Count), static fn (array $Item): array => [
                    'k'     => 'album',
                    'id'    => (string) $Item['Id'],
                    't'     => (string) ($Item['Album'] ?? ''),
                    's'     => implode(' · ', array_filter([(string) ($Item['Artist'] ?? ''), (($Item['Year'] ?? 0) > 0) ? (string) $Item['Year'] : ''], static fn (string $Text): bool => $Text !== '')),
                    'img'   => self::LibraryTileCover((string) ($Item['Artwork_track_id'] ?? '')),
                    'open'  => 'songs',
                    'to'    => 'album_id:' . $Item['Id'],
                    'queue' => true
                ]);
            case 'songs':
                if (preg_match('/^((album|artist|genre)_id:\d+)?$/', $Id) !== 1) {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadSongsPage($Filter, $Query, $Start, $Count), fn (array $Item): array => $this->LibraryTileSong($Item, str_starts_with($Id, 'album_id:')));
            case 'playlists':
                if ($Id !== '') {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadPlaylistsPage($Query, $Start, $Count), static fn (array $Item): array => [
                    'k' => 'playlist', 'id' => (string) $Item['Id'], 't' => (string) ($Item['Playlist'] ?? ''), 'open' => 'tracks', 'to' => (string) $Item['Id'], 'queue' => true
                ]);
            case 'tracks':
                if (!ctype_digit($Id)) {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadPlaylistPage((int) $Id, $Start, $Count), fn (array $Item): array => $this->LibraryTileSong($Item, false));
            case 'folder':
                if (preg_match('/^(-?\d+)?$/', $Id) !== 1) {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadDirectoryPage((int) $Id, $Start, $Count), static function (array $Item): array
                {
                    $Name = (string) ($Item['Filename'] ?? '');
                    if (($Item['Type'] ?? '') === 'track') {
                        return ['k' => 'song', 'id' => (string) $Item['Id'], 't' => $Name, 'img' => self::LibraryTileCover((string) ($Item['Coverid'] ?? '')), 'queue' => true];
                    }
                    if (($Item['Type'] ?? '') === 'folder') {
                        return ['k' => 'folder', 'id' => (string) $Item['Id'], 't' => $Name, 'open' => 'folder', 'to' => (string) $Item['Id'], 'queue' => true];
                    }
                    // Playlist-Dateien und Unbekanntes lassen sich nur als Ganzes laden
                    return ['k' => 'folder', 'id' => (string) $Item['Id'], 't' => $Name, 'queue' => true];
                });
            case 'radios':
            case 'apps':
                if ($Id !== '') {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadMenuListPage($View, $Start, $Count), static fn (array $Item): array => [
                    'k' => 'app', 'id' => (string) $Item['Cmd'], 't' => (string) ($Item['Name'] ?? $Item['Cmd']), 'img' => ltrim((string) ($Item['Icon'] ?? ''), '/'), 'open' => 'menu', 'to' => $Item['Cmd'] . '|'
                ]);
            case 'menu':
                $Menu = self::SplitLibraryTileMenu($Id);
                if ($Menu === null) {
                    return false;
                }
                return $this->MapLibraryTilePage($this->LoadMenuPage($Menu[0], $Menu[1], $Query, $Start, $Count, $Address), static function (array $Item) use ($Menu): array
                {
                    $Target = $Menu[0] . '|' . $Item['Id'];
                    // Episoden eines Podcasts tragen ihren Namen in title statt in name
                    $Entry = ['k' => 'menu', 'id' => $Target, 't' => (string) ($Item['Name'] ?? $Item['Title'] ?? ''), 'img' => ltrim((string) ($Item['Image'] ?? $Item['Icon'] ?? ''), '/')];
                    $Audio = ($Item['Isaudio'] ?? false) === true;
                    if ((($Item['Hasitems'] ?? false) === true) || (($Item['Type'] ?? '') === 'search')) {
                        $Entry += ['open' => 'menu', 'to' => $Target];
                        if (($Item['Type'] ?? '') === 'search') {
                            // Die Ebene braucht eine Eingabe: Die Kachel zeigt ein Eingabefeld und fragt erst danach an
                            $Entry += ['ask' => true, 'i' => 'magnifying-glass'];
                        }
                    } elseif (!$Audio) {
                        // Reiner Text (z.B. ein Hinweis der App)
                        $Entry['off'] = true;
                    }
                    if ($Audio) {
                        $Entry['queue'] = true;
                    }
                    return $Entry;
                });
        }
        return false;
    }

    /**
     * Baut den Befehl, der einen Eintrag abspielt bzw. in die Playlist einfügt. Die Adresse des Players setzt das Modul.
     *
     * @param string $Mode Start, Queue oder Next, siehe TileActions.
     * @param array $Request Angabe der Kachel: [Art, Kennung].
     * @return ?\SqueezeBox\LMSData Der Befehl, NULL bei unzulässiger Angabe.
     */
    protected function GetLibraryTileCommand(string $Mode, array $Request): ?\SqueezeBox\LMSData
    {
        $Kind = (string) ($Request[0] ?? '');
        $Id = (string) ($Request[1] ?? '');
        if ($Kind === 'menu') {
            $Menu = self::SplitLibraryTileMenu($Id);
            if (($Menu === null) || ($Menu[1] === '')) {
                return null;
            }
            $Verbs = [\SqueezeBox\TileActions::Start => 'play', \SqueezeBox\TileActions::Queue => 'add', \SqueezeBox\TileActions::Next => 'insert'];
            return isset($Verbs[$Mode]) ? new \SqueezeBox\LMSData([$Menu[0], 'playlist'], [$Verbs[$Mode], 'item_id:' . $Menu[1]]) : null;
        }
        $Keys = ['artist' => 'artist_id', 'album' => 'album_id', 'genre' => 'genre_id', 'song' => 'track_id', 'playlist' => 'playlist_id', 'folder' => 'folder_id'];
        $Verbs = [\SqueezeBox\TileActions::Start => 'load', \SqueezeBox\TileActions::Queue => 'add', \SqueezeBox\TileActions::Next => 'insert'];
        if (!isset($Keys[$Kind]) || !isset($Verbs[$Mode]) || (preg_match('/^-?\d+$/', $Id) !== 1)) {
            return null;
        }
        return new \SqueezeBox\LMSData('playlistcontrol', ['cmd:' . $Verbs[$Mode], $Keys[$Kind] . ':' . $Id]);
    }

    /**
     * Lädt ein Bild von der Weboberfläche des LMS, Cover gleich in passender Größe.
     *
     * @param string $Path Pfad beim LMS oder Adresse eines fremden Bildes (z.B. Senderlogo).
     * @param int $Size Größte Breite und Höhe in Pixel.
     * @return string|false Die Rohdaten, false wenn es kein Bild gibt.
     */
    protected function GetLibraryTileImage(string $Path, int $Size): string|false
    {
        $Access = $this->GetTileWebAccess();
        if ($Access === null) {
            return false;
        }
        $Resize = '_' . $Size . 'x' . $Size . '_o';
        if (preg_match('#^https?://#i', $Path) === 1) {
            // Fremde Bilder holt und verkleinert der LMS selbst
            $Path = 'imageproxy/' . rawurlencode($Path) . '/image' . $Resize;
        } elseif (preg_match('#^(music/[^/]+/cover)(\.\w+)?$#', $Path, $Match) === 1) {
            $Path = $Match[1] . $Resize . '.png';
        }
        return @Sys_GetURLContentEx($Access['Url'] . '/' . ltrim($Path, '/'), ['AuthUser' => $Access['User'], 'AuthPass' => $Access['Password'], 'Timeout' => 5000]);
    }

    /**
     * Texte, die die Kachel für die Ansichten übersetzt.
     *
     * @return string[]
     */
    protected function GetLibraryTileTextKeys(): array
    {
        return self::$TileLibraryTexts;
    }

    /**
     * Übersicht der Ansichten.
     *
     * @param int $Start Erster Eintrag.
     * @param int $Count Anzahl der Einträge.
     * @return array total und items.
     */
    private function GetLibraryTileHome(int $Start, int $Count): array
    {
        $Items = array_map(static fn (array $Entry): array => ['k' => 'view', 'id' => $Entry[0], 't' => $Entry[1], 'x' => true, 'i' => $Entry[3], 'open' => $Entry[0], 'to' => $Entry[2]], self::$TileLibraryHome);
        return ['total' => count($Items), 'items' => array_slice($Items, $Start, $Count)];
    }

    /**
     * Suche über die Datenbank: Interpreten, Alben und Titel untereinander, je Gruppe die ersten Treffer.
     *
     * @param string $Query Suchtext.
     * @param int $Count Anzahl der Einträge je Gruppe.
     * @return ?array total und items, NULL bei einem bereits gemeldeten Fehler.
     */
    private function GetLibraryTileSearch(string $Query, int $Count): ?array
    {
        $Result = $this->LoadSearchPage($Query, 0, min($Count, 50));
        if ($Result === null) {
            return null;
        }
        $Items = [];
        foreach ($Result['Contributors']['Items'] as $Item) {
            $Items[] = ['k' => 'artist', 'id' => (string) $Item['Contributor_id'], 't' => (string) ($Item['Contributor'] ?? ''), 'h' => 'Artists', 'open' => 'albums', 'to' => 'artist_id:' . $Item['Contributor_id'], 'queue' => true];
        }
        foreach ($Result['Albums']['Items'] as $Item) {
            $Items[] = ['k' => 'album', 'id' => (string) $Item['Album_id'], 't' => (string) ($Item['Album'] ?? ''), 'h' => 'Albums', 'open' => 'songs', 'to' => 'album_id:' . $Item['Album_id'], 'queue' => true];
        }
        foreach ($Result['Tracks']['Items'] as $Item) {
            $Items[] = ['k' => 'song', 'id' => (string) $Item['Track_id'], 't' => (string) ($Item['Track'] ?? ''), 'h' => 'Tracks', 'queue' => true];
        }
        // Die Gruppen lassen sich nicht einzeln nachladen, daher endet die Liste hier
        return ['total' => count($Items), 'items' => $Items];
    }

    /**
     * Wandelt das Ergebnis einer seitenweisen Abfrage in Einträge der Kachel.
     *
     * @param ?array $Page Ergebnis mit Total und Items, NULL im Fehlerfall.
     * @param callable $Map Wandelt einen Eintrag.
     * @return ?array total und items, NULL im Fehlerfall.
     */
    private function MapLibraryTilePage(?array $Page, callable $Map): ?array
    {
        if ($Page === null) {
            return null;
        }
        return ['total' => $Page['Total'], 'items' => array_map($Map, $Page['Items'])];
    }

    /**
     * Eintrag eines Titels.
     *
     * @param array $Item Songinfo.
     * @param bool $Numbered Mit Titelnummer (Titel eines Albums).
     * @return array Eintrag der Kachel.
     */
    private function LibraryTileSong(array $Item, bool $Numbered): array
    {
        return [
            'k'     => 'song',
            'id'    => (string) $Item['Id'],
            't'     => (string) ($Item['Title'] ?? ''),
            's'     => implode(' · ', array_filter([(string) ($Item['Artist'] ?? ''), $Numbered ? '' : (string) ($Item['Album'] ?? '')], static fn (string $Text): bool => $Text !== '')),
            'd'     => (int) ($Item['Duration'] ?? 0),
            'no'    => $Numbered ? (int) ($Item['Tracknum'] ?? 0) : 0,
            'img'   => $Numbered ? '' : self::LibraryTileCover((string) ($Item['Artwork_track_id'] ?? '')),
            'queue' => true
        ];
    }

    /**
     * @param string $CoverId Kennung des Covers.
     * @return string Pfad des Covers beim LMS, leer ohne Cover.
     */
    private static function LibraryTileCover(string $CoverId): string
    {
        return (preg_match('/^[0-9a-zA-Z_-]+$/', $CoverId) === 1) ? 'music/' . $CoverId . '/cover' : '';
    }

    /**
     * Zerlegt die Kennung eines Menüs.
     *
     * @param string $Id „Kommando|Eintrag“.
     * @return ?array [Kommando, Eintrag], NULL bei unzulässiger Kennung.
     */
    private static function SplitLibraryTileMenu(string $Id): ?array
    {
        $Part = explode('|', $Id, 2);
        if ((count($Part) !== 2) || (preg_match('/^[a-z][a-z0-9_]*$/i', $Part[0]) !== 1) || (preg_match('/[\x00-\x1f]/', $Part[1]) === 1)) {
            return null;
        }
        return $Part;
    }
}
