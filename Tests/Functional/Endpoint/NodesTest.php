<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Endpoint;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\Nodes\Response\NodeCreated;
use Neos\Api\Endpoint\Nodes\Schema\DimensionSpacePoint;
use Neos\Api\Endpoint\Nodes\Schema\Node;
use Neos\Api\Endpoint\Nodes\Schema\NodeAggregateId;
use Neos\Api\Endpoint\Nodes\Schema\NodeClassification;
use Neos\Api\Endpoint\Nodes\Schema\NodeTimestamps;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeName;
use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceName;
use Neos\Neos\Domain\Service\UserService;
use PHPUnit\Framework\Attributes\Test;

/**
 * Nodes need a content repository, which the Testing context (SQLite) doesn't have: most tests cover everything up
 * to the content repository lookup, the ones that call requireLiveWorkspaceAndAdministrator() need Testing/Ddev (MariaDB), see
 * ContentRepositoryTestCase
 */
class NodesTest extends ContentRepositoryTestCase
{
    private const array IN_LIVE = ['workspaceName' => 'live', 'dimensionSpacePoint' => '{"language":"en_US"}'];

    protected function setUp(): void
    {
        parent::setUp();
        $userService = $this->objectManager->get(UserService::class);
        $userService->createUser('nobody', 'password', 'Nora', 'Nobody', []);
        $userService->createUser('editor', 'password', 'Edith', 'Editor', ['Neos.Neos:Editor']);
        $this->addMachineClient('nobody-machine', 'nobody');
        $this->addMachineClient('editor-machine', 'editor');
        $this->persistenceManager->persistAll();
    }

