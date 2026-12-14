<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes;

use Behat\Transliterator\Transliterator;
use Neos\Api\Endpoint\ContentRepositories;
use Neos\Api\Endpoint\Nodes\Domain\InvalidPropertyValue;
use Neos\Api\Endpoint\Nodes\Domain\NodeMoveCommand;
use Neos\Api\Endpoint\Nodes\Domain\NodeQuery;
use Neos\Api\Endpoint\Nodes\Domain\NodeRestoration;
use Neos\Api\Endpoint\Nodes\Domain\NodeVariation;
use Neos\Api\Endpoint\Nodes\Domain\PropertyValues;
use Neos\Api\Endpoint\Nodes\Parameter\NodeAggregateIds;
use Neos\Api\Endpoint\Nodes\Parameter\NodeTypeCriteria;
use Neos\Api\Endpoint\Nodes\Parameter\PropertyCriteria;
use Neos\Api\Endpoint\Nodes\Parameter\ReferenceName;
use Neos\Api\Endpoint\Nodes\Parameter\SearchTerm;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeCopy;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeCreate;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeMove;
use Neos\Api\Endpoint\Nodes\RequestBody\NodePropertiesUpdate;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeReferencesUpdate;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeTypeChange;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeUriPathSegmentGenerate;
use Neos\Api\Endpoint\Nodes\RequestBody\NodeVariantCreate;
use Neos\Api\Endpoint\Nodes\Response\NodeCreatedResponse;
use Neos\Api\Endpoint\Nodes\Response\NodeListingResponse;
use Neos\Api\Endpoint\Nodes\Response\NodeReferenceListingResponse;
use Neos\Api\Endpoint\Nodes\Response\NodeVariantListingResponse;
use Neos\Api\Endpoint\Workspaces;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Parameter\Limit;
use Neos\Api\Shared\Parameter\Offset;
use Neos\Api\Shared\Parameter\Sort;
use Neos\Api\Shared\Response\BadRequestResponse;
use Neos\Api\Shared\Response\ConflictResponse;
use Neos\Api\Shared\Response\ForbiddenResponse;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\ServerErrorResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\NodeCreation\Command\CreateNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\NodeCreation\Dto\NodeAggregateIdsByNodePaths;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Command\SetNodeReferences;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Command\ChangeNodeAggregateType;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Dto\NodeAggregateTypeChangeChildConstraintConflictResolutionMarkWithTagStrategy;
use Neos\ContentRepository\Core\Feature\NodeVariation\Exception\DimensionSpacePointIsAlreadyOccupied;
use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Command\TagSubtree;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Command\UntagSubtree;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Exception\SubtreeIsAlreadyTagged;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Exception\SubtreeIsNotTagged;
use Neos\ContentRepository\Core\NodeType;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\PropertyValue\PropertyValueCriteriaParser;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel;
use Neos\ContentRepository\Core\SharedModel\Exception\DimensionSpacePointIsNotYetOccupied;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateCurrentlyDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateCurrentlyExists;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateDoesCurrentlyNotCoverDimensionSpacePointSet;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsDescendant;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsNoChild;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsNoSibling;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsRoot;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsTethered;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateIsUntethered;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeConstraintException;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeNameIsAlreadyCovered;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeTypeIsAbstract;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeTypeIsOfTypeRoot;
use Neos\ContentRepository\Core\SharedModel\Exception\PropertyCannotBeSet;
use Neos\ContentRepository\Core\SharedModel\Exception\ReferenceCannotBeSet;
use Neos\ContentRepository\Core\SharedModel\Exception\WorkspaceDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\ContentRepositoryRegistry\Exception\ContentRepositoryNotFoundException;
use Neos\ContentRepositoryRegistry\Exception\InvalidConfigurationException;
use Neos\Flow\I18n\Exception\InvalidLocaleIdentifierException;
use Neos\Flow\I18n\Locale;
use Neos\Flow\Security;
use Neos\Neos\Domain\Exception\TetheredNodesCannotBePartiallyCopied;
use Neos\Neos\Domain\Service\NodeDuplication\NodeAggregateIdMapping;
use Neos\Neos\Domain\Service\NodeDuplicationService;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Neos\Neos\Security\Authorization\ContentRepositoryAuthorizationService;
use Neos\Neos\Service\TransliterationService;
use Neos\Neos\Utility\NodeUriPathSegmentGenerator;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\Parameter;
use Neos\OpenApi\Attributes\RequestBody;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The nodes of the content repositories, read directly, without Fusion
 */
