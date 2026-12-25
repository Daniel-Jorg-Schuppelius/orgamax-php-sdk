<?php
/*
 * Created on   : Sun Jul 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomersEndpoint.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\API\Endpoints;

use APIToolkit\Entities\ID;
use InvalidArgumentException;
use Orgamax\Contracts\Abstracts\API\PagedEndpointAbstract;
use Orgamax\Contracts\Interfaces\API\SearchableEndpointInterface;
use Orgamax\Entities\Common\ResourceResponse;
use Orgamax\Entities\Customers\{Customer, CustomerList, CustomerResponse};

class CustomersEndpoint extends PagedEndpointAbstract implements SearchableEndpointInterface {
    protected string $endpoint = 'customer';

    public function create(Customer $data): CustomerResponse {
        self::logDebug('Creating customer', ['endpoint' => $this->endpoint]);

        return self::logInfoWithTimer(
            fn () => self::answer(CustomerResponse::class, parent::postContents($data->toWriteArray(), [], "{$this->getEndpointUrl()}/", self::anySuccess())),
            'Customer created'
        );
    }

    public function get(?ID $id = null): ?Customer {
        if (is_null($id)) {
            self::logErrorAndThrow(InvalidArgumentException::class, 'ID is required for getting a customer');
        }
        self::logDebug('Fetching customer', ['id' => $id->toString()]);

        return self::logDebugWithTimer(function () use ($id): ?Customer {
            $response = parent::getContents([], [], "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}");
            if (empty($response) || $response === '[]') {
                return null;
            }

            return CustomerResponse::fromJson($response, self::$logger)->getData();
        }, "Customer fetched (ID: {$id->toString()})");
    }

    public function search(array $queryParams = [], array $options = []): ?CustomerList {
        self::logDebug('Searching customers', ['queryParams' => $queryParams]);

        return self::logDebugWithTimer(function () use ($queryParams, $options): ?CustomerList {
            $response = parent::getContents($queryParams, $options);
            if (empty($response) || $response === '[]') {
                return null;
            }

            return CustomerList::fromJson($response, self::$logger);
        }, 'Customers search completed');
    }

    /**
     * @param array<string, mixed> $overrides Felder, die unverändert in den Body gehen — auch null oder '', um ein Feld zu leeren
     */
    public function update(ID $id, Customer $data, array $overrides = []): ResourceResponse {
        self::logDebug('Updating customer', ['id' => $id->toString()]);
        $body = array_merge($data->toWriteArray(), $overrides);

        return self::logInfoWithTimer(
            fn () => self::answer(ResourceResponse::class, parent::putContents($body, self::updateOptions($body), "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}", self::anySuccess())),
            "Customer updated (ID: {$id->toString()})"
        );
    }
}
