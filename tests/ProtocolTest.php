<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/HomePlugAV.php';

use HomePlugAV\Decoder;
use HomePlugAV\Encoder;
use HomePlugAV\Ethernet;
use HomePlugAV\Mac;
use HomePlugAV\MMType;
use HomePlugAV\Network;
use HomePlugAV\Station;
use PHPUnit\Framework\TestCase;

/**
 * Tests von Erzeuger und Auswerter.
 *
 * Die Antworten sind nach dem Aufbau aus den open-plc-utils von Hand zusammengesetzt
 * (erfundene Adressen). Ein Mitschnitt echter Adapter steht noch aus, siehe STATUS.md.
 */
class ProtocolTest extends TestCase
{
    private const Host = '02:00:00:00:00:01';
    private const Local = '00:B0:52:00:00:A1';
    private const Remote = '00:B0:52:00:00:B2';

    /**
     * Referenz: mme/VS_SW_VER_REQ.hex der open-plc-utils (dort mit leerer Quelladresse).
     */
    public function testSoftwareVersionRequestMatchesReference(): void
    {
        $Expected = '00b052000001' . '000000000000' . '88e1' . '00' . '00a0' . '00b052' . str_repeat('00', 40);
        $Frame = Encoder::SoftwareVersionRequest(Ethernet::LocalCast, Ethernet::NoAddress);
        $this->assertSame(Ethernet::MinLength, strlen($Frame));
        $this->assertSame($Expected, bin2hex($Frame));
    }

    public function testNetworkInfoRequestVersion1HasFragmentFields(): void
    {
        $Frame = Encoder::NetworkInfoRequest(self::Local, self::Host, 1);
        $Expected = '00b0520000a1' . '020000000001' . '88e1' . '01' . '38a0' . '0000' . '00b052' . str_repeat('00', 38);
        $this->assertSame($Expected, bin2hex($Frame));
    }

    public function testNetworkInfoRequestVersion0(): void
    {
        $Frame = Encoder::NetworkInfoRequest(self::Local, self::Host, 0);
        $this->assertSame('00' . '38a0' . '00b052', bin2hex(substr($Frame, 14, 6)));
        $this->assertSame(Ethernet::MinLength, strlen($Frame));
    }

    /**
     * Nur die beiden lesenden Anfragen lassen sich erzeugen, kein anderer Typ im ganzen Wertebereich.
     */
    public function testOnlyAllowedTypesCanBeEncoded(): void
    {
        $this->assertSame([0xA000, 0xA038, 0xA09C], array_keys(MMType::Allowed));
        $this->assertSame(array_keys(MMType::Allowed), array_keys(MMType::AllowedPayloads));
        $Encoded = [];
        for ($Type = 0; $Type <= 0xFFFF; $Type++) {
            foreach ([0, 1, 2] as $Version) {
                try {
                    Encoder::Request(self::Local, self::Host, $Type, $Version);
                    $Encoded[] = sprintf('%04X/%d', $Type, $Version);
                } catch (InvalidArgumentException $Exception) {
                }
            }
        }
        $this->assertSame(['A000/0', 'A038/0', 'A038/1'], $Encoded);
    }

    /**
     * Jede erzeugte Nachricht ist eine Anfrage (untere zwei Bits 0).
     */
    public function testEncodedFramesAreRequests(): void
    {
        foreach (MMType::Allowed as $Type => $Versions) {
            foreach ($Versions as $Version) {
                $Message = Decoder::Decode(Encoder::Request(self::Local, self::Host, $Type, $Version, MMType::AllowedPayloads[$Type][0]));
                $this->assertNotNull($Message);
                $this->assertSame(MMType::Request, $Message->Mode());
                $this->assertSame($Type, $Message->BaseType());
                $this->assertSame($Version, $Message->Version);
                $this->assertSame(self::Local, $Message->Destination);
                $this->assertSame(self::Host, $Message->Source);
            }
        }
    }

