<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites\Response;

use Neos\Api\Endpoint\Sites\Schema\Site;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Neos\Domain\Model;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with a site
 *
 * Wraps the Site schema, which other bodies nest as well (the listing, SiteCreatedResponse)
 */
final readonly class SiteResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private Site $site,
    ) {
    }

    public static function from(Model\Site $site, ?Node $siteNode, PersistenceManagerInterface $persistenceManager): self
    {
        return new self(Site::from($site, $siteNode, $persistenceManager));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(Site::class);
    }

    public function body(): Site
    {
        return $this->site;
    }
}
