<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites\Schema;

use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\Nodes\Schema\DimensionSpacePoint;
use Neos\Api\Endpoint\Nodes\Schema\NodeAggregateId;
use Neos\Api\Shared\Schema\PackageKey;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Neos\Domain\Model;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A Neos site with its domains
 */
final readonly class Site implements ProvidesSchema
{
    /**
     * @param ContentRepositoryId $contentRepositoryId the content repository with the site's content, from the site's preset
     * @param PackageKey $siteResourcesPackageKey the package with the site's Fusion, templates and resources
     * @param DomainList $domains ordered by host name
     * @param bool $online whether the site is online, offline sites are left out of the backend menu and the fallback when no domain matches
     * @param string|null $primaryDomain the domain the site is linked with, as Domain.url ([scheme://]hostname[:port], without a scheme if the domain has none): the primary domain if it is active, else the first active one, null if there is none
     * @param NodeAggregateId|null $nodeAggregateId the site node, the entry point to the site's content for getNode and listNodes in the site's content repository: only getSite gives it, null in the other responses and if the live workspace has no site node
     * @param DimensionSpacePoint $defaultDimensionSpacePoint the dimension space point the frontend renders the site's home page in
     */
    public function __construct(
        public SiteNodeName $nodeName,
        public SiteName $name,
        public bool $online,
        public ContentRepositoryId $contentRepositoryId,
        public PackageKey $siteResourcesPackageKey,
        public DomainList $domains,
        public ?string $primaryDomain,
        public ?NodeAggregateId $nodeAggregateId,
        public DimensionSpacePoint $defaultDimensionSpacePoint,
    ) {
    }

    public static function from(Model\Site $site, ?NodeAggregateId $nodeAggregateId = null): self
    {
        $domains = $site->getDomains()->toArray();
        usort($domains, static fn (Model\Domain $a, Model\Domain $b) => strcmp($a->getHostname(), $b->getHostname()));
        $primaryDomain = $site->getPrimaryDomain();
        return new self(
            SiteNodeName::fromString($site->getNodeName()->value),
            SiteName::fromString($site->getName()),
            $site->isOnline(),
            ContentRepositoryId::fromString($site->getConfiguration()->contentRepositoryId->value),
            PackageKey::fromString($site->getSiteResourcesPackageKey()),
            DomainList::from($domains),
            $primaryDomain !== null ? (string)$primaryDomain : null,
            $nodeAggregateId,
            DimensionSpacePoint::from($site->getConfiguration()->defaultDimensionSpacePoint),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
