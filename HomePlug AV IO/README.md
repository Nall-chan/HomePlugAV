[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-homeplug-av-powerline-adapter-mit-qualcomm-chip/145379)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/HomePlugAV/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)
[![Run Tests](https://github.com/Nall-chan/HomePlugAV/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# HomePlug AV IO <!-- omit in toc -->

Sendet die Abfragen an die Powerline-Adapter über eine Netzwerkschnittstelle des Symcon-Systems.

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

- Einzige Instanz der Library, die Pakete sendet.
- Fragt in einem einstellbaren Abstand alle Adapter ab: zuerst die Adapter am eigenen Netzwerkkabel, dann alle Gegenstellen, die diese nennen.
- Reicht das Ergebnis an alle verbundenen Netzwerk- und Plug-Instanzen weiter und hält es für den Konfigurator und neu angelegte Instanzen vor.
- Zwischen zwei Abfragen liegen immer mindestens 60 Sekunden, auch bei „Jetzt abfragen“.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Unter Linux PHP 8.5 oder neuer (Rohsockets, `AF_PACKET`) und das Recht `CAP_NET_RAW` für den Symcon-Dienst
- Unter Windows (64 Bit) der Treiber [Npcap](https://npcap.com/)
- Das Symcon-System hängt im selben Netzwerksegment wie ein Powerline-Adapter

## 3. Software-Installation

Dieses Modul ist Bestandteil der [HomePlug AV Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist die IO-Instanz unter dem Hersteller `Qualcomm Atheros` zu finden. Es wird eine Instanz je Netzwerkschnittstelle benötigt.

![Instanz hinzufügen](../imgs/create.png)

![Konfiguration](imgs/config.png)

| Eigenschaft | Name | Typ | Standardwert | Beschreibung |
| :--- | :--- | :--- | :--- | :--- |
| Netzwerkschnittstelle | Interface | string | | MAC-Adresse der Schnittstelle des Symcon-Systems, an der die Adapter erreichbar sind (z. B. `02:00:00:00:00:01`). Die Auswahl zeigt den Namen (Linux) bzw. die Beschreibung (Windows) und die MAC-Adresse. Schnittstellen mit derselben MAC-Adresse (z. B. VLANs) stehen in einem Eintrag. Gibt es die gewählte Schnittstelle nicht, wird die erste aus der Auswahl benutzt; die Zusammenfassung der Instanz zeigt, welche es ist. Ohne Auswahl ist die Instanz inaktiv. |
| Wartezeit auf eine Antwort | Timeout | integer | 500 | Wartezeit je Anfrage in Millisekunden (100 bis 5000). |
| Abfrageintervall | Interval | integer | 60 | Abstand der Abfragen in Sekunden, mindestens 60. |
| Zustand der LAN-Ports abfragen | Ports | boolean | true | Fragt den Zustand der LAN-Ports ab. Dafür wählt die Instanz vor jedem Lesen die Registerseite des eingebauten Switches. |
| Abfrageintervall der LAN-Ports | PortInterval | integer | 300 | Abstand der Port-Abfragen in Sekunden, mindestens 60. |

> [!NOTE]
> Hat ein Docker-Container mehrere Netze, muss die Schnittstelle gewählt werden, die im Netz der Adapter hängt. Dieses Netz braucht in Docker eine feste MAC-Adresse (`mac_address`). Sonst kann sie sich mit jedem neuen Container ändern. Dann wird die erste vorhandene Schnittstelle benutzt, und das kann die falsche sein.

Beispiel:

```php
IPS_SetProperty(12345, 'Interval', 120);
IPS_ApplyChanges(12345);
```

Status der Instanz:

| Status | Bedeutung |
| :--- | :--- |
| 102 | Schnittstelle ist bereit. |
| 104 | Keine Netzwerkschnittstelle gewählt. |
| 201 | Das System kann keine rohen Ethernet-Pakete senden (Linux mit PHP älter als 8.5 oder macOS). |
| 202 | Weder die gewählte noch eine andere Netzwerkschnittstelle ist vorhanden. |
| 203 | Die Netzwerkschnittstelle ließ sich nicht öffnen (unter Linux fehlt das Recht `CAP_NET_RAW`). |
| 204 | Npcap ist nicht installiert (Windows). |
| 205 | Das Hilfsprogramm ließ sich nicht starten oder antwortet nicht (Windows). |
| 206 | Bei zwei oder mehr Abfragen in Folge hat kein einziger Adapter geantwortet. Meist ist die falsche Netzwerkschnittstelle gewählt. Die Instanz fragt weiter ab und wird wieder aktiv, sobald ein Adapter antwortet. |

## 5. Statusvariablen

Dieses Modul hat keine Statusvariablen.

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz hat keine Darstellung in der Visualisierung.

### WebFront Visualisierung

Die Instanz hat keine Darstellung in der Visualisierung.

## 7. PHP-Befehlsreferenz

Alle Adapter sofort abfragen. Liegt die letzte Abfrage weniger als 60 Sekunden zurück, wird nicht abgefragt, eine Meldung ausgegeben und `false` geliefert.

```php
bool HPAV_Scan(integer $InstanzID);
```

Beispiel:

```php
HPAV_Scan(12345);
```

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
