<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EndpointOperations.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\Contracts;

use APIToolkit\Contracts\Interfaces\API\ApiClientInterface;
use APIToolkit\Entities\ID;
use Closure;
use Orgamax\API\Endpoints\{ArticlesEndpoint, AuthEndpoint, BookkeepingEndpoint, CustomersEndpoint, DeliveryNotesEndpoint, ExpensesEndpoint, FilesEndpoint, InvoicesEndpoint, OffersEndpoint, OrdersEndpoint, SuppliersEndpoint, TagsEndpoint, TodosEndpoint, UsersEndpoint};
use Orgamax\API\Endpoints\Settings\{AccountSettingEndpoint, ArticleSettingsEndpoint, DeliveryConditionsEndpoint, MiscellaneousEndpoint, PayConditionsEndpoint};
use Orgamax\Entities\Articles\Article;
use Orgamax\Entities\Customers\Customer;
use Orgamax\Entities\Expenses\Expense;
use Orgamax\Entities\Invoices\InvoicePayment;
use Orgamax\Entities\Offers\Offer;
use Orgamax\Entities\Orders\Order;
use Orgamax\Entities\Settings\{ArticleSetting, DeliveryCondition, PayCondition};
use Orgamax\Entities\Suppliers\Supplier;
use Orgamax\Entities\Todos\TodoRelations;

/**
 * Jede Operation der Spec als Aufruf der Endpoint-Klasse. Tests über alle
 * Routen (Statuscodes, Fehler, IDs im Pfad) laufen über diese Liste; dass sie
 * vollständig ist, prüft der SpecContractTest gegen die OpenAPI-Datei.
 */
