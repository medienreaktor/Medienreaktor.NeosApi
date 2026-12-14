<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Domain;

use Neos\Api\Endpoint\Nodes\Schema\NodeAggregateId;
use Neos\Api\Endpoint\Workspaces\Parameter\ChangeTypes;
use Neos\Api\Endpoint\Workspaces\Schema\Change;
use Neos\Api\Endpoint\Workspaces\Schema\ChangeList;
use Neos\Api\Endpoint\Workspaces\Schema\PaginatedChangeListing;
use Neos\Api\Shared\Parameter\Limit;
use Neos\Api\Shared\Parameter\Offset;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\NodeType;
use Neos\Neos\PendingChangesProjection;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The query of listWorkspaceChanges: filters, offset and limit applied to the pending changes
 *
 * The projection reads all changes at once, has no order and can't check permissions or filter, so all of that is done
 * here in PHP: the changes of nodes the account may not read are left out, the others located (ChangeLocator, cached,
 * most changes share a few documents), filtered, sorted by document, node and dimension space point, so the changes
 * of one document are together, and paged. Only Schema\Change and ChangeDiffer read the projection's changes
 */
final readonly class ChangeQuery
{
    private function __construct(
        private ?NodeAggregateId $document,
        private ?NodeAggregateId $site,
        private ?ChangeTypes $changeTypes,
        private ?NodeType\NodeTypeCriteria $nodeTypes,
        private Offset $offset,
        private Limit $limit,
    ) {
    }

    /**
     * @param NodeType\NodeTypeCriteria|null $nodeTypes filterByNodeType's, of node types the content repository has
     *                                                (NodeQuery::unknownNodeTypes())
     */
    public static function create(?NodeAggregateId $filterByDocument, ?NodeAggregateId $filterBySite, ?ChangeTypes $filterByChangeType, ?NodeType\NodeTypeCriteria $nodeTypes, Offset $offset, Limit $limit): self
    {
        return new self($filterByDocument, $filterBySite, $filterByChangeType, $nodeTypes, $offset, $limit);
    }

    /**
     * The page
     *
     * @param iterable<PendingChangesProjection\Change> $pendingChanges the workspace's
     */
    public function page(ServerRequestInterface $request, iterable $pendingChanges, ReadableWorkspace $workspace): PaginatedChangeListing
    {
        $nodeTypeManager = $workspace->contentRepository->getNodeTypeManager();
        $nodeTypes = $this->nodeTypes !== null ? NodeType\ExpandedNodeTypeCriteria::create($this->nodeTypes, $nodeTypeManager) : null;
        $locator = new ChangeLocator($workspace);
        $changes = [];
        foreach ($pendingChanges as $pendingChange) {
            if (!$workspace->mayReadNodeAggregate($pendingChange->nodeAggregateId)) {
                continue;
            }
            // located for every change: the filters and the order need the documents
            $change = Change::from($pendingChange, $locator);
            if (
                ($this->changeTypes !== null && !$this->changeTypes->matches($change))
                || ($this->document !== null && $change->documentAggregateId?->value !== $this->document->value)
                || ($this->site !== null && $change->siteAggregateId?->value !== $this->site->value)
                || ($nodeTypes !== null && !self::matches($nodeTypes, $locator->nodeTypeName($pendingChange->nodeAggregateId)))
            ) {
                continue;
            }
            $changes[] = $change;
        }
        usort($changes, static fn (Change $a, Change $b) => self::sortKey($a) <=> self::sortKey($b));
        return new PaginatedChangeListing(
            new ChangeList(...array_slice($changes, $this->offset->value, $this->limit->value)),
            new ListingMeta(count($changes)),
            ListingLinks::for($request, $this->offset, $this->limit, count($changes)),
        );
    }

    private static function matches(NodeType\ExpandedNodeTypeCriteria $nodeTypes, ?NodeTypeName $nodeTypeName): bool
    {
        return $nodeTypeName !== null && $nodeTypes->matches($nodeTypeName);
    }

    /**
     * The document, then the node and its dimension space point (aggregate-wide changes first); changes without a
     * document last
     *
     * @return array{bool, string, string, string}
     */
    private static function sortKey(Change $change): array
    {
        return [
            $change->documentAggregateId === null,
            $change->documentAggregateId->value ?? '',
            $change->nodeAggregateId->value,
            $change->originDimensionSpacePoint->value ?? '',
        ];
    }
}
