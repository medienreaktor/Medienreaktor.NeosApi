<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\NodeList;
use Neos\Api\Shared\Parameter\IncludePaths;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A page of nodes, as JSON:API's top level: the nodes in data, the total in meta, the other pages in links
 *
 * The schema is written out: data is a NodeList, which contains Node itself, see there
 */
final readonly class NodeListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    /**
     * @param NodeList $data typed iterable, not NodeList, see there
     */
    private function __construct(
        public iterable $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    /**
     * @param iterable<ContentGraph\Node> $nodes the nodes of this page, with what the include paths include, see Node::from()
     * @param int $total how many nodes there are on all pages
     */
    public static function from(iterable $nodes, int $total, ListingLinks $links, ?IncludePaths $include = null, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        return new self(NodeList::from($nodes, $include, $hasChildrenOf), new ListingMeta($total), $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'A page of nodes with the total and the links to the other pages',
            properties: ObjectProperties::create(
                data: NodeList::schema(),
                meta: ListingMeta::schema(),
                links: ListingLinks::schema(),
            ),
            additionalProperties: false,
            required: ['data', 'meta', 'links'],
        );
    }
}
