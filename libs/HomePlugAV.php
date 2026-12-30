<?php

declare(strict_types=1);

/**
 * @package       HomePlugAV
 * @file          HomePlugAV.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.00
 *
 * Erzeugen und Auswerten von Verwaltungsnachrichten (MME) des HomePlug-AV-Protokolls
 * mit den Herstellernachrichten von Qualcomm Atheros.
 * Ohne Abhängigkeit zu Symcon, damit die Klassen per Unit-Test geprüft werden können.
 *
 * Der Paketaufbau ist aus dem Quelltext der open-plc-utils abgeleitet
 * (https://github.com/qca/open-plc-utils, Stand 5e02957), es wurde kein Code übernommen.
 * Die Fundstellen stehen an den Klassen und in PROTOKOLL.md.
 * Die Tabelle der Chip-Kennungen (Chip::Names) stammt aus plc/chipset.c,
 * Copyright (c) 2013 Qualcomm Atheros, Inc., BSD-3-Clause-Clear, Lizenztext in LICENSE-open-plc-utils.txt.
 */

namespace HomePlugAV;

/**
 * Konstanten der Ethernet-Ebene (ether/ether.h, mme/qualcomm.h).
 */
class Ethernet
{
    /** EtherType HomePlug AV. */
    public const EtherType = 0x88E1;
    /** Mindestlänge eines Ethernet-Pakets ohne Prüfsumme, kürzere werden mit Nullen aufgefüllt. */
    public const MinLength = 60;
    /** Länge von Ziel, Quelle und EtherType. */
    public const HeaderLength = 14;
    public const Broadcast = 'FF:FF:FF:FF:FF:FF';
    /** Auf diese Adresse antwortet nur der Adapter am eigenen Kabel. */
    public const LocalCast = '00:B0:52:00:00:01';
    /** Leere Quelladresse, wenn der Absender sie erst beim Senden einträgt. */
    public const NoAddress = '00:00:00:00:00:00';
    /** Herstellerkennung von Qualcomm Atheros nach dem Kopf jeder Herstellernachricht. */
    public const VendorOUI = "\x00\xB0\x52";
}

/**
 * Nachrichtentypen (mme/homeplug.h, mme/qualcomm.h).
 *
 * Allowed und AllowedPayloads sind die vollständige Liste dessen, was gesendet werden darf.
 * Alles ist rein lesend, mit einer vom Nutzer freigegebenen Ausnahme (28.12.2026): die Seitenwahl
 * des eingebauten Switches vor dem Lesen eines Portzustands, wie sie auch die Herstellersoftware sendet.
 * Schreibende Nachrichten (Speicher, Parameter, Schlüssel, Rücksetzen, Werkseinstellung, Firmware)
 * werden hier bewusst nicht einmal benannt.
 */
class MMType
{
    /** VS_SW_VER: Firmware und Chip. */
    public const SoftwareVersion = 0xA000;
    /** VS_NW_INFO: Netz, Rolle und Gegenstellen mit mittlerer Sende- und Empfangsrate. */
    public const NetworkInfo = 0xA038;

    public const Request = 0x0000;
    public const Confirm = 0x0001;
    public const Indication = 0x0002;
    public const Response = 0x0003;
    /** Die beiden untersten Bits unterscheiden Anfrage, Antwort, Meldung und Rückantwort. */
    public const ModeMask = 0x0003;

    /** Bereich der Herstellernachrichten. */
    public const VendorMin = 0xA000;
    public const VendorMax = 0xBFFF;

    /**
     * VS_MDIO_COMMAND: Zugriff auf Register des eingebauten Switches.
     * Der Typ kann auch schreiben. Erlaubt sind deshalb nur die vier festen Zugriffe aus AllowedPayloads.
     */
    public const MdioCommand = 0xA09C;

    /** Feste Liste der erlaubten Anfragen, Typ => erlaubte Versionen der Verwaltungsnachricht (MMV). */
    public const Allowed = [
        self::SoftwareVersion => [0],
        self::NetworkInfo     => [0, 1],
        self::MdioCommand     => [0]
    ];

