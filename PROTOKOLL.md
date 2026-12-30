# Paketaufbau HomePlug AV (Qualcomm Atheros)

Diese Beschreibung gehört zu `libs/HomePlugAV.php`. Sie ist aus dem Quelltext der [open-plc-utils](https://github.com/qca/open-plc-utils) abgeleitet (Stand Commit `5e02957`). Der Quelltext dient als Beschreibung des Protokolls, es wurde kein Code übernommen. Einzige Ausnahme ist die Tabelle der Chip-Kennungen aus `plc/chipset.c` (Copyright (c) 2013 Qualcomm Atheros, Inc., BSD-3-Clause-Clear).

> Stand: aus dem Quelltext abgeleitet und mit Unit-Tests geprüft. Am 28.12.2026 an einem TP-Link TL-PA803P (QCA7550) bestätigt: Der Adapter antwortet auf VS_SW_VER mit MMV 0 und auf VS_NW_INFO mit MMV 1. Er liefert keine Chip-Kennung (0), nennt den Chip aber im Versionstext (`MAC-QCA7550-…`). In der Antwort auf VS_NW_INFO sind einige der als reserviert geführten Bytes belegt. Die Anzeige des Herstellers (tpPLC) entspricht der Senderate aus VS_NW_INFO mal 21/16, abgerundet. In drei gleichzeitig mitgeschnittenen Abfragen stimmten alle sechs Werte exakt. 16/21 ist die Coderate der Fehlerkorrektur von HomePlug AV.

## Grundlagen

Die Verwaltung läuft direkt auf Ethernet-Ebene, ohne IP. Mehrbyte-Felder sind Little Endian, nur der EtherType ist Big Endian. Pakete werden auf 60 Byte (ohne Prüfsumme) mit Nullen aufgefüllt.

| Offset | Länge | Feld | Inhalt |
| ---: | ---: | --- | --- |
| 0 | 6 | Ziel-MAC | Adapter, Broadcast oder `00:B0:52:00:00:01` |
| 6 | 6 | Quell-MAC | Absender, an ihn geht die Antwort |
| 12 | 2 | EtherType | `88 E1` |
| 14 | 1 | MMV | Version der Verwaltungsnachricht, 0 oder 1 |
| 15 | 2 | MMTYPE | Nachrichtentyp, Little Endian |
| 17 | 2 | FMSN, FMID | **nur bei MMV 1**, bei Anfragen 0 |
| 17 bzw. 19 | 3 | Herstellerkennung | `00 B0 52`, nur bei Herstellernachrichten (`0xA000` bis `0xBFFF`) |
| 20 bzw. 22 | | Nutzlast | |

Die beiden untersten Bits des Typs geben die Art an: 0 Anfrage (REQ), 1 Antwort (CNF), 2 Meldung (IND), 3 Rückantwort (RSP).

Auf die Zieladresse `00:B0:52:00:00:01` antwortet nur der Adapter, der am eigenen Kabel hängt. Seine MAC steht als Quelle in der Antwort. So findet man den lokalen Adapter, ohne eine MAC zu kennen.

Fundstellen: `mme/mme.h`, `mme/homeplug.h`, `mme/qualcomm.h`, `mme/EthernetHeader.c`, `mme/QualcommHeader.c`, `mme/QualcommHeader1.c`, `mme/UnwantedMessage.c`, `ether/ether.h`.

## Gesendete Nachrichten

Die Library sendet nur diese drei Anfragen. VS_SW_VER und VS_NW_INFO lesen nur und haben keine Nutzlast. VS_MDIO_COMMAND ist auf vier feste Nutzlasten beschränkt (siehe „VS_MDIO_COMMAND: LAN-Ports“).

| Nachricht | Typ der Anfrage | Typ der Antwort | MMV |
| --- | --- | --- | --- |
| VS_SW_VER | `0xA000` | `0xA001` | 0 |
| VS_NW_INFO | `0xA038` | `0xA039` | 0 (ältere Chips) oder 1 (ab AR7400) |
| VS_MDIO_COMMAND | `0xA09C` | `0xA09D` | 0 |

Beispiel VS_SW_VER.REQ an den lokalen Adapter (entspricht `mme/VS_SW_VER_REQ.hex`):

```
00 B0 52 00 00 01   Ziel
xx xx xx xx xx xx   Quelle
88 E1               EtherType
00                  MMV
00 A0               MMTYPE 0xA000
00 B0 52            Herstellerkennung
00 ... (40 Byte)    Auffüllung auf 60 Byte
```

Beispiel VS_NW_INFO.REQ mit MMV 1:

```
.. .. .. .. .. ..   Ziel (MAC des Adapters)
xx xx xx xx xx xx   Quelle
88 E1               EtherType
01                  MMV
38 A0               MMTYPE 0xA038
00 00               FMSN, FMID
00 B0 52            Herstellerkennung
00 ... (38 Byte)    Auffüllung auf 60 Byte
```

## VS_SW_VER.CNF: Firmware und Chip

Fundstellen: `plc/VersionInfo1.c`, `plc/VersionInfo2.c`, `plc/chipset.c`, `plc/LocalDevices.c`, `plc/Platform.c`.

| Offset in der Nutzlast | Länge | Feld |
| ---: | ---: | --- |
| 0 | 1 | Status, 0 = fehlerfrei |
| 1 | 1 | Geräteklasse |
| 2 | 1 | Länge des Versionstexts |
| 3 | n | Versionstext (ASCII, mit Null abgeschlossen) |
| 67 | 1 | reserviert |
| 68 | 4 | Chip-Kennung (STRAP) |
| 72 | 4 | Stepping |

Die Chip-Kennung fehlt, wenn die Antwort kürzer ist. Ein Bootloader meldet als Versionstext `BootLoader`.

## VS_NW_INFO.CNF: Netz und Gegenstellen

Fundstellen: `plc/NetInfo1.c` und `plc/Topology1.c` (MMV 0), `plc/NetInfo2.c` und `plc/Topology2.c` (MMV 1), `plc/StationRole.c`, `plc/PLCSelect.c`.

Die Antwort beschreibt die Netze aus Sicht des antwortenden Adapters. Die Raten sind Mittelwerte der physikalischen Datenrate in Mbit/s: „Senden“ vom antwortenden Adapter zur Gegenstelle, „Empfangen“ in Gegenrichtung.

Rolle: 0 Station (STA), 1 Proxy-Koordinator (PCo), 2 Koordinator (CCo).

### MMV 0 (ältere Chips)

Nutzlast: Zahl der Netze (1 Byte), dann je Netz:

| Offset | Länge | Feld |
| ---: | ---: | --- |
| 0 | 7 | Kennung des Netzes (NID) |
| 7 | 1 | Kurzkennung (SNID) |
| 8 | 1 | TEI des Adapters |
| 9 | 1 | Rolle |
| 10 | 6 | MAC des Koordinators |
| 16 | 1 | TEI des Koordinators |
| 17 | 1 | Zahl der Gegenstellen |

Je Gegenstelle 15 Byte:

| Offset | Länge | Feld |
| ---: | ---: | --- |
| 0 | 6 | MAC |
| 6 | 1 | TEI |
| 7 | 6 | erste MAC hinter der Gegenstelle |
| 13 | 1 | Senderate |
| 14 | 1 | Empfangsrate |

### MMV 1 (ab AR7400, auch QCA7xxx)

Nutzlast: Unterversion (1), reserviert (1), Länge der Daten (2), dann die Daten: reserviert (1), Zahl der Netze (1), dann je Netz 32 Byte:

| Offset | Länge | Feld |
| ---: | ---: | --- |
| 0 | 7 | Kennung des Netzes (NID) |
| 7 | 2 | reserviert |
| 9 | 1 | Kurzkennung (SNID) |
| 10 | 1 | TEI des Adapters |
| 11 | 4 | reserviert |
| 15 | 1 | Rolle |
| 16 | 6 | MAC des Koordinators |
| 22 | 1 | TEI des Koordinators |
| 23 | 3 | reserviert |
| 26 | 1 | Zahl der Gegenstellen |
| 27 | 5 | reserviert |

Je Gegenstelle 24 Byte:

| Offset | Länge | Feld |
| ---: | ---: | --- |
| 0 | 6 | MAC |
| 6 | 1 | TEI |
| 7 | 3 | reserviert |
| 10 | 6 | erste MAC hinter der Gegenstelle |
| 16 | 2 | Senderate |
| 18 | 1 | Kopplung (unteres Halbbyte Senden, oberes Empfangen) |
| 19 | 1 | reserviert |
| 20 | 2 | Empfangsrate |
| 22 | 2 | reserviert |

## VS_MDIO_COMMAND: LAN-Ports

Fundstelle: `plc/plcmdio16.c`. Die Nachricht greift auf Register des eingebauten Ethernet-Switches zu. Die Belegung der Register ist nicht aus den open-plc-utils, sondern am 28.12.2026 an einem TL-PA803P durch Mitschnitt der Herstellersoftware und Vergleich mit deren Anzeige ermittelt.

Anfrage (Nutzlast):

| Offset | Länge | Feld |
| ---: | ---: | --- |
| 0 | 1 | Operation: 0 lesen, 1 schreiben |
| 1 | 1 | PHY-Adresse |
| 2 | 1 | Register |
| 3 | 2 | Daten (beim Lesen 0) |

Antwort (Nutzlast):

| Offset | Länge | Feld |
| ---: | ---: | --- |
| 0 | 1 | Status, 0 = fehlerfrei |
| 1 | 2 | Daten |
| 3 | 1 | PHY-Adresse |
| 4 | 1 | Register |

Die Library kann genau vier Anfragen erzeugen, jede andere Nutzlast weist der Erzeuger ab (per Unit-Test über alle Operationen, PHY-Adressen und Register abgesichert):

| Nutzlast | Bedeutung |
| --- | --- |
| `01 18 00 00 00` | Seitenwahl: Registerseite 0 des Switches wählen. **Einziger Schreibzugriff der Library**, vom Nutzer am 28.12.2026 als Ausnahme von „nur lesen“ freigegeben. |
| `00 12 00 00 00` | Zustand LAN-Port 1 lesen |
| `00 12 02 00 00` | Zustand LAN-Port 2 lesen |
| `00 12 04 00 00` | Zustand LAN-Port 3 lesen |

Ohne die Seitenwahl direkt vor dem Lesezugriff liefert der Switch den Wert 0 (live geprüft). Die Herstellersoftware sendet die Seitenwahl ebenfalls vor jedem Lesezugriff. Greift zwischen Seitenwahl und Lesen ein anderer zu, kommt vereinzelt trotzdem 0; die Library verwirft den Wert 0 und versucht es je Port ein zweites Mal.

Zustand eines Ports (Daten der Antwort):

| Bits | Bedeutung |
| --- | --- |
| 0–1 | Geschwindigkeit: 0 = 10, 1 = 100, 2 = 1000 Mbit/s |
| 6 | Vollduplex |
| 8 | Verbindung besteht |

Beispiele: `0x13CE` = 1000 Mbit/s Vollduplex, `0x13CD` = 100 Mbit/s Vollduplex, `0x1280` = keine Verbindung.

## Nicht umgesetzt

VS_MODULE_OPERATION (`0xA0B0`, liest den Parameterblock samt Netzwerkschlüsseln) und VS_ENET_SETTINGS (`0xA06C`) sendet die Herstellersoftware ebenfalls. Beide werden nicht gesendet.

CM_NW_STATS (`0x6048`) und CC_DISCOVER_LIST (`0x0014`) sind in den open-plc-utils nur als Name geführt (`mme/MMEName.c`), ihr Aufbau ist dort nicht beschrieben. Sie werden nicht gesendet.
