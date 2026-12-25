<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TransportTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\Contracts;

use GuzzleHttp\{Client as HttpClient, HandlerStack};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Orgamax\API\Client;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Basis für Tests gegen den echten Client: Statuscodes, Fehlerabbildung, URL
 * und Wiederholung entstehen dort und nicht im MockApiClient.
 */
abstract class TransportTest extends TestCase {
    /** @var array<int, RequestInterface> */
    protected array $requests = [];

    protected MockHandler $handler;

    protected function setUp(): void {
        parent::setUp();
        $this->handler = new MockHandler;
        $this->requests = [];
    }

    protected function client(?LoggerInterface $logger = null): Client {
        return self::withoutWaiting(new Client('jwt-token', Client::DEFAULT_BASE_URL, $logger, false, $this->httpClient()));
    }

    protected static function withoutWaiting(Client $client): Client {
        $client->setRequestInterval(0.0);
        $client->setBaseRetryDelay(0);

        return $client;
    }

    /**
     * Guzzles Middleware::history() schreibt in ein array|ArrayAccess und ist
     * damit nicht typisierbar; dieser Recorder hält nur die Requests fest.
     */
    protected function httpClient(): HttpClient {
        $stack = HandlerStack::create($this->handler);
        $stack->push(function (callable $handler): callable {
            return function (RequestInterface $request, array $options) use ($handler) {
                $this->requests[] = $request;

                return $handler($request, $options);
            };
        });

        return new HttpClient(['handler' => $stack]);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    protected static function json(array $data, int $status = 200): Response {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($data));
    }
}