    /**
     * Feste Liste der erlaubten Nutzlasten je Typ. Jede Anfrage muss genau eine davon tragen.
     * VS_MDIO_COMMAND, Einträge 0 bis 2: Operation 0 (Lesen), PHY 0x12, Register 0, 2 oder 4, Daten 0.
     * Das sind die Statusregister der LAN-Ports 1 bis 3.
     * Eintrag 3: Operation 1 (Schreiben), PHY 0x18, Register 0, Daten 0. Das wählt die Registerseite 0
     * des Switches. Ohne diese Seitenwahl direkt vor dem Lesen liefert der Switch 0 (live 28.12.2026).
     * Es ist der einzige Schreibzugriff, den die Library erzeugen kann.
     */
    public const AllowedPayloads = [
        self::SoftwareVersion => [''],
        self::NetworkInfo     => [''],
        self::MdioCommand     => ["\x00\x12\x00\x00\x00", "\x00\x12\x02\x00\x00", "\x00\x12\x04\x00\x00", "\x01\x18\x00\x00\x00"]
    ];
}

/**
 * Umwandlung von MAC-Adressen zwischen Text und Bytes.
 */
final class Mac
{
    /**
     * @param string $Mac MAC als Text, mit `:` oder `-` oder ohne Trenner
     *
     * @return string sechs Bytes
     *
     * @throws \InvalidArgumentException bei ungültiger Adresse
     */
    public static function ToBinary(string $Mac): string
    {
        $Hex = str_replace([':', '-'], '', $Mac);
        if ((strlen($Hex) != 12) || !ctype_xdigit($Hex)) {
            throw new \InvalidArgumentException('Invalid MAC address');
        }
        return (string) hex2bin($Hex);
    }

    /**
     * @param string $Binary sechs Bytes
     *
     * @return string MAC in der Form `AA:BB:CC:DD:EE:FF`
     */
    public static function ToString(string $Binary): string
    {
        return strtoupper(implode(':', str_split(bin2hex($Binary), 2)));
    }
}

/**
 * Eine empfangene Verwaltungsnachricht nach dem Zerlegen des Kopfes.
 */
final class Message
{
    /**
     * @param string $Destination Ziel-MAC als Text
     * @param string $Source      Quell-MAC als Text, bei Antworten die MAC des Adapters
     * @param int    $Version     Version der Verwaltungsnachricht (MMV)
     * @param int    $Type        Nachrichtentyp einschließlich der beiden Bits für die Art
     * @param string $Payload     Nutzlast als Bytes, bei Herstellernachrichten ohne die Herstellerkennung
     */
    public function __construct(
        public readonly string $Destination,
        public readonly string $Source,
        public readonly int $Version,
        public readonly int $Type,
        public readonly string $Payload
    ) {
    }

    /** Nachrichtentyp ohne die Art, z. B. MMType::NetworkInfo. */
    public function BaseType(): int
    {
        return $this->Type & ~MMType::ModeMask;
    }

    /** Art der Nachricht, z. B. MMType::Confirm. */
    public function Mode(): int
    {
        return $this->Type & MMType::ModeMask;
    }
}

/**
 * Antwort auf VS_SW_VER.
 */
final class SoftwareVersion
{
    /**
     * @param int      $Status      0 = fehlerfrei
     * @param int      $DeviceClass Geräteklasse laut Firmware
     * @param string   $Firmware    Versionstext der Firmware
     * @param int|null $Ident       Chip-Kennung, `null` wenn die Antwort sie nicht enthält
     * @param string   $Chip        Name des Chips, leer wenn unbekannt
     */
    public function __construct(
        public readonly int $Status,
        public readonly int $DeviceClass,
        public readonly string $Firmware,
        public readonly ?int $Ident,
        public readonly string $Chip
    ) {
    }
}

/**
 * Eine Gegenstelle aus VS_NW_INFO.
 */
final class Station
{
    /**
     * @param string $Mac        MAC der Gegenstelle
     * @param int    $TEI        Kennung der Gegenstelle im Netz
     * @param string $BridgedMac Erste MAC, die hinter der Gegenstelle erreichbar ist
     * @param int    $TxRate     Mittlere Senderate zur Gegenstelle in Mbit/s
     * @param int    $RxRate     Mittlere Empfangsrate von der Gegenstelle in Mbit/s
     */
    public function __construct(
        public readonly string $Mac,
        public readonly int $TEI,
        public readonly string $BridgedMac,
        public readonly int $TxRate,
        public readonly int $RxRate
    ) {
    }

