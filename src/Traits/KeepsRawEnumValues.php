<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KeepsRawEnumValues.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Traits;

use BackedEnum;
use ReflectionNamedType;

/**
 * Hält Werte fest, die ein Enum des SDK nicht kennt. Der Getter der Property
 * liefert dafür null; getRawEnumValue() sagt, ob die API nichts oder etwas
 * Neues geschickt hat.
 */
trait KeepsRawEnumValues {
    /** @var array<string, string> Property → Wert, den das Enum nicht kennt */
    protected array $unknownEnumValues = [];

    /**
     * Der Wert einer Enum-Property, wie ihn die API schreibt — auch wenn das
     * Enum ihn nicht kennt. null, wenn keiner gelesen oder gesetzt wurde.
     */
    public function getRawEnumValue(string $property): ?string {
        $value = $this->{$property} ?? null;

        return $value instanceof BackedEnum ? (string) $value->value : $this->unknownEnumValues[$property] ?? null;
    }

    protected function handleComplexType(string $key, mixed $val, ReflectionNamedType $type): void {
        parent::handleComplexType($key, $val, $type);

        unset($this->unknownEnumValues[$key]);
        if (is_subclass_of($type->getName(), BackedEnum::class) && $this->{$key} === null && is_scalar($val)) {
            $this->unknownEnumValues[$key] = (string) $val;
        }
    }

    protected function getEntityProperties(bool $noNullValues = false): array {
        return array_diff_key(parent::getEntityProperties($noNullValues), ['unknownEnumValues' => true]);
    }
}
