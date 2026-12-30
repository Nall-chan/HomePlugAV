[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-homeplug-av-powerline-adapter-mit-qualcomm-chip/145379)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/HomePlugAV/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)
[![Run Tests](https://github.com/Nall-chan/HomePlugAV/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# HomePlug AV Plug <!-- omit in toc -->

Ein Powerline-Adapter mit Erreichbarkeit, Firmware, Rolle im Netz, Raten je Gegenstelle und LAN-Ports.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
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

- Erreichbarkeit und Zeitpunkt der letzten Antwort.
- Firmware, Chip und Rolle im Netz.
- Sende- und Empfangsrate zu jeder Gegenstelle in Mbit/s, so wie sie die Werkzeuge der Hersteller anzeigen. Auf Wunsch zusätzlich der Rohwert des Adapters.
- Auf Wunsch eine Variable je LAN-Port für die Verbindung.
- Kachel mit den Raten je Gegenstelle und den LAN-Buchsen.
- Sendet selbst keine Pakete: Die Instanz wertet die Abfragen der IO-Instanz aus.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Eine eingerichtete [HomePlug AV IO](../HomePlug%20AV%20IO/README.md)

## 3. Software-Installation

Dieses Modul ist Bestandteil der [HomePlug AV Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Die Instanz wird am einfachsten über den [Konfigurator](../HomePlug%20AV%20Configurator/README.md) angelegt.

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| :--- | :--- | :--- | :--- | :--- |
| MAC-Adresse des Adapters | MAC | string | | MAC-Adresse, mit `:` oder `-` getrennt oder ohne Trenner. Ohne Eintrag ist die Instanz inaktiv. |
| Zusätzliche Variablen mit den Rohwerten der Raten des Adapters | RawRates | boolean | false | Legt je Gegenstelle zwei weitere Variablen mit der Rate an, die der Adapter selbst meldet. |
| Variablen für die Verbindung der LAN-Ports | PortVariables | boolean | false | Legt je LAN-Port eine Variable an. Voraussetzung ist die Port-Abfrage in der IO-Instanz. |

> [!WARNING]
> Das Abschalten von `RawRates` oder `PortVariables` löscht die zugehörigen Statusvariablen.

Beispiel:

```php
IPS_SetProperty(12345, 'PortVariables', true);
IPS_ApplyChanges(12345);
```

Die angezeigte Rate ist der Rohwert des Adapters mal 21/16, abgerundet. Der Adapter meldet die Rate nach Abzug der Fehlerkorrektur, die Werkzeuge der Hersteller zeigen die Rate davor.

## 5. Statusvariablen

| Ident | Name | Typ | Beschreibung |
| :--- | :--- | :--- | :--- |
| Reachable | Erreichbar | boolean | Wird falsch, wenn der Adapter bei zwei Abfragen in Folge nicht antwortet. Die übrigen Variablen behalten dann ihren letzten Wert. |
| LastResponse | Letzte Antwort | integer | Zeitpunkt der letzten Antwort des Adapters. |
| Role | Rolle im Netz | integer | -1 = kein Netz, 0 = Station, 1 = stellvertretender Koordinator, 2 = Koordinator. |
| Stations | Anzahl Gegenstellen | integer | Zahl der Adapter, die dieser Adapter im Netz sieht. |
| Firmware | Firmware | string | Versionstext der Firmware. |
| Chip | Chip | string | Chip des Adapters. |
| `Tx<MAC>` | Senderate zu … | integer | Rate vom Adapter zur Gegenstelle in Mbit/s. `<MAC>` ist die MAC-Adresse der Gegenstelle ohne Trenner. |
| `Rx<MAC>` | Empfangsrate von … | integer | Rate von der Gegenstelle zum Adapter in Mbit/s. |
| `TxRaw<MAC>` | Senderate zu … (Rohwert) | integer | Rohwert des Adapters, nur mit `RawRates`. |
| `RxRaw<MAC>` | Empfangsrate von … (Rohwert) | integer | Rohwert des Adapters, nur mit `RawRates`. |
| `Port<n>Link` | LAN n Verbindung | boolean | Verbindung am LAN-Port, nur mit `PortVariables`. |

Die Variablen einer Gegenstelle entstehen, sobald der Adapter sie zum ersten Mal nennt. Im Namen steht der Name der Plug-Instanz der Gegenstelle, wenn es sie zu diesem Zeitpunkt schon gibt, sonst ihre MAC-Adresse. Nennt der Adapter eine Gegenstelle nicht mehr, gehen ihre Raten auf 0.

Antwortet der Adapter nicht, schreibt die Instanz bei jeder Abfrage eine Fehlermeldung in das Log.

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz hat eine eigene Kachel: oben Erreichbarkeit, Rolle und Firmware, darunter je Gegenstelle die Sende- und Empfangsrate in Mbit/s, unten die LAN-Buchsen. Eine Buchse ist grün bei einer Verbindung mit 1 Gbit/s, gelb bei 10 oder 100 Mbit/s oder Halbduplex und grau ohne Verbindung. Niedrige Kacheln (3×2) zeigen jede Gegenstelle in einer Zeile und die Buchsen ohne Geschwindigkeit. In der kleinsten Größe zeigt die Kachel nur die höchste Sende- und Empfangsrate, bei niedriger und breiter Kachel die Raten je Gegenstelle. Die Buchsen erscheinen nur, wenn die IO-Instanz die LAN-Ports abfragt, unabhängig von `PortVariables`.

![Kachel Adapter 1 × 1](imgs/tile_instance_1x1.png)  
![Kachel Adapter 3 × 2](imgs/tile_instance_3x2.png)  
![Kachel Adapter 7 × 4](imgs/tile_instance_7x4.png)  

### WebFront Visualisierung

Im WebFront erscheinen die Statusvariablen als Liste. Die eigene Kachel und die Symbole der Variablen gibt es dort nicht.

![WebFront](imgs/webfront.png)

## 7. PHP-Befehlsreferenz

Dieses Modul hat keine eigenen PHP-Befehle.

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

Dieses Modul hat keine bedienbaren Statusvariablen und keine eigenen Aktionen.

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

[Custom NC-SA](../LICENSE)
