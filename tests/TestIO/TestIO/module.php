<?php

declare(strict_types=1);

/**
 * IO-Instanz für Tests: liefert ein vorgegebenes Abbild, ohne Netzwerkzugriff.
 */
class HomePlugAVTestIO extends IPSModuleStrict
{
    public static array $Snapshot = ['Time' => 0, 'Adapters' => []];
    /** Angemeldete Plug-Instanzen, MAC => InstanzID. */
    public static array $Instances = [];

    public function Create(): void
    {
        parent::Create();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetStatus(IS_ACTIVE);
    }

    public function ForwardData(string $JSONString): string
    {
        $Data = json_decode($JSONString, true);
        if (isset($Data['Mac'])) {
            self::$Instances[$Data['Mac']] = $Data['Instance'];
        }
        return (string) json_encode(self::$Snapshot + ['Instances' => self::$Instances]);
    }

    public function Send(): void
    {
        $this->SendDataToChildren((string) json_encode(['DataID' => '{F44372CD-79A3-3BEB-56FD-AD771D3D5C1D}'] + self::$Snapshot + ['Instances' => self::$Instances]));
    }
}
