<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections;

use Neos\Api\Endpoint\AssetCollections\RequestBody\AssetCollectionCreate;
use Neos\Api\Endpoint\AssetCollections\RequestBody\AssetCollectionUpdate;
use Neos\Api\Endpoint\AssetCollections\Response\AssetCollectionCreatedResponse;
use Neos\Api\Endpoint\AssetCollections\Response\AssetCollectionListingResponse;
use Neos\Api\Endpoint\AssetCollections\Response\AssetCollectionResponse;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;

/**
 * The collections of the media library, groups of assets
 */
final readonly class AssetCollections
{
    public function __construct(
        private AssetCollectionRepository $assetCollectionRepository,
        private AssetRepository $assetRepository,
        private SiteRepository $siteRepository,
        private PersistenceManagerInterface $persistenceManager,
    ) {
    }

    #[Operation(
        path: '/assetcollections',
        method: 'GET',
        summary: 'List the asset collections',
        description: 'All collections of the media library, sorted by title, each with its tags. The collections are the account\'s, as Neos\' media privileges allow; assetCount counts as Neos does, also assets the account can\'t see.',
        operationId: 'listAssetCollections',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETCOLLECTIONS_READ],
        ],
    )]
    public function list(): AssetCollectionListingResponse
    {
        /** @var iterable<Model\AssetCollection> $assetCollections */
        $assetCollections = $this->assetCollectionRepository->findAll();
        return AssetCollectionListingResponse::from($assetCollections, $this->persistenceManager, $this->assetRepository);
    }

    #[Operation(
        path: '/assetcollections',
        method: 'POST',
        summary: 'Create an asset collection',
        operationId: 'createAssetCollection',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETCOLLECTIONS_CREATE],
        ],
    )]
    public function create(
        #[RequestBody(description: 'The collection')] AssetCollectionCreate $newAssetCollection,
    ): AssetCollectionCreatedResponse {
        $assetCollection = new Model\AssetCollection($newAssetCollection->title->value);
        $this->assetCollectionRepository->add($assetCollection);
        $this->persistenceManager->persistAll();
        return AssetCollectionCreatedResponse::from($assetCollection, $this->persistenceManager, $this->assetRepository);
    }

    #[Operation(
        path: '/assetcollections/{assetCollectionId}',
        method: 'GET',
        summary: 'Get an asset collection',
        operationId: 'getAssetCollection',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETCOLLECTIONS_READ],
        ],
    )]
    public function get(Schema\AssetCollectionId $assetCollectionId): AssetCollectionResponse|NotFoundResponse
    {
        $assetCollection = $this->assetCollectionRepository->findByIdentifier($assetCollectionId->value);
        if (!$assetCollection instanceof Model\AssetCollection) {
            return NotFoundResponse::because(sprintf('There is no asset collection with the ID %s', $assetCollectionId->value));
        }
        return AssetCollectionResponse::from($assetCollection, $this->persistenceManager, $this->assetRepository);
    }

    #[Operation(
        path: '/assetcollections/{assetCollectionId}',
        method: 'PATCH',
        summary: 'Change an asset collection',
        description: 'Changes the given properties and leaves the others as they are.',
        operationId: 'updateAssetCollection',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETCOLLECTIONS_UPDATE],
        ],
    )]
    public function update(
        Schema\AssetCollectionId $assetCollectionId,
        #[RequestBody(description: 'The properties to change')] AssetCollectionUpdate $patch,
    ): AssetCollectionResponse|NotFoundResponse {
        $assetCollection = $this->assetCollectionRepository->findByIdentifier($assetCollectionId->value);
        if (!$assetCollection instanceof Model\AssetCollection) {
            return NotFoundResponse::because(sprintf('There is no asset collection with the ID %s', $assetCollectionId->value));
        }
        $patch->applyTo($assetCollection);
        $this->assetCollectionRepository->update($assetCollection);
        $this->persistenceManager->persistAll();
        return AssetCollectionResponse::from($assetCollection, $this->persistenceManager, $this->assetRepository);
    }

    #[Operation(
        path: '/assetcollections/{assetCollectionId}',
        method: 'DELETE',
        summary: 'Delete an asset collection',
        description: 'Deletes the collection, the assets in it stay. Sites with it as their asset collection get none, as in the Neos media browser.',
        operationId: 'deleteAssetCollection',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETCOLLECTIONS_DELETE],
        ],
    )]
    public function delete(Schema\AssetCollectionId $assetCollectionId): ?NotFoundResponse
    {
        $assetCollection = $this->assetCollectionRepository->findByIdentifier($assetCollectionId->value);
        if (!$assetCollection instanceof Model\AssetCollection) {
            return NotFoundResponse::because(sprintf('There is no asset collection with the ID %s', $assetCollectionId->value));
        }
        // the site's reference would keep it from being deleted
        $query = $this->siteRepository->createQuery();
        /** @var iterable<Site> $sites */
        $sites = $query->matching($query->equals('assetCollection', $assetCollection))->execute();
        foreach ($sites as $site) {
            $site->setAssetCollection(null);
            $this->siteRepository->update($site);
        }
        $this->assetCollectionRepository->remove($assetCollection);
        $this->persistenceManager->persistAll();
        return null;
    }
}
