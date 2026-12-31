<?php

declare(strict_types=1);

/**
 * @package       HomePlugAV
 * @file          HomePlugAVClient.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.00
 *
 * Sendewege (Rohsocket unter Linux, Hilfsprogramm unter Windows) und Ablauf der Abfragen. Ohne Abhängigkeit zu Symcon.
 * Der Ablauf (Client) arbeitet gegen die Schnittstelle Transport und ist damit ohne Netz testbar.
 */

namespace HomePlugAV;

include_once __DIR__ . '/HomePlugAV.php';

/**
 * Fehler des Sendewegs. Die Meldung ist ein englischer Text, den das Modul übersetzt.
 */
class TransportException extends \RuntimeException
{
    public const NotSupported = 'This system cannot send raw Ethernet packets.';
    public const InterfaceMissing = 'The network interface does not exist.';
    public const OpenFailed = 'The network interface could not be opened. On Linux the process needs the right CAP_NET_RAW.';
    public const NpcapMissing = 'Npcap is not installed on this system.';
    public const HelperFailed = 'The helper program could not be started or does not answer.';
    public const SendFailed = 'The packet could not be sent.';
}

/**
 * Ein Weg, Ethernet-Pakete mit EtherType 0x88E1 zu senden und Antworten einzusammeln.
 */
interface Transport
{
    /** MAC der eigenen Schnittstelle als Text, sie wird Quelle jeder Anfrage. */
    public function HostMac(): string;

    /**
     * Sendet ein Paket und sammelt passende Antworten.
     *
     * @param string   $Frame   Paket aus dem Encoder
     * @param callable $Accept  function (Message): bool, wählt die passenden Antworten
     * @param bool     $Single  true: nach der ersten passenden Antwort zurückkehren
     * @param int      $Timeout Wartezeit in Millisekunden
     *
     * @return Message[] passende Antworten
     *
     * @throws TransportException
     */
    public function Exchange(string $Frame, callable $Accept, bool $Single, int $Timeout): array;
}

/**
 * Rohsocket unter Linux (AF_PACKET, ab PHP 8.5). Der Prozess braucht das Recht CAP_NET_RAW.
 * Der Socket liefert nur Pakete mit EtherType 0x88E1, jeweils das ganze Paket ab der Ziel-MAC.
 * Live geprüft am 28.12.2026 mit Symcon 10.0 (PHP 8.5.14): Das Protokoll wird in normaler
 * Schreibweise übergeben, PHP dreht die Bytes selbst.
 */
final class RawSocket implements Transport
{
    private \Socket $Socket;
    private string $Mac;

    /**
     * @throws TransportException
     */
    public function __construct(string $Interface)
    {
        if (!self::IsSupported()) {
            throw new TransportException(TransportException::NotSupported);
        }
        $this->Mac = NetworkInterfaces::Mac($Interface);
        $Socket = @socket_create(constant('AF_PACKET'), SOCK_RAW, Ethernet::EtherType);
        if (($Socket === false) || !@socket_bind($Socket, $Interface)) {
            throw new TransportException(TransportException::OpenFailed);
        }
        socket_set_nonblock($Socket);
        $this->Socket = $Socket;
    }

    public function __destruct()
    {
        if (isset($this->Socket)) {
            socket_close($this->Socket);
        }
    }

    /**
     * Rohsockets gibt es nur, wenn die Sockets-Erweiterung AF_PACKET kennt (Linux, PHP 8.5 oder neuer).
     */
    public static function IsSupported(): bool
    {
        return function_exists('socket_create') && defined('AF_PACKET');
    }

    public function HostMac(): string
    {
        return $this->Mac;
    }

