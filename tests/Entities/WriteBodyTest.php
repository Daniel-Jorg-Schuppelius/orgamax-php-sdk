<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WriteBodyTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\Entities;

use APIToolkit\Entities\ID;
use GuzzleHttp\Psr7\Response;
use Orgamax\API\Endpoints\{ArticlesEndpoint, CustomersEndpoint, ExpensesEndpoint, OffersEndpoint, OrdersEndpoint, SuppliersEndpoint};
use Orgamax\API\Endpoints\Settings\{DeliveryConditionsEndpoint, PayConditionsEndpoint};
use Orgamax\Entities\Articles\Article;
use Orgamax\Entities\Common\{Position, Positions};
use Orgamax\Entities\Customers\Customer;
use Orgamax\Entities\Expenses\Expense;
use Orgamax\Entities\Offers\Offer;
use Orgamax\Entities\Orders\Order;
use Orgamax\Entities\Settings\{DeliveryCondition, PayCondition};
use Orgamax\Entities\Suppliers\Supplier;
use Orgamax\Enums\PriceKind;
use Tests\Contracts\TransportTest;

/** Was beim Anlegen und Ändern hinausgeht (orgamax-06, orgamax-09). */
class WriteBodyTest extends TransportTest {
    public function test_offer_setters_reach_the_body_with_the_documented_types(): void {
        $offer = new Offer(['customerId' => 5]);
        $offer->setCustomerId(6);
        $offer->setTitle('Angebot Bad');
        $offer->setDate('2026-12-25');
        $offer->setValidityDate('2027-01-31');
        $offer->setPriceKind(PriceKind::NET);
        $offer->setNotes('intern');
        $offer->setIntroductionText('vielen Dank');
        $offer->setConclusionText('Wir freuen uns');
        $offer->setDeliveryConditionId('1');
        $offer->setPayConditionId(2);
        $offer->setLetterPaperLayoutId(3);
        $offer->setLetterPaperPageId(4);
        $offer->setColumns(['vat']);
        $offer->setArticles([['id' => 1, 'amount' => 2, 'discountPercent' => 5]]);
        $offer->setInfoSectionFields([['name' => 'offerNumber', 'label' => 'Nr.']]);
        $offer->setInfoSectionCustomFields([['label' => 'Projekt', 'value' => 'Halle 3']]);
        $position = new Position(['id' => '42', 'title' => 'Beratung', 'totalNet' => 95.0, 'priceNetAfterDiscount' => 95.0]);
        $position->setDiscountPercent(2.5);
        $offer->setPositions(new Positions([$position]));

        $this->handler->append(self::json(['id' => 21]));
        (new OffersEndpoint($this->client()))->create($offer);

        $body = $this->sentBody();
        ksort($body);
        $this->assertSame([
            'articles' => [['id' => 1, 'amount' => 2, 'discountPercent' => 5]],
            'columns' => ['vat'],
            'conclusionText' => 'Wir freuen uns',
            'customerId' => 6,
            'date' => '2026-12-25',
            'deliveryConditionId' => 1,
            'infoSectionCustomFields' => [['label' => 'Projekt', 'value' => 'Halle 3']],
            'infoSectionFields' => [['name' => 'offerNumber', 'label' => 'Nr.']],
            'introductionText' => 'vielen Dank',
            'letterPaperLayoutId' => 3,
            'letterPaperPageId' => 4,
            'notes' => 'intern',
            'payConditionId' => 2,
            'positions' => [['id' => 42, 'title' => 'Beratung', 'discountPercent' => 2.5]],
            'priceKind' => 'net',
            'title' => 'Angebot Bad',
            'validityDate' => '2027-01-31',
        ], $body);
    }

    public function test_order_carries_the_documented_write_fields(): void {
        $order = new Order(['customerId' => 5]);
        $order->setDeliveryDate('2027-01-15');
        $order->setIntroductionText('vielen Dank');
        $order->setArticles([['id' => 1, 'amount' => 2]]);

        $this->handler->append(self::json(['data' => ['id' => 9]], 201));
        (new OrdersEndpoint($this->client()))->create($order);

        $this->assertEquals(['customerId' => 5, 'deliveryDate' => '2027-01-15', 'introductionText' => 'vielen Dank', 'articles' => [['id' => 1, 'amount' => 2]]], $this->sentBody());
    }

    public function test_offer_read_from_the_api_is_sent_back_without_calculated_fields(): void {
        $offer = new Offer(['id' => 21, 'number' => 'AN-21', 'customerId' => 7, 'state' => 'open', 'totalNet' => 95.0, 'isLocked' => false, 'customerData' => ['id' => 7], 'notes' => 'alt', 'positions' => [['id' => 42, 'title' => 'Beratung', 'priceNet' => 95.0, 'totalNet' => 95.0, 'totalGross' => 113.05]]]);

        $this->handler->append(self::json(['id' => 21]));
        (new OffersEndpoint($this->client()))->update(new ID(21), $offer);

        $this->assertEquals(['customerId' => 7, 'notes' => 'alt', 'positions' => [['id' => 42, 'title' => 'Beratung', 'priceNet' => 95.0]]], $this->sentBody());
    }

