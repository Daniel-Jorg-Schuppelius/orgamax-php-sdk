<?php
/*
 * Created on   : Sun Jul 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoicePayment.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Entities\Invoices;

use APIToolkit\Contracts\Abstracts\NamedEntity;
use APIToolkit\Traits\MoneyAccessorTrait;
use CommonToolkit\ValueObjects\Money;
use DateTimeImmutable;
use Orgamax\Enums\PaymentType;
use Orgamax\Traits\KeepsRawEnumValues;
use Psr\Log\LoggerInterface;

/**
 * Zahlung zu einer Rechnung. Ist amount nicht der volle Rechnungsbetrag, muss
 * type partial/discount/bankcharge/surcharge sein, sonst antwortet die API
 * mit einem Typ-Fehler.
 */
class InvoicePayment extends NamedEntity {
    use KeepsRawEnumValues;
    use MoneyAccessorTrait;

    protected ?int $id;

    protected ?float $amount;

    protected ?PaymentType $type;

    protected ?string $date;

    /**
     * @param array<string, mixed>|object|null $data
     */
    public function __construct($data = null, ?LoggerInterface $logger = null) {
        parent::__construct($data, $logger);
    }

    /**
     * amount, type und date sind Pflicht: ein Betrag über null, ein bekannter
     * Typ und ein Kalendertag im Format Y-m-d.
     */
    public function getValidationErrors(): array {
        $errors = parent::getValidationErrors();

        $amount = $this->amount ?? null;
        if ($amount === null || !is_finite($amount) || $amount <= 0) {
            $errors['amount'] = 'amount must be greater than 0';
        }

        if (!isset($this->type)) {
            $errors['type'] = 'type must be one of ' . implode(', ', array_column(PaymentType::cases(), 'value'));
        }

        $date = $this->date ?? '';
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($day === false || $day->format('Y-m-d') !== $date) {
            $errors['date'] = 'date must be a calendar day (Y-m-d)';
        }

        return $errors;
    }

    public function getId(): ?int {
        return $this->id ?? null;
    }

    public function getAmount(): ?float {
        return $this->amount ?? null;
    }

    public function setAmount(?float $amount): void {
        $this->amount = $amount;
    }

    public function getType(): ?PaymentType {
        return $this->type ?? null;
    }

    public function setType(?PaymentType $type): void {
        $this->type = $type;
    }

    public function getDate(): ?string {
        return $this->date ?? null;
    }

    /**
     * Zahlungsdatum im Format Y-m-d.
     */
    public function setDate(?string $date): void {
        $this->date = $date;
    }

    /*
     * Betragsfelder der API sind JSON-Zahlen; für exakte Rechnungen liefern
     * die folgenden Accessoren sie als Money in der Belegwährung.
     */
    public function getAmountAsMoney(): ?Money {
        return $this->toMoney($this->amount ?? null);
    }

    /**
     * Datumsfelder kommen als String ("YYYY-MM-DD" bzw. ISO-8601) von der
     * API; die folgenden Accessoren geben sie typisiert zurück, ohne das
     * Wire-Format der Property anzutasten.
     */
    protected static function toDateTime(?string $value): ?DateTimeImmutable {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    public function getDateAsDateTime(): ?DateTimeImmutable {
        return self::toDateTime($this->date ?? null);
    }
}
