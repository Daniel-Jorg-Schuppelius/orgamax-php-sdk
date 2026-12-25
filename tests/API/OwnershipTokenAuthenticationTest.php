<?php
/*
 * Created on   : Wed Jul 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OwnershipTokenAuthenticationTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\{InternalServerErrorException, NotFoundException, ServiceUnavailableException, UnauthorizedException};
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\{Request, Response};
use Orgamax\API\Authentication\OwnershipTokenAuthentication;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\{ArticlesEndpoint, InvoicesEndpoint};
use Orgamax\Exceptions\TokenRequestException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Contracts\TransportTest;

/**
 * Das JWT der orgaMAX-API läuft ab. Die Authentifizierung besorgt es selbst
 * und erneuert es nach einem 401, statt den Lebenszyklus jeder einbettenden
 * Anwendung aufzubürden. Scheitert der Abruf, erreicht der Grund den Aufrufer
 * (orgamax-07).
 */
class OwnershipTokenAuthenticationTest extends TransportTest {
    public function test_token_is_fetched_on_first_request(): void {
        $this->handler->append(self::json(['token' => 'jwt-1']), self::emptyList());

        (new ArticlesEndpoint($this->tokenClient()))->search([]);

        $this->assertCount(2, $this->requests);
        $this->assertSame('https://api.orgamax.de/openapi/auth/token', (string) $this->requests[0]->getUri());
        $this->assertSame('Bearer jwt-1', $this->requests[1]->getHeaderLine('Authorization'));
    }

    public function test_expired_token_is_refreshed_after_401_and_request_is_retried(): void {
        $this->handler->append(new Response(401, [], '{"message":"token expired"}'), self::json(['token' => 'jwt-2']), self::emptyList());

        $list = (new ArticlesEndpoint($this->tokenClient('jwt-expired')))->search([]);

        $this->assertNotNull($list);
        $this->assertCount(3, $this->requests);
        $this->assertSame('Bearer jwt-expired', $this->requests[0]->getHeaderLine('Authorization'));
        $this->assertSame('https://api.orgamax.de/openapi/auth/token', (string) $this->requests[1]->getUri());
        $this->assertSame('Bearer jwt-2', $this->requests[2]->getHeaderLine('Authorization'));
    }

    public function test_a_second_401_after_the_refresh_ends_the_request(): void {
        $this->handler->append(new Response(401), self::json(['token' => 'jwt-2']), new Response(401));

        try {
            (new ArticlesEndpoint($this->tokenClient('jwt-expired')))->search([]);
            $this->fail('401 expected');
        } catch (UnauthorizedException) {
            $this->assertCount(3, $this->requests);
        }
    }

    public function test_refresh_returns_false_instead_of_throwing_when_credentials_are_missing(): void {
        $auth = new OwnershipTokenAuthentication('', '', '', Client::DEFAULT_BASE_URL, null, null, $this->httpClient());

        $this->assertFalse($auth->refresh());
        $this->assertNull($auth->getToken());
        $this->assertCount(0, $this->requests);
    }

    public function test_refresh_returns_false_and_keeps_the_cause_when_the_auth_route_fails(): void {
        $this->handler->append(new Response(500, [], '{"message":"boom"}'), self::json(['token' => 'jwt-1']));
        $auth = new OwnershipTokenAuthentication('api-key', 'api-secret', 'ownership-1', Client::DEFAULT_BASE_URL, null, null, $this->httpClient());

        $this->assertNull($auth->getLastError());
        $this->assertFalse($auth->refresh());
        $this->assertInstanceOf(InternalServerErrorException::class, $auth->getLastError());

        $this->assertTrue($auth->refresh());
        $this->assertNull($auth->getLastError());
        $this->assertSame('jwt-1', $auth->getToken());
    }

