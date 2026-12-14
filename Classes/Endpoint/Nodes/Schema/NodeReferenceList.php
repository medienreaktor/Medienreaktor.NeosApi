<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of references or back references of a node
 *
 * @implements \IteratorAggregate<NodeReference>
 */
final readonly class NodeReferenceList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<NodeReference>
     */
    public array $references;

    public function __construct(NodeReference ...$references)
    {
        $this->references = array_values($references);
    }

    /**
     * @param iterable<ContentGraph\Reference> $references
     * @param ContentGraph\Filter\NodeType\NodeTypeCriteria|null $hasChildrenOf see Node::from()
     */
    public static function from(iterable $references, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        $items = [];
        foreach ($references as $reference) {
            $items[] = NodeReference::from($reference, $hasChildrenOf);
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
        yield from $this->references;
    }
}
