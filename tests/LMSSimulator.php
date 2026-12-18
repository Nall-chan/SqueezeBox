<?php

declare(strict_types=1);

/**
 * Minimaler Lyrion Music Server für Unit-Tests: beantwortet CLI-Zeilen wie der echte Server.
 * Der LMS wiederholt jeden Befehl und ersetzt das Fragezeichen bzw. hängt die Ergebnisse an.
 * Vorlage sind Mitschnitte eines Lyrion 9.1.1 (anonymisiert).
 */
class LMSSimulator
{
    /** Feste Antworten auf Abfragen: Befehl => Antwort. */
    private const Answers = [
        'can login ?'                   => 'can login 1',
        'version ?'                     => 'version 9.1.1',
        'player count ?'                => 'player count 2',
        'rescan ?'                      => 'rescan 0',
        'genres 0 100000'               => 'genres 0 100000 id%3A3 genre%3ARock id%3A1 genre%3APop count%3A2',
        'syncgroups ?'                  => 'syncgroups',
        '00:04:20:00:00:01 connected ?' => '00:04:20:00:00:01 connected 1',
        '00:04:20:00:00:02 connected ?' => '00:04:20:00:00:02 connected 0',
        // Einstellungen der Wecker von Player 01
        '00:04:20:00:00:01 playerpref alarmsEnabled ?'       => '00:04:20:00:00:01 playerpref alarmsEnabled 1',
        '00:04:20:00:00:01 playerpref alarmDefaultVolume ?'  => '00:04:20:00:00:01 playerpref alarmDefaultVolume 50',
        '00:04:20:00:00:01 playerpref alarmfadeseconds ?'    => '00:04:20:00:00:01 playerpref alarmfadeseconds 1',
        '00:04:20:00:00:01 playerpref alarmTimeoutSeconds ?' => '00:04:20:00:00:01 playerpref alarmTimeoutSeconds 3600',
        '00:04:20:00:00:01 playerpref alarmSnoozeSeconds ?'  => '00:04:20:00:00:01 playerpref alarmSnoozeSeconds 540',
        // Player 01 und 03 bilden eine Sync-Gruppe, Player 02 spielt allein
        '00:04:20:00:00:01 sync ?'      => '00:04:20:00:00:01 sync 00%3A04%3A20%3A00%3A00%3A03',
        '00:04:20:00:00:02 sync ?'      => '00:04:20:00:00:02 sync -',
        '00:04:20:00:00:03 sync ?'      => '00:04:20:00:00:03 sync 00%3A04%3A20%3A00%3A00%3A01'
    ];

    /** Felder des Players in der Antwort auf status (vor den Titeln der Playlist). */
    private const PlayerStatus = ['player_name:Test', 'player_connected:1', 'player_ip:192.0.2.10:40000', 'power:1', 'signalstrength:0', 'mode:play', 'time:12.5', 'rate:1', 'duration:200', 'can_seek:1', 'mixer volume:40', 'playlist repeat:0', 'playlist shuffle:0', 'playlist mode:off', 'seq_no:0', 'playlist_cur_index:1', 'playlist_timestamp:1797590000.5', 'playlist_tracks:3'];

    /** Titel der Playlist des Players: je Titel die Felder der Antwort auf status mit tags:adlN. */
    private const PlayerTracks = [
        ['playlist index:0', 'id:101', 'title:Titel A', 'artist:Interpret A', 'duration:180.5', 'album:Album A'],
        ['playlist index:1', 'id:102', 'title:Titel B', 'artist:Interpret B', 'duration:200', 'album:Album B'],
        ['playlist index:2', 'id:-103', 'title:http://stream.example/live', 'artist:', 'duration:0', 'remote_title:Sender C']
    ];

