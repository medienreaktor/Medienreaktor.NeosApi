<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Keeps the API's responses out of shared caches: `Cache-Control: private, no-store` and `Vary: Authorization`, a
 * response depends on the token's account and scopes
 *
 * Only for the operations, see ApiOperation. It runs around OAuthChallengeMiddleware, whose 401 and 403 responses get
 * the headers as well. The language headers are ApiLanguageMiddleware's
 */
final class ApiCacheHeadersMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!ApiOperation::isRequested($request)) {
            return $response;
        }
        if (!$response->hasHeader('Cache-Control')) {
            $response = $response->withHeader('Cache-Control', 'private, no-store');
        }
        return $response->withAddedHeader('Vary', 'Authorization');
    }
}
