<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\DimensionSpacePointList;
use Neos\Api\Endpoint\Nodes\Schema\NodeList;
use Neos\Api\Endpoint\Nodes\Schema\NodeVariantListingMeta;
use Neos\Api\Shared\Parameter\IncludePaths;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\OpenApi\Response\ApiResponse;

/**
 * The variants of a node, as JSON:API's top level: the variants in data, their total and the covered dimension space
 * points in meta. Not paged, so no links
 *
 * The schema is written out: data is a NodeList, which contains Node itself, see there
 */
final readonly class NodeVariantListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    /**
     * @param NodeList $data typed iterable, not NodeList, see there
     */
    private function __construct(
        public iterable $data,
        public NodeVariantListingMeta $meta,
    ) {
    }

    /**
     * @param list<ContentGraph\Node> $variants each read in its dimension space point, with what the include paths include
     * @param list<DimensionSpacePoint> $coveredDimensionSpacePoints
     */
    public static function from(array $variants, array $coveredDimensionSpacePoints, ?IncludePaths $include = null): self
    {
        return new self(
            NodeList::from($variants, $include),
            new NodeVariantListingMeta(count($variants), DimensionSpacePointList::from($coveredDimensionSpacePoints)),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'The variants of a node with their total and the dimension space points the node covers',
            properties: ObjectProperties::create(
                data: NodeList::schema(),
                meta: NodeVariantListingMeta::schema(),
            ),
            additionalProperties: false,
            required: ['data', 'meta'],
        );
    }
}
