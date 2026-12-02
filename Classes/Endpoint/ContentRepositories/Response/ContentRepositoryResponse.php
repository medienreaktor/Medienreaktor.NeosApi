<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\ContentRepositories\Response;

use Neos\Api\Endpoint\ContentRepositories\Schema\ContentDimensionList;
use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\Nodes\Schema\DimensionSpacePointList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\ContentRepository\Core;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A content repository with its content dimensions
 */
final readonly class ContentRepositoryResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    /**
     * @param ContentDimensionList $dimensions ordered by priority, empty if the content repository has none
     * @param DimensionSpacePointList $dimensionSpacePoints all points of its dimensions\' values that may be combined (its variation graph), [{}] without dimensions
     */
    public function __construct(
        public ContentRepositoryId $id,
        public ContentDimensionList $dimensions,
        public DimensionSpacePointList $dimensionSpacePoints,
    ) {
    }

    public static function from(Core\ContentRepository $contentRepository): self
    {
        return new self(
            ContentRepositoryId::from($contentRepository->id),
            ContentDimensionList::from($contentRepository->getContentDimensionSource()),
            DimensionSpacePointList::from($contentRepository->getVariationGraph()->getDimensionSpacePoints()),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
