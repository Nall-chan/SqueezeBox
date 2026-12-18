[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSqueezeBox%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-squeezebox-release/46937)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSqueezeBox%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/SqueezeBox/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SqueezeBox/actions) [![Run Tests](https://github.com/Nall-chan/SqueezeBox/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SqueezeBox/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# Lyrion Music Server Splitter (LMSSplitter) <!-- omit in toc -->  

Ermöglicht die Kommunikation von IPS mit dem CLI des Lyrion Music Servers.  

## Inhaltsverzeichnis  <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
  - [1. Server](#1-server)
  - [2. Datenbank-Scanner](#2-datenbank-scanner)
  - [3. Datenbank](#3-datenbank)
  - [4. Dateien](#4-dateien)
  - [5. Playlisten](#5-playlisten)
  - [6. Alarm Playlisten](#6-alarm-playlisten)
  - [7. Favoriten](#7-favoriten)
  - [8. Radio \& Apps](#8-radio--apps)
  - [9. Seitenweise Abfragen](#9-seitenweise-abfragen)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Auslesen un darstellen von Server-Informationen.  
- Auslesen von Datenbank Informationen.  
- Auslesen und bearbeiten von Server-Playlisten.  
- Laden von Server-Playlisten über das WebFront in einen (mehrere) Player.  
- Eigene Kachel für die Kachel-Visualisierung: Datenbank, Server-Playlisten, Favoriten, Radios und Apps durchsuchen und auf einem oder mehreren Playern abspielen.    
- Steuern des Scanner der Datenbank inkl. Darstellung des laufenden Modi vom Scanner.  

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Lyrion Music Server
- kompatibler Player

## 3. Software-Installation

Dieses Modul ist Bestandteil der [SqueezeBox-Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Diese Instanz wird automatisch angelegt, wenn im ['Discovery-Modul'](../LMSDiscovery/README.md) ein ['Konfigurator'](../LMSConfigurator/README.md) in Symcon angelegt wird.  
Bei der manuellen Einrichtung ist die Instanz im Dialog `Instanz hinzufügen` unter dem Hersteller `Lyrion` zu finden.  
![Instanz hinzufügen](imgs/add1.png)  

Es wird automatisch eine `Client Socket` Instanz erzeugt.  
Dieser muss über die Schaltfläche `Schnittstelle konfigurieren` oder den Button `Öffne Client-Socket` noch geöffnet und konfiguriert werden.  
In dem Client Socket ist die IP-Adresse bzw. der Hostname einzutragen unter dem der `Lyrion Music Server` erreichbar ist.  
![Instanz hinzufügen](imgs/conf1.png)  

**Konfigurationsseite:**  
![Konfiguration](imgs/config.png)  

| Eigenschaft                   | Name             |   Typ   | Standardwert | Beschreibung                                                                                                    |
| :---------------------------- | :--------------- | :-----: | :----------- | :-------------------------------------------------------------------------------------------------------------- |
| CLI Port                      | Port             | integer | 9090         | CLI-Port des LMS (Lyrion: `Einstellungen` → `Erweitert` → `Netzwerk`).                                          |
| Webserver Port                | Webport          | integer | 9000         | Port des LMS-Webservers, wird für Cover und HTML-Playlisten benötigt.                                           |
| Benutzername                  | User             | string  |              | Benutzername, wenn im LMS die Anmeldung (Kennwortschutz) aktiv ist, sonst leer.                                 |
| Passwort                      | Password         | string  |              | Passwort, wenn im LMS die Anmeldung aktiv ist, sonst leer.                                                      |
| Playlist als HTML-Box anlegen | showHTMLPlaylist | boolean | false        | Legt die Variablen `Playlisten` und `Player wählen` an.                                                         |
| Darstellung Tabelle           | Table            | string  | (Vorgabe)    | CSS der HTML-Tabelle als JSON-Liste (`tag`, `style`), nur mit `showHTMLPlaylist`. Am besten im Formular ändern. |
| Playlist Spalten              | Columns          | string  | (Vorgabe)    | Spalten der HTML-Tabelle als JSON-Liste (`key`, `show`, `index`, `name`, `width`, `align`, `color`, `style`).   |
| Playlist Zeilen               | Rows             | string  | (Vorgabe)    | Zeilenstile der HTML-Tabelle als JSON-Liste (`row`, `bgcolor`, `color`, `style`).                               |

Die IP-Adresse bzw. der Hostname des LMS gehört nicht zum Splitter, sondern ist in der übergeordneten `Client Socket` Instanz einzutragen (Eigenschaft `Host`). Den Port des Client Socket verwaltet der Splitter selbst und übernimmt dafür den `CLI Port`.  

**Beispiel:**  

```php
IPS_SetProperty(12345, 'User', 'Benutzer');
IPS_SetProperty(12345, 'Password', 'Geheim');
IPS_SetProperty(12345, 'showHTMLPlaylist', true);
IPS_ApplyChanges(12345);
```

## 5. Statusvariablen

Folgende Statusvariablen werden automatisch angelegt.  

| Name               |   Typ   | Ident          | Beschreibung                                                                                                                                                                              |
| :----------------- | :-----: | :------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Version            | string  | Version        | Software-Version des Lyrion Music Server.                                                                                                                                                 |
| Scanner            | integer | RescanState    | Zustand bzw. Steuerung des Datenbank-Scanners: `0` = Standby, `1` = abbrechen, `2` = Scan, `3` = nur Playlisten, `4` = vollständig.                                                       |
| Rescan Status      | string  | RescanInfo     | Aktueller Schritt des laufenden Scans (z.B. `discovering_directory`), leer = Standby.                                                                                                     |
| Rescan Fortschritt | string  | RescanProgress | Fortschritt des laufenden Scans als Text.                                                                                                                                                 |
| Anzahl Player      | integer | Players        | Anzahl der dem Server bekannten Player.                                                                                                                                                   |
| Player wählen      | integer | PlayerSelect   | Nur mit `Playlist als HTML-Box anlegen`: Auswahl der Player, auf welche eine Playlist geladen wird (`0` = Keiner, `100` = Alle, die Instanz-ID eines Players schaltet dessen Auswahl um). |
| Playlisten         | string  | HTMLPlaylists  | Nur mit `Playlist als HTML-Box anlegen`: HTML-Box mit allen Server-Playlisten.                                                                                                            |

## 6. Visualisierung

Die Instanz kann direkt oder über einen Link in der Visualisierung dargestellt werden.  
Die Statusvariable `Player wählen` verfügt über eine dynamische Darstellung.  
Zusammen mit der Variable `Playlisten`, welche eine Tabelle der Serverplaylisten darstellt, ermöglichen diese das Auswählen von mehreren Player-Instanzen und anschließende Laden einer Playlist.  
Dabei synchronisiert der Splitter die ausgewählten Player über den LMS; bestehende Synchronisierungen werden geändert bzw. aufgehoben.  

### Kachel Visualisierung

Die Instanz hat eine eigene Kachel. Ihr Inhalt richtet sich nach der Größe der Kachel:  

- Kleine Kacheln zeigen die Anzahl der verbundenen Player.  
- Ab etwa 240 Punkten Höhe und maximiert erscheinen die Auswahl der Player und die beiden Reiter `Datenbank` und `Playlisten`. Je nach Bildschirmbreite sind das zwei bis drei Zeilen im Raster.  

Die maximierte Darstellung der Kachel gibt es ab Symcon 9.1, davor erscheint sie nur im Raster.  

![Kachel Splitter 1 × 1](imgs/tile_instance_1x1.png)  
![Kachel Splitter 3 × 2](imgs/tile_instance_3x2.png)  
![Kachel Splitter 7 × 4](imgs/tile_instance_7x4.png)  
![Kachel Splitter maximiert](imgs/tile_instance_max.png)  

**Player wählen**  

- Oben stehen alle Player, die der LMS kennt und die eine Instanz in Symcon haben, mit dem Namen ihrer Instanz. Ein Klick wählt einen Player aus oder ab.  
- Die Auswahl merkt sich der Browser, sie gilt also je Endgerät und ist unabhängig von der Statusvariable `Player wählen`.  
- Sind mehrere Player gewählt, synchronisiert der Splitter sie beim Abspielen, Anhängen und Einfügen über den LMS: Der zuerst gewählte Player führt die Gruppe, nicht gewählte Player verlassen sie.  
- Ohne gewählten Player meldet die Kachel `Kein Player gewählt`.  

**Reiter Datenbank und Playlisten**  

- Die Übersicht führt zu Interpreten, Alben, Titeln, Genres, Playlisten, Ordnern, Favoriten, Radios und Apps. Der Pfad über der Liste führt zurück. Der Reiter `Playlisten` zeigt direkt die Server-Playlisten.  
- Das Suchfeld sucht in der Übersicht über die ganze Datenbank (Interpreten, Alben und Titel), innerhalb einer Liste nur in dieser. In den Menüs der Radios und Apps gibt es dieses Suchfeld nicht: Verlangt ein Eintrag dort eine Eingabe (z. B. die Suche einer App), zeigt die Kachel ein großes Eingabefeld und sucht erst nach `Enter` bzw. einem Klick auf die Schaltfläche dahinter.  
- Ein Klick auf einen Eintrag ohne weitere Ebene fragt nach, ob er abgespielt (ersetzt die Playlist), angehängt oder als Nächstes eingefügt werden soll. `+` hängt einen Eintrag direkt an.  

> [!NOTE]
> Radios und Apps zeigen nur Einträge, wenn der LMS sie über seine Schnittstelle liefert. Das hängt von der Version des LMS und vom jeweiligen Plugin ab.  

Über das Symbol oben rechts in der maximierten Kachel lässt sich weiterhin die Liste der Statusvariablen anzeigen:  

![Kachel Liste](imgs/tile_list.png)    

Die HTML-Box `Playlisten` erscheint in der Liste als Symbol zum Öffnen, als eigene Kachel sieht sie so aus:  
![Kachel Playlisten](imgs/tile_html.png)  

### WebFront Visualisierung

![WebFront Beispiel](imgs/webfront.png)  

## 7. PHP-Befehlsreferenz

Für alle Befehle gilt:  
Tritt ein Fehler auf, erzeugt der Befehl einen Hinweis (Notice) mit der Fehlermeldung und liefert `false`. Das aufrufende Skript läuft weiter.  
Dies gilt auch wenn ein übergebender Wert für einen Parameter nicht gültig ist, oder außerhalb seines zulässigen Bereiches liegt.  

### 1. Server

```php
bool LMS_KeepAlive(int $InstanzID)  
```

Sendet einen listen Abfrage an den LMS um die Kommunikation zu erhalten.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
array LMS_SendSpecial(int $InstanzID,string $Command, string $Value)
```

Sendet ein CLI Kommando an den LMS.  
Hierzu ist in $Command das Kommando z.B. `version` zu übergeben.  
In $Value wird ein als JSON-String codiertes Array erwartet, welche die Daten des Kommandos enthalten muss.  
z.B. `["?"]`  
Liefert die Antwort als Array.  
Im Fehlerfall wird `false` zurückgegeben.  

---

```php
bool LMS_RestartServer(int $InstanzID)  
```

Sendet einen Reset Befehl an den LMS.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_RequestState(int $InstanzID, string $Ident)  
```

Fragt einen einzelnen Wert ab.  
Es ist der Ident der Statusvariable zu übergeben.  
Unterstützt wird `Players`, `Version` und `Playlists` (liest die Server-Playlisten neu ein und aktualisiert die HTML-Box `Playlisten`).  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
array LMS_GetAudioDirs(int $InstanzID)  
```

Liefert ein Array mit allen Audio-Verzeichnissen des Server.  
Im Fehlerfall wird `false` zurückgegeben.  

---

```php
string LMS_GetPlaylistDir(int $InstanzID)  
```

Liefert das Verzeichnis mit den Server-Playlisten.  
Im Fehlerfall wird `false` zurückgegeben.  

---

```php
array LMS_GetPlayerInfo(int $InstanzID, int $Index)
```

Liefert ein assoziiertes Array mit den Daten des Players.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

| Index       |   Typ   | Beschreibung                    |
| :---------- | :-----: | :------------------------------ |
| Playerindex | integer | Index des Players im Server     |
| Playerid    | string  | IP oder MAC-Adresse des Players |
| Uuid        | string  | interne ID des Players          |
| Ip          | string  | IP-Adresse des Players          |
| Name        | string  | Name des Players                |
| Model       | string  | Typ vom Player                  |
| Modelname   | string  | Modelname vom Player            |
| Displaytype | string  | Typ des Display                 |
| Connected   |  bool   | Verbunden mit dem Server        |
| Instanceid  | integer | InstanzeID wenn in IPS angelegt |

---

```php
array LMS_GetSyncGroups(int $InstanzID)
```

Liefert alle Sync-Gruppen des LMS.  
Jede Gruppe ist ein Array mit den Instanz-IDs der Player-Instanzen dieser Gruppe. Player ohne Instanz in Symcon sind nicht enthalten, Gruppen ganz ohne Instanz entfallen.  
Gibt es keine Sync-Gruppen, wird ein leeres Array geliefert.  
Im Fehlerfall wird `false` zurückgegeben.  

**Beispiel:**  

```php
print_r(LMS_GetSyncGroups(12345));
```

```php
Array
(
    [0] => Array
        (
            [0] => 52017
            [1] => 56521
        )

)
```

### 2. Datenbank-Scanner

Der Scanner kann auch über die Statusvariable `Scanner` (Ident `RescanState`) gesteuert werden: `1` = abbrechen, `2` = Scan, `3` = nur Playlisten, `4` = vollständig (Cache löschen).  

> [!IMPORTANT]
> Der Wert `0` (`Standby`) ist nur eine Anzeige. Wird er ausgewählt, sendet die Instanz keinen Befehl und die Anzeige bleibt unverändert. Bis Version 4.10 wurde die Anzeige dabei auf `Standby` gesetzt, auch wenn ein Scan lief. Zum Beenden eines Scans ist `1` (abbrechen) zu verwenden.

```php
bool LMS_Rescan(int $InstanzID)
```

Startet einen rescan der Datenbank.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_RescanPlaylists(int $InstanzID)
```

Startet einen rescan der Datenbank nach Playlists.  
Liefert `true` bei Erfolg, sonst `false`.  

```php
bool LMS_WipeCache(int $InstanzID)
```

Löscht den Cache der DB.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_AbortScan(int $InstanzID)
```

Bricht einen Scan der Datenbank ab.  
Liefert `true` bei Erfolg, sonst `false`.  

### 3. Datenbank

```php
array LMS_GetLibraryInfo (int $InstanzID)  
```

Liefert Informationen über die Datenbank des LMS.  

**Array:**  

|  Index  |   Typ   | Beschreibung                |
| :-----: | :-----: | :-------------------------- |
| Genres  | integer | Anzahl verschiedener Genres |
| Artists | integer | Anzahl der Interpreten      |
| Albums  | integer | Anzahl der Alben            |
|  Songs  | integer | Anzahl aller Titel          |

---

```php
array LMS_GetGenres (int $InstanzID)  
array LMS_GetGenresEx (int $InstanzID, string $Search)  
```

Liefert Informationen über die Genres des LMS.  
`$Search` kann benutzt werden um nur nach bestimmten Zeichenketten in den Genres zu suchen.  
Es wird ein Array zurückgeben mit allen Genres, wobei der Index die GenreID des Servers darstellt.  
Im Fehlerfall wird `false` zurückgegeben.  
**Beispiel:**  

```php
  [96]  => "Alternative Musik"  
  [95]  => "Hörspiel"  
  [71]  => "JPop"  
```

---

```php
array LMS_GetAlbums (int $InstanzID)  
array LMS_GetAlbumsEx (int $InstanzID, string $Search)  
```

Liefert Informationen über die Alben des LMS.  
`$Search` kann benutzt werden um nur nach bestimmten Zeichenketten in den Alben zu suchen.  
Es wird ein Array zurückgeben mit allen Alben, wobei der Index die AlbumID des Servers darstellt.  
Im Fehlerfall wird `false` zurückgegeben.  
**Beispiel:**  

```php
  [1359] => "Bubblegum Crisis: Complete Vocal Collection, Volume 1"  
  [1361] => "Bubblegum Crisis Tokyo 2040"  
  [2373] => "Buffy the Vampire Slayer: The Album"  
  [1791] => "Can`t Stop Raving"  
  [1365] => "Captain Future"  
```

---

```php
array LMS_GetArtists (int $InstanzID)  
array LMS_GetArtistsEx (int $InstanzID, string $Search)  
```

Liefert Informationen über die Interpreten.  
`$Search` kann benutzt werden um nur nach bestimmten Zeichenketten in den Namen zu suchen.  
Es wird ein Array zurückgeben mit allen bekannten Interpreten, wobei der Index die ArtistID des Servers darstellt.  
Im Fehlerfall wird `false` zurückgegeben.  
**Beispiel:**  

```php
  [4235] => "Bert Berns"  
  [4236] => "Bert Russell"  
  [3736] => "The Beu Sisters"  
```

---

```php
array LMS_GetSongsByAlbum(int $InstanzID, int $AlbumId)
array LMS_GetSongsByAlbumEx(int $InstanzID, int $AlbumId, string $Search)
array LMS_GetSongsByArtist(int $InstanzID, int $ArtistId)
array LMS_GetSongsByArtistEx(int $InstanzID, int $ArtistId, string $Search)
array LMS_GetSongsByGenre(int $InstanzID, int $GenreId)
array LMS_GetSongsByGenreEx(int $InstanzID, int $GenreId, string $Search)
```

Liefert Details über Songs, welche den angegeben Suchkriterien entsprechen.  
Dazu ist jeweils `$AlbumId`, `$ArtistId` oder die `$GenreId` zu übergeben.  
Der Parameter `$Search` liefert nur Ergebnisse wo dieser Such-String enthalten ist.  
Es wird ein mehrdimensionales Array zurückgeben mit allen gefundenen Songs.  
Im Fehlerfall wird `false` zurückgegeben.  
Die enthaltenen assoziierten Array entsprechen dem von LMS_GetSongInfoBy*.  

---

```php
array LMS_Search(int $InstanzID, string $Value)
```

Sucht nach dem in `$Value` übergebenen String in der Datenbank des LMS.  
Liefert ein assoziiertes Array mit den Schlüsseln `Contributors`, `Tracks` und `Albums` welcher die jeweiligen Suchergebnisse einer Kategorie enthalten.  
Die Suchergebnisse der Kategorie enthalten die jeweiligen Namen und IDs der Datenbank.  
Im Fehlerfall wird `false` zurückgegeben.  

**Beispiel:**  

```php
Array
(
    [Contributors] => Array
        (
            [0] => Array
                (
                    [Contributor_id] => 2157
                    [Contributor] => AKB48
                )
            [1] => Array
                (
                    [Contributor_id] => 2211
                    [Contributor] => AKB48 TeamK
                )
        )
    [Tracks] => Array
        (
            [0] => Array
                (
                    [Track_id] => 18211
                    [Track] => Heavy Rotation (AKB0048 ver.)
                )
            [1] => Array
                (
                    [Track_id] => 18212
                    [Track] => Aitakatta (AKB0048 ver. ~Orchestra~)
                )
        )
    [Albums] => Array
        (
            [0] => Array
                (
                    [Album_id] => 1239
                    [Album] => AKB0048 Complete Vocal Collection
                )
            [1] => Array
                (
                    [Album_id] => 1240
                    [Album] => AKB0048 Music Collection
                )
        )
)
```  

### 4. Dateien

```php
array LMS_GetDirectoryByID (int $InstanzID, int $FolderID)  
array LMS_GetDirectoryByIDRecursive (int $InstanzID, int $FolderID)
array LMS_GetDirectoryByURL (int $InstanzID, string $Directory)  
array LMS_GetDirectoryByURLRecursive (int $InstanzID, string $Directory)
```

Liefert Informationen über ein Verzeichnis des LMS.  
Es wird ein mehrdimensionales Array zurückgeben mit allen Medien, wobei der erste Index die DateiID der Mediadatei darstellt.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

|  Index   |   Typ   | Beschreibung                              |
| :------: | :-----: | :---------------------------------------- |
| Filename | string  | Datei-/Ordnername                         |
|   Type   | string  | track oder folder                         |
| Coverid  | integer | CoverID der Datei. 0 wenn nicht vorhanden |
|   Url    | string  | Kompletter Dateiname                      |

**Beispiel:**  

```php
  [28525]=>
  array(4) {
    ["Filename"] => "01-03- 80 Millionen.mp3"
    ["Type"]     => "track"
    ["Coverid"]  => 8
    ["Url"]      => "file:///......../Der Junge, der rennt/01-03- 80 Millionen.mp3"
  }
```

---

```php
array LMS_GetSongInfoByFileID (int $InstanzID, int $SongID)
array LMS_GetSongInfoByFileURL (int $InstanzID, string $SongURL)
```

Liefert Details zu einem Song anhand der `$SongID` oder `$SongURL`.  
Es wird ein assoziiertes Array zurückgeben.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

| Index            |   Typ   | Beschreibung                        |
| :--------------- | :-----: | :---------------------------------- |
| Id               | integer | ID des Song in der LMS-Datenbank    |
| Title            | string  | Titel                               |
| Genre            | string  | Genre                               |
| Album            | string  | Album                               |
| Artist           | string  | Interpret                           |
| Duration         | integer | Länge in Sekunden                   |
| Disc             | integer | Aktuelles Medium                    |
| Disccount        | integer | Anzahl aller Medien dieses Albums   |
| Bitrate          | string  | Bitrate in Klartext                 |
| Tracknum         | integer | Tracknummer im Album                |
| Url              | string  | Pfad der Playlist                   |
| Album_id         | integer | UID des Album in der LMS-Datenbank  |
| Artwork_track_id | string  | UID des Cover in der LMS-Datenbank  |
| Genre_id         | integer | UID des Genre in der LMS-Datenbank  |
| Artist_id        | integer | UID des Artist in der LMS-Datenbank |
| Year             | integer | Jahr des Song, soweit hinterlegt    |

### 5. Playlisten

```php
array LMS_GetPlaylists (int $InstanzID)
array LMS_GetPlaylistsEx (int $InstanzID, string $Search)
```

Liefert Informationen über alle Playlisten bzw. über Playlisten welche den Such-String aus $Search enthalten.  
Es wird ein mehrdimensionales Array zurückgeben mit , wobei der erste Index die PlaylistID der Playlist darstellt.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

|  Index   |   Typ   | Beschreibung                      |
| :------: | :-----: | :-------------------------------- |
| Playlist | string  | Name der Playlist                 |
|   Url    | string  | Kompletter Dateiname              |
|    Id    | string  | PlaylistID der Playlist           |
|  Tracks  | integer | Anzahl der Tracks in der Playlist |
| Duration | integer | Laufzeit der Playlist in Sekunden |

**Beispiel:**  

```php
  [35090]=>
  array(5) {
    ["Playlist"] => "AKB"
    ["Url"]      => "file:///E:/ServerFolders/Musik/Playlist/AKB.m3u"
    ["Id"]       => 35090
    ["Tracks"]   => 64
    ["Duration"] => 223
  }
```

---

```php
array LMS_GetPlaylist (int $InstanzID, int $PlaylistId)
```

Liefert alle Songs der Server-Playlist `$PlaylistId` (Array-Schlüssel aus `LMS_GetPlaylists`).  
Es wird ein mehrdimensionales Array zurückgegeben, der erste Index ist die Position in der Playlist ab `0`.  
Die enthaltenen assoziierten Arrays entsprechen dem von `LMS_GetSongInfoByFileID`.  
Ist die Playlist leer oder die `$PlaylistId` unbekannt, wird ein leeres Array geliefert.  
Im Fehlerfall wird `false` zurückgegeben.  

**Beispiel:**  

```php
print_r(LMS_GetPlaylist(12345, 241859));
```

```php
Array
(
    [0] => Array
        (
            [Album] => Phineas und Ferb - Das Musik Album
            [Album_id] => 13343
            [Artist] => Phineas und Ferb
            [Artist_id] => 14825
            [Artwork_track_id] => 351d26e7
            [Bitrate] => 320kb/s CBR
            [Duration] => 47
            [Genre] => Soundtrack/Disney
            [Genre_id] => 549
            [Id] => 240902
            [Title] => Perry das Schnabeltier
            [Tracknum] => 11
            [Url] => file:////NADESICO/Musik/Disney/Phineas%20und%20Ferb%20-%20Das%20Musik%20Album/11%20-%20Perry%20das%20Schnabeltier.mp3
            [Year] => 2011
        )
    ...
)
```

---

```php
int LMS_CreatePlaylist (int $InstanzID, string $Name)
```

Erzeugt eine neue Playlist.  
Es wird die PlaylistID der Playlist zurückgegeben, oder `false` im Fehlerfall.  

---

```php
bool LMS_RenamePlaylist (int $InstanzID, int $PlaylistId, string $Name)
bool LMS_RenamePlaylistEx (int $InstanzID, int $PlaylistId, string $Name, bool $Overwrite)
```

Ändert den Namen der in `$PlaylistId` übergebenen Playlist in `$Name`.  
Soll eine vorhandene Playlist überschrieben werden, so ist `$Overwrite` auf `true`zu setzen.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_DeletePlaylist (int $InstanzID, int $PlaylistId)
```

Löscht die in `$PlaylistId` übergebene Playlist.  
Liefert `true`, wenn der Befehl an den LMS gesendet wurde, sonst `false`.  

> [!IMPORTANT]
> Der LMS bestätigt das Löschen nicht. `true` bedeutet nur, dass der Befehl übertragen wurde, nicht dass die Playlist existierte und gelöscht wurde.

---

```php
bool LMS_AddSongToPlaylist (int $InstanzID, int $PlaylistId, string $SongURL)
bool LMS_AddSongToPlaylistEx (int $InstanzID, int $PlaylistId, string $SongURL, int $Position)
```

Fügt der Playlist `$PlaylistId` einen in `$SongURL` übergeben Song hinzu.  
Der Song wird am Ende hinzugefügt, außer es wurde ein anderer Index in `$Position` übergeben.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_MoveSongInPlaylist (int $InstanzID, int $PlaylistId, int $Position, int $NewPosition)
```

Verschiebt die Position eines Song innerhalb einer Playlist.  
Es ist die PlaylistID in `$PlaylistId`, der alte Index in `$Position` und der Ziel-Index in `$NewPosition` zu übergeben.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_DeleteSongFromPlaylist (int $InstanzID, int $PlaylistId, int $Position)
```

Entfernt einen Song aus einer Playlist.  
Es ist die PlaylistID in `$PlaylistId`, und der zu entfernende Index in `$Position` zu übergeben.  
Liefert `true` bei Erfolg, sonst `false`.  

### 6. Alarm Playlisten

```php
array LMS_GetAlarmPlaylists (int $InstanzID)
```

Liefert Informationen über alle Playlisten welche für die Wecker benutzt werden können.  
Es wird ein mehrdimensionales Array mit allen Playlisten zurückgeben.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

|  Index   |  Typ   | Beschreibung               |
| :------: | :----: | :------------------------- |
| Category | string | Kategorie der Playlist     |
|  Title   | string | Name der Playlist          |
|   Url    | string | komplette URL der Playlist |

### 7. Favoriten

```php
array LMS_GetFavorites (int $InstanzID, string $FavoriteID)
```

Liefert Informationen über die unterhalb der `$FavoriteID` übergeben Favoriten.  
Zum auslesen der obersten Ebene der Favoriten ist ein leerer String zu übergeben.  
Es wird ein mehrdimensionales Array mit allen Favoriten der unter `$FavoritenID` vorhandenen Ebene zurückgeben.  
Dabei ist der erste Index die `$FavoriteID` des jeweiligen Favoriten.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

|  Index   |  Typ   | Beschreibung                                                  |
| :------: | :----: | :------------------------------------------------------------ |
|   Name   | string | Name des Eintrags                                             |
|   Type   | string | Typ des Eintrags                                              |
|   Url    | string | komplette URL                                                 |
| Isaudio  |  bool  | true wenn es ein Audiofile ist                                |
| Hasitems |  bool  | true wenn unterhalb des Eintrages noch Element vorhanden sind |

**Beispiel:**  

```php
print_r(LMS_GetFavorites(12345, '6.1'));
```

```php
Array
(
    [6.1] => Array
        (
            [Name] => Wenn sie
            [Isaudio] => 1
            [Icon] => music/28526/cover.png
            [Url] => file:///........./01-05- Wenn sie tanzt.mp3
            [Type] => audio
        )

)
```

---

```php
bool LMS_AddFavorite (int $InstanzID, string $ParentFavoriteID, string $Title, string $URL)
```

Fügt dem Favoriten `$ParentFavoriteID` einen in `$URL` übergeben Eintrag mit dem Namen aus `$Name` hinzu.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_AddFavoriteLevel (int $InstanzID, string $ParentFavoriteID, string $Title)
```

Fügt dem Favoriten `$ParentFavoriteID` einen neuen Unterordner mit dem Namen aus `$Name` hinzu.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_RenameFavorite (int $InstanzID, string $FavoriteID, string $Title)
```

Ändert den Namen des Favoriten `$FavoriteID` in den unter `$Title` angegeben Namen.
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_MoveFavorite (int $InstanzID, string $FavoriteID, string $NewParentFavoriteID)
```

Verschiebt dem Favoriten `$FavoriteID` unter den in `$NewParentFavoriteID` angegebenen Favoriten.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
bool LMS_DeleteFavorite (int $InstanzID, string $FavoriteID)
```

Löscht den in `$FavoriteID` übergebenen Favoriten.  
Liefert `true` bei Erfolg, sonst `false`.  

---

```php
array LMS_ExistsUrlInFavorite (int $InstanzID, string $URL)
array LMS_ExistsIdInFavorite (int $InstanzID, int $ID)
```

Prüft, ob die übergebene Datei in den Favoriten vorhanden ist.  
`$URL` ist die URL der Datei, wie sie z.B. `LMS_GetFavorites` oder die Songinfos im Feld `Url` liefern (`file:///…`, Kodierung wie `%20` beibehalten).  
`$ID` ist die Track-Id aus der Datenbank (z.B. `Track_id` aus `LMS_Search`), **nicht** die `$FavoriteID`.  
Liefert ein assoziiertes Array; ohne Treffer nur `Exists` mit `false`.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

| Index  |  Typ   | Beschreibung                                                 |
| :----: | :----: | :----------------------------------------------------------- |
| Exists |  bool  | True wenn die Datei in den Favoriten existiert               |
| Index  | string | Die `$FavoriteID` des gefundenen Favoriten (nur bei Treffer) |

**Beispiel:**  

```php
print_r(LMS_ExistsIdInFavorite(12345, 220161));
```

```php
Array
(
    [Exists] => 1
    [Index] => 0
)
```

### 8. Radio & Apps

```php
array LMS_GetRadios (int $InstanzID)
array LMS_GetApps (int $InstanzID)
```

Liefert alle Informationen zu installierten Plugins vom Typ Radio oder App.  
Liefert ein mehrdimensionales assoziiertes Array.  
Im Fehlerfall wird `false` zurückgegeben.  

**Array:**  

| Index  |  Typ   | Beschreibung                                            |
| :----: | :----: | :------------------------------------------------------ |
|  Icon  | string | URL zum Icon des Eintrags                               |
|  Cmd   | string | Das zu verwendende Kommando für den Player              |
| Weight |  int   | Sortierreihenfolge                                      |
|  Name  | string | Der Names des Eintrags                                  |
|  Type  | string | Der Typ des Eintrags, xmlbrowser oder xmlbrowser_search |

---

```php
array LMS_GetRadioOrAppData (int $InstanzID, string $Cmd, string $FolderID)
array LMS_GetRadioOrAppDataEx (int $InstanzID, string $Cmd, string $FolderID, string $Search)
```

Über den Befehl können die Menüs der von `LMS_GetRadios` und `LMS_GetApps` gelieferten Einträge gelesen werden.  
Liefert ein mehrdimensionales assoziiertes Array.  
`$Cmd` ist der Wert `Cmd` eines Eintrags aus `LMS_GetRadios` bzw. `LMS_GetApps`, z.B. `local`, `music`, `search`, `sounds` oder `youtube`. Welche Kommandos es gibt, hängt von den installierten Plugins ab.  
`$FolderID` ist ein leerer String für die oberste Ebene, sonst der Wert `Id` eines Eintrags mit `Hasitems` = `true` (z.B. `0` oder `0.1`).  
`$Search` enthält den Suchbegriff für Einträge vom Typ `xmlbrowser_search`.  
Im Fehlerfall wird `false` zurückgegeben.  

**Beispiel:**  

```php
print_r(LMS_GetRadioOrAppData(12345, 'sounds', ''));    // Ordner der Sounds-App
print_r(LMS_GetRadioOrAppData(12345, 'sounds', '0'));   // Einträge im ersten Ordner, Id 0.0, 0.1, …
print_r(LMS_GetRadioOrAppDataEx(12345, 'search', '', 'Anime'));
```

**Array:**  

|  Index   |  Typ   | Beschreibung                                                  |
| :------: | :----: | :------------------------------------------------------------ |
|    Id    | string | Die ID des Eintrags im Format x.x.x                           |
|   Name   | string | Name des Eintrags                                             |
|   Type   | string | Typ des Eintrags                                              |
|   Url    | string | komplette URL                                                 |
| Isaudio  |  bool  | true wenn es ein Audiofile ist                                |
| Hasitems |  bool  | true wenn unterhalb des Eintrages noch Element vorhanden sind |

### 9. Seitenweise Abfragen

Symcon begrenzt die Rückgabe einer Instanz-Funktion auf 1 MB. Bei großen Datenbanken überschreiten Funktionen, die alle Einträge auf einmal liefern (z.B. `LMS_GetSongsByGenre`, `LMS_Search`, `LMS_GetDirectoryByIDRecursive`), diese Grenze oder die Wartezeit auf den LMS und liefern dann `false`.
Die folgenden Funktionen liefern stattdessen einen Ausschnitt: `$Start` ist der Index des ersten Eintrags (ab 0), `$Count` die Anzahl der Einträge (1 bis 500).

```php
array LMS_GetArtistsPage(int $InstanzID, string $Search, int $Start, int $Count)
array LMS_GetGenresPage(int $InstanzID, string $Search, int $Start, int $Count)
array LMS_GetAlbumsPage(int $InstanzID, int $ArtistId, string $Search, int $Start, int $Count)
array LMS_GetSongsPage(int $InstanzID, int $GenreId, int $ArtistId, int $AlbumId, string $Search, int $Start, int $Count)
array LMS_GetPlaylistsPage(int $InstanzID, string $Search, int $Start, int $Count)
array LMS_GetPlaylistPage(int $InstanzID, int $PlaylistId, int $Start, int $Count)
array LMS_GetDirectoryPage(int $InstanzID, int $FolderID, int $Start, int $Count)
array LMS_GetFavoritesPage(int $InstanzID, string $FavoriteID, int $Start, int $Count)
array LMS_GetRadioOrAppDataPage(int $InstanzID, string $Cmd, string $FolderID, string $Search, int $Start, int $Count)
```

`$Search` schränkt auf Einträge mit diesem Suchbegriff ein, ein leerer String liefert alle.
Die IDs `$ArtistId`, `$GenreId` und `$AlbumId` sind Filter und lassen sich kombinieren, `0` bedeutet ohne Filter. Mit `$AlbumId` sind die Titel nach Titelnummer sortiert.
`$FolderID` `0` bzw. `$FavoriteID` und `$FolderID` als leerer String liefern die oberste Ebene.
Im Fehlerfall wird `false` zurückgegeben.

**Array:**

| Index |  Typ  | Beschreibung                                                    |
| :---: | :---: | :-------------------------------------------------------------- |
| Start |  int  | Index des ersten Eintrags                                       |
| Total |  int  | Anzahl aller Einträge im LMS, die zur Abfrage passen            |
| Items | array | Liste der Einträge dieses Ausschnitts in der Reihenfolge des LMS |

Ist `Start` plus die Anzahl der Einträge in `Items` kleiner als `Total`, gibt es weitere Einträge.

**Felder der Einträge in `Items`:**

|          Funktion           | Felder                                                                 |
| :-------------------------: | :--------------------------------------------------------------------- |
|     LMS_GetArtistsPage      | Id, Artist                                                             |
|      LMS_GetGenresPage      | Id, Genre                                                              |
|      LMS_GetAlbumsPage      | Id, Album, Year, Artist, Artist_id, Artwork_track_id                   |
|      LMS_GetSongsPage       | wie LMS_GetSongInfoBy*                                                 |
|    LMS_GetPlaylistsPage     | Id, Playlist, Url (ohne Anzahl und Dauer der Titel)                    |
|     LMS_GetPlaylistPage     | wie LMS_GetSongInfoBy*, dazu Index (Position in der Playlist ab 0)     |
|    LMS_GetDirectoryPage     | Id, Filename, Type, Coverid, Url                                       |
|    LMS_GetFavoritesPage     | Id, Name, Type, Image, Url, Isaudio, Hasitems                          |
|  LMS_GetRadioOrAppDataPage  | Id, Name, Type, Image, Url, Isaudio, Hasitems                          |

**Beispiel:**

```php
// Alle Titel eines Genres in Schritten von 200 lesen
$Start = 0;
do {
    $Page = LMS_GetSongsPage(12345, 521, 0, 0, '', $Start, 200);
    if ($Page === false) {
        break;
    }
    foreach ($Page['Items'] as $Song) {
        echo $Song['Artist'] . ' - ' . $Song['Title'] . PHP_EOL;
    }
    $Start += count($Page['Items']);
} while ((count($Page['Items']) > 0) && ($Start < $Page['Total']));
```

---

```php
array LMS_SearchPage(int $InstanzID, string $Value, int $Start, int $Count)
```

Sucht nach dem in `$Value` übergebenen String in der Datenbank des LMS.
`$Start` und `$Count` gelten für jede Kategorie einzeln.
Im Fehlerfall wird `false` zurückgegeben.

**Array:**

|    Index     |  Typ  | Beschreibung                                                        |
| :----------: | :---: | :------------------------------------------------------------------ |
|    Start     |  int  | Index des ersten Eintrags je Kategorie                              |
|    Total     |  int  | Anzahl aller Treffer                                                |
| Contributors | array | `Total` (Treffer) und `Items` (Liste mit Contributor_id, Contributor) |
|    Albums    | array | `Total` (Treffer) und `Items` (Liste mit Album_id, Album)           |
|    Tracks    | array | `Total` (Treffer) und `Items` (Liste mit Track_id, Track)           |

## 8. Aktionen  

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dennoch gibt es diverse Aktionen für die `LMS Splitter` Instanz.  
Wenn so eine Instanz als Ziel einer Aktion ausgewählt wurde, stehen folgende Aktionen zur Verfügung:  
![Aktionen](imgs/actions.png)  

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

PayPal:  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

Wunschliste:  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)  

## 10. Lizenz

IPS-Modul:  
[Custom NC-SA](../LICENSE)  
