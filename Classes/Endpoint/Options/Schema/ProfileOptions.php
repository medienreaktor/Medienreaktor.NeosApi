<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Options\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * What a profile can be changed with
 */
final readonly class ProfileOptions implements ProvidesSchema
{
    /**
     * @param InterfaceLanguageList $interfaceLanguages the interface languages of Neos, in the order of Neos.Neos.userInterface.availableLanguages
     * @param string $defaultInterfaceLanguage the locale of Neos.Neos.userInterface.defaultLanguage, the interface language of a user without the preference interfaceLanguage
     */
    public function __construct(
        public InterfaceLanguageList $interfaceLanguages,
        public string $defaultInterfaceLanguage,
    ) {
    }

    /**
     * @param array<string, string> $availableLanguages locale identifier => label
     */
    public static function from(array $availableLanguages, string $defaultLanguage): self
    {
        $languages = [];
        foreach ($availableLanguages as $locale => $label) {
            $languages[] = new InterfaceLanguage((string)$locale, $label);
        }
        return new self(new InterfaceLanguageList(...$languages), $defaultLanguage);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
