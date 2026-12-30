<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace HomePlugAVPlug {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace HomePlugAVPlug {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace HomePlugAVPlug {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/VariableHelper.php') . '}');

require_once dirname(__DIR__) . '/libs/HomePlugAVModule.php';
require_once dirname(__DIR__) . '/libs/HomePlugAVTile.php';

use HomePlugAV\PlugProperty;
use HomePlugAV\Scanner;
use HomePlugAV\Snapshot;
use HomePlugAV\TileAction;
use HomePlugAV\Variables;

/**
 * HomePlug AV Plug: ein Powerline-Adapter mit Erreichbarkeit, Firmware, Rolle im Netz,
 * Raten je Gegenstelle und Zustand der LAN-Ports.
 *
 * Die Instanz sendet selbst nichts. Sie wertet das Abbild aus, das die IO-Instanz nach jeder
 * Abfrage an ihre Kinder sendet.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.00
 *
 * @property int   $FailCount Abfragen ohne Antwort in Folge
 * @property int   $LastTime  Zeitpunkt des zuletzt ausgewerteten Abbilds
 * @property array $State     letzter Zustand für die Kachel
 * @property array $Instances angemeldete Plug-Instanzen (MAC => InstanzID) für die Namen der Gegenstellen
 */
class HomePlugAVPlug extends IPSModuleStrict
{
    use \HomePlugAVPlug\DebugHelper;
    use \HomePlugAVPlug\BufferHelper;
    use \HomePlugAVPlug\VariableHelper;
    use \HomePlugAV\DefinedVariables;
    use \HomePlugAV\SnapshotReceiver;
    use \HomePlugAV\Tile;

    /** Höchste Zahl an LAN-Ports eines Adapters. */
    private const MaxPorts = 3;

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(PlugProperty::Mac, '');
        $this->RegisterPropertyBoolean(PlugProperty::RawRates, false);
        $this->RegisterPropertyBoolean(PlugProperty::PortVariables, false);
        $this->RegisterAttributeString(PlugProperty::Peers, '[]');
        $this->FailCount = 0;
        $this->LastTime = 0;
        $this->State = [];
        $this->Instances = [];
    }

    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        parent::ApplyChanges();
        $this->FailCount = 0;
        $this->LastTime = 0;
        $this->State = [];
        $Mac = $this->Mac();
        $this->SetSummary(($Mac === '') ? $this->ReadPropertyString(PlugProperty::Mac) : $Mac);
        foreach (Variables::Fixed as $Ident) {
            $this->RegisterDefinedVariable($Ident);
        }
        $this->MaintainPeers($this->Peers());
        if (!$this->ReadPropertyBoolean(PlugProperty::PortVariables)) {
            for ($Port = 1; $Port <= self::MaxPorts; $Port++) {
                $this->UnregisterVariable(sprintf(Variables::PortLink, $Port));
            }
        }
        $this->RegisterTile();
        if (trim($this->ReadPropertyString(PlugProperty::Mac)) === '') {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        if ($Mac === '') {
            $this->SetStatus(PlugProperty::StatusInvalidMac);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        // Letztes Abbild der IO-Instanz entkoppelt nachladen, damit nicht bis zur nächsten Abfrage gewartet wird
        $this->RegisterOnceTimer(PlugProperty::Load, 'IPS_RequestAction($_IPS["TARGET"], "' . PlugProperty::Load . '", true);');
    }

    /**
     * Interne Funktion des SDK.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->Load();
        }
    }

    /**
     * Interne Funktion des SDK.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case PlugProperty::Load:
                $this->Load();
                break;
            case TileAction::Reload:
                $this->PushTile();
                break;
        }
    }

    /**
     * Interne Funktion des SDK.
     * Abbild der IO-Instanz nach einer Abfrage.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Snapshot = json_decode($JSONString, true);
        if (is_array($Snapshot)) {
            $this->Process($Snapshot);
            $Mac = $this->Mac();
            if (($Mac !== '') && (($Snapshot[Snapshot::Instances][$Mac] ?? 0) !== $this->InstanceID)) {
                // Die IO-Instanz kennt diese Instanz noch nicht: entkoppelt anmelden
                $this->RegisterOnceTimer(PlugProperty::Load, 'IPS_RequestAction($_IPS["TARGET"], "' . PlugProperty::Load . '", true);');
            }
        }
        return '';
    }

    /**
     * Daten für die Kachel.
     */
    protected function GetTileData(): array
    {
        $State = $this->State;
        $State = is_array($State) ? $State : [];
        $Stations = [];
        foreach ($State['stations'] ?? [] as $Station) {
            $Station['name'] = $this->AdapterName($Station['mac']);
            $Stations[] = $Station;
        }
        return [
            'mac'       => $this->Mac(),
            'known'     => count($State) > 0,
            'reachable' => (bool) ($State['reachable'] ?? false),
            'time'      => (int) ($State['time'] ?? 0),
            'role'      => (int) ($State['role'] ?? -1),
            'firmware'  => (string) ($State['firmware'] ?? ''),
            'stations'  => $Stations,
            'ports'     => $State['ports'] ?? null
        ];
    }

    protected function GetTileTextKeys(): array
    {
        return [
            'Reachable', 'Not reachable', 'No network', 'Station', 'Proxy coordinator', 'Coordinator', 'No data yet', 'No remote station',
            'Transmit', 'Receive', 'LAN %d', 'Link', 'Speed', 'Connected', 'No link', 'half duplex', 'Last response: %s', 'Mbit/s'
        ];
    }

    protected function GetTileScriptFile(): string
    {
        return __DIR__ . '/tile.js';
    }

    /**
     * MAC des Adapters in einheitlicher Schreibweise, leer wenn nicht eingetragen oder ungültig.
     */
    private function Mac(): string
    {
        return Scanner::NormalizeMac($this->ReadPropertyString(PlugProperty::Mac));
    }

    /**
     * Holt das letzte Abbild von der IO-Instanz und wertet es aus.
     */
    private function Load(): void
    {
        $Mac = $this->Mac();
        if ($Mac === '') {
            return;
        }
        $Snapshot = $this->RequestSnapshot($Mac);
        if ($Snapshot !== null) {
            $this->Process($Snapshot);
        }
    }

    /**
     * Wertet ein Abbild aus: Statusvariablen setzen, Kachel aktualisieren.
     */
    private function Process(array $Snapshot): void
    {
        $this->RememberInstances($Snapshot);
        $Mac = $this->Mac();
        $Time = (int) ($Snapshot[Snapshot::Time] ?? 0);
        if (($Mac === '') || ($Time == 0) || ($Time == $this->LastTime)) {
            return;
        }
        $this->LastTime = $Time;
        $Adapter = Scanner::Find($Snapshot, $Mac);
        $State = $this->State;
        $State = is_array($State) ? $State : [];
        if (($Adapter === null) || !($Adapter[Snapshot::Reachable] ?? false)) {
            // Der Adapter hat nicht geantwortet oder keine Gegenstelle nennt ihn mehr
            $Fails = $this->FailCount + 1;
            $this->FailCount = $Fails;
            $this->SendDebug('No answer', $Fails, 0);
            if ($Fails >= PlugProperty::FailLimit) {
                $this->SetValue(Variables::Reachable, false);
                $State['reachable'] = false;
                $this->State = $State;
                // Bei jeder Abfrage ohne Antwort melden (die Instanz ist nicht der Aufrufer, daher über das Log)
                $this->LogMessage($this->Translate('The adapter does not answer.'), KL_ERROR);
                $this->PushTile();
            }
            return;
        }
        $this->FailCount = 0;
        $this->SetValue(Variables::Reachable, true);
        $this->SetValue(Variables::LastResponse, $Time);
        $this->SetValue(Variables::Role, (int) ($Adapter[Snapshot::Role] ?? -1));
        $Stations = $Adapter[Snapshot::Stations] ?? [];
        $this->SetValue(Variables::Stations, count($Stations));
        if (($Adapter[Snapshot::Firmware] ?? '') !== '') {
            $this->SetValue(Variables::Firmware, (string) $Adapter[Snapshot::Firmware]);
            $this->SetValue(Variables::Chip, (string) ($Adapter[Snapshot::Chip] ?? ''));
        }
        $this->UpdatePeers($Stations);
        $Ports = $Adapter[Snapshot::Ports] ?? null;
        if (is_array($Ports) && $this->ReadPropertyBoolean(PlugProperty::PortVariables)) {
            foreach ($Ports as $Port) {
                $Number = (int) $Port['Port'];
                if (($Number < 1) || ($Number > self::MaxPorts)) {
                    continue;
                }
                $this->SetValue($this->RegisterDefinedVariable(Variables::PortLink, $Number, null, $Number), (bool) $Port['Link']);
            }
        }
        $TileStations = [];
        foreach ($Stations as $Station) {
            $TileStations[] = ['mac' => $Station['Mac'], 'tx' => (int) $Station['Tx'], 'rx' => (int) $Station['Rx']];
        }
        $this->State = [
            'reachable' => true,
            'time'      => $Time,
            'role'      => (int) ($Adapter[Snapshot::Role] ?? -1),
            'firmware'  => (string) ($Adapter[Snapshot::Firmware] ?? ''),
            'stations'  => $TileStations,
            'ports'     => is_array($Ports) ? $Ports : null
        ];
        $this->PushTile();
    }

    /**
     * Setzt die Raten je Gegenstelle. Neue Gegenstellen erhalten Variablen, fehlende gehen auf 0.
     *
     * @param array[] $Stations Gegenstellen aus dem Abbild
     */
    private function UpdatePeers(array $Stations): void
    {
        $Peers = $this->Peers();
        $Seen = [];
        foreach ($Stations as $Station) {
            $Mac = (string) $Station['Mac'];
            $Seen[$Mac] = $Station;
            if (!in_array($Mac, $Peers, true)) {
                $Peers[] = $Mac;
                $this->WriteAttributeString(PlugProperty::Peers, (string) json_encode($Peers));
                $this->MaintainPeers($Peers);
            }
        }
        $Raw = $this->ReadPropertyBoolean(PlugProperty::RawRates);
        foreach ($Peers as $Mac) {
            $Ident = Scanner::MacIdent($Mac);
            $Station = $Seen[$Mac] ?? ['Tx' => 0, 'Rx' => 0, 'TxRaw' => 0, 'RxRaw' => 0];
            $this->SetValue(sprintf(Variables::TxRate, $Ident), (int) $Station['Tx']);
            $this->SetValue(sprintf(Variables::RxRate, $Ident), (int) $Station['Rx']);
            if ($Raw) {
                $this->SetValue(sprintf(Variables::TxRateRaw, $Ident), (int) $Station['TxRaw']);
                $this->SetValue(sprintf(Variables::RxRateRaw, $Ident), (int) $Station['RxRaw']);
            }
        }
    }

    /**
     * Legt die Variablen der bekannten Gegenstellen an; die Rohwerte nur mit der Eigenschaft RawRates.
     *
     * @param string[] $Peers MACs der Gegenstellen
     */
    private function MaintainPeers(array $Peers): void
    {
        $Raw = $this->ReadPropertyBoolean(PlugProperty::RawRates);
        foreach ($Peers as $Index => $Mac) {
            $Ident = Scanner::MacIdent($Mac);
            // Der Name wird nur beim Anlegen vergeben, danach gehört er dem Nutzer.
            // Andere Instanzen erst ansprechen, wenn der Kernel bereit ist.
            $Name = (IPS_GetKernelRunlevel() == KR_READY) ? $this->AdapterName($Mac) : $Mac;
            foreach (Variables::RateTemplates as $Template) {
                if (in_array($Template, Variables::RawTemplates, true) && !$Raw) {
                    $this->UnregisterVariable(sprintf($Template, $Ident));
                    continue;
                }
                $this->RegisterDefinedVariable($Template, $Ident, $Name, $Index * 10);
            }
        }
    }

    /**
     * @return string[] MACs der Gegenstellen, für die es Variablen gibt
     */
    private function Peers(): array
    {
        $Peers = json_decode($this->ReadAttributeString(PlugProperty::Peers), true);
        return is_array($Peers) ? array_values(array_filter($Peers, 'is_string')) : [];
    }
}
