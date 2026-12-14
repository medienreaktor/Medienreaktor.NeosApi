<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\NodeTypes\Response;

use Neos\Api\Endpoint\NodeTypes\Schema\NodeType;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeGroupList;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeList;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeListingMeta;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The node types of a content repository, as JSON:API's top level: the items in data, the total and the groups in meta.
 * Not paged, so no links
 */
final readonly class NodeTypeListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public NodeTypeList $data,
        public NodeTypeListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<NodeType> $nodeTypes
     * @param array<mixed> $groups the Neos.Neos.nodeTypes.groups settings
     */
    public static function from(iterable $nodeTypes, array $groups): self
    {
        $data = NodeTypeList::from($nodeTypes);
        return new self($data, new NodeTypeListingMeta(count($data->nodeTypes), NodeTypeGroupList::from($groups)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
