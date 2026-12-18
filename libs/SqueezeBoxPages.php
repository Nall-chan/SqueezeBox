<?php

declare(strict_types=1);

namespace SqueezeBox;

/**
 * Seitenweise Abfragen der Listen des LMS. Gemeinsam für den Splitter (Instanz-Funktionen LMS_Get…Page) und die
 * Kacheln, die in der Datenbank blättern.
 *
 * Das Modul liefert SendPageRequest() (direkte Verbindung zum LMS) und bindet MessageHelper bzw. Translate ein.
 *
 * @package       Squeezebox
 * @file          SqueezeBoxPages.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.30
 */
trait LMSPages
{
    /**
     * Sendet eine Abfrage direkt an den LMS.
     *
     * @param \SqueezeBox\LMSData $LMSData Die Abfrage.
     * @return ?\SqueezeBox\LMSData Die Antwort, NULL bei einem bereits gemeldeten Fehler.
     */
    abstract protected function SendPageRequest(\SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData;

    /**
     * Fragt einen Ausschnitt einer Liste beim LMS ab und trennt die Gesamtzahl von den Einträgen.
     *
     * @param string|array $Command Befehl des LMS.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @param array $Params Weitere Parameter (Tags, Filter).
     * @param string $Address MAC des Players, leer für Abfragen ohne Player.
     * @return ?array Total (Gesamtzahl laut LMS) und Lines (Zeilen der Einträge), NULL im Fehlerfall.
     */
    protected function RequestPage(string|array $Command, int $Start, int $Count, array $Params, string $Address = ''): ?array
    {
        if ($Start < 0) {
            echo sprintf($this->Translate('%s out of range.'), 'Start') . PHP_EOL;
            return null;
        }
        if (($Count < 1) || ($Count > \SqueezeBox\Pages::MaxCount)) {
            echo sprintf($this->Translate('%s out of range.'), 'Count') . PHP_EOL;
            return null;
        }
        $Request = new \SqueezeBox\LMSData($Command, array_merge([$Start, $Count], $Params));
        $Request->Address = $Address;
        $LMSData = $this->SendPageRequest($Request);
        if ($LMSData === null) {
            return null;
        }
        $LMSData->SliceData();
        $Total = 0;
        $Lines = [];
        foreach ($LMSData->Data as $Line) {
            $Name = explode(':', (string) $Line, 2)[0];
            if ($Name === 'count') {
                // Die Gesamtzahl steht je nach Befehl vor oder hinter den Einträgen.
                $Total = (int) substr((string) $Line, 6);
                continue;
            }
            if (in_array($Name, \SqueezeBox\Pages::MetaFields)) {
                continue;
            }
            $Lines[] = $Line;
        }
        return ['Total' => $Total, 'Lines' => $Lines];
    }

    /**
     * Baut die Rückgabe einer seitenweisen Abfrage. Items ist eine Liste, damit die Reihenfolge des LMS erhalten bleibt.
     *
     * @param int $Start Index des ersten Eintrags.
     * @param int $Total Gesamtzahl laut LMS.
     * @param array $Items Einträge.
     * @return array Start, Total, Items.
     */
    protected function PageResult(int $Start, int $Total, array $Items): array
    {
        return ['Start' => $Start, 'Total' => $Total, 'Items' => array_values($Items)];
    }

    /**
     * Interpreten.
     *
     * @param array $Filter Filter des LMS, z.B. ['genre_id:5'].
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Id, Artist), NULL im Fehlerfall.
     */
    protected function LoadArtistsPage(array $Filter, string $Search, int $Start, int $Count): ?array
    {
        return $this->LoadIdPage('artists', array_merge($Filter, $this->SearchParam($Search)), $Start, $Count);
    }

    /**
     * Genres.
     *
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Id, Genre), NULL im Fehlerfall.
     */
    protected function LoadGenresPage(string $Search, int $Start, int $Count): ?array
    {
        return $this->LoadIdPage('genres', $this->SearchParam($Search), $Start, $Count);
    }

    /**
     * Alben.
     *
     * @param array $Filter Filter des LMS, z.B. ['artist_id:12'].
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Id, Album, Year, Artist, Artist_id, Artwork_track_id), NULL im Fehlerfall.
     */
    protected function LoadAlbumsPage(array $Filter, string $Search, int $Start, int $Count): ?array
    {
        return $this->LoadIdPage('albums', array_merge(['tags:lyaSj'], $Filter, $this->SearchParam($Search)), $Start, $Count);
    }

    /**
     * Titel. Mit einem Album als Filter nach Titelnummer sortiert, sonst nach Name.
     *
     * @param array $Filter Filter des LMS, z.B. ['album_id:7'].
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Songinfos), NULL im Fehlerfall.
     */
    protected function LoadSongsPage(array $Filter, string $Search, int $Start, int $Count): ?array
    {
        $Params = array_merge(['tags:' . \SqueezeBox\Pages::SongTags], $Filter);
        foreach ($Filter as $Entry) {
            if (str_starts_with((string) $Entry, 'album_id:')) {
                $Params[] = 'sort:tracknum';
            }
        }
        $Page = $this->RequestPage('songs', $Start, $Count, array_merge($Params, $this->SearchParam($Search)));
        if ($Page === null) {
            return null;
        }
        return $this->PageResult($Start, $Page['Total'], (new \SqueezeBox\LMSSongInfo($Page['Lines']))->GetAllSongs());
    }

    /**
     * Server-Playlisten, ohne Anzahl und Dauer der Titel.
     *
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Id, Playlist, Url), NULL im Fehlerfall.
     */
    protected function LoadPlaylistsPage(string $Search, int $Start, int $Count): ?array
    {
        return $this->LoadIdPage('playlists', array_merge(['tags:u'], $this->SearchParam($Search)), $Start, $Count);
    }

    /**
     * Titel einer Server-Playlist.
     *
     * @param int $PlaylistId ID der Playlist.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Songinfos mit Index = Position in der Playlist ab 0), NULL im Fehlerfall.
     */
    protected function LoadPlaylistPage(int $PlaylistId, int $Start, int $Count): ?array
    {
        $Page = $this->RequestPage(['playlists', 'tracks'], $Start, $Count, ['playlist_id:' . $PlaylistId, 'tags:' . \SqueezeBox\Pages::SongTags]);
        if ($Page === null) {
            return null;
        }
        $Items = [];
        foreach ((new \SqueezeBox\LMSSongInfo($Page['Lines']))->GetAllSongs() as $Index => $Song) {
            $Items[] = ['Index' => $Index] + $Song;
        }
        return $this->PageResult($Start, $Page['Total'], $Items);
    }

    /**
     * Verzeichnis.
     *
     * @param int $FolderID ID des Verzeichnisses, 0 = oberste Ebene.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Id, Filename, Type, Coverid, Url), NULL im Fehlerfall.
     */
    protected function LoadDirectoryPage(int $FolderID, int $Start, int $Count): ?array
    {
        $Params = ['tags:uc'];
        if ($FolderID != 0) {
            $Params[] = 'folder_id:' . $FolderID;
        }
        return $this->LoadIdPage('mediafolder', $Params, $Start, $Count);
    }

    /**
     * Suche in der Datenbank. Start und Count gelten für jede Kategorie einzeln.
     *
     * @param string $Value Suchbegriff.
     * @param int $Start Index des ersten Eintrags je Kategorie (ab 0).
     * @param int $Count Anzahl der Einträge je Kategorie.
     * @return ?array Start, Total (alle Treffer), Contributors, Albums und Tracks (je Total und Items), NULL im Fehlerfall.
     */
    protected function LoadSearchPage(string $Value, int $Start, int $Count): ?array
    {
        if ($Value == '') {
            echo sprintf($this->Translate('%s can not be empty.'), 'Value') . PHP_EOL;
            return null;
        }
        $Page = $this->RequestPage('search', $Start, $Count, ['term:' . $Value]);
        if ($Page === null) {
            return null;
        }
        $Result = ['Start' => $Start, 'Total' => $Page['Total']];
        foreach (['Contributors' => 'contributor', 'Albums' => 'album', 'Tracks' => 'track'] as $Key => $Name) {
            $Total = 0;
            foreach ($Page['Lines'] as $Line) {
                if (str_starts_with((string) $Line, $Name . 's_count:')) {
                    $Total = (int) substr((string) $Line, strlen($Name) + 8);
                }
            }
            $Items = [];
            foreach ((new \SqueezeBox\LMSTaggingArray($Page['Lines'], $Name . '_id', $Name))->DataArray() as $Item) {
                if (is_array($Item) && isset($Item[ucfirst($Name) . '_id'])) {
                    $Items[] = $Item;
                }
            }
            $Result[$Key] = ['Total' => $Total, 'Items' => $Items];
        }
        return $Result;
    }

    /**
     * Einträge einer Ebene der Favoriten, eines Radios oder einer App.
     *
     * @param string $Cmd 'favorites' oder das Kommando des Radios bzw. der App.
     * @param string $ItemId ID des Ordners, '' für die oberste Ebene.
     * @param string $Search Suchbegriff, leer = ohne Suche.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @param string $Address MAC des Players, leer = ohne Player.
     * @return ?array Start, Total und Items (Id, Name, Type, Image, Url, Isaudio, Hasitems), NULL im Fehlerfall.
     */
    protected function LoadMenuPage(string $Cmd, string $ItemId, string $Search, int $Start, int $Count, string $Address = ''): ?array
    {
        if ($Cmd == '') {
            echo sprintf($this->Translate('%s can not be empty.'), 'Cmd') . PHP_EOL;
            return null;
        }
        $Params = ['want_url:1', 'item_id:' . ($ItemId == '' ? '.' : $ItemId)];
        $Page = $this->RequestPage([$Cmd, 'items'], $Start, $Count, array_merge($Params, $this->SearchParam($Search)), $Address);
        if ($Page === null) {
            return null;
        }
        // Vor dem ersten Eintrag steht die Überschrift des Menüs (title)
        $Lines = $Page['Lines'];
        while ((count($Lines) > 0) && !str_starts_with((string) $Lines[0], 'id:')) {
            array_shift($Lines);
        }
        return $this->PageResult($Start, $Page['Total'], $this->ItemsWithId($Lines));
    }

    /**
     * Liste der Radios bzw. Apps. Die Felder kommen je Eintrag in wechselnder Reihenfolge.
     *
     * @param string $Kind 'radios' oder 'apps'.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items (Cmd, Name, Type, Icon, Weight), NULL im Fehlerfall.
     */
    protected function LoadMenuListPage(string $Kind, int $Start, int $Count): ?array
    {
        $Page = $this->RequestPage($Kind, $Start, $Count, []);
        if ($Page === null) {
            return null;
        }
        $Items = [];
        $Item = [];
        foreach ($Page['Lines'] as $Line) {
            $Part = explode(':', (string) $Line, 2);
            if (count($Part) < 2) {
                continue;
            }
            $Key = ucfirst($Part[0]);
            if (array_key_exists($Key, $Item)) {
                // Ein Feld wiederholt sich: Der nächste Eintrag beginnt
                $Items[] = $Item;
                $Item = [];
            }
            $Item[$Key] = $Part[1];
        }
        if (count($Item) > 0) {
            $Items[] = $Item;
        }
        return $this->PageResult($Start, $Page['Total'], array_values(array_filter($Items, static fn (array $Entry): bool => isset($Entry['Cmd']))));
    }

    /**
     * Abfrage, deren Einträge mit ihrer Id beginnen.
     *
     * @param string|array $Command Befehl des LMS.
     * @param array $Params Weitere Parameter.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge.
     * @return ?array Start, Total und Items, NULL im Fehlerfall.
     */
    private function LoadIdPage(string|array $Command, array $Params, int $Start, int $Count): ?array
    {
        $Page = $this->RequestPage($Command, $Start, $Count, $Params);
        if ($Page === null) {
            return null;
        }
        return $this->PageResult($Start, $Page['Total'], $this->ItemsWithId($Page['Lines']));
    }

    /**
     * Wandelt die Zeilen einer Antwort in eine Liste von Einträgen, die ihre Id als Feld tragen.
     *
     * @param array $Lines Zeilen der Einträge.
     * @return array Liste der Einträge.
     */
    private function ItemsWithId(array $Lines): array
    {
        $Items = [];
        foreach ((new \SqueezeBox\LMSTaggingArray($Lines))->DataArray() as $Id => $Item) {
            if (is_array($Item)) {
                $Items[] = ['Id' => $Id] + $Item;
            }
        }
        return $Items;
    }

    /**
     * @param string $Search Suchbegriff.
     * @return array Parameter für den LMS, leer ohne Suchbegriff.
     */
    private function SearchParam(string $Search): array
    {
        return ($Search == '') ? [] : ['search:' . $Search];
    }
}
