<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\NodeList;
use Neos\Api\Shared\Response\OkResponseTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with a page of nodes, as JSON:API's top level: the nodes in data, the total in meta, the other pages in links
 */
final readonly class NodeListing implements ApiResponse, ProvidesSchema
{
    use OkResponseTrait;

    public function __construct(
        public NodeList $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    public static function description(): string
    {
        return 'A page of nodes with the total and the links to the other pages';
    }
}
