<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;

/**
 * What to include in a node beyond its own fields, comma-separated: only the paths a node has, so the schema rejects
 * any other
 */
final readonly class NodeIncludePaths implements ProvidesSchema
{
    private const array PATHS = ['references', 'references.node', 'children', 'children.references', 'children.hasChildren', 'variants', 'variants.references', 'ancestors', 'hasChildren'];

    public function __construct(
        public string $value,
    ) {
    }

    /**
     * Whether the path is included, as JSON:API's: by itself or by a path going through it, children.references
     * includes children
     */
    public function includes(string $path): bool
    {
        foreach (explode(',', $this->value) as $included) {
            if ($included === $path || str_starts_with($included, $path . '.')) {
                return true;
            }
        }
        return false;
    }

    public static function schema(): Schema
    {
        static $schema = null;
        $path = '(' . implode('|', array_map(static fn (string $path) => preg_quote($path, '/'), self::PATHS)) . ')';
        return $schema ??= StringSchema::create(
            description: 'What to include beyond each node\'s own fields, comma-separated: ' . implode(', ', self::PATHS) . '. A path like children.references includes the ones it goes through',
            examples: ['references'],
            pattern: '^' . $path . '(,' . $path . ')*$',
        );
    }
}