    /**
     * Lesezugriff auf das Statusregister eines LAN-Ports, Bytes wie im Mitschnitt der Herstellersoftware.
     */
    public function testPortStatusRequest(): void
    {
        foreach ([1 => '001200', 2 => '001202', 3 => '001204'] as $Port => $Payload) {
            $Frame = Encoder::PortStatusRequest(self::Local, self::Host, $Port);
            $Expected = '00b0520000a1' . '020000000001' . '88e1' . '00' . '9ca0' . '00b052' . $Payload . '0000' . str_repeat('00', 35);
            $this->assertSame($Expected, bin2hex($Frame));
        }
    }

    /**
     * Seitenwahl des Switches, Bytes wie im Mitschnitt der Herstellersoftware.
     */
    public function testPortPageRequest(): void
    {
        $Expected = '00b0520000a1' . '020000000001' . '88e1' . '00' . '9ca0' . '00b052' . '0118000000' . str_repeat('00', 35);
        $this->assertSame($Expected, bin2hex(Encoder::PortPageRequest(self::Local, self::Host)));
    }

    public function testInvalidPortIsRejected(): void
    {
        foreach ([0, 4, -1] as $Port) {
            try {
                Encoder::PortStatusRequest(self::Local, self::Host, $Port);
                $this->fail('Port ' . $Port);
            } catch (InvalidArgumentException $Exception) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * VS_MDIO_COMMAND kann auch schreiben. Über alle Operationen, PHYs und Register hinweg lassen sich
     * nur die drei Lesezugriffe und die Seitenwahl (PHY 0x18, Register 0, Daten 0) erzeugen.
     */
    public function testOnlyFixedMdioAccessesCanBeEncoded(): void
    {
        $Encoded = [];
        for ($Operation = 0; $Operation <= 255; $Operation++) {
            for ($Phy = 0; $Phy <= 31; $Phy++) {
                for ($Register = 0; $Register <= 31; $Register++) {
                    foreach (["\x00\x00", "\x01\x00", "\xFF\xFF"] as $Data) {
                        try {
                            Encoder::Request(self::Local, self::Host, MMType::MdioCommand, 0, chr($Operation) . chr($Phy) . chr($Register) . $Data);
                            $Encoded[] = bin2hex(chr($Operation) . chr($Phy) . chr($Register) . $Data);
                        } catch (InvalidArgumentException $Exception) {
                        }
                    }
                }
            }
        }
        $this->assertSame(['0012000000', '0012020000', '0012040000', '0118000000'], $Encoded);
        foreach (['', "\x00", "\x00\x12\x00", "\x00\x12\x00\x00\x00\x00"] as $Payload) {
            try {
                Encoder::Request(self::Local, self::Host, MMType::MdioCommand, 0, $Payload);
                $this->fail(bin2hex($Payload));
            } catch (InvalidArgumentException $Exception) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Die Anfragen ohne Nutzlast nehmen keine Nutzlast an.
     */
    public function testRequestsWithoutPayloadRejectPayload(): void
    {
        foreach ([MMType::SoftwareVersion, MMType::NetworkInfo] as $Type) {
            try {
                Encoder::Request(self::Local, self::Host, $Type, 0, "\x00");
                $this->fail(dechex($Type));
            } catch (InvalidArgumentException $Exception) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Rohwerte aus dem Mitschnitt vom 28.12.2026, die Herstellersoftware zeigte dazu 1000 Mbps, 100 Mbps und Getrennt.
     */
    public function testPortStatusConfirm(): void
    {
        $Status = Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x00" . pack('v', 0x13CE) . "\x12\x02")));
        $this->assertNotNull($Status);
        $this->assertSame(2, $Status->Port);
        $this->assertTrue($Status->Link);
        $this->assertSame(1000, $Status->Speed);
        $this->assertTrue($Status->FullDuplex);
        $this->assertSame(0x13CE, $Status->Raw);

        $Status = Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x00" . pack('v', 0x13CD) . "\x12\x00")));
        $this->assertSame(1, $Status->Port);
        $this->assertTrue($Status->Link);
        $this->assertSame(100, $Status->Speed);

        $Status = Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x00" . pack('v', 0x1280) . "\x12\x04")));
        $this->assertSame(3, $Status->Port);
        $this->assertFalse($Status->Link);
        $this->assertSame(0, $Status->Speed);
    }

    /**
     * Antworten mit Fehlerstatus, anderem PHY oder anderem Register sind kein Portzustand.
     */
    public function testForeignMdioConfirmIsRejected(): void
    {
        $this->assertNull(Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x01" . pack('v', 0x13CE) . "\x12\x02"))));
        $this->assertNull(Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x00" . pack('v', 0) . "\x18\x00"))));
        $this->assertNull(Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x00" . pack('v', 0x13CE) . "\x12\x06"))));
        $this->assertNull(Decoder::PortStatus(Decoder::Decode(Encoder::PortStatusRequest(self::Local, self::Host, 1))));
        // Rohwert 0: Antwort ohne vorherige Seitenwahl (live gesehen), kein gültiger Zustand
        $this->assertNull(Decoder::PortStatus(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA09D, "\x00\x00\x00\x12\x00"))));
    }

    /**
     * Sechs Wertepaare aus drei gleichzeitig mitgeschnittenen Abfragen der Herstellersoftware (28.12.2026).
     */
    public function testGrossRateMatchesVendorDisplay(): void
    {
        foreach ([[31, 40], [27, 35], [29, 38], [30, 39], [28, 36]] as [$Rate, $Display]) {
            $this->assertSame($Display, Station::GrossRate($Rate));
        }
        $this->assertSame(0, Station::GrossRate(0));
    }

    public function testInvalidMacIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Encoder::SoftwareVersionRequest('00:B0:52', self::Host);
    }

    public function testMacConversion(): void
    {
        $this->assertSame('00:B0:52:00:00:A1', Mac::ToString(Mac::ToBinary('00-b0-52-00-00-a1')));
        $this->assertSame('00:B0:52:00:00:A1', Mac::ToString(Mac::ToBinary('00b0520000a1')));
    }

    public function testSoftwareVersionConfirm(): void
    {
        $Firmware = 'MAC-QCA7500-2.7.0.44-02-20200117-CS';
        $Payload = "\x00\x30" . chr(strlen($Firmware) + 1) . str_pad($Firmware, 64, "\x00")
            . "\x00" . pack('V', 0x001D4C0F) . pack('V', 1);
        $Message = Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA001, $Payload));
        $this->assertNotNull($Message);
        $Version = Decoder::SoftwareVersion($Message);
        $this->assertNotNull($Version);
        $this->assertSame(0, $Version->Status);
        $this->assertSame(0x30, $Version->DeviceClass);
        $this->assertSame($Firmware, $Version->Firmware);
        $this->assertSame(0x001D4C0F, $Version->Ident);
        $this->assertSame('QCA7500', $Version->Chip);
        $this->assertSame(self::Local, $Message->Source);
    }

    /**
     * Mitschnitt eines TP-Link TL-PA803P (QCA7550) vom 28.12.2026, Adressen und Netzkennung ersetzt.
     * Die Antwort ist 297 Byte lang, mitgeschnitten wurden die ersten 120 Byte.
     */
    public function testCapturedSoftwareVersionConfirm(): void
    {
        $Frame = hex2bin(
            '02000000000100b0520000a188e10001a000b052'
            . '003024' . bin2hex("MAC-QCA7550-2.7.0.44-02-20190123-CS\x00")
            . 'ffffffffffffffffff' . str_repeat('00', 52)
        );
        $this->assertSame(120, strlen($Frame));
        $Message = Decoder::Decode($Frame);
        $this->assertNotNull($Message);
        $this->assertSame(self::Local, $Message->Source);
        $Version = Decoder::SoftwareVersion($Message);
        $this->assertNotNull($Version);
        $this->assertSame(0, $Version->Status);
        $this->assertSame(0x30, $Version->DeviceClass);
        $this->assertSame('MAC-QCA7550-2.7.0.44-02-20190123-CS', $Version->Firmware);
        $this->assertSame(0, $Version->Ident);
        $this->assertSame('QCA7550', $Version->Chip, 'Chip aus dem Versionstext, wenn die Kennung fehlt');
    }

    /**
     * Mitschnitt eines TP-Link TL-PA803P (QCA7550) vom 28.12.2026, Adressen und Netzkennung ersetzt.
     * Der Adapter antwortet auf die Anfrage mit MMV 1. Die als reserviert geführten Bytes sind nicht alle 0.
     */
    public function testCapturedNetworkInfoConfirm(): void
    {
        $Frame = hex2bin(
            '02000000000100b0520000a188e10139a0000000b052'
            . '00003a00' . '0001'
            . '0102030405060f' . '0000' . '0b' . '01' . '00000000' . '02' . '00b0520000a1' . '01' . '000000' . '01' . '0000000000'
            . '00b0520000b2' . '02' . '202600' . '020000000099' . '1f00' . '22' . '00' . '1900' . '0000'
        );
        $this->assertSame(84, strlen($Frame));
        $Message = Decoder::Decode($Frame);
        $this->assertNotNull($Message);
        $this->assertSame(1, $Message->Version);
        $Networks = Decoder::NetworkInfo($Message);
        $this->assertNotNull($Networks);
        $this->assertCount(1, $Networks);
        $this->assertSame(11, $Networks[0]->ShortNetworkID);
        $this->assertSame(1, $Networks[0]->TEI);
        $this->assertSame(Network::RoleCoordinator, $Networks[0]->Role);
        $this->assertSame(self::Local, $Networks[0]->CoordinatorMac);
        $this->assertCount(1, $Networks[0]->Stations);
        $this->assertSame(self::Remote, $Networks[0]->Stations[0]->Mac);
        $this->assertSame(2, $Networks[0]->Stations[0]->TEI);
        $this->assertSame('02:00:00:00:00:99', $Networks[0]->Stations[0]->BridgedMac);
        $this->assertSame(31, $Networks[0]->Stations[0]->TxRate);
        $this->assertSame(25, $Networks[0]->Stations[0]->RxRate);
    }

    /**
     * Eine auf 60 Byte aufgefüllte Antwort enthält keine Chip-Kennung.
     */
    public function testShortSoftwareVersionConfirmHasNoIdent(): void
    {
        $Payload = "\x00\x01\x0B" . "BootLoader\x00";
        $Version = Decoder::SoftwareVersion(Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA001, $Payload)));
        $this->assertNotNull($Version);
        $this->assertSame('BootLoader', $Version->Firmware);
        $this->assertNull($Version->Ident);
        $this->assertSame('', $Version->Chip);
    }

    public function testNetworkInfoConfirmVersion1(): void
    {
        $Station = Mac::ToBinary(self::Remote) . "\x02" . "\x00\x00\x00" . Mac::ToBinary('02:00:00:00:00:99')
            . pack('v', 40) . "\x00\x00" . pack('v', 27) . "\x00\x00";
        $Network = hex2bin('0102030405060f') . "\x00\x00" . "\x07" . "\x01" . "\x00\x00\x00\x00" . "\x02"
            . Mac::ToBinary(self::Local) . "\x01" . "\x00\x00\x00" . "\x01" . "\x00\x00\x00\x00\x00";
        $Data = "\x00\x01" . $Network . $Station;
        $Payload = "\x01\x00" . pack('v', strlen($Data)) . $Data;
        $Message = Decoder::Decode($this->Frame(self::Host, self::Local, 1, 0xA039, $Payload));
        $this->assertNotNull($Message);
        $Networks = Decoder::NetworkInfo($Message);
        $this->assertNotNull($Networks);
        $this->assertCount(1, $Networks);
        $this->assertSame('0102030405060F', $Networks[0]->NetworkID);
        $this->assertSame(7, $Networks[0]->ShortNetworkID);
        $this->assertSame(1, $Networks[0]->TEI);
        $this->assertSame(Network::RoleCoordinator, $Networks[0]->Role);
        $this->assertSame(self::Local, $Networks[0]->CoordinatorMac);
        $this->assertSame(1, $Networks[0]->CoordinatorTEI);
        $this->assertCount(1, $Networks[0]->Stations);
        $this->assertSame(self::Remote, $Networks[0]->Stations[0]->Mac);
        $this->assertSame(2, $Networks[0]->Stations[0]->TEI);
        $this->assertSame('02:00:00:00:00:99', $Networks[0]->Stations[0]->BridgedMac);
        $this->assertSame(40, $Networks[0]->Stations[0]->TxRate);
        $this->assertSame(27, $Networks[0]->Stations[0]->RxRate);
    }

    /**
     * Raten über 255 Mbit/s brauchen beide Bytes.
     */
    public function testNetworkInfoVersion1RatesAreLittleEndian(): void
    {
        $Station = Mac::ToBinary(self::Remote) . "\x02" . "\x00\x00\x00" . Mac::ToBinary(self::Remote)
            . pack('v', 612) . "\x00\x00" . pack('v', 1038) . "\x00\x00";
        $Network = str_repeat("\x00", 26) . "\x01" . str_repeat("\x00", 5);
        $Data = "\x00\x01" . $Network . $Station;
        $Networks = Decoder::NetworkInfo(Decoder::Decode($this->Frame(self::Host, self::Local, 1, 0xA039, "\x01\x00" . pack('v', strlen($Data)) . $Data)));
        $this->assertSame(612, $Networks[0]->Stations[0]->TxRate);
        $this->assertSame(1038, $Networks[0]->Stations[0]->RxRate);
    }

    public function testNetworkInfoConfirmVersion0(): void
    {
        $Station = Mac::ToBinary(self::Remote) . "\x02" . Mac::ToBinary('02:00:00:00:00:99') . chr(40) . chr(27);
        $Network = hex2bin('0102030405060f') . "\x07" . "\x01" . "\x00" . Mac::ToBinary(self::Remote) . "\x02" . "\x01";
        $Message = Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA039, "\x01" . $Network . $Station));
        $Networks = Decoder::NetworkInfo($Message);
        $this->assertNotNull($Networks);
        $this->assertCount(1, $Networks);
        $this->assertSame(Network::RoleStation, $Networks[0]->Role);
        $this->assertSame(self::Remote, $Networks[0]->CoordinatorMac);
        $this->assertSame(2, $Networks[0]->CoordinatorTEI);
        $this->assertSame(40, $Networks[0]->Stations[0]->TxRate);
        $this->assertSame(27, $Networks[0]->Stations[0]->RxRate);
        $this->assertSame('02:00:00:00:00:99', $Networks[0]->Stations[0]->BridgedMac);
    }

