<?php

declare(strict_types=1);

include_once __DIR__ . '/FakePowerline.php';

use HomePlugAV\Client;
use HomePlugAV\MMType;
use HomePlugAV\Scanner;
use HomePlugAV\Snapshot;
use PHPUnit\Framework\TestCase;

/**
 * Ablauf einer vollständigen Abfrage gegen ein nachgebildetes Netz.
 */
class ScannerTest extends TestCase
{
    public function testFindsLocalAndRemoteAdapter(): void
    {
        $Net = new FakePowerline();
        $Snapshot = $this->Scan($Net);
        $this->assertSame(1000, $Snapshot[Snapshot::Time]);
        $this->assertCount(2, $Snapshot[Snapshot::Adapters]);
        $Cellar = Scanner::Find($Snapshot, FakePowerline::Cellar);
        $Garden = Scanner::Find($Snapshot, FakePowerline::Garden);
        $this->assertTrue($Cellar[Snapshot::Local]);
        $this->assertFalse($Garden[Snapshot::Local]);
        $this->assertTrue($Cellar[Snapshot::Reachable]);
        $this->assertSame(FakePowerline::NetworkID, $Cellar[Snapshot::NetworkID]);
        $this->assertSame(2, $Cellar[Snapshot::Role]);
        $this->assertSame(0, $Garden[Snapshot::Role]);
        $this->assertSame(FakePowerline::Cellar, $Garden[Snapshot::Coordinator]);
        $this->assertSame(FakePowerline::Firmware, $Garden[Snapshot::Firmware]);
        $this->assertSame('QCA7550', $Cellar[Snapshot::Chip]);
        // Rate wie die Herstellerwerkzeuge (21/16, abgerundet), Rohwert daneben
        $this->assertSame(['Mac' => FakePowerline::Garden, 'Tx' => 40, 'Rx' => 32, 'TxRaw' => 31, 'RxRaw' => 25], $Cellar[Snapshot::Stations][0]);
        $this->assertSame(
            [['Port' => 1, 'Link' => true, 'Speed' => 100, 'FullDuplex' => true], ['Port' => 2, 'Link' => true, 'Speed' => 1000, 'FullDuplex' => true], ['Port' => 3, 'Link' => true, 'Speed' => 1000, 'FullDuplex' => true]],
            $Cellar[Snapshot::Ports]
        );
        $this->assertFalse($Garden[Snapshot::Ports][0]['Link']);
    }

    public function testEachAdapterIsAskedOncePerScan(): void
    {
        $Net = new FakePowerline();
        $this->Scan($Net);
        $this->assertSame(1, $Net->Count(MMType::NetworkInfo, FakePowerline::Cellar));
        $this->assertSame(1, $Net->Count(MMType::NetworkInfo, FakePowerline::Garden));
        // Firmware: einmal an alle am eigenen Kabel, einmal an den entfernten Adapter
        $this->assertSame(2, $Net->Count(MMType::SoftwareVersion));
        // Je Port eine Seitenwahl und ein Lesezugriff
        $this->assertSame(6, $Net->Count(MMType::MdioCommand, FakePowerline::Cellar));
    }

    public function testSecondScanSkipsFirmwareAndPorts(): void
    {
        $Net = new FakePowerline();
        $First = $this->Scan($Net);
        $Net->Sent = [];
        $Second = $this->Scan($Net, $First, 300, 1060);
        $this->assertSame(0, $Net->Count(MMType::MdioCommand));
        $this->assertSame(1, $Net->Count(MMType::SoftwareVersion));
        $this->assertSame(2, $Net->Count(MMType::NetworkInfo));
        // Gemerkte Werte bleiben im Abbild
        $Garden = Scanner::Find($Second, FakePowerline::Garden);
        $this->assertSame(FakePowerline::Firmware, $Garden[Snapshot::Firmware]);
        $this->assertCount(3, $Garden[Snapshot::Ports]);
        $Net->Sent = [];
        $this->Scan($Net, $Second, 300, 1300);
        $this->assertSame(12, $Net->Count(MMType::MdioCommand));
    }

    public function testPortsAreNotQueriedWhenSwitchedOff(): void
    {
        $Net = new FakePowerline();
        $Snapshot = $this->Scan($Net, [], 0);
        $this->assertSame(0, $Net->Count(MMType::MdioCommand));
        $this->assertArrayNotHasKey(Snapshot::Ports, Scanner::Find($Snapshot, FakePowerline::Cellar));
    }

    public function testSilentRemoteAdapterIsNotReachable(): void
    {
        $Net = new FakePowerline();
        $Net->Adapters[FakePowerline::Garden]['Alive'] = false;
        $Snapshot = $this->Scan($Net);
        $Garden = Scanner::Find($Snapshot, FakePowerline::Garden);
        $this->assertFalse($Garden[Snapshot::Reachable]);
        // Ohne Antwort keine weiteren Pakete an diesen Adapter (Fassung 1, dann Fassung 0 der Anfrage)
        $this->assertSame(2, $Net->Count(MMType::NetworkInfo, FakePowerline::Garden));
        $this->assertSame(0, $Net->Count(MMType::MdioCommand, FakePowerline::Garden));
        $this->assertSame(0, $Net->Count(MMType::SoftwareVersion, FakePowerline::Garden));
    }

    public function testNoLocalAdapterGivesEmptySnapshot(): void
    {
        $Net = new FakePowerline();
        $Net->Adapters[FakePowerline::Cellar]['Alive'] = false;
        $Snapshot = $this->Scan($Net);
        $this->assertSame([], $Snapshot[Snapshot::Adapters]);
        $this->assertCount(1, $Net->Sent);
    }

    public function testOnlyAllowedMessagesAreSent(): void
    {
        $Net = new FakePowerline();
        $this->Scan($Net);
        foreach ($Net->Sent as $Line) {
            [$Type, , $Payload] = explode(' ', $Line);
            $this->assertContains($Type, ['A000', 'A038', 'A09C'], $Line);
            if ($Type === 'A09C') {
                $this->assertContains($Payload, ['0118000000', '0012000000', '0012020000', '0012040000'], $Line);
            }
        }
    }

    public function testNormalizeMac(): void
    {
        $this->assertSame('00:B0:52:00:00:A1', Scanner::NormalizeMac(' 00-b0-52-00-00-a1 '));
        $this->assertSame('', Scanner::NormalizeMac('nonsense'));
        $this->assertSame('00B0520000A1', Scanner::MacIdent('00:B0:52:00:00:A1'));
    }
    private function Scan(FakePowerline $Net, array $Previous = [], int $PortInterval = 300, int $Now = 1000): array
    {
        $Cache = [];
        foreach ($Previous[Snapshot::Adapters] ?? [] as $Adapter) {
            $Cache[$Adapter[Snapshot::Mac]] = array_intersect_key($Adapter, array_flip(Snapshot::Cached));
        }
        return Scanner::Run(new Client($Net, 10), $Cache, $PortInterval, $Now);
    }
}
