<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;

final readonly class ClientIdentifier implements ProvidesSchema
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

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'The ID of the OAuth client that requested the access token',
            examples: ['my-app'],
            minLength: 1,
        );
    }
}
