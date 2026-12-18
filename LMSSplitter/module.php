<?php

declare(strict_types=1);

/**
 * @package       Squeezebox
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.20
 *
 */

require_once __DIR__ . '/../libs/DebugHelper.php';  // diverse Klassen
require_once __DIR__ . '/../libs/SqueezeBoxClass.php';  // diverse Klassen
require_once __DIR__ . '/../libs/MessageHelper.php';  // Fehlermeldungen
require_once __DIR__ . '/../libs/SqueezeBoxPages.php';  // seitenweise Abfragen
require_once __DIR__ . '/../libs/SqueezeBoxTile.php';  // Kachel
require_once __DIR__ . '/../libs/SqueezeBoxTileBrowser.php';  // Kachel zum Durchsuchen
require_once __DIR__ . '/../libs/SqueezeBoxTileLibrary.php';  // Ansichten der Datenbank
eval('declare(strict_types=1);namespace LyrionMusicServer {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace LyrionMusicServer {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace LyrionMusicServer {?>' . file_get_contents(__DIR__ . '/../libs/helper/SemaphoreHelper.php') . '}');
eval('declare(strict_types=1);namespace LyrionMusicServer {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableHelper.php') . '}');
eval('declare(strict_types=1);namespace LyrionMusicServer {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableProfileHelper.php') . '}');

/**
 * LyrionMusicServer Klasse für die Kommunikation mit dem Lyrion Media-Server (LMS).
 * Erweitert IPSModule.
 *
 * @todo          Favoriten als Tabelle oder Baum ?! für das WF
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       4.20
 *
 * @property array $ReplyLMSData \SqueezeBox\LMSData Enthält die versendeten Befehle und speichert die Antworten.
 * @property string $Buffer EmpfangsBuffer
 * @property string $Host Adresse des LMS (aus IO-Parent ausgelesen)
 * @property int $ParentID Die InstanzeID des IO-Parent
 * @property array $Multi_Playlists Alle Datensätze der Playlisten
 * @property int $ScannerID VariablenID des Scanner State
 * @property string $WebHookSecretPlaylist
 * @property array $SelectedPlayers
 * @property resource|bool $Socket
 * @property array $Multi_TilePaths Pfade der Bilder je Kennung
 * @property null|int $TileCount Anzahl für die kleinste Kachel, null = unbekannt
 * @property int $TileRevision Ändert sich, wenn die Datenbank neu zu lesen ist
 * @property array $TilePlayers Player des LMS mit Instanz für die Kachel: id (Adresse), n (Name der Instanz), on (verbunden)
 *
 * @method array GetBrowserTileData()
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 * @method bool RegisterHook(string $WebHook)
 * @method bool UnregisterHook(string $WebHook)
 * @method void SetValueBoolean(string $Ident, bool $value)
 * @method void SetValueFloat(string $Ident, float $value)
 * @method void SetValueInteger(string $Ident, int $value)
 * @method void SetValueString(string $Ident, string $value)
 * @method void UnregisterProfile(string $Name)
 * @method int FindIDForIdent(string $Ident)
 * @method bool IORequestAction(string $Ident, mixed $Value)
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 * @method int IORegisterParent()
 */
class LyrionMusicServer extends IPSModuleStrict
{
    use \SqueezeBox\LMSSocket,
        \SqueezeBox\MessageHelper,
        \SqueezeBox\LMSPages,
        \SqueezeBox\TileLibrary,
        \SqueezeBox\TileBrowser,
        \SqueezeBox\LMSHTMLTable,
        \SqueezeBox\LMSSongURL,
        \SqueezeBox\DebugHelper,
        \LyrionMusicServer\VariableProfileHelper,
        \LyrionMusicServer\VariableHelper,
        \LyrionMusicServer\BufferHelper,
        \LyrionMusicServer\InstanceStatus,
        \LyrionMusicServer\Semaphore{
            \LyrionMusicServer\InstanceStatus::MessageSink as IOMessageSink; // MessageSink gibt es sowohl hier in der Klasse, als auch im Trait InstanceStatus. Hier wird für die Methode im Trait ein Alias benannt.
            \LyrionMusicServer\InstanceStatus::RegisterParent as IORegisterParent;
            \LyrionMusicServer\InstanceStatus::RequestAction as IORequestAction;
            \SqueezeBox\TileBrowser::GetTileData as GetBrowserTileData;
        }

    /** Sekunden, die auf die Antwort des LMS gewartet wird. */
    private const ResponseTimeout = 5.0;

    /** Größte Anzahl an Playern, die die Kachel anzeigt. */
    private const MaxTilePlayers = 100;