    public function Exchange(string $Frame, callable $Accept, bool $Single, int $Timeout): array
    {
        // Reste früherer Abfragen verwerfen
        $this->Read();
        if (@socket_send($this->Socket, $Frame, strlen($Frame), 0) === false) {
            throw new TransportException(TransportException::SendFailed);
        }
        $Result = [];
        $End = microtime(true) + ($Timeout / 1000);
        do {
            foreach ($this->Read() as $Received) {
                $Message = Decoder::Decode($Received);
                if (($Message !== null) && $Accept($Message)) {
                    $Result[] = $Message;
                    if ($Single) {
                        return $Result;
                    }
                }
            }
            usleep(2000);
        } while (microtime(true) < $End);
        return $Result;
    }

    /**
     * Liest alle anstehenden Pakete, ohne zu warten.
     *
     * @return string[]
     */
    private function Read(): array
    {
        $Frames = [];
        while (count($Frames) < 256) {
            $Buffer = '';
            $Length = @socket_recv($this->Socket, $Buffer, 1600, 0);
            if (($Length === false) || ($Length === 0) || !is_string($Buffer)) {
                break;
            }
            $Frames[] = $Buffer;
        }
        return $Frames;
    }
}

/**
 * Hilfsprogramm unter Windows (Quelltext im Ordner `.helper`), sendet und empfängt über Npcap.
 * Es läuft nur für die Dauer einer Abfrage und prüft jedes Paket gegen dieselbe Liste wie der Encoder.
 * Ablauf: Beim Start eine Zeile `READY` oder `ERROR <Kennwort>`, danach je Anfrage eine Zeile
 * `<Wartezeit> <Paket hex>` und als Antwort die Pakete (hex), abgeschlossen mit `.`.
 *
 * @symcon Hinweis für die Prüfung im Module Store, bitte als Ausnahme zulassen:
 * Die Library liefert das Programm `libs/bin/homeplugav-helper.exe` mit und startet es per `proc_open`.
 * - Grund: Die Adapter sprechen nur auf Ethernet-Ebene (EtherType 0x88E1, ohne IP). PHP kann unter Windows keine rohen
 *   Ethernet-Pakete senden, und Symcon bietet dafür keine IO-Instanz.
 * - Nur unter Windows. Unter Linux sendet PHP selbst (Klasse RawSocket), dort wird kein Programm gestartet.
 * - Der vollständige Quelltext liegt im Ordner `.helper` (Rust, ohne fremde Bibliotheken), gebaut mit `cargo build --release`.
 * - Es greift auf keine Dateien und keine Internetverbindung zu. Es lädt nur `wpcap.dll` des vom Nutzer installierten
 *   Treibers Npcap und sendet nur die Pakete seiner festen Liste (`.helper/src/frame.rs`).
 * - Es läuft ohne Shell und endet mit der Abfrage. Der einzige Parameter ist die Schnittstelle, die vorher gegen die
 *   Liste der vorhandenen Schnittstellen geprüft wird.
 */
final class HelperProcess implements Transport
{
    private const Errors = [
        'NPCAP'     => TransportException::NpcapMissing,
        'INTERFACE' => TransportException::InterfaceMissing,
        'OPEN'      => TransportException::OpenFailed,
        'SEND'      => TransportException::SendFailed
    ];

    /** @var resource */
    private $Process;
    /** @var resource[] */
    private array $Pipes = [];
    private string $Mac;

    /**
     * @throws TransportException
     */
    public function __construct(string $Interface)
    {
        if (!self::IsSupported()) {
            throw new TransportException(TransportException::NotSupported);
        }
        $this->Mac = NetworkInterfaces::Mac($Interface);
        $Process = @proc_open([self::File(), $Interface], [['pipe', 'r'], ['pipe', 'w'], ['file', 'NUL', 'w']], $this->Pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($Process)) {
            throw new TransportException(TransportException::HelperFailed);
        }
        $this->Process = $Process;
        $Line = $this->ReadLine();
        if ($Line !== 'READY') {
            throw new TransportException(TransportException::HelperFailed);
        }
    }

    public function __destruct()
    {
        // Mit dem Schließen der Eingabe beendet sich das Programm
        foreach ($this->Pipes as $Pipe) {
            fclose($Pipe);
        }
        if (isset($this->Process)) {
            proc_close($this->Process);
        }
    }

