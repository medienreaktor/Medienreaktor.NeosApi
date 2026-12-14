<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\NodeTypes\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;
use Neos\Utility\PositionalArraySorter;

/**
 * The groups of node types, in the order of their positions
 *
 * @implements \IteratorAggregate<NodeTypeGroup>
 */
final readonly class NodeTypeGroupList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<NodeTypeGroup>
     */
    public array $groups;

    public function __construct(NodeTypeGroup ...$groups)
    {
        $this->groups = array_values($groups);
    }

    /**
     * @param array<mixed> $groups the Neos.Neos.nodeTypes.groups settings, groups set to null are left out
     */
    public static function from(array $groups): self
    {
        $items = [];
        foreach ((new PositionalArraySorter(array_filter($groups, is_array(...))))->toArray() as $name => $configuration) {
            $items[] = NodeTypeGroup::from((string)$name, $configuration);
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
        yield from $this->groups;
    }
}
