<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\Ordering;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;

/**
 * How to sort a node listing, as JSON:API's sort: comma-separated fields, ascending unless prefixed with -, by
 * properties.<name> and the node's timestamps. Other fields don't match the schema, the 400 of the parameter
 */
final readonly class NodeSort implements ProvidesSchema
{
    private const string FIELD = '-?(properties\.[a-zA-Z0-9_]+|timestamps\.(created|lastModified|originalCreated|originalLastModified))';

    private function __construct(
        public string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        self::schema()->validate($value)->throwIfInvalid();
        return new self($value);
    }

    /**
     * The ordering in the content repository's terms, the first field first, null without fields (the content
     * repository's own order)
     */
    public function toOrdering(): ?Ordering\Ordering
    {
        if ($this->value === '') {
            return null;
        }
        $ordering = null;
        foreach (explode(',', $this->value) as $field) {
            $direction = str_starts_with($field, '-') ? Ordering\OrderingDirection::DESCENDING : Ordering\OrderingDirection::ASCENDING;
            $field = ltrim($field, '-');
            if (str_starts_with($field, 'properties.')) {
                $propertyName = PropertyName::fromString(substr($field, strlen('properties.')));
                $ordering = $ordering?->andByProperty($propertyName, $direction) ?? Ordering\Ordering::byProperty($propertyName, $direction);
                continue;
            }
            $timestampField = match ($field) {
                'timestamps.created' => Ordering\TimestampField::CREATED,
                'timestamps.lastModified' => Ordering\TimestampField::LAST_MODIFIED,
                'timestamps.originalCreated' => Ordering\TimestampField::ORIGINAL_CREATED,
                'timestamps.originalLastModified' => Ordering\TimestampField::ORIGINAL_LAST_MODIFIED,
            };
            $ordering = $ordering?->andByTimestampField($timestampField, $direction) ?? Ordering\Ordering::byTimestampField($timestampField, $direction);
        }
        return $ordering;
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'The fields to sort the nodes by, comma-separated, the first one first, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified. Empty for the content repository\'s own order',
            examples: ['-timestamps.lastModified', 'properties.title'],
            pattern: '^(' . self::FIELD . '(,' . self::FIELD . ')*)?$',
        );
    }
}