    #[Test]
    public function nodesOfUnknownContentRepositoriesAreNotFound(): void
    {
        // every account may read nodes, which ones is up to its node privileges
        $token = $this->token('nobody-machine', 'nodes.read');

        foreach ([self::nodePath('some-node'), self::nodePath('some-node', ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}'])] as $path) {
            $response = $this->get($path, $token);
            self::assertSame(404, $response->getStatusCode(), $path . ': ' . $response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }
    }

    #[Test]
    public function rejectsInvalidParameters(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');
        // their schemas reject them
        self::assertSame(400, $this->get(self::nodePath('Not_An_Id'), $token)->getStatusCode());
        self::assertSame(400, $this->get('/api/cr/Not-An-Id/nodes/some-node', $token)->getStatusCode());
        foreach (['workspaceName' => 'Not A Workspace', 'dimensionSpacePoint' => 'de'] as $name => $value) {
            self::assertSame(400, $this->get(self::nodePath('some-node', [$name => $value]), $token)->getStatusCode(), $name);
        }
    }

    #[Test]
    public function rejectsUnparseableInput(): void
    {
        self::markTestIncomplete('Input that passes the schema but fails in a value object\'s constructor is a 500 until Neos.OpenApi reports it as a 400');

        $token = $this->token('editor-machine', 'nodes.read nodes.create nodes.update');

        // syntax errors before the content repository is looked up
        foreach (['{not json}', '{"language":["de"]}'] as $dimensionSpacePoint) {
            foreach ([self::nodePath('some-node', ['dimensionSpacePoint' => $dimensionSpacePoint]), self::listingPath('some-node/children', ['dimensionSpacePoint' => $dimensionSpacePoint])] as $path) {
                $response = $this->get($path, $token);
                self::assertSame(400, $response->getStatusCode(), $path . ': ' . $response->getBody());
                self::assertStringStartsWith('dimensionSpacePoint is invalid', self::json($response)['detail']);
            }
        }
        $response = $this->get(self::nodePath('some-node', ['include' => 'hasChildren', 'hasChildrenOfNodeType' => '!']), $token);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringStartsWith('hasChildrenOfNodeType is invalid', self::json($response)['detail']);
        $response = $this->patch(self::propertiesPath('some-node', ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{not json}']), $token, ['title' => 'Home']);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringStartsWith('dimensionSpacePoint is invalid', self::json($response)['detail']);

        // in a body as well
        $response = $this->post(self::path('some-node/variants', self::IN_LIVE), $token, ['dimensionSpacePoint' => '{not json}']);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        $response = $this->post(self::path('some-node/copy', self::IN_LIVE), $token, ['parentNodeAggregateId' => 'other-node', 'targetDimensionSpacePoint' => '{not json}']);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
    }

    #[Test]
    public function includesTheReferencesChildrenVariantsAndAncestors(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        self::assertSame(404, $this->get(self::nodePath('some-node', ['include' => 'references,children.references,variants,variants.references,ancestors']), $token)->getStatusCode());

        $response = $this->get(self::nodePath('some-node', ['include' => 'references,parent,children.children,ancestors.references']), $token);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('Can\'t include parent, children.children, ancestors.references, only: references, references.node, children, children.references, children.hasChildren, variants, variants.references, ancestors, hasChildren', self::json($response)['detail']);
        self::assertSame(404, $this->get(self::nodePath('some-node', ['include' => 'hasChildren,children.hasChildren,references.node', 'hasChildrenOfNodeType' => 'Neos.Neos:Document,!Neos.Neos:Shortcut', 'includeRemoved' => 'true']), $token)->getStatusCode());

        // not a list of paths, its schema rejects it
        self::assertSame(400, $this->get(self::nodePath('some-node', ['include' => 'references,']), $token)->getStatusCode());
    }

    #[Test]
    public function rejectsInvalidHasChildrenNodeTypesAndIncludeRemoved(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        // their schemas reject them
        self::assertSame(400, $this->get(self::nodePath('some-node', ['hasChildrenOfNodeType' => '']), $token)->getStatusCode());
        self::assertSame(400, $this->get(self::nodePath('some-node', ['includeRemoved' => 'yes']), $token)->getStatusCode());
    }

    #[Test]
    public function copiesNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.create');
        $path = self::nodePath('some-node') . '/copy';

        $response = $this->post($path . '?workspaceName=user-editor', $token, ['parentNodeAggregateId' => 'other-node', 'succeedingSiblingNodeAggregateId' => 'third-node', 'targetDimensionSpacePoint' => '{"language":"de"}']);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);

        // no default workspace for changes
        self::assertSame(400, $this->post($path, $token, ['parentNodeAggregateId' => 'other-node'])->getStatusCode());
        // their schemas reject them: no parent, not an id, not a point, unknown fields
        foreach ([[], ['parentNodeAggregateId' => 'Not_An_Id'], ['parentNodeAggregateId' => 'other-node', 'targetDimensionSpacePoint' => 'de'], ['parentNodeAggregateId' => 'other-node', 'nodeName' => 'x']] as $body) {
            self::assertSame(400, $this->post($path . '?workspaceName=user-editor', $token, $body)->getStatusCode(), (string)json_encode($body));
        }

        // changing isn't enough, only editors may create nodes
        $response = $this->post($path . '?workspaceName=user-editor', $this->token('editor-machine', 'nodes.update'), ['parentNodeAggregateId' => 'other-node']);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.create', self::json($response)['detail']);
        self::assertSame(403, $this->post($path . '?workspaceName=user-editor', $this->token('nobody-machine', 'nodes.create'), ['parentNodeAggregateId' => 'other-node'])->getStatusCode());
        self::assertSame(401, $this->post($path . '?workspaceName=user-editor', null, ['parentNodeAggregateId' => 'other-node'])->getStatusCode());

        $post = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/copy']['post'];
        self::assertSame('copyNode', $post['operationId']);
        self::assertArrayHasKey('Location', $post['responses']['201']['headers']);
    }

    #[Test]
    public function previewsUriPathSegmentsWithTheReadScope(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        foreach ([[], ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}', 'text' => 'Über uns'], ['text' => '']] as $query) {
            $response = $this->get(self::uriPathSegmentPath('some-node', $query), $token);
            self::assertSame(404, $response->getStatusCode(), (string)json_encode($query) . ': ' . $response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }
        $response = $this->get(self::uriPathSegmentPath('some-node', []), $this->token('nobody-machine', 'me.read'));
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.read', self::json($response)['detail']);
        self::assertSame(401, $this->get(self::uriPathSegmentPath('some-node', []), null)->getStatusCode());

        $operations = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/uripathsegment'];
        self::assertSame(['getNodeUriPathSegment', 'generateNodeUriPathSegment'], [$operations['get']['operationId'], $operations['post']['operationId']]);
    }

    #[Test]
    public function listsNodesOnlyOfKnownContentRepositories(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        foreach (
            [
            self::listingPath('', ['nodeAggregateIds' => 'some-node,other-node', 'filterByNodeType' => 'Neos.Neos:Document', 'offset' => '1', 'limit' => '1']),
            self::listingPath('some-node/children', ['filterByNodeType' => 'Neos.Neos:Document,!Neos.Neos:Shortcut', 'search' => 'neos', 'sort' => '-timestamps.lastModified,properties.title', 'offset' => '50', 'limit' => '100']),
            self::listingPath('some-node/descendants', ['filterByProperty' => 'title *= \'Neos\' AND NOT (hideInMenu = true)', 'include' => 'children.references']),
            self::listingPath('some-node/backreferences', ['referenceName' => 'relatedPages', 'hasChildrenOfNodeType' => 'Neos.Neos:Document']),
            ] as $path
        ) {
            $response = $this->get($path, $token);
            self::assertSame(404, $response->getStatusCode(), $path . ': ' . $response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }

        $paths = self::json($this->get('/api/openapi.json', null))['paths'];
        foreach (['' => 'listNodes', '/{nodeAggregateId}/children' => 'listChildNodes', '/{nodeAggregateId}/descendants' => 'listDescendantNodes', '/{nodeAggregateId}/backreferences' => 'listReferencingNodes'] as $path => $operationId) {
            self::assertSame($operationId, $paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes' . $path]['get']['operationId']);
        }
    }

    #[Test]
    public function rejectsInvalidListingParameters(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        // their schemas reject them, before anything is looked up
        foreach (['children', 'descendants', 'backreferences'] as $listing) {
            foreach (
                [
                ['sort' => 'label'],
                ['sort' => '-timestamps.lastModified,properties.title,label'],
                ['sort' => 'title,'],
                ['filterByNodeType' => ''],
                ['filterByProperty' => ''],
                ['search' => ''],
                ['limit' => '101'],
                ['limit' => '0'],
                ['offset' => '-1'],
                ['dimensionSpacePoint' => 'de'],
                ['include' => 'children,parent'],
                ] as $query
            ) {
                $response = $this->get(self::listingPath('some-node/' . $listing, $query), $token);
                self::assertSame(400, $response->getStatusCode(), $listing . ' ' . (string)json_encode($query) . ': ' . $response->getBody());
            }
            self::assertSame(400, $this->get(self::listingPath('Not_An_Id/' . $listing, []), $token)->getStatusCode(), $listing);
            self::assertSame(400, $this->get(self::listingPath('some-node/' . $listing, [], workspaceName: 'Not_A_Workspace'), $token)->getStatusCode(), $listing);
            $response = $this->get('/api/cr/unknown/workspaces/live/nodes/some-node/' . $listing, $token);
            self::assertSame(404, $response->getStatusCode(), $listing . ' without dimensionSpacePoint: ' . $response->getBody());
        }
        $response = $this->get(self::listingPath('some-node/backreferences', ['referenceName' => '']), $token);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());

        // listNodes needs the ids, at most 100
        foreach (
            [
            [],
            ['nodeAggregateIds' => ''],
            ['nodeAggregateIds' => 'some-node,'],
            ['nodeAggregateIds' => 'Not_An_Id'],
            ['nodeAggregateIds' => implode(',', array_map(static fn (int $i) => 'node-' . $i, range(1, 101)))],
            ['nodeAggregateIds' => 'some-node', 'include' => 'parent'],
            ['nodeAggregateIds' => 'some-node', 'limit' => '0'],
            ] as $query
        ) {
            $response = $this->get(self::listingPath('', $query), $token);
            self::assertSame(400, $response->getStatusCode(), (string)json_encode($query) . ': ' . $response->getBody());
        }
    }

    #[Test]
    public function listingRequiresTheScopeAndAToken(): void
    {
        foreach ([self::listingPath('', ['nodeAggregateIds' => 'some-node']), self::listingPath('some-node/children', []), self::listingPath('some-node/descendants', []), self::listingPath('some-node/backreferences', [])] as $path) {
            $response = $this->get($path, $this->token('nobody-machine', 'me.read'));
            self::assertSame(403, $response->getStatusCode(), $path . ': ' . $response->getBody());
            self::assertStringContainsString('nodes.read', self::json($response)['detail']);

            self::assertSame(401, $this->get($path, null)->getStatusCode(), $path);
        }
    }

    #[Test]
    public function listsChildNodes(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create');
        $pageIds = [$this->createPage($token, $siteNodeId, 'Beta'), $this->createPage($token, $siteNodeId, 'Alpha'), $this->createPage($token, $siteNodeId, 'Gamma')];
        $pages = ['filterByNodeType' => 'Neos.Demo:Document.Page,!Neos.Demo:Document.NotFoundPage'];

        // the site node's children of these node types, in their order
        $response = $this->get(self::listingPath($siteNodeId . '/children', $pages + ['include' => 'hasChildren', 'hasChildrenOfNodeType' => 'Neos.Neos:Document'], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $children = self::json($response);
        self::assertSame($pageIds, array_column($children['data'], 'nodeAggregateId'));
        self::assertSame(3, $children['meta']['total']);
        self::assertContainsOnly('bool', array_column($children['data'], 'hasChildren'));

        // a page of them, sorted
        $sorted = self::json($this->get(self::listingPath($siteNodeId . '/children', $pages + ['sort' => '-properties.title', 'limit' => '1'], 'default'), $token));
        self::assertCount(1, $sorted['data']);
        self::assertSame($children['meta']['total'], $sorted['meta']['total']);
        $titles = array_map(static fn (array $node) => $node['properties']['title'] ?? '', self::json($this->get(self::listingPath($siteNodeId . '/children', $pages + ['sort' => '-properties.title'], 'default'), $token))['data']);
        self::assertSame($titles[0], $sorted['data'][0]['properties']['title'] ?? '');

        // the content repository matches no node for an unknown node type, and finds no child nodes of an unknown node
        $response = $this->get(self::listingPath($siteNodeId . '/children', ['filterByNodeType' => 'Vendor.Unknown:Type'], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([[], 0], [self::json($response)['data'], self::json($response)['meta']['total']]);
        $response = $this->get(self::listingPath($siteNodeId . '/children', $pages + ['include' => 'hasChildren', 'hasChildrenOfNodeType' => 'Vendor.Unknown:Type'], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertNotContains(true, array_column(self::json($response)['data'], 'hasChildren'));
        $response = $this->get(self::listingPath('unknown-node/children', [], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([], self::json($response)['data']);

        $response = $this->get(self::listingPath($siteNodeId . '/children', [], 'default', 'unknown-workspace'), $token);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no workspace unknown-workspace in the content repository default', self::json($response)['detail']);
    }

    #[Test]
    public function listsNodesOnlyInDimensionSpacePointsOfTheContentRepository(): void
    {
        self::markTestIncomplete('Needs ContentRepository::getContentSubgraph() to reject such dimension space points, https://github.com/neos/neos-development-collection/pull/6064');

        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read');

        // the content repository rejects a dimension space point it doesn't have, and the one without dimensions if omitted
        foreach (['' => ['nodeAggregateIds' => $siteNodeId], $siteNodeId . '/children' => [], $siteNodeId . '/descendants' => [], $siteNodeId . '/backreferences' => []] as $listing => $query) {
            $response = $this->get(self::listingPath($listing, $query + ['dimensionSpacePoint' => '{"language":"xx"}'], 'default'), $token);
            self::assertSame(400, $response->getStatusCode(), $listing . ': ' . $response->getBody());
            self::assertSame('There is no dimension space point {"language":"xx"} in the content repository default, GET /cr/default lists its dimensions and their values', self::json($response)['detail']);
            $response = $this->get('/api/cr/default/workspaces/live/nodes' . ($listing !== '' ? '/' . $listing : '') . self::query($query), $token);
            self::assertSame(400, $response->getStatusCode(), $listing . ' without dimensionSpacePoint: ' . $response->getBody());
            self::assertSame('There is no dimension space point {} in the content repository default, GET /cr/default lists its dimensions and their values', self::json($response)['detail']);
        }
    }

    #[Test]
    public function requiresTheScope(): void
    {
        $response = $this->get(self::nodePath('some-node'), $this->token('nobody-machine', 'me.read'));
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.read', self::json($response)['detail']);
    }

    #[Test]
    public function requiresAToken(): void
    {
        self::assertSame(401, $this->get(self::nodePath('some-node'), null)->getStatusCode());
    }

    #[Test]
    public function updatesPropertiesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $body = ['title' => 'Home', 'teaser' => null];

        $response = $this->patch(self::propertiesPath('some-node', ['workspaceName' => 'user-editor']), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        self::assertSame(404, $this->patch(self::propertiesPath('some-node', ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}']), $token, $body)->getStatusCode());

        // no default workspace for changes
        $response = $this->patch(self::propertiesPath('some-node'), $token, $body);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('workspaceName', (string)$response->getBody());

        $parameters = array_column(self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/properties']['patch']['parameters'], null, 'name');
        self::assertTrue($parameters['workspaceName']['required']);
        self::assertFalse($parameters['dimensionSpacePoint']['required'] ?? false);
    }

    #[Test]
    public function rejectsInvalidPropertyUpdates(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $path = self::propertiesPath('some-node', ['workspaceName' => 'user-editor']);

        // the body's schema rejects anything but a map, e.g. a list
        self::assertSame(400, $this->patch($path, $token, ['title', 'Home'])->getStatusCode());
    }

    #[Test]
    public function updatingPropertiesRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::propertiesPath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['title' => 'Home'];

        // reading isn't enough
        $response = $this->patch($path, $this->token('editor-machine', 'nodes.read'), $body);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.update', self::json($response)['detail']);

        // only editors may change nodes
        self::assertSame(403, $this->patch($path, $this->token('nobody-machine', 'nodes.update'), $body)->getStatusCode());

        self::assertSame(401, $this->patch($path, null, $body)->getStatusCode());
    }

    #[Test]
    public function generatesUriPathSegmentsOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');

        $response = $this->post(self::uriPathSegmentPath('some-node', ['workspaceName' => 'user-editor']), $token, ['text' => 'Über uns']);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        // the title if there is no text
        self::assertSame(404, $this->post(self::uriPathSegmentPath('some-node', ['workspaceName' => 'user-editor']), $token, [])->getStatusCode());

        // no default workspace for changes
        self::assertSame(400, $this->post(self::uriPathSegmentPath('some-node', []), $token, [])->getStatusCode());
        // its schema rejects it
        self::assertSame(400, $this->post(self::uriPathSegmentPath('some-node', ['workspaceName' => 'user-editor']), $token, ['text' => 42])->getStatusCode());
    }

    #[Test]
    public function generatingUriPathSegmentsRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::uriPathSegmentPath('some-node', ['workspaceName' => 'user-editor']);

        $response = $this->post($path, $this->token('editor-machine', 'nodes.read'), []);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.update', self::json($response)['detail']);
        self::assertSame(403, $this->post($path, $this->token('nobody-machine', 'nodes.update'), [])->getStatusCode());
        self::assertSame(401, $this->post($path, null, [])->getStatusCode());
    }

    #[Test]
    public function createsNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.create');
        $body = ['nodeType' => 'Neos.Neos:Page', 'parentNodeAggregateId' => 'some-node', 'properties' => ['title' => 'About us']];

        foreach ([['workspaceName' => 'user-editor'], ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}']] as $query) {
            $response = $this->post(self::listPath($query), $token, $body);
            self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }
        $all = $body + ['succeedingSiblingNodeAggregateId' => 'other-node', 'nodeAggregateId' => 'new-node'];
        self::assertSame(404, $this->post(self::listPath(['workspaceName' => 'user-editor']), $token, $all)->getStatusCode());

        // no default workspace for changes
        $response = $this->post(self::listPath([]), $token, $body);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('workspaceName', (string)$response->getBody());

        $post = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/nodes']['post'];
        self::assertSame('createNode', $post['operationId']);
        self::assertArrayHasKey('Location', $post['responses']['201']['headers']);
    }

    #[Test]
    public function rejectsInvalidNewNodes(): void
    {
        $token = $this->token('editor-machine', 'nodes.create');
        $path = self::listPath(['workspaceName' => 'user-editor']);
        $body = ['nodeType' => 'Neos.Neos:Page', 'parentNodeAggregateId' => 'some-node'];

        // the body's schema rejects them: no node type or parent, unknown fields, invalid ids, properties no map
        foreach (
            [
            ['parentNodeAggregateId' => 'some-node'],
            ['nodeType' => 'Neos.Neos:Page'],
            $body + ['nodeName' => 'about-us'],
            ['nodeType' => 'Neos.Neos:Page', 'parentNodeAggregateId' => 'Not_An_Id'],
            $body + ['nodeAggregateId' => 'Not_An_Id'],
            $body + ['properties' => 'title'],
            $body + ['tetheredDescendantNodeAggregateIds' => ['main' => 'Not_An_Id']],
            $body + ['tetheredDescendantNodeAggregateIds' => ['main']],
            ] as $invalid
        ) {
            self::assertSame(400, $this->post($path, $token, $invalid)->getStatusCode(), (string)json_encode($invalid));
        }
    }

    #[Test]
    public function creatingRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::listPath(['workspaceName' => 'user-editor']);
        $body = ['nodeType' => 'Neos.Neos:Page', 'parentNodeAggregateId' => 'some-node'];

        // changing isn't enough
        $response = $this->post($path, $this->token('editor-machine', 'nodes.update'), $body);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.create', self::json($response)['detail']);

        // only editors may create nodes
        self::assertSame(403, $this->post($path, $this->token('nobody-machine', 'nodes.create'), $body)->getStatusCode());

        self::assertSame(401, $this->post($path, null, $body)->getStatusCode());
    }

    #[Test]
    public function deletesNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.delete');

        foreach ([['workspaceName' => 'user-editor'], ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}']] as $query) {
            $response = $this->delete(self::nodePath('some-node', $query), $token);
            self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }

        // no default workspace for changes
        $response = $this->delete(self::nodePath('some-node'), $token);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('workspaceName', (string)$response->getBody());
        self::assertSame(400, $this->delete(self::nodePath('Not_An_Id', ['workspaceName' => 'user-editor']), $token)->getStatusCode());

        $delete = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}']['delete'];
        self::assertSame('deleteNode', $delete['operationId']);
        self::assertArrayHasKey('204', $delete['responses']);
    }

    #[Test]
    public function deletingRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::nodePath('some-node', ['workspaceName' => 'user-editor']);

        // changing isn't enough
        $response = $this->delete($path, $this->token('editor-machine', 'nodes.update'));
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.delete', self::json($response)['detail']);

        // only editors may delete nodes
        self::assertSame(403, $this->delete($path, $this->token('nobody-machine', 'nodes.delete'))->getStatusCode());

        self::assertSame(401, $this->delete($path, null)->getStatusCode());
    }

    #[Test]
    public function tagsNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $workspace = ['workspaceName' => 'user-editor'];

        $response = $this->put(self::tagsPath('some-node', $workspace, 'disabled'), $token, []);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        self::assertSame(404, $this->delete(self::tagsPath('some-node', $workspace, 'disabled'), $token)->getStatusCode());

        // no default workspace for changes
        self::assertSame(400, $this->put(self::tagsPath('some-node', [], 'disabled'), $token, [])->getStatusCode());
        self::assertSame(400, $this->delete(self::tagsPath('some-node', [], 'disabled'), $token)->getStatusCode());

        // removed is up to deleteNode and the trash
        foreach ([$this->put(self::tagsPath('some-node', $workspace, 'removed'), $token, []), $this->delete(self::tagsPath('some-node', $workspace, 'removed'), $token)] as $response) {
            self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        }

        // not a tag, their schemas reject them
        foreach (['Disabled', 'with space', str_repeat('a', 37)] as $tag) {
            self::assertSame(400, $this->put(self::tagsPath('some-node', $workspace, $tag), $token, [])->getStatusCode(), $tag);
            self::assertSame(400, $this->delete(self::tagsPath('some-node', $workspace, $tag), $token)->getStatusCode(), $tag);
        }

        // idempotent like asset tags: PUT on the tag, no POST with a body
        $paths = self::json($this->get('/api/openapi.json', null))['paths'];
        self::assertArrayNotHasKey('/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/tags', $paths);
        self::assertSame(['put', 'delete'], array_keys($paths['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/tags/{tag}']));
        self::assertSame('tagNode', $paths['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/tags/{tag}']['put']['operationId']);
        self::assertArrayNotHasKey('requestBody', $paths['/cr/{contentRepositoryId}/nodes/{nodeAggregateId}/tags/{tag}']['put']);
    }

    #[Test]
    public function taggingRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::tagsPath('some-node', ['workspaceName' => 'user-editor'], 'disabled');

        $response = $this->put($path, $this->token('editor-machine', 'nodes.read'), []);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.update', self::json($response)['detail']);
        self::assertSame(403, $this->delete($path, $this->token('nobody-machine', 'nodes.update'))->getStatusCode());
        self::assertSame(401, $this->put($path, null, [])->getStatusCode());
    }

    #[Test]
    public function restoresNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.delete');

        $response = $this->post(self::restorePath('some-node', ['workspaceName' => 'user-editor']), $token, []);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);

        // no default workspace for changes
        self::assertSame(400, $this->post(self::restorePath('some-node', []), $token, [])->getStatusCode());
        self::assertSame(400, $this->post(self::restorePath('Not_An_Id', ['workspaceName' => 'user-editor']), $token, [])->getStatusCode());
    }

    #[Test]
    public function restoringRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::restorePath('some-node', ['workspaceName' => 'user-editor']);

        $response = $this->post($path, $this->token('editor-machine', 'nodes.update'), []);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.delete', self::json($response)['detail']);
        self::assertSame(403, $this->post($path, $this->token('nobody-machine', 'nodes.delete'), [])->getStatusCode());
        self::assertSame(401, $this->post($path, null, [])->getStatusCode());
    }

    #[Test]
    public function changesNodeTypesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $body = ['nodeType' => 'Neos.Neos:Shortcut'];

        $response = $this->put(self::nodeTypePath('some-node', ['workspaceName' => 'user-editor']), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);

        // no default workspace for changes
        self::assertSame(400, $this->put(self::nodeTypePath('some-node', []), $token, $body)->getStatusCode());
        // their schemas reject them
        foreach ([[], ['nodeType' => ''], $body + ['strategy' => 'delete']] as $invalid) {
            self::assertSame(400, $this->put(self::nodeTypePath('some-node', ['workspaceName' => 'user-editor']), $token, $invalid)->getStatusCode(), (string)json_encode($invalid));
        }
    }

    #[Test]
    public function changingNodeTypesRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::nodeTypePath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['nodeType' => 'Neos.Neos:Shortcut'];

        $response = $this->put($path, $this->token('editor-machine', 'nodes.read'), $body);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.update', self::json($response)['detail']);
        self::assertSame(403, $this->put($path, $this->token('nobody-machine', 'nodes.update'), $body)->getStatusCode());
        self::assertSame(401, $this->put($path, null, $body)->getStatusCode());
    }