    /**
     * Texte des Kachel-Skripts dieses Moduls.
     *
     * @var string[]
     */
    private static array $TileTexts = ['Library', 'Playlists', 'Players', 'Player', 'No Player selected', 'not connected', 'No players'];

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
        $this->RegisterPropertyString(\SqueezeBox\Splitter\Property::Username, '');
        $this->RegisterPropertyString(\SqueezeBox\Splitter\Property::Password, '');
        $this->RegisterPropertyInteger(\SqueezeBox\Splitter\Property::Port, 9090);
        $this->RegisterPropertyInteger(\SqueezeBox\Splitter\Property::Webport, 9000);
        $this->RegisterPropertyBoolean(\SqueezeBox\Splitter\Property::ShowHTMLPlaylist, false);
        $Style = $this->GenerateHTMLStyleProperty();
        $this->RegisterPropertyString(\SqueezeBox\Splitter\Property::Table, json_encode($Style['Table']));
        $this->RegisterPropertyString(\SqueezeBox\Splitter\Property::Columns, json_encode($Style['Columns']));
        $this->RegisterPropertyString(\SqueezeBox\Splitter\Property::Rows, json_encode($Style['Rows']));
        $this->RegisterTimer(\SqueezeBox\Splitter\Timer::KeepAlive, 0, 'LMS_KeepAlive($_IPS["TARGET"]);');
        $this->RegisterTimer(\SqueezeBox\Splitter\Timer::RefreshPlayerList, 0, 'IPS_RequestAction($_IPS["TARGET"], "RefreshPlayerList", 0);');
        $this->RegisterTimer(\SqueezeBox\Splitter\Timer::TilePlayers, 0, 'IPS_RequestAction($_IPS["TARGET"], "' . \SqueezeBox\Splitter\Timer::TilePlayers . '", 0);');
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
        }
        $this->ReplyLMSData = [];
        $this->Buffer = '';
        $this->Multi_Playlists = [];
        $this->Host = '';
        $this->ParentID = 0;
        $this->ScannerID = 0;
        $this->SelectedPlayers = [];
        $this->TilePlayers = [];
        $this->RegisterTileBrowser();
    }

    /**
     * Migrate
     * @param  string $JSONData
     * @return string
     */
    public function Migrate(string $JSONData): string
    {
        $Data = json_decode($JSONData);
        if (property_exists($Data->configuration, 'showPlaylist')) {
            $Data->configuration->showHTMLPlaylist = $Data->configuration->showPlaylist;
            $vid = $this->FindIDForIdent('Playlists');
            if ($vid > 0) { //Migrate StatusVariable Playlist to HTMLPlaylist
                @IPS_SetIdent($vid, 'HTMLPlaylists');
            }
            $this->SendDebug('Migrate', json_encode($Data), 0);
            $this->LogMessage('Migrated settings:' . json_encode($Data), KL_MESSAGE);
        }
        return json_encode($Data);
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);
        $this->ReplyLMSData = [];
        $this->Buffer = '';
        $this->Multi_Playlists = [];
        $this->Host = '';
        $this->ParentID = 0;
        $this->ScannerID = 0;
        $this->TilePlayers = [];
        $this->RegisterTileBrowser();
        $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::TilePlayers, 0);
        parent::ApplyChanges();
        // Buffer leeren
        $this->ReplyLMSData = [];
        $this->Buffer = '';
        $this->RegisterTile();
        // Eigene Variablen
        $this->RegisterVariableString(\SqueezeBox\Splitter\Variables::Version, 'Version', [], 0);
        $this->RegisterVariableInteger(
            \SqueezeBox\Splitter\Variables::RescanState,
            'Scanner',
            [
                \SqueezeBox\Presentation::Icon         => 'magnifying-glass-music',
                \SqueezeBox\Presentation::Type         => VARIABLE_PRESENTATION_ENUMERATION,
                \SqueezeBox\Presentation\Enum::Options => json_encode(
                    [
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 0,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('standby'),
                            \SqueezeBox\Presentation\Enum::IconActive => true,
                            \SqueezeBox\Presentation\Enum::Icon       => 'magnifying-glass-music',
                            \SqueezeBox\Presentation\Enum::Color      => -1,
                        ],
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 1,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('abort'),
                            \SqueezeBox\Presentation\Enum::IconActive => true,
                            \SqueezeBox\Presentation\Enum::Icon       => 'xmark',
                            \SqueezeBox\Presentation\Enum::Color      => -1,
                        ],
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 2,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('scan'),
                            \SqueezeBox\Presentation\Enum::IconActive => true,
                            \SqueezeBox\Presentation\Enum::Icon       => 'magnifying-glass',
                            \SqueezeBox\Presentation\Enum::Color      => -1,
                        ],
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 3,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('only playlists'),
                            \SqueezeBox\Presentation\Enum::IconActive => true,
                            \SqueezeBox\Presentation\Enum::Icon       => 'file-magnifying-glass',
                            \SqueezeBox\Presentation\Enum::Color      => -1,
                        ],
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 4,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('completely'),
                            \SqueezeBox\Presentation\Enum::IconActive => true,
                            \SqueezeBox\Presentation\Enum::Icon       => 'folder-magnifying-glass',
                            \SqueezeBox\Presentation\Enum::Color      => -1,
                        ]
                    ]
                )

            ],
            1
        );
        $this->ScannerID = $this->FindIDForIdent(\SqueezeBox\Splitter\Variables::RescanState);
        $this->RegisterMessage($this->ScannerID, VM_UPDATE);
        $this->EnableAction(\SqueezeBox\Splitter\Variables::RescanState);

        $this->RegisterVariableString(
            \SqueezeBox\Splitter\Variables::RescanInfo,
            $this->Translate('Rescan state'),
            [
                \SqueezeBox\Presentation::Icon          => 'database',
                \SqueezeBox\Presentation::Type          => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                \SqueezeBox\Presentation\Value::Options => json_encode([
                    [
                        \SqueezeBox\Presentation\Value::Value       => '',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('standby'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'database',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'discovering_directory',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('discovering directory'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'file-magnifying-glass',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'directory_deleted',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('deleted directory'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'file-magnifying-glass',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'discovering_playlist',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('discovering playlist'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'list-music',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'playlist_new',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('discovering playlist'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'list-music',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'plugin_fulltext',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('plugin'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'folder-gear',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'updateStandaloneArtwork',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('update artwork'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'images',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ],
                    [
                        \SqueezeBox\Presentation\Value::Value       => 'dboptimize',
                        \SqueezeBox\Presentation\Value::Caption     => $this->Translate('optimize database'),
                        \SqueezeBox\Presentation\Value::IconActive  => true,
                        \SqueezeBox\Presentation\Value::Icon        => 'images',
                        \SqueezeBox\Presentation\Value::ColorActive => false,
                        \SqueezeBox\Presentation\Value::Color       => -1,
                    ]
                ])
            ],
            2
        );
        $this->RegisterVariableString(\SqueezeBox\Splitter\Variables::RescanProgress, $this->Translate('Rescan progress'), [], 3);
        $this->RegisterVariableInteger(\SqueezeBox\Splitter\Variables::Players, 'Number of players', [], 4);

        // ServerPlaylisten
        if ($this->ReadPropertyBoolean(\SqueezeBox\Splitter\Property::ShowHTMLPlaylist)) {
            if ($this->RegisterVariableString(
                \SqueezeBox\Splitter\Variables::HTMLPlaylists,
                $this->Translate('Playlists'),
                [
                    \SqueezeBox\Presentation::Type         => VARIABLE_PRESENTATION_WEB_CONTENT,
                    \SqueezeBox\Presentation\HTML::Type    => 0,
                    \SqueezeBox\Presentation\HTML::Padding => true
                ],
                6
            )) {
                IPS_SetIcon($this->FindIDForIdent(\SqueezeBox\Splitter\Variables::HTMLPlaylists), 'list-music');
            }
            $this->RegisterVariableInteger(
                \SqueezeBox\Splitter\Variables::PlayerSelect,
                $this->Translate('select player'),
                [
                    \SqueezeBox\Presentation::Icon         => 'volume-high',
                    \SqueezeBox\Presentation::Type         => VARIABLE_PRESENTATION_ENUMERATION,
                    \SqueezeBox\Presentation\Enum::Options => json_encode([
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 0,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('None'),
                            \SqueezeBox\Presentation\Enum::IconActive => false,
                            \SqueezeBox\Presentation\Enum::Icon       => '',
                            \SqueezeBox\Presentation\Enum::Color      => 0x00ff00
                        ],
                        [
                            \SqueezeBox\Presentation\Enum::Value      => 100,
                            \SqueezeBox\Presentation\Enum::Caption    => $this->Translate('All'),
                            \SqueezeBox\Presentation\Enum::IconActive => false,
                            \SqueezeBox\Presentation\Enum::Icon       => '',
                            \SqueezeBox\Presentation\Enum::Color      => 0xff0000
                        ]
                    ])
                ],
                5
            );
            $this->EnableAction(\SqueezeBox\Splitter\Variables::PlayerSelect);
            $this->RegisterMessage($this->InstanceID, FM_CHILDADDED);
            $this->RegisterMessage($this->InstanceID, FM_CHILDREMOVED);
        } else {
            $this->UnregisterVariable(\SqueezeBox\Splitter\Variables::HTMLPlaylists);
            $this->UnregisterVariable(\SqueezeBox\Splitter\Variables::PlayerSelect);
            $this->UnregisterMessage($this->InstanceID, FM_CHILDADDED);
            $this->UnregisterMessage($this->InstanceID, FM_CHILDREMOVED);
        }

        // Alte Profile entfernen
        $this->UnregisterProfile('LMS.PlayerSelect.' . $this->InstanceID);
        $this->UnregisterProfile('LMS.Scanner');

        // Wenn Kernel nicht bereit, dann warten... KR_READY kommt ja gleich
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }

        // ServerPlaylisten
        if ($this->ReadPropertyBoolean(\SqueezeBox\Splitter\Property::ShowHTMLPlaylist)) {
            $this->RegisterHook('LMSPlaylist' . $this->InstanceID);
        } else {
            $this->UnregisterHook('LMSPlaylist' . $this->InstanceID);
        }

        // Config prüfen
        $this->RegisterParent();

        // Wenn Parent aktiv, dann Anmeldung an der Hardware bzw. Datenabgleich starten
        if ($this->ParentID > 0) {
            $this->IOChangeState(IS_ACTIVE);
        }
    }

    /**
     * GetCompatibleParents
     *
     * @return string
     */
    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'require', 'moduleIDs' => [\SqueezeBox\GUID::IO]]);
    }

    /**
     * MessageSink
     *
     * @param  int $TimeStamp
     * @param  int $SenderID
     * @param  int $Message
     * @param  array $Data
     * @return void
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {

        if (!IPS_InstanceExists($this->InstanceID)) {
            return;
        }
        // Vor KR_READY sind fremde Instanzen nicht lesbar (RegisterParent liest den Host des IO); KernelReady holt es nach.
        if (IPS_InstanceExists($SenderID) && (IPS_GetKernelRunlevel() == KR_READY)) {
            $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
        }

        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->KernelReady();
                break;
            case VM_UPDATE:
                if (($SenderID == $this->ScannerID) && ($Data[0] == 0)) {
                    $this->RefreshPlaylistBuffer();
                    // Der Scan ist fertig: die Kacheln lesen die Datenbank neu
                    $this->RefreshTileViews();
                }
                break;
            case FM_CHILDADDED:
            case FM_CHILDREMOVED:
                // Verzögert aktualisieren, sonst hat eine neue Instanz noch keinen Namen.
                $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::RefreshPlayerList, 5000);
                break;
        }
    }

    /**
     * GetConfigurationForParent
     *
     * @return string
     */
    public function GetConfigurationForParent(): string
    {
        $Config[\SqueezeBox\IO\Property::Port] = $this->ReadPropertyInteger(\SqueezeBox\Splitter\Property::Port);
        $Config[\SqueezeBox\IO\Property::UseSSL] = false;
        return json_encode($Config);
    }

    /**
     * GetConfigurationForm
     *
     * @return string
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        if ($this->GetStatus() == IS_CREATING) {
            return json_encode($Form);
        }
        $Form['elements'][1]['objectID'] = $this->ParentID;
        $Form['elements'][1]['enabled'] = ($this->ParentID > 1);
        $this->SendDebug('FORM', json_encode($Form), 0);
        $this->SendDebug('FORM', json_last_error_msg(), 0);
        return json_encode($Form);
    }

    /**
     * RequestAction
     * Actionhandler der Statusvariablen. Interne SDK-Funktion.
     *
     * @param string                $Ident Der Ident der Statusvariable.
     * @param bool|float|int|string $Value Der angeforderte neue Wert.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        $this->ExecuteAction($Ident, $Value);
    }

    /**
     * KeepAlive
     * IPS-Instanz-Funktion 'LMS_KeepAlive'.
     * Sendet einen listen Abfrage an den LMS um die Kommunikation zu erhalten.
     *
     * @return bool true wenn LMS erreichbar, sonst false.
     */
    public function KeepAlive(): bool
    {
        $Data = new \SqueezeBox\LMSData('listen', '1');
        $ret = $this->Quiet(fn () => $this->Send($Data));
        if ($ret === null) {
            echo $this->Translate('Error on keepalive to LMS.') . PHP_EOL;
            return false;
        }
        if ($ret->Data[0] == '1') {
            return true;
        }
        echo $this->Translate('Error on keepalive to LMS.') . PHP_EOL;
        return false;
    }

    /**
     * SendSpecial
     * IPS-Instanz-Funktion 'LMS_SendSpecial'.
     * Sendet einen Anfrage an den LMS.
     *
     * @param string $Command Das zu sendende Kommando.
     * @param string $Value   Die zu sendenden Werte als JSON String.
     * @return array|bool Antwort des LMS als Array, false im Fehlerfall.
     */
    public function SendSpecial(string $Command, string $Value): bool|array
    {
        $Data = json_decode($Value, true);
        if ($Data === null) {
            echo $this->Translate('Value ist not valid JSON.') . PHP_EOL;
            return false;
        }
        $LMSData = new \SqueezeBox\LMSData($Command, $Data);
        $ret = $this->SendDirect($LMSData);
        if ($ret === null) {
            return false;
        }
        return $ret->Data;
    }

    /**
     * RestartServer
     * IPS-Instanz-Funktion 'LMS_RestartServer'.
     * Startet den LMS neu.
     *
     * @return bool True wenn der Befehl gesendet wurde, sonst false.
     */
    public function RestartServer(): bool
    {
        return $this->Send(new \SqueezeBox\LMSData('restartserver')) != null;
    }

    /**
     * RequestState
     * IPS-Instanz-Funktion 'LMS_RequestState'.
     * Fragt einen Wert des LMS ab. Es ist der Ident der Statusvariable zu übergeben.
     *
     * @param string $Ident Der Ident der abzufragenden Statusvariable.
     * @return bool True wenn erfolgreich.
     */
    public function RequestState(string $Ident): bool
    {
        if ($Ident == '') {
            echo $this->Translate('Invalid Ident') . PHP_EOL;
            return false;
        }
        switch ($Ident) {
            case \SqueezeBox\Splitter\Variables::Players:
                $LMSResponse = new \SqueezeBox\LMSData(['player', 'count'], '?');
                break;
            case \SqueezeBox\Splitter\Variables::Version:
                $LMSResponse = new \SqueezeBox\LMSData('version', '?');
                break;
            case \SqueezeBox\Splitter\Variables::Playlists:
                $this->RefreshPlaylistBuffer();
                return true;
            default:
                echo $this->Translate('Invalid Ident') . PHP_EOL;
                return false;
        }
        $LMSResponse = $this->SendDirect($LMSResponse);
        if ($LMSResponse === null) {
            return false;
        }
        return $this->DecodeLMSResponse($LMSResponse);
    }

    /**
     * GetAudioDirs
     * IPS-Instanz-Funktion 'LMS_GetAudioDirs'.
     * Liefert die Musikverzeichnisse des LMS.
     *
     * @return bool|array Verzeichnisse, false im Fehlerfall.
     */
    public function GetAudioDirs(): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['pref', 'mediadirs'], '?'));
        if ($LMSData === null) {
            return false;
        }
        return $LMSData->Data;
    }

    /**
     * GetPlaylistDir
     * IPS-Instanz-Funktion 'LMS_GetPlaylistDir'.
     * Liefert das Verzeichnis der Server-Playlisten.
     *
     * @return bool|string Verzeichnis, false im Fehlerfall.
     */
    public function GetPlaylistDir(): bool|string
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['pref', 'playlistdir'], '?'));
        if ($LMSData === null) {
            return false;
        }
        return $LMSData->Data[0];
    }

    /**
     * GetSyncGroups
     * IPS-Instanz-Funktion 'LMS_GetSyncGroups'.
     * Liefer ein Array welches die Gruppen mit ihren jeweiligen IPS-InstanzeIDs enthält.
     *
     * @return bool|array Array welches so viele Elemente wie Gruppen enthält.
     */
    public function GetSyncGroups(): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('syncgroups', '?'));
        if ($LMSData == null) {
            return false;
        }

        $AllPlayerIDs = IPS_GetInstanceListByModuleID(\SqueezeBox\GUID::Squeezebox);
        $Addresses = [];
        $ret = [];
        foreach ($AllPlayerIDs as $DeviceID) {
            $Addresses[$DeviceID] = IPS_GetProperty($DeviceID, \SqueezeBox\Device\Property::Address);
        }
        // Je Gruppe liefert der LMS sync_members und sync_member_names; ohne Gruppen eine leere Antwort.
        foreach ($LMSData->Data as $Line) {
            $Group = new \SqueezeBox\LMSTaggingData($Line);
            if (($Group->Name != 'sync_members') || ($Group->Value == '')) {
                continue;
            }
            $FoundInstanzIDs = [];
            $Search = explode(',', $Group->Value);
            foreach ($Search as $Value) {
                if (array_search($Value, $Addresses) !== false) {
                    $FoundInstanzIDs[] = array_search($Value, $Addresses);
                }
            }
            if (count($FoundInstanzIDs) > 0) {
                $ret[] = $FoundInstanzIDs;
            }
        }
        return $ret;
    }

    /**
     * GetPlayerInfo
     * IPS-Instanz-Funktion 'LMS_GetPlayerInfo'.
     *
     * @param int $Index Der Index des Player.
     * @example <code>
     * $ret = LMS_GetPlayerInfo(37340 \/*[LMSSplitter]*\/,6);
     * var_dump($ret);
     * </code>
     * @return bool|array Ein assoziiertes Array mit den Daten des Players.
     */
    public function GetPlayerInfo(int $Index): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('players', [(string) $Index, '1']));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $ret = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        if (!isset($ret['Playerid'])) {
            echo $this->Translate('Invalid index') . PHP_EOL;
            return false;
        }
        $DevicesIDs = IPS_GetInstanceListByModuleID(\SqueezeBox\GUID::Squeezebox);
        $FoundId = 0;
        foreach ($DevicesIDs as $Device) {
            if (IPS_GetProperty($Device, \SqueezeBox\Device\Property::Address) == $ret['Playerid']) {
                $FoundId = $Device;
            }
        }
        $ret['Instanceid'] = $FoundId;
        unset($ret['Count']);
        return $ret;
    }

    /**
     * Rescan
     * IPS-Instanz-Funktion 'LMS_Rescan'.
     * Startet einen rescan der Datenbank.
     *
     * @return bool True wenn erfolgreich.
     */
    public function Rescan(): bool
    {
        return $this->Send(new \SqueezeBox\LMSData('rescan')) != null;
    }

    /**
     * RescanPlaylists
     * IPS-Instanz-Funktion 'LMS_RescanPlaylists'.
     * Startet einen rescan der Datenbank für die Playlists.
     *
     * @return bool True wenn erfolgreich.
     */
    public function RescanPlaylists(): bool
    {
        return $this->Send(new \SqueezeBox\LMSData('rescan', 'playlists')) != null;
    }

    /**
     * WipeCache
     * IPS-Instanz-Funktion 'LMS_WipeCache'.
     * Löscht den Cache der DB.
     *
     * @return bool True wenn erfolgreich.
     */
    public function WipeCache(): bool
    {
        return $this->Send(new \SqueezeBox\LMSData('wipecache')) != null;
    }

    /**
     * AbortScan
     * IPS-Instanz-Funktion 'LMS_AbortScan'.
     * Bricht einen Scan der Datenbank ab.
     *
     * @return bool True wenn erfolgreich.
     */
    public function AbortScan(): bool
    {
        return $this->Send(new \SqueezeBox\LMSData('abortscan')) != null;
    }

    /**
     * GetLibraryInfo
     * IPS-Instanz-Funktion 'LMS_GetLibraryInfo'.
     *
     * @return bool|array
     */
    public function GetLibraryInfo(): bool|array
    {
        $genres = $this->SendDirect(new \SqueezeBox\LMSData(['info', 'total', 'genres'], '?'));
        if ($genres === null) {
            return false;
        }
        $artists = $this->SendDirect(LMSData: new \SqueezeBox\LMSData(['info', 'total', 'artists'], '?'));
        if ($artists === null) {
            return false;
        }
        $albums = $this->SendDirect(new \SqueezeBox\LMSData(['info', 'total', 'albums'], '?'));
        if ($albums === null) {
            return false;
        }
        $songs = $this->SendDirect(new \SqueezeBox\LMSData(['info', 'total', 'songs'], '?'));
        if ($songs === null) {
            return false;
        }
        $duration = $this->SendDirect(new \SqueezeBox\LMSData(['info', 'total', 'duration'], '?'));
        if ($duration === null) {
            return false;
        }
        $ret = [
            'Genres'   => (int) $genres->Data[0],
            'Artists'  => (int) $artists->Data[0],
            'Albums'   => (int) $albums->Data[0],
            'Songs'    => (int) $songs->Data[0],
            'Duration' => (int) $duration->Data[0]
        ];
        return $ret;
    }

    /**
     * GetGenres
     * IPS-Instanz-Funktion 'LMS_GetGenres'.
     *
     * @return  bool|array
     */
    public function GetGenres(): bool|array
    {
        return $this->GetGenresEx('');
    }

    /**
     * GetGenresEx
     * IPS-Instanz-Funktion 'LMS_GetGenresEx'.
     *
     * @param string $Search Suchstring
     * @return bool|array
     */
    public function GetGenresEx(string $Search): bool|array
    {
        $Data = [0, 100000];
        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('genres', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Genres = new \SqueezeBox\LMSTaggingArray($LMSData->Data);
        $Genres->Compact('Genre');
        return $Genres->DataArray();
    }

    /**
     * GetArtists
     * IPS-Instanz-Funktion 'LMS_GetArtists'.
     *
     * @return bool|array
     */
    public function GetArtists(): bool|array
    {
        return $this->GetArtistsEx('');
    }

    /**
     * GetArtistsEx
     * IPS-Instanz-Funktion 'LMS_GetArtistsEx'.
     *
     * @param string $Search Suchstring
     * @return bool|array
     */
    public function GetArtistsEx(string $Search): bool|array
    {
        $Data = [0, 100000];
        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('artists', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Artists = new \SqueezeBox\LMSTaggingArray($LMSData->Data);
        $Artists->Compact('Artist');
        return $Artists->DataArray();
    }

    /**
     * GetAlbums
     * IPS-Instanz-Funktion 'LMS_GetAlbums'.
     *
     * @return bool|array
     */
    public function GetAlbums(): bool|array
    {
        return $this->GetAlbumsEx('');
    }

    /**
     * GetAlbumsEx
     * IPS-Instanz-Funktion 'LMS_GetAlbumsEx'.
     *
     * @param string $Search Suchstring
     * @return bool|array
     */
    public function GetAlbumsEx(string $Search): bool|array
    {
        $Data = [0, 100000];
        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('albums', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Albums = new \SqueezeBox\LMSTaggingArray($LMSData->Data);
        $Albums->Compact('Album');
        return $Albums->DataArray();
    }

    /**
     * GetDirectoryByID
     * IPS-Instanz-Funktion 'LMS_GetDirectoryByID'. Liefert Informationen zu einem Verzeichnis.
     *
     * @param int $FolderID ID des Verzeichnis welches durchsucht werden soll. 0= root
     * @return bool|array Array mit den Quellen oder false bei Fehler.
     */
    public function GetDirectoryByID(int $FolderID): bool|array
    {
        if ($FolderID == 0) {
            $Data = ['0', 100000, 'tags:uc'];
        } else {
            $Data = ['0', 100000, 'tags:uc', 'folder_id:' . $FolderID];
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('mediafolder', $Data));
        if ($LMSData == null) {
            return false;
        }
        $LMSData->SliceData();

        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
    }

    /**
     * GetDirectoryByIDRecursive
     * IPS-Instanz-Funktion 'LMS_GetDirectoryByIDRecursive'. Liefert rekursiv Informationen zu einem Verzeichnis.
     *
     * @param int $FolderID ID des Verzeichnis welches durchsucht werden soll.
     * @return bool|array Array mit den Quellen oder false bei Fehler.
     */
    public function GetDirectoryByIDRecursive(int $FolderID): bool|array
    {
        if ($FolderID == 0) {
            echo $this->Translate('Search root recursive is not supported') . PHP_EOL;
            return false;
        } else {
            $Data = ['0', 100000, 'recursive:1', 'tags:uc', 'folder_id:' . $FolderID];
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('mediafolder', $Data));
        if ($LMSData == null) {
            return false;
        }
        $LMSData->SliceData();
        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
    }

    /**
     * GetDirectoryByURL
     * IPS-Instanz-Funktion 'LMS_GetDirectoryByURL'. Liefert rekursiv Informationen zu einem Verzeichnis.
     *
     * @param string $Directory URL des Verzeichnis welches durchsucht werden soll.
     * @return bool|array Array mit den Quellen oder false bei Fehler.
     */
    public function GetDirectoryByURL(string $Directory): bool|array
    {
        if ($Directory == '') {
            $Data = ['0', 100000, 'tags:uc'];
        } else {
            $Data = ['0', 100000, 'tags:uc', 'url:' . $Directory];
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('mediafolder', $Data));
        if ($LMSData == null) {
            return false;
        }
        $LMSData->SliceData();
        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
    }

    /**
     * GetDirectoryByURLRecursive
     * IPS-Instanz-Funktion 'LMS_GetDirectoryByURLRecursive'. Liefert rekursiv Informationen zu einem Verzeichnis.
     *
     * @param string $Directory URL des Verzeichnis welches durchsucht werden soll.
     * @return bool|array Array mit den Quellen oder false bei Fehler.
     */
    public function GetDirectoryByURLRecursive(string $Directory): bool|array
    {
        if ($Directory == '') {
            $Data = ['0', 100000, 'recursive:1', 'tags:uc'];
        } else {
            $Data = ['0', 100000, 'recursive:1', 'tags:uc', 'url:' . $Directory];
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('mediafolder', $Data));
        if ($LMSData == null) {
            return false;
        }
        $LMSData->SliceData();
        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
    }

    /**
     * GetPlaylists
     * IPS-Instanz-Funktion 'LMS_GetPlaylists'.
     * Liefert alle Server Playlisten.
     *
     * @return bool|array Array mit den Server-Playlists. FALSE im Fehlerfall.
     */
    public function GetPlaylists(): bool|array
    {
        return $this->GetPlaylistsEx('');
    }

    /**
     * GetPlaylistsEx
     * IPS-Instanz-Funktion 'LMS_GetPlaylistsEx'.
     * Liefert alle Server Playlisten.
     *
     * @param string $Search Such-String
     * @return bool|array Array mit den Server-Playlists. FALSE im Fehlerfall.
     */
    public function GetPlaylistsEx(string $Search): bool|array
    {
        if ($Search != '') {
            $Data = [0, 100000, 'search:' . $Search, 'tags:u'];
        } else {
            return $this->Multi_Playlists;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('playlists', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Playlists = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        foreach ($Playlists as $Key => $Playlist) {
            $Playlists[$Key]['Id'] = $Key;
            $Playlists[$Key]['Tracks'] = 0;
            $Playlists[$Key]['Duration'] = 0;
            $LMSSongData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'tracks'], [0, 100000, 'playlist_id:' . $Key, 'tags:d']));
            if ($LMSSongData === null) {
                echo sprintf($this->Translate('Error read Playlist %d .'), $Key) . PHP_EOL;
                continue;
            }
            $LMSSongData->SliceData();
            $SongInfo = new \SqueezeBox\LMSSongInfo($LMSSongData->Data);
            $Playlists[$Key]['Tracks'] = $SongInfo->CountAllSongs();
            $Playlists[$Key]['Duration'] = $SongInfo->GetTotalDuration();
        }
        return $Playlists;
    }

    /**
     * GetPlaylist
     * IPS-Instanz-Funktion 'LMS_GetPlaylist'.
     * Liefert alle Songs einer Playlist.
     *
     * @param int $PlaylistId Die Playlist welche gelesen werden soll.
     * @return bool|array Array mit Songs der Playlist.
     */
    public function GetPlaylist(int $PlaylistId): bool|array
    {
        $LMSSongData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'tracks'], [0, 10000, 'playlist_id:' . $PlaylistId, 'tags:gladiqrRtueJINpsy']));
        if ($LMSSongData === null) {
            return false;
        }
        $LMSSongData->SliceData();
        $SongInfo = new \SqueezeBox\LMSSongInfo($LMSSongData->Data);
        return $SongInfo->GetAllSongs();
    }

    /**
     * RenamePlaylist
     * IPS-Instanz-Funktion 'LMS_RenamePlaylist'.
     * Benennt eine Playlist um.
     *
     * @param int    $PlaylistId Die ID der Playlist welche umbenannt werden soll.
     * @param string $Name       Der neue Name der Playlist.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function RenamePlaylist(int $PlaylistId, string $Name): bool
    {
        return $this->RenamePlaylistEx($PlaylistId, $Name, false);
    }

    /**
     * RenamePlaylistEx
     * IPS-Instanz-Funktion 'LMS_RenamePlaylistEx'.
     * Benennt eine Playlist um.
     *
     * @param int    $PlaylistId Die ID der Playlist welche umbenannt werden soll.
     * @param string $Name       Der neue Name der Playlist.
     * @param bool   $Overwrite  True wenn eine eventuell vorhandene Playlist überschrieben werden soll.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function RenamePlaylistEx(int $PlaylistId, string $Name, bool $Overwrite): bool
    {
        if (!$Overwrite) {
            $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'rename'], ['playlist_id:' . $PlaylistId, 'newname:' . $Name, 'dry_run:1']));
            if ($LMSData === null) {
                return false;
            }
            $LMSData->SliceData();
            if (count($LMSData->Data) > 0) {
                if ((new \SqueezeBox\LMSTaggingData($LMSData->Data[0]))->Value == $PlaylistId) {
                    return true;
                }
                echo sprintf($this->Translate('Error rename Playlist. Name already used by Playlist %s'), (new \SqueezeBox\LMSTaggingData($LMSData->Data[0]))->Value) . PHP_EOL;
                return false;
            }
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'rename'], ['playlist_id:' . $PlaylistId, 'newname:' . $Name, 'dry_run:0']));
        if ($LMSData === null) {
            return false;
        }
        return true;
    }

    /**
     * CreatePlaylist
     * IPS-Instanz-Funktion 'LMS_CreatePlaylist'.
     * Erzeugt eine Playlist.
     *
     * @param string $Name Der Name für die neue Playlist.
     * @return int Die PlaylistId der neu erzeugten Playlist. FALSE im Fehlerfall.
     */
    public function CreatePlaylist(string $Name): bool|int
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'new'], 'name:' . $Name));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        if (strpos($LMSData->Data[0], 'playlist_id') === 0) {
            return (int) (new \SqueezeBox\LMSTaggingData($LMSData->Data[0]))->Value;
        }
        echo $this->Translate('Playlist already exists.') . PHP_EOL;
        return false;
    }

    /**
     * DeletePlaylist
     * IPS-Instanz-Funktion 'LMS_DeletePlaylist'.
     * Löscht eine Playlist.
     *
     * @param int $PlaylistId Die ID der zu löschenden Playlist.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function DeletePlaylist(int $PlaylistId): bool
    {
        // Der LMS bestätigt das Löschen nicht; die Antwort enthält nur das Echo des Befehls.
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'delete'], 'playlist_id:' . $PlaylistId));
        return $LMSData !== null;
    }

    /**
     * AddSongToPlaylist
     * IPS-Instanz-Funktion 'LMS_AddSongToPlaylist'.
     * Fügt einen Song einer Playlist hinzu.
     *
     * @param int    $PlaylistId Die ID der Playlist zu welcher ein Song hinzugefügt wird.
     * @param string $SongURL    Die URL des Song, Verzeichnisses oder Streams.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function AddSongToPlaylist(int $PlaylistId, string $SongURL): bool
    {
        return $this->AddSongToPlaylistEx($PlaylistId, $SongURL, -1);
    }

    /**
     * AddSongToPlaylistEx
     * IPS-Instanz-Funktion 'LMS_AddSongToPlaylistEx'.
     * Fügt einen Song einer Playlist an einer bestimmten Position hinzu.
     *
     * @param int    $PlaylistId Die ID der Playlist zu welcher ein Song hinzugefügt wird.
     * @param string $SongURL    Die URL des Song.
     * @param int    $Position   Die Position (1 = 1.Eintrag) an welcher der Song eingefügt wird.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function AddSongToPlaylistEx(int $PlaylistId, string $SongURL, int $Position): bool
    {
        if ($this->GetValidSongURL($SongURL) == false) {
            return false;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'edit'], ['cmd:add', 'playlist_id:' . $PlaylistId, 'url:' . $SongURL]));
        if ($LMSData === null) {
            return false;
        }

        if (isset($LMSData->Data[2]) && (strpos($LMSData->Data[2], 'url') === 0)) {
            if ($SongURL != (new \SqueezeBox\LMSTaggingData($LMSData->Data[2]))->Value) {
                echo $this->Translate('Error on add SongURL to playlist.') . PHP_EOL;
                return false;
            }
        }

        if ($Position == -1) {
            return true;
        }

        $LMSSongData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'tracks'], [0, 10000, 'playlist_id:' . $PlaylistId, 'tags:']));
        if ($LMSSongData === null) {
            echo $this->Translate('Error on move Song after adding to playlist.') . PHP_EOL;
            return false;
        }

        $OldPosition = new \SqueezeBox\LMSTaggingData(array_pop($LMSSongData->Data));
        if ($OldPosition->Name != 'count') {
            echo $this->Translate('Error on move Song after adding to playlist.') . PHP_EOL;
            return false;
        }
        // Der neue Song steht am Ende; seine Position (1 = 1.Eintrag) entspricht der Anzahl der Songs.
        return $this->MoveSongInPlaylist($PlaylistId, (int) $OldPosition->Value, $Position);
    }

    /**
     * DeleteSongFromPlaylist
     * IPS-Instanz-Funktion 'LMS_DeleteSongFromPlaylist'.
     * Entfernt einen Song aus einer Playlist.
     *
     * @param int $PlaylistId Die ID der Playlist aus welcher ein Song entfernt wird.
     * @param int $Position   Die Position (1 = 1.Eintrag) des Song welcher entfernt wird.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function DeleteSongFromPlaylist(int $PlaylistId, int $Position): bool
    {
        $Position--;
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'edit'], ['cmd:delete', 'playlist_id:' . $PlaylistId, 'index:' . $Position]));
        if ($LMSData == null) {
            return false;
        }
        $LMSData->SliceData();
        if (count($LMSData->Data) > 0) {
            echo $this->Translate('Error delete song from playlist.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * MoveSongInPlaylist
     * IPS-Instanz-Funktion 'LMS_MoveSongInPlaylist'.
     * Verschiebt die Position eines Song innerhalb einer Playlist.
     *
     * @param int $PlaylistId  Die ID der Playlist.
     * @param int $Position    Die Position (1 = 1.Eintrag) des Song welcher verschoben wird.
     * @param int $NewPosition Die neue Position (1 = 1.Eintrag) des zu verschiebenen Song.
     * @return bool TRUE bei Erfolg. FALSE im Fehlerfall.
     */
    public function MoveSongInPlaylist(int $PlaylistId, int $Position, int $NewPosition): bool
    {
        $Position--;
        $NewPosition--;
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'edit'], ['cmd:move', 'playlist_id:' . $PlaylistId, 'index:' . $Position, 'toindex:' . $NewPosition]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        if (count($LMSData->Data) > 0) {
            echo $this->Translate('Error on move Song in playlist.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * GetSongInfoByFileID
     * IPS-Instanz-Funktion 'LMS_GetSongInfoByFileID'.
     * Liefert Details zu einem Song anhand der ID.
     *
     * @param int $SongID Die ID des Song
     * @return bool|array Array mit den Daten des Song. FALSE wenn SongID unbekannt.
     */
    public function GetSongInfoByFileID(int $SongID): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('songinfo', ['0', '100', 'track_id:' . $SongID, 'tags:gladiqrRtueJINpsy']));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $SongInfo = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        if (!array_key_exists($SongID, $SongInfo)) {
            echo $this->Translate('SongID not valid.') . PHP_EOL;
            return false;
        }
        $SongInfo[$SongID]['Id'] = $SongID;
        return $SongInfo[$SongID];
    }

    /**
     * GetSongInfoByFileURL
     * IPS-Instanz-Funktion 'LMS_GetSongInfoByFileURL'.
     * Liefert Details zu einem Song anhand der URL.
     *
     * @param string $SongURL Die URL des Song
     * @return bool|array Array mit den Daten des Song. FALSE wenn Song unbekannt.
     */
    public function GetSongInfoByFileURL(string $SongURL): bool|array
    {
        if ($this->GetValidSongURL($SongURL) == false) {
            return false;
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('songinfo', ['0', '100', 'url:' . $SongURL, 'tags:gladiqrRtueJINpsy']));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $SongInfo = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        if (count($SongInfo) == 0) {
            echo $this->Translate('SongURL not found.') . PHP_EOL;
            return false;
        }
        $SongInfo[key($SongInfo)]['Track_id'] = key($SongInfo);
        return array_shift($SongInfo);
    }

    /**
     * GetSongsByGenre
     * IPS-Instanz-Funktion 'LMS_GetSongsByGenre'.
     * Liefert alle Songs eines Genres.
     *
     * @param int $GenreId GenreID aus LMS_GetGenres.
     * @return bool|array Songinfos, false im Fehlerfall.
     */
    public function GetSongsByGenre(int $GenreId): bool|array
    {
        return $this->GetSongsByGenreEx($GenreId, '');
    }

    /**
     * GetSongsByGenreEx
     * IPS-Instanz-Funktion 'LMS_GetSongsByGenreEx'.
     * Liefert alle Songs eines Genres, die den Suchbegriff enthalten.
     *
     * @param int $GenreId GenreID aus LMS_GetGenres.
     * @param string $Search Suchbegriff, leer = alle.
     * @return bool|array Songinfos, false im Fehlerfall.
     */
    public function GetSongsByGenreEx(int $GenreId, string $Search): bool|array
    {
        $Data = [0, 100000, 'tags:gladiqrRtueJINpsy', 'genre_id:' . $GenreId];
        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('songs', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $SongInfo = new \SqueezeBox\LMSSongInfo($LMSData->Data);
        return $SongInfo->GetAllSongs();
    }

    /**
     * GetSongsByArtist
     * IPS-Instanz-Funktion 'LMS_GetSongsByArtist'.
     * Liefert alle Songs eines Interpreten.
     *
     * @param int $ArtistId ArtistID aus LMS_GetArtists.
     * @return bool|array Songinfos, false im Fehlerfall.
     */
    public function GetSongsByArtist(int $ArtistId): bool|array
    {
        return $this->GetSongsByArtistEx($ArtistId, '');
    }

    /**
     * GetSongsByArtistEx
     * IPS-Instanz-Funktion 'LMS_GetSongsByArtistEx'.
     * Liefert alle Songs eines Interpreten, die den Suchbegriff enthalten.
     *
     * @param int $ArtistId ArtistID aus LMS_GetArtists.
     * @param string $Search Suchbegriff, leer = alle.
     * @return bool|array Songinfos, false im Fehlerfall.
     */
    public function GetSongsByArtistEx(int $ArtistId, string $Search): bool|array
    {
        $Data = [0, 100000, 'tags:gladiqrRtueJINpsy', 'artist_id:' . $ArtistId];
        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('songs', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $SongInfo = new \SqueezeBox\LMSSongInfo($LMSData->Data);
        return $SongInfo->GetAllSongs();
    }

    /**
     * GetSongsByAlbum
     * IPS-Instanz-Funktion 'LMS_GetSongsByAlbum'.
     * Liefert alle Songs eines Albums.
     *
     * @param int $AlbumId AlbumID aus LMS_GetAlbums.
     * @return bool|array Songinfos, false im Fehlerfall.
     */
    public function GetSongsByAlbum(int $AlbumId): bool|array
    {
        return $this->GetSongsByAlbumEx($AlbumId, '');
    }

    /**
     * GetSongsByAlbumEx
     * IPS-Instanz-Funktion 'LMS_GetSongsByAlbumEx'.
     * Liefert alle Songs eines Albums, die den Suchbegriff enthalten.
     *
     * @param int $AlbumId AlbumID aus LMS_GetAlbums.
     * @param string $Search Suchbegriff, leer = alle.
     * @return bool|array Songinfos, false im Fehlerfall.
     */
    public function GetSongsByAlbumEx(int $AlbumId, string $Search): bool|array
    {
        $Data = [0, 100000, 'tags:gladiqrRtueJINpsy', 'album_id:' . $AlbumId];
        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('songs', $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $SongInfo = new \SqueezeBox\LMSSongInfo($LMSData->Data);
        return $SongInfo->GetAllSongs();
    }

    /**
     * Search
     * IPS-Instanz-Funktion 'LMS_Search'.
     * Sucht in der Datenbank nach Interpreten, Titeln und Alben.
     *
     * @param string $Value Suchbegriff, darf nicht leer sein.
     * @return bool|array ['Contributors' => …, 'Tracks' => …, 'Albums' => …], false im Fehlerfall.
     */
    public function Search(string $Value): bool|array
    {
        if ($Value == '') {
            echo sprintf($this->Translate('%s can not be empty.'), 'Value') . PHP_EOL;
            return false;
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('search', [0, 100000, 'term:' . $Value]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Result = [];
        $Result['Contributors'] = (new \SqueezeBox\LMSTaggingArray($LMSData->Data, 'contributor_id', 'contributor'))->DataArray();
        $Result['Tracks'] = (new \SqueezeBox\LMSTaggingArray($LMSData->Data, 'track_id', 'track'))->DataArray();
        $Result['Albums'] = (new \SqueezeBox\LMSTaggingArray($LMSData->Data, 'album_id', 'album'))->DataArray();
        return $Result;
    }

    /**
     * GetArtistsPage
     * IPS-Instanz-Funktion 'LMS_GetArtistsPage'.
     * Liefert einen Ausschnitt der Interpreten.
     *
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Artist), false im Fehlerfall.
     */
    public function GetArtistsPage(string $Search, int $Start, int $Count): bool|array
    {
        return $this->LoadArtistsPage([], $Search, $Start, $Count) ?? false;
    }

    /**
     * GetGenresPage
     * IPS-Instanz-Funktion 'LMS_GetGenresPage'.
     * Liefert einen Ausschnitt der Genres.
     *
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Genre), false im Fehlerfall.
     */
    public function GetGenresPage(string $Search, int $Start, int $Count): bool|array
    {
        return $this->LoadGenresPage($Search, $Start, $Count) ?? false;
    }

    /**
     * GetAlbumsPage
     * IPS-Instanz-Funktion 'LMS_GetAlbumsPage'.
     * Liefert einen Ausschnitt der Alben, optional nur die eines Interpreten.
     *
     * @param int $ArtistId ArtistID aus LMS_GetArtists, 0 = alle Interpreten.
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Album, Year, Artist, Artist_id, Artwork_track_id), false im Fehlerfall.
     */
    public function GetAlbumsPage(int $ArtistId, string $Search, int $Start, int $Count): bool|array
    {
        return $this->LoadAlbumsPage(($ArtistId > 0) ? ['artist_id:' . $ArtistId] : [], $Search, $Start, $Count) ?? false;
    }

    /**
     * GetSongsPage
     * IPS-Instanz-Funktion 'LMS_GetSongsPage'.
     * Liefert einen Ausschnitt der Titel. Die Filter Genre, Interpret und Album lassen sich kombinieren.
     * Mit AlbumID sind die Titel nach Titelnummer sortiert, sonst nach Name.
     *
     * @param int $GenreId GenreID aus LMS_GetGenres, 0 = alle.
     * @param int $ArtistId ArtistID aus LMS_GetArtists, 0 = alle.
     * @param int $AlbumId AlbumID aus LMS_GetAlbums, 0 = alle.
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Songinfos), false im Fehlerfall.
     */
    public function GetSongsPage(int $GenreId, int $ArtistId, int $AlbumId, string $Search, int $Start, int $Count): bool|array
    {
        $Filter = [];
        foreach (['genre_id' => $GenreId, 'artist_id' => $ArtistId, 'album_id' => $AlbumId] as $Name => $Id) {
            if ($Id > 0) {
                $Filter[] = $Name . ':' . $Id;
            }
        }
        return $this->LoadSongsPage($Filter, $Search, $Start, $Count) ?? false;
    }

    /**
     * GetPlaylistsPage
     * IPS-Instanz-Funktion 'LMS_GetPlaylistsPage'.
     * Liefert einen Ausschnitt der Server-Playlisten. Anders als LMS_GetPlaylists ohne Anzahl und Dauer der Titel.
     *
     * @param string $Search Suchbegriff, leer = alle.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Playlist, Url), false im Fehlerfall.
     */
    public function GetPlaylistsPage(string $Search, int $Start, int $Count): bool|array
    {
        return $this->LoadPlaylistsPage($Search, $Start, $Count) ?? false;
    }

    /**
     * GetPlaylistPage
     * IPS-Instanz-Funktion 'LMS_GetPlaylistPage'.
     * Liefert einen Ausschnitt der Titel einer Server-Playlist.
     *
     * @param int $PlaylistId PlaylistID aus LMS_GetPlaylists.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Songinfos mit Index = Position in der Playlist ab 0), false im Fehlerfall.
     */
    public function GetPlaylistPage(int $PlaylistId, int $Start, int $Count): bool|array
    {
        return $this->LoadPlaylistPage($PlaylistId, $Start, $Count) ?? false;
    }

    /**
     * GetDirectoryPage
     * IPS-Instanz-Funktion 'LMS_GetDirectoryPage'.
     * Liefert einen Ausschnitt eines Verzeichnisses.
     *
     * @param int $FolderID ID des Verzeichnisses, 0 = oberste Ebene.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Filename, Type, Coverid, Url), false im Fehlerfall.
     */
    public function GetDirectoryPage(int $FolderID, int $Start, int $Count): bool|array
    {
        return $this->LoadDirectoryPage($FolderID, $Start, $Count) ?? false;
    }

    /**
     * SearchPage
     * IPS-Instanz-Funktion 'LMS_SearchPage'.
     * Sucht in der Datenbank des LMS und liefert je Kategorie einen Ausschnitt der Treffer.
     * Start und Count gelten für jede Kategorie einzeln.
     *
     * @param string $Value Suchbegriff.
     * @param int $Start Index des ersten Eintrags je Kategorie (ab 0).
     * @param int $Count Anzahl der Einträge je Kategorie (1 bis 500).
     * @return bool|array Array mit Start, Total (alle Treffer), Contributors, Albums und Tracks (je Total und Items), false im Fehlerfall.
     */
    public function SearchPage(string $Value, int $Start, int $Count): bool|array
    {
        return $this->LoadSearchPage($Value, $Start, $Count) ?? false;
    }

    /**
     * GetFavoritesPage
     * IPS-Instanz-Funktion 'LMS_GetFavoritesPage'.
     * Liefert einen Ausschnitt der Favoriten einer Ebene.
     *
     * @param string $FavoriteID ID des Ordners, '' für die oberste Ebene.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Name, Type, Image, Url, Isaudio, Hasitems), false im Fehlerfall.
     */
    public function GetFavoritesPage(string $FavoriteID, int $Start, int $Count): bool|array
    {
        return $this->LoadMenuPage('favorites', $FavoriteID, '', $Start, $Count) ?? false;
    }

    /**
     * GetRadioOrAppDataPage
     * IPS-Instanz-Funktion 'LMS_GetRadioOrAppDataPage'.
     * Liefert einen Ausschnitt der Einträge eines Radios oder einer App.
     *
     * @param string $Cmd Kommando des Radios bzw. der App aus LMS_GetRadios oder LMS_GetApps.
     * @param string $FolderID ID des Ordners, '' für die oberste Ebene.
     * @param string $Search Suchbegriff, leer = ohne Suche.
     * @param int $Start Index des ersten Eintrags (ab 0).
     * @param int $Count Anzahl der Einträge (1 bis 500).
     * @return bool|array Array mit Start, Total und Items (Id, Name, Type, Image, Url, Isaudio, Hasitems), false im Fehlerfall.
     */
    public function GetRadioOrAppDataPage(string $Cmd, string $FolderID, string $Search, int $Start, int $Count): bool|array
    {
        return $this->LoadMenuPage($Cmd, $FolderID, $Search, $Start, $Count) ?? false;
    }

    /**
     * GetAlarmPlaylists
     * IPS-Instanz-Funktion 'LMS_GetAlarmPlaylists'.
     * Liefert alle Playlisten welche für den Wecker genutzt werden können.
     *
     * @return bool|array Array mit den Server-Playlists. FALSE im Fehlerfall.
     */
    public function GetAlarmPlaylists(): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['alarm', 'playlists'], [0, 100000]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data, 'category'))->DataArray();
    }

    /**
     * GetFavorites
     * IPS-Instanz-Funktion 'LMS_GetFavorites'.
     * Liefert ein Array mit allen in $FavoriteID enthaltenen Favoriten.
     *
     * @param string $FavoriteID ID des Favoriten welcher ausgelesen werden soll. '' für oberste Ebene.
     * @return bool|array
     */
    public function GetFavorites(string $FavoriteID): bool|array
    {
        if ($FavoriteID == '') {
            $Data = [0, 100000, 'want_url:1', 'item_id:.'];
        } else {
            $Data = [0, 100000, 'want_url:1', 'item_id:' . $FavoriteID];
        }
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'items'], $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        array_shift($LMSData->Data);
        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
    }

    /**
     * AddFavorite
     * IPS-Instanz-Funktion 'LMS_AddFavorite'.
     * Fügt einem Favoriten-Ordner einen Eintrag hinzu.
     *
     * @param string $ParentFavoriteID ID des Ordners, '' = oberste Ebene.
     * @param string $Title Name des neuen Favoriten.
     * @param string $URL URL des Favoriten.
     * @return bool True bei Erfolg, sonst false.
     */
    public function AddFavorite(string $ParentFavoriteID, string $Title, string $URL): bool
    {
        if ($this->GetValidSongURL($URL) == false) {
            return false;
        }

        if ($ParentFavoriteID == '') {
            $ParentFavoriteID = '10000';
        } else {
            $ParentFavoriteID .= '.10000';
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'add'], ['item_id:' . $ParentFavoriteID, 'title:' . $Title, 'url:' . $URL]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        return $this->CheckResponse($LMSData->Data[0] == 'count:1');
    }

    /**
     * AddFavoriteLevel
     * IPS-Instanz-Funktion 'LMS_AddFavoriteLevel'.
     * Erzeugt eine neue Ebene unterhalb $ParentFavoriteID mit dem Namen von $Title.
     *
     * @param string $ParentFavoriteID Die ID des Favoriten unter dem die neue Ebene erzeugt wird. '0' oder '' = root '3' = ID 3 '3.0' => ID 3.0
     * @param string $Title            Der Name der neuen Ebene.
     * @return bool TRUE bei Erfolg, sonst FALSE.
     */
    public function AddFavoriteLevel(string $ParentFavoriteID, string $Title): bool
    {
        if ($ParentFavoriteID == '') {
            $ParentFavoriteID = '10000';
        } else {
            $ParentFavoriteID .= '.10000';
        }

        $Data = ['item_id:' . $ParentFavoriteID, 'title:' . $Title];
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'addlevel'], $Data));
        if ($LMSData === null) {
            return false;
        }

        $LMSData->SliceData();

        return $this->CheckResponse($LMSData->Data[0] == 'count:1');
    }

    /**
     * DeleteFavorite
     * IPS-Instanz-Funktion 'LMS_DeleteFavorite'.
     * Löscht einen Eintrag aus den Favoriten.
     *
     * @param string $FavoriteID Die ID des Favoriten welcher gelöscht werden soll.
     * @return bool TRUE bei Erfolg, sonst FALSE.
     */
    public function DeleteFavorite(string $FavoriteID): bool
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'delete'], 'item_id:' . $FavoriteID));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();

        return $this->CheckResponse(count($LMSData->Data) == 0);
    }

    /**
     * RenameFavorite
     * IPS-Instanz-Funktion 'LMS_RenameFavorite'.
     * Benennt eine Favoriten um.
     *
     * @param string $FavoriteID Die ID des Favoriten welcher umbenannt werden soll.
     * @param string $Title      Der neue Name des Favoriten.
     * @return bool TRUE bei Erfolg, sonst FALSE.
     */
    public function RenameFavorite(string $FavoriteID, string $Title): bool
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'rename'], ['item_id:' . $FavoriteID, 'title:' . $Title]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();

        return $this->CheckResponse(count($LMSData->Data) == 0);
    }

    /**
     * MoveFavorite
     * IPS-Instanz-Funktion 'LMS_MoveFavorite'.
     * Verschiebt einen Favoriten.
     *
     * @param string $FavoriteID          Die ID des Favoriten welcher verschoben werden soll.
     * @param string $NewParentFavoriteID Das Ziel des zu verschiebenen Favoriten.
     * @return bool TRUE bei Erfolg, sonst FALSE.
     */
    public function MoveFavorite(string $FavoriteID, string $NewParentFavoriteID): bool
    {
        if ($NewParentFavoriteID == '') {
            $NewParentFavoriteID = '10000';
        } else {
            $NewParentFavoriteID .= '.10000';
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'move'], ['from_id:' . $FavoriteID, 'to_id:' . $NewParentFavoriteID]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();

        return $this->CheckResponse(count($LMSData->Data) == 0);
    }

    /**
     * ExistsUrlInFavorite
     * IPS-Instanz-Funktion 'LMS_ExistsUrlInFavorite'.
     * Prüft, ob eine URL in den Favoriten vorhanden ist.
     *
     * @param  string $URL URL der Datei wie in den Songinfos bzw. Favoriten (Kodierung beibehalten).
     * @return bool|array ['Exists' => bool, 'Index' => FavoriteID (nur bei Treffer)], false im Fehlerfall.
     */
    public function ExistsUrlInFavorite(string $URL): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'exists'], $URL));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Result = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        // Ohne Treffer (z.B. unbekannte Track-Id) fehlt exists in der Antwort.
        return isset($Result['Exists']) ? $Result : ['Exists' => false];
    }

    /**
     * ExistsIdInFavorite
     * IPS-Instanz-Funktion 'LMS_ExistsIdInFavorite'.
     * Prüft, ob ein Titel der Datenbank in den Favoriten vorhanden ist.
     *
     * @param  int $ID Track-Id aus der Datenbank (nicht die FavoriteID).
     * @return bool|array ['Exists' => bool, 'Index' => FavoriteID (nur bei Treffer)], false im Fehlerfall.
     */
    public function ExistsIdInFavorite(int $ID): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData(['favorites', 'exists'], [$ID]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        $Result = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        // Ohne Treffer (z.B. unbekannte Track-Id) fehlt exists in der Antwort.
        return isset($Result['Exists']) ? $Result : ['Exists' => false];
    }

    /**
     * GetRadios
     * IPS-Instanz-Funktion 'LMS_GetRadios'.
     * Liefert die Einträge der Radio-Plugins.
     *
     * @return bool|array Einträge mit Cmd, Name, Type, Icon und Weight, false im Fehlerfall.
     */
    public function GetRadios(): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('radios', [0, 100000]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        return $this->DecodeMenuItems($LMSData->Data);
    }

    /**
     * GetApps
     * IPS-Instanz-Funktion 'LMS_GetApps'.
     * Liefert die Einträge der App-Plugins.
     *
     * @return bool|array Einträge mit Cmd, Name, Type, Icon und Weight, false im Fehlerfall.
     */
    public function GetApps(): bool|array
    {
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('apps', [0, 100000]));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        return $this->DecodeMenuItems($LMSData->Data);
    }

    /**
     * GetRadioOrAppData
     * IPS-Instanz-Funktion 'LMS_GetRadioOrAppData'.
     * Liefert ein Menü eines Radio- oder App-Plugins.
     *
     * @param  string $Cmd      Wert Cmd aus GetRadios bzw. GetApps.
     * @param  string $FolderID Leer für die oberste Ebene, sonst die Id eines Eintrags (z.B. 0.1).
     * @return bool|array Einträge mit Id, Name, Type, Url, Isaudio, Hasitems, false im Fehlerfall.
     */
    public function GetRadioOrAppData(string $Cmd, string $FolderID): bool|array
    {
        return $this->GetRadioOrAppDataEx($Cmd, $FolderID, '');
    }

    /**
     * GetRadioOrAppDataEx
     * IPS-Instanz-Funktion 'LMS_GetRadioOrAppDataEx'.
     * Liefert ein Menü eines Radio- oder App-Plugins, bei Einträgen vom Typ xmlbrowser_search mit Suchbegriff.
     *
     * @param  string $Cmd      Wert Cmd aus GetRadios bzw. GetApps.
     * @param  string $FolderID Leer für die oberste Ebene, sonst die Id eines Eintrags (z.B. 0.1).
     * @param  string $Search   Suchbegriff oder leer.
     * @return bool|array Einträge mit Id, Name, Type, Url, Isaudio, Hasitems, false im Fehlerfall.
     */
    public function GetRadioOrAppDataEx(string $Cmd, string $FolderID, string $Search): bool|array
    {
        $Data = [0, 100000, 'want_url:1'];
        if ($FolderID == '') {
            $Data[] = 'item_id:.';
        } else {
            $Data[] = 'item_id:' . $FolderID;
        }

        if ($Search != '') {
            $Data[] = 'search:' . $Search;
        }

        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData([$Cmd, 'items'], $Data));
        if ($LMSData === null) {
            return false;
        }
        $LMSData->SliceData();
        array_shift($LMSData->Data);
        return (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
    }
    /**
     * ForwardData
     * Interne Funktion des SDK. Nimmt Daten von Children entgegen und sendet Diese weiter.
     *
     * @param string $JSONString Ein \SqueezeBox\LMSData-Objekt welches als JSONString kodiert ist.
     * @return string
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString);
        $LMSData = new \SqueezeBox\LMSData();
        $LMSData->CreateFromGenericObject($Data);
        $ret = $this->Send($LMSData);
        if (!is_null($ret)) {
            return serialize($ret);
        }
        return '';
    }

    /**
     * ReceiveData
     * Empfängt Daten vom Parent.
     *
     * @param string $JSONString Das empfangene JSON-kodierte Objekt vom Parent.
     * @return string True wenn Daten verarbeitet wurden, sonst false.
     */
    public function ReceiveData(string $JSONString): string
    {
        $data = json_decode($JSONString);

        // DatenStream zusammenfügen
        $head = $this->Buffer;
        $Data = $head . hex2bin($data->Buffer);

        // Stream in einzelne Pakete schneiden
        $packet = explode(chr(0x0d), $Data);

        // Rest vom Stream wieder in den EmpfangsBuffer schieben
        $tail = trim(array_pop($packet));
        $this->Buffer = $tail;

        // Pakete verarbeiten
        foreach ($packet as $Index => $part) {
            $part = trim($part);
            $Data = new \SqueezeBox\LMSResponse($part);

            try {
                $isResponse = $this->SendQueueUpdate($Data);
            } catch (Exception $exc) {
                // Dieses und alle folgenden Pakete in ihrer Reihenfolge vor den Rest des Streams zurücklegen.
                $this->Buffer = implode(chr(0x0d), array_slice($packet, $Index)) . chr(0x0d) . $this->Buffer;
                echo $exc->getMessage() . PHP_EOL;
                break;
            }

            if ($isResponse === false) { //War keine Antwort also ein Event
                $this->SendDebug('LMS_Event', $Data, 0);
                if ($Data->Device != \SqueezeBox\DeviceType::isServer) {
                    if (in_array($Data->Command[0], ['playlist', 'client'])) {
                        $this->DecodeLMSResponse($Data);
                    }
                    $this->SendDataToDevice($Data);
                } else {
                    $this->DecodeLMSResponse($Data);
                }
            }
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
     * KernelReady
     * Wird ausgeführt wenn der Kernel hochgefahren wurde.
     *
     * @return void
     */
    protected function KernelReady(): void
    {
        $this->UnregisterMessage(0, IPS_KERNELSTARTED);
        $this->ApplyChanges();
    }

    /**
     * RegisterParent
     *
     * @return void
     */
    protected function RegisterParent(): void
    {
        $IOId = $this->IORegisterParent();
        if ($IOId > 0) {
            $Host = IPS_GetProperty($this->ParentID, \SqueezeBox\IO\Property::Host);
            $this->Host = gethostbyname($Host);
            $this->SetSummary($Host);
            return;
        }
        $this->Host = '';
        $this->SetSummary(('none'));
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
        // Setzen wir uns auf inactive, weil wir vorher eventuell im Fehlerzustand waren und bei IS_ACTIVE auf jeden fall ein Statuswechsel für die Childs brauchen.
        $this->SetStatus(IS_INACTIVE);
        if ($State == IS_ACTIVE) {
            if ($this->HasActiveParent()) {
                if ($this->CheckLogin() !== true) {
                    $this->SetStatus(IS_EBASE + 4);
                    $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::KeepAlive, 0);
                    $this->ReloadForm();
                    return;
                }
                $this->SetStatus(IS_ACTIVE);
                $this->ReloadForm();
                $User = $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Username);
                $Pass = $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Password);
                $LoginData = new \SqueezeBox\LMSData('login', [$User, $Pass]);
                $this->Send($LoginData);
                $this->KeepAlive();
                $this->LogMessage($this->Translate('Connected to LMS'), KL_NOTIFY);
                $this->RequestState(\SqueezeBox\Splitter\Variables::Version);
                $this->LogMessage($this->Translate('Version of LMS:') . $this->GetValue(\SqueezeBox\Splitter\Variables::Version), KL_NOTIFY);
                $this->RequestState(\SqueezeBox\Splitter\Variables::Players);
                $this->LogMessage($this->Translate('Connected Players to LMS:') . $this->GetValue(\SqueezeBox\Splitter\Variables::Players), KL_NOTIFY);
                $this->RefreshPlayerList();
                $ret = $this->Send(new \SqueezeBox\LMSData('rescan', '?'));
                if ($ret !== null) {
                    $this->DecodeLMSResponse($ret);
                }
                $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::KeepAlive, 3600 * 1000);
                $this->UpdateTilePlayers();
                // Die Verbindung steht (wieder): die Kacheln lesen ihre Ansichten neu
                $this->RefreshTileViews();
                return;
            }
        }
        $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::KeepAlive, 0);
        $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::TilePlayers, 0);
        $this->ReloadForm();
        $this->PushTile();
    }

    /**
     * ProcessHookData
     * Verarbeitet Daten aus dem Webhook.
     * @global array $_GET
     */
    protected function ProcessHookData(): void
    {
        $this->HandleHookData();
    }

    /**
     * LoadPlaylistforPlayers
     * Synchronisiert die ausgewählten Player und lädt die Playlist bzw. den Favoriten auf dem ersten Player.
     * Die Befehle gehen direkt an den LMS. Die Player-Instanzen erhalten ihren neuen Zustand
     * über die Benachrichtigungen des LMS, wie bei einer Bedienung über die LMS-Oberfläche.
     *
     * @param  string $Type 'Playlist' oder 'Favorite'
     * @param  int|string $PlaylistId
     * @return bool True wenn die Playlist geladen wurde.
     */
    protected function LoadPlaylistforPlayers(string $Type, int|string $PlaylistId): bool
    {
        // Nur Player berücksichtigen, die (noch) mit diesem Splitter verbunden sind und eine Adresse haben.
        $Addresses = [];
        foreach (array_intersect($this->SelectedPlayers, $this->GetAllPlayers()) as $PlayerInstanceId) {
            $Address = strtolower((string) IPS_GetProperty($PlayerInstanceId, \SqueezeBox\Device\Property::Address));
            if ($Address !== '') {
                $Addresses[] = $Address;
            }
        }
        if (count($Addresses) == 0) {
            echo $this->Translate('No Player selected') . PHP_EOL;
            return false;
        }
        switch ($Type) {
            case 'Playlist':
                $LoadData = new \SqueezeBox\LMSData('playlistcontrol', ['cmd:load', 'playlist_id:' . (int) $PlaylistId]);
                break;
            case 'Favorite':
                $LoadData = new \SqueezeBox\LMSData(['favorites', 'playlist'], ['load', 'item_id:' . (($PlaylistId === '') ? '.' : (string) $PlaylistId)]);
                break;
            default:
                echo $this->Translate('Bad Request') . PHP_EOL;
                return false;
        }
        $MasterAddress = $this->SyncPlayers($Addresses);
        if ($MasterAddress === '') {
            // Kein ausgewählter Player war erreichbar; der Fehler wurde bereits gemeldet.
            return false;
        }
        $LMSData = $this->SendToPlayer($MasterAddress, $LoadData);
        if ($LMSData === null) {
            return false;
        }
        if ($Type == 'Playlist') {
            $LMSData->SliceData();
            if (!array_key_exists('Count', (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray())) {
                echo sprintf($this->Translate('%s not found.'), 'PlaylistID') . PHP_EOL;
                return false;
            }
        }
        return true;
    }

    /**
     * SyncPlayers
     * Synchronisiert genau die genannten Player: Der erste erreichbare wird Master, die übrigen folgen ihm.
     * Player, die bisher mit einem der genannten synchronisiert waren, aber nicht genannt sind, werden gelöst.
     *
     * @param  string[] $Addresses Adressen der Player in Kleinschreibung.
     * @return string Adresse des Masters, leer wenn kein Player erreichbar war (der Fehler wurde gemeldet).
     */
    protected function SyncPlayers(array $Addresses): string
    {
        $MasterAddress = '';
        foreach ($Addresses as $Address) {
            $OldActiveSync = $this->GetSyncOfPlayer($Address);
            if ($OldActiveSync === false) {
                continue;
            }
            $this->SendDebug('OldActiveSync:' . $Address, $OldActiveSync, 0);
            // Player, die mit einem ausgewählten Player synchronisiert sind, aber selbst nicht ausgewählt wurden.
            foreach (array_diff($OldActiveSync, $Addresses) as $UnSyncAddress) {
                $this->SendDebug('SetUnSync', $UnSyncAddress, 0);
                $this->SendToPlayer($UnSyncAddress, new \SqueezeBox\LMSData('sync', '-'));
            }
            if ($MasterAddress === '') {
                $MasterAddress = $Address;
                $this->SendDebug('Master', $MasterAddress, 0);
                continue;
            }
            if (!in_array($MasterAddress, $OldActiveSync)) {
                $this->SendDebug('SetSync', $MasterAddress . ' with ' . $Address, 0);
                $this->SendToPlayer($MasterAddress, new \SqueezeBox\LMSData('sync', $Address));
            }
        }
        return $MasterAddress;
    }

    /**
     * Daten für die Kachel: zusätzlich zum Browser die Player des LMS.
     *
     * @return array
     */
    protected function GetTileData(): array
    {
        return $this->GetBrowserTileData() + ['players' => $this->TilePlayers ?: []];
    }

    /**
     * @return string[] Texte, die die Kachel übersetzt.
     */
    protected function GetTileTextKeys(): array
    {
        return array_merge(self::$TileBrowserTexts, $this->GetLibraryTileTextKeys(), self::$TileTexts);
    }

    /**
     * @return bool Der LMS ist verbunden.
     */
    protected function IsTileOnline(): bool
    {
        return $this->GetStatus() == IS_ACTIVE;
    }

    /**
     * @return ?int Anzahl der verbundenen Player.
     */
    protected function GetTileTotal(): ?int
    {
        if (!$this->IsTileOnline()) {
            return null;
        }
        return count(array_filter($this->TilePlayers ?: [], static fn (array $Player): bool => $Player['on']));
    }

    /**
     * Liefert eine Seite einer Ansicht der Datenbank, der Favoriten, Radios oder Apps.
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
        return $this->GetLibraryTilePage($View, $Id, $Query, $Start, $Count, '');
    }

    /**
     * Spielt einen Eintrag auf den in der Kachel gewählten Playern ab (ersetzt die Playlist), hängt ihn an oder fügt
     * ihn als Nächstes ein. Mehrere Player werden vorher synchronisiert, der erste wird Master.
     *
     * @param string $Mode Start, Queue oder Next.
     * @param array $Request Angabe der Kachel: [Art, Kennung, [Adressen der Player]].
     * @return null|bool true bei Erfolg, false bei unzulässiger Angabe, null bei einem bereits gemeldeten Fehler.
     */
    protected function ExecuteTileItem(string $Mode, array $Request): ?bool
    {
        $Command = $this->GetLibraryTileCommand($Mode, $Request);
        $Selected = $Request[2] ?? null;
        if (($Command === null) || !is_array($Selected) || !array_is_list($Selected) || (count($Request) != 3)) {
            return false;
        }
        // Nur Player, die der LMS kennt und die eine Instanz haben; die Reihenfolge der Kachel bestimmt den Master
        $Known = array_column($this->TilePlayers ?: [], 'id');
        $Addresses = [];
        foreach ($Selected as $Address) {
            if (!is_string($Address) || !in_array($Address, $Known, true)) {
                return false;
            }
            if (!in_array($Address, $Addresses, true)) {
                $Addresses[] = $Address;
            }
        }
        if (count($Addresses) == 0) {
            echo $this->Translate('No Player selected') . PHP_EOL;
            return null;
        }
        $MasterAddress = $this->SyncPlayers($Addresses);
        if ($MasterAddress === '') {
            // Kein ausgewählter Player war erreichbar; der Fehler wurde bereits gemeldet.
            return null;
        }
        return ($this->SendToPlayer($MasterAddress, $Command) === null) ? null : true;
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
        if ($this->Host === '') {
            return null;
        }
        return [
            'Url'      => 'http://' . $this->Host . ':' . $this->ReadPropertyInteger(\SqueezeBox\Splitter\Property::Webport),
            'User'     => $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Username),
            'Password' => $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Password)
        ];
    }

    /**
     * SendPageRequest
     * Verbindung für die seitenweisen Abfragen (Trait LMSPages).
     *
     * @param \SqueezeBox\LMSData $LMSData Die Abfrage.
     * @return ?\SqueezeBox\LMSData Die Antwort, NULL im Fehlerfall.
     */
    protected function SendPageRequest(\SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData
    {
        return $this->SendDirect($LMSData);
    }

    /**
     * DecodeMenuItems
     * Zerlegt die Antwort von radios bzw. apps. Die Felder kommen je Eintrag in wechselnder Reihenfolge.
     *
     * @param  array $TaggedData Die Antwort ohne Echo der Parameter.
     * @return array Einträge mit Cmd, Name, Type, Icon und Weight.
     */
    private function DecodeMenuItems(array $TaggedData): array
    {
        // sort und count gehören zur Antwort, nicht zu einem Eintrag.
        $Items = array_values(array_filter($TaggedData, fn ($Line): bool => !str_starts_with((string) $Line, 'sort:') && !str_starts_with((string) $Line, 'count:')));
        return (new \SqueezeBox\LMSTaggingArray($Items, \SqueezeBox\LMSTaggingArray::RepeatedField))->DataArray();
    }

    /**
     * ExecuteAction
     * Führt die Aktion einer Statusvariable bzw. des Formulars aus.
     *
     * @param string                $Ident Der Ident der Statusvariable.
     * @param bool|float|int|string $Value Der angeforderte neue Wert.
     * @return bool false im Fehlerfall.
     */
    private function ExecuteAction(string $Ident, mixed $Value): bool
    {
        if ($this->IORequestAction($Ident, $Value)) {
            return true;
        }
        if ($Ident == \SqueezeBox\TileActions::Reload) {
            // Die Kachel fordert ihre Daten an: auch die Liste der Player neu lesen
            $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::TilePlayers, 0);
            if ($this->IsTileOnline()) {
                $this->Quiet(fn () => $this->UpdateTilePlayers(false));
            }
        }
        if ($this->ProcessTileAction($Ident, $Value)) {
            return true;
        }
        switch ($Ident) {
            case \SqueezeBox\Splitter\Timer::TilePlayers:
                $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::TilePlayers, 0);
                if ($this->IsTileOnline()) {
                    $this->UpdateTilePlayers();
                }
                break;
            case \SqueezeBox\Splitter\Variables::PlayerSelect:
                switch ($Value) {
                    case 0: //keiner
                        $this->SelectedPlayers = [];
                        break;
                    case 100: //alle
                        $this->SelectedPlayers = $this->GetAllPlayers();
                        break;
                    default:
                        $SelectedPlayers = $this->SelectedPlayers;
                        $Index = array_search((int) $Value, $SelectedPlayers);
                        if ($Index === false) {
                            array_push($SelectedPlayers, (int) $Value);
                        } else {
                            unset($SelectedPlayers[$Index]);
                        }
                        $this->SelectedPlayers = $SelectedPlayers;
                        break;
                }
                $this->RefreshPlayerList();
                break;
            case \SqueezeBox\Splitter\Variables::RescanState:
                switch ((int) $Value) {
                    case 0: // Standby ist nur eine Anzeige, kein Befehl
                        return true;
                    case 1:
                        $ret = $this->AbortScan();
                        break;
                    case 2:
                        $ret = $this->Rescan();
                        break;
                    case 3:
                        $ret = $this->RescanPlaylists();
                        break;
                    case 4:
                        $ret = $this->WipeCache();
                        break;
                    default:
                        echo $this->Translate('Value invalid.') . PHP_EOL;
                        return false;
                }
                if (!$ret) {
                    echo $this->Translate('Error on send scanner-command') . PHP_EOL;
                    return false;
                }
                if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != $Value) {
                    $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, $Value);
                }
                break;
            case 'RefreshPlayerList':
                $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::RefreshPlayerList, 0);
                $this->RefreshPlayerList();
                break;
            case 'showHTMLPlaylist':
                $this->UpdateFormField('Table', 'enabled', (bool) $Value);
                $this->UpdateFormField('Columns', 'enabled', (bool) $Value);
                $this->UpdateFormField('Rows', 'enabled', (bool) $Value);
                $this->UpdateFormField('HTMLExpansionPanel', 'expanded', (bool) $Value);
                return true;
            default:
                echo $this->Translate('Invalid Ident') . PHP_EOL;
                return false;
        }
        return true;
    }

    /**
     * HandleHookData
     * Lädt die in der HTML-Playlist ausgewählte Playlist bzw. den Favoriten auf die ausgewählten Player.
     *
     * @global array $_GET
     */
    private function HandleHookData(): void
    {
        if ((!isset($_GET['ID'])) || (!isset($_GET['Type'])) || (!isset($_GET['Secret']))) {
            echo $this->Translate('Bad Request');
            return;
        }
        // Ohne erzeugte HTML-Playlist gibt es kein Secret; der Hash wäre sonst ohne Geheimnis berechenbar.
        $MySecret = (string) $this->WebHookSecretPlaylist;
        $CalcSecret = base64_encode(sha1($MySecret . '0' . $_GET['ID'], true));
        if (($MySecret === '') || ($CalcSecret != rawurldecode($_GET['Secret']))) {
            echo $this->Translate('Access denied');
            return;
        }
        if ($this->LoadPlaylistforPlayers($_GET['Type'], $_GET['ID'])) {
            echo 'OK';
        }
    }

    /**
     * UpdateTilePlayers
     * Liest die Player des LMS für die Kachel. Die Kachel zeigt alle Player des LMS, auch ohne eigene Instanz.
     *
     * @param  bool $Push Die Kacheln bei einer Änderung benachrichtigen.
     * @return bool false im Fehlerfall (der Fehler wurde gemeldet).
     */
    private function UpdateTilePlayers(bool $Push = true): bool
    {
        $Page = $this->RequestPage('players', 0, self::MaxTilePlayers, []);
        if ($Page === null) {
            return false;
        }
        $Players = [];
        $Last = -1;
        foreach ($Page['Lines'] as $Line) {
            $Part = explode(':', (string) $Line, 2);
            if (count($Part) != 2) {
                continue;
            }
            if ($Part[0] == 'playerindex') {
                // Mit playerindex beginnt der nächste Player
                $Players[++$Last] = ['id' => '', 'n' => '', 'on' => false];
                continue;
            }
            if ($Last < 0) {
                continue;
            }
            switch ($Part[0]) {
                case 'playerid':
                    $Players[$Last]['id'] = strtolower($Part[1]);
                    break;
                case 'name':
                    $Players[$Last]['n'] = $Part[1];
                    break;
                case 'connected':
                    $Players[$Last]['on'] = ($Part[1] == '1');
                    break;
            }
        }
        // Wie bei der Auswahl der Player und beim Synchronisieren: nur Player mit Instanz, mit dem Namen der Instanz
        $Names = [];
        if (IPS_GetKernelRunlevel() == KR_READY) {
            foreach ($this->GetAllPlayers() as $DeviceID) {
                // Während ein Modul neu geladen wird, kann IPS_GetProperty fehlschlagen.
                $Address = strtolower((string) @IPS_GetProperty($DeviceID, \SqueezeBox\Device\Property::Address));
                if (($Address !== '') && !isset($Names[$Address])) {
                    $Names[$Address] = IPS_GetName($DeviceID);
                }
            }
        }
        $Players = array_values(array_filter($Players, static fn (array $Entry): bool => isset($Names[$Entry['id']])));
        foreach ($Players as &$Player) {
            $Player['n'] = $Names[$Player['id']];
        }
        unset($Player);
        if ($Players === $this->TilePlayers) {
            return true;
        }
        $this->TilePlayers = $Players;
        $this->TileCount = $this->GetTileTotal();
        if ($Push) {
            $this->PushTile();
        }
        return true;
    }

    /**
     * GetSyncOfPlayer
     * Liefert die Adressen der Player, mit denen ein Player synchronisiert ist.
     *
     * @param  string $Address Adresse des Players.
     * @return array|false Adressen in Kleinschreibung, false im Fehlerfall.
     */
    private function GetSyncOfPlayer(string $Address): array|false
    {
        $LMSData = $this->SendToPlayer($Address, new \SqueezeBox\LMSData('sync', '?'));
        if ($LMSData === null) {
            return false;
        }
        $Sync = (string) ($LMSData->Data[0] ?? '');
        if (($Sync === '-') || ($Sync === '')) {
            return [];
        }
        return array_map('strtolower', explode(',', $Sync));
    }

    /**
     * SendToPlayer
     * Sendet einen Befehl für einen Player direkt an den LMS.
     *
     * @param  string $Address Adresse des Players.
     * @param  \SqueezeBox\LMSData $LMSData Zu versendende Daten.
     * @return ?\SqueezeBox\LMSData Antwort, NULL im Fehlerfall.
     */
    private function SendToPlayer(string $Address, \SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData
    {
        $LMSData->Address = $Address;
        return $this->SendDirect($LMSData);
    }

    /**
     * GenerateHTMLStyleProperty
     *
     * @return array
     */
    private function GenerateHTMLStyleProperty(): array
    {
        $NewTableConfig = [
            [
                'tag'   => '<table>',
                'style' => 'margin:0 auto; font-size:0.8em;'],
            [
                'tag'   => '<thead>',
                'style' => ''],
            [
                'tag'   => '<tbody>',
                'style' => '']
        ];
        $NewColumnsConfig = [
            [
                'index' => 0,
                'key'   => 'Id',
                'name'  => 'PlaylistID',
                'show'  => false,
                'width' => 100,
                'color' => 0xffffff,
                'align' => 'center',
                'style' => ''],
            [
                'index' => 1,
                'key'   => 'Playlist',
                'name'  => 'Playlist-Name',
                'show'  => true,
                'width' => 400,
                'color' => 0xffffff,
                'align' => 'center',
                'style' => ''],
            [
                'index' => 2,
                'key'   => 'Tracks',
                'name'  => 'Tracks',
                'show'  => true,
                'width' => 50,
                'color' => 0xffffff,
                'align' => 'center',
                'style' => ''],
            [
                'index' => 3,
                'key'   => 'Duration',
                'name'  => $this->Translate('Duration'),
                'show'  => true,
                'width' => 75,
                'color' => 0xffffff,
                'align' => 'center',
                'style' => '']
        ];
        $NewRowsConfig = [
            [
                'row'     => 'odd',
                'name'    => $this->Translate('odd'),
                'bgcolor' => 0x000000,
                'color'   => 0xffffff,
                'style'   => ''],
            [
                'row'     => 'even',
                'name'    => $this->Translate('even'),
                'bgcolor' => 0x080808,
                'color'   => 0xffffff,
                'style'   => '']
        ];
        return ['Table' => $NewTableConfig, 'Columns' => $NewColumnsConfig, 'Rows' => $NewRowsConfig];
    }

    /**
     * RefreshPlayerList
     * Ändert das Variablenprofil PlayerSelect anhand der bekannten Player.
     *
     * @return bool TRUE bei Erfolg, sonst FALSE.
     */
    private function RefreshPlayerList(): bool
    {
        if (!$this->ReadPropertyBoolean(\SqueezeBox\Splitter\Property::ShowHTMLPlaylist)) {
            return false;
        }
        $Value = -1;
        $SelectedPlayers = $this->SelectedPlayers;
        $Players = $this->GetAllPlayers();
        if (count($SelectedPlayers) == 0) {
            $Value = 0;
        } else {
            if ($SelectedPlayers == $Players) {
                $Value = 100;
            }
        }
        $Options = [
            [
                \SqueezeBox\Presentation\Enum::Value           => 0,
                \SqueezeBox\Presentation\Enum::Caption         => $this->Translate('None'),
                \SqueezeBox\Presentation\Enum::IconActive      => false,
                \SqueezeBox\Presentation\Enum::Icon            => '',
                \SqueezeBox\Presentation\Enum::Color           => -1
            ],
            [
                \SqueezeBox\Presentation\Enum::Value           => 100,
                \SqueezeBox\Presentation\Enum::Caption         => $this->Translate('All'),
                \SqueezeBox\Presentation\Enum::IconActive      => false,
                \SqueezeBox\Presentation\Enum::Icon            => '',
                \SqueezeBox\Presentation\Enum::Color           => 0xff0000
            ]
        ];
        foreach ($Players as $PlayerId) {
            $Options[] = [
                \SqueezeBox\Presentation\Enum::Value           => $PlayerId,
                \SqueezeBox\Presentation\Enum::Caption         => IPS_GetName($PlayerId),
                \SqueezeBox\Presentation\Enum::IconActive      => false,
                \SqueezeBox\Presentation\Enum::Icon            => '',
                \SqueezeBox\Presentation\Enum::Color           => (in_array($PlayerId, $SelectedPlayers) ? 0xff0000 : -1)
            ];
        }
        $this->RegisterVariableInteger(
            \SqueezeBox\Splitter\Variables::PlayerSelect,
            $this->Translate('select player'),
            [
                \SqueezeBox\Presentation::Icon              => 'volume-high',
                \SqueezeBox\Presentation::Type              => VARIABLE_PRESENTATION_ENUMERATION,
                \SqueezeBox\Presentation\Enum::Options      => json_encode($Options)
            ],
            5
        );
        $this->SetValueInteger(\SqueezeBox\Splitter\Variables::PlayerSelect, $Value);
        return true;
    }

    /**
     * GetAllPlayers
     *
     * @return array
     */
    private function GetAllPlayers(): array
    {
        $Instances = [];
        $AllPlayerIDs = IPS_GetInstanceListByModuleID(\SqueezeBox\GUID::Squeezebox);
        foreach ($AllPlayerIDs as $DeviceID) {
            if (IPS_GetInstance($DeviceID)['ConnectionID'] == $this->InstanceID) {
                $Instances[] = $DeviceID;
            }
        }
        return $Instances;
    }

    /**
     * RefreshPlaylistBuffer
     *
     * @return void
     */
    private function RefreshPlaylistBuffer(): void
    {
        $Data = [0, 100000, 'tags:u'];
        $LMSData = $this->SendDirect(new \SqueezeBox\LMSData('playlists', $Data));
        if ($LMSData === null) {
            return;
        }
        $LMSData->SliceData();
        $Playlists = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
        foreach ($Playlists as $Key => &$Playlist) {
            $Playlist['Id'] = $Key;
            if (!isset($Playlist['Playlist'])) {
                $Playlist['Playlist'] = 'unknown playlist';
            }
            $Playlist['Tracks'] = 0;
            $Playlist['Duration'] = 0;
            $LMSSongData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'tracks'], [0, 100000, 'playlist_id:' . $Key, 'tags:d'], true));
            if ($LMSSongData === null) {
                echo sprintf($this->Translate('Error read Playlist %d .'), $Key) . PHP_EOL;
                continue;
            }
            $LMSSongData->SliceData();
            if (count($LMSSongData->Data) > 0) {
                $SongInfo = new \SqueezeBox\LMSSongInfo($LMSSongData->Data);
                $Playlist['Tracks'] = $SongInfo->CountAllSongs();
                $Playlist['Duration'] = $SongInfo->GetTotalDuration();
            }
        }

        uasort($Playlists, [$this, 'SortPlaylistData']);

        $this->Multi_Playlists = $Playlists;
        $this->RefreshPlaylist();
    }

    /**
     * SortPlaylistData
     *
     * @param  array $a
     * @param  array $b
     * @return int
     */
    private function SortPlaylistData(array $a, array $b): int
    {
        return strcmp($a['Playlist'], $b['Playlist']);
    }

    /**
     * RefreshPlaylist
     * Erzeugt eine HTML-Tabelle mit allen Playlisten für eine ~HTMLBox-Variable.
     *
     * @return void
     */
    private function RefreshPlaylist(): void
    {

        $Data = $this->Multi_Playlists;
        if (!is_array($Data)) {
            $Data = [];
        }
        // @Todo TilePlaylist -> Visu-SDK Fehlt, oder HTML-SDK nutzen
        // HTML-Playlist
        if ($this->ReadPropertyBoolean(\SqueezeBox\Splitter\Property::ShowHTMLPlaylist)) {
            $HTML = $this->GetTable($Data, 'LMSPlaylist', 'Playlist', 'Id');
            $this->SetValueString(\SqueezeBox\Splitter\Variables::HTMLPlaylists, $HTML);
        }
    }

    /**
     * DecodeLMSResponse
     *
     * @param  mixed $LMSData
     * @return bool
     */
    private function DecodeLMSResponse(\SqueezeBox\LMSData $LMSData): bool
    {
        $this->SendDebug('Decode', $LMSData, 0);
        switch ($LMSData->Command[0]) {
            case 'listen':
                return true;
            case 'scanner':
                switch ($LMSData->Data[0]) {
                    case 'notify':
                        $Data = new \SqueezeBox\LMSTaggingData($LMSData->Data[1]);
                        switch ($Data->Name) {
                            case 'end':
                            case 'exit':
                                $this->SetValueString(\SqueezeBox\Splitter\Variables::RescanInfo, '');
                                $this->SetValueString(\SqueezeBox\Splitter\Variables::RescanProgress, '');
                                return true;
                            case 'progress':
                                $Info = explode('||', $Data->Value);
                                $StepInfo = $Info[2];
                                if (strpos($StepInfo, '|')) {
                                    $StepInfo = explode('|', $StepInfo)[1];
                                }
                                $this->SetValueString(\SqueezeBox\Splitter\Variables::RescanInfo, $StepInfo);
                                $StepProgress = $Info[3] . $this->Translate(' from ') . ($Info[4] ? $Info[4] : $this->Translate('unknown'));
                                $this->SetValueString(\SqueezeBox\Splitter\Variables::RescanProgress, $StepProgress);
                                return true;
                        }
                        break;
                }
                break;
            case 'wipecache':
                if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != 4) {
                    $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, 4); // Vollständig
                }
                return true;
            case 'player':
                if ($LMSData->Command[1] == 'count') {
                    $this->SetValueInteger(\SqueezeBox\Splitter\Variables::Players, (int) $LMSData->Data[0]);
                    return true;
                }
                break;
            case 'client':
                $this->RequestState(\SqueezeBox\Splitter\Variables::Players);
                // Die Liste der Player für die Kachel entkoppelt neu lesen (eigene Verbindung zum LMS)
                $this->SetTimerInterval(\SqueezeBox\Splitter\Timer::TilePlayers, \SqueezeBox\Splitter\Timer::TilePlayersDelay);
                return true;
            case 'version':
                $this->SetValueString(\SqueezeBox\Splitter\Variables::Version, $LMSData->Data[0]);
                return true;
            case 'rescan':
                if (!isset($LMSData->Data[0])) {
                    if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != 2) {
                        $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, 2); // einfacher
                    }
                    return true;
                } else {
                    if ($LMSData->Data[0] == '') {
                        if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != 2) {
                            $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, 2); // einfacher
                        }
                        return true;
                    }
                    elseif (($LMSData->Data[0] == 'done') || ($LMSData->Data[0] == '0')) {
                        if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != 0) {
                            $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, 0);   // fertig
                        } else {
                            $this->RefreshPlaylistBuffer();
                            $this->RefreshTileViews();
                        }
                        return true;
                    } elseif ($LMSData->Data[0] == 'playlists') {
                        if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != 3) {
                            $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, 3); // Playlists
                        }
                        return true;
                    } elseif ($LMSData->Data[0] == '1') {
                        //start
                        if ($this->GetValue(\SqueezeBox\Splitter\Variables::RescanState) != 2) {
                            $this->SetValueInteger(\SqueezeBox\Splitter\Variables::RescanState, 2); // einfacher
                        }
                        return true;
                    }
                }
                break;
            case 'playlists':
                if (count($LMSData->Command) > 1) {
                    $PlaylistData = (new \SqueezeBox\LMSTaggingArray($LMSData->Data))->DataArray();
                    if (!array_key_exists('Playlist_id', $PlaylistData)) {
                        return false;
                    }
                    $Playlists = $this->Multi_Playlists;

                    switch ($LMSData->Command[1]) {
                        case 'rename':
                            if (!array_key_exists('Overwritten_playlist_id', $PlaylistData)) {
                                $Playlists[$PlaylistData['Playlist_id']]['Playlist'] = $PlaylistData['Newname'];
                            }
                            break;
                        case 'delete':
                            unset($Playlists[$PlaylistData['Playlist_id']]);
                            break;
                        case 'new':
                            $Playlists[$PlaylistData['Playlist_id']]['Playlist'] = $PlaylistData['Name'];
                            $Playlists[$PlaylistData['Playlist_id']]['Id'] = $PlaylistData['Playlist_id'];
                            $LMSSongData = $this->SendDirect(new \SqueezeBox\LMSData('songinfo', ['0', '100', 'track_id:' . $PlaylistData['Playlist_id'], 'tags:u']));
                            if ($LMSSongData === null) {
                                echo sprintf($this->Translate('Error read Playlist %d .'), $PlaylistData['Playlist_id']) . PHP_EOL;
                                $Playlists[$PlaylistData['Playlist_id']]['Url'] = '';
                            } else {
                                $LMSSongData->SliceData();
                                $SongInfo = (new \SqueezeBox\LMSTaggingArray($LMSSongData->Data))->DataArray();
                                if (!array_key_exists($PlaylistData['Playlist_id'], $SongInfo)) {
                                    $Playlists[$PlaylistData['Playlist_id']]['Url'] = '';
                                } else {
                                    $Playlists[$PlaylistData['Playlist_id']]['Url'] = $SongInfo[$PlaylistData['Playlist_id']]['Url'];
                                }
                            }
                            break; // Todo: Why was here no break?
                        case 'edit':
                            $LMSSongData = $this->SendDirect(new \SqueezeBox\LMSData(['playlists', 'tracks'], [0, 100000, 'playlist_id:' . $PlaylistData['Playlist_id'], 'tags:d']));
                            if ($LMSSongData === null) {
                                echo sprintf($this->Translate('Error read Playlist %d .'), $PlaylistData['Playlist_id']) . PHP_EOL;
                                $Playlists[$PlaylistData['Playlist_id']]['Tracks'] = 0;
                                $Playlists[$PlaylistData['Playlist_id']]['Duration'] = 0;
                            } else {
                                $LMSSongData->SliceData();
                                $SongInfo = new \SqueezeBox\LMSSongInfo($LMSSongData->Data);
                                $Playlists[$PlaylistData['Playlist_id']]['Tracks'] = $SongInfo->CountAllSongs();
                                $Playlists[$PlaylistData['Playlist_id']]['Duration'] = $SongInfo->GetTotalDuration();
                            }

                            break;
                    }
                    uasort($Playlists, [$this, 'SortPlaylistData']);
                    $this->Multi_Playlists = $Playlists;
                    $this->RefreshPlaylist();
                    return true;
                }
                break;
            case 'playlist': // Client Playlist info
                if ($LMSData->Command[1] == 'save') {
                    $this->RefreshPlaylistBuffer();
                    return true;
                }
                break;
            case 'favorites':
                // TODO
                if (count($LMSData->Command) > 1) {
                    if (in_array($LMSData->Command[1], ['addlevel', 'rename', 'delete', 'move', 'changed'])) {
                        //mediafolder
                        //$this->RefreshFavoritesList();
                        break;
                    }
                }
                break;
            case 'songinfo':
                //TODO ???
                break;
            default:
                break;
        }
        return false;
    }

    /**
     * SendDataToDevice
     * Sendet LMSResponse an die Children.
     *
     * @param \SqueezeBox\LMSResponse $LMSResponse Ein LMSResponse-Objekt.
     * @return void
     */
    private function SendDataToDevice(\SqueezeBox\LMSResponse $LMSResponse): void
    {
        $Data = $LMSResponse->ToJSONStringForDevice();
        $this->SendDebug('IPS_SendDataToChildren', $Data, 0);
        $this->SendDataToChildren($Data);
    }

    /**
     * CheckLogin
     *
     * @return bool
     */
    private function CheckLogin(): bool
    {
        if ($this->Host === '') {
            return false;
        }
        $Port = $this->ReadPropertyInteger(\SqueezeBox\Splitter\Property::Port);
        $User = $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Username);
        $Pass = $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Password);
        $Login = new \SqueezeBox\LMSData('login', [$User, $Pass]);
        $LoginData = $Login->ToRawStringForLMS();
        $CheckData = (new \SqueezeBox\LMSData('can', 'login'))->ToRawStringForLMS();
        try {
            $fp = @stream_socket_client('tcp://' . $this->Host . ':' . $Port, $errno, $errstr, 2);
            if (!$fp) {
                $this->SendDebug('no socket', $errstr, 0);

                throw new Exception($this->Translate('No answer from LMS') . ' ' . $errstr, E_USER_NOTICE);
            } else {
                stream_set_timeout($fp, 5);
                $this->SendDebug('Check login', $Login->Masked()->ToRawStringForLMS(), 0);
                fwrite($fp, $LoginData);
                $answerlogin = stream_get_line($fp, 1024 * 1024 * 2, chr(0x0d));
                $this->SendDebug('Receive login', $answerlogin, 0);
                $this->SendDebug('Connection check', $CheckData, 0);
                fwrite($fp, $CheckData);
                $answer = stream_get_line($fp, 1024 * 1024 * 2, chr(0x0d));
                $Closed = feof($fp);
                fclose($fp);
                $this->SendDebug('Receive check', $answer, 0);
            }
            if ($answerlogin === false) {
                throw new Exception($this->Translate('No answer from LMS'), E_USER_NOTICE);
            }
            if ($answer === false) {
                // Bei falschen Zugangsdaten bestätigt der LMS den login-Befehl und trennt beim nächsten Befehl die Verbindung.
                throw new Exception($this->Translate($Closed ? 'Login to LMS failed. Check username and password.' : 'No answer from LMS'), E_USER_NOTICE);
            }
        } catch (Exception $ex) {
            echo $ex->getMessage() . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Send
     * Versendet ein \SqueezeBox\LMSData-Objekt und empfängt die Antwort.
     *
     * @param \SqueezeBox\LMSData $LMSData Das Objekt welches versendet werden soll.
     * @return ?\SqueezeBox\LMSData Enthält die Antwort auf das Versendete Objekt oder NULL im Fehlerfall.
     */
    private function Send(\SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData
    {
        try {
            if ($this->GetStatus() != IS_ACTIVE) {
                throw new Exception($this->Translate('Instance inactive.'), E_USER_NOTICE);
            }
            if (!$this->HasActiveParent()) {
                throw new Exception($this->Translate('Instance has no active parent.'), E_USER_NOTICE);
            }
            if ($LMSData->needResponse) {
                $this->SendDebug('Send CS', $LMSData->Masked(), 0);
                $QueueKey = $this->SendQueuePush($LMSData);
                $this->SendDataToParent($LMSData->ToJSONStringForLMS(\SqueezeBox\GUID::SendToIO));
                $ReplyDataArray = $this->WaitForResponse($QueueKey);
                if ($ReplyDataArray === false) {
                    throw new Exception($this->Translate('No answer from LMS'), E_USER_NOTICE);
                }
                $LMSData->Data = $ReplyDataArray;
                $this->SendDebug('Response CS', $LMSData, 0);
                return $LMSData;
            } else { // ohne Response, also ohne warten raussenden,
                $this->SendDebug('SendFaF CS', $LMSData->Masked(), 0);
                $this->SendDataToParent($LMSData->ToJSONStringForLMS(\SqueezeBox\GUID::SendToIO));
                return null;
            }
        } catch (Exception $exc) {
            echo $exc->getMessage() . PHP_EOL;
        }
        return null;
    }

    /**
     * WaitForResponse
     * Wartet auf eine Antwort einer Anfrage an den LMS.
     *
     * @param string $QueueKey Der Schlüssel der Anfrage in der SendQueue.
     * @return bool|array Enthält ein Array mit den Daten der Antwort. False bei einem Timeout
     */
    private function WaitForResponse(string $QueueKey): bool|array
    {
        // Nach Zeit begrenzen, nicht nach Durchläufen: usleep dauert unter Windows deutlich länger als angegeben.
        $End = microtime(true) + self::ResponseTimeout;
        do {
            $Buffer = $this->ReplyLMSData;
            if (!array_key_exists($QueueKey, $Buffer)) {
                return false;
            }
            if (array_key_exists('Data', $Buffer[$QueueKey])) {
                $this->SendQueueRemove($QueueKey);
                return $Buffer[$QueueKey]['Data'];
            }
            usleep(5000);
        } while (microtime(true) < $End);
        $this->SendQueueRemove($QueueKey);
        return false;
    }

    /**
     * SendQueuePush
     * Fügt eine Anfrage in die SendQueue ein. Jede Anfrage erhält einen eigenen Eintrag.
     *
     * @param \SqueezeBox\LMSData $LMSData Das versendete \SqueezeBox\LMSData Objekt.
     * @return string Der Schlüssel der Anfrage.
     */
    private function SendQueuePush(\SqueezeBox\LMSData $LMSData): string
    {
        if (!$this->lock('ReplyLMSData')) {
            throw new Exception($this->Translate('ReplyLMSData is locked'), E_USER_NOTICE);
        }
        $QueueKey = uniqid('', true);
        $data = $this->ReplyLMSData;
        $data[$QueueKey] = \SqueezeBox\LMSReplyQueue::CreateEntry($LMSData);
        $this->ReplyLMSData = $data;
        $this->unlock('ReplyLMSData');
        return $QueueKey;
    }

    /**
     * SendQueueUpdate
     * Fügt eine Antwort in die SendQueue ein.
     *
     * @param \SqueezeBox\LMSResponse $LMSResponse Das empfangene \SqueezeBox\LMSData Objekt.
     * @return bool True wenn Anfrage zur Antwort gefunden wurde, sonst false.
     */
    private function SendQueueUpdate(\SqueezeBox\LMSResponse $LMSResponse): bool
    {
        if (!$this->lock('ReplyLMSData')) {
            throw new Exception($this->Translate('ReplyLMSData is locked'), E_USER_NOTICE);
        }
        $data = $this->ReplyLMSData;
        $QueueKey = \SqueezeBox\LMSReplyQueue::FindRequest($data, $LMSResponse);
        if ($QueueKey !== null) {
            $data[$QueueKey]['Data'] = $LMSResponse->Data;
            $this->ReplyLMSData = $data;
        }
        $this->unlock('ReplyLMSData');
        return $QueueKey !== null;
    }

    /**
     * SendQueueRemove
     * Löscht einen Eintrag aus der SendQueue.
     *
     * @param string $QueueKey Der Schlüssel der Anfrage.
     * @return void
     */
    private function SendQueueRemove(string $QueueKey): void
    {
        if (!$this->lock('ReplyLMSData')) {
            throw new Exception($this->Translate('ReplyLMSData is locked'), E_USER_NOTICE);
        }
        $data = $this->ReplyLMSData;
        unset($data[$QueueKey]);
        $this->ReplyLMSData = $data;
        $this->unlock('ReplyLMSData');
    }

    /**
     * SendDirect
     * Konvertiert $Data zu einem String und versendet diesen direkt an den LMS.
     *
     * @param \SqueezeBox\LMSData $LMSData Zu versendende Daten.
     * @return ?\SqueezeBox\LMSData \SqueezeBox\LMSData mit der Antwort. NULL im Fehlerfall.
     */
    private function SendDirect(\SqueezeBox\LMSData $LMSData): ?\SqueezeBox\LMSData
    {
        try {
            if ($this->GetStatus() != IS_ACTIVE) {
                throw new Exception($this->Translate('Instance inactive.'), E_USER_NOTICE);
            }
            if (!$this->HasActiveParent()) {
                throw new Exception($this->Translate('Instance has no active parent.'), E_USER_NOTICE);
            }
            if ($this->Host === '') {
                throw new Exception($this->Translate('Instance has no active parent.'), E_USER_NOTICE);
            }
        } catch (Exception $ex) {
            $this->SendDebug('Response Direct', $ex->getMessage(), 0);
            echo $ex->getMessage() . PHP_EOL;
            return null;
        }
        $Port = $this->ReadPropertyInteger(\SqueezeBox\Splitter\Property::Port);
        $User = $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Username);
        $Pass = $this->ReadPropertyString(\SqueezeBox\Splitter\Property::Password);
        return $this->SendDirectToLMS($this->Host, $Port, $User, $Pass, $LMSData);
    }
}
