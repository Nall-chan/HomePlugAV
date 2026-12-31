<?php

declare(strict_types=1);

/**
 * @package       HomePlugAV
 * @file          HomePlugAVModule.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.00
 *
 * Gemeinsame Konstanten und Bausteine der Module.
 */

namespace HomePlugAV;

include_once __DIR__ . '/HomePlugAVClient.php';

/**
 * GUIDs der Module und des Datenflusses.
 */
class GUID
{
    public const IO = '{4C148ED6-4B97-E9A4-748D-3BCC67FFF0B2}';
    public const Plug = '{DB2122C9-67C1-48BF-4EE7-529FB3179D67}';
    public const Network = '{2C15D493-83E2-C6BD-A1A3-3EE3F2FBCE36}';
    public const Configurator = '{F6A0D3C6-1D32-7D0B-DADB-765CB2C1A86B}';
    /** Datenfluss von den Kindern zur IO-Instanz (Anfrage nach dem letzten Abbild). */
    public const SendToIO = '{3034F536-363A-D642-3FAC-245932F54A21}';
    /** Datenfluss von der IO-Instanz zu den Kindern (Abbild nach jeder Abfrage). */
    public const SendToChildren = '{F44372CD-79A3-3BEB-56FD-AD771D3D5C1D}';
}

/**
 * Anfragen der Kinder an die IO-Instanz. Die Kinder lösen nie selbst ein Paket aus.
 */
class Command
{
    public const Field = 'Command';
    /** Letztes Abbild liefern, ohne etwas zu senden. */
    public const Snapshot = 'Snapshot';
    /** Felder der Anfrage: MAC und InstanzID, mit denen sich eine Plug-Instanz bei der IO-Instanz anmeldet. */
    public const Mac = 'Mac';
    public const Instance = 'Instance';
    /** Feld der Antwort mit einer Fehlermeldung (bereits übersetzt). */
    public const Error = 'Error';
}

/**
 * Eigenschaften, Timer und Aktionen der IO-Instanz.
 */
class IOProperty
{
    /** MAC der Schnittstelle. Namen wie `eth0` können nach einem Neustart zu einer anderen Karte gehören. */
    public const NetworkInterface = 'Interface';
    public const Timeout = 'Timeout';
    public const DefaultTimeout = 500;
    public const Interval = 'Interval';
    /** Kleinster Abstand zwischen zwei Abfragen in Sekunden. */
    public const MinInterval = 60;
    public const Ports = 'Ports';
    public const PortInterval = 'PortInterval';
    public const DefaultPortInterval = 300;
    /** Timer und Aktion der zyklischen Abfrage. */
    public const Scan = 'Scan';
    /** Abfragen ohne einen einzigen Adapter in Folge, ab denen die Instanz einen Fehler meldet. */
    public const FailLimit = 2;
}

/**
 * Statuswerte der IO-Instanz.
 */
class IOStatus
{
    /** StandBy einer Replikation. */
    public const Standby = 106;
    public const NotSupported = 201;
    public const InterfaceMissing = 202;
    public const OpenFailed = 203;
    public const NpcapMissing = 204;
    public const HelperFailed = 205;
    public const NoAnswer = 206;
}

/**
 * Eigenschaften und Aktionen der Plug-Instanz.
 */
class PlugProperty
{
    public const Mac = 'MAC';
    public const RawRates = 'RawRates';
    public const PortVariables = 'PortVariables';
    /** Attribut: MACs der Gegenstellen, für die es Variablen gibt (JSON-Liste). */
    public const Peers = 'Peers';
    /** Einmaliger Timer und Aktion: letztes Abbild von der IO-Instanz holen. */
    public const Load = 'Load';
    /** Abfragen ohne Antwort in Folge, ab denen der Adapter als nicht erreichbar gilt. */
    public const FailLimit = 2;
    public const StatusInvalidMac = 201;
}

/**
 * Eigenschaften der Netzwerk-Instanz.
 */
