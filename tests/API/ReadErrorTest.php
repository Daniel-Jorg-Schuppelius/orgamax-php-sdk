<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReadErrorTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\{ApiException, BadRequestException, InternalServerErrorException, NotFoundException, ServiceUnavailableException, UnauthorizedException};
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Contracts\{EndpointOperations, TransportTest};

/** Fehlerantworten der Leserouten enden als typisierte Ausnahme, nie als leeres Ergebnis (orgamax-13). */
class ReadErrorTest extends TransportTest {
    /**
     * @param class-string<ApiException> $exception
     */
    #[DataProvider('errors')]
    public function test_an_error_never_looks_like_an_empty_result(int $status, string $exception, int $attempts): void {
        foreach (EndpointOperations::reads() as $operation => $call) {
            $this->requests = [];
            $this->handler->reset();
            $this->handler->append(...array_fill(0, $attempts, new Response($status, [], '{"message":"no"}')));

            try {
                $call($this->client(), new ID(74));
                $this->fail("{$operation} swallowed {$status}");
            } catch (ApiException $e) {
                $this->assertInstanceOf($exception, $e, $operation);
                $this->assertCount($attempts, $this->requests, $operation);
            }
        }
    }

    /**
     * @return array<int, array{int, class-string<ApiException>, int}>
     */
    public static function errors(): array {
        return [
            [400, BadRequestException::class, 1],
            [401, UnauthorizedException::class, 1],
            [404, NotFoundException::class, 1],
            [500, InternalServerErrorException::class, 1],
            [503, ServiceUnavailableException::class, 3],
        ];
    }
}