final class EndpointOperations {
    /**
     * @return array<string, Closure(ApiClientInterface, ID): mixed> "METHODE /pfad" laut Spec → Aufruf
     */
    public static function writes(): array {
        return [
            'POST /article/' => fn (ApiClientInterface $c) => (new ArticlesEndpoint($c))->create(new Article(['title' => 'A', 'unit' => 'Stk.', 'number' => '1'])),
            'PUT /article/{id}' => fn (ApiClientInterface $c, ID $id) => (new ArticlesEndpoint($c))->update($id, new Article(['title' => 'A'])),
            'DELETE /article/{id}' => fn (ApiClientInterface $c, ID $id) => (new ArticlesEndpoint($c))->delete($id),
            'POST /auth/token' => fn (ApiClientInterface $c) => (new AuthEndpoint($c))->token('ownership-1'),
            'POST /customer/' => fn (ApiClientInterface $c) => (new CustomersEndpoint($c))->create(new Customer(['email' => 'a@example.org'])),
            'PUT /customer/{id}' => fn (ApiClientInterface $c, ID $id) => (new CustomersEndpoint($c))->update($id, new Customer(['email' => 'a@example.org'])),
            'POST /expense/' => fn (ApiClientInterface $c) => (new ExpensesEndpoint($c))->create(new Expense(['payee' => 'Tankstelle'])),
            'PUT /expense/{id}' => fn (ApiClientInterface $c, ID $id) => (new ExpensesEndpoint($c))->update($id, new Expense(['payee' => 'Tankstelle'])),
            'DELETE /expense/{id}' => fn (ApiClientInterface $c, ID $id) => (new ExpensesEndpoint($c))->delete($id),
            'DELETE /expense/receipt/{id}' => fn (ApiClientInterface $c, ID $id) => (new ExpensesEndpoint($c))->deleteReceipt($id),
            'POST /file/upload' => fn (ApiClientInterface $c) => (new FilesEndpoint($c))->upload(__DIR__ . '/../Fixtures/sample.txt'),
            'PUT /file/{id}/meta' => fn (ApiClientInterface $c, ID $id) => (new FilesEndpoint($c))->updateMeta($id, ['name' => 'beleg.pdf']),
            'DELETE /file/{id}' => fn (ApiClientInterface $c, ID $id) => (new FilesEndpoint($c))->delete($id),
            'POST /invoice/{id}/payment' => fn (ApiClientInterface $c, ID $id) => (new InvoicesEndpoint($c))->addPayment($id, new InvoicePayment(['amount' => 12.37, 'type' => 'payment', 'date' => '2026-11-21'])),
            'PUT /invoice/{id}/lock' => fn (ApiClientInterface $c, ID $id) => (new InvoicesEndpoint($c))->lock($id),
            'POST /invoice/{id}/send' => fn (ApiClientInterface $c, ID $id) => (new InvoicesEndpoint($c))->send($id, ['kunde@example.org'], 'Ihre Rechnung'),
            'POST /offer/' => fn (ApiClientInterface $c) => (new OffersEndpoint($c))->create(new Offer(['customerId' => 7])),
            'PUT /offer/{id}' => fn (ApiClientInterface $c, ID $id) => (new OffersEndpoint($c))->update($id, new Offer(['notes' => 'Neu'])),
            'POST /order/' => fn (ApiClientInterface $c) => (new OrdersEndpoint($c))->create(new Order(['customerId' => 7])),
            'POST /order/{id}/invoice' => fn (ApiClientInterface $c, ID $id) => (new OrdersEndpoint($c))->createInvoice($id),
            'POST /setting/article' => fn (ApiClientInterface $c) => (new ArticleSettingsEndpoint($c))->create(new ArticleSetting(['units' => ['Stk.']])),
            'POST /setting/deliveryCondition/' => fn (ApiClientInterface $c) => (new DeliveryConditionsEndpoint($c))->create(new DeliveryCondition(['name' => 'Frei Haus'])),
            'PUT /setting/deliveryCondition/{id}' => fn (ApiClientInterface $c, ID $id) => (new DeliveryConditionsEndpoint($c))->update($id, new DeliveryCondition(['name' => 'Frei Haus'])),
            'POST /setting/payCondition/' => fn (ApiClientInterface $c) => (new PayConditionsEndpoint($c))->create(new PayCondition(['name' => 'Sofort'])),
            'PUT /setting/payCondition/' => fn (ApiClientInterface $c) => (new PayConditionsEndpoint($c))->update(new PayCondition(['id' => 9, 'name' => 'Sofort'])),
            'POST /supplier' => fn (ApiClientInterface $c) => (new SuppliersEndpoint($c))->create(new Supplier(['email' => 'a@example.org'])),
            'PUT /supplier/{id}' => fn (ApiClientInterface $c, ID $id) => (new SuppliersEndpoint($c))->update($id, new Supplier(['email' => 'a@example.org'])),
            'DELETE /supplier/{id}' => fn (ApiClientInterface $c, ID $id) => (new SuppliersEndpoint($c))->delete($id),
            'POST /todo/' => fn (ApiClientInterface $c) => (new TodosEndpoint($c))->create('Anrufen', '2026-12-31'),
            'PUT /todo/{id}' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->resetDueDate($id, '2026-12-31'),
            'DELETE /todo/{id}' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->delete($id),
            'POST /todo/{id}/message' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->createMessage($id, 'Erledigt'),
            'POST /todo/message/{id}' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->deleteMessage($id),
            'PUT /todo/{id}/link' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->link($id, new TodoRelations([['id' => 1, 'type' => 'customer']])),
            'PUT /todo/{id}/unlink' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->unlink($id, new TodoRelations([['id' => 1, 'type' => 'customer']])),
            'PUT /todo/{id}/status' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->setStatus($id, 'done'),
        ];
    }

