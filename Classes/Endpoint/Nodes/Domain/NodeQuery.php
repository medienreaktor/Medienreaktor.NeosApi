<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Domain;

use Neos\Api\Endpoint\Nodes\Parameter\NodeAggregateIds;
use Neos\Api\Endpoint\Nodes\Parameter\ReferenceName;
use Neos\Api\Endpoint\Nodes\Parameter\SearchTerm;
use Neos\Api\Shared\Parameter\Limit;
use Neos\Api\Shared\Parameter\Offset;
use Neos\Api\Shared\Parameter\Sort;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentSubgraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;

/**
 * The filters, search, sort, offset and limit of a node listing in the content repository's terms: the filter of the
 * subgraph query each listing needs (child nodes, descendant nodes, ancestor nodes, references, back references), or
 * the nodes looked up one by one by their ids (findByNodeAggregateIds())
 */
final readonly class NodeQuery
{
    /**
     * The sort fields besides properties.<name>, as the node's timestamps
     */
    public const array SORT_TIMESTAMPS = [
        'timestamps.created' => Filter\Ordering\TimestampField::CREATED,
        'timestamps.lastModified' => Filter\Ordering\TimestampField::LAST_MODIFIED,
        'timestamps.originalCreated' => Filter\Ordering\TimestampField::ORIGINAL_CREATED,
        'timestamps.originalLastModified' => Filter\Ordering\TimestampField::ORIGINAL_LAST_MODIFIED,
    ];

    private function __construct(
        private ?Filter\NodeType\NodeTypeCriteria $nodeTypes,
        private ?Filter\SearchTerm\SearchTerm $searchTerm,
        private ?Filter\PropertyValue\Criteria\PropertyValueCriteriaInterface $propertyValue,
        private ?Filter\Ordering\Ordering $ordering,
        private Offset $offset,
        private Limit $limit,
    ) {
    }

    /**
     * The query of a listing's parameters, filterByNodeType and filterByProperty parsed already. The sort fields and
     * the node types are up to the endpoint, see unsupportedSortFields() and unknownNodeTypes()
     */
    public static function create(
        ?Filter\NodeType\NodeTypeCriteria $nodeTypes,
        ?Filter\PropertyValue\Criteria\PropertyValueCriteriaInterface $propertyValue,
        ?SearchTerm $search,
        ?Sort $sort,
        Offset $offset,
        Limit $limit,
    ): self {
        return new self(
            $nodeTypes,
            $search !== null ? Filter\SearchTerm\SearchTerm::fulltext($search->value) : null,
            $propertyValue,
            self::ordering($sort),
            $offset,
            $limit,
        );
    }

    /**
     * The fields of the sort the nodes can't be sorted by, none if it can sort by them all: properties.<name> and
     * the SORT_TIMESTAMPS
     *
     * @return list<string>
     */
    public static function unsupportedSortFields(?Sort $sort): array
    {
        return array_values(array_filter(
            array_column($sort?->fields() ?? [], 'field'),
            static fn (string $field) => !isset(self::SORT_TIMESTAMPS[$field]) && preg_match('/^properties\.[a-zA-Z0-9_]+$/', $field) !== 1,
        ));
    }

    /**
     * The node types of the criteria the node type manager doesn't know, e.g. for a 400
     *
     * @return list<string>
     */
    public static function unknownNodeTypes(Filter\NodeType\NodeTypeCriteria $nodeTypes, NodeTypeManager $nodeTypeManager): array
    {
        return array_values(array_filter(
            [...$nodeTypes->explicitlyAllowedNodeTypeNames->toStringArray(), ...$nodeTypes->explicitlyDisallowedNodeTypeNames->toStringArray()],
            static fn (string $nodeTypeName) => !$nodeTypeManager->hasNodeType($nodeTypeName),
        ));
    }

    public function childNodesFilter(): Filter\FindChildNodesFilter
    {
        return Filter\FindChildNodesFilter::create($this->nodeTypes, $this->searchTerm, $this->propertyValue, $this->ordering, $this->pagination());
    }

    public function descendantNodesFilter(): Filter\FindDescendantNodesFilter
    {
        return Filter\FindDescendantNodesFilter::create($this->nodeTypes, $this->searchTerm, $this->propertyValue, $this->ordering, $this->pagination());
    }

    /**
     * The filter of the ancestor nodes, which the content repository filters by node type only: the page is up to
     * page()
     */
    public function ancestorNodesFilter(): Filter\FindAncestorNodesFilter
    {
        return Filter\FindAncestorNodesFilter::create($this->nodeTypes);
    }

    public function referencesFilter(?ReferenceName $name): Filter\FindReferencesFilter
    {
        return Filter\FindReferencesFilter::create(
            nodeTypes: $this->nodeTypes,
            nodeSearchTerm: $this->searchTerm,
            nodePropertyValue: $this->propertyValue,
            referenceName: $name?->toReferenceName(),
            ordering: $this->ordering,
            pagination: $this->pagination(),
        );
    }

    public function backReferencesFilter(?ReferenceName $name): Filter\FindBackReferencesFilter
    {
        return Filter\FindBackReferencesFilter::create(
            nodeTypes: $this->nodeTypes,
            nodeSearchTerm: $this->searchTerm,
            nodePropertyValue: $this->propertyValue,
            referenceName: $name?->toReferenceName(),
            ordering: $this->ordering,
            pagination: $this->pagination(),
        );
    }

    /**
     * The page of a list that is found whole, e.g. the ancestor nodes
     *
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public function page(array $items): array
    {
        return array_slice($items, $this->offset->value, $this->limit->value);
    }

    /**
     * The page of the nodes with these ids found in the subgraph, in the order of the ids, and the total; ids of nodes
     * the subgraph doesn't have, or the account may not read, are left out
     *
     * @return array{list<ContentGraph\Node>, int}
     */
    public function findByNodeAggregateIds(NodeAggregateIds $nodeAggregateIds, ContentSubgraphInterface $subgraph, NodeTypeManager $nodeTypeManager): array
    {
        $nodeTypes = $this->nodeTypes !== null ? Filter\NodeType\ExpandedNodeTypeCriteria::create($this->nodeTypes, $nodeTypeManager) : null;
        $nodes = [];
        foreach ($nodeAggregateIds->toNodeAggregateIds() as $nodeAggregateId) {
            $node = $subgraph->findNodeById($nodeAggregateId);
            if ($node !== null && ($nodeTypes === null || $nodeTypes->matches($node->nodeTypeName))) {
                $nodes[] = $node;
            }
        }
        return [$this->page($nodes), count($nodes)];
    }

    private function pagination(): Filter\Pagination\Pagination
    {
        return Filter\Pagination\Pagination::fromLimitAndOffset($this->limit->value, $this->offset->value);
    }

    private static function ordering(?Sort $sort): ?Filter\Ordering\Ordering
    {
        $ordering = null;
        foreach ($sort?->fields() ?? [] as ['field' => $field, 'descending' => $descending]) {
            $direction = $descending ? Filter\Ordering\OrderingDirection::DESCENDING : Filter\Ordering\OrderingDirection::ASCENDING;
            $timestampField = self::SORT_TIMESTAMPS[$field] ?? null;
            $ordering = match (true) {
                $timestampField !== null && $ordering === null => Filter\Ordering\Ordering::byTimestampField($timestampField, $direction),
                $timestampField !== null => $ordering->andByTimestampField($timestampField, $direction),
                $ordering === null => Filter\Ordering\Ordering::byProperty(PropertyName::fromString(substr($field, strlen('properties.'))), $direction),
                default => $ordering->andByProperty(PropertyName::fromString(substr($field, strlen('properties.'))), $direction),
            };
        }
        return $ordering;
    }
}
