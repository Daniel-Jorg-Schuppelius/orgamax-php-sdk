<?php
/*
 * Created on   : Sun Jul 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpensesEndpoint.php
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
use Orgamax\Entities\Expenses\{Expense, ExpenseList, ExpenseResponse};

class ExpensesEndpoint extends PagedEndpointAbstract implements SearchableEndpointInterface {
    protected string $endpoint = 'expense';

    public function create(Expense $data): ResourceResponse {
        self::logDebug('Creating expense', ['endpoint' => $this->endpoint]);

        return self::logInfoWithTimer(
            fn () => self::answer(ResourceResponse::class, parent::postContents($data->toWriteArray(), [], "{$this->getEndpointUrl()}/", self::anySuccess())),
            'Expense created'
        );
    }

    public function get(?ID $id = null): ?Expense {
        if (is_null($id)) {
            self::logErrorAndThrow(InvalidArgumentException::class, 'ID is required for getting an expense');
        }
        self::logDebug('Fetching expense', ['id' => $id->toString()]);

        return self::logDebugWithTimer(function () use ($id): ?Expense {
            $response = parent::getContents([], [], "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}");
            if (empty($response) || $response === '[]') {
                return null;
            }

            return ExpenseResponse::fromJson($response, self::$logger)->getData();
        }, "Expense fetched (ID: {$id->toString()})");
    }

    public function search(array $queryParams = [], array $options = []): ?ExpenseList {
        self::logDebug('Searching expenses', ['queryParams' => $queryParams]);

        return self::logDebugWithTimer(function () use ($queryParams, $options): ?ExpenseList {
            $response = parent::getContents($queryParams, $options);
            if (empty($response) || $response === '[]') {
                return null;
            }

            return ExpenseList::fromJson($response, self::$logger);
        }, 'Expenses search completed');
    }

    /**
     * @param array<string, mixed> $overrides Felder, die unverändert in den Body gehen — auch null oder '', um ein Feld zu leeren
     */
    public function update(ID $id, Expense $data, array $overrides = []): bool {
        self::logDebug('Updating expense', ['id' => $id->toString()]);

        return self::logInfoWithTimer(function () use ($id, $data, $overrides): bool {
            parent::putContents(array_merge($data->toWriteArray(), $overrides), [], "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}", self::anySuccess());

            return true;
        }, "Expense updated (ID: {$id->toString()})");
    }

    public function delete(ID $id): bool {
        self::logDebug('Deleting expense', ['id' => $id->toString()]);

        return self::logInfoWithTimer(function () use ($id): bool {
            parent::deleteContents([], "{$this->getEndpointUrl()}/{$this->pathSegment($id->toString())}", self::anySuccess());

            return true;
        }, "Expense deleted (ID: {$id->toString()})");
    }

    /**
     * Löscht einen einzelnen Beleg (Receipt) einer Ausgabe.
     */
    public function deleteReceipt(ID $id): bool {
        self::logDebug('Deleting expense receipt', ['id' => $id->toString()]);

        return self::logInfoWithTimer(function () use ($id): bool {
            parent::deleteContents([], "{$this->getEndpointUrl()}/receipt/{$this->pathSegment($id->toString())}", self::anySuccess());

            return true;
        }, "Expense receipt deleted (ID: {$id->toString()})");
    }
}
