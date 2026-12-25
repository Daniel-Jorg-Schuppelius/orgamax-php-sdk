<?php
/*
 * Created on   : Sun Jul 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Position.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Entities\Common;

use APIToolkit\Contracts\Abstracts\NamedEntity;
use APIToolkit\Traits\MoneyAccessorTrait;
use CommonToolkit\ValueObjects\Money;
use Orgamax\Traits\BuildsWriteBody;
use Psr\Log\LoggerInterface;

/**
 * Belegposition, wie sie in Invoice, Offer, Order und DeliveryNote verwendet
 * wird (Vereinigung der Positions-Varianten der API).
 */
class Position extends NamedEntity {
    use BuildsWriteBody {
        toWriteArray as private withoutReadOnlyFields;
    }
    use MoneyAccessorTrait;

    protected ?string $id;

    protected ?string $title;

    protected ?string $description;

    protected ?bool $showDescription;

    protected ?float $amount;

    protected ?string $unit;

    protected ?float $vat;

    protected ?float $vatPercent;

    protected ?float $discountPercent;

    protected ?float $priceGross;

    protected ?float $priceGrossAfterDiscount;

    protected ?float $priceNet;

    protected ?float $priceNetAfterDiscount;

    protected ?float $totalNet;

    protected ?float $totalGross;

    protected ?float $totalGrossAfterDiscount;

    protected ?PositionMetaData $metaData;

    protected ?string $weight;

    /**
     * @param array<string, mixed>|object|null $data
     */
    public function __construct($data = null, ?LoggerInterface $logger = null) {
        parent::__construct($data, $logger);
    }

    /**
     * Body zum Anlegen und Ändern. Eine Position mit id bleibt beim Ändern
     * eines Angebots erhalten; die Spec verlangt sie dort als Zahl.
     *
     * @return array<string, mixed>
     */
    public function toWriteArray(): array {
        $body = $this->withoutReadOnlyFields();
        if (isset($this->id) && ctype_digit($this->id)) {
            $body['id'] = (int) $this->id;
        }

        return $body;
    }

    protected static function readOnlyFields(): array {
        return ['vat', 'priceGrossAfterDiscount', 'priceNetAfterDiscount', 'totalNet', 'totalGross', 'totalGrossAfterDiscount'];
    }

    public function getId(): ?string {
        return $this->id ?? null;
    }

    public function getTitle(): ?string {
        return $this->title ?? null;
    }

    public function setTitle(?string $title): void {
        $this->title = $title;
    }

    public function getDescription(): ?string {
        return $this->description ?? null;
    }

    public function setDescription(?string $description): void {
        $this->description = $description;
    }

    public function getShowDescription(): ?bool {
        return $this->showDescription ?? null;
    }

    public function setShowDescription(?bool $showDescription): void {
        $this->showDescription = $showDescription;
    }

    public function getAmount(): ?float {
        return $this->amount ?? null;
    }

    public function setAmount(?float $amount): void {
        $this->amount = $amount;
    }

    public function getUnit(): ?string {
        return $this->unit ?? null;
    }

    public function setUnit(?string $unit): void {
        $this->unit = $unit;
    }

    public function getVat(): ?float {
        return $this->vat ?? null;
    }

    public function getVatPercent(): ?float {
        return $this->vatPercent ?? null;
    }

    public function setVatPercent(?float $vatPercent): void {
        $this->vatPercent = $vatPercent;
    }

    public function getDiscountPercent(): ?float {
        return $this->discountPercent ?? null;
    }

    public function setDiscountPercent(?float $discountPercent): void {
        $this->discountPercent = $discountPercent;
    }

    public function getPriceGross(): ?float {
        return $this->priceGross ?? null;
    }

    public function setPriceGross(?float $priceGross): void {
        $this->priceGross = $priceGross;
    }

    public function getPriceGrossAfterDiscount(): ?float {
        return $this->priceGrossAfterDiscount ?? null;
    }

    public function getPriceNet(): ?float {
        return $this->priceNet ?? null;
    }

    public function setPriceNet(?float $priceNet): void {
        $this->priceNet = $priceNet;
    }

    public function getPriceNetAfterDiscount(): ?float {
        return $this->priceNetAfterDiscount ?? null;
    }

    public function getTotalNet(): ?float {
        return $this->totalNet ?? null;
    }

    public function getTotalGross(): ?float {
        return $this->totalGross ?? null;
    }

    public function getTotalGrossAfterDiscount(): ?float {
        return $this->totalGrossAfterDiscount ?? null;
    }

    public function getMetaData(): ?PositionMetaData {
        return $this->metaData ?? null;
    }

    public function getWeight(): ?string {
        return $this->weight ?? null;
    }

    /*
     * Betragsfelder der API sind JSON-Zahlen; für exakte Rechnungen liefern
     * die folgenden Accessoren sie als Money in der Belegwährung.
     */
    public function getVatAsMoney(): ?Money {
        return $this->toMoney($this->vat ?? null);
    }

    public function getPriceGrossAsMoney(): ?Money {
        return $this->toMoney($this->priceGross ?? null);
    }

    public function getPriceGrossAfterDiscountAsMoney(): ?Money {
        return $this->toMoney($this->priceGrossAfterDiscount ?? null);
    }

    public function getPriceNetAsMoney(): ?Money {
        return $this->toMoney($this->priceNet ?? null);
    }

    public function getPriceNetAfterDiscountAsMoney(): ?Money {
        return $this->toMoney($this->priceNetAfterDiscount ?? null);
    }

    public function getTotalNetAsMoney(): ?Money {
        return $this->toMoney($this->totalNet ?? null);
    }

    public function getTotalGrossAsMoney(): ?Money {
        return $this->toMoney($this->totalGross ?? null);
    }

    public function getTotalGrossAfterDiscountAsMoney(): ?Money {
        return $this->toMoney($this->totalGrossAfterDiscount ?? null);
    }
}
