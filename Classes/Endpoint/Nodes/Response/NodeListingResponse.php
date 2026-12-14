<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\NodeList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A page of nodes, as JSON:API's top level: the nodes in data, the total in meta, the other pages in links
 */
final readonly class NodeListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public NodeList $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    /**
     * @param iterable<ContentGraph\Node> $nodes the nodes of this page
     * @param int $total how many nodes there are on all pages
     * @param ContentGraph\Filter\NodeType\NodeTypeCriteria|null $hasChildrenOf see Node::from()
     */
    public static function from(iterable $nodes, int $total, ListingLinks $links, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        return new self(NodeList::from($nodes, $hasChildrenOf), new ListingMeta($total), $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