    #[Test]
    public function movesNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $path = self::movePath('some-node', ['workspaceName' => 'user-editor']);

        foreach ([['parentNodeAggregateId' => 'other-node'], ['succeedingSiblingNodeAggregateId' => 'other-node'], ['parentNodeAggregateId' => 'other-node', 'succeedingSiblingNodeAggregateId' => 'third-node']] as $body) {
            $response = $this->post($path, $token, $body);
            self::assertSame(404, $response->getStatusCode(), (string)json_encode($body) . ': ' . $response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }

        // no default workspace for changes
        self::assertSame(400, $this->post(self::movePath('some-node', []), $token, ['parentNodeAggregateId' => 'other-node'])->getStatusCode());

        $response = $this->post($path, $token, ['nodeName' => 'x']);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        $response = $this->post($path, $token, ['parentNodeAggregateId' => null]);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('Give parentNodeAggregateId or succeedingSiblingNodeAggregateId, or both', self::json($response)['detail']);
        self::assertSame(400, $this->post($path, $token, ['parentNodeAggregateId' => 'Not_An_Id'])->getStatusCode());
    }

    #[Test]
    public function movingRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::movePath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['parentNodeAggregateId' => 'other-node'];

        $response = $this->post($path, $this->token('editor-machine', 'nodes.read'), $body);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.update', self::json($response)['detail']);
        self::assertSame(403, $this->post($path, $this->token('nobody-machine', 'nodes.update'), $body)->getStatusCode());
        self::assertSame(401, $this->post($path, null, $body)->getStatusCode());
    }

    #[Test]
    public function updatesReferencesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $body = ['relatedPages' => [['nodeAggregateId' => 'other-node']], 'teasers' => []];

        $response = $this->patch(self::referencesPath('some-node', ['workspaceName' => 'user-editor']), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);

        // no default workspace for changes
        self::assertSame(400, $this->patch(self::referencesPath('some-node', []), $token, $body)->getStatusCode());
        // the body's schema rejects anything but a map, e.g. a list
        self::assertSame(400, $this->patch(self::referencesPath('some-node', ['workspaceName' => 'user-editor']), $token, [['nodeAggregateId' => 'other-node']])->getStatusCode());
    }

    #[Test]
    public function updatingReferencesRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::referencesPath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['relatedPages' => []];

        $response = $this->patch($path, $this->token('editor-machine', 'nodes.read'), $body);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.update', self::json($response)['detail']);
        self::assertSame(403, $this->patch($path, $this->token('nobody-machine', 'nodes.update'), $body)->getStatusCode());
        self::assertSame(401, $this->patch($path, null, $body)->getStatusCode());
    }

    #[Test]
    public function createsVariantsOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.create');
        $path = self::variantsPath('some-node', ['workspaceName' => 'user-editor']);

        $response = $this->post($path, $token, ['dimensionSpacePoint' => '{"language":"de"}', 'copyContent' => true]);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);

        // no default workspace for changes
        self::assertSame(400, $this->post(self::variantsPath('some-node', []), $token, ['dimensionSpacePoint' => '{"language":"de"}'])->getStatusCode());
        // their schemas reject them: no target, not a point
        foreach ([[], ['dimensionSpacePoint' => 'de'], ['dimensionSpacePoint' => '{"language":"de"}', 'copyContent' => 'yes']] as $body) {
            self::assertSame(400, $this->post($path, $token, $body)->getStatusCode(), (string)json_encode($body));
        }
    }

    #[Test]
    public function creatingVariantsRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::variantsPath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['dimensionSpacePoint' => '{"language":"de"}'];

        $response = $this->post($path, $this->token('editor-machine', 'nodes.update'), $body);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.create', self::json($response)['detail']);
        self::assertSame(403, $this->post($path, $this->token('nobody-machine', 'nodes.create'), $body)->getStatusCode());
        self::assertSame(401, $this->post($path, null, $body)->getStatusCode());
    }

    #[Test]
    public function listsVariants(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        foreach ([[], ['workspaceName' => 'user-editor', 'include' => 'references,children.references']] as $query) {
            $response = $this->get(self::variantsPath('some-node', $query), $token);
            self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
            self::assertSame('There is no content repository with the ID unknown', self::json($response)['detail']);
        }
        // variants have no variants
        self::assertSame(400, $this->get(self::variantsPath('some-node', ['include' => 'variants']), $token)->getStatusCode());
        self::assertSame(403, $this->get(self::variantsPath('some-node', []), $this->token('nobody-machine', 'me.read'))->getStatusCode());
        self::assertSame(401, $this->get(self::variantsPath('some-node', []), null)->getStatusCode());
    }

    #[Test]
    public function locationsOfNewNodesAndVariantsAreRelativeToTheirOperation(): void
    {
        $node = new Node(
            ContentRepositoryId::fromString('default'),
            WorkspaceName::fromString('user-editor'),
            DimensionSpacePoint::fromString('{"language":"de"}'),
            DimensionSpacePoint::fromString('{"language":"de"}'),
            NodeAggregateId::fromString('new-node'),
            null,
            NodeTypeName::fromString('Neos.Neos:Page'),
            'New',
            NodeClassification::REGULAR,
            false,
            false,
            false,
            [],
            [],
            new NodeTimestamps('2026-10-01T09:30:00+00:00', null, '2026-10-01T09:30:00+00:00', null),
            [],
            null,
            null,
            null,
            null,
            null,
        );
        $query = '?workspaceName=user-editor&dimensionSpacePoint=%7B%22language%22%3A%22de%22%7D';

        $created = NodeCreated::node($node)->headers()['Location'];
        self::assertSame('nodes/new-node' . $query, $created);
        self::assertSame('/api/cr/default/nodes/new-node' . $query, (string)UriResolver::resolve(new Uri('/api/cr/default/nodes?workspaceName=user-editor'), new Uri($created)));

        $variant = NodeCreated::variant($node)->headers()['Location'];
        self::assertSame('../new-node' . $query, $variant);
        self::assertSame('/api/cr/default/nodes/new-node' . $query, (string)UriResolver::resolve(new Uri('/api/cr/default/nodes/new-node/variants?workspaceName=user-editor'), new Uri($variant)));

        $copy = NodeCreated::copy($node)->headers()['Location'];
        self::assertSame('/api/cr/default/nodes/new-node' . $query, (string)UriResolver::resolve(new Uri('/api/cr/default/nodes/original-node/copy?workspaceName=user-editor'), new Uri($copy)));
    }

    #[Test]
    public function writesNodesInAContentRepository(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update');
        $inLive = ['workspaceName' => 'live', 'dimensionSpacePoint' => '{"language":"en_US"}'];

        // a title with nothing to transliterate gets the node type's random uriPathSegment
        $response = $this->post(self::path('', $inLive), $token, ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $siteNodeId, 'properties' => ['title' => '!!!']]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $page = self::json($response);
        $id = $page['nodeAggregateId'];
        self::assertMatchesRegularExpression('/^document-page-\d{3}$/', $page['properties']['uriPathSegment']);
        self::assertSame('nodes/' . $id . '?workspaceName=live&dimensionSpacePoint=%7B%22language%22%3A%22en_US%22%7D', $response->getHeaderLine('Location'));

        // references the node type doesn't declare, before anything is created
        $response = $this->post(self::path('', $inLive), $token, ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $siteNodeId, 'references' => ['unknownReference' => []]]);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());

        $response = $this->get(self::listingPath($siteNodeId . '/children', [], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertContains($id, array_column(self::json($response)['data'], 'nodeAggregateId'));

        // the body's point is no query parameter: a 422
        $response = $this->post(self::path($id . '/variants', $inLive), $token, ['dimensionSpacePoint' => '{"language":"fr"}']);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('dimensionSpacePoint of the body', self::json($response)['detail']);
        $response = $this->post(self::path($id . '/variants', $inLive), $token, ['dimensionSpacePoint' => '{"language":"de"}']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('../' . $id . '?workspaceName=live&dimensionSpacePoint=%7B%22language%22%3A%22de%22%7D', $response->getHeaderLine('Location'));
        self::assertSame('{"language":"de"}', self::json($response)['dimensionSpacePoint']);

        $response = $this->get(self::path($id . '/variants', ['workspaceName' => 'live']), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['{"language":"en_US"}', '{"language":"de"}'], array_column(self::json($response)['data'], 'dimensionSpacePoint'));
        $response = $this->get(self::path($id . '/variants', ['workspaceName' => 'unknown-workspace']), $token);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no workspace unknown-workspace in the content repository default', self::json($response)['detail']);

        // tagging is idempotent, untagging a tag the node doesn't have a 404
        foreach ([1, 2] as $time) {
            $response = $this->put(self::path($id . '/tags/disabled', $inLive), $token, []);
            self::assertSame(200, $response->getStatusCode(), $time . ': ' . $response->getBody());
            self::assertSame(['disabled'], self::json($response)['tags']);
            self::assertTrue(self::json($response)['isHidden']);
        }
        $response = $this->delete(self::path($id . '/tags/disabled', $inLive), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([], self::json($response)['tags']);
        self::assertSame(404, $this->delete(self::path($id . '/tags/disabled', $inLive), $token)->getStatusCode());
    }

    #[Test]
    public function createsTetheredNodesWithTheGivenIds(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create');
        $page = ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $siteNodeId, 'properties' => ['title' => 'Tethered']];

        $response = $this->post(self::path('', self::IN_LIVE), $token, $page + ['tetheredDescendantNodeAggregateIds' => ['main' => 'known-main']]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('known-main', $this->mainCollection($token, self::json($response)['nodeAggregateId']));
        // content can go into it right away
        $response = $this->post(self::path('', self::IN_LIVE), $token, ['nodeType' => 'Neos.Demo:Content.Text', 'parentNodeAggregateId' => 'known-main']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());

        // the content repository checks none of these
        foreach (
            [
            ['sidebar' => 'some-sidebar'],
            ['main/' => 'some-main'],
            ['main' => 'own-id'],
            ] as $invalid
        ) {
            $response = $this->post(self::path('', self::IN_LIVE), $token, $page + ['nodeAggregateId' => 'own-id', 'tetheredDescendantNodeAggregateIds' => $invalid]);
            self::assertSame(422, $response->getStatusCode(), (string)json_encode($invalid) . ': ' . $response->getBody());
        }
        self::assertSame(404, $this->get(self::path('own-id', self::IN_LIVE), $token)->getStatusCode());

        $response = $this->post(self::path('', self::IN_LIVE), $token, $page + ['tetheredDescendantNodeAggregateIds' => ['main' => 'known-main']]);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('tetheredDescendantNodeAggregateIds', self::json($response)['detail']);
    }

    #[Test]
    public function readsWhetherNodesHaveChildrenTheirOriginAndReferencedNodes(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update');
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');

        $response = $this->get(self::path($parent, self::IN_LIVE + ['include' => 'hasChildren,children.hasChildren', 'hasChildrenOfNodeType' => 'Neos.Neos:Document']), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $node = self::json($response);
        self::assertTrue($node['hasChildren']);
        // the main collection and the child page, neither has child documents
        self::assertSame(['main' => false, $child => false], array_column(array_map(static fn (array $child) => [$child['name'] ?? $child['nodeAggregateId'], $child['hasChildren']], $node['children']), 1, 0));
        self::assertNull($node['references']);

        // all child nodes by default: the main collection
        self::assertTrue(self::json($this->get(self::path($child, self::IN_LIVE + ['include' => 'hasChildren']), $token))['hasChildren']);
        self::assertFalse(self::json($this->get(self::path($child, self::IN_LIVE + ['include' => 'hasChildren', 'hasChildrenOfNodeType' => 'Neos.Neos:Document']), $token))['hasChildren']);
        self::assertNull(self::json($this->get(self::path($child, self::IN_LIVE), $token))['hasChildren']);
        $response = $this->get(self::path($child, self::IN_LIVE + ['include' => 'hasChildren', 'hasChildrenOfNodeType' => 'Vendor.Unknown:Type']), $token);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('There is no node type Vendor.Unknown:Type (hasChildrenOfNodeType)', self::json($response)['detail']);

        // listChildNodes as well
        $response = $this->get(self::listingPath($siteNodeId . '/children', ['filterByNodeType' => 'Neos.Demo:Document.Page,!Neos.Demo:Document.NotFoundPage', 'include' => 'hasChildren', 'hasChildrenOfNodeType' => 'Neos.Neos:Document'], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([$parent => true], array_column(self::json($response)['data'], 'hasChildren', 'nodeAggregateId'));

        // the origin of what is shown: en_GB falls back to en_US
        $node = self::json($this->get(self::path($child, ['workspaceName' => 'live', 'dimensionSpacePoint' => '{"language":"en_GB"}']), $token));
        self::assertSame(['{"language":"en_GB"}', '{"language":"en_US"}', true], [$node['dimensionSpacePoint'], $node['originDimensionSpacePoint'], $node['isShineThrough']]);
        self::assertSame('{"language":"en_US"}', self::json($this->get(self::path($child, self::IN_LIVE), $token))['originDimensionSpacePoint']);

        // the referenced nodes with include=references.node
        $response = $this->patch(self::path($siteNodeId . '/references', self::IN_LIVE), $token, ['metaNavigationItems' => [['nodeAggregateId' => $child], ['nodeAggregateId' => $parent]]]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertArrayNotHasKey('node', self::json($response)['references']['metaNavigationItems'][0]);
        $references = self::json($this->get(self::path($siteNodeId, self::IN_LIVE + ['include' => 'references.node']), $token))['references']['metaNavigationItems'];
        self::assertSame([$child, $parent], array_column($references, 'nodeAggregateId'));
        self::assertSame([$child, 'Child', null, null], [$references[0]['node']['nodeAggregateId'], $references[0]['node']['label'], $references[0]['node']['references'], $references[0]['node']['children']]);
    }

    #[Test]
    public function listsNodesByTheirIds(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.delete');
        $first = $this->createPage($token, $siteNodeId, 'First');
        $second = $this->createPage($token, $siteNodeId, 'Second');
        $deleted = $this->createPage($token, $siteNodeId, 'Deleted');
        self::assertSame(204, $this->delete(self::path($deleted, self::IN_LIVE), $token)->getStatusCode());
        $main = $this->mainCollection($token, $first);

        // in the order of the ids, each once, unknown and deleted ones left out
        $response = $this->get(self::listingPath('', ['nodeAggregateIds' => implode(',', [$second, 'unknown-node', $first, $deleted, $second, $main]), 'include' => 'ancestors'], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $listing = self::json($response);
        self::assertSame([$second, $first, $main], array_column($listing['data'], 'nodeAggregateId'));
        self::assertSame(['Second', 'First'], [$listing['data'][0]['label'], $listing['data'][1]['label']]);
        self::assertSame(3, $listing['meta']['total']);
        self::assertSame([$siteNodeId], array_column($listing['data'][0]['ancestors'], 'nodeAggregateId'));
        // without a limit, as many as there are ids: all on one page
        self::assertStringContainsString('limit=5', $listing['links']['self']);
        self::assertNull($listing['links']['next']);

        // with filterByNodeType and paged
        $ids = implode(',', [$second, $first, $main]);
        $listing = self::json($this->get(self::listingPath('', ['nodeAggregateIds' => $ids, 'filterByNodeType' => 'Neos.Neos:Document', 'limit' => '1', 'offset' => '1'], 'default'), $token));
        self::assertSame([$first], array_column($listing['data'], 'nodeAggregateId'));
        self::assertSame(2, $listing['meta']['total']);
        self::assertNull($listing['links']['next']);
        // an unknown node type matches none
        $response = $this->get(self::listingPath('', ['nodeAggregateIds' => $ids, 'filterByNodeType' => 'Vendor.Unknown:Type'], 'default'), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([], self::json($response)['data']);
    }

    #[Test]
    public function documentsTheItemsOfReferences(): void
    {
        $node = self::json($this->get('/api/openapi.json', null))['components']['schemas']['Node'];
        $references = $node['properties']['references']['anyOf'][0];
        $reference = $references['additionalProperties']['items'];
        self::assertSame(['nodeAggregateId', 'properties', 'node'], array_keys($reference['properties']));
        self::assertSame(['nodeAggregateId', 'properties'], $reference['required']);
        $referencedNode = $reference['properties']['node']['anyOf'][0];
        self::assertSame(array_keys($node['properties']), array_keys($referencedNode['properties']));
        self::assertSame(['type' => 'null'], $referencedNode['properties']['references']);
    }

    #[Test]
    public function readsDeletedNodesOnlyWithIncludeRemoved(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.delete');
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');
        self::assertSame(204, $this->delete(self::path($parent, self::IN_LIVE), $token)->getStatusCode());

        self::assertSame(404, $this->get(self::path($child, self::IN_LIVE), $token)->getStatusCode());
        $response = $this->get(self::path($parent, self::IN_LIVE + ['includeRemoved' => 'true', 'include' => 'children,ancestors,hasChildren']), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $node = self::json($response);
        self::assertSame(['removed'], $node['tags']);
        self::assertTrue($node['hasChildren']);
        // what is below and above it as well
        self::assertContains($child, array_column($node['children'], 'nodeAggregateId'));
        self::assertSame([$siteNodeId], array_column($node['ancestors'], 'nodeAggregateId'));
        $child = self::json($this->get(self::path($child, self::IN_LIVE + ['includeRemoved' => '1']), $token));
        self::assertSame([[], ['removed']], [$child['tags'], $child['inheritedTags']]);

        // the listings leave them out
        self::assertSame([], self::json($this->get(self::listingPath($siteNodeId . '/children', ['filterByNodeType' => 'Neos.Demo:Document.Page,!Neos.Demo:Document.NotFoundPage'], 'default'), $token))['data']);
    }

    #[Test]
    public function findsDescendantsByLevelAndPosition(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update nodes.delete');
        $trackA = $this->createPage($token, $siteNodeId, 'Track A');
        $other = $this->createPage($token, $trackA, 'Other');
        $spot = $this->createPage($token, $trackA, 'Spot track');
        $deep = $this->createPage($token, $spot, 'Deep Track');
        $this->createPage($token, $other, 'Elsewhere');
        $hidden = $this->createPage($token, $siteNodeId, 'Hidden track');
        $child = $this->createPage($token, $hidden, 'Child track');
        $deleted = $this->createPage($token, $siteNodeId, 'Deleted track');
        $trackB = $this->createPage($token, $siteNodeId, 'Track B');
        self::assertSame(200, $this->put(self::path($hidden . '/tags/disabled', self::IN_LIVE), $token, [])->getStatusCode());
        self::assertSame(204, $this->delete(self::path($deleted, self::IN_LIVE), $token)->getStatusCode());

        $list = function (array $query) use ($token, $siteNodeId): array {
            $response = $this->get(self::listingPath(($query['below'] ?? $siteNodeId) . '/descendants', array_diff_key($query, ['below' => true]) + ['filterByNodeType' => 'Neos.Demo:Document.Page'], 'default'), $token);
            self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
            $listing = self::json($response);
            return [array_column($listing['data'], 'nodeAggregateId'), $listing['meta']['total']];
        };
        $title = ['filterByProperty' => 'title *=~ \'track\''];

        // by level, then position: the second child of one page after the first child of another; hidden ones for whom
        // may see them, deleted ones not
        self::assertSame([[$trackA, $hidden, $trackB, $child, $spot, $deep], 6], $list($title));
        self::assertSame([[$spot, $deep], 6], $list($title + ['offset' => '4', 'limit' => '2']));
        self::assertSame([[], 6], $list($title + ['offset' => '6']));
        self::assertSame([[$trackA, $trackB, $deep], 3], $list(['filterByProperty' => 'title *= \'Track\'']));
        self::assertSame([[$spot, $deep], 2], $list($title + ['below' => $trackA]));
        self::assertSame([[], 0], $list($title + ['below' => $deep]));
        // sorted
        self::assertSame([[$trackB, $trackA, $spot, $hidden, $deep, $child], 6], $list($title + ['sort' => '-properties.title']));
    }

    #[Test]
    public function listsVariantsWithTheDimensionSpacePointsTheNodeCovers(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create');
        $page = $this->createPage($token, $siteNodeId, 'Page');

        $meta = self::json($this->get(self::path($page . '/variants', ['workspaceName' => 'live']), $token))['meta'];
        // en_GB falls back to en_US
        self::assertSame(1, $meta['total']);
        self::assertEqualsCanonicalizing(['{"language":"en_US"}', '{"language":"en_GB"}'], $meta['coveredDimensionSpacePoints']);

        self::assertSame(201, $this->post(self::path($page . '/variants', self::IN_LIVE), $token, ['dimensionSpacePoint' => '{"language":"de"}'])->getStatusCode());
        $meta = self::json($this->get(self::path($page . '/variants', ['workspaceName' => 'live']), $token))['meta'];
        self::assertSame(2, $meta['total']);
        self::assertEqualsCanonicalizing(['{"language":"en_US"}', '{"language":"en_GB"}', '{"language":"de"}'], $meta['coveredDimensionSpacePoints']);
        $all = self::json($this->get('/api/cr/default', $this->token('admin-machine', 'contentrepositories.read')))['dimensionSpacePoints'];
        // in the order of the variation graph
        self::assertSame($all, array_values(array_intersect($all, $meta['coveredDimensionSpacePoints'])));
    }

    #[Test]
    public function copiesNodesWithEverythingBelowThem(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update');
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');
        $sibling = $this->createPage($token, $siteNodeId, 'Sibling');

        $response = $this->post(self::path($parent . '/copy', self::IN_LIVE), $token, ['parentNodeAggregateId' => $siteNodeId, 'succeedingSiblingNodeAggregateId' => $sibling]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $copy = self::json($response);
        self::assertNotSame($parent, $copy['nodeAggregateId']);
        self::assertSame('../' . $copy['nodeAggregateId'] . '?workspaceName=live&dimensionSpacePoint=%7B%22language%22%3A%22en_US%22%7D', $response->getHeaderLine('Location'));
        // the uriPathSegment of the original is taken by it
        self::assertSame(['Parent', 'parent-1'], [$copy['properties']['title'], $copy['properties']['uriPathSegment']]);
        $children = self::json($this->get(self::path($copy['nodeAggregateId'], self::IN_LIVE + ['include' => 'children']), $token))['children'];
        $copiedChild = array_values(array_filter($children, static fn (array $node) => $node['nodeType'] === 'Neos.Demo:Document.Page'));
        self::assertSame(['Child'], array_column($copiedChild, 'label'));
        self::assertNotSame($child, $copiedChild[0]['nodeAggregateId']);
        // before the sibling
        $order = array_column(self::json($this->get(self::listingPath($siteNodeId . '/children', ['filterByNodeType' => 'Neos.Demo:Document.Page,!Neos.Demo:Document.NotFoundPage'], 'default'), $token))['data'], 'nodeAggregateId');
        self::assertSame([$parent, $copy['nodeAggregateId'], $sibling], $order);

        // into another dimension space point
        $response = $this->post(self::path($child . '/copy', self::IN_LIVE), $token, ['parentNodeAggregateId' => $siteNodeId, 'targetDimensionSpacePoint' => '{"language":"de"}']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['{"language":"de"}', '{"language":"de"}', 'Child'], [self::json($response)['dimensionSpacePoint'], self::json($response)['originDimensionSpacePoint'], self::json($response)['label']]);

        foreach (
            [
            ['parentNodeAggregateId' => 'unknown-node'],
            ['parentNodeAggregateId' => $siteNodeId, 'succeedingSiblingNodeAggregateId' => $child],
            ['parentNodeAggregateId' => $siteNodeId, 'targetDimensionSpacePoint' => '{"language":"fr"}'],
            // a content collection doesn't allow pages
            ['parentNodeAggregateId' => $this->mainCollection($token, $parent)],
            ] as $body
        ) {
            $response = $this->post(self::path($parent . '/copy', self::IN_LIVE), $token, $body);
            self::assertSame(422, $response->getStatusCode(), (string)json_encode($body) . ': ' . $response->getBody());
        }
        self::assertSame(404, $this->post(self::path('unknown-node/copy', self::IN_LIVE), $token, ['parentNodeAggregateId' => $siteNodeId])->getStatusCode());
    }

    #[Test]
    public function previewsUriPathSegmentsInTheLanguageOfTheDimensionSpacePoint(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create');
        $page = $this->createPage($token, $siteNodeId, 'Über uns');
        self::assertSame(201, $this->post(self::path($page . '/variants', self::IN_LIVE), $token, ['dimensionSpacePoint' => '{"language":"de"}'])->getStatusCode());
        $inGerman = ['workspaceName' => 'live', 'dimensionSpacePoint' => '{"language":"de"}'];

        self::assertSame(['uriPathSegment' => 'ueber-uns'], self::json($this->get(self::path($page . '/uripathsegment', $inGerman), $token)));
        self::assertSame(['uriPathSegment' => 'uber-uns'], self::json($this->get(self::path($page . '/uripathsegment', self::IN_LIVE), $token)));
        self::assertSame(['uriPathSegment' => 'groesse'], self::json($this->get(self::path($page . '/uripathsegment', $inGerman + ['text' => 'Größe']), $token)));
        self::assertSame(['uriPathSegment' => 'ueber-uns'], self::json($this->get(self::path($page . '/uripathsegment', $inGerman + ['text' => ' ']), $token)));
        $response = $this->get(self::path($page . '/uripathsegment', $inGerman + ['text' => '!!!']), $token);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        // nothing was set
        self::assertSame('uber-uns', self::json($this->get(self::path($page, $inGerman), $token))['properties']['uriPathSegment']);
        // as generateNodeUriPathSegment, only for documents with a uriPathSegment
        $response = $this->get(self::path($this->mainCollection($token, $page) . '/uripathsegment', self::IN_LIVE + ['text' => 'Main']), $token);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('no document with a uriPathSegment property', self::json($response)['detail']);
    }

    /**
     * A Neos.Demo page below the parent in live and en_US, its title the given one
     */
    private function createPage(string $token, string $parentNodeAggregateId, string $title): string
    {
        $response = $this->post(self::path('', self::IN_LIVE), $token, ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $parentNodeAggregateId, 'properties' => ['title' => $title]]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        return self::json($response)['nodeAggregateId'];
    }

    private function mainCollection(string $token, string $pageNodeAggregateId): string
    {
        $children = self::json($this->get(self::path($pageNodeAggregateId, self::IN_LIVE + ['include' => 'children']), $token))['children'];
        return array_column($children, 'nodeAggregateId', 'name')['main'];
    }

    /**
     * The content repository with live, and an administrator to create the site
     */
    private function requireLiveWorkspaceAndAdministrator(): void
    {
        $this->requireLiveWorkspace();
        $this->objectManager->get(UserService::class)->createUser('admin', 'password', 'Ada', 'Admin', ['Neos.Neos:Administrator']);
        $this->addMachineClient('admin-machine', 'admin');
        $this->persistenceManager->persistAll();
    }

    /**
     * The site node of a new Neos.Demo site in live
     */
    private function siteNodeId(): string
    {
        $response = $this->post('/api/sites', $this->token('admin-machine', 'sites.create'), ['packageKey' => 'Neos.Demo', 'name' => 'Nodes Test', 'nodeTypeName' => 'Neos.Demo:Document.Homepage', 'nodeName' => 'nodes-test']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $siteNodeId = self::json($response)['nodeAggregateId'];
        self::assertIsString($siteNodeId);
        return $siteNodeId;
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function path(string $below, array $query): string
    {
        return '/api/cr/default/nodes' . ($below !== '' ? '/' . $below : '') . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function listPath(array $query): string
    {
        return '/api/cr/unknown/nodes' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function listingPath(string $listing, array $query, string $contentRepositoryId = 'unknown', string $workspaceName = 'live'): string
    {
        return '/api/cr/' . $contentRepositoryId . '/workspaces/' . $workspaceName . '/nodes' . ($listing !== '' ? '/' . $listing : '') . self::query($query + ['dimensionSpacePoint' => '{"language":"en_US"}']);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function nodePath(string $nodeAggregateId, array $query = []): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function propertiesPath(string $nodeAggregateId, array $query = []): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/properties' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function tagsPath(string $nodeAggregateId, array $query, ?string $tag = null): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/tags' . ($tag !== null ? '/' . rawurlencode($tag) : '') . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function restorePath(string $nodeAggregateId, array $query): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/restore' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function uriPathSegmentPath(string $nodeAggregateId, array $query): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/uripathsegment' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function nodeTypePath(string $nodeAggregateId, array $query): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/nodetype' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function movePath(string $nodeAggregateId, array $query): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/move' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function referencesPath(string $nodeAggregateId, array $query): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/references' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function variantsPath(string $nodeAggregateId, array $query): string
    {
        return '/api/cr/unknown/nodes/' . rawurlencode($nodeAggregateId) . '/variants' . self::query($query);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function query(array $query): string
    {
        return $query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '';
    }
}
