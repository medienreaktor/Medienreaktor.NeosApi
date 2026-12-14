<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Domain;

use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\Feature\WorkspaceCommandSkipped;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Command\DiscardIndividualNodesFromWorkspace;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Command\PublishIndividualNodesFromWorkspace;
use Neos\ContentRepository\Core\Feature\WorkspaceRebase\Exception\PartialWorkspaceRebaseFailed;
use Neos\ContentRepository\Core\Feature\WorkspaceRebase\Exception\WorkspaceRebaseFailed;
use Neos\ContentRepository\Core\SharedModel\Exception\NodeAggregateCurrentlyDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateIds;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Service\WorkspacePublishingService;
use Neos\Neos\Domain\SubtreeTagging\SoftRemoval\SoftRemovalGarbageCollector;

/**
 * Publishes or discards the changes of a workspace, all of them, the ones in a site or the ones in some documents, and
 * counts them as Neos does
 *
 * All and a site go through Neos' WorkspacePublishingService. The changes of selected documents go in one command, as
 * the service has one per document only: published one by one, a document whose changes depend on another selected
 * one's (moved before a page moved as well, into a new page published later, out of a page removed earlier) failed,
 * and left the documents before it published. What fails is the content repository's exception, the operation maps
 * it: AccessDenied, WorkspaceRebaseFailed, PartialWorkspaceRebaseFailed (the selected changes depend on others),
 * NodeAggregateCurrentlyDoesNotExist (a selected site or document removed meanwhile)
 *
 * The changes of a document are the ones ChangeLocator locates in it, as listWorkspaceChanges lists them: a change to a
 * whole aggregate (no origin, e.g. a new node type) belongs to the closest document only. Neos' service takes such a
 * change along with every ancestor document (isChangePublishableWithinAncestorScope()), which listing and publishing
 * by document wouldn't agree on
 */
#[Flow\Scope('singleton')]
final readonly class ChangePublisher
{
    /**
     * How long Neos keeps soft removed nodes (Neos.Neos.softRemoval.garbageCollectionGracePeriod), as its
     * WorkspacePublishingService does after publishing or discarding
     */
    private ?\DateInterval $garbageCollectionGracePeriod;

    public function __construct(
        private WorkspacePublishingService $workspacePublishingService,
        private SoftRemovalGarbageCollector $softRemovalGarbageCollector,
        #[Flow\InjectConfiguration(path: 'softRemoval.garbageCollectionGracePeriod', package: 'Neos.Neos')]
        ?string $garbageCollectionGracePeriod = null,
    ) {
        $this->garbageCollectionGracePeriod = $garbageCollectionGracePeriod ? new \DateInterval($garbageCollectionGracePeriod) : null;
    }

    /**
     * Publishes the changes to the base workspace: all of them, the ones in the site, or the ones in the documents
     * (each with its content, not its child documents), in the order they were made. 0 if there were none
     *
     * @param list<NodeAggregateId>|null $documentIds
     * @throws AccessDenied|WorkspaceRebaseFailed|PartialWorkspaceRebaseFailed|NodeAggregateCurrentlyDoesNotExist
     */
    public function publish(ReadableWorkspace $workspace, ?NodeAggregateId $siteId, ?array $documentIds): int
    {
        $crId = $workspace->contentRepository->id;
        $name = $workspace->workspace->workspaceName;
        try {
            return match (true) {
                $documentIds !== null => $this->handleForDocuments($workspace, $documentIds, true),
                $siteId !== null => $this->workspacePublishingService->publishChangesInSite($crId, $name, $siteId)->numberOfPublishedChanges,
                default => $this->workspacePublishingService->publishWorkspace($crId, $name)->numberOfPublishedChanges,
            };
        } catch (WorkspaceCommandSkipped) {
            // there were none (in the selection)
            return 0;
        }
    }

    /**
     * Discards the changes, as publish() selects them. 0 if there were none
     *
     * @param list<NodeAggregateId>|null $documentIds
     * @throws AccessDenied|WorkspaceRebaseFailed|PartialWorkspaceRebaseFailed|NodeAggregateCurrentlyDoesNotExist
     */
    public function discard(ReadableWorkspace $workspace, ?NodeAggregateId $siteId, ?array $documentIds): int
    {
        $crId = $workspace->contentRepository->id;
        $name = $workspace->workspace->workspaceName;
        try {
            return match (true) {
                $documentIds !== null => $this->handleForDocuments($workspace, $documentIds, false),
                $siteId !== null => $this->workspacePublishingService->discardChangesInSite($crId, $name, $siteId)->numberOfDiscardedChanges,
                default => $this->workspacePublishingService->discardAllWorkspaceChanges($crId, $name)->numberOfDiscardedChanges,
            };
        } catch (WorkspaceCommandSkipped) {
            return 0;
        }
    }

    /**
     * Publishes or discards the changes of the documents (the changes listWorkspaceChanges gives these
     * documentAggregateIds) in one command, and counts their nodes as Neos does. 0 without any: Neos' command needs at
     * least one node
     *
     * @param list<NodeAggregateId> $documentIds
     */
    private function handleForDocuments(ReadableWorkspace $workspace, array $documentIds, bool $publish): int
    {
        $name = $workspace->workspace->workspaceName;
        $selected = [];
        foreach ($documentIds as $documentId) {
            $selected[$documentId->value] = true;
        }
        $locator = new ChangeLocator($workspace);
        $nodeIds = [];
        foreach ($this->workspacePublishingService->pendingWorkspaceChanges($workspace->contentRepository->id, $name) as $change) {
            $documentId = $locator->locate($change->nodeAggregateId, $change->originDimensionSpacePoint)['document'];
            if ($documentId !== null && isset($selected[$documentId->value])) {
                $nodeIds[] = $change->nodeAggregateId;
            }
        }
        $nodeIds = NodeAggregateIds::create(...$nodeIds);
        if ($nodeIds->count() === 0) {
            return 0;
        }
        $workspace->contentRepository->handle($publish
            ? PublishIndividualNodesFromWorkspace::create($name, $nodeIds)
            : DiscardIndividualNodesFromWorkspace::create($name, $nodeIds));
        $this->softRemovalGarbageCollector->run($workspace->contentRepository->id, $this->garbageCollectionGracePeriod);
        return $nodeIds->count();
    }
}
