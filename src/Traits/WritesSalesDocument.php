<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WritesSalesDocument.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Traits;

use Orgamax\Entities\Common\{Position, Positions};

/**
 * Schreibfelder, die Angebot und Auftrag gemeinsam haben (OfferCreateData,
 * OfferUpdateData, OrderCreateData). Die Listen gehen so hinaus, wie sie
 * übergeben werden.
 */
trait WritesSalesDocument {
    protected ?string $introductionText;

    protected ?string $conclusionText;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $articles;

    /** @var array<int, string>|null */
    protected ?array $columns;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $infoSectionFields;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $infoSectionCustomFields;

    /**
     * Felder, welche die Schreibrouten annehmen; eine gelesene Entität trägt
     * daneben Nummer, Summen, Zustand und Kundendaten.
     *
     * @return array<int, string>
     */
    abstract protected static function writeFields(): array;

    abstract public function getPositions(): ?Positions;

    /**
     * Body zum Anlegen und Ändern.
     *
     * @return array<string, mixed>
     */
    public function toWriteArray(): array {
        $body = array_intersect_key($this->toArray(), array_flip(static::writeFields()));

        $positions = $this->getPositions();
        if ($positions !== null) {
            $body['positions'] = array_map(static fn (Position $position): array => $position->toWriteArray(), $positions->getValues());
        }
        if (isset($body['deliveryConditionId']) && ctype_digit($body['deliveryConditionId'])) {
            // Gelesen kommt die ID als Text, geschrieben verlangt die Spec eine Zahl.
            $body['deliveryConditionId'] = (int) $body['deliveryConditionId'];
        }

        return $body;
    }

    /** Text über den Positionen. */
    public function getIntroductionText(): ?string {
        return $this->introductionText ?? null;
    }

    public function setIntroductionText(?string $introductionText): void {
        $this->introductionText = $introductionText;
    }

    /** Text unter den Positionen. */
    public function getConclusionText(): ?string {
        return $this->conclusionText ?? null;
    }

    public function setConclusionText(?string $conclusionText): void {
        $this->conclusionText = $conclusionText;
    }

    /**
     * Positionen aus vorhandenen Artikeln: id, amount und optional
     * discountPercent (Vorgabe: Rabatt des Kunden).
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function getArticles(): ?array {
        return $this->articles ?? null;
    }

    /**
     * @param array<int, array<string, mixed>>|null $articles
     */
    public function setArticles(?array $articles): void {
        $this->articles = $articles;
    }

    /**
     * Zusätzliche Spalten des Belegs, z. B. "vat" oder "discount".
     *
     * @return array<int, string>|null
     */
    public function getColumns(): ?array {
        return $this->columns ?? null;
    }

    /**
     * @param array<int, string>|null $columns
     */
    public function setColumns(?array $columns): void {
        $this->columns = $columns;
    }

    /**
     * Umbenannte Felder des Infoblocks: name und label.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function getInfoSectionFields(): ?array {
        return $this->infoSectionFields ?? null;
    }

    /**
     * @param array<int, array<string, mixed>>|null $infoSectionFields
     */
    public function setInfoSectionFields(?array $infoSectionFields): void {
        $this->infoSectionFields = $infoSectionFields;
    }

    /**
     * Eigene Felder des Infoblocks: label und value.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function getInfoSectionCustomFields(): ?array {
        return $this->infoSectionCustomFields ?? null;
    }

    /**
     * @param array<int, array<string, mixed>>|null $infoSectionCustomFields
     */
    public function setInfoSectionCustomFields(?array $infoSectionCustomFields): void {
        $this->infoSectionCustomFields = $infoSectionCustomFields;
    }
}