class NetworkProperty
{
    public const NetworkID = 'NetworkID';
    public const Load = 'Load';
}

/**
 * Darstellungen (GUIDs und vollständige Einträge laut SDK-Doku).
 */
class Presentation
{
    public const ValuePresentation = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
    public const DateTime = '{497C4845-27FA-6E4F-AE37-5D951D3BDBF9}';

    public const Green = 0x19D400;
    public const Red = 0xF54F43;

    public const Interval = [
        'IntervalMinValue'   => 0,
        'IntervalMaxValue'   => 0,
        'ConstantActive'     => false,
        'ConstantValue'      => '',
        'ConversionFactor'   => 1,
        'ColorActive'        => false,
        'ColorValue'         => -1,
        'DigitsActive'       => false,
        'DigitsValue'        => 0,
        'IconActive'         => false,
        'IconValue'          => '',
        'PrefixActive'       => false,
        'PrefixValue'        => '',
        'SuffixActive'       => false,
        'SuffixValue'        => ''
    ];

    public const Option = [
        'Caption'     => '',
        'IconActive'  => false,
        'IconValue'   => '',
        'ColorActive' => false,
        'ColorValue'  => -1
    ];

    /** Parameter der Darstellung mit Text. */
    public const TextParameters = ['PREFIX', 'SUFFIX'];
    /** Felder mit Text je Liste. */
    public const ListFields = [
        'OPTIONS'   => ['Caption'],
        'INTERVALS' => ['ConstantValue', 'PrefixValue', 'SuffixValue']
    ];
}

/**
 * Statusvariablen der Geräte-Instanz. Idents mit %s tragen die MAC der Gegenstelle ohne Trenner,
 * Idents mit %d die Nummer des LAN-Ports.
 */
class Variables
{
    public const Type = 'Type';
    public const Name = 'Name';
    public const Position = 'Position';
    public const Presentation = 'Presentation';

    public const Reachable = 'Reachable';
    public const LastResponse = 'LastResponse';
    public const Firmware = 'Firmware';
    public const Chip = 'Chip';
    public const Role = 'Role';
    public const Stations = 'Stations';
    public const TxRate = 'Tx%s';
    public const RxRate = 'Rx%s';
    public const TxRateRaw = 'TxRaw%s';
    public const RxRateRaw = 'RxRaw%s';
    public const PortLink = 'Port%dLink';
    public const Coordinator = 'Coordinator';
    public const Adapters = 'Adapters';
    public const LowestRate = 'LowestRate';

    /** Idents der Raten, die auf 0 gehen, wenn die Gegenstelle fehlt. */
    public const RateTemplates = [self::TxRate, self::RxRate, self::TxRateRaw, self::RxRateRaw];
    /** Idents der Rohwerte, die es nur mit der Eigenschaft RawRates gibt. */
    public const RawTemplates = [self::TxRateRaw, self::RxRateRaw];