    /**
     * Ein Adapter ohne Gegenstelle (z. B. Gegenstelle gezogen) meldet ein Netz ohne Stationen oder kein Netz.
     */
    public function testNetworkInfoWithoutStations(): void
    {
        $Network = str_repeat("\x00", 32);
        $Data = "\x00\x01" . $Network;
        $Networks = Decoder::NetworkInfo(Decoder::Decode($this->Frame(self::Host, self::Local, 1, 0xA039, "\x01\x00" . pack('v', strlen($Data)) . $Data)));
        $this->assertCount(1, $Networks);
        $this->assertSame([], $Networks[0]->Stations);

        $Networks = Decoder::NetworkInfo(Decoder::Decode($this->Frame(self::Host, self::Local, 1, 0xA039, "\x01\x00\x02\x00\x00\x00")));
        $this->assertSame([], $Networks);
    }

    /**
     * Abgeschnittene Antworten werden verworfen und nie über das Ende hinaus gelesen.
     */
    public function testTruncatedNetworkInfoIsRejected(): void
    {
        $Station = str_repeat("\x11", 24);
        $Network = str_repeat("\x00", 26) . "\x02" . str_repeat("\x00", 5);
        $Data = "\x00\x01" . $Network . $Station;
        $Frame = Mac::ToBinary(self::Host) . Mac::ToBinary(self::Local) . "\x88\xE1\x01" . pack('v', 0xA039) . "\x00\x00" . Ethernet::VendorOUI
            . "\x01\x00" . pack('v', strlen($Data)) . $Data;
        $this->assertNull(Decoder::NetworkInfo(Decoder::Decode($Frame)));
        for ($Length = 0; $Length < strlen($Frame); $Length++) {
            $Message = Decoder::Decode(substr($Frame, 0, $Length));
            if ($Message !== null) {
                $this->assertNull(Decoder::NetworkInfo($Message), 'Länge ' . $Length);
            }
        }
    }