    /**
     * @return array<string, Closure(ApiClientInterface, ID): mixed> "METHODE /pfad" laut Spec → Aufruf
     */
    public static function reads(): array {
        return [
            'GET /article/' => fn (ApiClientInterface $c) => (new ArticlesEndpoint($c))->search(),
            'GET /article/{id}' => fn (ApiClientInterface $c, ID $id) => (new ArticlesEndpoint($c))->get($id),
            'GET /bookkeeping/getchartofaccounts' => fn (ApiClientInterface $c) => (new BookkeepingEndpoint($c))->getChartOfAccounts(),
            'GET /customer' => fn (ApiClientInterface $c) => (new CustomersEndpoint($c))->search(),
            'GET /customer/{id}' => fn (ApiClientInterface $c, ID $id) => (new CustomersEndpoint($c))->get($id),
            'GET /deliveryNote' => fn (ApiClientInterface $c) => (new DeliveryNotesEndpoint($c))->search(),
            'GET /deliveryNote/{id}' => fn (ApiClientInterface $c, ID $id) => (new DeliveryNotesEndpoint($c))->get($id),
            'GET /deliveryNote/document/{id}' => fn (ApiClientInterface $c, ID $id) => (new DeliveryNotesEndpoint($c))->document($id),
            'GET /expense' => fn (ApiClientInterface $c) => (new ExpensesEndpoint($c))->search(),
            'GET /expense/{id}' => fn (ApiClientInterface $c, ID $id) => (new ExpensesEndpoint($c))->get($id),
            'GET /file' => fn (ApiClientInterface $c) => (new FilesEndpoint($c))->search(),
            'GET /file/{id}' => fn (ApiClientInterface $c, ID $id) => (new FilesEndpoint($c))->download($id),
            'GET /file/{id}/analyze' => fn (ApiClientInterface $c, ID $id) => (new FilesEndpoint($c))->analyze($id),
            'GET /file/{id}/meta' => fn (ApiClientInterface $c, ID $id) => (new FilesEndpoint($c))->get($id),
            'GET /invoice' => fn (ApiClientInterface $c) => (new InvoicesEndpoint($c))->search(),
            'GET /invoice/{id}' => fn (ApiClientInterface $c, ID $id) => (new InvoicesEndpoint($c))->get($id),
            'GET /invoice/document/{id}' => fn (ApiClientInterface $c, ID $id) => (new InvoicesEndpoint($c))->document($id),
            'GET /invoice/{id}/download' => fn (ApiClientInterface $c, ID $id) => (new InvoicesEndpoint($c))->download($id),
            'GET /offer' => fn (ApiClientInterface $c) => (new OffersEndpoint($c))->search(),
            'GET /offer/{id}' => fn (ApiClientInterface $c, ID $id) => (new OffersEndpoint($c))->get($id),
            'GET /offer/document/{id}' => fn (ApiClientInterface $c, ID $id) => (new OffersEndpoint($c))->document($id),
            'GET /order' => fn (ApiClientInterface $c) => (new OrdersEndpoint($c))->search(),
            'GET /order/{id}' => fn (ApiClientInterface $c, ID $id) => (new OrdersEndpoint($c))->get($id),
            'GET /order/document/{id}' => fn (ApiClientInterface $c, ID $id) => (new OrdersEndpoint($c))->document($id),
            'GET /setting/account' => fn (ApiClientInterface $c) => (new AccountSettingEndpoint($c))->get(),
            'GET /setting/deliveryCondition' => fn (ApiClientInterface $c) => (new DeliveryConditionsEndpoint($c))->search(),
            'GET /setting/deliveryCondition/{id}' => fn (ApiClientInterface $c, ID $id) => (new DeliveryConditionsEndpoint($c))->get($id),
            'GET /setting/miscellaneous' => fn (ApiClientInterface $c) => (new MiscellaneousEndpoint($c))->get(),
            'GET /setting/payCondition' => fn (ApiClientInterface $c) => (new PayConditionsEndpoint($c))->search(),
            'GET /setting/payCondition/{id}' => fn (ApiClientInterface $c, ID $id) => (new PayConditionsEndpoint($c))->get($id),
            'GET /supplier' => fn (ApiClientInterface $c) => (new SuppliersEndpoint($c))->search(),
            'GET /supplier/{id}' => fn (ApiClientInterface $c, ID $id) => (new SuppliersEndpoint($c))->get($id),
            'GET /tags' => fn (ApiClientInterface $c) => (new TagsEndpoint($c))->search(),
            'GET /todo' => fn (ApiClientInterface $c) => (new TodosEndpoint($c))->search(),
            'GET /todo/{id}' => fn (ApiClientInterface $c, ID $id) => (new TodosEndpoint($c))->get($id),
            'GET /user' => fn (ApiClientInterface $c) => (new UsersEndpoint($c))->search(),
        ];
    }

    /**
     * @return array<string, array{string, Closure(ApiClientInterface, ID): mixed}>
     */
    public static function writeProvider(): array {
        return self::asProvider(self::writes());
    }

    /**
     * @return array<string, array{string, Closure(ApiClientInterface, ID): mixed}>
     */
    public static function provider(): array {
        return self::asProvider(self::writes() + self::reads());
    }

    /**
     * Operationen mit ID im Pfad.
     *
     * @return array<string, array{string, Closure(ApiClientInterface, ID): mixed}>
     */
    public static function withIdProvider(): array {
        return array_filter(self::provider(), static fn (string $operation): bool => str_contains($operation, '{id}'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param array<string, Closure(ApiClientInterface, ID): mixed> $operations
     * @return array<string, array{string, Closure(ApiClientInterface, ID): mixed}>
     */
    private static function asProvider(array $operations): array {
        $rows = [];
        foreach ($operations as $operation => $call) {
            $rows[$operation] = [$operation, $call];
        }

        return $rows;
    }
}