    public const Definitions = [
        self::Reachable => [
            self::Type         => VARIABLETYPE_BOOLEAN,
            self::Name         => 'Reachable',
            self::Position     => 1,
            self::Presentation => [
                'PRESENTATION' => Presentation::ValuePresentation,
                'ICON'         => 'circle-check',
                'OPTIONS'      => [
                    [...Presentation::Option, 'Value' => false, 'Caption' => 'Not reachable', 'ColorActive' => true, 'ColorValue' => Presentation::Red],
                    [...Presentation::Option, 'Value' => true, 'Caption' => 'Reachable']
                ]
            ]
        ],
        self::LastResponse => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Last response',
            self::Position     => 2,
            self::Presentation => ['PRESENTATION' => Presentation::DateTime, 'DATE' => 1, 'MONTH_TEXT' => false, 'DAY_OF_THE_WEEK' => false, 'TIME' => 2]
        ],
        self::Role => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Role in the network',
            self::Position     => 3,
            self::Presentation => [
                'PRESENTATION'     => Presentation::ValuePresentation,
                'ICON'             => 'sitemap',
                'INTERVALS_ACTIVE' => true,
                'INTERVALS'        => [
                    [...Presentation::Interval, 'IntervalMinValue' => -1, 'IntervalMaxValue' => -1, 'ConstantActive' => true, 'ConstantValue' => 'No network'],
                    [...Presentation::Interval, 'IntervalMinValue' => 0, 'IntervalMaxValue' => 0, 'ConstantActive' => true, 'ConstantValue' => 'Station'],
                    [...Presentation::Interval, 'IntervalMinValue' => 1, 'IntervalMaxValue' => 1, 'ConstantActive' => true, 'ConstantValue' => 'Proxy coordinator'],
                    [...Presentation::Interval, 'IntervalMinValue' => 2, 'IntervalMaxValue' => 2, 'ConstantActive' => true, 'ConstantValue' => 'Coordinator']
                ]
            ]
        ],
        self::Stations => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Number of remote stations',
            self::Position     => 4,
            self::Presentation => ['PRESENTATION' => Presentation::ValuePresentation, 'ICON' => 'network-wired']
        ],
        self::Firmware => [
            self::Type         => VARIABLETYPE_STRING,
            self::Name         => 'Firmware',
            self::Position     => 5,
            self::Presentation => ['PRESENTATION' => Presentation::ValuePresentation, 'ICON' => 'microchip']
        ],
        self::Chip => [
            self::Type         => VARIABLETYPE_STRING,
            self::Name         => 'Chip',
            self::Position     => 6,
            self::Presentation => ['PRESENTATION' => Presentation::ValuePresentation, 'ICON' => 'microchip']
        ],
        self::TxRate => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Transmit rate to %s',
            self::Position     => 20,
            self::Presentation => self::Rate
        ],
        self::RxRate => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Receive rate from %s',
            self::Position     => 21,
            self::Presentation => self::Rate
        ],
        self::TxRateRaw => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Transmit rate to %s (raw value)',
            self::Position     => 22,
            self::Presentation => self::Rate
        ],
        self::RxRateRaw => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Receive rate from %s (raw value)',
            self::Position     => 23,
            self::Presentation => self::Rate
        ],
        self::Coordinator => [
            self::Type         => VARIABLETYPE_STRING,
            self::Name         => 'Coordinator',
            self::Position     => 1,
            self::Presentation => ['PRESENTATION' => Presentation::ValuePresentation, 'ICON' => 'sitemap']
        ],
        self::Adapters => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Number of adapters',
            self::Position     => 2,
            self::Presentation => ['PRESENTATION' => Presentation::ValuePresentation, 'ICON' => 'network-wired']
        ],
        self::LowestRate => [
            self::Type         => VARIABLETYPE_INTEGER,
            self::Name         => 'Lowest rate',
            self::Position     => 3,
            self::Presentation => self::Rate
        ],
        self::PortLink => [
            self::Type         => VARIABLETYPE_BOOLEAN,
            self::Name         => 'LAN %d link',
            self::Position     => 100,
            self::Presentation => [
                'PRESENTATION' => Presentation::ValuePresentation,
                'ICON'         => 'ethernet',
                'OPTIONS'      => [
                    [...Presentation::Option, 'Value' => false, 'Caption' => 'No link'],
                    [...Presentation::Option, 'Value' => true, 'Caption' => 'Connected']
                ]
            ]
        ]
    ];

    /** Variablen, die jede Plug-Instanz hat. */
    public const Fixed = [self::Reachable, self::LastResponse, self::Role, self::Stations, self::Firmware, self::Chip];
    /** Variablen der Netzwerk-Instanz. */
    public const NetworkFixed = [self::Coordinator, self::Adapters, self::LowestRate];

    private const Rate = ['PRESENTATION' => Presentation::ValuePresentation, 'ICON' => 'gauge', 'SUFFIX' => ' Mbit/s'];
}

/**
 * Felder des Abbilds, das die IO-Instanz nach jeder Abfrage an die Kinder sendet.
 */
