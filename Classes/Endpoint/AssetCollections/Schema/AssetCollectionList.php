<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections\Schema;

use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of asset collections
 *
 * @implements \IteratorAggregate<AssetCollection>
 */
final readonly class AssetCollectionList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<AssetCollection>
     */
    public array $assetCollections;

    public function __construct(AssetCollection ...$assetCollections)
    {
        $this->assetCollections = array_values($assetCollections);
    }

    /**
     * @param iterable<Model\AssetCollection> $assetCollections
     */
    public static function from(iterable $assetCollections, PersistenceManagerInterface $persistenceManager, AssetRepository $assetRepository): self
    {
        $items = [];
        foreach ($assetCollections as $assetCollection) {
            $items[] = AssetCollection::from($assetCollection, $persistenceManager, $assetRepository);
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
        yield from $this->assetCollections;
    }
}
