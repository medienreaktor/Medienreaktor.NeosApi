<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Parameter;

use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\PropertyValue\Criteria\PropertyValueCriteriaInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\PropertyValue\PropertyValueCriteriaParser;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Validation\Issue;
use Neos\JsonSchema\Validation\IssueCode;
use Neos\JsonSchema\Validation\Issues;
use Neos\JsonSchema\Validation\ValidationFailedException;

/**
 * The property comparisons of filterByProperty, in the syntax of Neos\ContentRepository\Core\Projection\ContentGraph\Filter\PropertyValue\PropertyValueCriteriaParser
 */
final readonly class NodePropertyCriteria implements ProvidesSchema
{
    private PropertyValueCriteriaInterface $criteria;

    /**
     * Parses the comparisons: their grammar is beyond what the schema can check. Here, not in fromString(), as
     * the parameter binding calls the constructor
     *
     * @throws ValidationFailedException if the syntax is invalid, e.g. "title = " without a value
     */
    private function __construct(
        public string $value,
    ) {
        try {
            $this->criteria = PropertyValueCriteriaParser::parse($value);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationFailedException::forIssues(Issues::create(Issue::create([], IssueCode::InvalidFormat, $exception->getMessage())));
        }
    }

    public static function fromString(string $value): self
    {
        self::schema()->validate($value)->throwIfInvalid();
        return new self($value);
    }

    public function toPropertyValueCriteria(): PropertyValueCriteriaInterface
    {
        return $this->criteria;
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'Only nodes whose properties match, in the content repository\'s syntax: comparisons like title = \'Home\', title != \'Home\', title *= \'contains\', title ^= \'starts\', title $= \'ends\', count > 3 (also >=, <, <=, values are strings in quotes, numbers or true/false), combined with AND, OR, NOT and parentheses',
            examples: ['title *= \'Neos\' AND NOT (hideInMenu = true)'],
            minLength: 1,
        );
    }
}