    /**
     * Rechnet eine Rate des Adapters in den Wert um, den die Herstellersoftware (tpPLC) und die FritzBox anzeigen.
     * Gemessen am 28.12.2026 an sechs gleichzeitig mitgeschnittenen Werten: Rate mal 21/16, abgerundet.
     * 16/21 ist die Coderate der Fehlerkorrektur, der Adapter meldet demnach die Rate nach deren Abzug.
     */
    public static function GrossRate(int $Rate): int
    {
        return intdiv($Rate * 21, 16);
    }
}

/**
 * Zustand eines LAN-Ports aus VS_MDIO_COMMAND (Statusregister des eingebauten Switches).
 */
final class PortStatus
{
    /**
     * @param int  $Port       Nummer des LAN-Ports, 1 bis 3
     * @param bool $Link       Verbindung vorhanden
     * @param int  $Speed      Geschwindigkeit in Mbit/s (10, 100, 1000), 0 ohne Verbindung
     * @param bool $FullDuplex Vollduplex
     * @param int  $Raw        Rohwert des Registers
     */
    public function __construct(
        public readonly int $Port,
        public readonly bool $Link,
        public readonly int $Speed,
        public readonly bool $FullDuplex,
        public readonly int $Raw
    ) {
    }
}

/**
 * Ein Powerline-Netz (AVLN) aus VS_NW_INFO, aus Sicht des antwortenden Adapters.
 */
final class Network
{
    public const RoleStation = 0;
    public const RoleProxyCoordinator = 1;
    public const RoleCoordinator = 2;

    /**
     * @param string    $NetworkID      Kennung des Netzes (NID) als Hex-Text
     * @param int       $ShortNetworkID Kurzkennung des Netzes (SNID)
     * @param int       $TEI            Kennung des antwortenden Adapters im Netz
     * @param int       $Role           Rolle des antwortenden Adapters, siehe Role-Konstanten
     * @param string    $CoordinatorMac MAC des Koordinators (CCo)
     * @param int       $CoordinatorTEI Kennung des Koordinators
     * @param Station[] $Stations       Gegenstellen
     */
    public function __construct(
        public readonly string $NetworkID,
        public readonly int $ShortNetworkID,
        public readonly int $TEI,
        public readonly int $Role,
        public readonly string $CoordinatorMac,
        public readonly int $CoordinatorTEI,
        public readonly array $Stations
    ) {
    }
}

/**
 * Chip-Kennungen aus VS_SW_VER (plc/chipset.c, Felder STRAP bzw. IDENT).
 */
class Chip
{
    public const Names = [
        0x00000042 => 'INT6000',
        0x00006300 => 'INT6300',
        0x00007400 => 'AR7400',
        0x001B587C => 'QCA7005',
        0x001B589C => 'QCA7000',
        0x001B58AC => 'QCA7006AQ',
        0x001B58BC => 'QCA6411',
        0x001B58DC => 'QCA7000',
        0x001B58EC => 'QCA6410',
        0x001CFC00 => 'QCA7420',
        0x001CFCFC => 'QCA7420',
        0x001D4C00 => 'QCA7500',
        0x001D4C0F => 'QCA7500',
        0x0E001D1A => 'QCA7451',
        0x0F001D1A => 'QCA7450'
    ];
}

/**
 * Erzeugt Anfragen. Es gibt keinen Weg, eine Nachricht außerhalb von MMType::Allowed zu erzeugen.
 */
