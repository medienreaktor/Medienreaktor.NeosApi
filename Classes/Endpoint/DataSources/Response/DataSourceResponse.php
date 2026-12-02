<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\DataSources\Response;

use Neos\Api\Infrastructure\Json\JsonValues;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\JsonSchema\AnySchema;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with the data a data source provided, in data so the top level is an object whatever it is
 *
 * The data is free-form, so the schema is written out and the body is the decoded JSON as it is
 */
final readonly class DataSourceResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        private mixed $data,
    ) {
    }

    /**
     * The return value of a data source, as JSON: it may contain JsonSerializable objects
     *
     * @throws \JsonException if it isn't JSON serializable
     */
    public static function from(mixed $value): self
    {
        return new self(JsonValues::decoded(json_decode(json_encode($value, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR)));
    }

    public static function description(): string
    {
        return 'The data source provided the data';
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'The data a data source provided',
            properties: ObjectProperties::create(
                data: AnySchema::create(description: 'Whatever the data source returns, for the Neos UI\'s select boxes by convention a list of {value, label} or an object of them by value'),
            ),
            additionalProperties: false,
            required: ['data'],
        );
    }

    /**
     * @return array{data: mixed}
     */
    public function body(): array
    {
        return ['data' => $this->data];
    }
}
