<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SpecContractTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use APIToolkit\Contracts\Interfaces\API\ApiClientInterface;
use APIToolkit\Entities\ID;
use Closure;
use GuzzleHttp\Psr7\Response;
use Orgamax\API\Endpoints\{ArticlesEndpoint, CustomersEndpoint, ExpensesEndpoint, InvoicesEndpoint, OffersEndpoint, OrdersEndpoint, SuppliersEndpoint};
use Orgamax\API\Endpoints\Settings\{ArticleSettingsEndpoint, DeliveryConditionsEndpoint, PayConditionsEndpoint};
use Orgamax\Entities\Articles\Article;
use Orgamax\Entities\Customers\Customer;
use Orgamax\Entities\Expenses\Expense;
use Orgamax\Entities\Invoices\InvoicePayment;
use Orgamax\Entities\Offers\Offer;
use Orgamax\Entities\Orders\Order;
use Orgamax\Entities\Settings\{ArticleSetting, DeliveryCondition, PayCondition};
use Orgamax\Entities\Suppliers\Supplier;
use PHPUnit\Framework\Attributes\{DataProvider, DataProviderExternal};
use ReflectionClass;
use ReflectionProperty;
use Tests\Contracts\{EndpointOperations, TransportTest};

/**
 * Vergleicht das SDK mit der beiliegenden OpenAPI-Spec: jede Operation trifft
 * ihre Route, und jeder Beispiel-Body der Spec kommt vollständig an
 * (orgamax-06, orgamax-10, orgamax-13).
 */
class SpecContractTest extends TransportTest {
    /**
     * Beispielfelder, die das SDK bewusst nicht sendet.
     *
     * @var array<string, array<string, string>> Operation → Feldpfad → Grund
     */
    private const NOT_SENT = [
        'POST /customer/' => [
            'notesAlert' => 'Das Beispiel nennt einen Text, das Schema und PUT /customer/{id} einen Wahrheitswert.',
        ],
        'PUT /expense/{id}' => [
            'supplerId' => 'Tippfehler des Beispiels, das Feld heißt überall sonst supplierId.',
            'positions.0.orderId' => 'Nur im Beispiel, ohne Beschreibung; über $overrides erreichbar.',
            'positions.0.vatDefaultRate' => 'Nur im Beispiel, ohne Beschreibung; über $overrides erreichbar.',
            'positions.0.vatOption' => 'Nur im Beispiel, ohne Beschreibung; über $overrides erreichbar.',
            'positions.0.allowedVatRates' => 'Nur im Beispiel, ohne Beschreibung; über $overrides erreichbar.',
            // Das zweite Beispiel der Route ist das einer Lieferbedingung.
            'name' => 'Gehört zu PUT /setting/deliveryCondition/{id}.',
            'text' => 'Gehört zu PUT /setting/deliveryCondition/{id}.',
            'deliveryDays' => 'Gehört zu PUT /setting/deliveryCondition/{id}.',
            'isDefault' => 'Gehört zu PUT /setting/deliveryCondition/{id}.',
        ],
    ];

    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

    public function test_every_documented_operation_is_covered(): void {
        $documented = [];
        foreach (self::spec()['paths'] as $path => $methods) {
            foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
                if (isset($methods[$method])) {
                    $documented[] = strtoupper($method) . ' ' . $path;
                }
            }
        }
        $covered = array_keys(EndpointOperations::provider());
        sort($documented);
        sort($covered);

