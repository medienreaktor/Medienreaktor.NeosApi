<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model\AssetSource\AssetProxy\AssetProxyInterface;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of assets
 *
 * @implements \IteratorAggregate<Asset>
 */
final readonly class AssetList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<Asset>
     */
    public array $assets;

    public function __construct(Asset ...$assets)
    {
        $this->assets = array_values($assets);
    }

    /**
     * @param iterable<AssetProxyInterface> $proxies
     */
    public static function from(iterable $proxies): self
    {
        $items = [];
        foreach ($proxies as $proxy) {
            $items[] = Asset::from($proxy);
        }
        return new self(...$items);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->assets;
    }
}
