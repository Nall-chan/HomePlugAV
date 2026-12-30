<?php

declare(strict_types=1);

eval('declare(strict_types=1);namespace HomePlugAVConfigurator {?>' . file_get_contents(dirname(__DIR__) . '/libs/helper/DebugHelper.php') . '}');

require_once dirname(__DIR__) . '/libs/HomePlugAVModule.php';

use HomePlugAV\GUID;
use HomePlugAV\Network;
use HomePlugAV\NetworkProperty;
use HomePlugAV\PlugProperty;
use HomePlugAV\Scanner;
use HomePlugAV\Snapshot;

/**
 * HomePlug AV Konfigurator: zeigt die gefundenen Powerline-Netze mit ihren Adaptern und legt
 * Netzwerk- und Plug-Instanzen an. Die Daten kommen aus dem letzten Abbild der IO-Instanz.
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.00
 */
class HomePlugAVConfigurator extends IPSModuleStrict
{
    use \HomePlugAVConfigurator\DebugHelper;
    use \HomePlugAV\SnapshotReceiver;

    private const Roles = [
        Network::RoleStation          => 'Station',
        Network::RoleProxyCoordinator => 'Proxy coordinator',
        Network::RoleCoordinator      => 'Coordinator'
    ];

    public function Create(): void
    {
        parent::Create();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetStatus(IS_ACTIVE);
    }

    /**
     * Interne Funktion des SDK.
     * Füllt die Liste mit den Netzen und Adaptern der IO-Instanz und den vorhandenen Instanzen.
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return (string) json_encode($Form);
        }
        $Snapshot = $this->RequestSnapshot();
        $Actions = $Form['actions'];
        foreach ($Actions as $Index => $Action) {
            if (($Action['name'] ?? '') === 'NoData') {
                $Actions[$Index]['visible'] = $Snapshot === null;
            }
            if (($Action['name'] ?? '') === 'Devices') {
                $Actions[$Index]['values'] = $this->Values($Snapshot ?? []);
            }
        }
        $Form['actions'] = $Actions;
        $this->SendDebug('Form', (string) json_encode($Form), 0);
        return (string) json_encode($Form);
    }

    /**
     * Zeilen des Konfigurators: je Netz eine Zeile, darunter dessen Adapter.
     */
    private function Values(array $Snapshot): array
    {
        $Parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $NetworkInstances = $this->Instances(GUID::Network, NetworkProperty::NetworkID, $Parent, fn (string $Value): string => strtoupper(trim($Value)));
        $PlugInstances = $this->Instances(GUID::Plug, PlugProperty::Mac, $Parent, fn (string $Value): string => Scanner::NormalizeMac($Value));

        // Netze und ihre Adapter aus dem Abbild: Adapter ohne Antwort gehören zum Netz dessen, der sie nennt
        $Networks = [];
        $Adapters = [];
        foreach ($Snapshot[Snapshot::Adapters] ?? [] as $Adapter) {
            if (!($Adapter[Snapshot::Reachable] ?? false)) {
                continue;
            }
            $NetworkId = strtoupper((string) ($Adapter[Snapshot::NetworkID] ?? ''));
            $Networks[$NetworkId] = true;
            $Adapters[$Adapter[Snapshot::Mac]] = [
                'Network'  => $NetworkId,
                'Firmware' => (string) ($Adapter[Snapshot::Firmware] ?? ''),
                'Role'     => $this->Translate(self::Roles[$Adapter[Snapshot::Role] ?? -1] ?? 'No network')
            ];
        }
        foreach ($Snapshot[Snapshot::Adapters] ?? [] as $Adapter) {
            foreach ($Adapter[Snapshot::Stations] ?? [] as $Station) {
                $Adapters[$Station['Mac']] ??= [
                    'Network'  => strtoupper((string) ($Adapter[Snapshot::NetworkID] ?? '')),
                    'Firmware' => '',
                    'Role'     => $this->Translate('Not reachable')
                ];
            }
        }

        $Values = [];
        $Id = 1;
        $Rows = [];
        foreach (array_keys($Networks) as $NetworkId) {
            if ($NetworkId === '') {
                continue;
            }
            $InstanceId = $NetworkInstances[$NetworkId] ?? 0;
            unset($NetworkInstances[$NetworkId]);
            $Rows[$NetworkId] = $Id;
            $Values[] = [
                'id'         => $Id++,
                'expanded'   => true,
                'name'       => ($InstanceId > 0) ? IPS_GetName($InstanceId) : $this->Translate('Powerline network'),
                'address'    => $NetworkId,
                'firmware'   => '',
                'role'       => $this->Translate('Network'),
                'instanceID' => $InstanceId,
                'create'     => [
                    'moduleID'      => GUID::Network,
                    'configuration' => [NetworkProperty::NetworkID => $NetworkId],
                    'name'          => $this->Translate('Powerline network')
                ]
            ];
        }
        ksort($Adapters);
        foreach ($Adapters as $Mac => $Adapter) {
            $InstanceId = $PlugInstances[$Mac] ?? 0;
            unset($PlugInstances[$Mac]);
            $Row = [
                'id'         => $Id++,
                'name'       => ($InstanceId > 0) ? IPS_GetName($InstanceId) : $this->Translate('Powerline adapter'),
                'address'    => $Mac,
                'firmware'   => $Adapter['Firmware'],
                'role'       => $Adapter['Role'],
                'instanceID' => $InstanceId,
                'create'     => [
                    'moduleID'      => GUID::Plug,
                    'configuration' => [PlugProperty::Mac => $Mac, PlugProperty::RawRates => false, PlugProperty::PortVariables => false],
                    'name'          => $this->Translate('Powerline adapter') . ' ' . $Mac
                ]
            ];
            if (isset($Rows[$Adapter['Network']])) {
                $Row['parent'] = $Rows[$Adapter['Network']];
            }
            $Values[] = $Row;
        }
        // Instanzen, die es in Symcon gibt, die aber kein Adapter mehr meldet (ohne create: rot)
        foreach ($NetworkInstances as $NetworkId => $InstanceId) {
            $Values[] = ['id' => $Id++, 'name' => IPS_GetName($InstanceId), 'address' => $NetworkId, 'firmware' => '', 'role' => $this->Translate('Network'), 'instanceID' => $InstanceId];
        }
        foreach ($PlugInstances as $Mac => $InstanceId) {
            $Values[] = ['id' => $Id++, 'name' => IPS_GetName($InstanceId), 'address' => $Mac, 'firmware' => '', 'role' => '', 'instanceID' => $InstanceId];
        }
        return $Values;
    }

    /**
     * Instanzen eines Moduls an derselben IO-Instanz.
     *
     * @param callable $Normalize bringt den Wert der Eigenschaft in die Schreibweise des Abbilds
     *
     * @return int[] Wert der Eigenschaft => Instanz-ID
     */
    private function Instances(string $ModuleId, string $Property, int $Parent, callable $Normalize): array
    {
        $Result = [];
        foreach (IPS_GetInstanceListByModuleID($ModuleId) as $InstanceId) {
            if (IPS_GetInstance($InstanceId)['ConnectionID'] != $Parent) {
                continue;
            }
            $Value = @IPS_GetProperty($InstanceId, $Property);
            if (!is_string($Value)) {
                continue;
            }
            $Key = $Normalize($Value);
            $Result[($Key === '') ? $Value : $Key] = $InstanceId;
        }
        return $Result;
    }
}
