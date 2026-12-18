<?php

declare(strict_types=1);

namespace SqueezeBox;

/**
 * @package       Squeezebox
 * @file          MessageHelper.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       4.24
 *
 */

/**
 * Hilfsfunktionen für Fehlermeldungen.
 *
 * Fehler werden per echo gemeldet, die Funktion gibt false zurück. Symcon reicht die Ausgabe an den Aufrufer weiter
 * (Frontend, Skript, Log). Ein Skript kann sie mit @PREFIX_Funktion() unterdrücken, innerhalb des Moduls wirkt @ nicht.
 */
trait MessageHelper
{
    /**
     * Quiet
     * Führt einen Aufruf aus und verwirft dabei ausgegebene Fehlermeldungen.
     * Ersatz für das Unterdrücken eigener Aufrufe per @, das ein echo nicht erfasst.
     *
     * @param  callable $Call
     * @return mixed Der Rückgabewert des Aufrufs.
     */
    protected function Quiet(callable $Call): mixed
    {
        ob_start();
        try {
            return $Call();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * CheckResponse
     * Meldet eine unerwartete Antwort des LMS, damit kein Aufruf ohne Meldung fehlschlägt.
     *
     * @param  bool $Expected True, wenn die Antwort der Erwartung entspricht.
     * @return bool $Expected
     */
    protected function CheckResponse(bool $Expected): bool
    {
        if (!$Expected) {
            echo $this->Translate('Unexpected response from LMS.') . PHP_EOL;
        }
        return $Expected;
    }
}
