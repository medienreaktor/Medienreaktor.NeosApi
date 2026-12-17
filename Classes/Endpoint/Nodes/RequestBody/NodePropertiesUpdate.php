<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\RequestBody;

use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;

/**
 * Changes to the properties of a node: the ones to set by name, what is left out stays as it is
 *
 * There is no applyTo(): a node is changed by a command, which NodePropertyValueConverter builds the values for. The schema is
 * written out, properties is a map, which schematic can't discover from an array
 */
final readonly class NodePropertiesUpdate implements ProvidesSchema
{
    /**
     * @param array<string, mixed> $properties
     */
    public function __construct(
        public array $properties,
    ) {
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'Changes to the properties of a node',
            properties: ObjectProperties::create(
                properties: ObjectSchema::create(
                    description: 'The properties to set by name, in the form Node has them: e.g. a date as RFC 3339 string, an asset (also in a list) as {"id": "…"}. null unsets a property, the ones left out stay as they are. Properties of other types than string, integer, float, boolean, array, dates and assets can\'t be written yet',
                    examples: [['title' => 'Home', 'image' => ['id' => 'a3474e1d-dd60-4a84-82b1-18d2f21891a3'], 'teaser' => null]],
                    additionalProperties: true,
                ),
            ),
            additionalProperties: false,
            required: ['properties'],
        );
    }
}
