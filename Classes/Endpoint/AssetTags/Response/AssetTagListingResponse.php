<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags\Response;

use Neos\Api\Endpoint\AssetTags\Schema\AssetTagList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The tag tree, as JSON:API's top level: the tags at the root in data, how many tags there are in meta. Not paged, so
 * no links
 */
final readonly class AssetTagListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public AssetTagList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<Model\Tag> $tags all tags the account may see
     */
    public static function from(iterable $tags, AssetRepository $assetRepository): self
    {
        $tags = [...$tags];
        return new self(
            AssetTagList::from(array_filter($tags, static fn (Model\Tag $tag) => $tag->getParent() === null), $assetRepository),
            new ListingMeta(count($tags)),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
