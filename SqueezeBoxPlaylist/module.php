<?php

declare(strict_types=1);

/**
 * @package       Squeezebox
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.30
 *
 */
require_once __DIR__ . '/../libs/LibraryConsts.php';  // Konstanten
require_once __DIR__ . '/../libs/DebugHelper.php';  // diverse Klassen
require_once __DIR__ . '/../libs/SqueezeBoxClass.php';  // diverse Klassen
require_once __DIR__ . '/../libs/LMSSocket.php';  // Verbindung zum LMS
require_once __DIR__ . '/../libs/MessageHelper.php';  // Fehlermeldungen
require_once __DIR__ . '/../libs/SqueezeBoxPages.php';  // seitenweise Abfragen
require_once __DIR__ . '/../libs/SqueezeBoxTile.php';  // Kachel
require_once __DIR__ . '/../libs/SqueezeBoxTileBrowser.php';  // Kachel zum Durchsuchen
require_once __DIR__ . '/../libs/SqueezeBoxTileLibrary.php';  // Ansichten der Datenbank
eval('declare(strict_types=1);namespace SqueezeboxPlaylist {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace SqueezeboxPlaylist {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace SqueezeboxPlaylist {?>' . file_get_contents(__DIR__ . '/../libs/helper/SemaphoreHelper.php') . '}');

/**
 * SqueezeboxPlaylist: Die Playlist eines Players als eigene Kachel der Kachel-Visualisierung.
 * Zeigt die Titel, springt zu einem Titel, entfernt, verschiebt und speichert, und fügt Einträge aus der Datenbank,
 * den Favoriten, Radios und Apps des LMS hinzu. Die Instanz hat keine Statusvariablen; sie liest die Playlist seitenweise
 * vom LMS, sobald eine Kachel sie anfordert.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       4.30
 *
 * @property int $ParentID
 * @property resource|bool $Socket
 * @property array $Multi_TilePaths Pfade der Bilder je Kennung
 * @property null|int $TileCount Anzahl der Titel, null = unbekannt
 * @property int $TileRevision Ändert sich, wenn die Datenbank neu zu lesen ist
 * @property int $PlaylistRevision Ändert sich, wenn die Playlist neu zu lesen ist
 * @property array $PlaylistState Stamp (Zeitstempel der Playlist beim LMS), Tracks, Index (laufender Titel, -1 = keiner), Title, Artist
 * @property array $SyncGroup Adressen der übrigen Player der eigenen Sync-Gruppe
 * @method bool IORequestAction(string $Ident, mixed $Value)
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 * @method array GetBrowserTileData()
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 */
class SqueezeboxPlaylist extends IPSModuleStrict
{
    use \SqueezeBox\LMSSocket,
        \SqueezeBox\MessageHelper,
        \SqueezeBox\LMSPages,
        \SqueezeBox\TileLibrary,
        \SqueezeBox\TileBrowser,
        \SqueezeBox\DebugHelper,
        \SqueezeboxPlaylist\BufferHelper,
        \SqueezeboxPlaylist\Semaphore,
        \SqueezeboxPlaylist\InstanceStatus {
            \SqueezeboxPlaylist\InstanceStatus::MessageSink as IOMessageSink;
            \SqueezeboxPlaylist\InstanceStatus::RequestAction as IORequestAction;
            \SqueezeBox\TileBrowser::GetTileData as GetBrowserTileData;
        }

    /** Ansicht der Playlist in der Kachel. */
    private const ViewPlaylist = 'playlist';

    /** Tags der Titel in der Playlist: Interpret, Dauer, Album, Name des Streams. */
    private const PlaylistTags = 'tags:adlN';

    /** Größte Länge des Namens beim Speichern. */
    private const MaxNameLength = 100;

    /** Zustand ohne Daten vom LMS. */
    private const EmptyState = ['Stamp' => '', 'Tracks' => 0, 'Index' => -1, 'Title' => '', 'Artist' => '', 'Shuffle' => 0];

