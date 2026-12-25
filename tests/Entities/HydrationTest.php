<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HydrationTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\Entities;

use Orgamax\Contracts\Abstracts\ListResponseAbstract;
use Orgamax\Entities\Articles\ArticleList;
use Orgamax\Entities\Bookkeeping\ChartOfAccountsList;
use Orgamax\Entities\Customers\{ContactPerson, Customer, CustomerList};
use Orgamax\Entities\DeliveryNotes\DeliveryNoteList;
use Orgamax\Entities\Expenses\ExpenseList;
use Orgamax\Entities\Files\{File, FileList};
use Orgamax\Entities\Invoices\{Invoice, InvoiceList, InvoiceLockResponse, InvoicePayment};
use Orgamax\Entities\Offers\OfferList;
use Orgamax\Entities\Orders\OrderList;
use Orgamax\Entities\Settings\{AccountSetting, DeliveryConditionList, PayConditionList};
use Orgamax\Entities\Suppliers\SupplierList;
use Orgamax\Entities\Tags\TagList;
use Orgamax\Entities\Todos\{TodoList, TodoMessageList};
use Orgamax\Entities\Users\UserList;
use Orgamax\Enums\{InvoiceState, PaymentType};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Felder und Werte der API, die nicht verloren gehen dürfen (orgamax-08, orgamax-10, orgamax-11). */
class HydrationTest extends TestCase {
    public function test_unknown_enum_value_stays_readable(): void {
        $invoice = new Invoice(['number' => 'RE-1', 'state' => 'dunned', 'type' => 'creditNote', 'priceKind' => 'net']);

        $this->assertNull($invoice->getState());
        $this->assertNull($invoice->getType());
        $this->assertSame('dunned', $invoice->getRawEnumValue('state'));
        $this->assertSame('creditNote', $invoice->getRawEnumValue('type'));
        $this->assertSame('net', $invoice->getRawEnumValue('priceKind'));
        $this->assertSame(['number' => 'RE-1', 'priceKind' => 'net'], $invoice->toArray());

        $customers = new CustomerList(['data' => [['id' => 1, 'kind' => 'verein']]]);
        $customer = $customers->getValues()[0] ?? null;
        $this->assertInstanceOf(Customer::class, $customer);
        $this->assertNull($customer->getKind());
        $this->assertSame('verein', $customer->getRawEnumValue('kind'));
    }

    public function test_raw_enum_value_follows_the_property(): void {
        $invoice = new Invoice(['state' => 'locked']);
        $this->assertSame(InvoiceState::LOCKED, $invoice->getState());
        $this->assertSame('locked', $invoice->getRawEnumValue('state'));
        $this->assertNull($invoice->getRawEnumValue('type'));
        $this->assertNull($invoice->getRawEnumValue('number'));

        $invoice->setData(['state' => null]);
        $this->assertNull($invoice->getRawEnumValue('state'));

        $payment = new InvoicePayment(['type' => 'settle']);
        $this->assertSame('settle', $payment->getRawEnumValue('type'));
        $payment->setType(PaymentType::PARTIAL);
        $this->assertSame('partial', $payment->getRawEnumValue('type'));
    }

    public function test_account_setting_reads_the_economic_id(): void {
        $this->assertSame('DE123456789-00001', (new AccountSetting(['wIdNr' => 'DE123456789-00001']))->getWIdNr());
    }

    public function test_contact_person_reads_the_last_name_as_the_schema_spells_it(): void {
        $person = new ContactPerson(['firstName' => 'Anna', 'lastNAme' => 'Schwarz']);
        $this->assertSame('Schwarz', $person->getLastName());
        // Geschrieben wird der Name wie in den Beispielen der Spec.
        $this->assertSame(['firstName' => 'Anna', 'lastName' => 'Schwarz'], $person->toArray());

        $this->assertSame('Blau', (new ContactPerson(['lastName' => 'Blau', 'lastNAme' => 'Schwarz']))->getLastName());
        $this->assertSame('Schwarz', (new ContactPerson(['lastName' => null, 'lastNAme' => 'Schwarz']))->getLastName());
        $this->assertSame('Grau', (new ContactPerson((object) ['lastNAme' => 'Grau']))->getLastName());
    }

    public function test_misspelled_spec_fields_are_read(): void {
        $lock = InvoiceLockResponse::fromArray(['data' => ['number' => 'RE-1', 'documenthPath' => '/a.pdf']])->getData();
        $this->assertSame('/a.pdf', $lock?->getDocumentPath());
        $this->assertSame('application/pdf', (new File(['mimetyp' => 'application/pdf']))->toArray()['mimetyp'] ?? null);
    }

    /**
     * @param class-string<ListResponseAbstract> $list
     */
    #[DataProvider('lists')]
    public function test_a_list_without_data_is_empty(string $list): void {
        $this->assertSame([], $list::fromArray([])->getValues());
        $this->assertSame([], $list::fromArray(['data' => null, 'meta' => ['count' => 0]])->getValues());
    }

    /**
     * @return array<string, array{class-string<ListResponseAbstract>}>
     */
    public static function lists(): array {
        $lists = [
            ArticleList::class, ChartOfAccountsList::class, CustomerList::class, DeliveryNoteList::class, ExpenseList::class, FileList::class,
            InvoiceList::class, OfferList::class, OrderList::class, SupplierList::class, TagList::class, TodoList::class, TodoMessageList::class,
            UserList::class,
        ];

        return array_combine($lists, array_map(static fn (string $list): array => [$list], $lists));
    }

    public function test_settings_lists_without_data_are_empty(): void {
        $this->assertSame([], DeliveryConditionList::fromArray([])->getValues());
        $this->assertSame([], PayConditionList::fromArray([])->getValues());
    }

    public function test_payment_validation_names_the_violated_field(): void {
        $valid = ['amount' => 12.37, 'type' => 'payment', 'date' => '2026-11-21'];
        $this->assertTrue((new InvoicePayment($valid))->isValid());
        $this->assertSame([], (new InvoicePayment($valid))->getValidationErrors());

        foreach ([
            ['amount', -50.0], ['amount', 0], ['amount', null], ['amount', INF], ['amount', NAN],
            ['type', 'bogus'], ['type', null],
            ['date', 'morgen'], ['date', '01.12.2026'], ['date', '2026-02-30'], ['date', '2026-1-2'], ['date', '2026-11-21 10:00'], ['date', ''], ['date', null],
        ] as [$field, $value]) {
            $payment = new InvoicePayment([$field => $value] + $valid);
            $this->assertFalse($payment->isValid(), $field . '=' . var_export($value, true));
            $this->assertSame([$field], array_keys($payment->getValidationErrors()), $field . '=' . var_export($value, true));
        }

        $this->assertSame(['amount', 'type', 'date'], array_keys((new InvoicePayment([]))->getValidationErrors()));
    }
}