    public function testForeignFramesAreRejected(): void
    {
        // anderer EtherType
        $this->assertNull(Decoder::Decode(str_pad(Mac::ToBinary(self::Host) . Mac::ToBinary(self::Local) . "\x08\x00", 60, "\x00")));
        // Herstellernachricht mit fremder Herstellerkennung
        $this->assertNull(Decoder::Decode(str_pad(Mac::ToBinary(self::Host) . Mac::ToBinary(self::Local) . "\x88\xE1\x00\x01\xA0\x00\x11\x22", 60, "\x00")));
        // unbekannte Version der Verwaltungsnachricht
        $this->assertNull(Decoder::Decode(str_pad(Mac::ToBinary(self::Host) . Mac::ToBinary(self::Local) . "\x88\xE1\x02\x01\xA0\x00\xB0\x52", 60, "\x00")));
        // zu kurz
        $this->assertNull(Decoder::Decode("\x00\x01\x02"));
    }

    /**
     * Eine Antwort des falschen Typs oder eine Anfrage wird nicht als Ergebnis gewertet.
     */
    public function testWrongTypeIsNotParsed(): void
    {
        $Request = Decoder::Decode(Encoder::NetworkInfoRequest(self::Local, self::Host, 1));
        $this->assertNull(Decoder::NetworkInfo($Request));
        $this->assertNull(Decoder::SoftwareVersion($Request));
        $Confirm = Decoder::Decode($this->Frame(self::Host, self::Local, 0, 0xA001, "\x00\x30\x00"));
        $this->assertNull(Decoder::NetworkInfo($Confirm));
    }

