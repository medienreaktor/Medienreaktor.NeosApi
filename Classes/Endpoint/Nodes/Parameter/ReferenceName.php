<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\ContentRepository\Core\SharedModel;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;

/**
 * The name of a reference, e.g. relatedPages
 */
final readonly class ReferenceName implements ProvidesSchema
{
    /**
     * The parsed value, assuming that the schema validation catches invalid input
     */
    public SharedModel\Node\ReferenceName $referenceName;

    private function __construct(
        public string $value,
    ) {
        $this->referenceName = SharedModel\Node\ReferenceName::fromString($value);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        // the rules of Neos\ContentRepository\Core\SharedModel\Node\ReferenceName
        return $schema ??= StringSchema::create(
            description: 'The name of a reference, as the node type declares it',
            examples: ['relatedPages'],
            minLength: 1,
        );
    }
}
