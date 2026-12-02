<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\I18n;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Core\Bootstrap;

/**
 * Translates labels of the Neos configuration to the request's language without passing a translator down to every
 * schema: LabelTranslator, the singleton ApiLanguageMiddleware sets up for each request
 */
#[Flow\Proxy(false)]
final class Label
{
    private function __construct()
    {
    }

    /**
     * @return string|null the label translated, see LabelTranslator::translate()
     */
    public static function translate(mixed $label): ?string
    {
        return Bootstrap::$staticObjectManager->get(LabelTranslator::class)->translate($label);
    }
}
