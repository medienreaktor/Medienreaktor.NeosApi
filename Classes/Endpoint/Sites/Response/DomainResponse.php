<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites\Response;

use Neos\Api\Endpoint\Sites\Schema\Domain;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Neos\Domain\Model;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with a domain of a site
 *
 * Wraps the Domain schema, which other bodies nest as well (a site's domains, DomainCreatedResponse)
 */
final readonly class DomainResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private Domain $domain,
    ) {
    }

    public static function from(Model\Domain $domain, PersistenceManagerInterface $persistenceManager): self
    {
        return new self(Domain::from($domain, $persistenceManager));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(Domain::class);
    }

    public function body(): Domain
    {
        return $this->domain;
    }
}
