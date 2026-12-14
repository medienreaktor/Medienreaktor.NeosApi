<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections\Response;

use Neos\Api\Endpoint\AssetCollections\Schema\AssetCollection;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with an asset collection
 *
 * Wraps the AssetCollection schema, which other bodies nest as well (the listing, AssetCollectionCreatedResponse)
 */
final readonly class AssetCollectionResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private AssetCollection $assetCollection,
    ) {
    }

    public static function from(Model\AssetCollection $assetCollection, PersistenceManagerInterface $persistenceManager, AssetRepository $assetRepository): self
    {
        return new self(AssetCollection::from($assetCollection, $persistenceManager, $assetRepository));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(AssetCollection::class);
    }

    public function body(): AssetCollection
    {
        return $this->assetCollection;
    }
}
