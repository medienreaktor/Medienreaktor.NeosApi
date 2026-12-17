<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Endpoint;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\NodeCreation\Command\CreateNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Command\ChangeNodeAggregateType;
use Neos\ContentRepository\Core\Feature\NodeTypeChange\Dto\NodeAggregateTypeChangeChildConstraintConflictResolutionStrategy;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyValuesToWrite;
use Neos\ContentRepository\Core\Feature\NodeMove\Command\MoveNodeAggregate;
use Neos\ContentRepository\Core\Feature\NodeMove\Dto\RelationDistributionStrategy;
use Neos\ContentRepository\Core\Feature\NodeRemoval\Command\RemoveNodeAggregate;
use Neos\ContentRepository\Core\Feature\RootNodeCreation\Command\CreateRootNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Command\TagSubtree;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindChildNodesFilter;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\Neos\Domain\Service\UserService;
use PHPUnit\Framework\Attributes\Test;

/**
 * Workspaces against a real content repository (MariaDB, FLOW_CONTEXT=Testing/Ddev): live with a site and a page,
 * workspaces created through the API, changes made with content repository commands
 */
class WorkspacesContentRepositoryTest extends ContentRepositoryTestCase
{
    private const string SITE = 'site';
    private const string PAGE = 'page';
    private const string PAGE_TYPE = 'Neos.Demo:Document.Page';

    private string $editorId;
    private string $otherId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireLiveWorkspace();
        $userService = $this->objectManager->get(UserService::class);
        $this->editorId = $userService->createUser('editor', 'password', 'Edda', 'Editor', ['Neos.Neos:Editor'])->getId()->value;
        $this->otherId = $userService->createUser('other', 'password', 'Otto', 'Other', ['Neos.Neos:Editor'])->getId()->value;
        $this->addMachineClient('editor-machine', 'editor');
        $this->persistenceManager->persistAll();

