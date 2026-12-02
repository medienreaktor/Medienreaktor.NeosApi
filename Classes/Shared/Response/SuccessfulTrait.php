<?php

declare(strict_types=1);

namespace Neos\Api\Shared\Response;

use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Support\HttpStatusCode;
use Neos\OpenApi\Support\MediaTypeRange;

/**
 * A complete `ApiResponse` for a 200 with a JSON body
 *
 * By default the response is its own body. A response class overrides what differs, e.g. `description()`, or
 * `bodyType()` and `body()` when the body is free-form.
 */
trait SuccessfulTrait
{
    public static function statusCode(): HttpStatusCode
    {
        return HttpStatusCode::fromInteger(200);
    }

    public static function description(): string
    {
        return 'OK';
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
}
