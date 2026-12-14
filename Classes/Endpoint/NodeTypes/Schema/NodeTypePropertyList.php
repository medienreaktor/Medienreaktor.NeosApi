<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\NodeTypes\Schema;

use Neos\ContentRepository\Core;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The properties a node type declares
 *
 * @implements \IteratorAggregate<NodeTypeProperty>
 */
final readonly class NodeTypePropertyList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<NodeTypeProperty>
     */
    public array $properties;

    public function __construct(NodeTypeProperty ...$properties)
    {
        $this->properties = array_values($properties);
    }

    public static function from(Core\NodeType\NodeType $nodeType): self
    {
        $properties = [];
        foreach ($nodeType->getProperties() as $name => $configuration) {
            // internal plumbing like _hidden, not content
            if (str_starts_with((string)$name, '_')) {
                continue;
            }
            $properties[] = NodeTypeProperty::from((string)$name, is_array($configuration) ? $configuration : []);
        }
        return new self(...$properties);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->properties;
    }
}
