<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets;

use Doctrine\Common\Collections\ArrayCollection;
use Neos\Api\Endpoint\AssetCollections;
use Neos\Api\Endpoint\Assets\Domain\AssetQuery;
use Neos\Api\Endpoint\Assets\RequestBody\AssetUpdate;
use Neos\Api\Endpoint\Assets\RequestBody\AssetVariantCreate;
use Neos\Api\Endpoint\Assets\Response\AssetCreatedResponse;
use Neos\Api\Endpoint\Assets\Response\AssetImportFailedResponse;
use Neos\Api\Endpoint\Assets\Response\AssetListingResponse;
use Neos\Api\Endpoint\Assets\Response\AssetResponse;
use Neos\Api\Endpoint\Assets\Response\AssetSourceListingResponse;
use Neos\Api\Endpoint\Assets\Response\AssetUsageListingResponse;
use Neos\Api\Endpoint\Assets\Response\AssetVariantListingResponse;
use Neos\Api\Endpoint\AssetTags;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Api\Infrastructure\ContentRepository\NodeSerializer;
use Neos\Api\Infrastructure\Http\MultipartForm;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Parameter\Limit;
use Neos\Api\Shared\Parameter\Offset;
use Neos\Api\Shared\Parameter\Sort;
use Neos\Api\Shared\Response\BadRequestResponse;
use Neos\Api\Shared\Response\ConflictResponse;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\ResourceManagement\Exception as ResourceException;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Model\AssetSource\AssetNotFoundExceptionInterface;
use Neos\Media\Domain\Model\AssetSource\AssetProxy\HasRemoteOriginalInterface;
use Neos\Media\Domain\Model\AssetSource\AssetSourceConnectionExceptionInterface;
use Neos\Media\Domain\Model\AssetSource\Neos\NeosAssetProxy;
use Neos\Media\Domain\Model\AssetSource\Neos\NeosAssetSource;
use Neos\Media\Domain\Model\AssetSource\SupportsCollectionsInterface;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\TagRepository;
use Neos\Media\Domain\Service\AssetService;
use Neos\Media\Domain\Service\AssetSourceService;
use Neos\Media\Domain\Service\ImageService;
use Neos\Media\Domain\Strategy\AssetModelMappingStrategyInterface;
use Neos\Media\Exception\AssetServiceException;
use Neos\Media\Exception\AssetSourceServiceException;
use Neos\Media\Exception\ImageFileException;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\Parameter;
use Neos\OpenApi\Attributes\RequestBody;
use Neos\Schematic\Exception\InstantiationFailed;
use Neos\Utility\MediaTypes;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The assets of the asset sources: neos, the media library of Neos, and remote ones
 */
