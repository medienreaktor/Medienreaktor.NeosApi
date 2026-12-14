<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\NodeReferenceList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A page of references or back references of a node, as JSON:API's top level: the references in data, the total in
 * meta, the other pages in links
 */
final readonly class NodeReferenceListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public NodeReferenceList $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    /**
     * @param iterable<ContentGraph\Reference> $references the references of this page
     * @param int $total how many references there are on all pages
     * @param ContentGraph\Filter\NodeType\NodeTypeCriteria|null $hasChildrenOf see Node::from()
     */
    public static function from(iterable $references, int $total, ListingLinks $links, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        return new self(NodeReferenceList::from($references, $hasChildrenOf), new ListingMeta($total), $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
