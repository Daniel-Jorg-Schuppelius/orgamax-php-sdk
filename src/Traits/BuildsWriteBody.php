<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BuildsWriteBody.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Traits;

/**
 * Trennt den Schreib-Body vom vollständigen Abbild einer Entität: Aus einem
 * GET gelesen trägt sie auch Felder, die orgaMAX vergibt oder berechnet.
 */
trait BuildsWriteBody {
    /**
     * Felder, die sich über die API nicht setzen lassen.
     *
     * @return array<int, string>
     */
    abstract protected static function readOnlyFields(): array;

    /**
     * Body zum Anlegen und Ändern. Felder mit null fehlen darin; zum Leeren
     * nehmen die update()-Methoden der Endpoints $overrides.
     *
     * @return array<string, mixed>
     */
    public function toWriteArray(): array {
        return array_diff_key($this->toArray(), array_flip(static::readOnlyFields()));
    }
}
