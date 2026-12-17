<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\RequestBody;

use Neos\Api\Endpoint\Nodes\Schema\NodeAggregateId;
use Neos\JsonSchema\ArraySchema;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;

/**
 * Changes to the references of a node: the ones to replace by reference name, what is left out stays as it is
 *
 * There is no applyTo(), as NodePropertiesUpdate. The schema is written out, references is a map, which schematic
 * can't discover from an array: the schema checks the form of its lists, they arrive as arrays, PropertyValues
 * converts them by the node type
 */
final readonly class NodeReferencesUpdate implements ProvidesSchema
{
    /**
     * @param array<string, list<array{nodeAggregateId: string, properties?: array<string, mixed>}>> $references
     */
    public function __construct(
        public array $references,
    ) {
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'Changes to the references of a node',
            properties: ObjectProperties::create(
                references: ObjectSchema::create(
                    description: 'The references to set by name, each a list in the form Node has them: [{"nodeAggregateId": "…", "properties": {…}}], properties optional and in the form of node properties. A list replaces all references of that name, in its order, an empty list removes them, the names left out stay as they are',
                    examples: [['relatedPages' => [['nodeAggregateId' => 'a3474e1d-dd60-4a84-82b1-18d2f21891a3'], ['nodeAggregateId' => 'd87adae6-9e61-4dbc-b596-219abe1e45a2']]]],
                    additionalProperties: self::referenceList(),
                ),
            ),
            additionalProperties: false,
            required: ['references'],
        );
    }

    /**
     * The references of one name, as NodeCreate takes them as well
     */
    public static function referenceList(): Schema
    {
        static $schema = null;
        return $schema ??= ArraySchema::create(
            items: ObjectSchema::create(
                properties: ObjectProperties::create(
                    nodeAggregateId: NodeAggregateId::schema(),
                    properties: ObjectSchema::create(
                        description: 'The properties of the reference by name, in the form of node properties',
                        additionalProperties: true,
                    ),
                ),
                additionalProperties: false,
                required: ['nodeAggregateId'],
            ),
        );
    }
}
