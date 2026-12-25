<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PathSegmentTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use APIToolkit\Entities\ID;
use Closure;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Contracts\{EndpointOperations, TransportTest};

/**
 * Eine ID bleibt ein einzelnes Pfadsegment: Sie lenkt keinen Aufruf auf eine
 * andere Ressource um, hängt keine Query an und schneidet keinen Pfad ab (orgamax-04).
 */
class PathSegmentTest extends TransportTest {
    #[DataProviderExternal(EndpointOperations::class, 'withIdProvider')]
    public function test_id_stays_one_segment(string $operation, Closure $call): void {
        [$method, $path] = explode(' ', $operation, 2);

        foreach (['../supplier/12', '5?filename=x', '../todo/message/9#', '7/../../customer/9', '5%2F6', 'gini 47'] as $id) {
            $this->handler->append(new Response(200, [], '{}'));

            $call($this->client(), new ID($id));

            $request = $this->requests[count($this->requests) - 1];
            $this->assertSame($method, $request->getMethod());
            $this->assertSame('/openapi' . str_replace('{id}', rawurlencode($id), $path), $request->getUri()->getPath());
            $this->assertSame('', $request->getUri()->getQuery());
            $this->assertSame('', $request->getUri()->getFragment());
        }
    }

    #[DataProviderExternal(EndpointOperations::class, 'withIdProvider')]
    public function test_id_without_a_segment_is_rejected_before_sending(string $operation, Closure $call): void {
        foreach (['', ' ', '.', '..'] as $id) {
            try {
                $call($this->client(), new ID($id));
                $this->fail("{$operation} accepted '{$id}'");
            } catch (InvalidArgumentException) {
                $this->assertCount(0, $this->requests);
            }
        }
    }

    #[DataProviderExternal(EndpointOperations::class, 'withIdProvider')]
    public function test_ordinary_ids_are_unchanged(string $operation, Closure $call): void {
        $this->handler->append(new Response(200, [], '{}'));

        $call($this->client(), new ID(74));

        $this->assertSame('/openapi' . str_replace('{id}', '74', explode(' ', $operation, 2)[1]), $this->requests[0]->getUri()->getPath());
    }
}
