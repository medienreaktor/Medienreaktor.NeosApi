<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\Http;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Http\ServerRequestAttributes;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Whether a request goes to one of the API's operations, for the middlewares that only apply to those: not to anything
 * else under the API's path like the OpenAPI document or the docs of Neos.Api.Docs
 */
#[Flow\Proxy(false)]
final class ApiOperation
{
    /**
     * The name of the API in Neos.OpenApi.FlowAdapter.apis, see Settings.yaml
     */
    private const string API_NAME = 'neos';

    private function __construct()
    {
    }

    /**
     * Whether the request was routed to an operation, see the FlowAdapter's OpenApiRoutesProvider
     */
    public static function isRequested(ServerRequestInterface $request): bool
    {
        $routingResults = $request->getAttribute(ServerRequestAttributes::ROUTING_RESULTS);
        return ($routingResults['__api'] ?? null) === self::API_NAME && isset($routingResults['__operation']);
    }
}
