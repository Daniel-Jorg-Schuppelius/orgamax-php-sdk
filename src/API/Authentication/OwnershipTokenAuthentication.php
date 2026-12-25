<?php
/*
 * Created on   : Wed Jul 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OwnershipTokenAuthentication.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\API\Authentication;

use APIToolkit\Contracts\Interfaces\API\RefreshableAuthenticationInterface;
use APIToolkit\Exceptions\{ApiException, RequestTimeoutException, TooManyRequestsException};
use ERRORToolkit\Traits\ErrorLog;
use Exception;
use GuzzleHttp\Client as HttpClient;
use Orgamax\API\Client;
use Orgamax\API\Endpoints\AuthEndpoint;
use Orgamax\Exceptions\TokenRequestException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Bearer-Authentifizierung mit selbstbeschafftem Token.
 *
 * Das JWT der orgaMAX-API läuft ab. Diese Authentifizierung hält API-Key,
 * -Secret und ownershipId und besorgt sich über POST /auth/token bei Bedarf
 * ein neues Token — auch nach einem 401: der ClientAbstract ruft dafür
 * refresh() auf und wiederholt den Request einmal, bevor er den Fehler
 * durchreicht. Ohne sie muss jede einbettende Anwendung den Token-Lebenszyklus
 * selbst nachbauen.
 */
class OwnershipTokenAuthentication implements RefreshableAuthenticationInterface {
    use ErrorLog;

    protected string $apiKey;

    protected string $apiSecret;

    protected string $ownershipId;

    protected string $baseUrl;

    protected ?string $token = null;

    protected ?HttpClient $httpClient;

    protected ?Throwable $lastError = null;

    /** Der Client fragt nach einer Ablehnung sofort refresh(); die Antwort steht dann schon fest. */
    private bool $justRejected = false;

    public function __construct(
        string $apiKey,
        #[\SensitiveParameter] string $apiSecret,
        string $ownershipId,
        string $baseUrl = Client::DEFAULT_BASE_URL,
        #[\SensitiveParameter] ?string $token = null,
        ?LoggerInterface $logger = null,
        ?HttpClient $httpClient = null
    ) {
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
        $this->ownershipId = $ownershipId;
        $this->baseUrl = $baseUrl;
        $this->token = $token;
        $this->httpClient = $httpClient;

        $this->initializeLogger($logger);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array {
        return [
            'apiKey' => $this->apiKey,
            'apiSecret' => '[redacted]',
            'ownershipId' => $this->ownershipId,
            'token' => $this->token === null ? null : '[redacted]',
        ];
    }

    /**
     * Ohne Token geht kein Request hinaus: Scheitert der Abruf, wirft die
     * Methode die Ursache — Netz- und Serverfehler unverändert, alles andere
     * als {@see TokenRequestException}.
     *
     * @return array<string, string>
     */
    public function getAuthHeaders(): array {
        if ($this->token === null || $this->token === '') {
            // Einen vorübergehenden Fehler wiederholt schon der Client, der hier fragt.
            $this->requestToken(1);
        }

        return ['Authorization' => 'Bearer ' . $this->token];
    }

    public function getType(): string {
        return 'Bearer';
    }

    public function isValid(): bool {
        return $this->token !== null && $this->token !== ''
            || ($this->apiKey !== '' && $this->apiSecret !== '' && $this->ownershipId !== '');
    }

    /**
     * Das aktuelle Token — null, solange keines beschafft wurde. Anwendungen
     * können es persistieren und beim nächsten Start wieder mitgeben.
     */
    public function getToken(): ?string {
        return $this->token;
    }

    /**
     * Warum der letzte Token-Abruf gescheitert ist — null nach einem
     * erfolgreichen. Nach einem 401 reicht der Client nur diesen 401 weiter;
     * hier steht, ob die Auth-Route abgelehnt hat oder nicht erreichbar war.
     */
    public function getLastError(): ?Throwable {
        return $this->lastError;
    }

    public function refresh(): bool {
        if ($this->justRejected) {
            $this->justRejected = false;

            return false;
        }

        try {
            $this->requestToken();
        } catch (Throwable) {
            // Der Vertrag verlangt false statt einer Ausnahme, damit der
            // ursprüngliche Fehler (z. B. 401) durchgereicht werden kann.
            $this->justRejected = false;

            return false;
        }

        return true;
    }

    /**
     * @param int|null $attempts Höchstzahl der Versuche, null = Vorgabe des Clients
     */
    private function requestToken(?int $attempts = null): void {
        $this->lastError = null;

        if ($this->apiKey === '' || $this->apiSecret === '' || $this->ownershipId === '') {
            $this->reject('API key, secret or ownershipId missing');
        }

        try {
            $authClient = Client::forCredentials($this->apiKey, $this->apiSecret, $this->baseUrl, self::$logger, false, $this->httpClient);
            if ($attempts !== null) {
                $authClient->setMaxRetries($attempts);
            }
            $token = (new AuthEndpoint($authClient, self::$logger))->token($this->ownershipId)->getToken();
        } catch (Throwable $e) {
            if (self::isTransient($e)) {
                self::logWarning('orgaMAX token request failed: ' . $e->getMessage());
                $this->lastError = $e;

                throw $e;
            }

            $this->reject($e->getMessage(), $e);
        }

        if ($token === null || $token === '') {
            $this->reject('the answer contains no token');
        }

        $this->token = $token;
    }

    /** Netzfehler, Überlast und Serverfehler sagen nichts über die Zugangsdaten. */
    private static function isTransient(Throwable $e): bool {
        return $e instanceof ClientExceptionInterface
            || $e instanceof TooManyRequestsException
            || $e instanceof RequestTimeoutException
            || ($e instanceof ApiException && $e->getCode() >= 500);
    }

    private function reject(string $reason, ?Throwable $cause = null): never {
        $rejection = new TokenRequestException(
            "orgaMAX token request rejected: {$reason}",
            401,
            $cause instanceof ApiException ? $cause->getResponse() : null,
            $cause instanceof Exception ? $cause : null,
            self::$logger
        );
        $this->lastError = $cause ?? $rejection;
        $this->justRejected = true;

        throw $rejection;
    }
}