final readonly class Nodes
{
    public function __construct(
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private Security\Context $securityContext,
        private ContentRepositoryAuthorizationService $contentRepositoryAuthorizationService,
        private PropertyValues $propertyValues,
        private TransliterationService $transliterationService,
        private NodeUriPathSegmentGenerator $nodeUriPathSegmentGenerator,
        private NodeVariation $nodeVariation,
        private NodeRestoration $nodeRestoration,
        private NodeMoveCommand $nodeMoveCommand,
        private NodeDuplicationService $nodeDuplicationService,
    ) {
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes',
        method: 'GET',
        summary: 'List nodes',
        description: 'A page of the nodes in the workspace and dimension space point: all of them, below the root node Neos.Neos:Sites (the sites\' nodes included), by level, then position unless sorted. filterByNodeType, filterByProperty and search narrow them down, sort takes properties.<name> and timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified. offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others. hasChildrenOfNodeType and includeRemoved work as in getNode, for each node. Hidden nodes are visible as in getNode. With filterByNodeAggregateId the nodes with these ids instead, in their order, all on one page unless limit is given, e.g. to read the labels of several nodes in one request: ids of nodes the workspace and dimension space point don\'t have, or the account may not read, are left out (no 404), filterByNodeType applies, filterByProperty, search and sort can\'t be combined with it. The nodes below a node, its references and back references are listed by their own operations (listNodeChildren, listNodeDescendants, listNodeReferences, listNodeBackReferences).',
        operationId: 'listNodes',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function list(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to read the nodes in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only nodes of these node types or ones inheriting from them, comma-separated, a ! in front excludes a type and the ones inheriting from it. Unknown node types are a 400')]
        ?NodeTypeCriteria $filterByNodeType = null,
        #[Parameter(in: 'query', description: 'Only nodes whose properties match, in the content repository\'s syntax, e.g. title *= \'Neos\' AND NOT (hideInMenu = true)')]
        ?PropertyCriteria $filterByProperty = null,
        #[Parameter(in: 'query', description: 'The nodes with these aggregate ids, comma-separated, at most 100, in their order (all on one page unless limit is given), the ones not found or not readable left out. Not with filterByProperty, search or sort')]
        ?NodeAggregateIds $filterByNodeAggregateId = null,
        #[Parameter(in: 'query', description: 'Only nodes with a property containing this text')]
        ?SearchTerm $search = null,
        #[Parameter(in: 'query', description: 'The fields to sort by, comma-separated, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified')]
        ?Sort $sort = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted (with filterByNodeAggregateId as many as it has), 100 at most')]
        ?Limit $limit = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), as getNode, false if omitted')]
        bool $includeRemoved = false,
    ): NodeListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $offset ??= Offset::none();
        // all the nodes asked for by their ids on one page, unless a limit says otherwise
        $limit ??= $filterByNodeAggregateId !== null ? Limit::fromInteger(count($filterByNodeAggregateId->toNodeAggregateIds())) : Limit::default();
        $combinedWithIds = array_keys(array_filter(['filterByProperty' => $filterByProperty, 'search' => $search, 'sort' => $sort]));
        if ($filterByNodeAggregateId !== null && $combinedWithIds !== []) {
            return BadRequestResponse::because(sprintf('filterByNodeAggregateId can\'t be combined with %s', implode(', ', $combinedWithIds)));
        }
        $unsupportedSortFields = NodeQuery::unsupportedSortFields($sort);
        if ($unsupportedSortFields !== []) {
            return BadRequestResponse::because(sprintf('Can\'t sort by %s, only by properties.<name> and %s', implode(', ', $unsupportedSortFields), implode(', ', array_keys(NodeQuery::SORT_TIMESTAMPS))));
        }
        try {
            $propertyValue = $filterByProperty !== null ? PropertyValueCriteriaParser::parse($filterByProperty->value) : null;
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('filterByProperty is invalid: %s', $exception->getMessage()));
        }
        try {
            $nodeTypes = $filterByNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            // e.g. an empty node type name in "!" or "Neos.Neos:Document,"
            return BadRequestResponse::because(sprintf('filterByNodeType is invalid: %s', $exception->getMessage()));
        }
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $nodeTypeManager = $contentRepository->getNodeTypeManager();
        $unknownNodeTypes = $nodeTypes !== null ? NodeQuery::unknownNodeTypes($nodeTypes, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s', implode(', ', $unknownNodeTypes)));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $query = NodeQuery::create($nodeTypes, $propertyValue, $search, $sort, $offset, $limit);
        if ($filterByNodeAggregateId !== null) {
            [$nodes, $total] = $query->findByNodeAggregateIds($filterByNodeAggregateId, $subgraph, $nodeTypeManager);
            return NodeListingResponse::from($nodes, $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
        }
        // the whole workspace: all nodes below the root of the sites
        $sitesNode = $subgraph->findRootNodeByType(NodeTypeNameFactory::forSites());
        if ($sitesNode === null) {
            return NotFoundResponse::because(sprintf('There is no root node %s in the workspace %s', NodeTypeNameFactory::NAME_SITES, $workspace->value));
        }
        $filter = $query->descendantNodesFilter();
        $total = $subgraph->countDescendantNodes($sitesNode->aggregateId, ContentGraph\Filter\CountDescendantNodesFilter::fromFindDescendantNodesFilter($filter));
        return NodeListingResponse::from($subgraph->findDescendantNodes($sitesNode->aggregateId, $filter), $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes',
        method: 'POST',
        summary: 'Create a node',
        description: 'Creates a node of the node type below the parent in the workspace, with the dimension space point as its origin (CreateNodeAggregateWithNode): before the succeeding sibling, else as the parent\'s last child, with the given aggregate id, else a new one. The properties are set as for updateNodeProperties, over the node type\'s defaults, a document without uriPathSegment gets one from its title as in the Neos backend. The references are set as for updateNodeReferences right after the node is created: if they can\'t be (e.g. an unknown target), it\'s a 422 and the node stays without them. Tethered child nodes (e.g. a page\'s main collection) are created with it, with the ids of tetheredDescendantNodeAggregateIds by node path, else new ones: a client that knows them in advance can create content in them right away. A path the node type has no tethered descendant at, or an id given twice or the node\'s own, is a 422. An unknown, abstract or root node type, one the parent doesn\'t allow below it, a sibling that isn\'t a child of the parent or properties that can\'t be written are a 422, an aggregate id that is taken a 409. Whether the account may create the node there is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the new node as getNode returns it.',
        operationId: 'createNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_CREATE],
        ],
    )]
    public function create(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        #[RequestBody(description: 'The node')] NodeCreate $newNode,
        #[Parameter(in: 'query', description: 'The dimension space point to create the node in, its origin, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): NodeCreatedResponse|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $parent = $subgraph->findNodeById($newNode->parentNodeAggregateId->toNodeAggregateId());
        if ($parent === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $newNode->parentNodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        // the content repository doesn't check it, the projection would take the position below the sibling's parent
        if ($newNode->succeedingSiblingNodeAggregateId !== null && $subgraph->findParentNode($newNode->succeedingSiblingNodeAggregateId->toNodeAggregateId())?->aggregateId->equals($parent->aggregateId) !== true) {
            return UnprocessableContentResponse::because(sprintf('The node %s has no child node %s to create the node before', $parent->aggregateId->value, $newNode->succeedingSiblingNodeAggregateId->value));
        }
        $nodeTypeName = NodeType\NodeTypeName::fromString($newNode->nodeType->value);
        $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($nodeTypeName);
        if ($nodeType === null) {
            return UnprocessableContentResponse::because(sprintf('There is no node type %s', $nodeTypeName->value));
        }
        $values = $newNode->properties;
        if ($nodeType->isOfType(NodeTypeNameFactory::NAME_DOCUMENT) && $nodeType->hasProperty('uriPathSegment') && !isset($values['uriPathSegment'])) {
            // as Neos UI's UriPathSegmentNodeCreationHandlerFactory: the title transliterated in the language of the
            // node's origin, else <node type suffix>-<random number>, also for a title with nothing to transliterate
            $title = is_string($values['title'] ?? null) ? $values['title'] : '';
            try {
                $language = isset($point->coordinates['language']) ? (new Locale($point->coordinates['language']))->getLanguage() : null;
            } catch (InvalidLocaleIdentifierException) {
                $language = null;
            }
            $uriPathSegment = $title !== '' ? Transliterator::urlize($this->transliterationService->transliterate($title, $language)) : '';
            $values['uriPathSegment'] = $uriPathSegment !== '' ? $uriPathSegment : Transliterator::urlize(sprintf('%s-%03d', explode(':', $nodeTypeName->value)[1] ?? '', random_int(0, 999)));
        }
        try {
            $propertyValues = $this->propertyValues->toWrite($nodeType, $values);
            $referencesToWrite = $this->propertyValues->referencesToWrite($nodeType, $newNode->references);
        } catch (InvalidPropertyValue $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        $nodeAggregateId = $newNode->nodeAggregateId?->toNodeAggregateId() ?? SharedModel\Node\NodeAggregateId::create();
        try {
            $tetheredIds = NodeAggregateIdsByNodePaths::fromArray($newNode->tetheredDescendantNodeAggregateIds);
        } catch (\InvalidArgumentException $exception) {
            return UnprocessableContentResponse::because(sprintf('The tetheredDescendantNodeAggregateIds are invalid: %s', $exception->getMessage()));
        }
        // the content repository checks neither the paths nor whether the ids differ
        $unknownPaths = array_diff(array_keys($tetheredIds->getNodeAggregateIds()), array_keys(NodeAggregateIdsByNodePaths::createForNodeType($nodeTypeName, $contentRepository->getNodeTypeManager())->getNodeAggregateIds()));
        if ($unknownPaths !== []) {
            return UnprocessableContentResponse::because(sprintf('The node type %s has no tethered descendant at %s (tetheredDescendantNodeAggregateIds)', $nodeTypeName->value, implode(', ', $unknownPaths)));
        }
        $tetheredIdValues = array_map(static fn (SharedModel\Node\NodeAggregateId $id) => $id->value, array_values($tetheredIds->getNodeAggregateIds()));
        if (count(array_unique($tetheredIdValues)) !== count($tetheredIdValues) || in_array($nodeAggregateId->value, $tetheredIdValues, true)) {
            return UnprocessableContentResponse::because('The tetheredDescendantNodeAggregateIds must differ from each other and from the node\'s nodeAggregateId');
        }
        $origin = OriginDimensionSpacePoint::fromDimensionSpacePoint($point);
        try {
            $contentRepository->handle(CreateNodeAggregateWithNode::create(
                $workspace,
                $nodeAggregateId,
                $nodeTypeName,
                $origin,
                $parent->aggregateId,
                $newNode->succeedingSiblingNodeAggregateId?->toNodeAggregateId(),
                $propertyValues,
            )->withTetheredDescendantNodeAggregateIds($tetheredIds));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not create a node below the node %s in the workspace %s', $parent->aggregateId->value, $workspace->value));
        } catch (NodeAggregateCurrentlyExists) {
            return ConflictResponse::because($tetheredIds->isEmpty()
                ? sprintf('There is a node with the aggregate id %s already', $nodeAggregateId->value)
                : sprintf('There is a node with the aggregate id %s or one of the tetheredDescendantNodeAggregateIds already', $nodeAggregateId->value));
        } catch (NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint) {
            return ConflictResponse::because(sprintf('The node %s isn\'t in the dimension space point %s', $parent->aggregateId->value, $point->toJson()));
        } catch (NodeTypeIsAbstract | NodeTypeIsOfTypeRoot | NodeConstraintException | PropertyCannotBeSet $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        // CreateNodeAggregateWithNode takes references as well, but doesn't check them (targets, constraints), SetNodeReferences does
        if ($newNode->references !== []) {
            $failed = null;
            try {
                $contentRepository->handle(SetNodeReferences::create($workspace, $nodeAggregateId, $origin, $referencesToWrite));
            } catch (AccessDenied) {
                $failed = sprintf('You may not create a node below the node %s in the workspace %s', $parent->aggregateId->value, $workspace->value);
            } catch (ReferenceCannotBeSet | NodeAggregateCurrentlyDoesNotExist | NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint | NodeAggregateIsRoot $exception) {
                $failed = $exception->getMessage();
            }
            if ($failed !== null) {
                return UnprocessableContentResponse::because(sprintf('The node %s was created without its references, which can\'t be set: %s', $nodeAggregateId->value, $failed));
            }
        }
        $created = $subgraph->findNodeById($nodeAggregateId);
        return $created !== null
            ? NodeCreatedResponse::node(Schema\Node::from($created))
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}',
        method: 'GET',
        summary: 'Get a node',
        description: 'A node in the workspace and dimension space point with its properties and whether it has child nodes (of the node types of hasChildrenOfNodeType), e.g. for a tree. What is related to it has operations of its own: listNodeChildren, listNodeDescendants, listNodeAncestors, listNodeReferences, listNodeBackReferences, listNodeVariants. Hidden nodes are visible to accounts that may see them in every workspace, live included, as in the Neos backend; isHidden tells them apart. Deleted nodes (soft removed, tagged removed, until the deletion is published and the grace period is over) are only found with includeRemoved, e.g. for a trash; their tags or inheritedTags contain removed. The account\'s node privileges apply as always.',
        operationId: 'getNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function get(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[Parameter(in: 'query', description: 'The dimension space point to read the node in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType of listNodes. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), e.g. for a trash, false if omitted')]
        bool $includeRemoved = false,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $contentRepository->getNodeTypeManager()) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        return Schema\Node::from($node, $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/children',
        method: 'GET',
        summary: 'List the child nodes of a node',
        description: 'A page of the direct child nodes of the node in the workspace and dimension space point, in their order unless sorted, e.g. for a tree. filterByNodeType, filterByProperty and search narrow them down, sort takes properties.<name> and timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified. offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others. hasChildrenOfNodeType and includeRemoved work as in getNode, for each node. Hidden nodes are visible as in getNode.',
        operationId: 'listNodeChildren',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function listChildren(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to read the nodes in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types or ones inheriting from them, comma-separated, a ! in front excludes a type and the ones inheriting from it. Unknown node types are a 400')]
        ?NodeTypeCriteria $filterByNodeType = null,
        #[Parameter(in: 'query', description: 'Only child nodes whose properties match, in the content repository\'s syntax, e.g. title *= \'Neos\' AND NOT (hideInMenu = true)')]
        ?PropertyCriteria $filterByProperty = null,
        #[Parameter(in: 'query', description: 'Only child nodes with a property containing this text')]
        ?SearchTerm $search = null,
        #[Parameter(in: 'query', description: 'The fields to sort by, comma-separated, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified')]
        ?Sort $sort = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted, 100 at most')]
        ?Limit $limit = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), as getNode, false if omitted')]
        bool $includeRemoved = false,
    ): NodeListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $offset ??= Offset::none();
        $limit ??= Limit::default();
        $unsupportedSortFields = NodeQuery::unsupportedSortFields($sort);
        if ($unsupportedSortFields !== []) {
            return BadRequestResponse::because(sprintf('Can\'t sort by %s, only by properties.<name> and %s', implode(', ', $unsupportedSortFields), implode(', ', array_keys(NodeQuery::SORT_TIMESTAMPS))));
        }
        try {
            $propertyValue = $filterByProperty !== null ? PropertyValueCriteriaParser::parse($filterByProperty->value) : null;
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('filterByProperty is invalid: %s', $exception->getMessage()));
        }
        try {
            $nodeTypes = $filterByNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            // e.g. an empty node type name in "!" or "Neos.Neos:Document,"
            return BadRequestResponse::because(sprintf('filterByNodeType is invalid: %s', $exception->getMessage()));
        }
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $nodeTypeManager = $contentRepository->getNodeTypeManager();
        $unknownNodeTypes = $nodeTypes !== null ? NodeQuery::unknownNodeTypes($nodeTypes, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s', implode(', ', $unknownNodeTypes)));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
        }
        $query = NodeQuery::create($nodeTypes, $propertyValue, $search, $sort, $offset, $limit);
        $filter = $query->childNodesFilter();
        $total = $subgraph->countChildNodes($node->aggregateId, ContentGraph\Filter\CountChildNodesFilter::fromFindChildNodesFilter($filter));
        return NodeListingResponse::from($subgraph->findChildNodes($node->aggregateId, $filter), $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/descendants',
        method: 'GET',
        summary: 'List the descendant nodes of a node',
        description: 'A page of all nodes below the node in the workspace and dimension space point, by level, then position (the second child of one node after the first child of another) unless sorted, then by level and position. filterByNodeType, filterByProperty and search narrow them down, sort takes properties.<name> and timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified. offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others. hasChildrenOfNodeType and includeRemoved work as in getNode, for each node. Hidden nodes are visible as in getNode.',
        operationId: 'listNodeDescendants',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function listDescendants(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to read the nodes in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only descendant nodes of these node types or ones inheriting from them, comma-separated, a ! in front excludes a type and the ones inheriting from it. Unknown node types are a 400')]
        ?NodeTypeCriteria $filterByNodeType = null,
        #[Parameter(in: 'query', description: 'Only descendant nodes whose properties match, in the content repository\'s syntax, e.g. title *= \'Neos\' AND NOT (hideInMenu = true)')]
        ?PropertyCriteria $filterByProperty = null,
        #[Parameter(in: 'query', description: 'Only descendant nodes with a property containing this text')]
        ?SearchTerm $search = null,
        #[Parameter(in: 'query', description: 'The fields to sort by, comma-separated, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified')]
        ?Sort $sort = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted, 100 at most')]
        ?Limit $limit = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), as getNode, false if omitted')]
        bool $includeRemoved = false,
    ): NodeListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $offset ??= Offset::none();
        $limit ??= Limit::default();
        $unsupportedSortFields = NodeQuery::unsupportedSortFields($sort);
        if ($unsupportedSortFields !== []) {
            return BadRequestResponse::because(sprintf('Can\'t sort by %s, only by properties.<name> and %s', implode(', ', $unsupportedSortFields), implode(', ', array_keys(NodeQuery::SORT_TIMESTAMPS))));
        }
        try {
            $propertyValue = $filterByProperty !== null ? PropertyValueCriteriaParser::parse($filterByProperty->value) : null;
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('filterByProperty is invalid: %s', $exception->getMessage()));
        }
        try {
            $nodeTypes = $filterByNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            // e.g. an empty node type name in "!" or "Neos.Neos:Document,"
            return BadRequestResponse::because(sprintf('filterByNodeType is invalid: %s', $exception->getMessage()));
        }
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $nodeTypeManager = $contentRepository->getNodeTypeManager();
        $unknownNodeTypes = $nodeTypes !== null ? NodeQuery::unknownNodeTypes($nodeTypes, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s', implode(', ', $unknownNodeTypes)));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
        }
        $query = NodeQuery::create($nodeTypes, $propertyValue, $search, $sort, $offset, $limit);
        $filter = $query->descendantNodesFilter();
        $total = $subgraph->countDescendantNodes($node->aggregateId, ContentGraph\Filter\CountDescendantNodesFilter::fromFindDescendantNodesFilter($filter));
        return NodeListingResponse::from($subgraph->findDescendantNodes($node->aggregateId, $filter), $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/ancestors',
        method: 'GET',
        summary: 'List the ancestor nodes of a node',
        description: 'A page of the nodes above the node in the workspace and dimension space point up to its site node, nearest first (the parent first, the content repository\'s root left out), e.g. for a breadcrumb: the labels of the documents among them, reversed. filterByNodeType narrows them down, offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others. hasChildrenOfNodeType and includeRemoved work as in getNode, for each node.',
        operationId: 'listNodeAncestors',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function listAncestors(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to read the nodes in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only ancestor nodes of these node types or ones inheriting from them, comma-separated, a ! in front excludes a type and the ones inheriting from it. Unknown node types are a 400')]
        ?NodeTypeCriteria $filterByNodeType = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted, 100 at most')]
        ?Limit $limit = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), as getNode, false if omitted')]
        bool $includeRemoved = false,
    ): NodeListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $offset ??= Offset::none();
        $limit ??= Limit::default();
        try {
            $nodeTypes = $filterByNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            // e.g. an empty node type name in "!" or "Neos.Neos:Document,"
            return BadRequestResponse::because(sprintf('filterByNodeType is invalid: %s', $exception->getMessage()));
        }
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $nodeTypeManager = $contentRepository->getNodeTypeManager();
        $unknownNodeTypes = $nodeTypes !== null ? NodeQuery::unknownNodeTypes($nodeTypes, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s', implode(', ', $unknownNodeTypes)));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
        }
        $query = NodeQuery::create($nodeTypes, null, null, null, $offset, $limit);
        $ancestors = array_values(array_filter(
            iterator_to_array($subgraph->findAncestorNodes($node->aggregateId, $query->ancestorNodesFilter()), false),
            static fn (ContentGraph\Node $ancestor) => !$ancestor->classification->isRoot(),
        ));
        $total = count($ancestors);
        return NodeListingResponse::from($query->page($ancestors), $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/references',
        method: 'GET',
        summary: 'List the references of a node',
        description: 'A page of the references of the node in the workspace and dimension space point: each referenced node with the name and the properties of its reference, by name, then in their order unless sorted. filterByName lists the ones of that name only. filterByNodeType, filterByProperty and search narrow down the nodes, sort sorts by them: properties.<name> and timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified. offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others. hasChildrenOfNodeType and includeRemoved work as in getNode, for each node. Only the nodes the account may read are listed.',
        operationId: 'listNodeReferences',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function listReferences(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to read the nodes in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only the references of this name')]
        ?ReferenceName $filterByName = null,
        #[Parameter(in: 'query', description: 'Only referenced nodes of these node types or ones inheriting from them, comma-separated, a ! in front excludes a type and the ones inheriting from it. Unknown node types are a 400')]
        ?NodeTypeCriteria $filterByNodeType = null,
        #[Parameter(in: 'query', description: 'Only referenced nodes whose properties match, in the content repository\'s syntax, e.g. title *= \'Neos\' AND NOT (hideInMenu = true)')]
        ?PropertyCriteria $filterByProperty = null,
        #[Parameter(in: 'query', description: 'Only referenced nodes with a property containing this text')]
        ?SearchTerm $search = null,
        #[Parameter(in: 'query', description: 'The fields to sort by, comma-separated, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified')]
        ?Sort $sort = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted, 100 at most')]
        ?Limit $limit = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), as getNode, false if omitted')]
        bool $includeRemoved = false,
    ): NodeReferenceListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $offset ??= Offset::none();
        $limit ??= Limit::default();
        $unsupportedSortFields = NodeQuery::unsupportedSortFields($sort);
        if ($unsupportedSortFields !== []) {
            return BadRequestResponse::because(sprintf('Can\'t sort by %s, only by properties.<name> and %s', implode(', ', $unsupportedSortFields), implode(', ', array_keys(NodeQuery::SORT_TIMESTAMPS))));
        }
        try {
            $propertyValue = $filterByProperty !== null ? PropertyValueCriteriaParser::parse($filterByProperty->value) : null;
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('filterByProperty is invalid: %s', $exception->getMessage()));
        }
        try {
            $nodeTypes = $filterByNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            // e.g. an empty node type name in "!" or "Neos.Neos:Document,"
            return BadRequestResponse::because(sprintf('filterByNodeType is invalid: %s', $exception->getMessage()));
        }
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $nodeTypeManager = $contentRepository->getNodeTypeManager();
        $unknownNodeTypes = $nodeTypes !== null ? NodeQuery::unknownNodeTypes($nodeTypes, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s', implode(', ', $unknownNodeTypes)));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
        }
        $query = NodeQuery::create($nodeTypes, $propertyValue, $search, $sort, $offset, $limit);
        $filter = $query->referencesFilter($filterByName);
        $total = $subgraph->countReferences($node->aggregateId, ContentGraph\Filter\CountReferencesFilter::fromFindReferencesFilter($filter));
        return NodeReferenceListingResponse::from($subgraph->findReferences($node->aggregateId, $filter), $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/backreferences',
        method: 'GET',
        summary: 'List the back references of a node',
        description: 'A page of the back references of the node in the workspace and dimension space point: the nodes that reference it, a node once per reference, each with the name and the properties of the reference, by name unless sorted. filterByName lists the ones of that name only. filterByNodeType, filterByProperty and search narrow down the nodes, sort sorts by them: properties.<name> and timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified. offset and limit (25 by default, 100 at most) choose the page, meta.total and links tell about the others. hasChildrenOfNodeType and includeRemoved work as in getNode, for each node. Only the nodes the account may read are listed.',
        operationId: 'listNodeBackReferences',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function listBackReferences(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to read the nodes in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'Only the references of this name')]
        ?ReferenceName $filterByName = null,
        #[Parameter(in: 'query', description: 'Only referencing nodes of these node types or ones inheriting from them, comma-separated, a ! in front excludes a type and the ones inheriting from it. Unknown node types are a 400')]
        ?NodeTypeCriteria $filterByNodeType = null,
        #[Parameter(in: 'query', description: 'Only referencing nodes whose properties match, in the content repository\'s syntax, e.g. title *= \'Neos\' AND NOT (hideInMenu = true)')]
        ?PropertyCriteria $filterByProperty = null,
        #[Parameter(in: 'query', description: 'Only referencing nodes with a property containing this text')]
        ?SearchTerm $search = null,
        #[Parameter(in: 'query', description: 'The fields to sort by, comma-separated, each ascending unless prefixed with -: properties.<name>, timestamps.created, timestamps.lastModified, timestamps.originalCreated, timestamps.originalLastModified')]
        ?Sort $sort = null,
        #[Parameter(in: 'query', description: 'How many items to skip, 0 if omitted')]
        ?Offset $offset = null,
        #[Parameter(in: 'query', description: 'How many items at most, 25 if omitted, 100 at most')]
        ?Limit $limit = null,
        #[Parameter(in: 'query', description: 'Only child nodes of these node types count for hasChildren, comma-separated, a ! in front excludes a type, as filterByNodeType. All if omitted. Unknown node types are a 400')]
        ?NodeTypeCriteria $hasChildrenOfNodeType = null,
        #[Parameter(in: 'query', description: 'Find deleted nodes as well (soft removed, tagged removed), as getNode, false if omitted')]
        bool $includeRemoved = false,
    ): NodeReferenceListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        $offset ??= Offset::none();
        $limit ??= Limit::default();
        $unsupportedSortFields = NodeQuery::unsupportedSortFields($sort);
        if ($unsupportedSortFields !== []) {
            return BadRequestResponse::because(sprintf('Can\'t sort by %s, only by properties.<name> and %s', implode(', ', $unsupportedSortFields), implode(', ', array_keys(NodeQuery::SORT_TIMESTAMPS))));
        }
        try {
            $propertyValue = $filterByProperty !== null ? PropertyValueCriteriaParser::parse($filterByProperty->value) : null;
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('filterByProperty is invalid: %s', $exception->getMessage()));
        }
        try {
            $nodeTypes = $filterByNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            // e.g. an empty node type name in "!" or "Neos.Neos:Document,"
            return BadRequestResponse::because(sprintf('filterByNodeType is invalid: %s', $exception->getMessage()));
        }
        try {
            $hasChildrenOf = $hasChildrenOfNodeType?->toNodeTypeCriteria();
        } catch (\InvalidArgumentException $exception) {
            return BadRequestResponse::because(sprintf('hasChildrenOfNodeType is invalid: %s', $exception->getMessage()));
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $nodeTypeManager = $contentRepository->getNodeTypeManager();
        $unknownNodeTypes = $nodeTypes !== null ? NodeQuery::unknownNodeTypes($nodeTypes, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s', implode(', ', $unknownNodeTypes)));
        }
        $unknownNodeTypes = $hasChildrenOf !== null ? NodeQuery::unknownNodeTypes($hasChildrenOf, $nodeTypeManager) : [];
        if ($unknownNodeTypes !== []) {
            return BadRequestResponse::because(sprintf('There is no node type %s (hasChildrenOfNodeType)', implode(', ', $unknownNodeTypes)));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        if ($includeRemoved) {
            // soft removed nodes as well, Neos never shows them: the account's node privileges still apply
            $subgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($point, VisibilityConstraints::excludeSubtreeTags($subgraph->getVisibilityConstraints()->excludedSubtreeTags->without(NeosSubtreeTag::removed())));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $workspace->value, $point->toJson()));
        }
        $query = NodeQuery::create($nodeTypes, $propertyValue, $search, $sort, $offset, $limit);
        $filter = $query->backReferencesFilter($filterByName);
        $total = $subgraph->countBackReferences($node->aggregateId, ContentGraph\Filter\CountBackReferencesFilter::fromFindBackReferencesFilter($filter));
        return NodeReferenceListingResponse::from($subgraph->findBackReferences($node->aggregateId, $filter), $total, ListingLinks::for($request, $offset, $limit, $total), $hasChildrenOf);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/properties',
        method: 'PATCH',
        summary: 'Change the properties of a node',
        description: 'Sets the given properties of the node in the workspace and dimension space point (SetNodeProperties) and leaves the others as they are, null unsets one. The body is the properties by name, the response the node as getNode returns it. Properties the node type doesn\'t declare or values that don\'t fit their type are a 422. A node shown with the content of another dimension space point (isShineThrough) is a 409: create a variant in this one first. Whether the account may change the node in the workspace is up to its workspace roles and node privileges (else a 403), as in the Neos backend.',
        operationId: 'updateNodeProperties',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function updateProperties(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'The properties to change by name')] NodePropertiesUpdate $properties,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to change the node in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($node->nodeTypeName);
        if ($nodeType === null) {
            return UnprocessableContentResponse::because(sprintf('The node type %s of the node doesn\'t exist anymore', $node->nodeTypeName->value));
        }
        // NodePropertiesUpdate only validated the body, a map schematic can't build
        /** @var array<string, mixed> $values */
        $values = json_decode((string)$request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        try {
            $propertyValues = $this->propertyValues->toWrite($nodeType, $values);
        } catch (InvalidPropertyValue $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        // the content repository rejects a command without changes
        if ($values !== []) {
                try {
                    // in the requested point, not the node's origin: the content repository decides whether it may be changed there
                    $contentRepository->handle(SetNodeProperties::create($workspace, $node->aggregateId, OriginDimensionSpacePoint::fromDimensionSpacePoint($point), $propertyValues));
                } catch (AccessDenied) {
                    return ForbiddenResponse::because(sprintf('You may not change the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
                } catch (DimensionSpacePointIsNotYetOccupied) {
                    // the node only shines through in the requested point, Neos' UI creates the variant silently
                    return ConflictResponse::because(sprintf('The node is shown in the dimension space point %s with the content of %s, create a variant in %1$s first', $point->toJson(), $node->originDimensionSpacePoint->toJson()));
                } catch (PropertyCannotBeSet $exception) {
                    // PropertyValues checks the same, in case they disagree
                    return UnprocessableContentResponse::because($exception->getMessage());
                }
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/uripathsegment',
        method: 'POST',
        summary: 'Generate the URI path segment of a document',
        description: 'Sets the uriPathSegment property of the document in the workspace and dimension space point to one generated from the text, else from its label (usually its title), as the Neos backend\'s "sync" button does (NodeUriPathSegmentGenerator): transliterated in the language of the node\'s origin, the dimension space point whose content it shows (ä becomes ae in German), lowercase, with dashes. Not unique among its siblings, the backend\'s isn\'t either. Like updateNodeProperties otherwise, the response is the node as getNode returns it. A node that isn\'t a document with a uriPathSegment property or nothing to generate it from (e.g. a text "!!!") is a 422.',
        operationId: 'generateNodeUriPathSegment',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function generateUriPathSegment(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'What to generate it from, {} for the label')] NodeUriPathSegmentGenerate $source,
        #[Parameter(in: 'query', description: 'The dimension space point to change the node in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($node->nodeTypeName);
        if ($nodeType === null) {
            return UnprocessableContentResponse::because(sprintf('The node type %s of the node doesn\'t exist anymore', $node->nodeTypeName->value));
        }
        if (!$nodeType->isOfType(NodeTypeNameFactory::NAME_DOCUMENT) || !$nodeType->hasProperty('uriPathSegment')) {
            return UnprocessableContentResponse::because(sprintf('The node %s is no document with a uriPathSegment property', $node->aggregateId->value));
        }
        // as the Neos backend's "sync" button does: from the text, else the node's label, in the language of its origin;
        // a blank text counts as none
        try {
            $uriPathSegment = $this->nodeUriPathSegmentGenerator->generateUriPathSegment($node, trim($source->text ?? '') !== '' ? $source->text : null);
        } catch (InvalidLocaleIdentifierException) {
            return UnprocessableContentResponse::because(sprintf('The language of the dimension space point %s is no locale to transliterate in', $node->originDimensionSpacePoint->toJson()));
        }
        if ($uriPathSegment === '') {
            return UnprocessableContentResponse::because(sprintf('There is nothing to generate the uriPathSegment of the node %s from', $node->aggregateId->value));
        }
        try {
            $propertyValues = $this->propertyValues->toWrite($nodeType, ['uriPathSegment' => $uriPathSegment]);
        } catch (InvalidPropertyValue $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        try {
            // in the requested point, not the node's origin: the content repository decides whether it may be changed there
            $contentRepository->handle(SetNodeProperties::create($workspace, $node->aggregateId, OriginDimensionSpacePoint::fromDimensionSpacePoint($point), $propertyValues));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not change the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
        } catch (DimensionSpacePointIsNotYetOccupied) {
            // the node only shines through in the requested point, Neos' UI creates the variant silently
            return ConflictResponse::because(sprintf('The node is shown in the dimension space point %s with the content of %s, create a variant in %1$s first', $point->toJson(), $node->originDimensionSpacePoint->toJson()));
        } catch (PropertyCannotBeSet $exception) {
            // PropertyValues checks the same, in case they disagree
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/uripathsegment',
        method: 'GET',
        summary: 'Preview the URI path segment of a node',
        description: 'The uriPathSegment generateNodeUriPathSegment would set, without setting it, e.g. while a title is typed: generated from the text, else from the node\'s label (usually its title), transliterated in the language of the node\'s origin in the same way. As there, a node that isn\'t a document with a uriPathSegment property or nothing to generate it from (e.g. a text "!!!") is a 422.',
        operationId: 'getNodeUriPathSegment',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function getUriPathSegment(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[Parameter(in: 'query', description: 'The dimension space point to read the node in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
        #[Parameter(in: 'query', description: 'The text to generate it from, e.g. a title not saved yet. If omitted or blank, the node\'s label (usually its title)')]
        ?string $text = null,
    ): Schema\UriPathSegment|NotFoundResponse|BadRequestResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($node->nodeTypeName);
        if ($nodeType === null) {
            return UnprocessableContentResponse::because(sprintf('The node type %s of the node doesn\'t exist anymore', $node->nodeTypeName->value));
        }
        if (!$nodeType->isOfType(NodeTypeNameFactory::NAME_DOCUMENT) || !$nodeType->hasProperty('uriPathSegment')) {
            return UnprocessableContentResponse::because(sprintf('The node %s is no document with a uriPathSegment property', $node->aggregateId->value));
        }
        // as the Neos backend's "sync" button does: from the text, else the node's label, in the language of its origin;
        // a blank text counts as none
        try {
            $uriPathSegment = $this->nodeUriPathSegmentGenerator->generateUriPathSegment($node, trim($text ?? '') !== '' ? $text : null);
        } catch (InvalidLocaleIdentifierException) {
            return UnprocessableContentResponse::because(sprintf('The language of the dimension space point %s is no locale to transliterate in', $node->originDimensionSpacePoint->toJson()));
        }
        return $uriPathSegment !== ''
            ? Schema\UriPathSegment::fromString($uriPathSegment)
            : UnprocessableContentResponse::because(sprintf('There is nothing to generate the uriPathSegment of the node %s from', $node->aggregateId->value));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/references',
        method: 'PATCH',
        summary: 'Change the references of a node',
        description: 'Sets the given references of the node in the workspace and dimension space point (SetNodeReferences): each name\'s list replaces all of its references, in its order, an empty list removes them, the names left out stay as they are. The body is the references by name as Node has them, e.g. {"relatedPages": [{"nodeAggregateId": "…"}]}, a reference\'s properties are optional and in the form of node properties. References the node type doesn\'t declare, targets that don\'t exist or aren\'t in the dimension space point, ones the reference doesn\'t allow (its node types or maxItems), or properties that can\'t be written are a 422. A node shown with the content of another dimension space point (isShineThrough) is a 409: create a variant in this one first. Whether the account may change the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the node as getNode returns it, listNodeReferences lists its references.',
        operationId: 'updateNodeReferences',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function updateReferences(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'The references to change by name')] NodeReferencesUpdate $references,
        ServerRequestInterface $request,
        #[Parameter(in: 'query', description: 'The dimension space point to change the node in, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($node->nodeTypeName);
        if ($nodeType === null) {
            return UnprocessableContentResponse::because(sprintf('The node type %s of the node doesn\'t exist anymore', $node->nodeTypeName->value));
        }
        // NodeReferencesUpdate only validated the body, a map schematic can't build
        /** @var array<string, mixed> $values */
        $values = json_decode((string)$request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        try {
            $referencesToWrite = $this->propertyValues->referencesToWrite($nodeType, $values);
        } catch (InvalidPropertyValue $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        // the content repository rejects a command without changes
        if ($values !== []) {
            try {
                // in the requested point, as updateProperties: the content repository decides whether it may be changed there
                $contentRepository->handle(SetNodeReferences::create($workspace, $node->aggregateId, OriginDimensionSpacePoint::fromDimensionSpacePoint($point), $referencesToWrite));
            } catch (AccessDenied) {
                return ForbiddenResponse::because(sprintf('You may not change the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
            } catch (DimensionSpacePointIsNotYetOccupied) {
                // the node only shines through in the requested point, Neos' UI creates the variant silently
                return ConflictResponse::because(sprintf('The node is shown in the dimension space point %s with the content of %s, create a variant in %1$s first', $point->toJson(), $node->originDimensionSpacePoint->toJson()));
            } catch (ReferenceCannotBeSet | NodeAggregateCurrentlyDoesNotExist | NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint | NodeAggregateIsRoot $exception) {
                return UnprocessableContentResponse::because($exception->getMessage());
            }
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}',
        method: 'DELETE',
        summary: 'Delete a node',
        description: 'Removes the node with everything below it in the workspace and dimension space point and the points that fall back to it (e.g. en_UK showing en_US), not in the others, as the Neos backend does: it is soft removed (tagged removed), and becomes a hard removal once it is published and no other workspace has changes to it, after a grace period (Neos.Neos.softRemoval.garbageCollectionGracePeriod), until then restoreNode undoes it. Removed nodes are read nowhere, a removed node is a 404 as an unknown one. A node shown with the content of another point is removed in this one only, it doesn\'t show the other\'s content again. Tethered nodes (e.g. a page\'s main collection) can only be removed with their parent, they and root nodes are a 422. Whether the account may remove the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend.',
        operationId: 'deleteNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_DELETE],
        ],
    )]
    public function delete(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[Parameter(in: 'query', description: 'The dimension space point to delete the node in (and the points that fall back to it), as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): NotFoundResponse|BadRequestResponse|ForbiddenResponse|UnprocessableContentResponse|null|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        try {
            // Neos soft removes, never RemoveNodeAggregate in a workspace, see NeosSubtreeTag::removed()
            $contentRepository->handle(TagSubtree::create(
                $workspace,
                $node->aggregateId,
                $point,
                NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS,
                NeosSubtreeTag::removed(),
            ));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not delete the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
        } catch (NodeAggregateIsTethered) {
            return UnprocessableContentResponse::because(sprintf('The node %s is tethered to its parent, it can only be deleted with it', $node->aggregateId->value));
        } catch (NodeAggregateIsRoot) {
            return UnprocessableContentResponse::because(sprintf('The node %s is a root node, which can\'t be deleted', $node->aggregateId->value));
        }
        return null;
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/tags/{tag}',
        method: 'PUT',
        summary: 'Tag a node',
        description: 'Tags the node and everything below it in the workspace and dimension space point and the points that fall back to it (TagSubtree), as the Neos backend does: disabled hides it (isHidden), other tags may be matched by node privileges. Nothing happens if the node has the tag already. removed is a 422, deleteNode removes nodes. disabled on a tethered node (e.g. a page\'s main collection) is a 422. Whether the account may change the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the node as getNode returns it.',
        operationId: 'tagNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function tag(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        Schema\SubtreeTag $tag,
        #[Parameter(in: 'query', description: 'The dimension space point to tag the node in (and the points that fall back to it), as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|UnprocessableContentResponse|ServerErrorResponse {
        if ($tag->toSubtreeTag()->equals(NeosSubtreeTag::removed())) {
            return UnprocessableContentResponse::because('Nodes can\'t be tagged removed, deleteNode removes them');
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        try {
            $contentRepository->handle(TagSubtree::create($workspace, $node->aggregateId, $point, NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS, $tag->toSubtreeTag()));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not change the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
        } catch (SubtreeIsAlreadyTagged) {
            // idempotent, as for asset tags
        } catch (NodeAggregateIsTethered) {
            return UnprocessableContentResponse::because(sprintf('The node %s is tethered to its parent, it can\'t be tagged %s', $node->aggregateId->value, $tag->value));
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/tags/{tag}',
        method: 'DELETE',
        summary: 'Untag a node',
        description: 'Removes the tag from the node and everything below it in the workspace and dimension space point and the points that fall back to it (UntagSubtree), as the Neos backend does: untagging disabled shows it again. A tag the node doesn\'t have itself is a 404, also one it only inherits from an ancestor (inheritedTags), untag that one instead. removed is a 422: removed nodes aren\'t found, restoreNode restores them. Whether the account may change the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the node as getNode returns it.',
        operationId: 'untagNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function untag(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        Schema\SubtreeTag $tag,
        #[Parameter(in: 'query', description: 'The dimension space point to untag the node in (and the points that fall back to it), as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|UnprocessableContentResponse|ServerErrorResponse {
        // removed nodes aren't found, restoring them is up to restore()
        if ($tag->toSubtreeTag()->equals(NeosSubtreeTag::removed())) {
            return UnprocessableContentResponse::because('removed can\'t be untagged, restoreNode restores removed nodes');
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        try {
            $contentRepository->handle(UntagSubtree::create($workspace, $node->aggregateId, $point, NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS, $tag->toSubtreeTag()));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not change the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
        } catch (SubtreeIsNotTagged) {
            return NotFoundResponse::because(sprintf('The node %s isn\'t tagged %s itself', $node->aggregateId->value, $tag->value));
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/restore',
        method: 'POST',
        summary: 'Restore a deleted node',
        description: 'Undoes deleteNode as Neos\' trash does: the node is restored in all dimension space points it was deleted in, with everything below it, and so are its deleted ancestors, so it has its place in the tree again. Only while the deletion is soft, until it is published and the grace period (Neos.Neos.softRemoval.garbageCollectionGracePeriod) is over, afterwards the node is gone, a 404 as an unknown one. Before publishing, discarding the workspace\'s changes undoes the deletion as well. A node that isn\'t deleted itself (also one inside a deleted node, restore that one) is a 409, as is a workspace that is outdated (rebase it first). Whether the account may restore the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend.',
        operationId: 'restoreNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_DELETE],
        ],
    )]
    public function restore(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
    ): NotFoundResponse|ForbiddenResponse|ConflictResponse|ServerErrorResponse|null {
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        // removed nodes aren't in any subgraph, they are found in the content graph, as in Neos' RestoreController
        try {
            $contentGraph = $contentRepository->getContentGraph($workspace);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $id = $nodeAggregateId->toNodeAggregateId();
        $nodeAggregate = $contentGraph->findNodeAggregateById($id);
        // the account must be able to read one of its nodes, checked as the content repository's auth provider does
        $readable = false;
        foreach ($nodeAggregate?->getNodes() ?? [] as $removedNode) {
            $readable = $readable || $this->contentRepositoryAuthorizationService->getNodePermissions($removedNode, $this->securityContext->getRoles())->read;
        }
        if ($nodeAggregate === null || !$readable) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s', $id->value, $workspace->value));
        }
        if (!$this->nodeRestoration->isRemoved($nodeAggregate)) {
            return ConflictResponse::because(sprintf('The node %s isn\'t deleted itself in the workspace %s', $id->value, $workspace->value));
        }
        if ($contentRepository->findWorkspaceByName($workspace)?->status !== SharedModel\Workspace\WorkspaceStatus::UP_TO_DATE) {
            return ConflictResponse::because(sprintf('The workspace %s is outdated, rebase it first', $workspace->value));
        }
        try {
            $this->nodeRestoration->restore($contentRepository, $contentGraph, $nodeAggregate);
        } catch (AccessDenied) {
            // no node to send() for, removed nodes aren't in any subgraph
            return ForbiddenResponse::because(sprintf('You may not restore the node %s in the workspace %s', $id->value, $workspace->value));
        }
        return null;
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/nodetype',
        method: 'PUT',
        summary: 'Change the node type of a node',
        description: 'Changes the node type of the node in the workspace, in all of its dimension space points (ChangeNodeAggregateType), as the Neos backend does: properties the new node type doesn\'t declare are removed, its defaults are set for the ones the node doesn\'t have, its tethered child nodes are created, and child nodes it doesn\'t allow are deleted as with deleteNode (soft, restoreNode restores them). The same node type changes nothing. An unknown, abstract or root node type, one the parent doesn\'t allow, or a root or tethered node (e.g. a page\'s main collection) are a 422, a child node with the name of one of the new type\'s tethered child nodes a 409. Whether the account may change the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the node in the dimension space point as getNode returns it.',
        operationId: 'changeNodeType',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function changeNodeType(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'The new node type')] NodeTypeChange $change,
        #[Parameter(in: 'query', description: 'The dimension space point to read the node in, the change is to all of them, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        $nodeTypeName = NodeType\NodeTypeName::fromString($change->nodeType->value);
        if ($contentRepository->getNodeTypeManager()->getNodeType($nodeTypeName) === null) {
            return UnprocessableContentResponse::because(sprintf('There is no node type %s', $nodeTypeName->value));
        }
        if ($nodeTypeName->equals($node->nodeTypeName)) {
            return Schema\Node::from($node);
        }
        try {
            // as Neos UI, which soft removes the child nodes the new node type doesn't allow, see NeosSubtreeTag::removed()
            $contentRepository->handle(ChangeNodeAggregateType::create(
                $workspace,
                $node->aggregateId,
                $nodeTypeName,
                new NodeAggregateTypeChangeChildConstraintConflictResolutionMarkWithTagStrategy(NeosSubtreeTag::removed()),
            ));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not change the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
        } catch (NodeAggregateIsUntethered $exception) {
            return ConflictResponse::because($exception->getMessage());
        } catch (NodeAggregateIsRoot | NodeAggregateIsTethered | NodeTypeIsAbstract | NodeTypeIsOfTypeRoot | NodeConstraintException $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/move',
        method: 'POST',
        summary: 'Move a node',
        description: 'Moves the node with everything below it in the workspace (MoveNodeAggregate), as the Neos backend does: below parentNodeAggregateId as its last child, or before succeedingSiblingNodeAggregateId (below its parent, or below parentNodeAggregateId if given, of which it must be a child). In other dimension space points the node type\'s options.moveNodeStrategy decides: gatherAll (Neos\' default for documents, and if there is none) moves all of its variants, scatter (for content) only the one in this very point, not even in the points that fall back to it (e.g. en_UK showing en_US), gatherSpecializations the ones in this point and its specializations. Neither parent nor sibling is a 400, an unknown one a 404. A root or tethered node, a parent that doesn\'t allow the node, one inside the node itself, or a sibling that isn\'t a child of the parent are a 422, a parent that isn\'t in all the points to move in or has a child of the same name a 409. Whether the account may move the node is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the node as getNode returns it.',
        operationId: 'moveNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_UPDATE],
        ],
    )]
    public function move(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'Where to move the node')] NodeMove $target,
        #[Parameter(in: 'query', description: 'The dimension space point to move the node in, the others as its moveNodeStrategy says, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): Schema\Node|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        if ($target->parentNodeAggregateId === null && $target->succeedingSiblingNodeAggregateId === null) {
            return BadRequestResponse::because('Give parentNodeAggregateId or succeedingSiblingNodeAggregateId, or both');
        }
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        if ($target->succeedingSiblingNodeAggregateId?->value === $node->aggregateId->value) {
            return UnprocessableContentResponse::because('A node can\'t be moved before itself');
        }
        $sibling = null;
        if ($target->succeedingSiblingNodeAggregateId !== null) {
            $sibling = $subgraph->findNodeById($target->succeedingSiblingNodeAggregateId->toNodeAggregateId());
            if ($sibling === null) {
                return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $target->succeedingSiblingNodeAggregateId->value, $workspace->value, $point->toJson()));
            }
        }
        if ($target->parentNodeAggregateId !== null) {
            $parent = $subgraph->findNodeById($target->parentNodeAggregateId->toNodeAggregateId());
            if ($parent === null) {
                return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $target->parentNodeAggregateId->value, $workspace->value, $point->toJson()));
            }
        } elseif ($sibling !== null) {
            $parent = $subgraph->findParentNode($sibling->aggregateId);
            if ($parent === null) {
                return UnprocessableContentResponse::because(sprintf('The node %s is a root node, nodes can\'t be moved before it', $sibling->aggregateId->value));
            }
        } else {
            // ruled out above, the body names a parent or a sibling
            return BadRequestResponse::because('Give parentNodeAggregateId or succeedingSiblingNodeAggregateId, or both');
        }
        try {
            $contentRepository->handle($this->nodeMoveCommand->create($node, $parent, $sibling));
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not move the node %s in the workspace %s', $node->aggregateId->value, $workspace->value));
        } catch (NodeAggregateDoesCurrentlyNotCoverDimensionSpacePointSet | NodeNameIsAlreadyCovered $exception) {
            return ConflictResponse::because($exception->getMessage());
        } catch (NodeAggregateIsRoot | NodeAggregateIsTethered | NodeConstraintException | NodeAggregateIsDescendant | NodeAggregateIsNoChild | NodeAggregateIsNoSibling $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        $changed = $subgraph->findNodeById($node->aggregateId);
        return $changed !== null
            ? Schema\Node::from($changed)
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $point->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/variants',
        method: 'GET',
        summary: 'List the variants of a node',
        description: 'The node in each dimension space point it has a variant of its own in (not the points that only fall back to one), each read in its point, in the order of the content dimensions: all of them, the node\'s own included. Variants the account may not read are left out, a node without any it may read is a 404. meta.coveredDimensionSpacePoints are all points the node is shown in, its variants\' and the ones that fall back to them (e.g. en_UK showing en_US), in which the account may read it, in the order of the content dimensions. Hidden nodes are visible as in getNode.',
        operationId: 'listNodeVariants',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_READ],
        ],
    )]
    public function listVariants(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
    ): NodeVariantListingResponse|NotFoundResponse|BadRequestResponse|ServerErrorResponse {
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $contentGraph = $contentRepository->getContentGraph($workspace);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $id = $nodeAggregateId->toNodeAggregateId();
        $nodeAggregate = $contentGraph->findNodeAggregateById($id);
        // in the order of the content dimensions (the aggregate's points have none), each point read as the account
        // sees it: the covered ones it sees the node in, the variants the ones of them the node has its own content in
        $variants = [];
        $covered = [];
        foreach ($nodeAggregate !== null ? $contentRepository->getVariationGraph()->getDimensionSpacePoints() : [] as $point) {
            $variant = $nodeAggregate->coversDimensionSpacePoint($point) ? $contentRepository->getContentSubgraph($workspace, $point)->findNodeById($id) : null;
            if ($variant === null) {
                continue;
            }
            $covered[] = $point;
            if ($variant->originDimensionSpacePoint->equals(OriginDimensionSpacePoint::fromDimensionSpacePoint($point))) {
                $variants[] = $variant;
            }
        }
        if ($variants === []) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s', $nodeAggregateId->value, $workspace->value));
        }
        return NodeVariantListingResponse::from($variants, $covered);
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/variants',
        method: 'POST',
        summary: 'Create a variant of a node',
        description: 'Copies the node as read in the workspace and dimension space point (its origin\'s content, e.g. en_US for a node shining through in en_UK) to the dimension space point of the body, a variant of its own there (CreateNodeVariant), as the Neos backend does: its tethered child nodes are varied with it, and so are its ancestors that aren\'t in that point yet (as when translating a document), top-down, so it has a parent there. A tethered node is varied with its nearest ancestor that isn\'t tethered. With copyContent, the content below it (not documents) is varied as well. Each variant is a command of its own, if one fails, the ones before it stay. A body dimensionSpacePoint that is invalid or not one of the content repository is a 422, a node that has a variant in that point already a 409, a root node a 422. Whether the account may create the variants is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the node in the new point as getNode returns it.',
        operationId: 'createNodeVariant',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_CREATE],
        ],
    )]
    public function createVariant(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'Where to create the variant')] NodeVariantCreate $variant,
        #[Parameter(in: 'query', description: 'The dimension space point to read the node in, whose content is copied, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): NodeCreatedResponse|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        // the body's point is no query parameter, so its errors are 422s, not the 400s of dimensionSpacePoint
        try {
            $targetPoint = $variant->dimensionSpacePoint->toDimensionSpacePoint();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return UnprocessableContentResponse::because(sprintf('The dimensionSpacePoint of the body is invalid: %s', $exception->getMessage()));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($targetPoint)) {
            return UnprocessableContentResponse::because(sprintf('There is no dimension space point %s (the dimensionSpacePoint of the body) in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $targetPoint->toJson(), $node->contentRepositoryId->value));
        }
        // with the visibility the node was read with
        $target = $contentRepository->getContentGraph($workspace)->getSubgraph($targetPoint, $node->visibilityConstraints);
        $varied = $this->nodeVariation->nodeToVary($node);
        if ($this->nodeVariation->hasVariantIn($varied, OriginDimensionSpacePoint::fromDimensionSpacePoint($targetPoint))) {
            return ConflictResponse::because(sprintf('The node %s has a variant in the dimension space point %s already', $varied->aggregateId->value, $targetPoint->toJson()));
        }
        try {
            $this->nodeVariation->vary($varied, $target, $variant->copyContent === true);
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not create variants of the node %s in the workspace %s', $varied->aggregateId->value, $workspace->value));
        } catch (DimensionSpacePointIsAlreadyOccupied | NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint $exception) {
            return ConflictResponse::because($exception->getMessage());
        } catch (NodeAggregateIsRoot | NodeAggregateIsTethered $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        $created = $target->findNodeById($node->aggregateId);
        return $created !== null
            ? NodeCreatedResponse::variant(Schema\Node::from($created))
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $node->aggregateId->value, $workspace->value, $targetPoint->toJson()));
    }

    #[Operation(
        path: '/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/copy',
        method: 'POST',
        summary: 'Copy a node',
        description: 'Copies the node as read in the workspace and dimension space point, with everything below it, below the parent of the body in the workspace, as the Neos backend\'s paste does (Neos\' NodeDuplicationService): as the parent\'s last child or before succeedingSiblingNodeAggregateId, in targetDimensionSpacePoint (its origin, the point the node is read in if omitted), with new aggregate ids, its properties, references and tags (e.g. disabled). A copied document gets the uriPathSegment of the original, with -1, -2, … if a sibling has it already. Each node is a command of its own, if one fails, the ones before it stay. A parent or sibling that isn\'t in the target point (or that the account may not read), a sibling that isn\'t a child of the parent, a parent that doesn\'t allow the node, or a body targetDimensionSpacePoint that is invalid or not one of the content repository are a 422, a copy that conflicts with what is there (e.g. a node name taken, tethered nodes that can\'t be copied alone) a 409. Whether the account may create the nodes is up to its workspace roles and node privileges (else a 403), as in the Neos backend. The response is the copy as getNode returns it, in the target point.',
        operationId: 'copyNode',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::NODES_CREATE],
        ],
    )]
    public function copy(
        ContentRepositories\Schema\ContentRepositoryId $contentRepositoryId,
        Workspaces\Schema\WorkspaceName $workspaceName,
        Schema\NodeAggregateId $nodeAggregateId,
        #[RequestBody(description: 'Where to put the copy')] NodeCopy $target,
        #[Parameter(in: 'query', description: 'The dimension space point to read the node in, whose content is copied, as JSON, e.g. {"language":"en_US"}, the point without dimensions if omitted, for a content repository without dimensions')]
        ?Schema\DimensionSpacePoint $dimensionSpacePoint = null,
    ): NodeCreatedResponse|NotFoundResponse|BadRequestResponse|ForbiddenResponse|ConflictResponse|UnprocessableContentResponse|ServerErrorResponse {
        // the parameters' syntax first, a 400 before anything is looked up
        try {
            $point = $dimensionSpacePoint?->toDimensionSpacePoint() ?? DimensionSpacePoint::createWithoutDimensions();
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return BadRequestResponse::because(sprintf('dimensionSpacePoint is invalid: %s', $exception->getMessage()));
        }
        try {
            $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId->toContentRepositoryId());
        } catch (ContentRepositoryNotFoundException) {
            return NotFoundResponse::because(sprintf('There is no content repository with the ID %s', $contentRepositoryId->value));
        } catch (InvalidConfigurationException) {
            return ServerErrorResponse::because(sprintf('The content repository %s can\'t be built, its configuration is invalid', $contentRepositoryId->value));
        }
        $points = $contentRepository->getVariationGraph()->getDimensionSpacePoints();
        if (!$points->contains($point)) {
            return BadRequestResponse::because($point->coordinates === []
                // omitted: the point without dimensions
                ? sprintf('The content repository %s has dimensions, give dimensionSpacePoint, GET /cr/%1$s lists them and their values', $contentRepository->id->value)
                : sprintf('There is no dimension space point %s in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $point->toJson(), $contentRepository->id->value));
        }
        $workspace = $workspaceName->toWorkspaceName();
        try {
            $subgraph = $contentRepository->getContentSubgraph($workspace, $point);
        } catch (WorkspaceDoesNotExist | AccessDenied) {
            // the same 404 for a workspace the account may not read, so workspaces can't be probed
            return NotFoundResponse::because(sprintf('There is no workspace %s in the content repository %s', $workspace->value, $contentRepository->id->value));
        }
        $node = $subgraph->findNodeById($nodeAggregateId->toNodeAggregateId());
        if ($node === null) {
            return NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $nodeAggregateId->value, $subgraph->getWorkspaceName()->value, $subgraph->getDimensionSpacePoint()->toJson()));
        }
        // the body's point is no query parameter, so its errors are 422s, as for createNodeVariant
        try {
            $targetPoint = $target->targetDimensionSpacePoint?->toDimensionSpacePoint() ?? $node->dimensionSpacePoint;
        } catch (\InvalidArgumentException | \RuntimeException | \TypeError $exception) {
            return UnprocessableContentResponse::because(sprintf('The targetDimensionSpacePoint of the body is invalid: %s', $exception->getMessage()));
        }
        if (!$contentRepository->getVariationGraph()->getDimensionSpacePoints()->contains($targetPoint)) {
            return UnprocessableContentResponse::because(sprintf('There is no dimension space point %s (the targetDimensionSpacePoint of the body) in the content repository %s, GET /cr/%2$s lists its dimensions and their values', $targetPoint->toJson(), $node->contentRepositoryId->value));
        }
        // with the visibility the node was read with
        $targetSubgraph = $contentRepository->getContentGraph($workspace)->getSubgraph($targetPoint, $node->visibilityConstraints);
        $parent = $targetSubgraph->findNodeById($target->parentNodeAggregateId->toNodeAggregateId());
        if ($parent === null) {
            return UnprocessableContentResponse::because(sprintf('There is no node %s (the parentNodeAggregateId of the body) in the workspace %s and the dimension space point %s', $target->parentNodeAggregateId->value, $node->workspaceName->value, $targetPoint->toJson()));
        }
        $siblingId = $target->succeedingSiblingNodeAggregateId?->toNodeAggregateId();
        // the content repository doesn't check it, as for createNode
        if ($siblingId !== null && $targetSubgraph->findParentNode($siblingId)?->aggregateId->equals($parent->aggregateId) !== true) {
            return UnprocessableContentResponse::because(sprintf('The node %s has no child node %s to put the copy before', $parent->aggregateId->value, $siblingId->value));
        }
        $copyId = SharedModel\Node\NodeAggregateId::create();
        try {
            $this->nodeDuplicationService->copyNodesRecursively(
                $contentRepository->id,
                $workspace,
                $point,
                $node->aggregateId,
                OriginDimensionSpacePoint::fromDimensionSpacePoint($targetPoint),
                $parent->aggregateId,
                $siblingId,
                // the copy's id, to read it afterwards
                NodeAggregateIdMapping::fromArray([$node->aggregateId->value => $copyId]),
            );
        } catch (AccessDenied) {
            return ForbiddenResponse::because(sprintf('You may not copy the node %s below the node %s in the workspace %s', $node->aggregateId->value, $parent->aggregateId->value, $workspace->value));
        } catch (NodeAggregateCurrentlyExists | NodeNameIsAlreadyCovered | NodeAggregateDoesCurrentlyNotCoverDimensionSpacePoint | DimensionSpacePointIsNotYetOccupied | TetheredNodesCannotBePartiallyCopied $exception) {
            return ConflictResponse::because($exception->getMessage());
        } catch (NodeAggregateCurrentlyDoesNotExist | NodeTypeIsAbstract | NodeTypeIsOfTypeRoot | NodeConstraintException | PropertyCannotBeSet | ReferenceCannotBeSet $exception) {
            return UnprocessableContentResponse::because($exception->getMessage());
        }
        $copy = $targetSubgraph->findNodeById($copyId);
        return $copy !== null
            ? NodeCreatedResponse::copy(Schema\Node::from($copy))
            : NotFoundResponse::because(sprintf('There is no node %s in the workspace %s and the dimension space point %s', $copyId->value, $workspace->value, $targetPoint->toJson()));
    }
}