final class Encoder
{
    /**
     * Erzeugt eine Anfrage als vollständiges Ethernet-Paket ohne Prüfsumme
     * (mme/EthernetHeader.c, mme/QualcommHeader.c, mme/QualcommHeader1.c).
     *
     * @param string $Destination Ziel-MAC als Text
     * @param string $Source      Quell-MAC als Text
     * @param int    $Type        Nachrichtentyp aus MMType::Allowed
     * @param int    $Version     Version der Verwaltungsnachricht (MMV), 0 oder 1
     * @param string $Payload     Nutzlast, muss in MMType::AllowedPayloads stehen
     *
     * @return string Bytes des Pakets, auf 60 Byte aufgefüllt
     *
     * @throws \InvalidArgumentException wenn Typ, Version oder Nutzlast nicht erlaubt sind
     */
    public static function Request(string $Destination, string $Source, int $Type, int $Version = 0, string $Payload = ''): string
    {
        if (!isset(MMType::Allowed[$Type]) || !in_array($Version, MMType::Allowed[$Type], true)) {
            throw new \InvalidArgumentException(sprintf('Message type 0x%04X with version %d is not allowed', $Type, $Version));
        }
        if (!in_array($Payload, MMType::AllowedPayloads[$Type] ?? [], true)) {
            throw new \InvalidArgumentException(sprintf('Payload is not allowed for message type 0x%04X', $Type));
        }
        $Frame = Mac::ToBinary($Destination) . Mac::ToBinary($Source) . pack('n', Ethernet::EtherType);
        $Frame .= chr($Version) . pack('v', $Type | MMType::Request);
        if ($Version == 1) {
            // Felder der Fragmentierung (FMSN, FMID), bei Anfragen immer 0
            $Frame .= "\x00\x00";
        }
        $Frame .= Ethernet::VendorOUI . $Payload;
        return str_pad($Frame, Ethernet::MinLength, "\x00");
    }

    /**
     * VS_MDIO_COMMAND.REQ zum Lesen des Statusregisters eines LAN-Ports (plc/plcmdio16.c).
     *
     * Nutzlast: Operation (1, 0 = Lesen), PHY (1), Register (1), Daten (2).
     * Direkt davor muss Encoder::PortPageRequest gesendet werden, sonst liefert der Switch 0.
     *
     * @param int $Port Nummer des LAN-Ports, 1 bis 3
     *
     * @throws \InvalidArgumentException bei anderer Portnummer
     */
    public static function PortStatusRequest(string $Destination, string $Source, int $Port): string
    {
        if (($Port < 1) || ($Port > 3)) {
            throw new \InvalidArgumentException('Invalid port');
        }
        return self::Request($Destination, $Source, MMType::MdioCommand, 0, MMType::AllowedPayloads[MMType::MdioCommand][$Port - 1]);
    }

    /**
     * VS_MDIO_COMMAND.REQ zur Wahl der Registerseite 0 des Switches (Schreibzugriff mit festen Werten).
     * Wird vor jedem Encoder::PortStatusRequest gesendet, wie es auch die Herstellersoftware tut.
     */
    public static function PortPageRequest(string $Destination, string $Source): string
    {
        return self::Request($Destination, $Source, MMType::MdioCommand, 0, MMType::AllowedPayloads[MMType::MdioCommand][3]);
    }

    /**
     * VS_SW_VER.REQ (plc/VersionInfo1.c, plc/LocalDevices.c).
     * An Ethernet::LocalCast gesendet antwortet der Adapter am eigenen Kabel.
     */
    public static function SoftwareVersionRequest(string $Destination, string $Source): string
    {
        return self::Request($Destination, $Source, MMType::SoftwareVersion, 0);
    }

    /**
     * VS_NW_INFO.REQ (plc/NetInfo1.c mit Version 0, plc/NetInfo2.c mit Version 1).
     * Chips ab AR7400 nutzen Version 1.
     */
    public static function NetworkInfoRequest(string $Destination, string $Source, int $Version = 1): string
    {
        return self::Request($Destination, $Source, MMType::NetworkInfo, $Version);
    }
}

/**
 * Wertet empfangene Pakete aus. Alle Funktionen liefern `null`, wenn das Paket
 * nicht passt oder zu kurz ist, und lesen nie über das Ende der Daten hinaus.
 */
final class Decoder
{
    /**
     * Zerlegt den Kopf eines Ethernet-Pakets (mme/mme.h, mme/UnwantedMessage.c).
     *
     * @param string $Frame Bytes des Pakets ab der Ziel-MAC, ohne Prüfsumme
     */
    public static function Decode(string $Frame): ?Message
    {
        $Offset = Ethernet::HeaderLength;
        if (strlen($Frame) < $Offset + 3) {
            return null;
        }
        if (unpack('n', $Frame, 12)[1] != Ethernet::EtherType) {
            return null;
        }
        $Version = ord($Frame[$Offset]);
        if ($Version > 1) {
            return null;
        }
        $Type = unpack('v', $Frame, $Offset + 1)[1];
        $Offset += 3;
        if ($Version == 1) {
            // FMSN und FMID
            $Offset += 2;
        }
        $BaseType = $Type & ~MMType::ModeMask;
        if (($BaseType >= MMType::VendorMin) && ($BaseType <= MMType::VendorMax)) {
            if (substr($Frame, $Offset, 3) !== Ethernet::VendorOUI) {
                return null;
            }
            $Offset += 3;
        }
        if (strlen($Frame) < $Offset) {
            return null;
        }
        return new Message(
            Mac::ToString(substr($Frame, 0, 6)),
            Mac::ToString(substr($Frame, 6, 6)),
            $Version,
            $Type,
            substr($Frame, $Offset)
        );
    }

