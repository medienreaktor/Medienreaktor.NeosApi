<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\DataSources;

use Neos\Api\Endpoint\ContentRepositories;
use Neos\Api\Endpoint\DataSources\Response\DataSourceResponse;
use Neos\Api\Endpoint\DataSources\Response\DataSourceListingResponse;
use Neos\Api\Endpoint\Nodes;
use Neos\Api\Endpoint\Workspaces;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Parameter\Arguments;
use Neos\Api\Shared\Response\BadRequestResponse;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\ServerErrorResponse;
use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\SharedModel;
use Neos\ContentRepository\Core\SharedModel\Exception\WorkspaceDoesNotExist;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\ContentRepositoryRegistry\Exception\ContentRepositoryNotFoundException;
use Neos\ContentRepositoryRegistry\Exception\InvalidConfigurationException;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Neos\Domain;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Service\Controller\DataSourceController;
use Neos\Neos\Service\DataSource\DataSourceInterface;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\Parameter;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * The data sources: PHP code that provides data, e.g. the options of select boxes in the Neos UI's inspector
 *
 * They are the implementations of Neos' DataSourceInterface, the same ones Neos' own endpoint
 * (/neos/service/data-source) calls. They belong to no content repository, a node is only what one is called for
 */
final readonly class DataSources
{
    public function __construct(
        private ObjectManagerInterface $objectManager,
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private SiteRepository $siteRepository,
        private LoggerInterface $logger,
    ) {
    }

    #[Operation(
        path: '/datasources',
        method: 'GET',
        summary: 'List all data sources',
        description: 'The data sources of all packages, sorted by ID. A data source says nothing about itself but its ID, what it provides and which arguments it takes are up to it.',
        operationId: 'listDataSources',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::DATASOURCES_READ],
        ],
    )]
    public function list(): DataSourceListingResponse
    {
        return DataSourceListingResponse::from(Schema\DataSourceList::from(array_map('strval', array_keys(DataSourceController::getDataSources($this->objectManager)))));
    }

    #[Operation(
        path: '/datasources/{dataSourceId}',
        method: 'GET',
        summary: 'Get the data of a data source',
        description: 'Calls the data source with the arguments and, with nodeAggregateId, the node, and returns what it provides in data. The node is read as for getNode: contentRepositoryId defaults to the default site\'s (Neos.Neos.defaultSiteNodeName, else the first online site), workspaceName to live and dimensionSpacePoint to the content repository\'s only one, else the default site\'s default one. Without nodeAggregateId the data source is called without a node, and contentRepositoryId, workspaceName and dimensionSpacePoint are a 400. If the data source fails, it\'s a 500 whose details are in the log only.',
        operationId: 'getDataSourceData',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::DATASOURCES_READ],
        ],
    )]
    public function get(
        Schema\DataSourceId $dataSourceId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The arguments to call the data source with: arguments[name]=value, arrays as arguments[name][]=value. What the Neos UI sends from editorOptions.dataSourceAdditionalData')]
        ?Arguments $arguments = null,
        #[Parameter(in: 'query', description: 'The content repository of the node, the one of the default site if omitted. Only with nodeAggregateId')]
        ?ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId = null,
        #[Parameter(in: 'query', description: 'The aggregate id of the node to call the data source for, e.g. the one edited in the inspector. No node if omitted')]
        ?Nodes\Schema\NodeAggregateId $nodeAggregateId = null,
        #[Parameter(in: 'query', description: 'The workspace to read the node in, live if omitted. Only with nodeAggregateId')]
        ?Workspaces\Schema\WorkspaceName $workspaceName = null,
        #[Parameter(in: 'query', description: 'The dimension space point to read the node in, as JSON. If omitted, the default one of the content repository\'s default site, as for getNode. Only with nodeAggregateId')]
        ?Nodes\Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): DataSourceResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $className = DataSourceController::getDataSources($this->objectManager)[$dataSourceId->value] ?? null;
        if ($className === null) {
            return NotFoundResponse::because(sprintf('There is no data source %s', $dataSourceId->value));
        }
        if ($nodeAggregateId === null) {
            if ($contentRepositoryId !== null || $workspaceName !== null || $dimensionSpacePoint !== null) {
                return BadRequestResponse::because('contentRepositoryId, workspaceName and dimensionSpacePoint are where to read the node, give nodeAggregateId as well');
            }
            $node = null;
        } else {
            // the parameters' syntax first, a 400 before anything is looked up
            try {
                $point = $dimensionSpacePoint?->toDimensionSpacePoint();
            } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
                return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
            }
            try {
                $site = $this->siteRepository->findDefault();
            } catch (Domain\Exception) {
                // a configured default site that is missing or offline
                $site = null;
            }
            $id = $contentRepositoryId?->toContentRepositoryId() ?? $site?->getConfiguration()->contentRepositoryId;
            if ($id === null) {
                return NotFoundResponse::because('There is no default site to read the node in, give contentRepositoryId');
            }
            try {
                $contentRepository = $this->contentRepositoryRegistry->get($id);
            } catch (ContentRepositoryNotFoundException) {
                return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $id->value));
            } catch (InvalidConfigurationException) {
                return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $id->value));
            }
            $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
            if ($point === null && count($points) === 1) {
                $point = array_values($points->points)[0];
            } elseif ($point === null) {
                if ($site === null || !$site->getConfiguration()->contentRepositoryId->equals($contentRepository->id)) {
                    return BadRequestResponse::because(sprintf('The content repository %s has several dimension space points and the default site isn\'t in it, give dimensionSpacePoint', $id->value));
                }
                $point = $site->getConfiguration()->defaultDimensionSpacePoint;
            }
            if (!$points->contains($point)) {
                return BadRequestResponse::because(sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $id->value));
            }
            $workspace = $workspaceName?->toWorkspaceName() ?? SharedModel\Workspace\WorkspaceName::forLive();
            try {
                $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
            } catch (WorkspaceDoesNotExist | AccessDenied) {
                // the same 404 for a workspace the account may not read, so workspaces can't be probed
                return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $id->value));
            }
            $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
            if ($node === null) {
                return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
            }
        }
        // the parameter only validates the arguments, see Arguments
        /** @var DataSourceInterface $dataSource */
        $dataSource = $this->objectManager->get($className);
        try {
            return DataSourceResponse::from($dataSource->getData($node, Arguments::values($request)));
        } catch (\Throwable $throwable) {
            $this->logger->error(sprintf('The data source %s failed: %s', $dataSourceId->value, $throwable->getMessage()), ['exception' => $throwable]);
            return ServerErrorResponse::because(sprintf('The data source %s failed', $dataSourceId->value));
        }
    }
}
