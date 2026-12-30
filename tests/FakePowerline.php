<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/HomePlugAVModule.php';

use HomePlugAV\Decoder;
use HomePlugAV\Ethernet;
use HomePlugAV\Mac;
use HomePlugAV\Message;
use HomePlugAV\MMType;
use HomePlugAV\Transport;

/**
 * Nachgebildetes Powerline-Netz für Tests: beantwortet die Anfragen des Clients wie die Adapter.
 * Alle Adressen sind erfunden.
 */
class FakePowerline implements Transport
{
    public const Host = '02:00:00:00:00:01';
    public const Cellar = '00:B0:52:00:00:A1';
    public const Garden = '00:B0:52:00:00:B2';
    public const NetworkID = '0A1B2C3D4E5F01';
    public const Firmware = 'MAC-QCA7550-2.7.0.44-02-20190123-CS';

    /** @var array[] Adapter je MAC: Local, Alive, Role, Stations [[MAC, Tx, Rx]], Ports [Rohwerte] */
    public array $Adapters;

    /** @var string[] gesendete Anfragen als "Typ Ziel Nutzlast" */
    public array $Sent = [];

    /** MAC des Adapters, dessen Switch zuletzt die Seitenwahl erhalten hat. */
    private string $PageSelected = '';

    public function __construct()
    {
        $this->Adapters = [
            self::Cellar => ['Local' => true, 'Alive' => true, 'Role' => 2, 'Stations' => [[self::Garden, 31, 25]], 'Ports' => [0x13CD, 0x13CE, 0x13CE]],
            self::Garden => ['Local' => false, 'Alive' => true, 'Role' => 0, 'Stations' => [[self::Cellar, 25, 30]], 'Ports' => [0x1280, 0x1280, 0x13CE]]
        ];
    }

    public function HostMac(): string
    {
        return self::Host;
    }

    public function Exchange(string $Frame, callable $Accept, bool $Single, int $Timeout): array
    {
        $Request = Decoder::Decode($Frame);
        if ($Request === null) {
            throw new RuntimeException('Invalid frame');
        }
        $this->Sent[] = sprintf('%04X %s %s', $Request->Type, $Request->Destination, bin2hex(substr($Request->Payload, 0, 5)));
        $Result = [];
        foreach ($this->Adapters as $Mac => $Adapter) {
            $Addressed = ($Request->Destination === $Mac) || (($Request->Destination === Ethernet::LocalCast) && $Adapter['Local']);
            if (!$Addressed || !$Adapter['Alive']) {
                continue;
            }
            $Payload = $this->Answer($Mac, $Adapter, $Request);
            if ($Payload === null) {
                continue;
            }
            $Message = new Message(self::Host, $Mac, $Request->Version, $Request->Type | MMType::Confirm, $Payload);
            if ($Accept($Message)) {
                $Result[] = $Message;
                if ($Single) {
                    break;
                }
            }
        }
        return $Result;
    }

    /**
     * Anfragen eines Typs zählen.
     */
    public function Count(int $Type, ?string $Mac = null): int
    {
        $Prefix = sprintf('%04X ', $Type) . ($Mac ?? '');
        return count(array_filter($this->Sent, fn (string $Line): bool => str_starts_with($Line, $Prefix)));
    }

    private function Answer(string $Mac, array $Adapter, Message $Request): ?string
    {
        switch ($Request->Type) {
            case MMType::SoftwareVersion:
                return str_pad("\x00\x30" . chr(strlen(self::Firmware)) . self::Firmware, 72, "\x00");
            case MMType::NetworkInfo:
                if ($Request->Version != 1) {
                    return null;
                }
                $Data = "\x00\x01" . hex2bin(self::NetworkID) . "\x00\x00\x01" . chr($Adapter['Role'] == 2 ? 1 : 2) . "\x00\x00\x00\x00" . chr($Adapter['Role']) .
                    Mac::ToBinary(self::Cellar) . "\x01\x00\x00\x00" . chr(count($Adapter['Stations'])) . "\x00\x00\x00\x00\x00";
                foreach ($Adapter['Stations'] as [$Station, $Tx, $Rx]) {
                    $Data .= Mac::ToBinary($Station) . "\x02\x00\x00\x00" . Mac::ToBinary(self::Host) . pack('v', $Tx) . "\x22\x00" . pack('v', $Rx) . "\x00\x00";
                }
                return "\x00\x00" . pack('v', strlen($Data)) . $Data;
            case MMType::MdioCommand:
                $Operation = ord($Request->Payload[0]);
                $Phy = ord($Request->Payload[1]);
                $Register = ord($Request->Payload[2]);
                if ($Operation == 1) {
                    $this->PageSelected = $Mac;
                    return "\x00\x00\x00" . chr($Phy) . chr($Register);
                }
                // Ohne Seitenwahl direkt davor liefert der Switch 0
                $Raw = ($this->PageSelected === $Mac) ? ($Adapter['Ports'][intdiv($Register, 2)] ?? 0) : 0;
                $this->PageSelected = '';
                return "\x00" . pack('v', $Raw) . chr($Phy) . chr($Register);
        }
        return null;
    }
}