    /**
     * VS_SW_VER.CNF (plc/VersionInfo1.c, plc/chipset.c).
     *
     * Nutzlast: Status (1), Geräteklasse (1), Länge des Versionstexts (1), Versionstext.
     * 64 Byte nach Beginn des Versionstexts folgen ein reserviertes Byte und die Chip-Kennung (4, Little Endian).
     */
    public static function SoftwareVersion(Message $Message): ?SoftwareVersion
    {
        if ($Message->Type != (MMType::SoftwareVersion | MMType::Confirm)) {
            return null;
        }
        $Payload = $Message->Payload;
        if (strlen($Payload) < 3) {
            return null;
        }
        $Text = substr($Payload, 3, ord($Payload[2]));
        $End = strpos($Text, "\x00");
        if ($End !== false) {
            $Text = substr($Text, 0, $End);
        }
        // Nur druckbare Zeichen übernehmen, der Text geht später als UTF-8 an Symcon
        $Firmware = (string) preg_replace('/[^\x20-\x7E]/', '', $Text);
        $Ident = null;
        if (strlen($Payload) >= 72) {
            $Ident = unpack('V', $Payload, 68)[1];
        }
        $Chip = ($Ident === null) ? '' : (Chip::Names[$Ident] ?? '');
        // Neuere Chips (live: QCA7550) liefern keine Kennung, nennen den Chip aber im Versionstext (`MAC-QCA7550-…`)
        if (($Chip == '') && preg_match('/^MAC-([A-Z]+[0-9]+[A-Z]*)-/', $Firmware, $Match)) {
            $Chip = $Match[1];
        }
        return new SoftwareVersion(
            ord($Payload[0]),
            ord($Payload[1]),
            $Firmware,
            $Ident,
            $Chip
        );
    }

    /**
     * VS_MDIO_COMMAND.CNF auf eine Anfrage aus Encoder::PortStatusRequest (plc/plcmdio16.c).
     *
     * Nutzlast: Status (1), Daten (2, Little Endian), PHY (1), Register (1).
     * Daten: Bits 0–1 Geschwindigkeit (0 = 10, 1 = 100, 2 = 1000 Mbit/s), Bit 6 Vollduplex, Bit 8 Verbindung.
     * Belegt am 28.12.2026 gegen die Anzeige der Herstellersoftware (0x13CE = 1000, 0x13CD = 100, 0x1280 = getrennt).
     */
    public static function PortStatus(Message $Message): ?PortStatus
    {
        if ($Message->Type != (MMType::MdioCommand | MMType::Confirm)) {
            return null;
        }
        $Payload = $Message->Payload;
        if ((strlen($Payload) < 5) || (ord($Payload[0]) != 0)) {
            return null;
        }
        $Register = ord($Payload[4]);
        if ((ord($Payload[3]) != 0x12) || !in_array($Register, [0, 2, 4], true)) {
            return null;
        }
        $Raw = unpack('v', $Payload, 1)[1];
        if ($Raw == 0) {
            // Live 28.12.2026: Ohne vorherige Seitenwahl liefert der Switch 0. Ein Port ohne Verbindung liefert 0x1280.
            return null;
        }
        $Link = ($Raw & (1 << 8)) != 0;
        return new PortStatus(
            intdiv($Register, 2) + 1,
            $Link,
            $Link ? ([10, 100, 1000][$Raw & 3] ?? 0) : 0,
            ($Raw & (1 << 6)) != 0,
            $Raw
        );
    }

    /**
     * VS_NW_INFO.CNF (Version 0: plc/NetInfo1.c, plc/Topology1.c; Version 1: plc/NetInfo2.c, plc/Topology2.c).
     *
     * @return Network[]|null Netze des antwortenden Adapters, leer wenn er keinem Netz angehört
     */
    public static function NetworkInfo(Message $Message): ?array
    {
        if ($Message->Type != (MMType::NetworkInfo | MMType::Confirm)) {
            return null;
        }
        return ($Message->Version == 1) ? self::NetworkInfo2($Message->Payload) : self::NetworkInfo1($Message->Payload);
    }

