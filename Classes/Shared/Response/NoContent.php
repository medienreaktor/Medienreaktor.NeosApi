<?php

declare(strict_types=1);

namespace Neos\Api\Shared\Response;

use Neos\OpenApi\Response\ApiResponse;
use Neos\OpenApi\Support\HttpStatusCode;

/**
 * The operation succeeded and there is nothing to return
 */
final readonly class NoContent implements ApiResponse
{
    public static function statusCode(): HttpStatusCode
    {
        return HttpStatusCode::fromInteger(204);
    }

    public static function description(): string
    {
        return 'No Content';
    }

    public static function bodyType(): null
    {
        return null;
    }

    public static function contentType(): null
    {
        return null;
    }

    public function body(): null
    {
        return null;
    }
}