    public function test_rejected_credentials_end_with_the_cause_and_without_an_unauthenticated_request(): void {
        $this->handler->append(new Response(404, [], '{"message":"unknown ownership"}'));

        try {
            (new ArticlesEndpoint($this->tokenClient()))->search([]);
            $this->fail('TokenRequestException expected');
        } catch (TokenRequestException $e) {
            $this->assertSame(401, $e->getCode());
            $this->assertInstanceOf(NotFoundException::class, $e->getPrevious());
            $this->assertSame('{"message":"unknown ownership"}', $e->getContent());
        }
        $this->assertSame(['/openapi/auth/token'], $this->paths());
    }

    public function test_the_next_request_after_a_rejection_asks_for_a_token_again(): void {
        $this->handler->append(new Response(404), self::json(['token' => 'jwt-1']), self::emptyList());
        $articles = new ArticlesEndpoint($this->tokenClient());

        try {
            $articles->search([]);
            $this->fail('TokenRequestException expected');
        } catch (TokenRequestException) {
        }

        $this->assertNotNull($articles->search([]));
        $this->assertSame(['/openapi/auth/token', '/openapi/auth/token', '/openapi/article/'], $this->paths());
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('answersWithoutToken')]
    public function test_an_answer_without_a_token_is_a_failed_login(array $answer): void {
        $this->handler->append(self::json($answer));

        try {
            (new ArticlesEndpoint($this->tokenClient()))->search([]);
            $this->fail('TokenRequestException expected');
        } catch (TokenRequestException) {
            $this->assertSame(['/openapi/auth/token'], $this->paths());
        }
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function answersWithoutToken(): array {
        return ['leeres Token' => [['token' => '']], 'kein Token' => [['message' => 'ok']]];
    }

    public function test_missing_credentials_send_no_token_request(): void {
        $auth = new OwnershipTokenAuthentication('api-key', '', 'ownership-1', Client::DEFAULT_BASE_URL, null, null, $this->httpClient());

        try {
            $auth->getAuthHeaders();
            $this->fail('TokenRequestException expected');
        } catch (TokenRequestException $e) {
            $this->assertStringContainsString('secret', $e->getMessage());
            $this->assertSame($e, $auth->getLastError());
        }
        $this->assertCount(0, $this->requests);
    }

    public function test_an_unreachable_auth_route_is_a_transport_error(): void {
        $unreachable = new ConnectException('Connection refused', new Request('POST', 'https://api.orgamax.de/openapi/auth/token'));
        $this->handler->append($unreachable, $unreachable, $unreachable);

        try {
            (new ArticlesEndpoint($this->tokenClient()))->search([]);
            $this->fail('ConnectException expected');
        } catch (ConnectException $e) {
            $this->assertSame($unreachable, $e);
        }
        // Nur der Client wiederholt, nicht zusätzlich der Token-Abruf.
        $this->assertSame(array_fill(0, 3, '/openapi/auth/token'), $this->paths());
    }

    public function test_an_unavailable_auth_route_is_not_reported_as_invalid_credentials(): void {
        $this->handler->append(new Response(503), self::json(['token' => 'jwt-1']), self::emptyList());
        $this->assertNotNull((new ArticlesEndpoint($this->tokenClient()))->search([]));

        // Der Schreibvorgang selbst ging nie hinaus.
        $this->requests = [];
        $this->handler->append(new Response(503));
        try {
            (new InvoicesEndpoint($this->tokenClient()))->send(new ID(74), ['kunde@example.org'], 'Ihre Rechnung');
            $this->fail('ServiceUnavailableException expected');
        } catch (ServiceUnavailableException) {
            $this->assertSame(['/openapi/auth/token'], $this->paths());
        }
    }

    private function tokenClient(?string $token = null): Client {
        return self::withoutWaiting(Client::fromCredentials('api-key', 'api-secret', 'ownership-1', Client::DEFAULT_BASE_URL, null, false, $this->httpClient(), $token));
    }

    /**
     * @return array<int, string>
     */
    private function paths(): array {
        return array_map(static fn ($request): string => $request->getUri()->getPath(), $this->requests);
    }

    private static function emptyList(): Response {
        return self::json(['meta' => ['count' => 0, 'totalCount' => 0], 'data' => []]);
    }
}
