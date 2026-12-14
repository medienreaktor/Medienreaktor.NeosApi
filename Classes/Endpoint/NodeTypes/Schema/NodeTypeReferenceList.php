<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\NodeTypes\Schema;

use Neos\ContentRepository\Core;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The references a node type declares
 *
 * @implements \IteratorAggregate<NodeTypeReference>
 */
final readonly class NodeTypeReferenceList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<NodeTypeReference>
     */
    public array $references;

    public function __construct(NodeTypeReference ...$references)
    {
        $this->references = array_values($references);
    }

    public static function from(Core\NodeType\NodeType $nodeType): self
    {
        $references = [];
        foreach ($nodeType->getReferences() as $name => $configuration) {
            $references[] = NodeTypeReference::from((string)$name, is_array($configuration) ? $configuration : []);
        }
        return new self(...$references);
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