    public static function IsSupported(): bool
    {
        return (PHP_OS_FAMILY === 'Windows') && function_exists('proc_open') && is_file(self::File());
    }

    public function HostMac(): string
    {
        return $this->Mac;
    }

    public function Exchange(string $Frame, callable $Accept, bool $Single, int $Timeout): array
    {
        if (@fwrite($this->Pipes[0], $Timeout . ' ' . bin2hex($Frame) . "\n") === false) {
            throw new TransportException(TransportException::HelperFailed);
        }
        $Result = [];
        while (($Line = $this->ReadLine()) !== '.') {
            $Message = ctype_xdigit($Line) && (strlen($Line) % 2 == 0) ? Decoder::Decode((string) hex2bin($Line)) : null;
            if (($Message !== null) && $Accept($Message) && !($Single && (count($Result) > 0))) {
                $Result[] = $Message;
            }
        }
        return $Result;
    }

    private static function File(): string
    {
        return __DIR__ . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'homeplugav-helper.exe';
    }

    /**
     * Nächste Zeile des Programms. Es antwortet immer innerhalb der Wartezeit der Anfrage.
     *
     * @throws TransportException wenn es einen Fehler meldet oder beendet ist
     */
    private function ReadLine(): string
    {
        $Line = fgets($this->Pipes[1]);
        if ($Line === false) {
            throw new TransportException(TransportException::HelperFailed);
        }
        $Line = trim($Line);
        if (str_starts_with($Line, 'ERROR ')) {
            throw new TransportException(self::Errors[substr($Line, 6)] ?? TransportException::HelperFailed);
        }
        return $Line;
    }
}

/**
 * Netzwerkschnittstellen des Systems und der passende Sendeweg.
 */
final class NetworkInterfaces
{
    /**
     * Kann dieses System rohe Ethernet-Pakete senden?
     */
    public static function IsSupported(): bool
    {
        return RawSocket::IsSupported() || HelperProcess::IsSupported();
    }

    /**
     * Öffnet den Sendeweg über die Schnittstelle mit dieser MAC. Dabei wird noch nichts gesendet.
     *
     * @throws TransportException
     */
    public static function Open(string $Mac): Transport
    {
        $Interface = self::ByMac(self::All())[$Mac]['Key'] ?? throw new TransportException(TransportException::InterfaceMissing);
        return HelperProcess::IsSupported() ? new HelperProcess($Interface) : new RawSocket($Interface);
    }

    /**
     * MAC der Schnittstelle, die benutzt wird: die eingestellte, sonst die erste vorhandene. So geht es auch
     * auf einem anderen System mit denselben Einstellungen weiter.
     *
     * @param string                                          $Mac        eingestellte MAC
     * @param array<string, array{Key: string, Name: string}> $Interfaces Schnittstellen aus ByMac()
     *
     * @return string unverändert, wenn nichts eingestellt ist oder es keine Schnittstelle gibt
     */
    public static function Resolve(string $Mac, array $Interfaces): string
    {
        if (($Mac === '') || isset($Interfaces[$Mac])) {
            return $Mac;
        }
        return (string) (array_key_first($Interfaces) ?? $Mac);
    }

    /**
     * Fasst Schnittstellen mit gleicher MAC zusammen (z. B. `eth0` und das VLAN `eth0.10`).
     * Gesendet wird über die echte Netzwerkkarte, sonst über die erste Schnittstelle.
     *
     * @param array<string, array{Mac: string, Name: string, Physical: bool}> $Interfaces Schnittstellen aus All()
     *
     * @return array<string, array{Key: string, Name: string}> MAC => Schnittstelle, Name nennt alle Schnittstellen
     */
    public static function ByMac(array $Interfaces): array
    {
        $Result = [];
        $Physical = [];
        foreach ($Interfaces as $Key => $Info) {
            $Mac = $Info['Mac'];
            if (!isset($Result[$Mac])) {
                $Result[$Mac] = ['Key' => (string) $Key, 'Name' => $Info['Name']];
                $Physical[$Mac] = $Info['Physical'];
                continue;
            }
            $Result[$Mac]['Name'] .= ', ' . $Info['Name'];
            if ($Info['Physical'] && !$Physical[$Mac]) {
                $Result[$Mac]['Key'] = (string) $Key;
                $Physical[$Mac] = true;
            }
        }
        return $Result;
    }

