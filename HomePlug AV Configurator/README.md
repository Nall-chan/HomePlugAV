[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-homeplug-av-powerline-adapter-mit-qualcomm-chip/145379)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FHomePlugAV%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/HomePlugAV/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)
[![Run Tests](https://github.com/Nall-chan/HomePlugAV/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/HomePlugAV/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# HomePlug AV Konfigurator <!-- omit in toc -->

Zeigt die gefundenen Powerline-Netze mit ihren Adaptern und legt die Instanzen an.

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

- Listet jedes Powerline-Netz mit seiner Netz-ID und darunter die Adapter mit MAC-Adresse, Rolle und Firmware.
- Legt Netzwerk- und Plug-Instanzen an und verbindet sie mit der IO-Instanz.
- Zeigt Instanzen, deren Adapter oder Netz nicht mehr gefunden wird, in Rot.
- Sendet selbst keine Pakete: Die Daten kommen aus der letzten Abfrage der IO-Instanz.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Eine eingerichtete [HomePlug AV IO](../HomePlug%20AV%20IO/README.md)

## 3. Software-Installation

Dieses Modul ist Bestandteil der [HomePlug AV Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

Unter `Instanz hinzufügen` ist der Konfigurator unter dem Hersteller `Qualcomm Atheros` zu finden. Er hat keine eigenen Eigenschaften und wird mit der IO-Instanz verbunden.

![Instanz hinzufügen](../imgs/create.png)

![Konfigurator](imgs/config.png)

Adapter, die nicht antworten, aber von einer Gegenstelle noch genannt werden, erscheinen mit der Rolle „Nicht erreichbar“.

## 5. Statusvariablen

Dieses Modul hat keine Statusvariablen.

## 6. Visualisierung

### Kachel Visualisierung

Die Instanz hat keine Darstellung in der Visualisierung.

### WebFront Visualisierung

Die Instanz hat keine Darstellung in der Visualisierung.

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