    /**
     * Seitenweise Listen: dekodierte Anfrage => Felder der Antwort (dekodiert).
     * Aufbau wie am 18.12.2026 mitgeschnitten (Lyrion 9.1.1), Inhalte gekürzt und ersetzt:
     * 'count' steht je nach Befehl hinter oder vor den Einträgen, während eines Scans kommt 'rescan:1' davor.
     */
    private const Lists = [
        // Wecker: Der Simulator kennt keine (die Stubs bilden die Ereignisse von Symcon nicht ab), die Wecktöne schon
        'alarms 0 10 filter:all'                                         => ['fade:1', 'count:0'],
        'alarm playlists 0 100000'                                       => ['offset:0', 'count:3', 'category:Aktuelle Playlist', 'title:Aktuelle Playlist', 'url:', 'singleton:1', 'category:Favoriten', 'title:Sender', 'url:http://stream.example.org/radio', 'singleton:0', 'category:Natürliche Klänge', 'title:Bach', 'url:loop://bach.mp3', 'singleton:0'],
        'players 0 100'                                                  => ['count:3', 'playerindex:0', 'playerid:00:04:20:00:00:01', 'uuid:', 'ip:192.0.2.10:40000', 'name:Küche', 'seq_no:0', 'model:baby', 'modelname:Squeezebox Radio', 'power:1', 'isplaying:0', 'displaytype:none', 'isplayer:1', 'canpoweroff:1', 'connected:1', 'firmware:7.7.3', 'playerindex:1', 'playerid:00:04:20:00:00:02', 'uuid:', 'ip:192.0.2.11:40000', 'name:Bad', 'seq_no:0', 'model:baby', 'modelname:Squeezebox Radio', 'power:0', 'isplaying:0', 'displaytype:none', 'isplayer:1', 'canpoweroff:1', 'connected:0', 'firmware:7.7.3', 'playerindex:2', 'playerid:00:04:20:00:00:03', 'uuid:', 'ip:192.0.2.12:40000', 'name:Wohnzimmer', 'seq_no:0', 'model:fab4', 'modelname:Squeezebox Touch', 'power:1', 'isplaying:1', 'displaytype:none', 'isplayer:1', 'canpoweroff:1', 'connected:1', 'firmware:7.8.0'],
        'genres 0 2'                                                     => ['rescan:1', 'id:516', 'genre:A capella', 'favorites_url:db:genre.name=A%20capella', 'id:559', 'genre:Alternative', 'favorites_url:db:genre.name=Alternative', 'count:81'],
        'genres 80 2'                                                    => ['id:570', 'genre:World', 'favorites_url:db:genre.name=World', 'count:81'],
        'artists 0 2 search:nobody'                                      => ['count:0'],
        'albums 0 2 tags:lyaSj artist_id:14672'                          => ['id:11849', 'performance:', 'favorites_url:db:album.title=Eins', 'favorites_title:Eins', 'album:Eins', 'year:2002', 'artwork_track_id:ac704a96', 'artist_id:14672', 'artist:Interpret A', 'id:12987', 'performance:', 'album:Zwei: Teil 2', 'year:2016', 'artwork_track_id:61ccacef', 'artist_id:14672', 'artist:Interpret A', 'count:4'],
        'songs 0 2 tags:gladiqrRtueJINpsy album_id:11956 sort:tracknum'  => ['id:216046', 'title:Erster Titel', 'genre:Hörspiel', 'album:Album', 'artist:Interpret A', 'duration:708.512', 'disc:1', 'disccount:1', 'bitrate:320kb/s CBR', 'tracknum:1', 'url:file:///music/Album/01.mp3', 'album_id:11956', 'artwork_track_id:9ac55be9', 'genre_id:521', 'artist_id:14678', 'year:1999', 'id:216047', 'title:Zweiter Titel', 'genre:Hörspiel', 'album:Album', 'artist:Interpret B', 'duration:305.1', 'tracknum:2', 'url:file:///music/Album/02.mp3', 'album_id:11956', 'genre_id:521', 'artist_id:14679', 'year:1999', 'count:7'],
        'playlists 0 2 tags:u'                                           => ['id:241857', 'playlist:Morgens', 'url:file:///music/Playlist/Morgens.m3u', 'favorites_url:file:///music/Playlist/Morgens.m3u', 'id:241858', 'playlist:Abends', 'url:file:///music/Playlist/Abends.m3u', 'count:30'],
        'playlists tracks 1 2 playlist_id:241857 tags:gladiqrRtueJINpsy' => ['rescan:1', 'playlist index:1', 'id:240835', 'title:Titel B', 'artist:Interpret A', 'duration:273.2', 'url:file:///music/b.mp3', 'playlist index:2', 'id:240836', 'title:Titel C', 'artist:Interpret A', 'duration:259', 'url:file:///music/c.mp3', 'count:56'],
        'mediafolder 0 2 tags:uc folder_id:5'                            => ['id:-213980688', 'filename:Ordner', 'type:folder', 'coverid:-213980688', 'url:tmp:///music/Ordner', 'id:240001', 'filename:Lied.mp3', 'type:track', 'coverid:1a2b3c4d', 'url:file:///music/Lied.mp3', 'count:259'],
        'search 0 2 term:lion'                                           => ['albums_count:3', 'album_id:13304', 'album:Album Eins', 'album_id:11498', 'album:Album Zwei', 'tracks_count:4', 'track_id:208187', 'track:Titel Eins', 'track_id:236818', 'track:SPACE LION', 'count:7'],
        'favorites items 0 2 want_url:1 item_id:.'                       => ['title:Favoriten', 'id:0', 'name:Lied', 'type:audio', 'image:music/220161/cover.png', 'url:file:///music/Lied.mp3', 'isaudio:1', 'hasitems:0', 'id:1', 'name:Ordner', 'isaudio:0', 'hasitems:1', 'count:13'],
        'favorites items 0 2 want_url:1 item_id:1'                       => ['title:Ordner', 'id:1.0', 'name:Sender', 'type:audio', 'url:http://stream.example.org/radio', 'isaudio:1', 'hasitems:0', 'count:1'],
        'local items 0 2 want_url:1 item_id:.'                           => ['title:Lokal', 'count:9', 'id:0', 'name:Sender Eins', 'type:audio', 'image:http://stream.example.org/logo.png', 'url:http://stream.example.org/eins', 'isaudio:1', 'hasitems:0', 'id:1', 'name:Mehr', 'isaudio:0', 'hasitems:1'],
        'search items 0 3 want_url:1 item_id:.'                          => ['title:Suche', 'count:3', 'id:0', 'name:Neue Suche', 'type:search', 'isaudio:0', 'hasitems:0', 'id:1', 'name:queen', 'type:link', 'isaudio:0', 'hasitems:1', 'id:2', 'title:Hinweis', 'type:text', 'isaudio:0', 'hasitems:0']
    ];