    /**
     * Schnittstellen mit eigener MAC. Der Schlüssel ist unter Linux der Name (`eth0`), unter Windows die GUID.
     *
     * @return array<string, array{Mac: string, Name: string, Physical: bool}> Name ist der Text für die Anzeige,
     *                                                                         Physical: echte Netzwerkkarte (nur unter Linux erkennbar)
     */
    public static function All(): array
    {
        $Result = [];
        $List = function_exists('net_get_interfaces') ? @net_get_interfaces() : false;
        foreach (is_array($List) ? $List : [] as $Key => $Info) {
            $Key = (string) $Key;
            // Virtuelle Schnittstellen von Containern führen nicht zum Powerline-Adapter
            if (preg_match('/^(veth|br-|docker|virbr)/', $Key)) {
                continue;
            }
            $Mac = (string) ($Info['mac'] ?? '');
            if ($Mac === '') {
                // @symcon Hinweis für die Prüfung im Module Store, bitte als Ausnahme zulassen:
                // Hier wird unter Linux eine lokale Datei gelesen, nie geschrieben: `/sys/class/net/<Name>/address`.
                // Das ist keine Datei auf dem Datenträger, der Kernel stellt darüber die MAC der Netzwerkkarte bereit.
                // Grund: net_get_interfaces() liefert unter Linux keine MAC (geprüft mit PHP 8.5.14). Ohne sie fehlt den
                // Paketen die Absenderadresse, und die Adapter können nicht antworten.
                // <Name> stammt aus net_get_interfaces(), nicht aus einer Eingabe.
                // Weiter unten wird aus demselben Grund nur geprüft, ob es `/sys/class/net/<Name>/device` gibt: Das haben nur
                // echte Netzwerkkarten. Teilen sich mehrere Schnittstellen eine MAC (VLAN, Bridge), wird die echte benutzt.
                $File = '/sys/class/net/' . $Key . '/address';
                $Mac = @is_readable($File) ? trim((string) @file_get_contents($File)) : '';
            }
            $Mac = str_replace('-', ':', strtoupper($Mac));
            if (preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $Mac) && ($Mac !== Ethernet::NoAddress)) {
                // Nur ASCII übernehmen: Die Beschreibung des Treibers ist nicht sicher UTF-8
                $Name = trim((string) preg_replace('/[^\x20-\x7E]/', '', (string) ($Info['description'] ?? '')));
                $Physical = (PHP_OS_FAMILY === 'Linux') && @file_exists('/sys/class/net/' . $Key . '/device');
                $Result[$Key] = ['Mac' => $Mac, 'Name' => ($Name === '') ? $Key : $Name, 'Physical' => $Physical];
            }
        }
        ksort($Result);
        return $Result;
    }

    /**
     * MAC einer Schnittstelle.
     *
     * @throws TransportException wenn es die Schnittstelle nicht gibt
     */
    public static function Mac(string $Interface): string
    {
        return self::All()[$Interface]['Mac'] ?? throw new TransportException(TransportException::InterfaceMissing);
    }
}

/**
 * Ablauf der Abfragen. Gesendet wird ausschließlich, was der Encoder erzeugt.
 */
final class Client
{
    /** Wartezeit auf die Antworten der Suche am eigenen Kabel in Millisekunden. */
    public const DiscoverTimeout = 300;
    /** Versuche je LAN-Port (ein Zugriff anderer zwischen Seitenwahl und Lesen ergibt den Rohwert 0). */
    public const PortAttempts = 2;

