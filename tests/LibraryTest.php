<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/Validator.php';

class LibraryTest extends TestCaseSymconValidation
{
    public function testValidateLibrary(): void
    {
        $this->validateLibrary(__DIR__ . '/..');
    }

    public function testValidateIO(): void
    {
        $this->validateModule(__DIR__ . '/../HomePlug AV IO');
    }

    public function testValidatePlug(): void
    {
        $this->validateModule(__DIR__ . '/../HomePlug AV Plug');
    }

    public function testValidateNetwork(): void
    {
        $this->validateModule(__DIR__ . '/../HomePlug AV Network');
    }

    public function testValidateConfigurator(): void
    {
        $this->validateModule(__DIR__ . '/../HomePlug AV Configurator');
    }
}
