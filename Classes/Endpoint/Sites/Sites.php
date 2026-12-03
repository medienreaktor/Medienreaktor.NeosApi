<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites;

use Neos\Api\Endpoint\Nodes\Schema\NodeAggregateId;
use Neos\Api\Endpoint\Sites\RequestBody\DomainCreate;
use Neos\Api\Endpoint\Sites\RequestBody\DomainUpdate;
use Neos\Api\Endpoint\Sites\RequestBody\SiteCreate;
use Neos\Api\Endpoint\Sites\RequestBody\SiteUpdate;
use Neos\Api\Endpoint\Sites\Response\DomainCreatedResponse;
use Neos\Api\Endpoint\Sites\Response\DomainResponse;
use Neos\Api\Endpoint\Sites\Response\SiteCreatedResponse;
use Neos\Api\Endpoint\Sites\Response\SiteResponse;
use Neos\Api\Endpoint\Sites\Response\SiteListingResponse;
use Neos\Api\Infrastructure\Http\JsonBody;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Response\ConflictResponse;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\SharedModel\Exception\WorkspaceDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Package\PackageManager;
use Neos\Neos\Domain\Model;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\SiteService;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The Neos sites and their domains
 */
final readonly class Sites
{
    public function __construct(
        private SiteRepository $siteRepository,
        private DomainRepository $domainRepository,
        private SiteService $siteService,
        private PackageManager $packageManager,
        private ContentRepositoryRegistry $contentRepositoryRegistry,
    ) {
    }

    #[Operation(
        path: '/sites',
        method: 'GET',
        summary: 'List all sites',
        description: 'All Neos sites, including the offline ones. defaultDimensionSpacePoint is the dimension space point the frontend renders the home page in. nodeAggregateId is null here: getSite gives the site node.',
        operationId: 'listSites',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_READ],
        ],
    )]
    public function list(): SiteListingResponse
    {
        return SiteListingResponse::from($this->siteRepository->findAll());
    }

    #[Operation(
        path: '/sites',
        method: 'POST',
        summary: 'Create a site',
        description: 'Creates a Neos site with a new site node in the live workspace. GET /options/sites lists the packages and node types it can be created with.',
        operationId: 'createSite',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_CREATE],
        ],
    )]
    public function create(
        #[RequestBody(description: 'The site')] SiteCreate $newSite,
    ): SiteCreatedResponse|ConflictResponse|UnprocessableContentResponse {
        $nodeName = $newSite->siteNodeName();
        if ($this->siteRepository->findOneByNodeName($nodeName->value) !== null) {
            return ConflictResponse::because(sprintf('There is a site with the node name %s already', $nodeName->value));
        }
        if (!$this->packageManager->isPackageAvailable($newSite->packageKey->value)) {
            return UnprocessableContentResponse::because(sprintf('There is no package %s', $newSite->packageKey->value));
        }
        // checked up front: SiteService::createSite() adds the site before it checks the node type
        $unsavedSite = new Model\Site($nodeName->value);
        $nodeType = $this->contentRepositoryRegistry->get($unsavedSite->getConfiguration()->contentRepositoryId)->getNodeTypeManager()->getNodeType($newSite->nodeTypeName->value);
        if ($nodeType === null || $nodeType->isAbstract() || !$nodeType->isOfType(NodeTypeNameFactory::NAME_SITE)) {
            return UnprocessableContentResponse::because(sprintf('There is no node type %s that a site node can have', $newSite->nodeTypeName->value));
        }
        $site = $this->siteService->createSite(
            $newSite->packageKey->value,
            $newSite->name->value,
            $newSite->nodeTypeName->value,
            $nodeName->value,
            !($newSite->online ?? true),
        );
        return SiteCreatedResponse::from($site);
    }

    #[Operation(
        path: '/sites/{siteNodeName}',
        method: 'GET',
        summary: 'Get a site',
        description: 'The site with nodeAggregateId, its site node in the live workspace: the entry point to its content for getNode and listNodes (filterByHierarchy[nodeAggregateId]) in the site\'s content repository (contentRepositoryId), with defaultDimensionSpacePoint as their dimensionSpacePoint for what the frontend renders. null if live has no site node.',
        operationId: 'getSite',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_READ],
        ],
    )]
    public function get(Schema\SiteNodeName $siteNodeName): SiteResponse|NotFoundResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        // the site node's aggregate in live, as Neos' Sites module finds it: the same ID in every dimension space point.
        // None if live doesn't exist (the content repository isn't set up), the account may not read it or it has no site node
        try {
            $contentGraph = $this->contentRepositoryRegistry->get($site->getConfiguration()->contentRepositoryId)->getContentGraph(WorkspaceName::forLive());
            $sitesNode = $contentGraph->findRootNodeAggregateByType(NodeTypeNameFactory::forSites());
            $siteNode = $sitesNode !== null ? $contentGraph->findChildNodeAggregateByName($sitesNode->nodeAggregateId, $site->getNodeName()->toNodeName()) : null;
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            $siteNode = null;
        }
        return SiteResponse::from($site, $siteNode !== null ? NodeAggregateId::fromString($siteNode->nodeAggregateId->value) : null);
    }

    #[Operation(
        path: '/sites/{siteNodeName}',
        method: 'PATCH',
        summary: 'Change a site',
        description: 'Changes the given properties and leaves the others as they are.',
        operationId: 'updateSite',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_UPDATE],
        ],
    )]
    public function update(
        Schema\SiteNodeName $siteNodeName,
        #[RequestBody(description: 'The properties to change')] SiteUpdate $patch,
    ): SiteResponse|NotFoundResponse|UnprocessableContentResponse {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $primaryDomain = null;
        if ($patch->primaryDomain !== null) {
            $primaryDomain = self::findDomainOfSite($site, $patch->primaryDomain);
            if ($primaryDomain === null || !$primaryDomain->getActive()) {
                return UnprocessableContentResponse::because(sprintf('The site has no active domain with the host name %s', $patch->primaryDomain->value));
            }
        }
        $patch->applyTo($site);
        if ($primaryDomain !== null) {
            $site->setPrimaryDomain($primaryDomain);
        }
        $this->siteRepository->update($site);
        return SiteResponse::from($site);
    }

    #[Operation(
        path: '/sites/{siteNodeName}',
        method: 'DELETE',
        summary: 'Delete a site',
        description: 'Deletes the site with its domains and its site node in all workspaces, including unpublished changes.',
        operationId: 'deleteSite',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_DELETE],
        ],
    )]
    public function delete(Schema\SiteNodeName $siteNodeName): ?NotFoundResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $this->siteService->pruneSite($site);
        return null;
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains',
        method: 'POST',
        summary: 'Add a domain to a site',
        operationId: 'createDomain',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_UPDATE],
        ],
    )]
    public function createDomain(
        Schema\SiteNodeName $siteNodeName,
        #[RequestBody(description: 'The domain')] DomainCreate $newDomain,
    ): DomainCreatedResponse|NotFoundResponse|ConflictResponse {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        // not findOneByHost(), which matches subdomains as well
        $query = $this->domainRepository->createQuery();
        if ($query->matching($query->equals('hostname', $newDomain->hostname->value, false))->count() > 0) {
            return ConflictResponse::because(sprintf('There is a domain with the host name %s already', $newDomain->hostname->value));
        }
        $domain = new Model\Domain();
        $newDomain->applyTo($domain);
        $domain->setSite($site);
        // the inverse side, which Site::getPrimaryDomain() falls back to
        $site->getDomains()->add($domain);
        $this->domainRepository->add($domain);
        return DomainCreatedResponse::from($domain);
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains/{hostname}',
        method: 'GET',
        summary: 'Get a domain of a site',
        operationId: 'getDomain',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_READ],
        ],
    )]
    public function getDomain(Schema\SiteNodeName $siteNodeName, Schema\Hostname $hostname): DomainResponse|NotFoundResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $domain = self::findDomainOfSite($site, $hostname);
        if ($domain === null) {
            return NotFoundResponse::because(sprintf('The site has no domain with the host name %s', $hostname->value));
        }
        return DomainResponse::from($domain);
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains/{hostname}',
        method: 'PATCH',
        summary: 'Change a domain of a site',
        description: 'Changes the given properties and leaves the others as they are, scheme or port null removes it (the domain works with the request\'s then). Deactivating the primary domain unsets it, the site is linked with its first active domain then.',
        operationId: 'updateDomain',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_UPDATE],
        ],
    )]
    public function updateDomain(
        Schema\SiteNodeName $siteNodeName,
        Schema\Hostname $hostname,
        #[RequestBody(description: 'The properties to change')] DomainUpdate $patch,
        ServerRequestInterface $request,
    ): DomainResponse|NotFoundResponse|ConflictResponse {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $domain = self::findDomainOfSite($site, $hostname);
        if ($domain === null) {
            return NotFoundResponse::because(sprintf('The site has no domain with the host name %s', $hostname->value));
        }
        if ($patch->hostname !== null && strcasecmp($patch->hostname->value, $domain->getHostname()) !== 0) {
            // not findOneByHost(), which matches subdomains as well; host names are case-insensitive, so a change of case alone is no conflict
            $query = $this->domainRepository->createQuery();
            if ($query->matching($query->equals('hostname', $patch->hostname->value, false))->count() > 0) {
                return ConflictResponse::because(sprintf('There is a domain with the host name %s already', $patch->hostname->value));
            }
        }
        $patch->applyTo($domain);
        // DomainUpdate can't tell a scheme or port null from one left out
        if ($patch->scheme === null && JsonBody::has($request, 'scheme')) {
            $domain->setScheme(null);
        }
        if ($patch->port === null && JsonBody::has($request, 'port')) {
            $domain->setPort(null);
        }
        $this->domainRepository->update($domain);
        if (!$domain->getActive() && $site->getPrimaryDomain(false) === $domain) {
            // updateSite only takes an active primary domain
            $site->setPrimaryDomain(null);
            $this->siteRepository->update($site);
        }
        return DomainResponse::from($domain);
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains/{hostname}',
        method: 'DELETE',
        summary: 'Remove a domain from a site',
        description: 'If it was the primary domain, the site is linked with its first active domain.',
        operationId: 'deleteDomain',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_UPDATE],
        ],
    )]
    public function deleteDomain(Schema\SiteNodeName $siteNodeName, Schema\Hostname $hostname): ?NotFoundResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $domain = self::findDomainOfSite($site, $hostname);
        if ($domain === null) {
            return NotFoundResponse::because(sprintf('The site has no domain with the host name %s', $hostname->value));
        }
        if ($site->getPrimaryDomain(false) === $domain) {
            $site->setPrimaryDomain(null);
            $this->siteRepository->update($site);
        }
        $site->getDomains()->removeElement($domain);
        $this->domainRepository->remove($domain);
        return null;
    }

    /**
     * The domain of the site with the host name, which is unique across all sites (Neos' Domain has it as its identity)
     * and case-insensitive, unlike the database's comparison on PostgreSQL
     */
    private static function findDomainOfSite(Model\Site $site, Schema\Hostname $hostname): ?Model\Domain
    {
        foreach ($site->getDomains() as $domain) {
            if (strcasecmp($domain->getHostname(), $hostname->value) === 0) {
                return $domain;
            }
        }
        return null;
    }
}