class Snapshot
{
    public const Time = 'Time';
    public const Adapters = 'Adapters';
    /** Angemeldete Plug-Instanzen: MAC => InstanzID (ergänzt die IO-Instanz). */
    public const Instances = 'Instances';

    public const Mac = 'Mac';
    /** Adapter hängt am selben Kabel wie das Symcon-System. */
    public const Local = 'Local';
    public const Reachable = 'Reachable';
    public const NetworkVersion = 'NetworkVersion';
    public const NetworkID = 'NetworkID';
    public const Role = 'Role';
    public const Coordinator = 'Coordinator';
    public const Stations = 'Stations';
    public const Firmware = 'Firmware';
    public const Chip = 'Chip';
    public const VersionTime = 'VersionTime';
    public const Ports = 'Ports';
    public const PortsTime = 'PortsTime';

    /** Felder, die zwischen zwei Abfragen gemerkt werden. */
    public const Cached = [self::NetworkVersion, self::Firmware, self::Chip, self::VersionTime, self::Ports, self::PortsTime];
}

/**
 * Eine vollständige Abfrage aller Adapter, ohne Abhängigkeit zu Symcon.
 */
final class Scanner
{
    /** Abstand, in dem die Firmware entfernter Adapter erneut gelesen wird, in Sekunden. */
    public const VersionInterval = 3600;
    /** Obergrenze der Adapter je Abfrage. */
    public const MaxAdapters = 32;

    /**
     * Sucht die Adapter am eigenen Kabel, fragt sie und alle von ihnen genannten Gegenstellen ab.
     * Jeder Adapter erhält je Durchlauf eine Anfrage nach Netz und Gegenstellen, die Firmware höchstens
     * stündlich und die LAN-Ports höchstens im Abstand $PortInterval.
     *
     * @param array $Cache        gemerkte Werte je MAC aus dem letzten Durchlauf (Snapshot::Cached)
     * @param int   $PortInterval Abstand der Port-Abfragen in Sekunden, 0 = Ports nicht abfragen
     *
     * @return array Abbild (Snapshot::Time, Snapshot::Adapters)
     *
     * @throws TransportException
     */
    public static function Run(Client $Client, array $Cache, int $PortInterval, int $Now): array
    {
        $Adapters = [];
        $Queue = [];
        foreach ($Client->Local() as $Mac => $Version) {
            $Queue[$Mac] = $Version;
        }
        while ((count($Queue) > 0) && (count($Adapters) < self::MaxAdapters)) {
            $Mac = (string) array_key_first($Queue);
            $Version = $Queue[$Mac];
            unset($Queue[$Mac]);
            $Entry = array_intersect_key($Cache[$Mac] ?? [], array_flip(Snapshot::Cached));
            $Entry[Snapshot::Mac] = $Mac;
            $Entry[Snapshot::Local] = $Version !== null;
            $Known = $Entry[Snapshot::NetworkVersion] ?? null;
            $Answer = $Client->Networks($Mac, is_int($Known) ? $Known : null);
            $Entry[Snapshot::Reachable] = $Answer !== null;
            if ($Answer === null) {
                // Ohne Antwort keine weiteren Pakete an diesen Adapter
                $Adapters[$Mac] = $Entry;
                continue;
            }
            $Entry[Snapshot::NetworkVersion] = $Answer[1];
            $Entry[Snapshot::NetworkID] = '';
            $Entry[Snapshot::Role] = -1;
            $Entry[Snapshot::Coordinator] = '';
            $Entry[Snapshot::Stations] = [];
            foreach ($Answer[0] as $Index => $Network) {
                if ($Index == 0) {
                    $Entry[Snapshot::NetworkID] = $Network->NetworkID;
                    $Entry[Snapshot::Role] = $Network->Role;
                    $Entry[Snapshot::Coordinator] = $Network->CoordinatorMac;
                }
                foreach ($Network->Stations as $Station) {
                    $Entry[Snapshot::Stations][] = [
                        'Mac'   => $Station->Mac,
                        'Tx'    => Station::GrossRate($Station->TxRate),
                        'Rx'    => Station::GrossRate($Station->RxRate),
                        'TxRaw' => $Station->TxRate,
                        'RxRaw' => $Station->RxRate
                    ];
                    if (!isset($Adapters[$Station->Mac]) && !array_key_exists($Station->Mac, $Queue) && ($Station->Mac !== $Mac)) {
                        $Queue[$Station->Mac] = null;
                    }
                }
            }
            if (($Version === null) && (!isset($Entry[Snapshot::Firmware]) || (($Now - ($Entry[Snapshot::VersionTime] ?? 0)) >= self::VersionInterval))) {
                $Version = $Client->Version($Mac);
            }
            if ($Version !== null) {
                $Entry[Snapshot::Firmware] = $Version->Firmware;
                $Entry[Snapshot::Chip] = $Version->Chip;
                $Entry[Snapshot::VersionTime] = $Now;
            }
            if (($PortInterval > 0) && (($Now - ($Entry[Snapshot::PortsTime] ?? 0)) >= $PortInterval)) {
                $Ports = [];
                foreach ($Entry[Snapshot::Ports] ?? [] as $Port) {
                    $Ports[$Port['Port']] = $Port;
                }
                foreach ($Client->Ports($Mac) as $Port => $Status) {
                    $Ports[$Port] = ['Port' => $Port, 'Link' => $Status->Link, 'Speed' => $Status->Speed, 'FullDuplex' => $Status->FullDuplex];
                }
                ksort($Ports);
                $Entry[Snapshot::Ports] = array_values($Ports);
                $Entry[Snapshot::PortsTime] = $Now;
            }
            if ($PortInterval <= 0) {
                unset($Entry[Snapshot::Ports], $Entry[Snapshot::PortsTime]);
            }
            $Adapters[$Mac] = $Entry;
        }
        return [Snapshot::Time => $Now, Snapshot::Adapters => array_values($Adapters)];
    }