final readonly class Assets
{
    /**
     * The asset source of the media library of Neos, the only one whose assets can be changed and that takes uploads:
     * the assets of other sources are imported first
     */
    private const string NEOS = 'neos';

    public function __construct(
        private AssetSourceService $assetSourceService,
        private AssetService $assetService,
        private AssetRepository $assetRepository,
        private TagRepository $tagRepository,
        private AssetCollectionRepository $assetCollectionRepository,
        private ImageService $imageService,
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private NodeSerializer $nodeSerializer,
        private PersistenceManagerInterface $persistenceManager,
        private ResourceManager $resourceManager,
        private AssetModelMappingStrategyInterface $assetModelMappingStrategy,
    ) {
    }

    #[Operation(
        path: '/assets',
        method: 'GET',
        summary: 'List the asset sources',
        description: 'The configured asset sources, whose assets are below /assets/{assetSourceId}: neos, the media library of Neos, and remote ones like a DAM, with what they support, in their configured order.',
        operationId: 'listAssetSources',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_READ],
        ],
    )]
    public function listSources(): AssetSourceListingResponse
    {
        return AssetSourceListingResponse::from($this->assetSourceService->getAssetSources());
    }

    #[Operation(
        path: '/assets/{assetSourceId}',
        method: 'GET',
        summary: 'List the assets of an asset source',
        description: 'A page of the assets of the asset source (see listAssetSources), an unknown one is a 404. filterByAssetType narrows down to a type, filterByCollection to a collection. Then either search (in title, caption and filename), filterByTag or filterByUntagged: the asset sources can do only one of them at a time, several are a 400. The tag and collection filters need a source that supports them (see listAssetSources), unknown tags and collections are 400s. sort is by name or lastModified, -lastModified if not given, for a source that supports sorting; sort on any other is a 400. Image variants aren\'t listed, they belong to their image (see listAssetVariants). offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others.',
        operationId: 'listAssets',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_READ],
        ],
    )]
    public function list(
        Schema\AssetSourceId $assetSourceId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'Only the assets of this type')]
        ?Schema\AssetType $filterByAssetType = null,
        #[Parameter(in: 'query', description: 'Only the assets in this collection')]
        ?AssetCollections\Schema\AssetCollectionId $filterByCollection = null,
        #[Parameter(in: 'query', description: 'Only the assets with this tag')]
        ?AssetTags\Schema\AssetTagId $filterByTag = null,
        #[Parameter(in: 'query', description: 'Only the assets without tags, if true')]
        bool $filterByUntagged = false,
        #[Parameter(in: 'query', description: 'Only the assets that match the term')]
        ?string $search = null,
        #[Parameter(in: 'query', description: 'The fields to sort by: name, lastModified, each ascending unless prefixed with -. -lastModified if omitted')]
        ?Sort $sort = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted, 100 at most')]
        ?Limit $limit = null,
    ): AssetListingResponse|BadRequestResponse|NotFoundResponse {
        $offset ??= Offset::none();
        $limit ??= Limit::default();
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        $query = AssetQuery::create($filterByAssetType, $filterByCollection, $filterByTag, $filterByUntagged, $search, $sort);
        if ($query->combinesFinders()) {
            return BadRequestResponse::because('search, filterByTag and filterByUntagged can\'t be combined');
        }
        $unsupportedSortFields = $query->unsupportedSortFields();
        if ($unsupportedSortFields !== []) {
            return BadRequestResponse::because(sprintf('The assets can\'t be sorted by %s, only by %s', implode(', ', $unsupportedSortFields), implode(', ', array_keys(AssetQuery::SORT_FIELDS))));
        }
        $repository = $assetSource->getAssetProxyRepository();
        $unsupported = $query->unsupportedBy($repository);
        if ($unsupported !== null) {
            return BadRequestResponse::because(sprintf('The asset source %s doesn\'t support %s', $assetSourceId->value, $unsupported));
        }
        $tag = null;
        if ($filterByTag !== null) {
            $tag = $this->tagRepository->findByIdentifier($filterByTag->value);
            if (!$tag instanceof Model\Tag) {
                return BadRequestResponse::because(sprintf('There is no asset tag with the ID %s', $filterByTag->value));
            }
        }
        $collection = null;
        if ($filterByCollection !== null) {
            $collection = $this->assetCollectionRepository->findByIdentifier($filterByCollection->value);
            if (!$collection instanceof Model\AssetCollection) {
                return BadRequestResponse::because(sprintf('There is no asset collection with the ID %s', $filterByCollection->value));
            }
        }

        try {
            $result = $query->find($repository, $tag, $collection);
            $total = $result->count();
            $page = $result->getQuery();
            $page->setOffset($offset->value);
            $page->setLimit($limit->value);
            $proxies = $page->execute()->toArray();
        } finally {
            // the source keeps its repository with the filters: they would hide assets from every later lookup (the
            // neos one reads an image filter's assets from the image repository, getAssetProxy() as well)
            $repository->filterByType(null);
            if ($repository instanceof SupportsCollectionsInterface) {
                $repository->filterByCollection(null);
            }
        }
        return AssetListingResponse::from($proxies, $total, ListingLinks::for($request, $offset, $limit, $total));
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}',
        method: 'GET',
        summary: 'Get an asset',
        description: 'An asset of an asset source, image variants included.',
        operationId: 'getAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_READ],
        ],
    )]
    public function get(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId): AssetResponse|NotFoundResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/usages',
        method: 'GET',
        summary: 'List the usages of an asset',
        description: 'The nodes that use the asset (or a variant of it) in a property, in every workspace and dimension space point, each with its document. It returns node content, so it needs nodes.read besides assets.read. Only the ones the account may read are listed, meta.inaccessible counts the others: an asset is in use even if none are listed. A remote asset that isn\'t imported has none.',
        operationId: 'listAssetUsages',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_READ, ApiScopes::NODES_READ],
        ],
    )]
    public function listUsages(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId): AssetUsageListingResponse|NotFoundResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        $localAssetId = $proxy->getLocalAssetIdentifier();
        $asset = $localAssetId !== null ? $this->assetRepository->findByIdentifier($localAssetId) : null;
        return AssetUsageListingResponse::from(
            $asset instanceof Model\AssetInterface ? $this->assetService->getUsageReferences($asset) : [],
            $this->contentRepositoryRegistry,
            $this->nodeSerializer,
        );
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/variants',
        method: 'GET',
        summary: 'List the variants of an image',
        description: 'The image variants of an image of neos (see createAssetVariant, also the ones made from presets), oldest first. Other assets, variants and remote assets have none.',
        operationId: 'listAssetVariants',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_READ],
        ],
    )]
    public function listVariants(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId): AssetVariantListingResponse|NotFoundResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only images of neos have variants
        $image = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        $proxies = [];
        if ($image instanceof Model\Image && $assetSource instanceof NeosAssetSource) {
            $variants = $image->getVariants();
            usort($variants, static fn (Model\ImageVariant $a, Model\ImageVariant $b) => $a->getLastModified() <=> $b->getLastModified());
            foreach ($variants as $variant) {
                $proxies[] = new NeosAssetProxy($variant, $assetSource);
            }
        }
        return AssetVariantListingResponse::from($proxies);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}',
        method: 'PATCH',
        summary: 'Change an asset',
        description: 'Changes the metadata of an asset of neos, what is left out or null stays as it is. tagIds and collectionIds replace all tags and collections of the asset ([] removes them), unknown ones are a 422; tags and collections the account can\'t see stay. Assets of other sources are a 422: import them first.',
        operationId: 'updateAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_UPDATE],
        ],
    )]
    public function update(
        Schema\AssetSourceId $assetSourceId,
        Schema\AssetId $assetId,
        #[RequestBody(description: 'The metadata to change')] AssetUpdate $patch,
    ): AssetResponse|NotFoundResponse|UnprocessableContentResponse {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        $tags = [];
        foreach ($patch->tagIds ?? [] as $tagId) {
            $tag = $this->tagRepository->findByIdentifier($tagId->value);
            if (!$tag instanceof Model\Tag) {
                return UnprocessableContentResponse::because(sprintf('There is no asset tag with the ID %s', $tagId->value));
            }
            $tags[spl_object_id($tag)] = $tag;
        }
        $collections = [];
        foreach ($patch->collectionIds ?? [] as $collectionId) {
            $collection = $this->assetCollectionRepository->findByIdentifier($collectionId->value);
            if (!$collection instanceof Model\AssetCollection) {
                return UnprocessableContentResponse::because(sprintf('There is no asset collection with the ID %s', $collectionId->value));
            }
            $collections[spl_object_id($collection)] = $collection;
        }
        $patch->applyTo($asset);
        if ($patch->tagIds !== null) {
            // one by one, never setTags(): Doctrine would delete all rows of the asset's tags, also of the ones the
            // account can't see (getTags() only has the visible ones)
            foreach ($asset->getTags()->toArray() as $tag) {
                if (!in_array($tag, $tags, true)) {
                    $asset->removeTag($tag);
                }
            }
            foreach ($tags as $tag) {
                $asset->addTag($tag);
            }
        }
        if ($patch->collectionIds !== null) {
            // the collections own the relation: setAssetCollections() adds the asset to or removes it from each that
            // changes, the ones the account can't see stay
            $asset->setAssetCollections(new ArrayCollection(array_values($collections)));
        }
        // Neos flushes the content caches of its usages
        $this->assetRepository->update($asset);
        $this->persistenceManager->persistAll();
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}',
        method: 'DELETE',
        summary: 'Delete an asset',
        description: 'Deletes an asset of neos (an image with its variants), as the Neos media browser does. An asset in use (see listAssetUsages, also in nodes the account can\'t read) is a 409, assets of other sources are a 422.',
        operationId: 'deleteAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_DELETE],
        ],
    )]
    public function delete(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId): NotFoundResponse|ConflictResponse|UnprocessableContentResponse|null
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        // remove() checks the usages, but not of variants, which nodes use as well
        if ($asset instanceof Model\ImageVariant && $this->assetService->isInUse($asset)) {
            return ConflictResponse::because('The asset is in use, see listAssetUsages');
        }
        try {
            $this->assetRepository->remove($asset);
        } catch (AssetServiceException) {
            return ConflictResponse::because('The asset is in use, see listAssetUsages');
        }
        $this->persistenceManager->persistAll();
        return null;
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/tags/{assetTagId}',
        method: 'PUT',
        summary: 'Tag an asset',
        description: 'Gives an asset of neos the tag, nothing happens if it has it already. An unknown tag is a 404, assets of other sources are a 422.',
        operationId: 'tagAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_UPDATE],
        ],
    )]
    public function tag(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId, AssetTags\Schema\AssetTagId $assetTagId): AssetResponse|NotFoundResponse|UnprocessableContentResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        $tag = $this->tagRepository->findByIdentifier($assetTagId->value);
        if (!$tag instanceof Model\Tag) {
            return NotFoundResponse::because(sprintf('There is no asset tag with the ID %s', $assetTagId->value));
        }
        if ($asset->addTag($tag)) {
            // Neos flushes the content caches of its usages
            $this->assetRepository->update($asset);
            $this->persistenceManager->persistAll();
        }
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/tags/{assetTagId}',
        method: 'DELETE',
        summary: 'Untag an asset',
        description: 'Removes the tag from an asset of neos. A tag the asset doesn\'t have is a 404, assets of other sources are a 422.',
        operationId: 'untagAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_UPDATE],
        ],
    )]
    public function untag(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId, AssetTags\Schema\AssetTagId $assetTagId): AssetResponse|NotFoundResponse|UnprocessableContentResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        $tag = $this->tagRepository->findByIdentifier($assetTagId->value);
        if (!$tag instanceof Model\Tag || !$asset->removeTag($tag)) {
            return NotFoundResponse::because(sprintf('The asset has no tag with the ID %s', $assetTagId->value));
        }
        // Neos flushes the content caches of its usages
        $this->assetRepository->update($asset);
        $this->persistenceManager->persistAll();
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/collections/{assetCollectionId}',
        method: 'PUT',
        summary: 'Add an asset to a collection',
        description: 'Adds an asset of neos to the collection, nothing happens if it is in it already. An unknown collection is a 404, assets of other sources are a 422.',
        operationId: 'addAssetToCollection',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_UPDATE],
        ],
    )]
    public function addToCollection(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId, AssetCollections\Schema\AssetCollectionId $assetCollectionId): AssetResponse|NotFoundResponse|UnprocessableContentResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        $collection = $this->assetCollectionRepository->findByIdentifier($assetCollectionId->value);
        if (!$collection instanceof Model\AssetCollection) {
            return NotFoundResponse::because(sprintf('There is no asset collection with the ID %s', $assetCollectionId->value));
        }
        $collections = $asset->getAssetCollections()->toArray();
        if (!in_array($collection, $collections, true)) {
            $asset->setAssetCollections(new ArrayCollection([...array_values($collections), $collection]));
            // Neos flushes the content caches of its usages
            $this->assetRepository->update($asset);
            $this->persistenceManager->persistAll();
        }
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/collections/{assetCollectionId}',
        method: 'DELETE',
        summary: 'Remove an asset from a collection',
        description: 'Removes an asset of neos from the collection. A collection the asset isn\'t in is a 404, assets of other sources are a 422.',
        operationId: 'removeAssetFromCollection',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_UPDATE],
        ],
    )]
    public function removeFromCollection(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId, AssetCollections\Schema\AssetCollectionId $assetCollectionId): AssetResponse|NotFoundResponse|UnprocessableContentResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        $collection = $this->assetCollectionRepository->findByIdentifier($assetCollectionId->value);
        $collections = $asset->getAssetCollections()->toArray();
        if (!$collection instanceof Model\AssetCollection || !in_array($collection, $collections, true)) {
            return NotFoundResponse::because(sprintf('The asset is in no asset collection with the ID %s', $assetCollectionId->value));
        }
        $asset->setAssetCollections(new ArrayCollection(array_values(array_filter($collections, static fn (Model\AssetCollection $other) => $other !== $collection))));
        // Neos flushes the content caches of its usages
        $this->assetRepository->update($asset);
        $this->persistenceManager->persistAll();
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}',
        method: 'POST',
        summary: 'Upload an asset',
        description: 'Uploads a file into neos, the only asset source that takes uploads (others are a 422, an unknown one a 404), as an asset of the type its media type maps to (an image, document, video or audio), as the Neos media browser does. The body is multipart/form-data, not JSON (the document can\'t describe it): file the file (required), title (at most 255 characters), collectionIds[] the collections to put it in and tagIds[] the tags to give it (each repeated). A missing file or a malformed field is a 400, an unknown collection or tag a 422, a file whose name says image but that isn\'t one a 422. A file that is in neos already (the same content) isn\'t added again: the response is that asset as it is, a 200 instead of the 201, the fields aren\'t applied to it (that is updateAsset).',
        operationId: 'createAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_CREATE],
        ],
    )]
    public function create(Schema\AssetSourceId $assetSourceId, ServerRequestInterface $request): AssetCreatedResponse|AssetResponse|BadRequestResponse|NotFoundResponse|UnprocessableContentResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly()) {
            return UnprocessableContentResponse::because(sprintf('The asset source %s takes no uploads, only neos does', $assetSourceId->value));
        }
        $form = MultipartForm::from($request);
        $file = $form->file('file');
        if ($file === null) {
            return BadRequestResponse::because($form->uploadError('file'));
        }
        try {
            $title = $form->string('title');
            $tagIds = $form->strings('tagIds');
            $collectionIds = $form->strings('collectionIds');
        } catch (\UnexpectedValueException $exception) {
            return BadRequestResponse::because($exception->getMessage());
        }
        try {
            $title = $title !== null ? Schema\AssetTitle::fromString($title) : null;
        } catch (InstantiationFailed) {
            return BadRequestResponse::because(sprintf('title must have at most %d characters', Schema\AssetTitle::MAX_LENGTH));
        }
        try {
            $tagIds = array_map(AssetTags\Schema\AssetTagId::fromString(...), $tagIds);
            $collectionIds = array_map(AssetCollections\Schema\AssetCollectionId::fromString(...), $collectionIds);
        } catch (InstantiationFailed) {
            return BadRequestResponse::because('tagIds[] must be IDs of asset tags, collectionIds[] IDs of asset collections');
        }
        $tags = [];
        foreach ($tagIds as $tagId) {
            $tag = $this->tagRepository->findByIdentifier($tagId->value);
            if (!$tag instanceof Model\Tag) {
                return UnprocessableContentResponse::because(sprintf('There is no asset tag with the ID %s', $tagId->value));
            }
            $tags[spl_object_id($tag)] = $tag;
        }
        $collections = [];
        foreach ($collectionIds as $collectionId) {
            $collection = $this->assetCollectionRepository->findByIdentifier($collectionId->value);
            if (!$collection instanceof Model\AssetCollection) {
                return UnprocessableContentResponse::because(sprintf('There is no asset collection with the ID %s', $collectionId->value));
            }
            $collections[spl_object_id($collection)] = $collection;
        }

        // one asset per file, as the media browser does: checked before the file is imported. It stays as it is, the
        // upload only needs assets.create
        $stream = $file->getStream();
        $stream->rewind();
        $hash = hash_init('sha1');
        while (!$stream->eof()) {
            hash_update($hash, $stream->read(1048576));
        }
        $stream->rewind();
        $existing = $this->assetRepository->findOneByResourceSha1(hash_final($hash));
        if ($existing instanceof Model\Asset && !$existing instanceof Model\ImageVariant) {
            return AssetResponse::from(new NeosAssetProxy($existing, $assetSource));
        }
        $stream = $file->getStream()->detach();
        if ($stream === null) {
            throw new \RuntimeException('The uploaded file has no stream to read', 1794393600);
        }
        $resource = $this->resourceManager->importResource($stream);
        $resource->setFilename($file->getClientFilename() ?? 'upload');
        // a file whose name says image (Flow takes the media type from it) but that can't be read as one would make
        // the Image throw: the imported file is deleted again
        if (str_starts_with($resource->getMediaType(), 'image/')) {
            try {
                $this->imageService->getImageSize($resource);
            } catch (ImageFileException) {
                $this->resourceManager->deleteResource($resource);
                return UnprocessableContentResponse::because(sprintf('The file %s isn\'t an image that can be read, though its name says so', $resource->getFilename()));
            }
        }
        $className = $this->assetModelMappingStrategy->map($resource);
        $asset = new $className($resource);
        if (!$asset instanceof Model\Asset) {
            throw new \RuntimeException(sprintf('The asset model %s isn\'t an asset', $className), 1791800003);
        }
        if ($title !== null) {
            $asset->setTitle($title->value);
        }
        foreach ($tags as $tag) {
            $asset->addTag($tag);
        }
        if ($collections !== []) {
            $asset->setAssetCollections(new ArrayCollection(array_values($collections)));
        }
        $this->assetRepository->add($asset);
        $this->persistenceManager->persistAll();
        return AssetCreatedResponse::uploaded(new NeosAssetProxy($asset, $assetSource));
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/file',
        method: 'PUT',
        summary: 'Replace the file of an asset',
        description: 'Replaces the file of an asset of neos and keeps the asset: its ID, metadata and usages, as the Neos media browser does. The body is multipart/form-data, not JSON (the document can\'t describe it): file the new file (required), keepOriginalFilename (true/false, false if left out) to keep the current filename with the new file\'s extension, generateRedirects (true/false, true if left out) to redirect the old file\'s URI to the new one if Neos.RedirectHandler is installed. An image, audio or video can only be replaced by a file of the same kind (by its name), an image by a file that is one, an image variant has no file of its own (replace its original image): all 422s, as are assets of other sources. A missing file or a malformed field is a 400.',
        operationId: 'replaceAssetFile',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_UPDATE],
        ],
    )]
    public function replaceFile(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId, ServerRequestInterface $request): AssetResponse|NotFoundResponse|BadRequestResponse|UnprocessableContentResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $asset = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$asset instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        $form = MultipartForm::from($request);
        $file = $form->file('file');
        if ($file === null) {
            return BadRequestResponse::because($form->uploadError('file'));
        }
        try {
            $keepOriginalFilename = $form->bool('keepOriginalFilename', false);
            $generateRedirects = $form->bool('generateRedirects', true);
        } catch (\UnexpectedValueException $exception) {
            return BadRequestResponse::because($exception->getMessage());
        }
        if ($asset instanceof Model\ImageVariant) {
            return UnprocessableContentResponse::because('An image variant has no file of its own, replace the file of its original image (originalAssetId)');
        }
        // a PDF in place of an image would break every rendering of it. Flow takes the media type from the filename
        $currentType = MediaTypes::parseMediaType($asset->getMediaType())['type'];
        $newMediaType = MediaTypes::getMediaTypeFromFilename($file->getClientFilename() ?? '');
        if (in_array($currentType, ['image', 'audio', 'video'], true) && MediaTypes::parseMediaType($newMediaType)['type'] !== $currentType) {
            return UnprocessableContentResponse::because(sprintf('An asset of the type %s can only be replaced by another %s file, not by %s', $currentType, $currentType, $newMediaType));
        }
        $stream = $file->getStream()->detach();
        if ($stream === null) {
            throw new \RuntimeException('The uploaded file has no stream to read', 1794393600);
        }
        $resource = $this->resourceManager->importResource($stream);
        $resource->setFilename($file->getClientFilename() ?? 'upload');
        // a file whose name says image (Flow takes the media type from it) but that can't be read as one would make
        // the Image throw: the imported file is deleted again
        if (str_starts_with($resource->getMediaType(), 'image/')) {
            try {
                $this->imageService->getImageSize($resource);
            } catch (ImageFileException) {
                $this->resourceManager->deleteResource($resource);
                return UnprocessableContentResponse::because(sprintf('The file %s isn\'t an image that can be read, though its name says so', $resource->getFilename()));
            }
        }
        $this->assetService->replaceAssetResource($asset, $resource, [
            'keepOriginalFilename' => $keepOriginalFilename,
            'generateRedirects' => $generateRedirects,
        ]);
        $this->persistenceManager->persistAll();
        return AssetResponse::from($proxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/import',
        method: 'POST',
        summary: 'Import a remote asset',
        description: 'Imports the asset of a remote asset source into neos, as the Neos media browser does when it is used: its file, and its IPTC title (cut to 255 characters), caption and copyright notice if it has them. The response is the asset in neos (its localAssetId), a 201, or a 200 if it was imported before. The assets of neos are a 422, there is nothing to import; a remote source that fails to deliver the file a 502.',
        operationId: 'importAsset',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_CREATE],
        ],
    )]
    public function import(Schema\AssetSourceId $assetSourceId, Schema\AssetId $assetId): AssetCreatedResponse|AssetResponse|NotFoundResponse|UnprocessableContentResponse|AssetImportFailedResponse
    {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        if (!$proxy instanceof HasRemoteOriginalInterface) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s are local, there is nothing to import', $assetSourceId->value));
        }
        $importedBefore = $proxy->getLocalAssetIdentifier() !== null;
        try {
            $importedAsset = $this->assetSourceService->importAsset($assetSourceId->value, $assetId->value);
        } catch (AssetSourceServiceException $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        } catch (ResourceException | AssetSourceConnectionExceptionInterface | ImageFileException) {
            // Neos logs the details
            return AssetImportFailedResponse::because(sprintf('The asset source %s didn\'t deliver the file of the asset %s', $assetSourceId->value, $assetId->value));
        }
        $localAsset = $this->assetRepository->findByIdentifier($importedAsset->getLocalAssetIdentifier());
        if (!$localAsset instanceof Model\Asset) {
            throw new \RuntimeException(sprintf('The imported asset %s wasn\'t found', $importedAsset->getLocalAssetIdentifier()), 1791800002);
        }
        // the IPTC title may be longer than an asset's title can be
        if (mb_strlen($localAsset->getTitle()) > Schema\AssetTitle::MAX_LENGTH) {
            $localAsset->setTitle(mb_substr($localAsset->getTitle(), 0, Schema\AssetTitle::MAX_LENGTH));
        }
        $this->persistenceManager->persistAll();
        $neos = $this->assetSourceService->getAssetSources()[self::NEOS] ?? null;
        if (!$neos instanceof NeosAssetSource) {
            throw new \RuntimeException('There is no asset source neos', 1791800001);
        }
        $localProxy = new NeosAssetProxy($localAsset, $neos);
        return $importedBefore ? AssetResponse::from($localProxy) : AssetCreatedResponse::imported($localProxy);
    }

    #[Operation(
        path: '/assets/{assetSourceId}/{assetId}/variants',
        method: 'POST',
        summary: 'Create an image variant',
        description: 'Creates a variant of an image of neos that shows a part of it, crop in pixels of the image, and returns it as an asset of neos: its id is what a node property refers to. A variant of the image with the very crop (and nothing else) is returned instead, a 200, so a client may ask again. Variants are made from the image, not from other variants: for a variant, use its originalAssetId (else a 422). Other assets than images and a crop that isn\'t inside the image are 422s, as are assets of other sources.',
        operationId: 'createAssetVariant',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETS_CREATE],
        ],
    )]
    public function createVariant(
        Schema\AssetSourceId $assetSourceId,
        Schema\AssetId $assetId,
        #[RequestBody(description: 'The crop')] AssetVariantCreate $newVariant,
    ): AssetCreatedResponse|AssetResponse|NotFoundResponse|UnprocessableContentResponse {
        $assetSource = $this->assetSourceService->getAssetSources()[$assetSourceId->value] ?? null;
        if ($assetSource === null) {
            return NotFoundResponse::because(sprintf('There is no asset source %s', $assetSourceId->value));
        }
        try {
            $proxy = $assetSource->getAssetProxyRepository()->getAssetProxy($assetId->value);
        } catch (AssetNotFoundExceptionInterface) {
            return NotFoundResponse::because(sprintf('There is no asset with the ID %s in the asset source %s', $assetId->value, $assetSourceId->value));
        }
        // only the assets of neos can be changed, the ones of other sources are imported first
        $image = $proxy instanceof NeosAssetProxy ? $proxy->getAsset() : null;
        if (!$assetSource instanceof NeosAssetSource || $assetSourceId->value !== self::NEOS || $assetSource->isReadOnly() || !$image instanceof Model\Asset) {
            return UnprocessableContentResponse::because(sprintf('The assets of the asset source %s can\'t be changed, import the asset into neos first', $assetSourceId->value));
        }
        if ($image instanceof Model\ImageVariant) {
            return UnprocessableContentResponse::because('The asset is an image variant, create the variant from its original image (originalAssetId)');
        }
        if (!$image instanceof Model\Image) {
            return UnprocessableContentResponse::because('Only images have variants');
        }
        $crop = $newVariant->crop;
        if ($crop->x + $crop->width > $image->getWidth() || $crop->y + $crop->height > $image->getHeight()) {
            return UnprocessableContentResponse::because(sprintf('The crop isn\'t inside the image of %d×%d pixels', $image->getWidth(), $image->getHeight()));
        }
        foreach ($image->getVariants() as $variant) {
            if ($variant->getPresetIdentifier() === null && count($variant->getAdjustments()) === 1 && Schema\CropRectangle::from($variant) == $crop) {
                return AssetResponse::from(new NeosAssetProxy($variant, $assetSource));
            }
        }
        $variant = new Model\ImageVariant($image);
        $newVariant->applyTo($variant);
        $this->assetRepository->add($variant);
        $this->persistenceManager->persistAll();
        return AssetCreatedResponse::variant(new NeosAssetProxy($variant, $assetSource));
    }
}
