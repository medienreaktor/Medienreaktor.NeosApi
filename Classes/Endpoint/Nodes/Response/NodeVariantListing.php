<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema\NodeList;
use Neos\Api\Endpoint\Nodes\Schema\NodeVariantListingMeta;
use Neos\Api\Shared\Response\OkResponseTrait;
use Neos\JsonSchema\ProvidesSchema;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with the variants of a node, all of them, as JSON:API's top level: the variants in data, the total and the
 * dimension space points the node covers in meta
 */
final readonly class NodeVariantListing implements ApiResponse, ProvidesSchema
{
    use OkResponseTrait;

    public function __construct(
        public NodeList $data,
        public NodeVariantListingMeta $meta,
    ) {
    }

    public static function description(): string
    {
        return 'The variants of a node with their total and the dimension space points the node covers';
    }
}
