<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WriteResultTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\{ApiException, BadRequestException, GatewayTimeoutException, InternalServerErrorException, NotFoundException, UnauthorizedException};
use Closure;
use GuzzleHttp\Psr7\Response;
use Orgamax\API\Endpoints\{CustomersEndpoint, InvoicesEndpoint, OffersEndpoint, OrdersEndpoint, SuppliersEndpoint};
use Orgamax\Entities\Customers\Customer;
use Orgamax\Entities\Invoices\InvoicePayment;
use Orgamax\Entities\Offers\Offer;
use Orgamax\Entities\Suppliers\Supplier;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Contracts\{EndpointOperations, TransportTest};

/**
 * Ein Schreibvorgang, den orgaMAX mit 2xx beantwortet, ist ausgeführt und darf
 * nicht als Ausnahme enden: Der Aufrufer hielte ihn für gescheitert und sendete
 * ihn noch einmal (orgamax-03). Umgekehrt bleibt jede Ablehnung eine Ausnahme.
 */
class WriteResultTest extends TransportTest {
    #[DataProviderExternal(EndpointOperations::class, 'writeProvider')]
    public function test_any_success_status_counts_as_executed(string $operation, Closure $call): void {
        foreach ([200, 201, 202, 204] as $status) {
            $this->handler->append(new Response($status, [], ''));

            $call($this->client(), new ID(74));

            $this->assertCount(0, $this->handler, "{$operation} with {$status}");
        }
        $this->assertCount(4, $this->requests);
    }

    #[DataProviderExternal(EndpointOperations::class, 'writeProvider')]
    public function test_an_unreadable_answer_does_not_undo_the_execution(string $operation, Closure $call): void {
        // Klartext, JSON-Skalar, abgeschnittenes JSON und falsche Typen im Envelope.
        foreach (['Ok', 'true', '"done"', '<html></html>', '{"data":{"id":', '{"meta":"x","data":"y"}', '["x"]'] as $body) {
            $this->handler->append(new Response(200, [], $body));

            $call($this->client(), new ID(74));
        }
        $this->assertCount(7, $this->requests, $operation);
    }

    /**
     * @param class-string<ApiException> $exception
     */
    #[DataProviderExternal(self::class, 'rejections')]
    public function test_a_rejection_stays_an_exception(int $status, string $exception): void {
        foreach (EndpointOperations::writes() as $operation => $call) {
            $this->handler->append(new Response($status, [], '{"message":"no"}'));

            try {
                $call($this->client(), new ID(74));
                $this->fail("{$operation} swallowed {$status}");
            } catch (ApiException $e) {
                $this->assertInstanceOf($exception, $e, $operation);
                $this->assertSame($status, $e->getCode(), $operation);
                $this->assertSame('{"message":"no"}', $e->getContent(), $operation);
            }
        }
    }

    /**
     * @return array<int, array{int, class-string<ApiException>}>
     */
    public static function rejections(): array {
        return [
            [400, BadRequestException::class],
            [401, UnauthorizedException::class],
            [404, NotFoundException::class],
            [500, InternalServerErrorException::class],
            [302, ApiException::class],
        ];
    }

    public function test_payment_with_created_status_returns_the_payments(): void {
        $this->handler->append(self::json([['id' => 1, 'amount' => 12.37, 'type' => 'payment', 'date' => '2026-11-21']], 201));

        $payments = (new InvoicesEndpoint($this->client()))->addPayment(new ID(74), self::payment());

        $this->assertSame(12.37, $payments?->getValues()[0]->getAmount());
    }

    public function test_missing_answers_are_recognizable_without_an_exception(): void {
        $this->handler->append(new Response(200), new Response(200), new Response(201), new Response(200, [], 'Ok'), new Response(204));
        $client = $this->client();

        $this->assertNull((new InvoicesEndpoint($client))->addPayment(new ID(74), self::payment()));
        $this->assertNull((new InvoicesEndpoint($client))->lock(new ID(74)));
        $this->assertNull((new CustomersEndpoint($client))->create(new Customer(['email' => 'a@example.org']))->getData());
        $this->assertNull((new OrdersEndpoint($client))->createInvoice(new ID(9))->getData());
        $this->assertNull((new CustomersEndpoint($client))->update(new ID(9), new Customer(['email' => 'a@example.org']))->getData());
    }

    public function test_created_offer_is_read_from_every_shape_the_spec_allows(): void {
        $this->handler->append(
            self::json(['id' => 21, 'number' => 'AN-21'], 201),
            self::json(['meta' => [], 'data' => ['id' => 22, 'number' => 'AN-22']], 201),
            // OfferData: data ist dort eine Liste von OfferDataObject.
            self::json(['meta' => [], 'data' => [['id' => 23, 'number' => 'AN-23']]], 201),
        );
        $offers = new OffersEndpoint($this->client());

        foreach (['AN-21', 'AN-22', 'AN-23'] as $number) {
            $this->assertSame($number, $offers->create(new Offer(['customerId' => 7]))?->getNumber());
        }
    }

    public function test_lock_is_never_repeated_automatically(): void {
        // Festschreiben ist unumkehrbar: Ein zweiter Versuch träfe auf eine womöglich schon gesperrte Rechnung.
        $this->handler->append(new Response(504), self::json(['data' => ['number' => 'RE-1']]));

        try {
            (new InvoicesEndpoint($this->client()))->lock(new ID(74));
            $this->fail('504 expected');
        } catch (GatewayTimeoutException) {
            $this->assertCount(1, $this->requests);
        }
    }

    public function test_booking_operations_are_not_repeated_after_a_timeout(): void {
        $writes = EndpointOperations::writes();
        foreach (['POST /invoice/{id}/payment', 'POST /order/{id}/invoice', 'POST /invoice/{id}/send', 'POST /order/', 'POST /offer/'] as $operation) {
            $this->requests = [];
            $this->handler->reset();
            $this->handler->append(new Response(504), new Response(200, [], '{}'));

            try {
                $writes[$operation]($this->client(), new ID(74));
                $this->fail("{$operation}: 504 expected");
            } catch (GatewayTimeoutException) {
                $this->assertCount(1, $this->requests, $operation);
            }
        }
    }

    public function test_update_that_creates_a_contact_person_is_not_repeated(): void {
        $new = ['contactPersons' => [['lastName' => 'Schwarz']]];
        $known = ['contactPersons' => [['id' => 5, 'lastName' => 'Schwarz']]];

        foreach ([
            fn () => (new CustomersEndpoint($this->client()))->update(new ID(9), new Customer($new)),
            fn () => (new SuppliersEndpoint($this->client()))->update(new ID(9), new Supplier($new)),
        ] as $update) {
            $this->requests = [];
            $this->handler->reset();
            $this->handler->append(new Response(504), self::json(['data' => ['id' => 9]]));
            try {
                $update();
                $this->fail('504 expected');
            } catch (GatewayTimeoutException) {
                $this->assertCount(1, $this->requests);
            }
        }

        $this->requests = [];
        $this->handler->reset();
        $this->handler->append(new Response(504), self::json(['data' => ['id' => 9]]));
        $this->assertSame('9', (new CustomersEndpoint($this->client()))->update(new ID(9), new Customer($known))->getData()?->getId());
        $this->assertCount(2, $this->requests);
    }

    private static function payment(): InvoicePayment {
        return new InvoicePayment(['amount' => 12.37, 'type' => 'payment', 'date' => '2026-11-21']);
    }
}
