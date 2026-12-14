<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections\Schema;

use Neos\Api\Endpoint\AssetTags\Schema\AssetTagReferenceList;
use Neos\Flow\Core\Bootstrap;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A collection of the media library, a group of assets: an asset may be in several
 */
final readonly class AssetCollection implements ProvidesSchema
{
    /**
     * @param int $assetCount how many assets are in the collection, counted as Neos does: also the ones the account can't see
     * @param AssetTagReferenceList $tags the tags of the collection, sorted by label, read-only in the API
     */
    public function __construct(
        public AssetCollectionId $id,
        public AssetCollectionTitle $title,
        public int $assetCount,
        public AssetTagReferenceList $tags,
    ) {
    }

    /**
     * The asset count needs the AssetRepository: a static named constructor can't have it injected, so it is fetched
     * from Flow's object manager, as Flow does where its injection can't reach
     */
    public static function from(Model\AssetCollection $assetCollection): self
    {
        return new self(
            AssetCollectionId::fromAssetCollection($assetCollection),
            AssetCollectionTitle::fromString($assetCollection->getTitle()),
            Bootstrap::$staticObjectManager->get(AssetRepository::class)->countByAssetCollection($assetCollection),
            AssetTagReferenceList::from($assetCollection->getTags()),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
