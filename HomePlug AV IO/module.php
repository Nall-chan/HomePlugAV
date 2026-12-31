<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace HomePlugAVIO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace HomePlugAVIO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace HomePlugAVIO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/ReplicationHelper.php') . '}');
eval('declare(strict_types=1);namespace HomePlugAVIO {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/SemaphoreHelper.php') . '}');

require_once dirname(__DIR__) . '/libs/HomePlugAVModule.php';

use HomePlugAV\Client;
use HomePlugAV\Command;
use HomePlugAV\GUID;
use HomePlugAV\IOProperty;
use HomePlugAV\IOStatus;
use HomePlugAV\NetworkInterfaces;
use HomePlugAV\Scanner;
use HomePlugAV\Snapshot;
use HomePlugAV\TransportException;

/**
 * HomePlug AV IO: sendet die Verwaltungspakete über eine Netzwerkschnittstelle des Symcon-Systems.
 *
 * Die IO-Instanz ist die einzige, die Pakete sendet. Sie fragt alle Adapter zyklisch ab und reicht
 * das Abbild an die Kinder (Netzwerk, Plug) weiter. Kinder und Konfigurator erhalten auf Anfrage das
 * letzte Abbild aus dem Puffer. Welche Pakete gesendet werden, legt allein der Encoder der Library
 * fest (feste Liste erlaubter Nachrichten).
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.00
 *
 * @property array $Cache    gemerkte Werte je Adapter (Fassung der Nachricht, Firmware, Ports)
 * @property array $Snapshot letztes Abbild aller Adapter
 * @property int   $LastScan Zeitpunkt der letzten Abfrage
 * @property int   $FailCount Abfragen in Folge, bei denen kein Adapter geantwortet hat
 * @property string $FailMac  MAC der Schnittstelle, zu der FailCount gehört
 */
class HomePlugAVIO extends IPSModuleStrict
{
    use \HomePlugAVIO\DebugHelper;
    use \HomePlugAVIO\BufferHelper;
    use \HomePlugAVIO\ReplicationStandby;
    use \HomePlugAVIO\Semaphore;

