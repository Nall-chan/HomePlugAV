[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-homeplug-av-powerline-adapter-mit-qualcomm-chip/145379)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/HomePlugAV/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)
[![Run Tests](https://github.com/Nall-chan/HomePlugAV/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)

# HomePlug AV <!-- omit in toc -->

Powerline-Adapter mit Qualcomm-Atheros-Chip (HomePlug AV, z. B. TP-Link TL-PA803P) in Symcon: Erreichbarkeit, Firmware, Rolle im Netz, Datenraten je Strecke und Zustand der LAN-Ports.

> [!WARNING]
> Die Library befindet sich in der Testphase. Statusvariablen und Funktionen können sich noch ändern.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [Vorbemerkungen](#vorbemerkungen)
  - [Zur Library](#zur-library)
  - [Zur Integration von Geräten](#zur-integration-von-geräten)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
  - [HomePlug AV IO](#homeplug-av-io)
  - [HomePlug AV Konfigurator](#homeplug-av-konfigurator)
  - [HomePlug AV Netzwerk](#homeplug-av-netzwerk)
  - [HomePlug AV Plug](#homeplug-av-plug)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)
- [7. Rechtliche Hinweise](#7-rechtliche-hinweise)

## 1. Funktionsumfang

- Findet die Powerline-Adapter am eigenen Netzwerkkabel und alle Adapter, die mit ihnen ein Powerline-Netz bilden, ohne Eingabe von MAC-Adressen.
- Je Adapter: erreichbar, Zeitpunkt der letzten Antwort, Firmware, Chip, Rolle im Netz (Station oder Koordinator), Anzahl der Gegenstellen.
- Je Strecke die Sende- und Empfangsrate in Mbit/s, so wie sie die Werkzeuge der Hersteller anzeigen.
- Zustand der LAN-Ports eines Adapters (Verbindung, Geschwindigkeit, Duplex).
- Je Powerline-Netz: Koordinator, Anzahl der Adapter und die niedrigste Rate aller Strecken.
- Eigene Kacheln für Adapter und Netz in der Kachel-Visualisierung.
- Sparsame Abfrage: Alle Adapter werden zentral in einem einstellbaren Abstand abgefragt, mindestens 60 Sekunden.

Beispiele der Kacheln im dunklen und hellen Design (erfundene Netze):

![Kacheln für Adapter und Netz](imgs/tiles.png)

## Vorbemerkungen

### Zur Library

Die Library liest nur. Sie sendet ausschließlich drei Arten von Verwaltungspaketen: Abfrage der Firmware, Abfrage des Netzes mit den Gegenstellen und den Zugriff auf den eingebauten Ethernet-Switch für die LAN-Ports. Für die LAN-Ports wählt sie vor jedem Lesen die Registerseite des Switches, wie es auch die Software des Herstellers macht. Weitere Schreibzugriffe kann die Library nicht erzeugen: Sie setzt keine Schlüssel, ändert keine Einstellungen, startet keinen Adapter neu und spielt keine Firmware ein. Das Netzwerkkennwort der Adapter wird nicht gebraucht und nicht abgefragt.

Nicht enthalten sind der Zustand der LEDs und der Modellname der Adapter. Dafür müsste der gesamte Parameterblock samt Netzwerkschlüsseln gelesen werden.

Der Aufbau der Pakete ist in [PROTOKOLL.md](PROTOKOLL.md) beschrieben.

### Zur Integration von Geräten

Die Verwaltungspakete laufen direkt auf Ethernet-Ebene, ohne IP. Das Symcon-System muss deshalb im selben Netzwerksegment (VLAN) hängen wie ein Powerline-Adapter. Über Router hinweg funktioniert die Abfrage nicht.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Unter Linux: Das mitgelieferte PHP muss Rohsockets (`AF_PACKET`) kennen, das ist ab PHP 8.5 der Fall. Der Symcon-Dienst braucht das Recht `CAP_NET_RAW`, in einem Docker-Container zusätzlich einen direkten Zugang zum Netz der Adapter: das Netz des Hosts (`network_mode: host`) oder ein eigenes `macvlan`-Netz mit fester MAC-Adresse.
- Unter Windows (64 Bit): Der Treiber [Npcap](https://npcap.com/) muss installiert sein. Er gehört nicht zur Library und hat eine eigene Lizenz.
- Powerline-Adapter mit Qualcomm-Atheros-Chip (HomePlug AV bzw. AV2). Getestet mit TP-Link TL-PA803P (QCA7550).

> [!NOTE]
> PHP kann unter Windows keine rohen Ethernet-Pakete senden. Die Library bringt dafür ein kleines Hilfsprogramm mit (`libs/bin/homeplugav-helper.exe`, Quelltext im Ordner `.helper`). Es läuft nur während einer Abfrage und sendet nur dieselben Pakete wie die Library selbst. Unter macOS kann die IO-Instanz nicht senden, sie meldet das als Status.

## 3. Software-Installation

Über den Module Store das Modul `HomePlug AV` installieren.

![Module Store](imgs/install.png)

## 4. Enthaltene Module

### [HomePlug AV IO](HomePlug%20AV%20IO/README.md)

Sendet die Abfragen über eine Netzwerkschnittstelle des Symcon-Systems, fragt alle Adapter zyklisch ab und verteilt das Ergebnis an die übrigen Instanzen.

### [HomePlug AV Konfigurator](HomePlug%20AV%20Configurator/README.md)

Zeigt die gefundenen Powerline-Netze mit ihren Adaptern und legt die Instanzen an.

### [HomePlug AV Netzwerk](HomePlug%20AV%20Network/README.md)

Ein Powerline-Netz mit Koordinator, Anzahl der Adapter und niedrigster Rate. Die Kachel zeigt den Aufbau des Netzes mit allen Adaptern und den Raten der Strecken.

### [HomePlug AV Plug](HomePlug%20AV%20Plug/README.md)

Ein Powerline-Adapter mit Erreichbarkeit, Firmware, Rolle, Raten je Gegenstelle und LAN-Ports.

## 5. Anhang

### 1. GUID der Module

| Modul | Typ | Prefix | GUID |
| :--- | :--- | :--- | :--- |
| HomePlug AV IO | IO | HPAV | {4C148ED6-4B97-E9A4-748D-3BCC67FFF0B2} |
| HomePlug AV Konfigurator | Konfigurator | HPAV | {F6A0D3C6-1D32-7D0B-DADB-765CB2C1A86B} |
| HomePlug AV Netzwerk | Gerät | HPAV | {2C15D493-83E2-C6BD-A1A3-3EE3F2FBCE36} |
| HomePlug AV Plug | Gerät | HPAV | {DB2122C9-67C1-48BF-4EE7-529FB3179D67} |

### 2. Changelog

**Version 1.02:**

- HomePlug AV IO: Gibt es die eingestellte Netzwerkschnittstelle nicht (z. B. nach einem Wechsel der Hardware), wird die erste vorhandene benutzt.
- Interne Verbesserungen.

**Version 1.01:**

- HomePlug AV IO: Die Netzwerkschnittstelle wird an ihrer MAC-Adresse erkannt statt am Namen. Ändern sich die Namen nach einem Neustart (z. B. `eth0` und `eth1` in Docker), wird weiter die richtige benutzt. Die vorhandene Einstellung wird beim Update umgestellt. Skripte, die die Eigenschaft `Interface` setzen, müssen jetzt die MAC-Adresse übergeben.
- HomePlug AV IO: Neuer Status 206, wenn mehrmals in Folge kein einziger Adapter antwortet.

**Version 1.00:**

- Erste Version mit den Modulen HomePlug AV IO, Konfigurator, Netzwerk und Plug.

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

PayPal:  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)

Wunschliste:  
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 6. Lizenz

[Custom NC-SA](LICENSE)

## 7. Rechtliche Hinweise

Diese Library steht in keiner Verbindung zu Qualcomm Technologies, Inc. oder TP-Link Systems Inc. und wird von diesen weder unterstützt noch geprüft. Die Kenntnis des Protokolls stammt aus den frei verfügbaren [open-plc-utils](https://github.com/qca/open-plc-utils) von Qualcomm Atheros; daraus wurde nur die Tabelle der Chip-Kennungen übernommen (Copyright (c) 2013 Qualcomm Atheros, Inc., BSD-3-Clause-Clear, [Lizenztext](libs/LICENSE-open-plc-utils.txt)). Alle genannten Marken gehören ihren jeweiligen Inhabern und dienen nur zur Bezeichnung kompatibler Geräte.
