<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of nodes, a listing's data. Not Nodes: that's the endpoint
 *
 * @implements \IteratorAggregate<Node>
 */
final readonly class NodeList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<Node>
     */
    public array $nodes;

    public function __construct(Node ...$nodes)
    {
        $this->nodes = array_values($nodes);
    }

    /**
     * @param iterable<ContentGraph\Node> $nodes
     * @param ContentGraph\Filter\NodeType\NodeTypeCriteria|null $hasChildrenOf see Node::from()
     */
    public static function from(iterable $nodes, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        $items = [];
        foreach ($nodes as $node) {
            $items[] = Node::from($node, $hasChildrenOf);
        }
        return new self(...$items);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->nodes;
    }
}
