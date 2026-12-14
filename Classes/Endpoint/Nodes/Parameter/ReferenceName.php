<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\ContentRepository\Core\SharedModel\Node;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\Schematic\Schematic;

/**
 * The name of the references to list (filterByName)
 */
final readonly class ReferenceName implements ProvidesSchema
{
    private function __construct(
        public string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return Schematic::instantiate(self::class, $value)->valueOrThrow();
    }

    public function toReferenceName(): Node\ReferenceName
    {
        return Node\ReferenceName::fromString($this->value);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'Only the references of this name, as the node type declares it',
            examples: ['relatedPages'],
            minLength: 1,
        );
    }
}
