<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites;

use Doctrine\DBAL\Exception as DBALException;
use Neos\Api\Endpoint\Sites\RequestBody\DomainCreate;
use Neos\Api\Endpoint\Sites\RequestBody\DomainUpdate;
use Neos\Api\Endpoint\Sites\RequestBody\SiteCreate;
use Neos\Api\Endpoint\Sites\RequestBody\SiteUpdate;
use Neos\Api\Endpoint\Sites\Response\DomainCreatedResponse;
use Neos\Api\Endpoint\Sites\Response\DomainResponse;
use Neos\Api\Endpoint\Sites\Response\SiteCreatedResponse;
use Neos\Api\Endpoint\Sites\Response\SiteResponse;
use Neos\Api\Endpoint\Sites\Response\SitesListingResponse;
use Neos\Api\Infrastructure\ContentRepository\ContentSubgraphs;
use Neos\Api\Infrastructure\Http\JsonBody;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Response\ConflictResponse;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\ServerErrorResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\ContentRepositoryRegistry\Exception\InvalidConfigurationException;
use Neos\Flow\Package\PackageManager;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Neos\Domain\Model;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\SiteService;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * The Neos sites and their domains
 */
final readonly class Sites
{
    /**
     * The code of the exception WorkspaceMetadataAndRoleRepository throws if it can't read the metadata
     */
    private const int WORKSPACE_METADATA_MISSING = 1727782164;

    public function __construct(
        private SiteRepository $siteRepository,
        private DomainRepository $domainRepository,
        private SiteService $siteService,
        private PackageManager $packageManager,
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private PersistenceManagerInterface $persistenceManager,
        private ContentSubgraphs $contentSubgraphs,
        private LoggerInterface $logger,
    ) {
    }

    #[Operation(
        path: '/sites',
        method: 'GET',
        summary: 'List all sites',
        description: 'All Neos sites, including the offline ones, ordered by name. nodeAggregateId is the site node, the entry point for GET /cr/{contentRepositoryId}/nodes/{nodeAggregateId} and filterByHierarchy[nodeAggregateId] of GET /cr/{contentRepositoryId}/nodes, defaultDimensionSpacePoint the dimension space point the frontend renders the home page in: give it as dimensionSpacePoint there, the default is the one of the content repository\'s default site.',
        operationId: 'listSites',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_READ],
        ],
    )]
    public function list(): SitesListingResponse|ServerErrorResponse
    {
        $sites = [];
        foreach ($this->siteRepository->findAll()->toArray() as $site) {
            // null if the account may read no site node, or the content repository can't be built or isn't set up (also
            // Neos' migrations): sites and their domains are managed without it, e.g. before ./flow cr:setup
            try {
                $siteNode = $this->contentSubgraphs->findSiteNode($site, excludeDisabled: false);
            } catch (InvalidConfigurationException | DBALException) {
                $siteNode = null;
            } catch (\RuntimeException $exception) {
                // Neos' workspace metadata table is missing
                if ($exception->getCode() !== self::WORKSPACE_METADATA_MISSING) {
                    $this->logger->error(sprintf('The site node of the site %s can\'t be read: %s', $site->getNodeName()->value, $exception->getMessage()), ['exception' => $exception]);
                    return ServerErrorResponse::because(sprintf('The site node of the site %s can\'t be read', $site->getNodeName()->value));
                }
                $siteNode = null;
            }
            $sites[] = Schema\Site::from($site, $siteNode, $this->persistenceManager);
        }
        return SitesListingResponse::from($sites);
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
    ): SiteCreatedResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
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
        // null if the account may read no site node, or the content repository can't be built or isn't set up (also
        // Neos' migrations): sites and their domains are managed without it, e.g. before ./flow cr:setup
        try {
            $siteNode = $this->contentSubgraphs->findSiteNode($site, excludeDisabled: false);
        } catch (InvalidConfigurationException | DBALException) {
            $siteNode = null;
        } catch (\RuntimeException $exception) {
            // Neos' workspace metadata table is missing
            if ($exception->getCode() !== self::WORKSPACE_METADATA_MISSING) {
                $this->logger->error(sprintf('The site node of the site %s can\'t be read: %s', $site->getNodeName()->value, $exception->getMessage()), ['exception' => $exception]);
                return ServerErrorResponse::because(sprintf('The site %s was created, but its site node can\'t be read', $site->getNodeName()->value));
            }
            $siteNode = null;
        }
        return SiteCreatedResponse::from($site, $siteNode, $this->persistenceManager);
    }

    #[Operation(
        path: '/sites/{siteNodeName}',
        method: 'GET',
        summary: 'Get a site',
        operationId: 'getSite',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_READ],
        ],
    )]
    public function get(Schema\SiteNodeName $siteNodeName): SiteResponse|NotFoundResponse|ServerErrorResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        // null if the account may read no site node, or the content repository can't be built or isn't set up (also
        // Neos' migrations): sites and their domains are managed without it, e.g. before ./flow cr:setup
        try {
            $siteNode = $this->contentSubgraphs->findSiteNode($site, excludeDisabled: false);
        } catch (InvalidConfigurationException | DBALException) {
            $siteNode = null;
        } catch (\RuntimeException $exception) {
            // Neos' workspace metadata table is missing
            if ($exception->getCode() !== self::WORKSPACE_METADATA_MISSING) {
                $this->logger->error(sprintf('The site node of the site %s can\'t be read: %s', $site->getNodeName()->value, $exception->getMessage()), ['exception' => $exception]);
                return ServerErrorResponse::because(sprintf('The site node of the site %s can\'t be read', $site->getNodeName()->value));
            }
            $siteNode = null;
        }
        return SiteResponse::from($site, $siteNode, $this->persistenceManager);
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
    ): SiteResponse|NotFoundResponse|UnprocessableContentResponse|ServerErrorResponse {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $primaryDomain = null;
        if ($patch->primaryDomainId !== null) {
            $primaryDomain = $this->domainRepository->findByIdentifier($patch->primaryDomainId->value);
            if (!$primaryDomain instanceof Model\Domain || $primaryDomain->getSite() !== $site || !$primaryDomain->getActive()) {
                return UnprocessableContentResponse::because(sprintf('The site has no active domain with the ID %s', $patch->primaryDomainId->value));
            }
        }
        $patch->applyTo($site);
        if ($primaryDomain !== null) {
            $site->setPrimaryDomain($primaryDomain);
        }
        $this->siteRepository->update($site);
        // null if the account may read no site node, or the content repository can't be built or isn't set up (also
        // Neos' migrations): sites and their domains are managed without it, e.g. before ./flow cr:setup
        try {
            $siteNode = $this->contentSubgraphs->findSiteNode($site, excludeDisabled: false);
        } catch (InvalidConfigurationException | DBALException) {
            $siteNode = null;
        } catch (\RuntimeException $exception) {
            // Neos' workspace metadata table is missing
            if ($exception->getCode() !== self::WORKSPACE_METADATA_MISSING) {
                $this->logger->error(sprintf('The site node of the site %s can\'t be read: %s', $site->getNodeName()->value, $exception->getMessage()), ['exception' => $exception]);
                return ServerErrorResponse::because(sprintf('The site node of the site %s can\'t be read', $site->getNodeName()->value));
            }
            $siteNode = null;
        }
        return SiteResponse::from($site, $siteNode, $this->persistenceManager);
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
        if ($query->matching($query->equals('hostname', $newDomain->hostname->value))->count() > 0) {
            return ConflictResponse::because(sprintf('There is a domain with the host name %s already', $newDomain->hostname->value));
        }
        $domain = new Model\Domain();
        $newDomain->applyTo($domain);
        $domain->setSite($site);
        // the inverse side, which Site::getPrimaryDomain() falls back to
        $site->getDomains()->add($domain);
        $this->domainRepository->add($domain);
        return DomainCreatedResponse::from($domain, $this->persistenceManager);
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains/{domainId}',
        method: 'GET',
        summary: 'Get a domain of a site',
        operationId: 'getDomain',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_READ],
        ],
    )]
    public function getDomain(Schema\SiteNodeName $siteNodeName, Schema\DomainId $domainId): DomainResponse|NotFoundResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $domain = $this->domainRepository->findByIdentifier($domainId->value);
        if (!$domain instanceof Model\Domain || $domain->getSite() !== $site) {
            return NotFoundResponse::because(sprintf('The site has no domain with the ID %s', $domainId->value));
        }
        return DomainResponse::from($domain, $this->persistenceManager);
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains/{domainId}',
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
        Schema\DomainId $domainId,
        #[RequestBody(description: 'The properties to change')] DomainUpdate $patch,
        ServerRequestInterface $request,
    ): DomainResponse|NotFoundResponse|ConflictResponse {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $domain = $this->domainRepository->findByIdentifier($domainId->value);
        if (!$domain instanceof Model\Domain || $domain->getSite() !== $site) {
            return NotFoundResponse::because(sprintf('The site has no domain with the ID %s', $domainId->value));
        }
        if ($patch->hostname !== null && $patch->hostname->value !== $domain->getHostname()) {
            // not findOneByHost(), which matches subdomains as well
            $query = $this->domainRepository->createQuery();
            if ($query->matching($query->equals('hostname', $patch->hostname->value))->count() > 0) {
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
        return DomainResponse::from($domain, $this->persistenceManager);
    }

    #[Operation(
        path: '/sites/{siteNodeName}/domains/{domainId}',
        method: 'DELETE',
        summary: 'Remove a domain from a site',
        description: 'If it was the primary domain, the site is linked with its first active domain.',
        operationId: 'deleteDomain',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_UPDATE],
        ],
    )]
    public function deleteDomain(Schema\SiteNodeName $siteNodeName, Schema\DomainId $domainId): ?NotFoundResponse
    {
        $site = $this->siteRepository->findOneByNodeName($siteNodeName->value);
        if ($site === null) {
            return NotFoundResponse::because(sprintf('There is no site with the node name %s', $siteNodeName->value));
        }
        $domain = $this->domainRepository->findByIdentifier($domainId->value);
        if (!$domain instanceof Model\Domain || $domain->getSite() !== $site) {
            return NotFoundResponse::because(sprintf('The site has no domain with the ID %s', $domainId->value));
        }
        if ($site->getPrimaryDomain(false) === $domain) {
            $site->setPrimaryDomain(null);
            $this->siteRepository->update($site);
        }
        $site->getDomains()->removeElement($domain);
        $this->domainRepository->remove($domain);
        return null;
    }
}
