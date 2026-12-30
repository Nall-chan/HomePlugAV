<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/HomePlugAVModule.php';

use HomePlugAV\HelperProcess;
use HomePlugAV\TransportException;
use PHPUnit\Framework\TestCase;

/**
 * Hilfsprogramm für Windows. Hier wird nie ein Paket gesendet.
 */
class HelperProcessTest extends TestCase
{
    public function testUnknownInterfaceIsReported(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage(HelperProcess::IsSupported() ? TransportException::InterfaceMissing : TransportException::NotSupported);
        new HelperProcess('{00000000-0000-0000-0000-000000000000}');
    }

    /**
     * Die Liste im Hilfsprogramm muss der Liste des Encoders entsprechen.
     */
    public function testHelperAllowsSameRequestsAsEncoder(): void
    {
        $Source = (string) file_get_contents(__DIR__ . '/../.helper/src/frame.rs');
        preg_match('/const ALLOWED.*?= \[(.*?)\n\];/s', $Source, $Match);
        preg_match_all('/&\[([^\]]*)\]/', $Match[1], $Heads);
        $Helper = array_map(fn (string $Head): string => implode('', array_map(fn (string $Byte): string => chr((int) intval(trim($Byte), 0)), explode(',', $Head))), $Heads[1]);
        $Encoder = [];
        foreach (HomePlugAV\MMType::Allowed as $Type => $Versions) {
            foreach ($Versions as $Version) {
                foreach (HomePlugAV\MMType::AllowedPayloads[$Type] as $Payload) {
                    $Encoder[] = "\x88\xE1" . chr($Version) . pack('v', $Type) . ($Version == 1 ? "\x00\x00" : '') . "\x00\xB0\x52" . $Payload;
                }
            }
        }
        $this->assertEqualsCanonicalizing(array_map('bin2hex', $Encoder), array_map('bin2hex', $Helper));
    }
}