    /**
     * Liefert die Antwort des Servers auf eine Befehlszeile (ohne Zeilenende).
     */
    public static function answer(string $Line): string
    {
        // Der LMS nennt die Adresse des Players in der Antwort immer kodiert, auch wenn sie unkodiert gesendet wurde.
        return preg_replace_callback('/^([0-9a-f]{2}:){5}[0-9a-f]{2}(?= )/', static fn (array $Match): string => rawurlencode($Match[0]), self::reply($Line));
    }

    /**
     * Antwort auf eine Zeile, die Adresse des Players wie gesendet.
     */
    private static function reply(string $Line): string
    {
        $Line = trim($Line);
        // Abfragen enden mit einem kodierten Fragezeichen.
        $Query = preg_replace('/ %3F$/', ' ?', $Line);
        if (isset(self::Answers[$Query])) {
            return self::Answers[$Query];
        }
        $Decoded = implode(' ', array_map('rawurldecode', explode(' ', $Line)));
        // Listen gelten auch mit der Adresse eines Players davor (Favoriten, Radios und Apps fragt die Kachel so an)
        $List = preg_replace('/^([0-9a-f]{2}:){5}[0-9a-f]{2} /', '', $Decoded);
        if (isset(self::Lists[$List])) {
            return $Line . ' ' . implode(' ', array_map('rawurlencode', self::Lists[$List]));
        }
        // Playlist des Players: status <Start> <Anzahl> bzw. status - 1 (laufender Titel)
        if (preg_match('/^00:04:20:00:00:01 status (-|\d+) (\d+) tags:adlN$/', $Decoded, $Match) === 1) {
            $Tracks = ($Match[1] === '-') ? [self::PlayerTracks[1]] : array_slice(self::PlayerTracks, (int) $Match[1], (int) $Match[2]);
            return $Line . ' ' . implode(' ', array_map('rawurlencode', array_merge(self::PlayerStatus, ...$Tracks)));
        }
        if (preg_match('/^00:04:20:00:00:01 alarm add /', $Decoded) === 1) {
            // Der LMS nennt die Kennung des neuen Weckers
            return $Line . ' ' . rawurlencode('id:bbbb2222');
        }
        $Parts = explode(' ', $Line);
        if ($Parts[0] == 'login') {
            // Der LMS bestätigt die Anmeldung immer und maskiert das Passwort.
            return 'login ' . ($Parts[1] ?? '') . ' ******';
        }
        // Alle anderen Befehle werden wie vom LMS unverändert bestätigt.
        return $Line;
    }
}
