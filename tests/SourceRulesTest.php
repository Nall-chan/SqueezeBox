<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Prüft Regeln am Quelltext, die die Test-Stubs nicht aufdecken können.
 */
class SourceRulesTest extends TestCase
{
    /** Fehler werden per echo gemeldet: trigger_error hängt im Skript zusätzlich „Notice: … in module.php“ an. */
    public function testNoTriggerError(): void
    {
        foreach (self::sources() as $File => $Code) {
            $this->assertSame(0, preg_match('/\btrigger_error\s*\(/', $Code), $File . ' nutzt trigger_error');
        }
    }

    /** Einen eigenen Fehler-Handler brauchen nur die Batterie (Meldungen der phpseclib) und die Kachel (Warnungen beim Laden defekter Bilder). */
    public function testNoErrorHandler(): void
    {
        foreach (self::sources() as $File => $Code) {
            if (in_array($File, ['SqueezeBoxDeviceBattery/module.php', 'libs/SqueezeBoxTile.php'])) {
                continue;
            }
            $this->assertStringNotContainsString('set_error_handler', $Code, $File);
        }
    }

    /** @ unterdrückt kein echo; eigene Aufrufe laufen deshalb über Quiet(). */
    public function testNoSuppressedOwnCalls(): void
    {
        foreach (self::sources() as $File => $Code) {
            $this->assertSame(0, preg_match('/@\$this->/', $Code), $File . ' nutzt @$this->');
        }
    }

    /**
     * Vor KR_READY ist die Instanz-Schnittstelle fremder Instanzen nicht verfügbar. Jedes Modul, das Eigenschaften
     * anderer Instanzen liest, prüft deshalb den Runlevel; die Stubs liefern immer KR_READY.
     */
    public function testKernelRunlevelGuard(): void
    {
        foreach (self::sources() as $File => $Code) {
            if (!str_ends_with($File, '/module.php') || (preg_match('/\bIPS_Get(Property|Configuration)\s*\(/', $Code) !== 1)) {
                continue;
            }
            $this->assertStringContainsString('IPS_GetKernelRunlevel()', $Code, $File);
        }
        // Splitter und Konfigurator lesen in RegisterParent den Host des IO; FM_CONNECT trifft schon beim Start ein.
        foreach (['LMSSplitter/module.php', 'LMSConfigurator/module.php'] as $File) {
            $this->assertMatchesRegularExpression(
                '/IPS_GetKernelRunlevel\(\) == KR_READY\)\) \{\s+\$this->IOMessageSink\(/',
                self::sources()[$File],
                $File . ': MessageSink ohne Schutz'
            );
        }
        // Das Discovery liest beim Aufbau des Formulars die vorhandenen Konfiguratoren.
        $this->assertMatchesRegularExpression(
            '/function GetConfigurationForm\(\): string\s+\{[^}]*IPS_GetKernelRunlevel\(\) != KR_READY/',
            self::sources()['LMSDiscovery/module.php'],
            'Discovery: GetConfigurationForm ohne Schutz'
        );
    }

    /** Die README jedes Moduls listet genau die Profile, die das Modul für Statusvariablen nutzt. */
    public function testReadmesListUsedProfiles(): void
    {
        $Root = dirname(__DIR__);
        foreach (glob($Root . '/*/module.php') as $ModuleFile) {
            $Code = file_get_contents($ModuleFile);
            preg_match_all('/RegisterVariable\w+\(\s*\\\\SqueezeBox\\\\\w+\\\\Variables::\w+,\s*[^,]+,\s*\'(~[\w.]+)\'/', $Code, $Matches);
            $Used = array_unique($Matches[1]);
            sort($Used);
            $Readme = file_get_contents(dirname($ModuleFile) . '/README.md');
            $Listed = [];
            if (preg_match('/Folgende Profile werden genutzt:(.*?)\n\n(?!\|)/s', $Readme, $Table) === 1) {
                preg_match_all('/\|\s*`(~[\w.]+)`\s*\|/', $Table[1], $Rows);
                $Listed = array_unique($Rows[1]);
                sort($Listed);
            }
            $this->assertSame($Used, $Listed, basename(dirname($ModuleFile)) . ': Profiltabelle der README');
        }
    }
    /**
     * Alle eigenen PHP-Dateien der Library (ohne Submodule).
     *
     * @return string[] Pfad relativ zum Hauptordner => Inhalt.
     */
    private static function sources(): array
    {
        $Root = dirname(__DIR__);
        $Sources = [];
        foreach (array_merge(glob($Root . '/*/module.php'), glob($Root . '/libs/*.php')) as $File) {
            $Sources[str_replace('\\', '/', substr($File, strlen($Root) + 1))] = file_get_contents($File);
        }
        return $Sources;
    }
}