    /**
     * Im Quelltext der Bibliothek steht kein Typ einer schreibenden Nachricht.
     */
    public function testSourceContainsNoOtherMessageTypes(): void
    {
        $Source = (string) file_get_contents(__DIR__ . '/../libs/HomePlugAV.php');
        preg_match_all('/0x[0-9A-Fa-f]{4}\b/', $Source, $Matches);
        $Allowed = ['0x88E1', '0xA000', '0xA038', '0xA09C', '0xBFFF', '0x0000', '0x0001', '0x0002', '0x0003', '0x13CE', '0x13CD', '0x1280'];
        $this->assertSame([], array_values(array_diff(array_unique($Matches[0]), $Allowed)));
    }

    /**
     * Setzt ein Paket einer Herstellernachricht zusammen, aufgefüllt auf 60 Byte.
     */
    private function Frame(string $Destination, string $Source, int $Version, int $Type, string $Payload): string
    {
        $Frame = Mac::ToBinary($Destination) . Mac::ToBinary($Source) . pack('n', Ethernet::EtherType) . chr($Version) . pack('v', $Type);
        if ($Version == 1) {
            $Frame .= "\x00\x00";
        }
        return str_pad($Frame . Ethernet::VendorOUI . $Payload, Ethernet::MinLength, "\x00");
    }
}
