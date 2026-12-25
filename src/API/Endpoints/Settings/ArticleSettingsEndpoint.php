<?php
/*
 * Created on   : Sun Jul 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ArticleSettingsEndpoint.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\API\Endpoints\Settings;

use APIToolkit\Contracts\Abstracts\API\EndpointAbstract;
use APIToolkit\Contracts\Interfaces\NamedEntityInterface;
use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\NotAllowedException;
use Orgamax\Entities\Settings\ArticleSetting;
use Orgamax\Traits\WritesResources;

class ArticleSettingsEndpoint extends EndpointAbstract {
    use WritesResources;

    protected string $endpoint = 'setting/article';

    public function get(?ID $id = null): ?NamedEntityInterface {
        self::logErrorAndThrow(NotAllowedException::class, 'Article settings cannot be fetched, use GET setting/miscellaneous instead', [], null, 405);
    }

    /**
     * POST /setting/article — setzt Einheiten und/oder Kategorien und liefert
     * die aktuellen Artikel-Einstellungen zurück (Status 200).
     */
    public function create(ArticleSetting $data): ?ArticleSetting {
        self::logDebug('Creating article setting', ['endpoint' => $this->endpoint]);

        return self::logInfoWithTimer(
            fn (): ?ArticleSetting => self::answerOrNull(
                ArticleSetting::class,
                parent::postContents($data->toArray(), [], null, self::anySuccess()),
                static function (array $answer): ?array {
                    $item = array_is_list($answer) ? ($answer[0] ?? null) : $answer;

                    return is_array($item) ? $item : null;
                }
            ),
            'Article setting created'
        );
    }
}
