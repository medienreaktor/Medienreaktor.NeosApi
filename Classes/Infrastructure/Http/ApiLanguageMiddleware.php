<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\Http;

use Neos\Api\Infrastructure\I18n\LabelTranslator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Translates the labels of an operation to the request's Accept-Language, see Label
 *
 * Sets LabelTranslator up for the request and resets it after it. If the operation translated labels, the response
 * says to which language and that it depends on the header: `Content-Language` and `Vary: Accept-Language`
 */
final class ApiLanguageMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LabelTranslator $labelTranslator,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!ApiOperation::isRequested($request)) {
            return $handler->handle($request);
        }
        $this->labelTranslator->useAcceptLanguage($request->getHeaderLine('Accept-Language'));
        try {
            $response = $handler->handle($request);
            $locale = $this->labelTranslator->usedLocale();
        } finally {
            $this->labelTranslator->reset();
        }
        if ($locale === null) {
            return $response;
        }
        return $response
            // Flow's locale identifiers separate the region with an underscore, language tags with a hyphen
            ->withHeader('Content-Language', str_replace('_', '-', (string)$locale))
            ->withAddedHeader('Vary', 'Accept-Language');
    }
}
