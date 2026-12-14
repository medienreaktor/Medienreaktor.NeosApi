<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags;

use Neos\Api\Endpoint\AssetTags\RequestBody\AssetTagCreate;
use Neos\Api\Endpoint\AssetTags\RequestBody\AssetTagUpdate;
use Neos\Api\Endpoint\AssetTags\Response\AssetTagCreatedResponse;
use Neos\Api\Endpoint\AssetTags\Response\AssetTagListingResponse;
use Neos\Api\Endpoint\AssetTags\Response\AssetTagResponse;
use Neos\Api\Infrastructure\Http\JsonBody;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\TagRepository;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;
use Neos\Utility\ObjectAccess;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The tags of the media library, a tree
 */
final readonly class AssetTags
{
    public function __construct(
        private TagRepository $tagRepository,
        private AssetRepository $assetRepository,
        private PersistenceManagerInterface $persistenceManager,
    ) {
    }

    #[Operation(
        path: '/assettags',
        method: 'GET',
        summary: 'List the asset tags',
        description: 'All tags of the media library as a tree: the tags at the root in data, each with its child tags in children, sorted by label. meta.total counts all tags. The tags are the account\'s, as Neos\' media privileges allow; assetCount counts as Neos does, also assets the account can\'t see.',
        operationId: 'listAssetTags',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETTAGS_READ],
        ],
    )]
    public function list(): AssetTagListingResponse
    {
        /** @var iterable<Model\Tag> $tags */
        $tags = $this->tagRepository->findAll();
        return AssetTagListingResponse::from($tags, $this->assetRepository);
    }

    #[Operation(
        path: '/assettags',
        method: 'POST',
        summary: 'Create an asset tag',
        description: 'Creates a tag, at the root or in parentId. An unknown parent is a 422.',
        operationId: 'createAssetTag',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETTAGS_CREATE],
        ],
    )]
    public function create(
        #[RequestBody(description: 'The tag')] AssetTagCreate $newTag,
    ): AssetTagCreatedResponse|UnprocessableContentResponse {
        $parent = null;
        if ($newTag->parentId !== null) {
            $parent = $this->tagRepository->findByIdentifier($newTag->parentId->value);
            if (!$parent instanceof Model\Tag) {
                return UnprocessableContentResponse::because(sprintf('There is no asset tag with the ID %s', $newTag->parentId->value));
            }
        }
        $tag = new Model\Tag($newTag->label->value);
        $newTag->applyTo($tag, $parent);
        $this->tagRepository->add($tag);
        $this->persistenceManager->persistAll();
        return AssetTagCreatedResponse::from($tag, $this->assetRepository);
    }

    #[Operation(
        path: '/assettags/{assetTagId}',
        method: 'GET',
        summary: 'Get an asset tag',
        description: 'The tag with its child tags.',
        operationId: 'getAssetTag',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETTAGS_READ],
        ],
    )]
    public function get(Schema\AssetTagId $assetTagId): AssetTagResponse|NotFoundResponse
    {
        $tag = $this->tagRepository->findByIdentifier($assetTagId->value);
        if (!$tag instanceof Model\Tag) {
            return NotFoundResponse::because(sprintf('There is no asset tag with the ID %s', $assetTagId->value));
        }
        return AssetTagResponse::from($tag, $this->assetRepository);
    }

    #[Operation(
        path: '/assettags/{assetTagId}',
        method: 'PATCH',
        summary: 'Change an asset tag',
        description: 'Renames the tag and moves it into another tag (parentId) or to the root (parentId null), what is left out stays as it is. An unknown parent, the tag itself or one of its descendants as parent are 422s.',
        operationId: 'updateAssetTag',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETTAGS_UPDATE],
        ],
    )]
    public function update(
        Schema\AssetTagId $assetTagId,
        #[RequestBody(description: 'The changes')] AssetTagUpdate $patch,
        ServerRequestInterface $request,
    ): AssetTagResponse|NotFoundResponse|UnprocessableContentResponse {
        $tag = $this->tagRepository->findByIdentifier($assetTagId->value);
        if (!$tag instanceof Model\Tag) {
            return NotFoundResponse::because(sprintf('There is no asset tag with the ID %s', $assetTagId->value));
        }
        // AssetTagUpdate can't tell a parentId null from one left out
        if (JsonBody::has($request, 'parentId')) {
            if ($patch->parentId === null) {
                // to the root: Tag::setParent() takes no null. Not removed from the old parent's children, they remove
                // orphans (orphanRemoval), which would delete it. The children are read from the parent column again
                ObjectAccess::setProperty($tag, 'parent', null, true);
            } else {
                $parent = $this->tagRepository->findByIdentifier($patch->parentId->value);
                if (!$parent instanceof Model\Tag) {
                    return UnprocessableContentResponse::because(sprintf('There is no asset tag with the ID %s', $patch->parentId->value));
                }
                for ($ancestor = $parent; $ancestor !== null; $ancestor = $ancestor->getParent()) {
                    if ($ancestor === $tag) {
                        return UnprocessableContentResponse::because('An asset tag can\'t be moved into itself or one of its descendants');
                    }
                }
                if ($tag->getParent() !== $parent) {
                    $tag->setParent($parent);
                }
            }
        }
        $patch->applyTo($tag);
        $this->tagRepository->update($tag);
        $this->persistenceManager->persistAll();
        return AssetTagResponse::from($tag, $this->assetRepository);
    }

    #[Operation(
        path: '/assettags/{assetTagId}',
        method: 'DELETE',
        summary: 'Delete an asset tag',
        description: 'Deletes the tag with its descendants, as the Neos media browser does. The assets stay, without these tags.',
        operationId: 'deleteAssetTag',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ASSETTAGS_DELETE],
        ],
    )]
    public function delete(Schema\AssetTagId $assetTagId): ?NotFoundResponse
    {
        $tag = $this->tagRepository->findByIdentifier($assetTagId->value);
        if (!$tag instanceof Model\Tag) {
            return NotFoundResponse::because(sprintf('There is no asset tag with the ID %s', $assetTagId->value));
        }
        // the tag and its descendants, parents before their children
        $subtree = [$tag];
        for ($i = 0; $i < count($subtree); $i++) {
            array_push($subtree, ...$subtree[$i]->getChildren()->toArray());
        }
        // deepest first: the children remove orphans (orphanRemoval) anyway, but not from the assets
        foreach (array_reverse($subtree) as $removed) {
            /** @var iterable<Model\Asset> $assets */
            $assets = $this->assetRepository->findByTag($removed);
            foreach ($assets as $asset) {
                $asset->removeTag($removed);
                $this->assetRepository->update($asset);
            }
            $this->tagRepository->remove($removed);
        }
        $this->persistenceManager->persistAll();
        return null;
    }
}
