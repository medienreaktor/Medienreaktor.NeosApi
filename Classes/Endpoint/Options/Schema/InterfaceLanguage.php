<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Options\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * An interface language of Neos, one of Neos.Neos.userInterface.availableLanguages
 */
final readonly class InterfaceLanguage implements ProvidesSchema
{
    /**
     * @param string $locale the locale identifier, what the preference interfaceLanguage of a profile takes
     * @param string $label the label Neos gives the language, e.g. Deutsch – German
     */
    public function __construct(
        public string $locale,
        public string $label,
    ) {
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
