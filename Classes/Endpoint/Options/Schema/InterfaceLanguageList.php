<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Options\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of interface languages of Neos
 *
 * @implements \IteratorAggregate<InterfaceLanguage>
 */
final readonly class InterfaceLanguageList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<InterfaceLanguage>
     */
    public array $languages;

    public function __construct(InterfaceLanguage ...$languages)
    {
        $this->languages = array_values($languages);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->languages;
    }
}
