<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\Ordering\Ordering;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;

/**
 * How to sort nodes: comma-separated fields, ascending unless prefixed with -, each properties.<name> or one of the
 * node's timestamps
 */
final readonly class NodeSort implements ProvidesSchema
{
    /**
     * The parsed value, assuming that the schema validation catches invalid input
     */
    public Ordering $ordering;

    private function __construct(
        public string $value,
    ) {
        // @phpstan-ignore argument.type (the core documents a map, it takes a list of fields)
        $this->ordering = Ordering::fromArray(array_map(static function (string $field): array {
            $name = ltrim($field, '-');
            $direction = str_starts_with($field, '-') ? 'DESCENDING' : 'ASCENDING';
            return match ($name) {
                'timestamps.created' => ['type' => 'timestampField', 'field' => 'CREATED', 'direction' => $direction],
                'timestamps.lastModified' => ['type' => 'timestampField', 'field' => 'LAST_MODIFIED', 'direction' => $direction],
                'timestamps.originalCreated' => ['type' => 'timestampField', 'field' => 'ORIGINAL_CREATED', 'direction' => $direction],
                'timestamps.originalLastModified' => ['type' => 'timestampField', 'field' => 'ORIGINAL_LAST_MODIFIED', 'direction' => $direction],
                default => ['type' => 'propertyName', 'field' => substr($name, strlen('properties.')), 'direction' => $direction],
            };
        }, explode(',', $value)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        $field = '-?(properties\.[a-zA-Z0-9_]+|timestamps\.(created|lastModified|originalCreated|originalLastModified))';
        return $schema ??= StringSchema::create(
            description: 'The fields to sort by, comma-separated, the first one first, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified',
            examples: ['-timestamps.lastModified'],
            pattern: '^' . $field . '(,' . $field . ')*$',
        );
    }
}
