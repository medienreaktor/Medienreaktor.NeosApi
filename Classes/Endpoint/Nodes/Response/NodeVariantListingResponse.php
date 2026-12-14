<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\DimensionSpacePointList;
use Neos\Api\Endpoint\Nodes\Schema\NodeList;
use Neos\Api\Endpoint\Nodes\Schema\NodeVariantListingMeta;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The variants of a node, as JSON:API's top level: the variants in data, their total and the covered dimension space
 * points in meta. Not paged, so no links
 */
final readonly class NodeVariantListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public NodeList $data,
        public NodeVariantListingMeta $meta,
    ) {
    }

    /**
     * @param list<ContentGraph\Node> $variants each read in its dimension space point
     * @param list<DimensionSpacePoint> $coveredDimensionSpacePoints
     */
    public static function from(array $variants, array $coveredDimensionSpacePoints): self
    {
        return new self(
            NodeList::from($variants),
            new NodeVariantListingMeta(count($variants), DimensionSpacePointList::from($coveredDimensionSpacePoints)),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
