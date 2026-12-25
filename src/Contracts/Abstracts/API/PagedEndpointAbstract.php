<?php
/*
 * Created on   : Wed Jul 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PagedEndpointAbstract.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Contracts\Abstracts\API;

use APIToolkit\Contracts\Abstracts\API\PagedEndpointAbstract as APIToolkitPagedEndpointAbstract;
use Generator;
use InvalidArgumentException;
use Orgamax\Contracts\Abstracts\ListResponseAbstract;
use Orgamax\Traits\WritesResources;

/**
 * Basis für Endpoints mit limit/offset-Suche.
 *
 * Die Spec nennt für limit die Vorgabe 20 und keinen Höchstwert; die Grenze
 * MAX_PAGE_SIZE setzt das SDK. Ob und wo der Server kappt, ist nicht
 * dokumentiert, deshalb richtet sich searchAll() nach dem, was er liefert.
 */
abstract class PagedEndpointAbstract extends APIToolkitPagedEndpointAbstract {
    use WritesResources;

    public const MAX_PAGE_SIZE = 250;

    /** false für Routen ohne limit/offset: Sie liefern immer alles. */
    protected const PAGINATED = true;

    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $options
     */
    abstract public function search(array $queryParams = [], array $options = []): ?ListResponseAbstract;

    /**
     * Iteriert alle Treffer einer Suche über sämtliche Seiten hinweg.
     *
     * Der Offset zählt die tatsächlich gelieferten Einträge. Eine kürzere
     * Seite als verlangt ist nur dann die letzte, wenn meta.totalCount
     * erreicht ist oder — wo die API keine Gesamtzahl liefert — die Seite
     * kürzer ist als eine frühere; sonst folgt eine weitere Anfrage.
     *
     * Nach dem Durchlauf nennt getReturn(), ob alles gelesen ist: false, wenn
     * $maxPages vorher erreicht war oder die Route weniger liefert als gemeldet.
     *
     * @param array<string, mixed> $queryParams Suchparameter ohne Seitenangaben
     * @param array<string, mixed> $options
     * @param int|null $maxPages Obergrenze für die Zahl geladener Seiten
     * @return Generator<int, mixed, mixed, bool>
     */
    public function searchAll(array $queryParams = [], int $pageSize = self::DEFAULT_PAGE_SIZE, array $options = [], ?int $maxPages = null): Generator {
        if ($maxPages !== null && $maxPages < 1) {
            self::logErrorAndThrow(InvalidArgumentException::class, 'Max pages must be at least 1');
        }

        if (!static::PAGINATED) {
            yield from $this->pageItems($queryParams, $options);

            return true;
        }

        $pageSize = max(1, min($pageSize, static::MAX_PAGE_SIZE));
        $offset = 0;
        $largestPage = 0;
        $previousItems = [];

        for ($page = 1; $maxPages === null || $page <= $maxPages; $page++) {
            $list = $this->search(array_merge($queryParams, ['limit' => $pageSize, 'offset' => $offset]), $options);
            $items = $list?->getValues() ?? [];
            $totalCount = $list?->getMeta()?->getTotalCount();

            // Dieselbe Seite noch einmal: Die Route wertet offset nicht aus.
            if ($items === [] || $items == $previousItems) {
                return $this->isComplete($queryParams, $offset, $totalCount);
            }

            foreach ($items as $item) {
                yield $offset++ => $item;
            }

            $count = count($items);
            $isLastPage = $totalCount !== null ? $offset >= $totalCount : $count < $largestPage;
            if ($count < $pageSize && $isLastPage) {
                return true;
            }

            $largestPage = max($largestPage, $count);
            $previousItems = $items;
        }

        self::logWarning("searchAll() of '{$this->endpoint}' stopped after {$maxPages} pages, the result may be incomplete.");

        return false;
    }

    /**
     * Ohne Filter muss die Zahl der Einträge zu totalCount passen; mit Filter
     * sagt die Spec nicht, worauf sich totalCount bezieht.
     *
     * @param array<string, mixed> $queryParams
     */
    private function isComplete(array $queryParams, int $delivered, ?int $totalCount): bool {
        if ($totalCount !== null && $delivered < $totalCount && array_diff_key($queryParams, ['orderBy' => true, 'desc' => true]) === []) {
            self::logWarning("orgaMAX delivered {$delivered} of {$totalCount} entries of '{$this->endpoint}'.");

            return false;
        }

        return true;
    }

    /**
     * Vom api-toolkit verlangt; searchAll() rechnet den Offset selbst.
     *
     * @return array<string, mixed>
     */
    protected function pageQueryParams(int $page, int $pageSize): array {
        return ['limit' => $pageSize, 'offset' => $page * $pageSize];
    }

    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $options
     * @return array<int, mixed>
     */
    protected function pageItems(array $queryParams, array $options): array {
        return $this->search($queryParams, $options)?->getValues() ?? [];
    }
}
