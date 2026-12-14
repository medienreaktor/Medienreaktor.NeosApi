<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\NodeTypes\Response;

use Neos\Api\Endpoint\NodeTypes\Schema\NodeType;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\ContentRepository\Core;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with a node type and everything it can include
 *
 * Wraps the NodeType schema, which the listing nests as well
 */
final readonly class NodeTypeResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private NodeType $nodeType,
    ) {
    }

    public static function from(Core\NodeType\NodeType $nodeType, Core\NodeType\NodeTypeManager $nodeTypeManager): self
    {
        return new self(NodeType::from(
            $nodeType,
            $nodeTypeManager,
            NodeType::childNodeTypeCandidates($nodeTypeManager),
            withProperties: true,
            withReferences: true,
            withConfiguration: true,
            withAllowedChildNodeTypes: true,
            withTetheredChildNodes: true,
        ));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(NodeType::class);
    }

    public function body(): NodeType
    {
        return $this->nodeType;
    }
}
