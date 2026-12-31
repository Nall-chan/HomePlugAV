<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
include_once __DIR__ . '/FakePowerline.php';
include_once __DIR__ . '/PresentationSchema.php';

use HomePlugAV\Client;
use HomePlugAV\GUID;
use HomePlugAV\Scanner;
use HomePlugAV\Snapshot;
use HomePlugAV\TransportException;
use HomePlugAV\Variables;
use PHPUnit\Framework\TestCase;

/**
 * Zustand der Replikation. Die Test-Stubs kennen diese Funktionen nicht.
 */
class ReplicationState
{
    public static bool $Active = false;
    public static int $Mode = 1;
    public static bool $Failover = false;
}

if (!function_exists('IPS_IsReplicationActive')) {
    function IPS_IsReplicationActive(): bool
    {
        return ReplicationState::$Active;
    }
    function IPS_GetReplicationMode(): int
    {
        return ReplicationState::$Mode;
    }
    function IPS_IsReplicationFailoverActive(): bool
    {
        return ReplicationState::$Failover;
    }
}

/**
 * Instanzen mit den Symcon-Stubs: Auswertung des Abbilds, Variablen, Konfigurator, Übersetzungen.
 */
class ModuleTest extends TestCase
{
    private const TestIO = '{6E0C1B5F-0F1D-4E7B-8C55-2A9D3B7C4E22}';
    private const Modules = ['HomePlug AV IO', 'HomePlug AV Plug', 'HomePlug AV Network', 'HomePlug AV Configurator'];

    private FakePowerline $Net;
    private int $Io;

    public function setUp(): void
    {
        $this->SetReplication(false);
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestIO/library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/stubs/CoreStubs/library.json');
        parent::setUp();
        $this->Net = new FakePowerline();
        HomePlugAVTestIO::$Snapshot = ['Time' => 0, 'Adapters' => []];
        HomePlugAVTestIO::$Instances = [];
        $this->Io = IPS_CreateInstance(self::TestIO);
    }

    public function testPlugShowsRatesAndState(): void
    {
        $Plug = $this->Create(GUID::Plug, ['MAC' => '00-b0-52-00-00-a1']);
        $this->assertSame(102, IPS_GetInstance($Plug)['InstanceStatus']);
        $this->Scan(1000);
        $Peer = Scanner::MacIdent(FakePowerline::Garden);
        $this->assertTrue($this->Value($Plug, Variables::Reachable));
        $this->assertSame(1000, $this->Value($Plug, Variables::LastResponse));
        $this->assertSame(2, $this->Value($Plug, Variables::Role));
        $this->assertSame(1, $this->Value($Plug, Variables::Stations));
        $this->assertSame(FakePowerline::Firmware, $this->Value($Plug, Variables::Firmware));
        $this->assertSame('QCA7550', $this->Value($Plug, Variables::Chip));
        $this->assertSame(40, $this->Value($Plug, sprintf(Variables::TxRate, $Peer)));
        $this->assertSame(32, $this->Value($Plug, sprintf(Variables::RxRate, $Peer)));
        // Rohwerte und Port-Variablen nur mit Eigenschaft
        $this->assertFalse(@IPS_GetObjectIDByIdent(sprintf(Variables::TxRateRaw, $Peer), $Plug));
        $this->assertFalse(@IPS_GetObjectIDByIdent(sprintf(Variables::PortLink, 1), $Plug));
    }

