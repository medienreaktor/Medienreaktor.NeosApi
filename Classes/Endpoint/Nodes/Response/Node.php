<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Response;

use Neos\Api\Endpoint\Nodes\Schema;
use Neos\Api\Shared\Response\OkResponseTrait;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with a node. Schema\Node is no response itself: it's in other nodes and listings, and the body of NodeCreated
 */
final readonly class Node implements ApiResponse
{
    use OkResponseTrait;

    public function __construct(
        private Schema\Node $node,
    ) {
    }

    public static function description(): string
    {
        return 'The node in its workspace and dimension space point';
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(Schema\Node::class);
    }

    public function body(): Schema\Node
    {
        return $this->node;
    }
}
