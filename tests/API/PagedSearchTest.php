<?php
/*
 * Created on   : Wed Jul 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PagedSearchTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Orgamax\API\Endpoints\{ArticlesEndpoint, BookkeepingEndpoint, CustomersEndpoint, OrdersEndpoint, TagsEndpoint, UsersEndpoint};
use Orgamax\Contracts\Abstracts\API\PagedEndpointAbstract;
use Orgamax\Entities\Articles\Article;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Psr\Log\AbstractLogger;
use Stringable;
use Tests\Contracts\TransportTest;

/**
 * searchAll() läuft limit/offset selbst durch, statt Aufrufern die
 * Offset-Rechnung zu überlassen (orgamax-01, orgamax-02).
 */
class PagedSearchTest extends TransportTest {
    public function test_search_all_walks_every_offset(): void {
        $this->handler->append(
            new Response(200, [], $this->page([90, 91], 3)),
            new Response(200, [], $this->page([92], 3)),
        );

        $numbers = [];
        foreach ((new ArticlesEndpoint($this->client()))->searchAll([], 2) as $article) {
            $this->assertInstanceOf(Article::class, $article);
            $numbers[] = $article->getId();
        }

        $this->assertSame([90, 91, 92], $numbers);
        $this->assertCount(2, $this->requests);
        $this->assertStringContainsString('limit=2&offset=0', (string) $this->requests[0]->getUri());
        $this->assertStringContainsString('limit=2&offset=2', (string) $this->requests[1]->getUri());
    }

    public function test_search_all_stops_on_a_short_page(): void {
        $this->handler->append(new Response(200, [], $this->page([90], 1)));

        $search = (new ArticlesEndpoint($this->client()))->searchAll([], 5);
        $this->assertCount(1, iterator_to_array($search, false));
        $this->assertTrue($search->getReturn());
        $this->assertCount(1, $this->requests);
    }

    public function test_limit_is_capped_at_the_page_size_of_the_sdk(): void {
        $this->handler->append(new Response(200, [], $this->page([90], 1)));

        iterator_to_array((new ArticlesEndpoint($this->client()))->searchAll([], 5000), false);

        $this->assertStringContainsString('limit=250', (string) $this->requests[0]->getUri());
    }

    /**
     * @param class-string<PagedEndpointAbstract> $endpoint
     */
    #[DataProvider('unpagedEndpoints')]
    public function test_routes_without_paging_are_read_once(string $endpoint): void {
        $everything = $this->page(range(1, 150), null);
        $this->handler->append(new Response(200, [], $everything), new Response(200, [], $everything));

        $items = iterator_to_array((new $endpoint($this->client()))->searchAll(['search' => 'x']));

        $this->assertCount(150, $items);
        $this->assertSame(range(0, 149), array_keys($items));
        $this->assertCount(1, $this->requests);
        $this->assertSame('search=x', $this->requests[0]->getUri()->getQuery());
    }

    /**
     * @return array<string, array{class-string<PagedEndpointAbstract>}>
     */
    public static function unpagedEndpoints(): array {
        return [
            'GET /bookkeeping/getchartofaccounts' => [BookkeepingEndpoint::class],
            'GET /tags' => [TagsEndpoint::class],
            'GET /user' => [UsersEndpoint::class],
        ];
    }

    /**
     * Der Server darf weniger liefern als verlangt; ein Höchstwert für limit ist nicht dokumentiert.
     *
     * @param class-string<PagedEndpointAbstract> $endpoint
     */
    #[DataProvider('cappedStocks')]
    public function test_a_server_side_cap_loses_no_entry(string $endpoint, bool $withTotal, int $stock, int $cap, int $requests): void {
        $this->serve($stock, $cap, $withTotal);

        $items = iterator_to_array((new $endpoint($this->client()))->searchAll([], 250));

        $this->assertSame(range(1, $stock), array_map(static fn (mixed $item): int => (int) (is_object($item) && method_exists($item, 'getId') ? $item->getId() : 0), $items));
        $this->assertCount($requests, $this->requests);
    }

