<?php

declare(strict_types=1);

namespace Neos\Api\Shared\Response;

use Neos\JsonSchema\Schema;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Support\HttpStatusCode;
use Neos\OpenApi\Support\MediaTypeRange;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A 200 with a JSON body, for an `ApiResponse` that is its own body: its constructor parameters are the members, and
 * `schema()` is derived from them. It has to implement `ProvidesSchema` too, the library asks for the interface. A
 * response with another body overrides `bodyType()` and `body()`
 *
 * The response class adds its `description()`
 */
trait OkResponseTrait
{
    public static function statusCode(): HttpStatusCode
    {
        return HttpStatusCode::fromInteger(200);
    }

    public static function contentType(): MediaTypeRange
    {
        return MediaTypeRange::fromString('application/json');
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(static::class);
    }

    public function body(): object
    {
        return $this;
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(static::class);
    }
}
