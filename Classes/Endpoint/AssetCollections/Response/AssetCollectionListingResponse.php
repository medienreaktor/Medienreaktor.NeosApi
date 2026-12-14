<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections\Response;

use Neos\Api\Endpoint\AssetCollections\Schema\AssetCollectionList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * All asset collections, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class AssetCollectionListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public AssetCollectionList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<Model\AssetCollection> $assetCollections
     */
    public static function from(iterable $assetCollections, PersistenceManagerInterface $persistenceManager, AssetRepository $assetRepository): self
    {
        $data = AssetCollectionList::from($assetCollections, $persistenceManager, $assetRepository);
        return new self($data, new ListingMeta(count($data->assetCollections)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
