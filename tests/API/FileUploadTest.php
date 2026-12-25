<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FileUploadTest.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Tests\API;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Promise\{Create, PromiseInterface};
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\FilesEndpoint;
use Psr\Http\Message\RequestInterface;
use Tests\Contracts\TransportTest;

/** Datei-Upload über den echten Multipart-Weg (orgamax-05, orgamax-13). */
class FileUploadTest extends TransportTest {
    private const FIXTURE = __DIR__ . '/../Fixtures/sample.txt';

    public function test_upload_sends_file_kind_and_tags(): void {
        $this->handler->append(self::json(['data' => ['receiptNumber' => '1234abc']], 201));

        $data = (new FilesEndpoint($this->client()))->upload(self::FIXTURE, 'Rechnungseingang', ['#foo', '#bar']);

        $this->assertSame('1234abc', $data?->getReceiptNumber());
        $this->assertStringStartsWith('multipart/form-data; boundary=', $this->requests[0]->getHeaderLine('Content-Type'));
        $body = (string) $this->requests[0]->getBody();
        $this->assertStringContainsString('name="kind"', $body);
        $this->assertStringContainsString("\r\n\r\nRechnungseingang\r\n", $body);
        $this->assertSame(2, substr_count($body, 'name="tags[]"'));
        $this->assertStringContainsString("\r\n\r\n#foo\r\n", $body);
        $this->assertStringContainsString('name="file"; filename="sample.txt"', $body);
        $this->assertStringContainsString((string) file_get_contents(self::FIXTURE), $body);
    }

    public function test_upload_repeated_after_a_token_refresh_sends_the_whole_file_again(): void {
        // Wie der cURL-Handler: Body von vorn lesen und den Request nicht behalten — der
        // Recorder der Basisklasse hielte sonst den Stream des ersten Versuchs offen.
        $answers = [new Response(401), self::json(['token' => 'jwt-2']), self::json(['data' => ['receiptNumber' => '1234abc']], 201)];
        $bodies = [];
        $transport = new HttpClient(['handler' => static function (RequestInterface $request) use (&$answers, &$bodies): PromiseInterface {
            $bodies[] = (string) $request->getBody();

            return Create::promiseFor(array_shift($answers));
        }]);
        $client = self::withoutWaiting(Client::fromCredentials('key', 'secret', 'own', Client::DEFAULT_BASE_URL, null, false, $transport, 'jwt-expired'));

        (new FilesEndpoint($client))->upload(self::FIXTURE);

        $this->assertCount(3, $bodies);
        $this->assertStringContainsString((string) file_get_contents(self::FIXTURE), $bodies[0]);
        $this->assertStringContainsString((string) file_get_contents(self::FIXTURE), $bodies[2]);
    }

    public function test_a_missing_or_unreadable_file_is_rejected_before_sending(): void {
        $unreadable = (string) tempnam(sys_get_temp_dir(), 'orgamax');
        chmod($unreadable, 0);

        try {
            foreach ([$unreadable, __DIR__ . '/fehlt.pdf', __DIR__] as $path) {
                if (is_file($path) && is_readable($path)) {
                    // Der Superuser liest jede Datei.
                    continue;
                }
                try {
                    (new FilesEndpoint($this->client()))->upload($path);
                    $this->fail("{$path} was accepted");
                } catch (InvalidArgumentException $e) {
                    $this->assertStringContainsString($path, $e->getMessage());
                }
            }
        } finally {
            unlink($unreadable);
        }
        $this->assertCount(0, $this->requests);
    }
}
