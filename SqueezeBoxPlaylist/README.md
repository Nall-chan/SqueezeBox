[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSqueezeBox%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-squeezebox-release/46937)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSqueezeBox%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/SqueezeBox/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SqueezeBox/actions) [![Run Tests](https://github.com/Nall-chan/SqueezeBox/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SqueezeBox/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# Squeezebox Playlist  <!-- omit in toc -->

Die Playlist eines Players als eigene Kachel der Kachel-Visualisierung.  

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
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Anzeige der Playlist eines Players mit dem laufenden Titel.  
- Zu einem Titel springen, Titel entfernen und verschieben, Playlist leeren.  
- Playlist des Players als Server-Playlist speichern.  
- Hinzufügen aus der Datenbank des LMS (Interpreten, Alben, Titel, Genres, Server-Playlisten, Ordner), aus den Favoriten sowie aus Radios und Apps: abspielen (ersetzt die Playlist), anhängen oder als nächsten Titel einfügen.  
- Suche über die Datenbank.  

Die Instanz ergänzt die [Squeezebox Device](../SqueezeBoxDevice/README.md) Instanz des Players, sie ersetzt sie nicht: Wiedergabe, Lautstärke und Cover zeigt weiterhin die Kachel des Players.  

## 2. Voraussetzungen

- Symcon ab Version 9.0  
- Die maximierte Darstellung der Kachel gibt es ab Symcon 9.1, davor erscheint sie nur im Raster.  
- Eine eingerichtete [Lyrion Music Server](../LMSSplitter/README.md) Instanz.  

## 3. Software-Installation

Dieses Modul ist Bestandteil der [SqueezeBox-Library](../README.md#3-software-installation).  

## 4. Einrichten der Instanzen in IP-Symcon

Eine einfache Einrichtung ist über den Konfigurator [Lyrion Music Server Konfigurator](../LMSConfigurator/README.md) möglich, dort im Abschnitt `Playlisten`.  
Bei der manuellen Einrichtung ist die Instanz im Dialog `Instanz hinzufügen` unter dem Hersteller `Lyrion` zu finden.  

| Eigenschaft | Name    |  Typ   | Standardwert | Beschreibung                                                          |
| :---------- | :------ | :----: | :----------- | :-------------------------------------------------------------------- |
| MAC Adresse | Address | string |              | MAC-Adresse des Players in Kleinbuchstaben, z.B. `00:04:20:12:34:56`. |

**Beispiel:**  

```php
IPS_SetProperty(12345, 'Address', '00:04:20:12:34:56');
IPS_ApplyChanges(12345);
```

Ist der Player nicht mit dem LMS verbunden, ist die Instanz inaktiv (`104`). Eine ungültige Adresse ergibt den Status `202`.  

## 5. Statusvariablen

Die Instanz besitzt keine Statusvariablen. Sie liest die Playlist vom LMS, sobald eine Kachel sie anzeigt.  

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz hat eine eigene Kachel. Ihr Inhalt richtet sich nach der Größe der Kachel:  

- Kleine Kacheln zeigen die Position des laufenden Titels und die Anzahl der Titel, etwas größere zusätzlich Titel und Interpret.  
- Ab etwa 240 Punkten Höhe und maximiert erscheinen die beiden Reiter `Playlist` und `Hinzufügen`. Je nach Bildschirmbreite sind das zwei bis drei Zeilen im Raster.  

![Kachel Playlist 1 × 1](imgs/tile_instance_1x1.png)  
![Kachel Playlist 3 × 2](imgs/tile_instance_3x2.png)  
![Kachel Playlist 7 × 4](imgs/tile_instance_7x4.png)  
![Kachel Playlist maximiert](imgs/tile_instance_max.png)  

**Reiter Playlist**  

- Ein Klick auf einen Titel springt zu diesem Titel, der laufende Titel ist hervorgehoben.  
- `×` entfernt den Titel aus der Playlist.  
- Zum Verschieben den Titel etwa eine halbe Sekunde gedrückt halten und dann an die neue Stelle ziehen. Ohne Halten scrollt die Liste wie gewohnt.  
- `Speichern` legt die Playlist unter einem frei wählbaren Namen als Server-Playlist ab, `Leeren` entfernt nach einer Rückfrage alle Titel.  
- In breiten Kacheln steht daneben die Auswahl zum Mischen (`Aus`, `Titel`, `Alben`).  

**Reiter Hinzufügen**  

- Die Übersicht führt zu Interpreten, Alben, Titeln, Genres, Playlisten, Ordnern, Favoriten, Radios und Apps. Der Pfad über der Liste führt zurück.  
- Das Suchfeld sucht in der Übersicht über die ganze Datenbank (Interpreten, Alben und Titel), innerhalb einer Liste nur in dieser. In den Menüs der Radios und Apps gibt es dieses Suchfeld nicht: Verlangt ein Eintrag dort eine Eingabe (z. B. die Suche einer App), zeigt die Kachel ein großes Eingabefeld und sucht erst nach `Enter` bzw. einem Klick auf die Schaltfläche dahinter.  
- Ein Klick auf einen Eintrag ohne weitere Ebene fragt nach, ob er abgespielt (ersetzt die Playlist), angehängt oder als Nächstes eingefügt werden soll. `+` hängt einen Eintrag direkt an.  

> [!NOTE]
> Radios und Apps zeigen nur Einträge, wenn der LMS sie über seine Schnittstelle liefert. Das hängt von der Version des LMS und vom jeweiligen Plugin ab.  

Ändert ein anderes Gerät die Playlist, während die Kachel eine ältere Liste zeigt, führt die Kachel Springen, Entfernen und Verschieben nicht aus, meldet `Die Playlist hat sich geändert.` und liest neu.  

### WebFront Visualisierung

Die Instanz hat keine Statusvariablen und erscheint im WebFront deshalb ohne Inhalt. Dort steht weiterhin die Playlist der [Squeezebox Device](../SqueezeBoxDevice/README.md) Instanz zur Verfügung.  

## 7. PHP-Befehlsreferenz

Die Instanz besitzt keine Instanz-Funktionen. Die Playlist eines Players lässt sich per Skript über die Funktionen der [Squeezebox Device](../SqueezeBoxDevice/README.md#7-php-befehlsreferenz) Instanz bearbeiten.  

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Die Instanz besitzt keine bedienbaren Statusvariablen und keine eigenen Aktionen.  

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