        $this->assertSame($documented, $covered);
    }

    #[DataProviderExternal(EndpointOperations::class, 'provider')]
    public function test_operation_hits_the_documented_route(string $operation, Closure $call): void {
        $this->handler->append(new Response(200, [], '{}'));

        $call($this->client(), new ID(74));

        $request = $this->requests[0];
        $this->assertSame(str_replace('{id}', '74', $operation), $request->getMethod() . ' ' . substr($request->getUri()->getPath(), strlen('/openapi')));
        $this->assertSame('Bearer jwt-token', $request->getHeaderLine('Authorization'));
    }

    /**
     * @param array<string, mixed> $example
     * @param Closure(ApiClientInterface, array<string, mixed>): mixed $call
     */
    #[DataProvider('requestExamples')]
    public function test_documented_request_example_is_sent_completely(string $operation, array $example, Closure $call): void {
        $this->handler->append(new Response(200, [], '{}'));

        $call($this->client(), $example);

        $sent = json_decode((string) $this->requests[0]->getBody(), true);
        $this->assertIsArray($sent);
        $lost = array_diff_key(self::differences($example, $sent), self::NOT_SENT[$operation] ?? []);
        $this->assertSame([], $lost);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, Closure(ApiClientInterface, array<string, mixed>): mixed}>
     */
    public static function requestExamples(): iterable {
        $id = new ID(74);
        $calls = [
            'POST /article/' => fn (ApiClientInterface $c, array $body) => (new ArticlesEndpoint($c))->create(new Article($body)),
            'PUT /article/{id}' => fn (ApiClientInterface $c, array $body) => (new ArticlesEndpoint($c))->update($id, new Article($body)),
            'POST /customer/' => fn (ApiClientInterface $c, array $body) => (new CustomersEndpoint($c))->create(new Customer($body)),
            'PUT /customer/{id}' => fn (ApiClientInterface $c, array $body) => (new CustomersEndpoint($c))->update($id, new Customer($body)),
            'POST /expense/' => fn (ApiClientInterface $c, array $body) => (new ExpensesEndpoint($c))->create(new Expense($body)),
            'PUT /expense/{id}' => fn (ApiClientInterface $c, array $body) => (new ExpensesEndpoint($c))->update($id, new Expense($body)),
            'POST /invoice/{id}/payment' => fn (ApiClientInterface $c, array $body) => (new InvoicesEndpoint($c))->addPayment($id, new InvoicePayment($body)),
            'POST /offer/' => fn (ApiClientInterface $c, array $body) => (new OffersEndpoint($c))->create(new Offer($body)),
            'PUT /offer/{id}' => fn (ApiClientInterface $c, array $body) => (new OffersEndpoint($c))->update($id, new Offer($body)),
            'POST /order/' => fn (ApiClientInterface $c, array $body) => (new OrdersEndpoint($c))->create(new Order($body)),
            'POST /setting/article' => fn (ApiClientInterface $c, array $body) => (new ArticleSettingsEndpoint($c))->create(new ArticleSetting($body)),
            'POST /setting/deliveryCondition/' => fn (ApiClientInterface $c, array $body) => (new DeliveryConditionsEndpoint($c))->create(new DeliveryCondition($body)),
            'PUT /setting/deliveryCondition/{id}' => fn (ApiClientInterface $c, array $body) => (new DeliveryConditionsEndpoint($c))->update($id, new DeliveryCondition($body)),
            'POST /setting/payCondition/' => fn (ApiClientInterface $c, array $body) => (new PayConditionsEndpoint($c))->create(new PayCondition($body)),
            // Die id im Body ist Pflicht, die Beispiele lassen sie weg.
            'PUT /setting/payCondition/' => fn (ApiClientInterface $c, array $body) => (new PayConditionsEndpoint($c))->update(new PayCondition(['id' => 9] + $body)),
            'POST /supplier' => fn (ApiClientInterface $c, array $body) => (new SuppliersEndpoint($c))->create(new Supplier($body)),
            'PUT /supplier/{id}' => fn (ApiClientInterface $c, array $body) => (new SuppliersEndpoint($c))->update($id, new Supplier($body)),
        ];

        foreach ($calls as $operation => $call) {
            [$method, $path] = explode(' ', $operation, 2);
            $content = self::spec()['paths'][$path][strtolower($method)]['requestBody']['content']['application/json'] ?? [];
            $examples = $content['examples'] ?? (isset($content['example']) ? ['example' => ['value' => $content['example']]] : []);
            foreach ($examples as $name => $example) {
                if (is_array($example['value'] ?? null)) {
                    yield "{$operation}: {$name}" => [$operation, $example['value'], $call];
                }
            }
        }
    }

    public function test_offer_and_order_know_every_documented_write_field(): void {
        $schemas = [
            'OfferCreateData' => ['schemas', Offer::class],
            'OfferUpdateData' => ['schemas', Offer::class],
            'OrderCreateData' => ['ordersSchemas', Order::class],
        ];
        foreach ($schemas as $schema => [$group, $class]) {
            $documented = array_keys(self::spec()['components'][$group][$schema]['properties']);
            $known = array_map(static fn (ReflectionProperty $property): string => $property->getName(), (new ReflectionClass($class))->getProperties());

            $this->assertSame([], array_values(array_diff($documented, $known)), $schema);
        }
    }

    /**
     * Werte, die fehlen oder anders ankommen. IDs, die das Schema als string
     * und das Beispiel als Zahl führt, gelten als gleich.
     *
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     * @return array<string, mixed> Feldpfad → erwarteter Wert
     */
    private static function differences(array $expected, array $actual, string $prefix = ''): array {
        $differences = [];
        foreach ($expected as $key => $value) {
            $path = $prefix . $key;
            if (!array_key_exists($key, $actual)) {
                $differences[$path] = $value;
            } elseif (is_array($value) && is_array($actual[$key])) {
                $differences += self::differences($value, $actual[$key], $path . '.');
            } elseif ($value != $actual[$key]) {
                $differences[$path] = $value;
            }
        }

        return $differences;
    }

    /**
     * @return array<string, mixed>
     */
    private static function spec(): array {
        return self::$spec ??= json_decode((string) file_get_contents(__DIR__ . '/../../docs/OpenAPI/orgamax-openapi.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