    /**
     * Sucht einen Adapter im Abbild.
     */
    public static function Find(array $Snapshot, string $Mac): ?array
    {
        foreach ($Snapshot[Snapshot::Adapters] ?? [] as $Adapter) {
            if (($Adapter[Snapshot::Mac] ?? '') === $Mac) {
                return $Adapter;
            }
        }
        return null;
    }

    /**
     * MAC ohne Trenner für Idents.
     */
    public static function MacIdent(string $Mac): string
    {
        return strtoupper(bin2hex(Mac::ToBinary($Mac)));
    }

    /**
     * MAC in einheitlicher Schreibweise, leer bei ungültiger Eingabe.
     */
    public static function NormalizeMac(string $Mac): string
    {
        try {
            return Mac::ToString(Mac::ToBinary(trim($Mac)));
        } catch (\InvalidArgumentException $Exception) {
            return '';
        }
    }
}

/**
 * Gemeinsame Bausteine der Instanzen, die das Abbild der IO-Instanz empfangen.
 */
trait SnapshotReceiver
{
    /**
     * Holt das letzte Abbild von der IO-Instanz, ohne dass diese etwas sendet.
     *
     * @param string $Mac MAC der eigenen Plug-Instanz, meldet sie bei der IO-Instanz an
     *
     * @return array|null `null`, wenn die IO-Instanz nicht aktiv ist oder noch kein Abbild hat
     */
    protected function RequestSnapshot(string $Mac = ''): ?array
    {
        if (!$this->HasActiveParent()) {
            return null;
        }
        $Request = ['DataID' => GUID::SendToIO, Command::Field => Command::Snapshot];
        if ($Mac !== '') {
            $Request += [Command::Mac => $Mac, Command::Instance => $this->InstanceID];
        }
        $Answer = $this->SendDataToParent((string) json_encode($Request));
        $Snapshot = json_decode($Answer, true);
        if (!is_array($Snapshot) || (($Snapshot[Snapshot::Time] ?? 0) == 0)) {
            return null;
        }
        return $Snapshot;
    }

