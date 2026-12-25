<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LogRedactionTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use APIToolkit\Entities\ID;
use GuzzleHttp\Psr7\Response;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\{AuthEndpoint, FilesEndpoint, InvoicesEndpoint};
use Psr\Log\AbstractLogger;
use Stringable;
use Tests\Contracts\TransportTest;

/** Das Debug-Log trägt weder Dateiinhalte noch Anmeldedaten oder Empfänger (orgamax-05, orgamax-12). */
class LogRedactionTest extends TransportTest {
    private const FILE_CONTENT = 'IBAN DE02120300000000202051 Muster GmbH';

    public function test_upload_logs_neither_file_content_nor_local_path(): void {
        $directory = sys_get_temp_dir() . '/orgamax-sdk-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $file = $directory . '/beleg.txt';
        file_put_contents($file, self::FILE_CONTENT);
        $this->handler->append(self::json(['data' => ['payee' => 'Muster GmbH']], 201));

        try {
            $log = $this->logged(fn (Client $client, AbstractLogger $logger) => (new FilesEndpoint($client, $logger))->upload($file, 'Rechnungseingang'));
        } finally {
            unlink($file);
            rmdir($directory);
        }

        $this->assertStringContainsString(self::FILE_CONTENT, (string) $this->requests[0]->getBody());
        $this->assertStringNotContainsString(self::FILE_CONTENT, $log);
        $this->assertStringNotContainsString($directory, $log);
        $this->assertStringContainsString('beleg.txt', $log);
        $this->assertStringContainsString('Rechnungseingang', $log);
    }

    public function test_file_content_handed_over_as_text_is_not_logged_either(): void {
        $this->handler->append(new Response(201));

        $log = $this->logged(fn (Client $client) => $client->post('file/upload', ['multipart' => [
            ['name' => 'file', 'filename' => 'beleg.txt', 'contents' => self::FILE_CONTENT],
        ]]));

        $this->assertStringNotContainsString(self::FILE_CONTENT, $log);
        $this->assertStringContainsString('beleg.txt', $log);
    }

    public function test_token_request_logs_no_part_of_the_credentials(): void {
        $this->handler->append(self::json(['token' => 'JWT.SECRET.VALUE']));

        $log = $this->logged(function (Client $client, AbstractLogger $logger): void {
            $auth = self::withoutWaiting(Client::forCredentials('KEY', 'S3CRET', Client::DEFAULT_BASE_URL, $logger, false, $this->httpClient()));
            (new AuthEndpoint($auth, $logger))->token('own-4711');
        });

        $this->assertSame('{"ownershipId":"own-4711"}', (string) $this->requests[0]->getBody());
        $this->assertStringContainsString('auth/token', $log);
        foreach (['own-4711', 'S3CRET', base64_encode('KEY:S3CRET'), 'JWT.SECRET.VALUE'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_sending_an_invoice_logs_the_number_of_recipients_only(): void {
        $this->handler->append(new Response(200, [], 'Ok'));

        $log = $this->logged(fn (Client $client, AbstractLogger $logger) => (new InvoicesEndpoint($client, $logger))->send(new ID(74), ['kunde@example.org', 'zweiter@example.org'], 'Ihre Rechnung'));

        $this->assertStringContainsString('kunde@example.org', (string) $this->requests[0]->getBody());
        $this->assertStringNotContainsString('@example.org', $log);
        $this->assertStringContainsString('"recipients":2', $log);
    }

    /**
     * Alles, was ein Formatter aus Meldung und Kontext schreiben kann — auch
     * über __toString() eines Streams, wie es Monolog tut.
     *
     * @param callable(Client, AbstractLogger): mixed $call
     */
    private function logged(callable $call): string {
        $logger = new class extends AbstractLogger {
            public string $log = '';

            public function log($level, string|Stringable $message, array $context = []): void {
                array_walk_recursive($context, function (mixed &$value): void {
                    $value = match (true) {
                        $value instanceof Stringable => (string) $value,
                        is_resource($value) => 'resource',
                        default => $value,
                    };
                });
                $this->log .= $message . ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) . "\n";
            }
        };

        $call($this->client($logger), $logger);

        return $logger->log;
    }
}