    /**
     * Texte des Kachel-Skripts dieses Moduls.
     *
     * @var string[]
     */
    private static array $TileTexts = ['Playlist', 'Add', 'Remove from playlist', 'Clear', 'Clear playlist', 'Save', 'Save playlist as', 'Playlist is empty', 'Nothing is playing', 'Shuffle', 'Off', 'Albums'];

    /**
     * Socket
     *
     * @var resource|bool
     */
    private $Socket = false;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->SetReceiveDataFilter('.*"Address":"".*');
        $this->RegisterPropertyString(\SqueezeBox\Playlist\Property::Address, '');
        $this->RegisterTimer(\SqueezeBox\Playlist\Timer::TileChanged, 0, 'IPS_RequestAction($_IPS["TARGET"], "' . \SqueezeBox\Playlist\Actions::Changed . '", true);');
        $this->ParentID = 0;
        $this->PlaylistRevision = 0;
        $this->PlaylistState = self::EmptyState;
        $this->SyncGroup = [];
        $this->RegisterTileBrowser();
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->SetReceiveDataFilter('.*"Address":"".*');
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);

        $this->ParentID = 0;
        $this->PlaylistRevision = time();
        $this->PlaylistState = self::EmptyState;
        $this->SyncGroup = [];
        $this->RegisterTileBrowser();
        $this->SetTimerInterval(\SqueezeBox\Playlist\Timer::TileChanged, 0);

        parent::ApplyChanges();

        $Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        $this->SetEventFilter([]);
        $this->SetSummary($Address);
        $this->RegisterTile();

        // Wenn Kernel nicht bereit, dann warten... wenn unser IO Aktiv wird, holen wir unsere Daten :)
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->RegisterParent();
        $this->IOChangeState(($this->HasActiveParent() && (trim($Address) != '')) ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * MessageSink
     *
     * @param int $TimeStamp
     * @param int $SenderID
     * @param int $Message
     * @param array $Data
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if (!IPS_InstanceExists($this->InstanceID)) {
            return;
        }
        if ($Message == IPS_KERNELSTARTED) {
            $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            $this->ApplyChanges();
            return;
        }
        // Vor dem Start des Kernels ist die Schnittstelle des Parents noch nicht verfügbar
        if ((IPS_GetKernelRunlevel() == KR_READY) && IPS_InstanceExists($SenderID)) {
            $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
        }
    }

    /**
     * RequestAction
     * Aktionen der Kachel und des Timers; die Instanz hat keine Statusvariablen.
     *
     * @param string $Ident
     * @param mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($this->IORequestAction($Ident, $Value)) {
            return;
        }
        if ($Ident == \SqueezeBox\Playlist\Actions::Changed) {
            $this->SetTimerInterval(\SqueezeBox\Playlist\Timer::TileChanged, 0);
            $this->UpdatePlaylistState();
            return;
        }
        if ($this->ProcessTileAction($Ident, $Value)) {
            return;
        }
        switch ($Ident) {
            case \SqueezeBox\Playlist\Actions::GoTo:
                $Result = $this->GoToTrack($Value);
                break;
            case \SqueezeBox\Playlist\Actions::Remove:
                $Result = $this->RemoveTrack($Value);
                break;
            case \SqueezeBox\Playlist\Actions::Move:
                $Result = $this->MoveTrack($Value);
                break;
            case \SqueezeBox\Playlist\Actions::Clear:
                $Result = ($this->Send(new \SqueezeBox\LMSData(['playlist', 'clear'], [])) === null) ? null : true;
                break;
            case \SqueezeBox\Playlist\Actions::Save:
                $Result = $this->SavePlaylist($Value);
                break;
            case \SqueezeBox\Playlist\Actions::Shuffle:
                // 0 = aus, 1 = Titel, 2 = Alben; die Visualisierung kann Zahlen als Float liefern
                if (is_float($Value) && ($Value == (int) $Value)) {
                    $Value = (int) $Value;
                }
                if (!is_int($Value) || ($Value < 0) || ($Value > 2)) {
                    $Result = false;
                    break;
                }
                $Result = ($this->Send(new \SqueezeBox\LMSData(['playlist', 'shuffle'], [(string) $Value])) === null) ? null : true;
                break;
            default:
                echo $this->Translate('Invalid Ident') . PHP_EOL;
                return;
        }
        if ($Result === false) {
            echo $this->Translate('Invalid Value.') . PHP_EOL;
            return;
        }
        if (($Result === true) && in_array($Ident, [\SqueezeBox\Playlist\Actions::Clear, \SqueezeBox\Playlist\Actions::Shuffle])) {
            $this->PlaylistEdited();
        }
    }

    /**
     * ReceiveData
     * Ereignisse des LMS für den eigenen Player (gefiltert auf playlist und client).
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $LMSData = new \SqueezeBox\LMSData();
        $LMSData->CreateFromGenericObject(json_decode($JSONString));
        $this->SendDebug('Receive Event', $LMSData, 0);
        $Own = (strtolower($LMSData->Address) === strtolower($this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address)));
        // Von den Einstellungen nur der Beitritt zu einer Sync-Gruppe (prefset server syncgroupid)
        if ((($LMSData->Command[0] ?? '') == 'prefset') && !in_array('syncgroupid', array_merge($LMSData->Command, (array) $LMSData->Data))) {
            return '';
        }
        switch ($LMSData->Command[0] ?? '') {
            case 'client':
                if (!$Own) {
                    break;
                }
                // Der Player hat sich an- oder abgemeldet
                $Gone = in_array($LMSData->Data[0] ?? ($LMSData->Command[1] ?? ''), ['disconnect', 'forget']);
                $this->SetStatus($Gone ? IS_INACTIVE : IS_ACTIVE);
                $this->PushTile();
                // no break
                // No break. Add additional comment above this line if intentional
            case 'prefset':
            case 'sync':
            case 'playlist':
                // Der LMS meldet eine Änderung oft in mehreren Ereignissen: erst nach einer kurzen Pause neu lesen
                if ($this->GetStatus() == IS_ACTIVE) {
                    $this->SetTimerInterval(\SqueezeBox\Playlist\Timer::TileChanged, \SqueezeBox\Playlist\Timer::Delay);
                }
                break;
        }
        return '';
    }

    /**
     * getTime
     * Zeitquelle für Timer. Die Symcon-Stubs der Unit-Tests verlangen diese Methode im Modul.
     *
     * @return int
     */
    protected function getTime(): int
    {
        return time();
    }

    /**
     * IOChangeState
     * Wird ausgeführt wenn sich der Status vom Parent ändert.
     *
     * @param  int $State
     * @return void
     */
    protected function IOChangeState(int $State): void
    {
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        if (($Address !== '') && !\SqueezeBox\LMSData::IsValidAddress($Address)) {
            $this->SetStatus(IS_EBASE + 2);
            return;
        }
        $Value = IS_INACTIVE;
        if (($State == IS_ACTIVE) && ($Address !== '')) {
            $Request = new \SqueezeBox\LMSData('connected', '?');
            $Request->Address = $Address;
            $LMSResponse = $this->SendPageRequest($Request);
            if ($LMSResponse != null) {
                $Value = (($LMSResponse->Data[0] ?? '') == '1') ? IS_ACTIVE : IS_INACTIVE;
            }
        }
        $this->SetStatus($Value);
        if ($Value == IS_ACTIVE) {
            $this->UpdatePlaylistState();
            // Die Verbindung steht (wieder): auch die Ansichten der Datenbank neu lesen
            $this->RefreshTileViews();
        } else {
            $this->PushTile();
        }
    }

    /**
     * Verbindung für die seitenweisen Abfragen (Trait LMSPages): eigene Verbindung zum LMS mit den Daten des Splitters.
     *
     * @param \SqueezeBox\LMSData $LMSData Die Abfrage.
     * @return ?\SqueezeBox\LMSData Die Antwort, NULL im Fehlerfall.
     */
    protected function SendPageRequest(\SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData
    {
        if (!$this->HasActiveParent()) {
            echo $this->Translate('Instance has no active parent.') . PHP_EOL;
            return null;
        }
        return $this->SendDirectViaSplitter($LMSData);
    }

    /**
     * Daten für die Kachel: zusätzlich zum Browser der laufende Titel und die Revision der Playlist.
     *
     * @return array
     */
    protected function GetTileData(): array
    {
        $State = $this->PlaylistState ?: self::EmptyState;
        return $this->GetBrowserTileData() + [
            'plrev' => $this->PlaylistRevision,
            'cur'   => $State['Index'],
            'shuf'  => $State['Shuffle'] ?? 0,
            'now'   => ['t' => $State['Title'], 's' => $State['Artist']]
        ];
    }

    /**
     * @return string[] Texte, die die Kachel übersetzt.
     */
    protected function GetTileTextKeys(): array
    {
        return array_merge(self::$TileBrowserTexts, $this->GetLibraryTileTextKeys(), self::$TileTexts);
    }

    /**
     * @return bool Der Player ist am LMS angemeldet.
     */
    protected function IsTileOnline(): bool
    {
        return $this->GetStatus() == IS_ACTIVE;
    }

    /**
     * @return ?int Anzahl der Titel in der Playlist.
     */
    protected function GetTileTotal(): ?int
    {
        return $this->IsTileOnline() ? ($this->PlaylistState ?: self::EmptyState)['Tracks'] : null;
    }

    /**
     * Liefert eine Seite: die Playlist des Players oder eine Ansicht der Datenbank.
     *
     * @param string $View Die Ansicht.
     * @param string $Id Der geöffnete Eintrag.
     * @param string $Query Suchtext.
     * @param int $Start Erster Eintrag.
     * @param int $Count Anzahl der Einträge.
     * @return null|array|false Array mit 'total' und 'items', false bei unbekannter Ansicht, null bei einem bereits gemeldeten Fehler.
     */
    protected function GetTilePage(string $View, string $Id, string $Query, int $Start, int $Count): null|array|false
    {
        $Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        if ($View !== self::ViewPlaylist) {
            return $this->GetLibraryTilePage($View, $Id, $Query, $Start, $Count, $Address);
        }
        if ($Id !== '') {
            return false;
        }
        $Page = $this->RequestPlaylist($Start, $Count);
        if ($Page === null) {
            return null;
        }
        $Items = [];
        foreach ($Page['Songs'] as $Song) {
            $Items[] = [
                'k' => 'song',
                'id'=> '',
                't' => (string) ($Song['Title'] ?? ''),
                's' => implode(' · ', array_filter([(string) ($Song['Artist'] ?? ''), (string) ($Song['Album'] ?? '')], static fn (string $Text): bool => $Text !== '')),
                'd' => (int) ($Song['Duration'] ?? 0)
            ];
        }
        return ['total' => $Page['Tracks'], 'items' => $Items];
    }

    /**
     * Spielt einen Eintrag ab (ersetzt die Playlist), hängt ihn an oder fügt ihn als Nächstes ein.
     *
     * @param string $Mode Start, Queue oder Next.
     * @param array $Request Angabe der Kachel: [Art, Kennung].
     * @return null|bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    protected function ExecuteTileItem(string $Mode, array $Request): ?bool
    {
        $Command = $this->GetLibraryTileCommand($Mode, $Request);
        if ($Command === null) {
            return false;
        }
        $Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        if ($Address == '') {
            echo $this->Translate('Address is not configured.') . PHP_EOL;
            return null;
        }
        // Über die eigene Verbindung: Antworten auf Befehle der Favoriten, Radios und Apps reicht der Splitter nicht durch
        $Command->Address = $Address;
        return ($this->SendPageRequest($Command) === null) ? null : true;
    }

    /**
     * @param string $Path Pfad des Bildes beim LMS.
     * @param int $Size Größte Breite und Höhe in Pixel.
     * @return string|false Die Rohdaten, false wenn es kein Bild gibt.
     */
    protected function GetTileImageRaw(string $Path, int $Size): string|false
    {
        return $this->GetLibraryTileImage($Path, $Size);
    }

    /**
     * @return ?array Url, User und Password der Weboberfläche des LMS, NULL ohne Verbindung.
     */
    protected function GetTileWebAccess(): ?array
    {
        $Connection = $this->GetLMSConnectionData();
        if ($Connection === null) {
            return null;
        }
        return ['Url' => 'http://' . $Connection['Host'] . ':' . $Connection['Webport'], 'User' => $Connection['User'], 'Password' => $Connection['Password']];
    }

    /**
     * Liest einen Ausschnitt der Playlist des Players.
     *
     * @param int $Start Index des ersten Titels (ab 0).
     * @param int $Count Anzahl der Titel.
     * @return ?array Fields (Felder des Players), Tracks (Anzahl aller Titel) und Songs (Liste), NULL im Fehlerfall.
     */
    private function RequestPlaylist(int $Start, int $Count): ?array
    {
        $Page = $this->RequestPage('status', $Start, $Count, [self::PlaylistTags], $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address));
        return ($Page === null) ? null : $this->DecodeStatus($Page['Lines']);
    }

    /**
     * Trennt die Antwort auf status in die Felder des Players und die Titel.
     *
     * @param array $Lines Zeilen der Antwort.
     * @return array Fields, Tracks und Songs.
     */
    private function DecodeStatus(array $Lines): array
    {
        $Fields = [];
        $First = count($Lines);
        foreach ($Lines as $Index => $Line) {
            if (str_starts_with((string) $Line, 'playlist index:')) {
                $First = $Index;
                break;
            }
            $Part = explode(':', (string) $Line, 2);
            if (count($Part) == 2) {
                $Fields[$Part[0]] = $Part[1];
            }
        }
        $Songs = (new \SqueezeBox\LMSSongInfo(array_slice($Lines, $First)))->GetAllSongs();
        return ['Fields' => $Fields, 'Tracks' => (int) ($Fields['playlist_tracks'] ?? 0), 'Songs' => $Songs];
    }

    /**
     * Liest den laufenden Titel und den Stand der Playlist und meldet Änderungen an die Kachel.
     *
     * @param bool $Edited Die Playlist wurde gerade selbst geändert: Die Kachel liest sie in jedem Fall neu.
     *
     * @return void
     */
    private function UpdatePlaylistState(bool $Edited = false): void
    {
        $Request = new \SqueezeBox\LMSData(['status', '-', '1'], [self::PlaylistTags]);
        $Request->Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        $LMSData = $this->SendPageRequest($Request);
        if ($LMSData === null) {
            return;
        }
        $LMSData->SliceData();
        $Status = $this->DecodeStatus($LMSData->Data);
        $Song = (count($Status['Songs']) > 0) ? reset($Status['Songs']) : [];
        $State = [
            'Stamp'  => (string) ($Status['Fields']['playlist_timestamp'] ?? ''),
            'Tracks' => $Status['Tracks'],
            'Index'  => ($Status['Tracks'] > 0) ? (int) ($Status['Fields']['playlist_cur_index'] ?? -1) : -1,
            'Title'  => (string) ($Song['Title'] ?? ''),
            'Artist' => (string) ($Song['Artist'] ?? ''),
            // 0 = aus, 1 = Titel, 2 = Alben
            'Shuffle' => (int) ($Status['Fields']['playlist shuffle'] ?? 0)
        ];
        // In einer Sync-Gruppe meldet der LMS Titelwechsel nur für den Master: auch die Ereignisse der Gruppe empfangen
        $Own = strtolower($Request->Address);
        $Group = [];
        foreach (['sync_master', 'sync_slaves'] as $Field) {
            foreach (explode(',', strtolower((string) ($Status['Fields'][$Field] ?? ''))) as $Member) {
                if (($Member !== $Own) && \SqueezeBox\LMSData::IsValidAddress($Member) && !in_array($Member, $Group)) {
                    $Group[] = $Member;
                }
            }
        }
        sort($Group);
        if ($Group !== $this->SyncGroup) {
            $this->SetEventFilter($Group);
        }
        $Old = $this->PlaylistState ?: self::EmptyState;
        if (($State === $Old) && !$Edited) {
            return;
        }
        if ($Edited || ($State['Stamp'] !== $Old['Stamp']) || ($State['Tracks'] !== $Old['Tracks']) || ($State['Shuffle'] !== ($Old['Shuffle'] ?? 0))) {
            $this->PlaylistRevision = $this->PlaylistRevision + 1;
        }
        $this->PlaylistState = $State;
        $this->TileCount = $State['Tracks'];
        $this->PushTile();
    }

    /**
     * Setzt den Empfangsfilter: vom eigenen Player die Ereignisse der Playlist, der Verbindung und der Synchronisierung,
     * von den übrigen Playern der Sync-Gruppe nur die der Playlist.
     *
     * @param array $Group Adressen der übrigen Player der Sync-Gruppe.
     *
     * @return void
     */
    private function SetEventFilter(array $Group): void
    {
        $this->SyncGroup = $Group;
        $Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        $Filter = preg_quote($Address) . '","Command":\["(?:playlist|client|sync|prefset)"';
        if (count($Group) > 0) {
            $Filter = '(?:' . $Filter . '|(?:' . implode('|', array_map('preg_quote', $Group)) . ')","Command":\["playlist")';
        }
        $this->SetReceiveDataFilter('.*"Address":"' . $Filter . '.*');
    }

    /**
     * Springt zu einem Titel der Playlist.
     *
     * @param mixed $Value JSON-Text [Index, Titel].
     * @return ?bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    private function GoToTrack(mixed $Value): ?bool
    {
        $Request = $this->DecodeTrackRequest($Value, 1);
        if ($Request === null) {
            return false;
        }
        return $this->RunOnTrack($Request[0], $Request[1], new \SqueezeBox\LMSData(['playlist', 'index'], [$Request[0]]));
    }

    /**
     * Entfernt einen Titel aus der Playlist.
     *
     * @param mixed $Value JSON-Text [Index, Titel].
     * @return ?bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    private function RemoveTrack(mixed $Value): ?bool
    {
        $Request = $this->DecodeTrackRequest($Value, 1);
        if ($Request === null) {
            return false;
        }
        return $this->RunOnTrack($Request[0], $Request[1], new \SqueezeBox\LMSData(['playlist', 'delete'], [$Request[0]]));
    }

    /**
     * Verschiebt einen Titel in der Playlist.
     *
     * @param mixed $Value JSON-Text [von Index, nach Index, Titel].
     * @return ?bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    private function MoveTrack(mixed $Value): ?bool
    {
        $Request = $this->DecodeTrackRequest($Value, 2);
        if (($Request === null) || ($Request[0] === $Request[1])) {
            return false;
        }
        return $this->RunOnTrack($Request[0], $Request[2], new \SqueezeBox\LMSData(['playlist', 'move'], [$Request[0], $Request[1]]));
    }

    /**
     * Speichert die Playlist des Players als Server-Playlist.
     *
     * @param mixed $Value Name der Playlist.
     * @return ?bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    private function SavePlaylist(mixed $Value): ?bool
    {
        $Name = is_string($Value) ? trim($Value) : '';
        if (($Name === '') || (mb_strlen($Name) > self::MaxNameLength) || (preg_match('/[\x00-\x1f\/\\\\]/', $Name) === 1)) {
            return false;
        }
        if ($this->Send(new \SqueezeBox\LMSData(['playlist', 'save'], [$Name, 'silent:1'])) === null) {
            return null;
        }
        $this->PushTileMessage(['type' => 'notice', 'text' => sprintf($this->Translate('Playlist saved as "%s".'), $Name)]);
        // Die Server-Playlisten der offenen Kacheln neu lesen
        $this->RefreshTileViews();
        return true;
    }

    /**
     * Zerlegt die Angabe der Kachel zu einem Titel.
     *
     * @param mixed $Value JSON-Text [Index, …, Titel].
     * @param int $Indexes Anzahl der Indexe vor dem Titel.
     * @return ?array Die Angabe, NULL wenn sie unzulässig ist.
     */
    private function DecodeTrackRequest(mixed $Value, int $Indexes): ?array
    {
        $Request = is_string($Value) ? json_decode($Value, true) : null;
        if (!is_array($Request) || !array_is_list($Request) || (count($Request) !== $Indexes + 1) || !is_string($Request[$Indexes])) {
            return null;
        }
        for ($i = 0; $i < $Indexes; $i++) {
            if (!is_int($Request[$i]) || ($Request[$i] < 0)) {
                return null;
            }
        }
        return $Request;
    }

    /**
     * Führt einen Befehl für einen Titel aus, wenn an seiner Stelle noch derselbe Titel steht. Die Kachel kann eine
     * ältere Liste zeigen (z.B. hat ein anderes Gerät die Playlist geändert), dann träfe der Befehl einen anderen Titel.
     *
     * @param int $Index Index des Titels.
     * @param string $Title Titel, wie ihn die Kachel zeigt.
     * @param \SqueezeBox\LMSData $Command Der Befehl.
     * @return ?bool true bei Erfolg oder wenn die Kachel neu liest, null bei einem bereits gemeldeten Fehler.
     */
    private function RunOnTrack(int $Index, string $Title, \SqueezeBox\LMSData $Command): ?bool
    {
        $Page = $this->RequestPlaylist($Index, 1);
        if ($Page === null) {
            return null;
        }
        $Song = (count($Page['Songs']) > 0) ? reset($Page['Songs']) : null;
        if (($Song === null) || ((string) ($Song['Title'] ?? '') !== $Title)) {
            $this->PushTileMessage(['type' => 'notice', 'text' => $this->Translate('The playlist has changed.')]);
            $this->PlaylistRevision = $this->PlaylistRevision + 1;
            $this->PushTile();
            return true;
        }
        if ($this->Send($Command) === null) {
            return null;
        }
        if (($Command->Command[1] ?? '') !== 'index') {
            $this->PlaylistEdited();
        }
        return true;
    }

    /**
     * Die Playlist wurde gerade selbst geändert: Die Antwort auf den eigenen Befehl kommt nicht als Ereignis an,
     * und beim Verschieben bleibt die Anzahl der Titel gleich. Deshalb liest die Kachel in jedem Fall neu.
     *
     * @return void
     */
    private function PlaylistEdited(): void
    {
        $this->UpdatePlaylistState(true);
        // Nach dem Verschieben eines Titels über den laufenden hinweg blieb der gemerkte Index um eins daneben
        // (live gesehen; Annahme: der LMS meldet direkt danach noch den alten Index). Kurz danach noch einmal lesen,
        // ein Ereignis für den eigenen Befehl kommt nicht.
        $this->SetTimerInterval(\SqueezeBox\Playlist\Timer::TileChanged, \SqueezeBox\Playlist\Timer::Delay);
    }

    /**
     * Sendet einen Befehl für den eigenen Player über den Splitter.
     *
     * @param \SqueezeBox\LMSData $LMSData Der Befehl.
     * @return ?\SqueezeBox\LMSData Die Antwort, NULL im Fehlerfall.
     */
    private function Send(\SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData
    {
        $Address = $this->ReadPropertyString(\SqueezeBox\Playlist\Property::Address);
        if ($Address == '') {
            echo $this->Translate('Address is not configured.') . PHP_EOL;
            return null;
        }
        if (!$this->HasActiveParent()) {
            echo $this->Translate('Instance has no active parent.') . PHP_EOL;
            return null;
        }
        $LMSData->Address = $Address;
        return $this->SendToSplitter($LMSData);
    }
}