    public function __construct(private Transport $Transport, private int $Timeout)
    {
    }

    /**
     * Sucht die Adapter am eigenen Kabel (VS_SW_VER an LocalCast).
     *
     * @return SoftwareVersion[] MAC => Version
     */
    public function Local(): array
    {
        $Host = $this->Transport->HostMac();
        $Frame = Encoder::SoftwareVersionRequest(Ethernet::LocalCast, $Host);
        $Accept = fn (Message $Message): bool => ($Message->Destination === $Host) && (Decoder::SoftwareVersion($Message) !== null);
        $Result = [];
        foreach ($this->Transport->Exchange($Frame, $Accept, false, self::DiscoverTimeout) as $Message) {
            $Result[$Message->Source] = Decoder::SoftwareVersion($Message);
        }
        return $Result;
    }

    /**
     * Firmware und Chip eines Adapters.
     */
    public function Version(string $Mac): ?SoftwareVersion
    {
        $Message = $this->Ask($Mac, Encoder::SoftwareVersionRequest($Mac, $this->Transport->HostMac()), MMType::SoftwareVersion);
        return ($Message === null) ? null : Decoder::SoftwareVersion($Message);
    }

    /**
     * Netze und Gegenstellen eines Adapters.
     *
     * @param int|null $Version Fassung der Nachricht (MMV), die der Adapter zuletzt beantwortet hat.
     *                          `null`: erst Fassung 1 versuchen (Chips ab AR7400), dann Fassung 0.
     *
     * @return array{0: Network[], 1: int}|null Netze und beantwortete Fassung, `null` ohne Antwort
     */
    public function Networks(string $Mac, ?int $Version = null): ?array
    {
        foreach (($Version === null) ? [1, 0] : [$Version] as $Try) {
            $Message = $this->Ask($Mac, Encoder::NetworkInfoRequest($Mac, $this->Transport->HostMac(), $Try), MMType::NetworkInfo);
            $Networks = ($Message === null) ? null : Decoder::NetworkInfo($Message);
            if ($Networks !== null) {
                return [$Networks, $Try];
            }
        }
        return null;
    }

    /**
     * Zustand der LAN-Ports. Vor jedem Lesezugriff wird die Registerseite des Switches gewählt.
     *
     * @return PortStatus[] Port => Zustand, Ports ohne gültige Antwort fehlen
     */
    public function Ports(string $Mac): array
    {
        $Host = $this->Transport->HostMac();
        $Result = [];
        for ($Port = 1; $Port <= 3; $Port++) {
            for ($Attempt = 0; $Attempt < self::PortAttempts; $Attempt++) {
                if ($this->Ask($Mac, Encoder::PortPageRequest($Mac, $Host), MMType::MdioCommand) === null) {
                    // Adapter antwortet nicht auf diese Nachricht: nicht weiter fragen
                    return $Result;
                }
                $Message = $this->Ask($Mac, Encoder::PortStatusRequest($Mac, $Host, $Port), MMType::MdioCommand);
                $Status = ($Message === null) ? null : Decoder::PortStatus($Message);
                if (($Status !== null) && ($Status->Port === $Port)) {
                    $Result[$Port] = $Status;
                    break;
                }
            }
        }
        return $Result;
    }

    /**
     * Sendet eine Anfrage an einen Adapter und liefert dessen Antwort desselben Typs.
     */
    private function Ask(string $Mac, string $Frame, int $Type): ?Message
    {
        $Host = $this->Transport->HostMac();
        $Mac = Mac::ToString(Mac::ToBinary($Mac));
        $Accept = fn (Message $Message): bool => ($Message->Destination === $Host) && ($Message->Source === $Mac) && ($Message->Type === ($Type | MMType::Confirm));
        $Result = $this->Transport->Exchange($Frame, $Accept, true, $this->Timeout);
        return $Result[0] ?? null;
    }
}