    public function testPlugOptionalVariables(): void
    {
        $Plug = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Garden, 'RawRates' => true, 'PortVariables' => true]);
        $this->Scan(1000);
        $Peer = Scanner::MacIdent(FakePowerline::Cellar);
        $this->assertSame(32, $this->Value($Plug, sprintf(Variables::TxRate, $Peer)));
        $this->assertSame(25, $this->Value($Plug, sprintf(Variables::TxRateRaw, $Peer)));
        $this->assertSame(30, $this->Value($Plug, sprintf(Variables::RxRateRaw, $Peer)));
        $this->assertFalse($this->Value($Plug, sprintf(Variables::PortLink, 1)));
        $this->assertTrue($this->Value($Plug, sprintf(Variables::PortLink, 3)));
        // Abschalten löscht die Variablen wieder
        IPS_SetConfiguration($Plug, (string) json_encode(['RawRates' => false, 'PortVariables' => false]));
        IPS_ApplyChanges($Plug);
        IPS_ApplyChanges($Plug);
        $this->assertFalse(@IPS_GetObjectIDByIdent(sprintf(Variables::TxRateRaw, $Peer), $Plug));
        $this->assertFalse(@IPS_GetObjectIDByIdent(sprintf(Variables::PortLink, 3), $Plug));
        $this->assertNotFalse(@IPS_GetObjectIDByIdent(sprintf(Variables::TxRate, $Peer), $Plug));
    }

    public function testUnpluggedAdapterIsUnreachableAfterTwoScans(): void
    {
        $Plug = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Garden]);
        $this->Scan(1000);
        $this->assertTrue($this->Value($Plug, Variables::Reachable));
        // Adapter gezogen: Er antwortet nicht mehr, der Koordinator nennt ihn noch
        $this->Net->Adapters[FakePowerline::Garden]['Alive'] = false;
        $this->Scan(1060);
        $this->assertTrue($this->Value($Plug, Variables::Reachable));
        // Jetzt nennt ihn auch der Koordinator nicht mehr
        $this->Net->Adapters[FakePowerline::Cellar]['Stations'] = [];
        $this->Scan(1120);
        $this->assertFalse($this->Value($Plug, Variables::Reachable));
        // Die letzten Werte bleiben stehen
        $this->assertSame(1000, $this->Value($Plug, Variables::LastResponse));
        $this->assertSame(32, $this->Value($Plug, sprintf(Variables::TxRate, Scanner::MacIdent(FakePowerline::Cellar))));
        // Wieder eingesteckt
        $this->Net = new FakePowerline();
        $this->Scan(1180);
        $this->assertTrue($this->Value($Plug, Variables::Reachable));
    }

    public function testRatesOfMissingPeerGoToZero(): void
    {
        $Plug = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Cellar]);
        $this->Scan(1000);
        $this->Net->Adapters[FakePowerline::Cellar]['Stations'] = [];
        $this->Scan(1060);
        $Peer = Scanner::MacIdent(FakePowerline::Garden);
        $this->assertTrue($this->Value($Plug, Variables::Reachable));
        $this->assertSame(0, $this->Value($Plug, Variables::Stations));
        $this->assertSame(0, $this->Value($Plug, sprintf(Variables::TxRate, $Peer)));
        $this->assertSame(0, $this->Value($Plug, sprintf(Variables::RxRate, $Peer)));
    }

    public function testPlugLoadsSnapshotWhenCreated(): void
    {
        $this->Scan(1000);
        $Plug = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Cellar]);
        $this->assertSame(1000, $this->Value($Plug, Variables::LastResponse));
    }

    public function testPlugStatus(): void
    {
        $this->assertSame(104, IPS_GetInstance($this->Create(GUID::Plug, ['MAC' => '']))['InstanceStatus']);
        $this->assertSame(201, IPS_GetInstance($this->Create(GUID::Plug, ['MAC' => 'nonsense']))['InstanceStatus']);
    }

    public function testNetwork(): void
    {
        $Network = $this->Create(GUID::Network, ['NetworkID' => strtolower(FakePowerline::NetworkID)]);
        $Other = $this->Create(GUID::Network, ['NetworkID' => 'FFFFFFFFFFFFFF']);
        $this->Scan(1000);
        $this->assertSame(FakePowerline::Cellar, $this->Value($Network, Variables::Coordinator));
        $this->assertSame(2, $this->Value($Network, Variables::Adapters));
        // Senderaten: Keller 31 -> 40, Gartenhaus 25 -> 32
        $this->assertSame(32, $this->Value($Network, Variables::LowestRate));
        $this->assertSame(0, $this->Value($Other, Variables::Adapters));
        $Tile = IPS\InstanceManager::getInstanceInterface($Network)->GetVisualizationTile();
        $this->assertStringContainsString('"tx":40,"rx":32', $Tile);
    }

    /**
     * Die Kacheln zeigen die Namen der Plug-Instanzen; dafür melden diese sich bei der IO-Instanz an.
     */
    public function testTilesShowInstanceNames(): void
    {
        $Cellar = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Cellar]);
        $Garden = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Garden]);
        $Network = $this->Create(GUID::Network, ['NetworkID' => FakePowerline::NetworkID]);
        IPS_SetName($Cellar, 'Plug A');
        IPS_SetName($Garden, 'Plug B');
        $this->Scan(1000);
        $this->Scan(1060);
        $this->assertStringContainsString('"name":"Plug B"', IPS\InstanceManager::getInstanceInterface($Cellar)->GetVisualizationTile());
        $this->assertStringContainsString('"name":"Plug A"', IPS\InstanceManager::getInstanceInterface($Garden)->GetVisualizationTile());
        $Tile = IPS\InstanceManager::getInstanceInterface($Network)->GetVisualizationTile();
        $this->assertStringContainsString('"name":"Plug A"', $Tile);
        $this->assertStringContainsString('"name":"Plug B"', $Tile);
        // Gelöschte Instanz: wieder die MAC
        foreach (IPS_GetChildrenIDs($Garden) as $Variable) {
            IPS_DeleteVariable($Variable);
        }
        IPS_DeleteInstance($Garden);
        $this->assertStringContainsString('"name":"' . FakePowerline::Garden . '"', IPS\InstanceManager::getInstanceInterface($Cellar)->GetVisualizationTile());
    }

    /**
     * Lesen sich Instanzen gegenseitig, blockieren sie sich beim gleichzeitigen Öffnen der Kacheln.
     */
    public function testInstancesDoNotReadEachOther(): void
    {
        foreach (['libs/HomePlugAVModule.php', 'libs/HomePlugAVTile.php', 'HomePlug AV IO/module.php', 'HomePlug AV Plug/module.php', 'HomePlug AV Network/module.php'] as $File) {
            $Source = (string) file_get_contents(__DIR__ . '/../' . $File);
            $this->assertSame(0, preg_match('~IPS_Get(Property|Configuration)\s*\(~', $Source), $File);
        }
    }

    public function testConfiguratorListsNetworkAndAdapters(): void
    {
        $this->Scan(1000);
        $Plug = $this->Create(GUID::Plug, ['MAC' => FakePowerline::Cellar]);
        $Orphan = $this->Create(GUID::Plug, ['MAC' => '00:B0:52:00:00:C3']);
        $Configurator = $this->Create(GUID::Configurator, []);
        $Form = json_decode(IPS_GetConfigurationForm($Configurator), true);
        $Values = [];
        foreach ($Form['actions'] as $Action) {
            if (($Action['name'] ?? '') === 'Devices') {
                $Values = array_column($Action['values'], null, 'address');
            }
            if (($Action['name'] ?? '') === 'NoData') {
                $this->assertFalse($Action['visible']);
            }
        }
        $this->assertCount(4, $Values);
        $Network = $Values[FakePowerline::NetworkID];
        $this->assertSame(GUID::Network, $Network['create']['moduleID']);
        $this->assertSame(0, $Network['instanceID']);
        $this->assertSame($Plug, $Values[FakePowerline::Cellar]['instanceID']);
        $this->assertSame($Network['id'], $Values[FakePowerline::Cellar]['parent']);
        $this->assertSame(['MAC' => FakePowerline::Garden, 'RawRates' => false, 'PortVariables' => false], $Values[FakePowerline::Garden]['create']['configuration']);
        $this->assertSame(FakePowerline::Firmware, $Values[FakePowerline::Garden]['firmware']);
        // Instanz ohne Adapter: Zeile ohne create
        $this->assertSame($Orphan, $Values['00:B0:52:00:00:C3']['instanceID']);
        $this->assertArrayNotHasKey('create', $Values['00:B0:52:00:00:C3']);
    }

    public function testIoWithoutRawSocketsCanBeCreated(): void
    {
        // Unter Windows bzw. ohne AF_PACKET meldet die Instanz den Status, bleibt aber anlegbar
        $Io = IPS_CreateInstance(GUID::IO);
        $Expected = HomePlugAV\NetworkInterfaces::IsSupported() ? 104 : 201;
        $this->assertSame($Expected, IPS_GetInstance($Io)['InstanceStatus']);
        $Form = json_decode(IPS_GetConfigurationForm($Io), true);
        $this->assertSame('', $Form['elements'][1]['options'][0]['value']);
    }

    /**
     * Gleiche MAC: ein Eintrag mit allen Namen, gesendet wird über die echte Karte, sonst über die erste.
     */
    public function testInterfacesWithSameMacAreMerged(): void
    {
        $Lan = '02:00:00:00:00:01';
        $Other = '02:00:00:00:00:02';
        $this->assertSame(
            [$Lan => ['Key' => 'eth0', 'Name' => 'br0, eth0, eth0.10'], $Other => ['Key' => 'eth1', 'Name' => 'eth1, eth1.20']],
            HomePlugAV\NetworkInterfaces::ByMac([
                'br0'     => ['Mac' => $Lan, 'Name' => 'br0', 'Physical' => false],
                'eth0'    => ['Mac' => $Lan, 'Name' => 'eth0', 'Physical' => true],
                'eth0.10' => ['Mac' => $Lan, 'Name' => 'eth0.10', 'Physical' => false],
                'eth1'    => ['Mac' => $Other, 'Name' => 'eth1', 'Physical' => false],
                'eth1.20' => ['Mac' => $Other, 'Name' => 'eth1.20', 'Physical' => false]
            ])
        );
    }

    public function testUnknownMacIsReported(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage(TransportException::InterfaceMissing);
        HomePlugAV\NetworkInterfaces::Open('02:00:00:00:00:FF');
    }

    public function testMigrateInterfaceNameToMac(): void
    {
        $Io = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(GUID::IO));
        $Data = fn (string $Interface): string => (string) json_encode(['configuration' => ['Interface' => $Interface, 'Interval' => 300], 'attributes' => ['Instances' => '[]']]);
        // Leer, bereits umgestellt oder Schnittstelle nicht vorhanden: keine Änderung
        foreach (['', '02:00:00:00:00:01', 'missing0'] as $Interface) {
            $this->assertSame('', $Io->Migrate($Data($Interface)));
        }
        $Interfaces = HomePlugAV\NetworkInterfaces::All();
        if (count($Interfaces) == 0) {
            $this->markTestSkipped('No network interface');
        }
        foreach ($Interfaces as $Key => $Info) {
            $this->assertSame($Data($Info['Mac']), $Io->Migrate($Data((string) $Key)));
        }
    }

    public function testFormOffersMacs(): void
    {
        $Form = json_decode(IPS_GetConfigurationForm(IPS_CreateInstance(GUID::IO)), true);
        $Values = array_column($Form['elements'][1]['options'], 'value');
        $this->assertSame(array_merge([''], array_keys(HomePlugAV\NetworkInterfaces::ByMac(HomePlugAV\NetworkInterfaces::All()))), $Values);
    }

    /**
     * Ohne eine einzige Antwort meldet die IO-Instanz ab der zweiten Abfrage in Folge einen Fehler.
     */
    public function testIoCountsScansWithoutAnswer(): void
    {
        $Io = IPS\InstanceManager::getInstanceInterface(IPS_CreateInstance(GUID::IO));
        $Check = new ReflectionMethod($Io, 'CheckAnswers');
        $Empty = [Snapshot::Time => 1000, Snapshot::Adapters => []];
        $Answer = [Snapshot::Time => 1000, Snapshot::Adapters => [[Snapshot::Mac => FakePowerline::Cellar]]];
        $this->assertTrue($Check->invoke($Io, $Empty));
        $this->assertFalse($Check->invoke($Io, $Empty));
        $this->assertFalse($Check->invoke($Io, $Empty));
        $this->assertTrue($Check->invoke($Io, $Answer));
        $this->assertTrue($Check->invoke($Io, $Empty));
    }

    /**
     * Slave einer Replikation im StandBy: Status 106, keine Abfrage über Timer, Funktion oder Anfrage der Kinder.
     */
    public function testStandbySendsNothing(): void
    {
        $Id = IPS_CreateInstance(GUID::IO);
        $Io = IPS\InstanceManager::getInstanceInterface($Id);
        $this->SetReplication(true);
        // Ohne Schnittstelle bleibt die Instanz auch im StandBy inaktiv
        IPS_ApplyChanges($Id);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($Id)['InstanceStatus']);
        IPS_SetProperty($Id, 'Interface', '02:00:00:00:00:FF');
        IPS_ApplyChanges($Id);
        $this->assertSame(106, IPS_GetInstance($Id)['InstanceStatus']);
        $this->assertStandby($Io);

        // Befördert: Die Instanz verlässt den StandBy, der Status hängt vom System des Tests ab
        $this->SetReplication(true, true);
        IPS_ApplyChanges($Id);
        $this->assertNotSame(106, IPS_GetInstance($Id)['InstanceStatus']);

        // Zurückgestuft im Fehlerstatus, also ohne ApplyChanges: Es wird trotzdem nichts gesendet
        (new ReflectionMethod($Io, 'SetStatus'))->invoke($Io, HomePlugAV\IOStatus::NoAnswer);
        $this->SetReplication(true);
        $this->assertStandby($Io);

        // Gegenprobe: Als Master kommt derselbe Aufruf bis zum Mindestabstand (er verhindert, dass der Test wirklich sendet)
        $this->SetReplication(true, true);
        (function (): void
        {
            $this->LastScan = time();
        })->call($Io);
        $this->assertStringContainsString('queried recently', $this->Printed(fn () => $Io->Scan()));
    }

    public function testParallelReplicationIsNoStandby(): void
    {
        $Id = IPS_CreateInstance(GUID::IO);
        $this->SetReplication(true);
        ReplicationState::$Mode = 0;
        IPS_SetProperty($Id, 'Interface', '02:00:00:00:00:FF');
        IPS_ApplyChanges($Id);
        $this->assertNotSame(106, IPS_GetInstance($Id)['InstanceStatus']);
    }

    /**
     * Gibt es die eingestellte Schnittstelle nicht, wird die erste vorhandene benutzt.
     */
    public function testMissingInterfaceFallsBackToFirst(): void
    {
        $First = '02:00:00:00:00:01';
        $Second = '02:00:00:00:00:02';
        $Interfaces = [$First => ['Key' => 'eth0', 'Name' => 'eth0'], $Second => ['Key' => 'eth1', 'Name' => 'eth1']];
        $this->assertSame($Second, HomePlugAV\NetworkInterfaces::Resolve($Second, $Interfaces));
        $this->assertSame($First, HomePlugAV\NetworkInterfaces::Resolve('02:00:00:00:00:FF', $Interfaces));
        $this->assertSame('', HomePlugAV\NetworkInterfaces::Resolve('', $Interfaces));
        $this->assertSame('02:00:00:00:00:FF', HomePlugAV\NetworkInterfaces::Resolve('02:00:00:00:00:FF', []));

        $Io = IPS_CreateInstance(GUID::IO);
        IPS_SetProperty($Io, 'Interface', '02:00:00:00:00:FF');
        $Used = (new ReflectionMethod(IPS\InstanceManager::getInstanceInterface($Io), 'InterfaceMac'));
        IPS_ApplyChanges($Io);
        $Present = array_keys(HomePlugAV\NetworkInterfaces::ByMac(HomePlugAV\NetworkInterfaces::All()));
        $this->assertSame($Present[0] ?? '02:00:00:00:00:FF', $Used->invoke(IPS\InstanceManager::getInstanceInterface($Io)));
    }

    public function testPresentationsMatchSchema(): void
    {
        $Trait = new class() {
            use HomePlugAV\DefinedVariables;

            public function Translate(string $Text): string
            {
                return $Text;
            }

            public function Presentation(array $Presentation): array
            {
                return $this->TranslatePresentation($Presentation);
            }
        };
        foreach (Variables::Definitions as $Ident => $Definition) {
            $Presentation = $Trait->Presentation($Definition[Variables::Presentation]);
            PresentationSchema::Check($this, $Ident, $Definition[Variables::Type], $Presentation);
            // Keine PHP-Referenzen im Array (Symcon 9.1 kann sie nicht verarbeiten)
            ob_start();
            debug_zval_dump($Presentation);
            $this->assertStringNotContainsString('reference', (string) ob_get_clean(), $Ident);
        }
    }

    public function testEveryTextIsTranslated(): void
    {
        $Variables = [
            'HomePlug AV Plug'    => array_merge(Variables::Fixed, Variables::RateTemplates, [Variables::PortLink]),
            'HomePlug AV Network' => Variables::NetworkFixed
        ];
        $Extra = ['HomePlug AV IO' => (new ReflectionClass(TransportException::class))->getConstants()];
        foreach (self::Modules as $Module) {
            $Dir = __DIR__ . '/../' . $Module . '/';
            $Locale = json_decode((string) file_get_contents($Dir . 'locale.json'), true)['translations']['de'];
            $Texts = [$Module];
            $Form = json_decode((string) file_get_contents($Dir . 'form.json'), true);
            array_walk_recursive($Form, function ($Value, $Key) use (&$Texts)
            {
                if (in_array($Key, ['caption', 'suffix'], true) && is_string($Value) && ($Value !== 'ms')) {
                    $Texts[] = $Value;
                }
            });
            $Source = (string) file_get_contents($Dir . 'module.php');
            preg_match_all("~Translate\\('((?:[^'\\\\]|\\\\.)*)'\\)~", $Source, $Matches);
            $Texts = array_merge($Texts, $Matches[1], array_values($Extra[$Module] ?? []));
            if (preg_match('~function GetTileTextKeys\(\): array\s*\{(.*?)\}~s', $Source, $Match)) {
                preg_match_all("~'((?:[^'\\\\]|\\\\.)*)'~", $Match[1], $Keys);
                $Texts = array_merge($Texts, $Keys[1], ['Cancel', 'OK', 'Close']);
            }
            foreach ($Variables[$Module] ?? [] as $Ident) {
                $Definition = Variables::Definitions[$Ident];
                $Texts[] = $Definition[Variables::Name];
                foreach (['OPTIONS' => 'Caption', 'INTERVALS' => 'ConstantValue'] as $List => $Field) {
                    foreach ($Definition[Variables::Presentation][$List] ?? [] as $Entry) {
                        $Texts[] = $Entry[$Field];
                    }
                }
                $Texts[] = $Definition[Variables::Presentation]['SUFFIX'] ?? '';
            }
            foreach (array_unique(array_filter($Texts, fn ($Text) => $Text !== '')) as $Text) {
                $this->assertArrayHasKey($Text, $Locale, $Module . ': missing translation');
            }
        }
    }

    public function testSourceRules(): void
    {
        foreach (array_merge(glob(__DIR__ . '/../HomePlug AV */module.php'), glob(__DIR__ . '/../libs/*.php')) as $File) {
            $Source = (string) file_get_contents($File);
            // Kernel-Konstanten, die es in der Mindestversion nicht gibt, nur per defined() abfragen
            $this->assertSame(0, preg_match("~(?<!')INSTANCE_VISUALIZATION_TYPE_~", $Source), $File);
            $this->assertStringNotContainsString('@$this->', $Source, $File);
            $this->assertStringNotContainsString('trigger_error', $Source, $File);
            $this->assertStringNotContainsString('IPS_Sleep', $Source, $File);
        }
        // color-scheme nie an der ganzen Seite
        $this->assertSame(0, preg_match('~(html|:root|body)[^{]*\{[^}]*color-scheme~', (string) file_get_contents(__DIR__ . '/../libs/tile/tile.css')));
    }

    public function testPublicFunctionsDoNotCollideWithPhp(): void
    {
        foreach (['Scan'] as $Method) {
            $Function = 'HPAV_' . $Method;
            if (function_exists($Function)) {
                $this->assertFalse((new ReflectionFunction($Function))->isInternal(), $Function);
            }
        }
        $this->assertTrue(true);
    }

    private function SetReplication(bool $Active, bool $Failover = false): void
    {
        ReplicationState::$Active = $Active;
        ReplicationState::$Mode = 1;
        ReplicationState::$Failover = $Failover;
    }

    private function assertStandby(object $Io): void
    {
        $Message = 'The instance is in standby of a replication.';
        $this->assertSame('', $this->Printed(fn () => $Io->RequestAction('Scan', true)));
        $this->assertSame($Message . PHP_EOL, $this->Printed(fn () => $this->assertFalse($Io->Scan())));
        $Request = (string) json_encode([HomePlugAV\Command::Field => HomePlugAV\Command::Snapshot, HomePlugAV\Command::Mac => FakePowerline::Cellar, HomePlugAV\Command::Instance => $this->Io]);
        $this->assertSame([HomePlugAV\Command::Error => $Message], json_decode($Io->ForwardData($Request), true));
        $this->assertSame(0, $this->LastScan($Io));
        $this->assertSame([], (new ReflectionMethod($Io, 'Plugs'))->invoke($Io));
    }

    /** Zeitpunkt der letzten Abfrage, 0 solange nichts gesendet wurde. */
    private function LastScan(object $Io): int
    {
        return (fn (): int => $this->LastScan)->call($Io);
    }

    private function Printed(callable $Call): string
    {
        ob_start();
        try {
            $Call();
        } finally {
            $Text = (string) ob_get_clean();
        }
        return $Text;
    }

    /**
     * Fragt das nachgebildete Netz ab und sendet das Abbild über die Test-IO an die Kinder.
     */
    private function Scan(int $Now): void
    {
        $Cache = [];
        foreach (HomePlugAVTestIO::$Snapshot[Snapshot::Adapters] as $Adapter) {
            $Cache[$Adapter[Snapshot::Mac]] = array_intersect_key($Adapter, array_flip(Snapshot::Cached));
        }
        HomePlugAVTestIO::$Snapshot = Scanner::Run(new Client($this->Net, 10), $Cache, 300, $Now);
        IPS\InstanceManager::getInstanceInterface($this->Io)->Send();
    }

    private function Create(string $ModuleId, array $Configuration): int
    {
        $Id = IPS_CreateInstance($ModuleId);
        IPS_ConnectInstance($Id, $this->Io);
        IPS_SetConfiguration($Id, (string) json_encode((object) $Configuration));
        IPS_ApplyChanges($Id);
        return $Id;
    }

    private function Value(int $InstanceId, string $Ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($Ident, $InstanceId));
    }
}