    private const Lock = 'Scan';
    /** Attribut und Sperre: angemeldete Plug-Instanzen (MAC => InstanzID). */
    private const Instances = 'Instances';

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(IOProperty::NetworkInterface, '');
        $this->RegisterPropertyInteger(IOProperty::Timeout, IOProperty::DefaultTimeout);
        $this->RegisterPropertyInteger(IOProperty::Interval, IOProperty::MinInterval);
        $this->RegisterPropertyBoolean(IOProperty::Ports, true);
        $this->RegisterPropertyInteger(IOProperty::PortInterval, IOProperty::DefaultPortInterval);
        $this->RegisterAttributeString(self::Instances, '[]');
        $this->RegisterTimer(IOProperty::Scan, 0, 'IPS_RequestAction($_IPS["TARGET"], "' . IOProperty::Scan . '", true);');
        $this->Cache = [];
        $this->Snapshot = [];
        $this->LastScan = 0;
        $this->FailCount = 0;
        $this->FailMac = '';
    }

    /**
     * Interne Funktion des SDK.
     * Version 1.00 hat den Namen (Linux) bzw. die GUID (Windows) der Schnittstelle gespeichert, jetzt ist es die MAC.
     * Gibt es die Schnittstelle gerade nicht, bleibt der alte Wert stehen und die Instanz meldet sie als fehlend.
     */
    public function Migrate(string $JSONData): string
    {
        // Als Objekt lesen, damit leere Objekte beim Schreiben Objekte bleiben
        $Data = json_decode($JSONData);
        $Interface = (string) ($Data->configuration->{IOProperty::NetworkInterface} ?? '');
        if ($Interface === '') {
            return '';
        }
        $Mac = NetworkInterfaces::All()[$Interface]['Mac'] ?? '';
        if ($Mac === '') {
            return '';
        }
        $Data->configuration->{IOProperty::NetworkInterface} = $Mac;
        return (string) json_encode($Data);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        // Die Puffer bleiben hier bewusst erhalten: LastScan sichert den Mindestabstand der Abfragen
        // auch über Änderungen der Einstellungen hinweg.
        if (!is_array($this->Cache)) {
            $this->Cache = [];
        }
        if (!is_array($this->Snapshot)) {
            $this->Snapshot = [];
        }
        if (!is_int($this->LastScan)) {
            $this->LastScan = 0;
        }
        $Interface = $this->InterfaceMac();
        if (!is_int($this->FailCount) || ($this->FailMac !== $Interface)) {
            $this->FailCount = 0;
            $this->FailMac = $Interface;
        }
        $this->SetSummary(NetworkInterfaces::ByMac(NetworkInterfaces::All())[$Interface]['Name'] ?? $Interface);
        $this->SetTimerInterval(IOProperty::Scan, 0);
        if ($this->IsReplicationStandby()) {
            // Nichts senden und auch die Schnittstelle nicht prüfen.
            // Beim Befördern zum Master ruft Symcon ApplyChanges für Instanzen im Status 106 auf.
            $this->SetStatus(($Interface === '') ? IS_INACTIVE : IOStatus::Standby);
            return;
        }
        if (!NetworkInterfaces::IsSupported()) {
            $this->SetStatus(IOStatus::NotSupported);
            return;
        }
        if ($Interface === '') {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        try {
            // Nur öffnen und wieder schließen, es wird nichts gesendet
            NetworkInterfaces::Open($Interface);
        } catch (TransportException $Exception) {
            $this->SendDebug('Error', $Exception->getMessage(), 0);
            $this->SetStatus(match ($Exception->getMessage()) {
                TransportException::InterfaceMissing => IOStatus::InterfaceMissing,
                TransportException::NpcapMissing     => IOStatus::NpcapMissing,
                TransportException::HelperFailed     => IOStatus::HelperFailed,
                default                              => IOStatus::OpenFailed
            });
            return;
        }
        // Der Fehler bleibt stehen, bis wieder ein Adapter antwortet (Symcon übernimmt die Einstellungen bei Fehlern selbst erneut)
        $this->SetStatus(($this->FailCount >= IOProperty::FailLimit) ? IOStatus::NoAnswer : IS_ACTIVE);
        // Erste Abfrage kurz nach dem Übernehmen, frühestens aber nach dem Mindestabstand
        $this->SetTimerInterval(IOProperty::Scan, max(1, $this->Remaining()) * 1000);
    }

    /**
     * Interne Funktion des SDK.
     * Ergänzt das Formular um die Schnittstellen des Systems.
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $Options = [['caption' => $this->Translate('none'), 'value' => '']];
        $Interfaces = NetworkInterfaces::ByMac(NetworkInterfaces::All());
        foreach ($Interfaces as $Mac => $Info) {
            $Options[] = ['caption' => $Info['Name'] . ' (' . $Mac . ')', 'value' => $Mac];
        }
        $Current = $this->ReadPropertyString(IOProperty::NetworkInterface);
        if (($Current !== '') && !isset($Interfaces[$Current])) {
            $Options[] = ['caption' => $Current, 'value' => $Current];
        }
        $Elements = $Form['elements'];
        foreach ($Elements as $Index => $Element) {
            if (($Element['name'] ?? '') === IOProperty::NetworkInterface) {
                $Elements[$Index]['options'] = $Options;
            }
            if (($Element['name'] ?? '') === 'NotSupported') {
                $Elements[$Index]['visible'] = !NetworkInterfaces::IsSupported();
            }
        }
        $Form['elements'] = $Elements;
        return (string) json_encode($Form);
    }

    /**
     * Interne Funktion des SDK.
     * Zyklische Abfrage (Timer).
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident !== IOProperty::Scan) {
            return;
        }
        if ($this->IsReplicationStandby()) {
            // Beim Zurückstufen ruft Symcon ApplyChanges nicht für Instanzen mit Fehlerstatus auf, der Timer läuft dann noch
            return;
        }
        $this->SetTimerInterval(IOProperty::Scan, max(IOProperty::MinInterval, $this->ReadPropertyInteger(IOProperty::Interval)) * 1000);
        if ($this->Remaining() > 0) {
            // Innerhalb des Mindestabstands wurde bereits abgefragt (z. B. vom Konfigurator)
            return;
        }
        $this->RunScan();
    }

    /**
     * Fragt alle Adapter sofort ab. Zwischen zwei Abfragen liegen mindestens 60 Sekunden.
     *
     * @return bool true, wenn abgefragt wurde
     */
    public function Scan(): bool
    {
        if ($this->IsReplicationStandby()) {
            echo $this->Translate('The instance is in standby of a replication.') . PHP_EOL;
            return false;
        }
        if (!$this->IsReady()) {
            echo $this->Translate('The IO instance is not active.') . PHP_EOL;
            return false;
        }
        $Remaining = $this->Remaining();
        if ($Remaining > 0) {
            echo sprintf($this->Translate('The adapters were queried recently. Next query possible in %d seconds.'), $Remaining) . PHP_EOL;
            return false;
        }
        return $this->RunScan();
    }

    /**
     * Interne Funktion des SDK.
     * Liefert den Kindern das letzte Abbild aus dem Puffer. Gesendet wird dafür nur, wenn es noch
     * kein Abbild gibt und der Mindestabstand eingehalten ist.
     */
    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        $Command = is_array($Data) ? (string) ($Data[Command::Field] ?? '') : '';
        if ($Command !== Command::Snapshot) {
            return (string) json_encode([Command::Error => $this->Translate('Unknown command.')]);
        }
        if ($this->IsReplicationStandby()) {
            // Auch keine Anmeldung merken, das Attribut kommt vom Master
            return (string) json_encode([Command::Error => $this->Translate('The instance is in standby of a replication.')]);
        }
        $this->RegisterPlug((string) ($Data[Command::Mac] ?? ''), (int) ($Data[Command::Instance] ?? 0));
        if (!$this->IsReady()) {
            return (string) json_encode([Command::Error => $this->Translate('The IO instance is not active.')]);
        }
        if ((count($this->Snapshot) == 0) && ($this->Remaining() == 0)) {
            // Meldungen dieser Abfrage gehören nicht zum Aufrufer, sie stehen im Debug
            ob_start();
            try {
                $this->RunScan();
            } finally {
                ob_end_clean();
            }
        }
        $Snapshot = $this->Snapshot;
        if (count($Snapshot) == 0) {
            $Snapshot = [Snapshot::Time => 0, Snapshot::Adapters => []];
        }
        return (string) json_encode($Snapshot + [Snapshot::Instances => $this->Plugs()]);
    }

    /**
     * Merkt die InstanzID einer Plug-Instanz zu ihrer MAC. So kennen die Instanzen die Namen der Gegenstellen,
     * ohne sich gegenseitig zu lesen.
     */
    private function RegisterPlug(string $Mac, int $InstanceId): void
    {
        if (($Mac === '') || ($InstanceId <= 0) || (($this->Plugs()[$Mac] ?? 0) === $InstanceId)) {
            return;
        }
        if (!$this->lock(self::Instances)) {
            // Beim nächsten Abbild meldet sich die Plug-Instanz erneut an
            return;
        }
        try {
            // Alte MAC dieser Instanz und gelöschte Instanzen entfernen
            $Plugs = array_filter($this->Plugs(), fn (int $Id): bool => ($Id !== $InstanceId) && IPS_InstanceExists($Id));
            $Plugs[$Mac] = $InstanceId;
            $this->WriteAttributeString(self::Instances, (string) json_encode($Plugs));
        } finally {
            $this->unlock(self::Instances);
        }
    }

    /**
     * @return int[] Angemeldete Plug-Instanzen, MAC => InstanzID
     */
    private function Plugs(): array
    {
        $Plugs = json_decode($this->ReadAttributeString(self::Instances), true);
        return is_array($Plugs) ? $Plugs : [];
    }

    /**
     * MAC der benutzten Schnittstelle in einheitlicher Schreibweise. Gibt es die gewählte nicht (z. B. auf dem
     * Slave einer Replikation, die Einstellung kommt vom Master), ist es die erste vorhandene.
     */
    private function InterfaceMac(): string
    {
        $Value = trim($this->ReadPropertyString(IOProperty::NetworkInterface));
        $Mac = Scanner::NormalizeMac($Value);
        $Selected = ($Mac === '') ? $Value : $Mac;
        $Used = NetworkInterfaces::Resolve($Selected, NetworkInterfaces::ByMac(NetworkInterfaces::All()));
        if ($Used !== $Selected) {
            $this->SendDebug('Interface', $Selected . ' missing, using ' . $Used, 0);
        }
        return $Used;
    }

    /**
     * Kann die Instanz abfragen? Das gilt auch, wenn zuletzt kein Adapter geantwortet hat.
     */
    private function IsReady(): bool
    {
        return in_array($this->GetStatus(), [IS_ACTIVE, IOStatus::NoAnswer], true);
    }

    /**
     * Zählt Abfragen, bei denen kein einziger Adapter geantwortet hat. Meist ist dann die falsche Schnittstelle gewählt.
     *
     * @return bool false, wenn mehrmals in Folge kein Adapter geantwortet hat
     */
    private function CheckAnswers(array $Snapshot): bool
    {
        if (count($Snapshot[Snapshot::Adapters]) > 0) {
            $this->FailCount = 0;
            return true;
        }
        $this->FailCount = $this->FailCount + 1;
        return $this->FailCount < IOProperty::FailLimit;
    }

    /**
     * Sekunden, bis die nächste Abfrage erlaubt ist.
     */
    private function Remaining(): int
    {
        return max(0, IOProperty::MinInterval - (time() - $this->LastScan));
    }

    /**
     * Fragt alle Adapter ab, merkt das Abbild und sendet es an die Kinder.
     */
    private function RunScan(): bool
    {
        if (!$this->lock(self::Lock)) {
            echo $this->Translate('The IO instance is busy.') . PHP_EOL;
            return false;
        }
        try {
            $this->LastScan = time();
            $Client = new Client(
                NetworkInterfaces::Open($this->InterfaceMac()),
                max(100, $this->ReadPropertyInteger(IOProperty::Timeout))
            );
            $PortInterval = $this->ReadPropertyBoolean(IOProperty::Ports) ? max(IOProperty::MinInterval, $this->ReadPropertyInteger(IOProperty::PortInterval)) : 0;
            $Snapshot = Scanner::Run($Client, $this->Cache, $PortInterval, time());
        } catch (TransportException $Exception) {
            $this->SendDebug('Error', $Exception->getMessage(), 0);
            echo $this->Translate($Exception->getMessage()) . PHP_EOL;
            return false;
        } finally {
            $this->unlock(self::Lock);
        }
        $Cache = [];
        foreach ($Snapshot[Snapshot::Adapters] as $Adapter) {
            $Cache[$Adapter[Snapshot::Mac]] = array_intersect_key($Adapter, array_flip(Snapshot::Cached));
        }
        $this->Cache = $Cache;
        $this->Snapshot = $Snapshot;
        $Json = (string) json_encode($Snapshot);
        $this->SendDebug('Snapshot', $Json, 0);
        $Answered = $this->CheckAnswers($Snapshot);
        if ($Answered && ($this->GetStatus() === IOStatus::NoAnswer)) {
            $this->SetStatus(IS_ACTIVE);
        }
        $this->SendDataToChildren((string) json_encode(['DataID' => GUID::SendToChildren] + $Snapshot + [Snapshot::Instances => $this->Plugs()]));
        if (!$Answered) {
            // Erst nach dem Verteilen, damit die Kinder dieses Abbild noch von einer aktiven Instanz erhalten
            if ($this->GetStatus() !== IOStatus::NoAnswer) {
                $this->SetStatus(IOStatus::NoAnswer);
            }
            echo $this->Translate('No powerline adapter answers. Please check the network interface.') . PHP_EOL;
            return false;
        }
        return true;
    }
}
