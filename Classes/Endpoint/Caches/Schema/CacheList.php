<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Caches\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of caches
 *
 * @implements \IteratorAggregate<Cache>
 */
final readonly class CacheList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<Cache>
     */
    public array $caches;

    public function __construct(Cache ...$caches)
    {
        $this->caches = array_values($caches);
    }

    /**
     * @param array<string,array<string,mixed>> $configurations the caches' configurations by ID, each merged with the Default one
     */
    public static function from(array $configurations): self
    {
        $caches = [];
        foreach ($configurations as $identifier => $configuration) {
            $caches[] = Cache::from($identifier, $configuration);
        }
        return new self(...$caches);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->caches;
    }
}
