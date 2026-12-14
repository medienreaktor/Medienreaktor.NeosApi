<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections\Response;

use Neos\Api\Endpoint\AssetCollections\Schema\AssetCollection;
use Neos\Api\Shared\Response\CreatedTrait;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponseWithHeaders;

/**
 * A 201 with the new asset collection and where to find it
 */
final readonly class AssetCollectionCreatedResponse implements ApiResponseWithHeaders
{
    use CreatedTrait;

    private function __construct(
        private AssetCollection $assetCollection,
    ) {
    }

    public static function from(Model\AssetCollection $assetCollection, PersistenceManagerInterface $persistenceManager, AssetRepository $assetRepository): self
    {
        return new self(AssetCollection::from($assetCollection, $persistenceManager, $assetRepository));
    }

    public static function description(): string
    {
        return 'The asset collection was created';
    }

    public static function locationDescription(): string
    {
        return 'The URI of the new asset collection, relative to the request URI';
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(AssetCollection::class);
    }

    public function body(): AssetCollection
    {
        return $this->assetCollection;
    }

    public function headers(): array
    {
        // resolved against POST …/assetcollections, this is …/assetcollections/{id}, whatever the API's URI prefix is
        return ['Location' => 'assetcollections/' . $this->assetCollection->id->value];
    }
}
