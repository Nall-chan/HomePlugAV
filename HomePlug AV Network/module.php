<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace HomePlugAVNetwork {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace HomePlugAVNetwork {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/BufferHelper.php') . '}');

require_once dirname(__DIR__) . '/libs/HomePlugAVModule.php';
require_once dirname(__DIR__) . '/libs/HomePlugAVTile.php';

use HomePlugAV\NetworkProperty;
use HomePlugAV\Snapshot;
use HomePlugAV\TileAction;
use HomePlugAV\Variables;

/**
 * HomePlug AV Netzwerk: ein Powerline-Netz mit Koordinator, Zahl der Adapter und der niedrigsten Rate.
 * Die Kachel zeigt alle Adapter und die Raten je Strecke.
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
 * @property int   $LastTime Zeitpunkt des zuletzt ausgewerteten Abbilds
 * @property array $State    letzter Zustand für die Kachel
 * @property array $Instances angemeldete Plug-Instanzen (MAC => InstanzID) für die Namen der Adapter
 */
class HomePlugAVNetwork extends IPSModuleStrict
{
    use \HomePlugAVNetwork\DebugHelper;
    use \HomePlugAVNetwork\BufferHelper;
    use \HomePlugAV\DefinedVariables;
    use \HomePlugAV\SnapshotReceiver;
    use \HomePlugAV\Tile;

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(NetworkProperty::NetworkID, '');
        $this->LastTime = 0;
        $this->State = [];
        $this->Instances = [];
    }

    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        parent::ApplyChanges();
        $this->LastTime = 0;
        $this->State = [];
        $NetworkId = $this->NetworkId();
        $this->SetSummary($NetworkId);
        foreach (Variables::NetworkFixed as $Ident) {
            $this->RegisterDefinedVariable($Ident);
        }
        $this->RegisterTile();
        if ($NetworkId === '') {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        // Letztes Abbild der IO-Instanz entkoppelt nachladen, damit nicht bis zur nächsten Abfrage gewartet wird
        $this->RegisterOnceTimer(NetworkProperty::Load, 'IPS_RequestAction($_IPS["TARGET"], "' . NetworkProperty::Load . '", true);');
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
            case NetworkProperty::Load:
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
        $Names = [];
        $Adapters = [];
        foreach ($State['adapters'] ?? [] as $Adapter) {
            $Names[$Adapter['mac']] = $this->AdapterName($Adapter['mac']);
            $Adapter['name'] = $Names[$Adapter['mac']];
            $Adapters[] = $Adapter;
        }
        $Links = [];
        foreach ($State['links'] ?? [] as $Link) {
            $Link['fromName'] = $Names[$Link['from']] ?? $Link['from'];
            $Link['toName'] = $Names[$Link['to']] ?? $Link['to'];
            $Links[] = $Link;
        }
        return [
            'known'    => count($State) > 0,
            'time'     => (int) ($State['time'] ?? 0),
            'adapters' => $Adapters,
            'links'    => $Links
        ];
    }

    protected function GetTileTextKeys(): array
    {
        return ['Adapters', 'Links', 'Lowest rate', 'No data yet', 'No link', 'Not reachable', 'No network', 'Station', 'Proxy coordinator', 'Coordinator', 'Last response: %s', 'Mbit/s'];
    }

    protected function GetTileScriptFile(): string
    {
        return __DIR__ . '/tile.js';
    }

    /**
     * Kennung des Netzes in einheitlicher Schreibweise.
     */
    private function NetworkId(): string
    {
        return strtoupper(trim($this->ReadPropertyString(NetworkProperty::NetworkID)));
    }

    /**
     * Holt das letzte Abbild von der IO-Instanz und wertet es aus.
     */
    private function Load(): void
    {
        if ($this->NetworkId() === '') {
            return;
        }
        $Snapshot = $this->RequestSnapshot();
        if ($Snapshot !== null) {
            $this->Process($Snapshot);
        }
    }

    /**
     * Wertet ein Abbild aus: Adapter und Strecken des eigenen Netzes sammeln, Statusvariablen setzen.
     */
    private function Process(array $Snapshot): void
    {
        $this->RememberInstances($Snapshot);
        $NetworkId = $this->NetworkId();
        $Time = (int) ($Snapshot[Snapshot::Time] ?? 0);
        if (($NetworkId === '') || ($Time == 0) || ($Time == $this->LastTime)) {
            return;
        }
        $this->LastTime = $Time;
        $Answered = [];
        foreach ($Snapshot[Snapshot::Adapters] ?? [] as $Adapter) {
            if (($Adapter[Snapshot::Reachable] ?? false) && (strtoupper((string) ($Adapter[Snapshot::NetworkID] ?? '')) === $NetworkId)) {
                $Answered[$Adapter[Snapshot::Mac]] = $Adapter;
            }
        }
        if (count($Answered) == 0) {
            // Kein Adapter dieses Netzes hat geantwortet: Werte bleiben stehen, die Kachel zeigt alle als nicht erreichbar
            $State = $this->State;
            if (is_array($State) && isset($State['adapters'])) {
                foreach ($State['adapters'] as $Index => $Adapter) {
                    $State['adapters'][$Index]['reachable'] = false;
                }
                $this->State = $State;
                $this->PushTile();
            }
            return;
        }
        $Adapters = [];
        $Rates = [];
        $Coordinator = '';
        foreach ($Answered as $Mac => $Adapter) {
            $Adapters[$Mac] = ['mac' => $Mac, 'reachable' => true, 'role' => (int) ($Adapter[Snapshot::Role] ?? -1)];
            if ($Coordinator === '') {
                $Coordinator = (string) ($Adapter[Snapshot::Coordinator] ?? '');
            }
            foreach ($Adapter[Snapshot::Stations] ?? [] as $Station) {
                // Die eigene Senderate des Adapters ist die Rate der Strecke in diese Richtung
                $Rates[$Mac][$Station['Mac']] = (int) $Station['Tx'];
                // Die Empfangsrate gilt nur, solange die Gegenstelle ihre Senderate nicht selbst meldet
                $Rates[$Station['Mac']][$Mac] ??= (int) $Station['Rx'];
                $Adapters[$Station['Mac']] ??= ['mac' => $Station['Mac'], 'reachable' => false, 'role' => -1];
            }
        }
        foreach ($Answered as $Mac => $Adapter) {
            foreach ($Adapter[Snapshot::Stations] ?? [] as $Station) {
                $Rates[$Mac][$Station['Mac']] = (int) $Station['Tx'];
            }
        }
        ksort($Adapters);
        $Links = [];
        $Lowest = null;
        foreach (array_keys($Adapters) as $From) {
            foreach (array_keys($Adapters) as $To) {
                if (($From >= $To) || (!isset($Rates[$From][$To]) && !isset($Rates[$To][$From]))) {
                    continue;
                }
                $Forward = $Rates[$From][$To] ?? 0;
                $Backward = $Rates[$To][$From] ?? 0;
                $Links[] = ['from' => $From, 'to' => $To, 'tx' => $Forward, 'rx' => $Backward];
                $Lowest = ($Lowest === null) ? min($Forward, $Backward) : min($Lowest, $Forward, $Backward);
            }
        }
        $this->SetValue(Variables::Coordinator, $Coordinator);
        $this->SetValue(Variables::Adapters, count($Adapters));
        if ($Lowest !== null) {
            $this->SetValue(Variables::LowestRate, $Lowest);
        }
        $this->State = ['time' => $Time, 'adapters' => array_values($Adapters), 'links' => $Links];
        $this->PushTile();
    }
}
