<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WritesResources.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Traits;

use APIToolkit\Contracts\Interfaces\NamedEntityInterface;
use Throwable;

/**
 * Gemeinsames der Schreibvorgänge.
 *
 * Jeder 2xx-Status heißt: ausgeführt. Welchen davon die API je Operation
 * nennt, folgt keinem System und hat sich schon geändert (docs/NOTES.md). Ein
 * anderer Erfolgsstatus oder eine nicht lesbare Antwort wird deshalb nicht zur
 * Ausnahme — der Aufrufer hielte den Vorgang für gescheitert und sendete ihn
 * noch einmal. Er kehrt normal zurück, nur ohne Daten.
 */
trait WritesResources {
    /**
     * Erwartete Statuscodes eines Schreibvorgangs.
     *
     * @return array<int, int>
     */
    protected static function anySuccess(): array {
        return range(200, 299);
    }

    /**
     * Request-Optionen für das Ändern einer Partei: Ein Ansprechpartner ohne
     * id wird dabei angelegt. Wiederholte der Client das PUT nach einem
     * Verbindungsabbruch, entstünde er doppelt.
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    protected static function updateOptions(array $body): array {
        $contactPersons = is_array($body['contactPersons'] ?? null) ? $body['contactPersons'] : [];
        foreach ($contactPersons as $contactPerson) {
            if (is_array($contactPerson) && !isset($contactPerson['id'])) {
                return ['idempotent' => false];
            }
        }

        return [];
    }

    /**
     * Die Antwort als Entität — null, wenn sie leer oder nicht lesbar ist.
     *
     * @template T of NamedEntityInterface
     *
     * @param class-string<T> $entityClass
     * @param (callable(array<array-key, mixed>): (array<array-key, mixed>|null))|null $normalize Bringt den dekodierten Body in die Form der Entität
     * @return T|null
     */
    protected static function answerOrNull(string $entityClass, string $body, ?callable $normalize = null): ?NamedEntityInterface {
        // "success" setzt das api-toolkit für 204 ein.
        if ($body === '' || $body === '[]' || $body === 'success') {
            return null;
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($decoded) && $normalize !== null) {
                $decoded = $normalize($decoded);
            }

            if (is_array($decoded)) {
                return $entityClass::fromArray($decoded, self::$logger);
            }
        } catch (Throwable $e) {
            self::logWarning('orgaMAX executed the request, but the answer is not readable: ' . $e->getMessage());

            return null;
        }

        self::logWarning('orgaMAX executed the request, but the answer is not an object or a list.');

        return null;
    }

    /**
     * Wie {@see answerOrNull()}, für Rückgabetypen ohne null: Ohne lesbare
     * Antwort kommt eine leere Entität (getData() === null bzw. leere Liste).
     *
     * @template T of NamedEntityInterface
     *
     * @param class-string<T> $entityClass
     * @return T
     */
    protected static function answer(string $entityClass, string $body): NamedEntityInterface {
        return self::answerOrNull($entityClass, $body) ?? $entityClass::fromArray([], self::$logger);
    }
}
