<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\ContentRepository\Core\DimensionSpace;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Validation\Issue;
use Neos\JsonSchema\Validation\IssueCode;
use Neos\JsonSchema\Validation\Issues;
use Neos\JsonSchema\Validation\ValidationFailedException;

/**
 * A dimension space point in the JSON form of Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint
 */
final readonly class DimensionSpacePoint implements ProvidesSchema
{
    private DimensionSpace\DimensionSpacePoint $dimensionSpacePoint;

    /**
     * Parses the point: JSON and string coordinates are beyond what the schema can check. Here, not in
     * fromString(), as the parameter binding calls the constructor
     *
     * @throws ValidationFailedException if it isn't a valid dimension space point, e.g. {"language":["de"]}
     */
    private function __construct(
        public string $value,
    ) {
        try {
            $this->dimensionSpacePoint = DimensionSpace\DimensionSpacePoint::fromJsonString($value);
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            throw ValidationFailedException::forIssues(Issues::create(Issue::create([], IssueCode::InvalidFormat, $exception->getMessage())));
        }
    }

    public static function fromString(string $value): self
    {
        self::schema()->validate($value)->throwIfInvalid();
        return new self($value);
    }

    public static function from(DimensionSpace\AbstractDimensionSpacePoint $dimensionSpacePoint): self
    {
        // the point without dimensions encodes as [], its JSON form is the empty object
        return self::fromString($dimensionSpacePoint->coordinates === [] ? '{}' : $dimensionSpacePoint->toJson());
    }

    public function toDimensionSpacePoint(): DimensionSpace\DimensionSpacePoint
    {
        return $this->dimensionSpacePoint;
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'A point in the content dimensions, as JSON with a value for each dimension: {"language":"de"}, {} without dimensions. GET /cr/{contentRepositoryId} lists the dimensions and their values',
            examples: ['{"language":"de"}'],
            minLength: 2,
            pattern: '^\{.*\}$',
        );
    }
}