    public function test_fields_the_api_calculates_are_not_sent_back(): void {
        $this->handler->append(...array_fill(0, 6, new Response(200, [], '{}')));
        $client = $this->client();
        $id = new ID(9);

        (new CustomersEndpoint($client))->update($id, new Customer(['id' => 9, 'name' => 'Muster', 'balance' => 12.5, 'totalSales' => 99.0]));
        $this->assertSent(['name' => 'Muster']);

        (new SuppliersEndpoint($client))->update($id, new Supplier(['id' => 9, 'name' => 'Muster', 'deletedAt' => '2026-01-01T00:00:00.000Z']));
        $this->assertSent(['name' => 'Muster']);

        (new ArticlesEndpoint($client))->update($id, new Article(['id' => 9, 'title' => 'A', 'availableStockAmount' => 3, 'totalSales' => 1, 'createdAt' => '2026-01-01', 'updatedAt' => '2026-01-01']));
        $this->assertSent(['title' => 'A']);

        (new ExpensesEndpoint($client))->update($id, new Expense(['id' => 9, 'payee' => 'A', 'receiptCount' => 1]));
        $this->assertSent(['payee' => 'A']);

        (new DeliveryConditionsEndpoint($client))->update($id, new DeliveryCondition(['id' => 9, 'name' => 'Frei Haus']));
        $this->assertSent(['name' => 'Frei Haus']);

        // Hier steht die id nur im Body.
        (new PayConditionsEndpoint($client))->update(new PayCondition(['id' => 9, 'name' => 'Sofort', 'isDefault' => true]));
        $this->assertSent(['id' => 9, 'name' => 'Sofort', 'isDefault' => true]);
    }

    public function test_overrides_can_empty_a_field(): void {
        $this->handler->append(...array_fill(0, 7, new Response(200, [], '{}')));
        $client = $this->client();
        $id = new ID(9);
        $overrides = ['phone1' => null, 'email' => ''];

        (new CustomersEndpoint($client))->update($id, new Customer(['name' => 'Muster', 'email' => 'alt@example.org']), $overrides);
        $this->assertSent(['name' => 'Muster', 'email' => '', 'phone1' => null]);

        foreach ([
            fn () => (new SuppliersEndpoint($client))->update($id, new Supplier([]), $overrides),
            fn () => (new ArticlesEndpoint($client))->update($id, new Article([]), $overrides),
            fn () => (new ExpensesEndpoint($client))->update($id, new Expense([]), $overrides),
            fn () => (new OffersEndpoint($client))->update($id, new Offer([]), $overrides),
            fn () => (new DeliveryConditionsEndpoint($client))->update($id, new DeliveryCondition(['name' => 'N']), $overrides),
            fn () => (new PayConditionsEndpoint($client))->update(new PayCondition(['id' => 9, 'name' => 'N']), $overrides),
        ] as $update) {
            $update();
            $body = $this->sentBody();
            $this->assertArrayHasKey('phone1', $body);
            $this->assertNull($body['phone1']);
            $this->assertSame('', $body['email']);
        }
    }

    public function test_an_expense_built_with_setters_sends_no_price_kind_of_its_own(): void {
        $expense = new Expense;
        $expense->setPayee('Tankstelle');

        $this->assertArrayNotHasKey('priceKind', $expense->toWriteArray());
    }

    public function test_expense_tags_are_kept_in_both_documented_shapes(): void {
        $list = new Expense(['tags' => ['tag1', 'tag2']]);
        $this->assertSame(['tag1', 'tag2'], $list->toArray()['tags']);
        $this->assertSame(['tag1', 'tag2'], $list->getTagList());
        $this->assertSame('tag1, tag2', $list->getTags());

        $text = new Expense(['tags' => 'tag1']);
        $this->assertSame('tag1', $text->toArray()['tags']);
        $this->assertSame(['tag1'], $text->getTagList());
        $this->assertSame('tag1', $text->getTags());

        $text->setTags(['a']);
        $this->assertSame(['a'], $text->getTagList());
        $this->assertSame([], (new Expense([]))->getTagList());
        $this->assertNull((new Expense([]))->getTags());
    }

    /**
     * @param array<string, mixed> $body
     */
    private function assertSent(array $body): void {
        $this->assertSame($body, $this->sentBody());
    }

    /**
     * @return array<string, mixed>
     */
    private function sentBody(): array {
        $body = json_decode((string) $this->requests[count($this->requests) - 1]->getBody(), true);
        $this->assertIsArray($body);

        return $body;
    }
}