    /**
     * Merkt die angemeldeten Plug-Instanzen aus einem Abbild.
     */
    protected function RememberInstances(array $Snapshot): void
    {
        $Instances = $Snapshot[Snapshot::Instances] ?? [];
        $this->Instances = is_array($Instances) ? $Instances : [];
    }

    /**
     * Name der Plug-Instanz zu einer MAC, sonst die MAC. Nur für die Anzeige (Kachel, Name neuer Variablen).
     * Nie IPS_GetProperty auf andere Instanzen: Lesen sich zwei Instanzen gleichzeitig gegenseitig (z. B. beim
     * Öffnen mehrerer Kacheln), blockieren sie sich, bis Symcon nach 30 Sekunden abbricht.
     */
    protected function AdapterName(string $Mac): string
    {
        $Instances = $this->Instances;
        $InstanceId = (int) ((is_array($Instances) ? $Instances : [])[$Mac] ?? 0);
        return (($InstanceId > 0) && IPS_InstanceExists($InstanceId)) ? IPS_GetName($InstanceId) : $Mac;
    }
}

/**
 * Registrieren von Statusvariablen nach Variables::Definitions mit übersetzten Texten.
 */
trait DefinedVariables
{
    /**
     * Legt eine Variable nach ihrer Definition an bzw. aktualisiert ihre Standard-Darstellung.
     *
     * @param string          $Template     Schlüssel aus Variables::Definitions
     * @param string|int|null $Argument     Wert für den Platzhalter im Ident
     * @param string|int|null $NameArgument Wert für den Platzhalter im Namen (Standard: wie im Ident)
     * @param int             $Offset       Versatz der Position
     */
    protected function RegisterDefinedVariable(string $Template, string|int|null $Argument = null, string|int|null $NameArgument = null, int $Offset = 0): string
    {
        $Definition = Variables::Definitions[$Template];
        $Name = $this->Translate($Definition[Variables::Name]);
        $NameArgument ??= $Argument;
        if ($NameArgument !== null) {
            $Name = sprintf($Name, $NameArgument);
        }
        $Ident = ($Argument === null) ? $Template : sprintf($Template, $Argument);
        $Position = $Definition[Variables::Position] + $Offset;
        $Presentation = $this->TranslatePresentation($Definition[Variables::Presentation]);
        switch ($Definition[Variables::Type]) {
            case VARIABLETYPE_BOOLEAN:
                $this->RegisterVariableBoolean($Ident, $Name, $Presentation, $Position);
                break;
            case VARIABLETYPE_INTEGER:
                $this->RegisterVariableInteger($Ident, $Name, $Presentation, $Position);
                break;
            default:
                $this->RegisterVariableString($Ident, $Name, $Presentation, $Position);
        }
        return $Ident;
    }

    /**
     * Übersetzt die angezeigten Texte und kodiert die Listen als JSON.
     */
    private function TranslatePresentation(array $Presentation): array
    {
        foreach (Presentation::TextParameters as $Parameter) {
            if (is_string($Presentation[$Parameter] ?? null) && (trim($Presentation[$Parameter]) !== '')) {
                $Presentation[$Parameter] = $this->Translate($Presentation[$Parameter]);
            }
        }
        foreach (Presentation::ListFields as $List => $Fields) {
            if (!isset($Presentation[$List])) {
                continue;
            }
            // Lokale Kopie: Eine PHP-Referenz im Darstellungs-Array kann Symcon 9.1 nicht verarbeiten
            $Entries = $Presentation[$List];
            foreach ($Entries as &$Entry) {
                foreach ($Fields as $Field) {
                    if (is_string($Entry[$Field] ?? null) && ($Entry[$Field] !== '')) {
                        $Entry[$Field] = $this->Translate($Entry[$Field]);
                    }
                }
            }
            unset($Entry);
            $Presentation[$List] = json_encode($Entries);
        }
        return $Presentation;
    }
}
