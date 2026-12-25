<?php
/*
 * Created on   : Sun Jul 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OffersEndpoint.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\API\Endpoints;

use APIToolkit\Entities\ID;
use InvalidArgumentException;
use Orgamax\Contracts\Abstracts\API\DocumentEndpointAbstract;
use Orgamax\Contracts\Interfaces\API\SearchableEndpointInterface;
use Orgamax\Entities\Offers\{Offer, OfferList, OfferResponse};

class OffersEndpoint extends DocumentEndpointAbstract implements SearchableEndpointInterface {
    protected string $endpoint = 'offer';

    public function get(?ID $id = null): ?Offer {
        if (is_null($id)) {
            self::logErrorAndThrow(InvalidArgumentException::class, 'ID is required for getting an offer');
        }
        self::logDebug('Fetching offer', ['id' => $id->toString()]);

        return self::logDebugWithTimer(function () use ($id): ?Offer {
            $response = parent::getContents([], [], "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}");
            if (empty($response) || $response === '[]') {
                return null;
            }

            return OfferResponse::fromJson($response, self::$logger)->getData();
        }, "Offer fetched (ID: {$id->toString()})");
    }

    /**
     * Legt ein Angebot an (POST /offer/). orgaMAX vergibt die Nummer aus den
     * Angebotseinstellungen; das Angebot entsteht im Zustand `open`.
     */
    public function create(Offer $data): ?Offer {
        if (!$data->isValid()) {
            self::logErrorAndThrow(InvalidArgumentException::class, 'Offer data is not valid: customerId is required');
        }
        self::logDebug('Creating offer', ['endpoint' => $this->endpoint]);

        return self::logInfoWithTimer(
            fn (): ?Offer => $this->offerFrom(parent::postContents($data->toWriteArray(), [], "{$this->getEndpointUrl()}/", self::anySuccess())),
            'Offer created'
        );
    }

    /**
     * Ändert ein Angebot (PUT /offer/{id}). Gesendete Positionen ersetzen die
     * ganze Liste; ein schon fakturiertes Angebot lehnt orgaMAX ab (LOCKED).
     *
     * @param array<string, mixed> $overrides Felder, die unverändert in den Body gehen — auch null oder '', um ein Feld zu leeren
     */
    public function update(ID $id, Offer $data, array $overrides = []): ?Offer {
        self::logDebug('Updating offer', ['id' => $id->toString()]);

        return self::logInfoWithTimer(
            fn (): ?Offer => $this->offerFrom(parent::putContents(array_merge($data->toWriteArray(), $overrides), [], "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}", self::anySuccess())),
            "Offer updated (ID: {$id->toString()})"
        );
    }

    public function search(array $queryParams = [], array $options = []): ?OfferList {
        self::logDebug('Searching offers', ['queryParams' => $queryParams]);

        return self::logDebugWithTimer(function () use ($queryParams, $options): ?OfferList {
            $response = parent::getContents($queryParams, $options);
            if (empty($response) || $response === '[]') {
                return null;
            }

            return OfferList::fromJson($response, self::$logger);
        }, 'Offers search completed');
    }

    /** Das Antwortschema OfferData führt data als Liste; gelesen werden auch der übliche Envelope und das Angebot ohne Envelope. */
    private function offerFrom(string $response): ?Offer {
        return self::answerOrNull(OfferResponse::class, $response, static function (array $answer): array {
            $offer = array_key_exists('data', $answer) ? $answer['data'] : $answer;

            return ['data' => is_array($offer) && array_is_list($offer) ? ($offer[0] ?? null) : $offer];
        })?->getData();
    }
}
