<?php

declare(strict_types=1);

/**
 * @package       HomePlugAV
 * @file          HomePlugAVTile.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.00
 *
 * Instanz-Kacheln für die Kachel-Visualisierung (HTML-SDK).
 * Grundlage aus der Omada-Library desselben Autors (libs/OmadaTile.php).
 */

namespace HomePlugAV;

/**
 * Aktionen und Werte der Kacheln.
 */
class TileAction
{
    /** Kachel fordert beim Start ihre Daten an. */
    public const Reload = 'TileReload';

    /** Werte der Kernel-Konstanten (als eigene Konstanten, weil sie vor Symcon 9.1 fehlen). */
    public const VisualizationTypeHtml = 1;
    public const VisualizationTypeHtmlFullscreen = 2;
}

/**
 * Instanz-Kachel: Gerüst `libs/tile/tile.html`, gemeinsame Bausteine `tile.css`/`tile.js` und das
 * Skript des Moduls (`tile.js` im Modulordner). Daten liefert das Modul über `GetTileData()`; die Kachel
 * erhält sie beim Aufbau eingebettet und danach per `UpdateVisualizationValue` (`PushTile()`).
 */
trait Tile
{
    /**
     * Flags für JSON, das in eine Script-Umgebung der Kachel eingebettet wird.
     */
    private static int $TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * Texte der gemeinsamen Bausteine (tile.js).
     *
     * @var string[]
     */
    private static array $TileCoreTexts = ['Cancel', 'OK', 'Close'];

    /**
     * Interne Funktion des SDK.
     * Liefert die Kachel mit den aktuellen Daten.
     */
    public function GetVisualizationTile(): string
    {
        $Config = [
            'instance' => $this->InstanceID,
            'texts'    => $this->GetTileTexts(),
            'data'     => $this->GetTileData()
        ];
        $Dir = __DIR__ . '/tile/';
        return strtr((string) file_get_contents($Dir . 'tile.html'), [
            '/*CONFIG*/null' => json_encode($Config, self::$TileJsonFlags),
            '/*STYLE*/'      => (string) file_get_contents($Dir . 'tile.css'),
            '/*CORE*/'       => (string) file_get_contents($Dir . 'tile.js'),
            '/*MODULE*/'     => (string) file_get_contents($this->GetTileScriptFile())
        ]);
    }

    /**
     * Daten des Moduls für die Kachel.
     */
    abstract protected function GetTileData(): array;

    /**
     * Englische Texte des Modulskripts (Schlüssel für translate() der Kachel, Rückfall ohne Visu).
     *
     * @return string[]
     */
    abstract protected function GetTileTextKeys(): array;

    /**
     * Pfad zum Skript des Moduls.
     */
    abstract protected function GetTileScriptFile(): string;

    /**
     * Meldet die Instanz als Kachel an; ab 9.1 auch maximiert (HTML im Vollbild).
     */
    protected function RegisterTile(): void
    {
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? TileAction::VisualizationTypeHtmlFullscreen : TileAction::VisualizationTypeHtml);
    }

    /**
     * Sendet die aktuellen Daten an die Kachel.
     */
    protected function PushTile(): void
    {
        $this->UpdateVisualizationValue((string) json_encode(['type' => 'state', 'data' => $this->GetTileData()], self::$TileJsonFlags));
    }

    /**
     * Übersetzte Texte der Kachel (Rückfall, wenn translate() der Visu fehlt).
     *
     * @return string[] Englischer Text => übersetzter Text
     */
    private function GetTileTexts(): array
    {
        $Texts = [];
        foreach (array_merge(self::$TileCoreTexts, $this->GetTileTextKeys()) as $Text) {
            $Texts[$Text] = $this->Translate($Text);
        }
        return $Texts;
    }
}