    /**
     * Format der älteren Chips mit Raten in einem Byte.
     *
     * Nutzlast: Zahl der Netze (1), je Netz 18 Byte: NID (7), SNID (1), TEI (1), Rolle (1),
     * MAC des Koordinators (6), TEI des Koordinators (1), Zahl der Gegenstellen (1).
     * Je Gegenstelle 15 Byte: MAC (6), TEI (1), erste MAC dahinter (6), Senderate (1), Empfangsrate (1).
     *
     * @return Network[]|null
     */
    private static function NetworkInfo1(string $Payload): ?array
    {
        if (strlen($Payload) < 1) {
            return null;
        }
        $Count = ord($Payload[0]);
        $Offset = 1;
        $Networks = [];
        while ($Count-- > 0) {
            if (strlen($Payload) < $Offset + 18) {
                return null;
            }
            $NumStations = ord($Payload[$Offset + 17]);
            $Head = $Offset;
            $Offset += 18;
            $Stations = [];
            while ($NumStations-- > 0) {
                if (strlen($Payload) < $Offset + 15) {
                    return null;
                }
                $Stations[] = new Station(
                    Mac::ToString(substr($Payload, $Offset, 6)),
                    ord($Payload[$Offset + 6]),
                    Mac::ToString(substr($Payload, $Offset + 7, 6)),
                    ord($Payload[$Offset + 13]),
                    ord($Payload[$Offset + 14])
                );
                $Offset += 15;
            }
            $Networks[] = new Network(
                strtoupper(bin2hex(substr($Payload, $Head, 7))),
                ord($Payload[$Head + 7]),
                ord($Payload[$Head + 8]),
                ord($Payload[$Head + 9]),
                Mac::ToString(substr($Payload, $Head + 10, 6)),
                ord($Payload[$Head + 16]),
                $Stations
            );
        }
        return $Networks;
    }

    /**
     * Format der Chips ab AR7400 mit Raten in zwei Byte (Little Endian).
     *
     * Nutzlast: Unterversion (1), reserviert (1), Länge der Daten (2), dann die Daten:
     * reserviert (1), Zahl der Netze (1), je Netz 32 Byte: NID (7), reserviert (2), SNID (1), TEI (1),
     * reserviert (4), Rolle (1), MAC des Koordinators (6), TEI des Koordinators (1), reserviert (3),
     * Zahl der Gegenstellen (1), reserviert (5).
     * Je Gegenstelle 24 Byte: MAC (6), TEI (1), reserviert (3), erste MAC dahinter (6), Senderate (2),
     * Kopplung (1), reserviert (1), Empfangsrate (2), reserviert (2).
     *
     * @return Network[]|null
     */
    private static function NetworkInfo2(string $Payload): ?array
    {
        if (strlen($Payload) < 6) {
            return null;
        }
        $Count = ord($Payload[5]);
        $Offset = 6;
        $Networks = [];
        while ($Count-- > 0) {
            if (strlen($Payload) < $Offset + 32) {
                return null;
            }
            $NumStations = ord($Payload[$Offset + 26]);
            $Head = $Offset;
            $Offset += 32;
            $Stations = [];
            while ($NumStations-- > 0) {
                if (strlen($Payload) < $Offset + 24) {
                    return null;
                }
                $Stations[] = new Station(
                    Mac::ToString(substr($Payload, $Offset, 6)),
                    ord($Payload[$Offset + 6]),
                    Mac::ToString(substr($Payload, $Offset + 10, 6)),
                    unpack('v', $Payload, $Offset + 16)[1],
                    unpack('v', $Payload, $Offset + 20)[1]
                );
                $Offset += 24;
            }
            $Networks[] = new Network(
                strtoupper(bin2hex(substr($Payload, $Head, 7))),
                ord($Payload[$Head + 9]),
                ord($Payload[$Head + 10]),
                ord($Payload[$Head + 15]),
                Mac::ToString(substr($Payload, $Head + 16, 6)),
                ord($Payload[$Head + 22]),
                $Stations
            );
        }
        return $Networks;
    }
}