    /**
     * @return array<string, array{class-string<PagedEndpointAbstract>, bool, int, int, int}>
     */
    public static function cappedStocks(): array {
        return [
            'mit totalCount, letzte Seite voll' => [CustomersEndpoint::class, true, 300, 100, 3],
            'mit totalCount, letzte Seite kurz' => [CustomersEndpoint::class, true, 250, 100, 3],
            'ohne totalCount, letzte Seite voll' => [OrdersEndpoint::class, false, 300, 100, 4],
            'ohne totalCount, letzte Seite kurz' => [OrdersEndpoint::class, false, 250, 100, 3],
            'ohne totalCount, eine kurze Seite' => [OrdersEndpoint::class, false, 7, 100, 2],
        ];
    }

    public function test_a_route_that_ignores_the_offset_ends(): void {
        $page = $this->page([1, 2, 3], null);
        $this->handler->append(new Response(200, [], $page), new Response(200, [], $page), new Response(200, [], $page));

        $this->assertCount(3, iterator_to_array((new OrdersEndpoint($this->client()))->searchAll([], 3)));
        $this->assertCount(2, $this->requests);
    }

    public function test_a_full_page_is_followed_even_beyond_the_total_count(): void {
        $this->handler->append(new Response(200, [], $this->page([1, 2], 2)), new Response(200, [], $this->page([3], 2)));

        $this->assertCount(3, iterator_to_array((new CustomersEndpoint($this->client()))->searchAll([], 2)));
    }

    public function test_total_count_of_the_unfiltered_stock_does_not_keep_a_filtered_search_running(): void {
        $this->handler->append(new Response(200, [], $this->page([5], 300)), new Response(200, [], $this->page([], 300)));

        $this->assertCount(1, iterator_to_array((new CustomersEndpoint($this->client()))->searchAll(['search' => 'Muster'], 100)));
        $this->assertCount(2, $this->requests);
        $this->assertSame('search=Muster&limit=100&offset=1', $this->requests[1]->getUri()->getQuery());
    }

    public function test_an_incomplete_list_is_logged(): void {
        $logger = new class extends AbstractLogger {
            /** @var array<int, string> */
            public array $warnings = [];

            public function log($level, string|Stringable $message, array $context = []): void {
                if ($level === 'warning') {
                    $this->warnings[] = (string) $message;
                }
            }
        };
        $this->handler->append(new Response(200, [], $this->page([1, 2], 3)), new Response(200, [], $this->page([], 3)));

        $search = (new CustomersEndpoint($this->client($logger), $logger))->searchAll([], 100);
        iterator_to_array($search);

        $this->assertFalse($search->getReturn());
        $this->assertCount(1, $logger->warnings);
        $this->assertStringContainsString('2 of 3', $logger->warnings[0]);
    }

    public function test_max_pages_limits_the_requests(): void {
        $this->serve(300, 100, true);

        $search = (new CustomersEndpoint($this->client()))->searchAll([], 100, [], 2);
        $this->assertCount(200, iterator_to_array($search));
        $this->assertFalse($search->getReturn());
        $this->assertCount(2, $this->requests);

        $this->expectException(InvalidArgumentException::class);
        iterator_to_array((new CustomersEndpoint($this->client()))->searchAll([], 100, [], 0));
    }

    /** Beantwortet jede Anfrage aus einem Bestand mit den IDs 1..$stock. */
    private function serve(int $stock, int $cap, bool $withTotal): void {
        $answer = function (RequestInterface $request) use ($stock, $cap, $withTotal): Response {
            parse_str($request->getUri()->getQuery(), $query);
            $limit = is_string($query['limit'] ?? null) ? (int) $query['limit'] : 20;
            $offset = is_string($query['offset'] ?? null) ? (int) $query['offset'] : 0;
            $ids = $stock > 0 ? array_slice(range(1, $stock), $offset, min($limit, $cap)) : [];

            return new Response(200, [], $this->page($ids, $withTotal ? $stock : null));
        };
        $this->handler->append(...array_fill(0, 10, $answer));
    }

    /**
     * @param array<int, int> $ids
     */
    private function page(array $ids, ?int $totalCount): string {
        return (string) json_encode([
            'meta' => ['count' => count($ids)] + ($totalCount === null ? [] : ['totalCount' => $totalCount]),
            'data' => array_map(static fn (int $id): array => [
                'id' => $id,
                'number' => (string) $id,
                'title' => 'Artikel ' . $id,
                'unit' => 'Stk.',
            ], $ids),
        ]);
    }
}
