<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags\Domain;

use Neos\Api\Endpoint\AssetTags\Schema\AssetTagId;
use Neos\Api\Infrastructure\Media\AssetTagFinder;
use Neos\Api\Shared\Response\BadRequestResponse;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model;

/**
 * Tag IDs of a request → the tags as the account may see them, or the error of where the ID came from: the 404 of the
 * path, the 422 of the body, the 400 of a filter. For every endpoint that refers to tags
 */
#[Flow\Scope('singleton')]
final readonly class AssetTagResolver
{
    public function __construct(
        private AssetTagFinder $assetTagFinder,
    ) {
    }

    /**
     * The tag of the path
     */
    public function resolve(AssetTagId $assetTagId): Model\Tag|NotFoundResponse
    {
        return $this->assetTagFinder->find($assetTagId->value) ?? NotFoundResponse::because(self::noTag($assetTagId));
    }

    /**
     * A tag the body refers to
     */
    public function resolveReference(AssetTagId $assetTagId): Model\Tag|UnprocessableContentResponse
    {
        return $this->assetTagFinder->find($assetTagId->value) ?? UnprocessableContentResponse::because(self::noTag($assetTagId));
    }

    /**
     * The tags the body refers to, each once, or the 422 for the first unknown one
     *
     * @param iterable<AssetTagId> $assetTagIds
     * @return list<Model\Tag>|UnprocessableContentResponse
     */
    public function resolveReferences(iterable $assetTagIds): array|UnprocessableContentResponse
    {
        $tags = [];
        foreach ($assetTagIds as $assetTagId) {
            $tag = $this->resolveReference($assetTagId);
            if ($tag instanceof UnprocessableContentResponse) {
                return $tag;
            }
            $tags[spl_object_id($tag)] = $tag;
        }
        return array_values($tags);
    }

    /**
     * The tag a query parameter filters by
     */
    public function resolveFilter(AssetTagId $assetTagId): Model\Tag|BadRequestResponse
    {
        return $this->assetTagFinder->find($assetTagId->value) ?? BadRequestResponse::because(self::noTag($assetTagId));
    }

    private static function noTag(AssetTagId $assetTagId): string
    {
        return sprintf('There is no asset tag with the ID %s', $assetTagId->value);
    }
}
