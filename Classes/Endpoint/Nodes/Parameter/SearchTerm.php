<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\ContentRepository\Core\Projection\ContentGraph\Filter;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;

/**
 * The text of search, a full-text search in the node properties
 */
final readonly class SearchTerm implements ProvidesSchema
{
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
     * The full-text search in the content repository's terms
     */
    public function toSearchTerm(): Filter\SearchTerm\SearchTerm
    {
        return Filter\SearchTerm\SearchTerm::fulltext($this->value);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'Only nodes with a property containing this text',
            examples: ['neos'],
            minLength: 1,
        );
    }
}
