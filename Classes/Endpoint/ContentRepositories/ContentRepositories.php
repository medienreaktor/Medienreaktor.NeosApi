<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\ContentRepositories;

use Neos\Api\Endpoint\ContentRepositories\Response\ContentRepositoriesListingResponse;
use Neos\Api\Endpoint\ContentRepositories\Response\ContentRepositoryResponse;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\ServerErrorResponse;
use Neos\Api\Shared\Schema\AcceptLanguage;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\ContentRepositoryRegistry\Exception\ContentRepositoryNotFoundException;
use Neos\ContentRepositoryRegistry\Exception\InvalidConfigurationException;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\Parameter;

/**
 * The content repositories
 */
final readonly class ContentRepositories
{
    public function __construct(
        private ContentRepositoryRegistry $contentRepositoryRegistry,
    ) {
    }

    #[Operation(
        path: '/cr',
        method: 'GET',
        summary: 'List all content repositories',
        description: 'The IDs of the content repositories configured.',
        operationId: 'listContentRepositories',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::CONTENTREPOSITORIES_READ],
        ],
    )]
    public function list(): ContentRepositoriesListingResponse
    {
        return ContentRepositoriesListingResponse::from($this->contentRepositoryRegistry->getContentRepositoryIds());
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}',
        method: 'GET',
        summary: 'Get a content repository',
        description: 'The labels are translated to the Accept-Language.',
        operationId: 'getContentRepository',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::CONTENTREPOSITORIES_READ],
        ],
    )]
    public function get(
        Schema\ContentRepositoryId $contentRepositoryId,
        #[Parameter(in: 'header', name: 'Accept-Language')] ?AcceptLanguage $acceptLanguage = null,
    ): ContentRepositoryResponse|NotFoundResponse|ServerErrorResponse {
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException $exception) {
            return NotFoundResponse::because($exception->getMessage());
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        return ContentRepositoryResponse::from($contentRepository);
    }
}
