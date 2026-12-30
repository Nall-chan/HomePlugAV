[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-homeplug-av-powerline-adapter-mit-qualcomm-chip/145379)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/HomePlugAV/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)
[![Run Tests](https://github.com/Nall-chan/HomePlugAV/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# HomePlug AV Netzwerk <!-- omit in toc -->

Ein Powerline-Netz mit seinen Adaptern und den Raten aller Strecken.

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

- Koordinator, Anzahl der Adapter und niedrigste Rate aller Strecken als Statusvariablen.
- Kachel mit dem Aufbau des Netzes: alle Adapter (Rolle, erreichbar) und die Strecken mit der Rate in beide Richtungen.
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
| Netz-ID | NetworkID | string | | Kennung des Powerline-Netzes, 14 Hex-Zeichen. Der Konfigurator zeigt sie an. Ohne Eintrag ist die Instanz inaktiv. |

Beispiel:

```php
IPS_SetProperty(12345, 'NetworkID', '0A1B2C3D4E5F01');
IPS_ApplyChanges(12345);
```

## 5. Statusvariablen

| Ident | Name | Typ | Beschreibung |
| :--- | :--- | :--- | :--- |
| Coordinator | Koordinator | string | MAC-Adresse des Adapters, der das Netz koordiniert. |
| Adapters | Anzahl Adapter | integer | Adapter des Netzes, einschließlich derer, die gerade nicht antworten, aber noch genannt werden. |
| LowestRate | Niedrigste Rate | integer | Kleinste Rate aller Strecken und Richtungen in Mbit/s. |

Antwortet kein Adapter des Netzes, behalten die Variablen ihren letzten Wert.

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz hat eine eigene Kachel, die den Aufbau des Netzes zeigt. An jeder Linie steht die Rate in beide Richtungen, der Pfeil zeigt die Richtung.

![Kachel Netz 1 × 1](imgs/tile_instance_1x1.png)  
![Kachel Netz 3 × 2](imgs/tile_instance_3x2.png)  
![Kachel Netz 7 × 4](imgs/tile_instance_7x4.png)  

Beispiel mit sechs Adaptern (erfundenes Netz):

![Kachel eines Netzes mit sechs Adaptern](imgs/tile_star.png)

- Zwei Adapter stehen nebeneinander, drei bilden ein Dreieck.
- Ab vier Adaptern steht der Koordinator in der Mitte, die übrigen Adapter als Stern darum. Strecken zwischen den äußeren Adaptern sind gestrichelt und ohne Rate.
- Maximiert steht neben dem Bild eine Liste aller Strecken, sobald es mehr als eine gibt.
- Ein nicht erreichbarer Adapter und seine Strecken sind rot.
- Kleine Kacheln zeigen ab vier Adaptern keine Raten und ab sieben Adaptern keine Namen, in der Größe 3×2 schon ab vier Adaptern. In der kleinsten Größe steht nur die Zahl der erreichbaren Adapter, bei niedriger und breiter Kachel daneben die Raten der Strecke bzw. ab zwei Strecken die niedrigste Rate.

Die Namen der Adapter sind die Namen der Plug-Instanzen, sonst die MAC-Adresse.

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