        $this->handle(CreateRootNodeAggregateWithNode::create(WorkspaceName::forLive(), NodeAggregateId::fromString('sites'), NodeTypeName::fromString('Neos.Neos:Sites')));
        $this->handle(CreateNodeAggregateWithNode::create(WorkspaceName::forLive(), NodeAggregateId::fromString(self::SITE), NodeTypeName::fromString('Neos.Demo:Document.Homepage'), self::origin(), NodeAggregateId::fromString('sites')));
        $this->createPage('live', self::PAGE, self::SITE);
    }

    #[Test]
    public function createsPublicPrivateAndPersonalWorkspaces(): void
    {
        $token = $this->token('editor-machine', 'workspaces.create workspaces.read');

        $response = $this->post('/api/cr/default/workspaces', $token, ['title' => 'Team', 'visibility' => 'public']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('workspaces/team', $response->getHeaderLine('Location'));
        $workspace = self::json($response);
        self::assertSame(['team', 'shared', 'live', null, true], [$workspace['workspaceName'], $workspace['classification'], $workspace['baseWorkspaceName'], $workspace['ownerUserId'], $workspace['permissions']['manage']]);
        self::assertSame([['group', 'Neos.Neos:AbstractEditor', 'collaborator'], ['user', $this->editorId, 'manager']], $this->roles('team'));

        // the classification's name, no longer a visibility
        self::assertSame(400, $this->post('/api/cr/default/workspaces', $token, ['title' => 'Old', 'visibility' => 'shared'])->getStatusCode());

        $response = $this->post('/api/cr/default/workspaces', $token, ['title' => 'Secret', 'visibility' => 'private']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([['user', $this->editorId, 'manager']], $this->roles('secret'));

        $response = $this->post('/api/cr/default/workspaces', $token, ['classification' => 'personal', 'workspaceName' => 'mine']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['mine', 'personal', 'Edda Editor', $this->editorId], [self::json($response)['workspaceName'], self::json($response)['classification'], self::json($response)['title'], self::json($response)['ownerUserId']]);
        $response = $this->post('/api/cr/default/workspaces', $token, ['classification' => 'personal']);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('The user has a personal workspace mine in the content repository default already', self::json($response)['detail']);

        $response = $this->post('/api/cr/default/workspaces', $token, ['title' => 'Team']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('workspaces/team-1', $response->getHeaderLine('Location'));
        // the field of 2.0, renamed after Workspace's workspaceName
        self::assertSame(400, $this->post('/api/cr/default/workspaces', $token, ['title' => 'Team', 'name' => 'other'])->getStatusCode());
        $response = $this->post('/api/cr/default/workspaces', $token, ['title' => 'Team', 'workspaceName' => 'team']);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        $response = $this->post('/api/cr/default/workspaces', $token, ['title' => 'Team', 'baseWorkspaceName' => 'unknown']);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
    }

    #[Test]
    public function publishesAndDiscardsAllChanges(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.publish workspaces.read');

        $this->createPage('team', 'new-page', self::SITE);
        $response = $this->post('/api/cr/default/workspaces/team/discard', $token, []);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertGreaterThan(0, self::json($response)['numberOfDiscardedChanges']);
        self::assertFalse(self::json($response)['workspace']['hasPublishableChanges']);
        self::assertNull($this->nodeAggregate('team', 'new-page'));

        $this->createPage('team', 'new-page', self::SITE);
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, []);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertGreaterThan(0, self::json($response)['numberOfPublishedChanges']);
        self::assertNotNull($this->nodeAggregate('live', 'new-page'));

        // nothing left
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, []);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(0, self::json($response)['numberOfPublishedChanges']);

        $response = $this->post('/api/cr/default/workspaces/live/publish', $token, []);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
    }

    #[Test]
    public function publishesBySiteAndDocumentsAncestorsFirst(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.publish');

        // the child given first: it needs its new parent in live first
        $this->createPage('team', 'parent-page', self::SITE);
        $this->createPage('team', 'child-page', 'parent-page');
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, ['documentAggregateIds' => ['child-page', 'parent-page']]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertNotNull($this->nodeAggregate('live', 'child-page'));

        // the parent given first: it must not lose its new child while that is kept
        $this->createPage('team', 'other-parent', self::SITE);
        $this->createPage('team', 'other-child', 'other-parent');
        $response = $this->post('/api/cr/default/workspaces/team/discard', $token, ['documentAggregateIds' => ['other-parent', 'other-child']]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertNull($this->nodeAggregate('team', 'other-parent'));

        $this->createPage('team', 'site-page', self::SITE);
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, ['siteAggregateId' => self::SITE]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertNotNull($this->nodeAggregate('live', 'site-page'));

        foreach ([['siteAggregateId' => self::PAGE], ['documentAggregateIds' => ['unknown']], ['documentAggregateIds' => []]] as $invalid) {
            self::assertSame(422, $this->post('/api/cr/default/workspaces/team/publish', $token, $invalid)->getStatusCode(), (string)json_encode($invalid));
        }
    }

    #[Test]
    public function publishesAChangeToAWholeAggregateWithItsClosestDocumentOnly(): void
    {
        $this->createPage('live', 'child-page', self::PAGE);
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.publish workspaces.read');
        $this->handle(ChangeNodeAggregateType::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('child-page'), NodeTypeName::fromString('Neos.Demo:Document.LandingPage'), NodeAggregateTypeChangeChildConstraintConflictResolutionStrategy::STRATEGY_DELETE));
        $changes = self::json($this->get('/api/cr/default/workspaces/team/changes', $token))['data'];
        // the new node type and the tethered node it brings, both in the child page
        self::assertContains(['child-page', 'child-page', null], array_map(static fn (array $change) => [$change['nodeAggregateId'], $change['documentAggregateId'], $change['originDimensionSpacePoint']], $changes));
        self::assertSame(['child-page'], array_values(array_unique(array_column($changes, 'documentAggregateId'))));

        // as listed, not with every ancestor document as Neos' WorkspacePublishingService would
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, ['documentAggregateIds' => [self::PAGE]]);
        self::assertSame(0, self::json($response)['numberOfPublishedChanges'], (string)$response->getBody());
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, ['documentAggregateIds' => ['child-page']]);
        self::assertSame(count($changes), self::json($response)['numberOfPublishedChanges'], (string)$response->getBody());
        self::assertSame('Neos.Demo:Document.LandingPage', $this->nodeAggregate('live', 'child-page')?->nodeTypeName->value);
    }

    #[Test]
    public function aConflictPublishesNoneOfTheSelectedDocuments(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.publish');
        $this->createPage('team', 'unrelated-page', self::SITE);
        $this->createPage('team', 'new-parent', self::SITE);
        $this->createPage('team', 'new-child', 'new-parent');

        // the child can't be published without its new parent: neither is the unrelated page selected with it
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, ['documentAggregateIds' => ['unrelated-page', 'new-child']]);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        $problem = self::json($response);
        self::assertSame('partial', $problem['title']);
        self::assertSame(0, $problem['inaccessibleConflicts']);
        self::assertContains('new-child', array_column($problem['conflicts'], 'nodeAggregateId'));
        self::assertContains('node_has_been_created', array_column($problem['conflicts'], 'typeOfChange'));
        self::assertNull($this->nodeAggregate('live', 'unrelated-page'));
    }

    #[Test]
    public function publishesAndDiscardsDocumentsThatDependOnEachOther(): void
    {
        foreach (['e', 't', 'a', 'd'] as $id) {
            $this->createPage('live', $id, self::PAGE);
        }
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.publish');
        // a new folder, the pages moved into it, a before d, which was moved before: a depends on d (and the folder)
        $moveIntoFolder = function (): void {
            $this->createPage('team', 'folder', self::PAGE);
            foreach (['e' => null, 't' => null, 'd' => null, 'a' => 'd'] as $id => $succeedingSibling) {
                $this->handle(MoveNodeAggregate::create(WorkspaceName::fromString('team'), self::origin()->toDimensionSpacePoint(), NodeAggregateId::fromString($id), RelationDistributionStrategy::STRATEGY_GATHER_ALL, NodeAggregateId::fromString('folder'), null, $succeedingSibling !== null ? NodeAggregateId::fromString($succeedingSibling) : null));
            }
        };
        $selection = ['documentAggregateIds' => ['folder', 'e', 'a', 'd', 't']];

        $moveIntoFolder();
        $response = $this->post('/api/cr/default/workspaces/team/discard', $token, $selection);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertNull($this->nodeAggregate('team', 'folder'));

        $moveIntoFolder();
        $response = $this->post('/api/cr/default/workspaces/team/publish', $token, $selection);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        // the folder (with its tethered content collection) and the four pages moved
        self::assertGreaterThanOrEqual(5, self::json($response)['numberOfPublishedChanges']);
        $children = $this->withoutAuthorizationChecks(fn () => $this->contentRepository()->getContentSubgraph(WorkspaceName::forLive(), self::origin()->toDimensionSpacePoint())->findChildNodes(NodeAggregateId::fromString('folder'), FindChildNodesFilter::create(nodeTypes: self::PAGE_TYPE)));
        self::assertSame(['e', 't', 'a', 'd'], array_map(static fn ($node) => $node->aggregateId->value, iterator_to_array($children)));

        // documents without changes (left) are no error, for publishing and discarding
        foreach (['publish', 'discard'] as $action) {
            $response = $this->post('/api/cr/default/workspaces/team/' . $action, $token, $selection);
            self::assertSame(200, $response->getStatusCode(), $action . ': ' . $response->getBody());
        }
    }

    #[Test]
    public function rebasesWithFailOrForce(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.publish workspaces.read');
        $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Changed'])));
        $this->handle(RemoveNodeAggregate::create(WorkspaceName::forLive(), NodeAggregateId::fromString(self::PAGE), DimensionSpacePoint::fromArray(['language' => 'en_US']), NodeVariantSelectionStrategy::STRATEGY_ALL_VARIANTS));
        self::assertSame('outdated', self::json($this->get('/api/cr/default/workspaces/team', $token))['status']);

        foreach ([$this->post('/api/cr/default/workspaces/team/rebase', $token, []), $this->post('/api/cr/default/workspaces/team/publish', $token, [])] as $response) {
            self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
            $problem = self::json($response);
            self::assertSame('rebase', $problem['title']);
            self::assertSame([self::PAGE, 'node_has_been_deleted'], [$problem['conflicts'][0]['nodeAggregateId'], $problem['conflicts'][0]['reason']]);
            // the title set in the workspace
            self::assertSame('node_has_been_changed', $problem['conflicts'][0]['typeOfChange']);
        }

        $response = $this->post('/api/cr/default/workspaces/team/rebase', $token, ['strategy' => 'force']);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['up_to_date', false], [self::json($response)['status'], self::json($response)['hasPublishableChanges']]);
    }

    #[Test]
    public function changesTheBaseOnlyWithoutChanges(): void
    {
        $this->createTeamWorkspace();
        $this->createTeamWorkspace('Other');
        $token = $this->token('editor-machine', 'workspaces.update');

        $response = $this->put('/api/cr/default/workspaces/other/baseworkspace', $token, ['baseWorkspaceName' => 'team']);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('team', self::json($response)['baseWorkspaceName']);

        $this->createPage('other', 'new-page', self::SITE);
        $response = $this->put('/api/cr/default/workspaces/other/baseworkspace', $token, ['baseWorkspaceName' => 'live']);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        // the current base sends nothing
        self::assertSame(200, $this->put('/api/cr/default/workspaces/other/baseworkspace', $token, ['baseWorkspaceName' => 'team'])->getStatusCode());
        // based on it
        self::assertSame(422, $this->put('/api/cr/default/workspaces/team/baseworkspace', $token, ['baseWorkspaceName' => 'other'])->getStatusCode());
        self::assertSame(422, $this->put('/api/cr/default/workspaces/live/baseworkspace', $token, ['baseWorkspaceName' => 'team'])->getStatusCode());
    }

    #[Test]
    public function deletesWorkspacesWithoutDependantsAndChangesUnlessForced(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.create workspaces.delete workspaces.read');
        self::assertSame(201, $this->post('/api/cr/default/workspaces', $token, ['title' => 'Sub', 'baseWorkspaceName' => 'team'])->getStatusCode());

        $response = $this->delete('/api/cr/default/workspaces/team', $token);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('The workspace team can\'t be deleted, other workspaces are based on it: sub', self::json($response)['detail']);
        self::assertSame(204, $this->delete('/api/cr/default/workspaces/sub', $token)->getStatusCode());

        $this->createPage('team', 'new-page', self::SITE);
        self::assertSame(409, $this->delete('/api/cr/default/workspaces/team', $token)->getStatusCode());
        self::assertSame(204, $this->delete('/api/cr/default/workspaces/team?force=true', $token)->getStatusCode());
        self::assertSame(404, $this->get('/api/cr/default/workspaces/team', $token)->getStatusCode());
        self::assertSame(422, $this->delete('/api/cr/default/workspaces/live', $token)->getStatusCode());
    }

    #[Test]
    public function assignsReplacesAndUnassignsRolesButNotOnesOwn(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.roles workspaces.read');
        $other = '/api/cr/default/workspaces/team/roles/user/' . $this->otherId;

        $response = $this->put($other, $token, ['role' => 'viewer']);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['subject' => ['type' => 'user', 'id' => $this->otherId], 'role' => 'viewer'], self::json($response));
        self::assertSame(200, $this->put($other, $token, ['role' => 'collaborator'])->getStatusCode());
        self::assertContains(['user', $this->otherId, 'collaborator'], $this->roles('team'));
        self::assertSame(204, $this->delete($other, $token)->getStatusCode());
        self::assertSame(404, $this->delete($other, $token)->getStatusCode());
        self::assertNotContains(['user', $this->otherId, 'collaborator'], $this->roles('team'));

        $own = '/api/cr/default/workspaces/team/roles/user/' . $this->editorId;
        self::assertSame(422, $this->put($own, $token, ['role' => 'viewer'])->getStatusCode());
        self::assertSame(422, $this->delete($own, $token)->getStatusCode());
        self::assertSame(200, $this->put($own, $token, ['role' => 'manager'])->getStatusCode());
        self::assertSame(422, $this->put('/api/cr/default/workspaces/team/roles/user/7f0e5f1c-0000-4000-8000-000000000000', $token, ['role' => 'viewer'])->getStatusCode());
    }

    #[Test]
    public function listsChangesByDocumentWithFiltersTotalAndDiff(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.read');
        $this->createPage('team', 'b-page', self::SITE);
        $this->createPage('team', 'a-page', self::SITE);
        $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Changed'])));

        $listing = self::json($this->get('/api/cr/default/workspaces/team/changes', $token));
        // grouped by document: each page with its tethered content collection
        self::assertSame(['a-page', 'a-page', 'b-page', 'b-page', self::PAGE], array_column($listing['data'], 'documentAggregateId'), (string)json_encode($listing['data']));
        self::assertSame(5, $listing['meta']['total']);
        self::assertSame([self::SITE], array_values(array_unique(array_column($listing['data'], 'siteAggregateId'))));
        self::assertArrayNotHasKey('diff', $listing['data'][0]);

        $listing = self::json($this->get('/api/cr/default/workspaces/team/changes?filterByDocument=a-page&limit=1', $token));
        self::assertSame([2, 1], [$listing['meta']['total'], count($listing['data'])]);
        self::assertNotNull($listing['links']['next']);
        // the projection marks created nodes as changed as well
        self::assertSame(4, self::json($this->get('/api/cr/default/workspaces/team/changes?filterByChangeType=created', $token))['meta']['total']);
        self::assertSame(5, self::json($this->get('/api/cr/default/workspaces/team/changes?filterByChangeType=changed', $token))['meta']['total']);
        $listing = self::json($this->get('/api/cr/default/workspaces/team/changes?filterByDocument=' . self::PAGE, $token));
        self::assertSame([self::PAGE], array_column($listing['data'], 'nodeAggregateId'));
        // what the change does, by its node and origin
        $diffPath = '/api/cr/default/workspaces/team/changes/' . self::PAGE . '/diff';
        $response = $this->get($diffPath . '?originDimensionSpacePoint=' . rawurlencode($listing['data'][0]['originDimensionSpacePoint']), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertContains(['name' => 'title', 'old' => self::PAGE, 'new' => 'Changed'], self::json($response)['properties']);
        // no change to the whole aggregate, none of an unknown node
        self::assertSame(404, $this->get($diffPath, $token)->getStatusCode());
        self::assertSame(404, $this->get('/api/cr/default/workspaces/team/changes/unknown-node/diff?originDimensionSpacePoint=' . rawurlencode($listing['data'][0]['originDimensionSpacePoint']), $token)->getStatusCode());
        self::assertSame(400, $this->get($diffPath . '?originDimensionSpacePoint=not-json', $token)->getStatusCode());
        self::assertSame(0, self::json($this->get('/api/cr/default/workspaces/team/changes?filterBySite=other-site', $token))['meta']['total']);

        // the pages without their content collections
        $listing = self::json($this->get('/api/cr/default/workspaces/team/changes?filterByNodeType=Neos.Neos:Document', $token));
        self::assertSame(['a-page', 'b-page', self::PAGE], array_column($listing['data'], 'nodeAggregateId'));
        self::assertSame(400, $this->get('/api/cr/default/workspaces/team/changes?filterByNodeType=Unknown:Type', $token)->getStatusCode());

        // the trash: the deleted pages, their ancestors by listNodeAncestors with includeRemoved
        $this->handle(TagSubtree::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('b-page'), self::origin()->toDimensionSpacePoint(), NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS, SubtreeTag::fromString('removed')));
        $listing = self::json($this->get('/api/cr/default/workspaces/team/changes?filterByChangeType=deleted&filterByNodeType=Neos.Neos:Document', $token));
        // a change per dimension space point the removal covers
        self::assertSame(['b-page'], array_values(array_unique(array_column($listing['data'], 'nodeAggregateId'))));
        $point = rawurlencode($listing['data'][0]['originDimensionSpacePoint']);
        $node = self::json($this->get('/api/cr/default/workspaces/team/nodes/b-page?includeRemoved=true&dimensionSpacePoint=' . $point, $this->token('editor-machine', 'nodes.read')));
        self::assertSame(['removed'], $node['tags']);
        $ancestors = self::json($this->get('/api/cr/default/workspaces/team/nodes/b-page/ancestors?includeRemoved=true&dimensionSpacePoint=' . $point, $this->token('editor-machine', 'nodes.read')))['data'];
        // the site, then the content repository's root
        self::assertSame([self::SITE, 'Neos.Neos:Sites'], [$ancestors[0]['nodeAggregateId'], $ancestors[1]['nodeType']]);
        self::assertCount(2, $ancestors);
    }

    #[Test]
    public function diffsEventsAgainstTheEventsBefore(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.read');
        $this->createPage('team', 'one', self::SITE);
        foreach (['First', 'Second'] as $title) {
            $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('one'), self::origin(), PropertyValuesToWrite::fromArray(['title' => $title])));
        }
        $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Changed'])));
        $this->handle(TagSubtree::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin()->toDimensionSpacePoint(), NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS, SubtreeTag::fromString('disabled')));

        $events = self::json($this->get('/api/cr/default/workspaces/team/events?limit=100', $token))['data'];
        self::assertArrayNotHasKey('diff', $events[0]);
        $diff = fn (array $event): array => self::json($this->get('/api/cr/default/workspaces/team/events/' . $event['sequenceNumber'] . '/diff', $token));
        self::assertNull($diff($events[0])['tags'] ?? null, 'the fork changes nothing');
        $created = array_values(array_filter($events, static fn (array $event) => $event['type'] === 'NodeAggregateWithNodeWasCreated' && $event['payload']['nodeAggregateId'] === 'one'))[0];
        self::assertContains(['name' => 'title', 'old' => null, 'new' => 'one'], $diff($created)['properties']);
        // the value before is the one of the latest event before
        $set = array_values(array_filter($events, static fn (array $event) => $event['type'] === 'NodePropertiesWereSet'));
        self::assertSame(
            [['one', 'First'], ['First', 'Second'], [self::PAGE, 'Changed']],
            array_map(static fn (array $event) => [$diff($event)['properties'][0]['old'], $diff($event)['properties'][0]['new']], $set),
        );
        $tagged = end($events);
        self::assertSame(['SubtreeWasTagged', ['added' => ['disabled'], 'removed' => []]], [$tagged['type'], $diff($tagged)['tags']]);

        // an event of no content stream of the workspace, or of another one
        self::assertSame(404, $this->get('/api/cr/default/workspaces/team/events/' . ($tagged['sequenceNumber'] + 1000) . '/diff', $token)->getStatusCode());
        self::assertSame(404, $this->get('/api/cr/default/workspaces/live/events/' . $tagged['sequenceNumber'] . '/diff', $token)->getStatusCode());
    }

    #[Test]
    public function pagesEventsInBothDirectionsAndRejectsCursorsOfEarlierContentStreams(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.read workspaces.publish');
        $this->createPage('team', 'one', self::SITE);
        $this->createPage('team', 'two', self::SITE);

        $all = self::json($this->get('/api/cr/default/workspaces/team/events?limit=100', $token));
        self::assertSame('ContentStreamWasForked', $all['data'][0]['type']);
        self::assertNotNull($all['meta']['forkedFrom']);
        self::assertNull(self::json($this->get('/api/cr/default/workspaces/live/events', $token))['meta']['forkedFrom']);
        $sequenceNumbers = array_column($all['data'], 'sequenceNumber');
        self::assertGreaterThan(2, count($sequenceNumbers));

        // oldest first, next is always there: the last page has one to poll
        $seen = [];
        $next = '/api/cr/default/workspaces/team/events?limit=2';
        for ($pages = 0; $pages < 20; $pages++) {
            $page = self::json($this->get($next, $token));
            if ($page['data'] === []) {
                break;
            }
            array_push($seen, ...array_column($page['data'], 'sequenceNumber'));
            self::assertNotNull($page['links']['next']);
            $next = substr($page['links']['next'], strlen('http://localhost'));
        }
        self::assertSame($sequenceNumbers, $seen);
        self::assertStringContainsString('after=' . end($sequenceNumbers), $page['links']['next']);

        // newest first, it ends
        $seen = [];
        $next = '/api/cr/default/workspaces/team/events?limit=2&sort=-sequenceNumber';
        do {
            $page = self::json($this->get($next, $token));
            array_push($seen, ...array_column($page['data'], 'sequenceNumber'));
            $next = $page['links']['next'] !== null ? substr($page['links']['next'], strlen('http://localhost')) : null;
        } while ($next !== null);
        self::assertSame(array_reverse($sequenceNumbers), $seen);

        // publishing starts a new content stream: the old cursor is from the one before
        self::assertSame(200, $this->post('/api/cr/default/workspaces/team/publish', $token, [])->getStatusCode());
        $response = $this->get('/api/cr/default/workspaces/team/events?after=' . end($sequenceNumbers), $token);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('Start over without after', self::json($response)['detail']);
        $current = self::json($this->get('/api/cr/default/workspaces/team/events', $token));
        self::assertNotSame($all['meta']['contentStreamId'], $current['meta']['contentStreamId']);
    }

    #[Test]
    public function marksDiffsIncompleteWhereTheValueBeforeIsUnknown(): void
    {
        // Neos.Api.workspaceEvents.diffLookback is 5 in Testing
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.read');
        $this->createPage('team', 'one', self::SITE);
        for ($i = 1; $i <= 6; $i++) {
            $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Title ' . $i])));
        }
        $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('one'), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Later'])));
        $diffs = fn (string $nodeAggregateId, string $sort) => array_map(
            fn (array $event): array => self::json($this->get('/api/cr/default/workspaces/team/events/' . $event['sequenceNumber'] . '/diff', $token)),
            self::json($this->get('/api/cr/default/workspaces/team/events?limit=1&filterByEventType=NodePropertiesWereSet&filterByNodeAggregateId=' . $nodeAggregateId . $sort, $token))['data'],
        );

        // one was created further back than the events looked back at, and live doesn't have it
        [$later] = $diffs('one', '');
        self::assertFalse($later['complete']);
        self::assertSame([['name' => 'title', 'old' => null, 'new' => 'Later']], $later['properties']);
        // the page's title before is the one of an earlier event, or live's
        [$last] = $diffs(self::PAGE, '&sort=-sequenceNumber');
        self::assertSame([true, 'Title 5', 'Title 6'], [$last['complete'], $last['properties'][0]['old'], $last['properties'][0]['new']]);
        [$first] = $diffs(self::PAGE, '');
        self::assertSame([true, self::PAGE, 'Title 1'], [$first['complete'], $first['properties'][0]['old'], $first['properties'][0]['new']]);
    }

    #[Test]
    public function readsAtMostMaxReadEventsPerRequest(): void
    {
        // Neos.Api.workspaceEvents.maxRead is 40 in Testing
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.read');
        $this->createPage('team', 'one', self::SITE);
        for ($i = 1; $i <= 45; $i++) {
            $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Title ' . $i])));
        }
        // the pages of a listing newest first, followed by links.next until it ends
        $pages = function (string $query) use ($token): array {
            $pages = [];
            $next = '/api/cr/default/workspaces/team/events?sort=-sequenceNumber&limit=100&' . $query;
            while ($next !== null && count($pages) < 10) {
                $page = self::json($this->get($next, $token));
                $pages[] = $page['data'];
                $next = $page['links']['next'] !== null ? substr($page['links']['next'], strlen('http://localhost')) : null;
            }
            return $pages;
        };

        $all = $pages('');
        self::assertCount(40, $all[0]);
        $all = array_merge(...$all);
        self::assertGreaterThan(45, count($all));
        $oldestFirst = self::json($this->get('/api/cr/default/workspaces/team/events?limit=100', $token));
        self::assertCount(40, $oldestFirst['data']);
        self::assertStringContainsString('after=' . $oldestFirst['data'][39]['sequenceNumber'], $oldestFirst['links']['next']);

        // the events about one are older than the 40 newest: the first page reads only those and is empty, links.next
        // goes on after them
        $aboutOne = $pages('filterByNodeAggregateId=one');
        self::assertSame([], $aboutOne[0]);
        self::assertSame(
            array_column(array_values(array_filter($all, static fn (array $event) => ($event['payload']['nodeAggregateId'] ?? null) === 'one')), 'sequenceNumber'),
            array_column(array_merge(...$aboutOne), 'sequenceNumber'),
        );
    }

    #[Test]
    public function filtersEventsByTypeNodeDocumentAndTag(): void
    {
        $this->createTeamWorkspace();
        $token = $this->token('editor-machine', 'workspaces.read');
        $this->createPage('team', 'one', self::SITE);
        $this->createPage('team', 'sub', 'one');
        $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('one'), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'First'])));
        $this->handle(SetNodeProperties::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('sub'), self::origin(), PropertyValuesToWrite::fromArray(['title' => 'Sub'])));
        $this->handle(TagSubtree::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString(self::PAGE), self::origin()->toDimensionSpacePoint(), NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS, SubtreeTag::fromString('disabled')));
        $this->handle(TagSubtree::create(WorkspaceName::fromString('team'), NodeAggregateId::fromString('one'), self::origin()->toDimensionSpacePoint(), NodeVariantSelectionStrategy::STRATEGY_ALL_SPECIALIZATIONS, SubtreeTag::fromString('removed')));
        $all = self::json($this->get('/api/cr/default/workspaces/team/events?limit=100', $token))['data'];
        $about = static fn (array $events) => array_map(static fn (array $event) => [$event['type'], $event['payload']['nodeAggregateId'] ?? null], $events);
        $events = fn (string $query) => self::json($this->get('/api/cr/default/workspaces/team/events?limit=100&' . $query, $token))['data'];

        self::assertSame(
            [['SubtreeWasTagged', self::PAGE], ['SubtreeWasTagged', 'one']],
            $about($events('filterByEventType=SubtreeWasTagged,SubtreeWasUntagged')),
        );
        self::assertSame([['NodePropertiesWereSet', 'one'], ['NodePropertiesWereSet', 'sub']], $about($events('filterByEventType=NodePropertiesWereSet')));
        self::assertSame([], $events('filterByEventType=NoSuchEvent'));
        self::assertSame(
            array_values(array_filter($about($all), static fn (array $item) => in_array($item[1], ['one', self::PAGE], true))),
            $about($events('filterByNodeAggregateId=one,' . self::PAGE)),
        );
        // the document itself and its content (e.g. what the page's template created in it), not its child document
        $inOne = $events('filterByDocument=one');
        foreach ([['NodeAggregateWithNodeWasCreated', 'one'], ['NodePropertiesWereSet', 'one'], ['SubtreeWasTagged', 'one']] as $expected) {
            self::assertContains($expected, $about($inOne));
        }
        self::assertNotContains('sub', array_column($about($inOne), 1));
        self::assertSame([['SubtreeWasTagged', 'one']], $about($events('filterByTag=removed')));
        // who deleted the nodes and when: newest first, the tag events of removed of the nodes
        $removed = $events('filterByTag=removed&filterByEventType=SubtreeWasTagged&filterByNodeAggregateId=one,sub,' . self::PAGE . '&sort=-sequenceNumber');
        self::assertSame([['SubtreeWasTagged', 'one']], $about($removed));
        self::assertSame('removed', $removed[0]['payload']['tag']);
        self::assertSame([], $events('filterByTag=removed&filterByNodeAggregateId=' . self::PAGE));
        self::assertSame([], $events('filterByTag=removed&filterByEventType=NodePropertiesWereSet'));

        // filtered pages are full and their links work in both directions
        $expected = array_column(array_values(array_filter($all, static fn (array $event) => ($event['payload']['nodeAggregateId'] ?? null) === 'one')), 'sequenceNumber');
        self::assertGreaterThan(2, count($expected));
        foreach (['', '&sort=-sequenceNumber'] as $sort) {
            $seen = [];
            $next = '/api/cr/default/workspaces/team/events?limit=1&filterByNodeAggregateId=one' . $sort;
            for ($pages = 0; $pages < 10; $pages++) {
                $page = self::json($this->get($next, $token));
                if ($page['data'] === []) {
                    break;
                }
                self::assertCount(1, $page['data']);
                array_push($seen, ...array_column($page['data'], 'sequenceNumber'));
                if ($page['links']['next'] === null) {
                    break;
                }
                self::assertStringContainsString('filterByNodeAggregateId=one', $page['links']['next']);
                $next = substr($page['links']['next'], strlen('http://localhost'));
            }
            self::assertSame($sort === '' ? $expected : array_reverse($expected), $seen, $sort);
        }

        // their schemas reject them
        foreach (['filterByEventType=Not-A-Type', 'filterByEventType=', 'filterByNodeAggregateId=Not_An_Id', 'filterByNodeAggregateId=one,', 'filterByDocument=Not_An_Id', 'filterByTag=Removed', 'filterByTag='] as $query) {
            self::assertSame(400, $this->get('/api/cr/default/workspaces/team/events?' . $query, $token)->getStatusCode(), $query);
        }
        self::assertSame(400, $this->get('/api/cr/default/workspaces/team/events?filterByNodeAggregateId=' . implode(',', array_map(static fn (int $i) => 'node-' . $i, range(1, 101))), $token)->getStatusCode());
    }

    private function createTeamWorkspace(string $title = 'Team'): void
    {
        $response = $this->post('/api/cr/default/workspaces', $this->token('editor-machine', 'workspaces.create'), ['title' => $title]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
    }

    private function createPage(string $workspaceName, string $nodeAggregateId, string $parentNodeAggregateId): void
    {
        $this->handle(CreateNodeAggregateWithNode::create(
            WorkspaceName::fromString($workspaceName),
            NodeAggregateId::fromString($nodeAggregateId),
            NodeTypeName::fromString(self::PAGE_TYPE),
            self::origin(),
            NodeAggregateId::fromString($parentNodeAggregateId),
            initialPropertyValues: PropertyValuesToWrite::fromArray(['title' => $nodeAggregateId, 'uriPathSegment' => $nodeAggregateId]),
        ));
    }

    /**
     * @return array<array{mixed, mixed, mixed}> type, ID and role of each assignment
     */
    private function roles(string $workspaceName): array
    {
        $listing = self::json($this->get('/api/cr/default/workspaces/' . $workspaceName . '/roles', $this->token('editor-machine', 'workspaces.read')));
        return array_map(static fn (array $assignment) => [$assignment['subject']['type'], $assignment['subject']['id'], $assignment['role']], $listing['data']);
    }

    private function nodeAggregate(string $workspaceName, string $nodeAggregateId): ?NodeAggregate
    {
        return $this->withoutAuthorizationChecks(fn () => $this->contentRepository()->getContentGraph(WorkspaceName::fromString($workspaceName))->findNodeAggregateById(NodeAggregateId::fromString($nodeAggregateId)));
    }

    private static function origin(): OriginDimensionSpacePoint
    {
        return OriginDimensionSpacePoint::fromArray(['language' => 'en_US']);
    }
}
