<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\Api\Endpoint\Nodes\Utility\NodePropertyValueConverter;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\ObjectProperties;

/**
 * A reference of a node: its name, its properties and the node at the other end, the referenced node of a reference,
 * the referencing node of a back reference
 *
 * The schema is written out: properties is a map, which schematic can't discover from an array
 */
final readonly class NodeReference implements ProvidesSchema
{
    /**
     * @param array<string, mixed>|\stdClass $properties an object if empty, so it encodes as {}
     */
    private function __construct(
        public string $name,
        public array|\stdClass $properties,
        public Node $node,
    ) {
    }

    public static function from(ContentGraph\Reference $reference): self
    {
        $properties = $reference->properties !== null ? NodePropertyValueConverter::toRead($reference->properties, Bootstrap::$staticObjectManager->get(ResourceManager::class)) : [];
        return new self($reference->name->value, $properties === [] ? new \stdClass() : $properties, Node::from($reference->node));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'A reference of a node: its name, its properties and the node at the other end, the referenced node of a reference, the referencing node of a back reference',
            properties: ObjectProperties::create(
                name: StringSchema::create(description: 'The name of the reference, as the node type declares it', examples: ['relatedPages']),
                properties: ObjectSchema::create(
                    description: 'The properties of the reference, serialized as the node\'s',
                    additionalProperties: true,
                ),
                node: Node::schema(),
            ),
            additionalProperties: false,
            required: ['name', 'properties', 'node'],
        );
    }
}
