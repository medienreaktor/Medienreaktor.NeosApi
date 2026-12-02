<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Schema;

use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The collections an asset is in
 *
 * @implements \IteratorAggregate<AssetCollectionReference>
 */
final readonly class AssetCollectionReferenceList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<AssetCollectionReference>
     */
    public array $assetCollections;

    public function __construct(AssetCollectionReference ...$assetCollections)
    {
        $this->assetCollections = array_values($assetCollections);
    }

    /**
     * The collections sorted by title
     *
     * @param iterable<Model\AssetCollection> $assetCollections
     */
    public static function from(iterable $assetCollections, PersistenceManagerInterface $persistenceManager): self
    {
        $assetCollections = [...$assetCollections];
        usort($assetCollections, static fn (Model\AssetCollection $a, Model\AssetCollection $b) => strcasecmp($a->getTitle(), $b->getTitle()));
        $items = [];
        foreach ($assetCollections as $assetCollection) {
            $items[] = AssetCollectionReference::from($assetCollection, $persistenceManager);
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
