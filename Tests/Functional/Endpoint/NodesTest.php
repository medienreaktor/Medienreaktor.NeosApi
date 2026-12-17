<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Endpoint;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\Nodes\Response\NodeCreatedResponse;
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

        // the content repository registry's message
        foreach ([self::nodePath('some-node'), self::nodePath('some-node', ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}']), self::listPath([])] as $path) {
            $response = $this->get($path, $token);
            self::assertSame(404, $response->getStatusCode(), $path . ': ' . $response->getBody());
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }
    }

    #[Test]
    public function rejectsInvalidParameters(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');
        // their schemas reject them
        self::assertSame(400, $this->get(self::nodePath('Not_An_Id'), $token)->getStatusCode());
        self::assertSame(400, $this->get('/api/cr/Not-An-Id/workspaces/live/nodes/some-node?dimensionSpacePoint=%7B%7D', $token)->getStatusCode());
        foreach (['workspaceName' => 'Not A Workspace', 'dimensionSpacePoint' => 'de'] as $name => $value) {
            self::assertSame(400, $this->get(self::nodePath('some-node', [$name => $value]), $token)->getStatusCode(), $name);
            self::assertSame(400, $this->get(self::listPath([$name => $value]), $token)->getStatusCode(), $name);
        }

        // DimensionSpacePoint's constructor rejects them while the parameter is read, before the content repository is looked up
        foreach (['{not json}', '{"language":["de"]}'] as $dimensionSpacePoint) {
            foreach ([self::nodePath('some-node', ['dimensionSpacePoint' => $dimensionSpacePoint]), self::listPath(['dimensionSpacePoint' => $dimensionSpacePoint])] as $path) {
                $response = $this->get($path, $token);
                self::assertSame(400, $response->getStatusCode(), $path . ': ' . $response->getBody());
                self::assertSame('/query/dimensionSpacePoint', self::json($response)['issues'][0]['pointer']);
            }
        }
    }

    #[Test]
    public function listsWhatIsRelatedToANodeByOperationsOfItsOwn(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        foreach (['children', 'descendants', 'ancestors', 'references', 'backreferences', 'variants'] as $relation) {
            $response = $this->get(self::relatedPath('some-node', $relation, ['includeRemoved' => 'true']), $token);
            self::assertSame(404, $response->getStatusCode(), $relation . ': ' . $response->getBody());
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }
        $paths = self::json($this->get('/api/openapi.json', null))['paths'];
        self::assertSame(
            ['listNodeChildren', 'listNodeDescendants', 'listNodeAncestors', 'listNodeReferences', 'listNodeBackReferences', 'listNodeVariants'],
            array_map(static fn (string $relation) => $paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/' . $relation]['get']['operationId'], ['children', 'descendants', 'ancestors', 'references', 'backreferences', 'variants']),
        );
        // a node has no include, nor what it would include
        self::assertArrayNotHasKey('include', array_column($paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}']['get']['parameters'], null, 'name'));
        self::assertSame([], array_intersect(['references', 'children', 'variants', 'ancestors'], array_keys(self::json($this->get('/api/openapi.json', null))['components']['schemas']['Node']['properties'])));
    }

    #[Test]
    public function rejectsInvalidIncludeRemoved(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        // its schema rejects it
        self::assertSame(400, $this->get(self::nodePath('some-node', ['includeRemoved' => 'yes']), $token)->getStatusCode());
        self::assertSame(400, $this->get(self::listPath(['includeRemoved' => 'yes']), $token)->getStatusCode());
        self::assertSame(404, $this->get(self::listPath(['includeRemoved' => '1']), $token)->getStatusCode());
    }

    #[Test]
    public function copiesNodesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.create');
        $path = '/api/cr/unknown/workspaces/user-editor/nodes/some-node/copy';

        $response = $this->post($path . '?dimensionSpacePoint=%7B%7D', $token, ['parentNodeAggregateId' => 'other-node', 'succeedingSiblingNodeAggregateId' => 'third-node', 'targetDimensionSpacePoint' => '{"language":"de"}']);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->post($path, $token, ['parentNodeAggregateId' => 'other-node'])->getStatusCode());
        // their schemas reject them: no parent, not an id, not a point, unknown fields
        foreach ([[], ['parentNodeAggregateId' => 'Not_An_Id'], ['parentNodeAggregateId' => 'other-node', 'targetDimensionSpacePoint' => 'de'], ['parentNodeAggregateId' => 'other-node', 'nodeName' => 'x']] as $body) {
            self::assertSame(400, $this->post($path . '?dimensionSpacePoint=%7B%7D', $token, $body)->getStatusCode(), (string)json_encode($body));
        }

        // changing isn't enough, only editors may create nodes
        $response = $this->post($path . '?dimensionSpacePoint=%7B%7D', $this->token('editor-machine', 'nodes.update'), ['parentNodeAggregateId' => 'other-node']);
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.create', self::json($response)['detail']);
        self::assertSame(403, $this->post($path . '?dimensionSpacePoint=%7B%7D', $this->token('nobody-machine', 'nodes.create'), ['parentNodeAggregateId' => 'other-node'])->getStatusCode());
        self::assertSame(401, $this->post($path . '?dimensionSpacePoint=%7B%7D', null, ['parentNodeAggregateId' => 'other-node'])->getStatusCode());

        $post = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/copy']['post'];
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
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }
        $response = $this->get(self::uriPathSegmentPath('some-node', []), $this->token('nobody-machine', 'me.read'));
        self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('nodes.read', self::json($response)['detail']);
        self::assertSame(401, $this->get(self::uriPathSegmentPath('some-node', []), null)->getStatusCode());

        $operations = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/uripathsegment'];
        self::assertSame(['getNodeUriPathSegment', 'generateNodeUriPathSegment'], [$operations['get']['operationId'], $operations['post']['operationId']]);
    }

    #[Test]
    public function filtersNodes(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        // valid ones get as far as the content repository lookup
        foreach (
            [
            [self::listPath([]), []],
            [self::listPath([]), ['filterByNodeType' => 'Neos.Neos:Document,!Neos.Neos:Shortcut', 'search' => 'neos']],
            [self::listPath([]), ['nodeAggregateIds' => 'some-node,other-node', 'filterByNodeType' => 'Neos.Neos:Document']],
            [self::relatedPath('some-node', 'children'), ['filterByNodeType' => 'Neos.Neos:Document', 'filterByProperty' => 'title *= \'Neos\'', 'search' => 'neos', 'sort' => 'properties.title']],
            [self::relatedPath('some-node', 'descendants'), ['filterByNodeType' => 'Neos.Neos:Document', 'search' => 'neos']],
            [self::relatedPath('some-node', 'ancestors'), ['filterByNodeType' => 'Neos.Neos:Document']],
            [self::relatedPath('some-node', 'references'), ['filterByName' => 'relatedPages', 'filterByNodeType' => 'Neos.Neos:Document']],
            [self::relatedPath('some-node', 'backreferences'), ['filterByName' => 'relatedPages', 'search' => 'neos']],
            ] as [$path, $query]
        ) {
            $response = $this->get($path . (str_contains($path, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986), $token);
            self::assertSame(404, $response->getStatusCode(), $path . ' ' . json_encode($query) . ': ' . $response->getBody());
        }

        // their schemas reject them: not an aggregate id, empty strings, too many ids
        foreach (
            [
            ['filterByNodeType' => ''],
            ['filterByProperty' => ''],
            ['search' => ''],
            ['nodeAggregateIds' => ''],
            ['nodeAggregateIds' => 'some-node,'],
            ['nodeAggregateIds' => 'Not_An_Id'],
            ['nodeAggregateIds' => implode(',', array_map(static fn (int $i) => 'node-' . $i, range(1, 101)))],
            ] as $query
        ) {
            self::assertSame(400, $this->get(self::listPath($query), $token)->getStatusCode(), (string)json_encode($query));
        }
        self::assertSame(400, $this->get(self::relatedPath('some-node', 'references', ['filterByName' => '']), $token)->getStatusCode());
    }

    #[Test]
    public function rejectsInvalidFiltersSortsAndPages(): void
    {
        $token = $this->token('nobody-machine', 'nodes.read');

        foreach ([self::listPath(...), static fn (array $query) => self::relatedPath('some-node', 'children', $query)] as $path) {
            // an empty node type name doesn't match NodeTypeCriteria's pattern, before the content repository is looked up
            foreach (['!', 'Neos.Neos:Document,!', 'Neos.Neos:Document,'] as $nodeTypes) {
                $response = $this->get($path(['filterByNodeType' => $nodeTypes]), $token);
                self::assertSame(400, $response->getStatusCode(), $nodeTypes . ': ' . $response->getBody());
                self::assertSame('/query/filterByNodeType', self::json($response)['issues'][0]['pointer']);
            }

            $response = $this->get($path(['filterByProperty' => 'title = ']), $token);
            self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
            // NodePropertyCriteria's constructor rejects it while the parameter is read
            self::assertSame('/query/filterByProperty', self::json($response)['issues'][0]['pointer']);
            self::assertSame(404, $this->get($path(['filterByProperty' => 'title *= \'Neos\' AND NOT (hideInMenu = true)']), $token)->getStatusCode());

            $response = $this->get($path(['sort' => '-timestamps.lastModified,properties.title,label']), $token);
            self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
            // a field nodes can't be sorted by doesn't match NodeSort's pattern
            self::assertSame('/query/sort', self::json($response)['issues'][0]['pointer']);
            self::assertSame(404, $this->get($path(['sort' => '-timestamps.lastModified,properties.title']), $token)->getStatusCode());
            // empty: the content repository's own order
            self::assertSame(404, $this->get($path(['sort' => '']), $token)->getStatusCode());
            // not a list of fields, its schema rejects it
            self::assertSame(400, $this->get($path(['sort' => 'title,']), $token)->getStatusCode());

            self::assertSame(404, $this->get($path(['offset' => '50', 'limit' => '100']), $token)->getStatusCode());
            foreach ([['limit' => '101'], ['limit' => '0'], ['offset' => '-1'], ['limit' => 'ten']] as $page) {
                $response = $this->get($path($page), $token);
                self::assertSame(400, $response->getStatusCode(), (string)json_encode($page) . ': ' . $response->getBody());
            }
        }
    }

    #[Test]
    public function documentsTheFiltersAsPlainQueryParameters(): void
    {
        $paths = self::json($this->get('/api/openapi.json', null))['paths'];
        foreach (['', '/{nodeAggregateId}/children', '/{nodeAggregateId}/references'] as $path) {
            $parameters = array_column($paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes' . $path]['get']['parameters'], null, 'name');
            foreach ($parameters as $name => $parameter) {
                self::assertArrayNotHasKey('style', $parameter, $path . ' ' . $name);
            }
            self::assertFalse($parameters['dimensionSpacePoint']['required'] ?? false, $path);
        }
    }

    #[Test]
    public function requiresTheScope(): void
    {
        foreach ([self::nodePath('some-node'), self::relatedPath('some-node', 'children')] as $path) {
            $response = $this->get($path, $this->token('nobody-machine', 'me.read'));

            self::assertSame(403, $response->getStatusCode(), (string)$response->getBody());
            self::assertStringContainsString('nodes.read', self::json($response)['detail']);
        }
    }

    #[Test]
    public function requiresAToken(): void
    {
        self::assertSame(401, $this->get(self::nodePath('some-node'), null)->getStatusCode());
        self::assertSame(401, $this->get(self::listPath([]), null)->getStatusCode());
    }

    #[Test]
    public function updatesPropertiesOnlyInAGivenWorkspace(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $body = ['properties' => ['title' => 'Home', 'teaser' => null]];

        $response = $this->patch(self::propertiesPath('some-node', ['workspaceName' => 'user-editor']), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        self::assertSame(404, $this->patch(self::propertiesPath('some-node', ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{"language":"de"}']), $token, $body)->getStatusCode());

        // without a point, the one without dimensions: as far as the content repository lookup
        $response = $this->patch(self::propertiesPath('some-node', ['dimensionSpacePoint' => null]), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());

        $parameters = array_column(self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/properties']['patch']['parameters'], null, 'name');
        self::assertSame(['path', true], [$parameters['workspaceName']['in'], $parameters['workspaceName']['required']]);
        self::assertFalse($parameters['dimensionSpacePoint']['required'] ?? false);
    }

    #[Test]
    public function rejectsInvalidPropertyUpdates(): void
    {
        $token = $this->token('editor-machine', 'nodes.update');
        $path = self::propertiesPath('some-node', ['workspaceName' => 'user-editor']);

        // the body's schema rejects anything but a map of properties: a list, the bare map without properties
        self::assertSame(400, $this->patch($path, $token, ['properties' => ['title', 'Home']])->getStatusCode());
        self::assertSame(400, $this->patch($path, $token, ['title' => 'Home'])->getStatusCode());

        $response = $this->patch(self::propertiesPath('some-node', ['workspaceName' => 'user-editor', 'dimensionSpacePoint' => '{not json}']), $token, ['properties' => ['title' => 'Home']]);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('/query/dimensionSpacePoint', self::json($response)['issues'][0]['pointer']);
    }

    #[Test]
    public function updatingPropertiesRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::propertiesPath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['properties' => ['title' => 'Home']];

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
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        // the title if there is no text
        self::assertSame(404, $this->post(self::uriPathSegmentPath('some-node', ['workspaceName' => 'user-editor']), $token, [])->getStatusCode());

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->post(self::uriPathSegmentPath('some-node', ['dimensionSpacePoint' => null]), $token, [])->getStatusCode());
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
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }
        $all = $body + ['succeedingSiblingNodeAggregateId' => 'other-node', 'nodeAggregateId' => 'new-node'];
        self::assertSame(404, $this->post(self::listPath(['workspaceName' => 'user-editor']), $token, $all)->getStatusCode());

        // without a point, the one without dimensions: as far as the content repository lookup
        $response = $this->post(self::listPath(['dimensionSpacePoint' => null]), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());

        $post = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes']['post'];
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
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }

        // without a point, the one without dimensions: as far as the content repository lookup
        $response = $this->delete(self::nodePath('some-node', ['dimensionSpacePoint' => null]), $token);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(400, $this->delete(self::nodePath('Not_An_Id', ['workspaceName' => 'user-editor']), $token)->getStatusCode());

        $delete = self::json($this->get('/api/openapi.json', null))['paths']['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}']['delete'];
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
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        self::assertSame(404, $this->delete(self::tagsPath('some-node', $workspace, 'disabled'), $token)->getStatusCode());

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->put(self::tagsPath('some-node', ['dimensionSpacePoint' => null], 'disabled'), $token, [])->getStatusCode());
        self::assertSame(404, $this->delete(self::tagsPath('some-node', ['dimensionSpacePoint' => null], 'disabled'), $token)->getStatusCode());

        // removed is a 422 only for a node that is found, the lookup comes first
        self::assertSame(404, $this->put(self::tagsPath('some-node', $workspace, 'removed'), $token, [])->getStatusCode());

        // not a tag, their schemas reject them
        foreach (['Disabled', 'with space', str_repeat('a', 37)] as $tag) {
            self::assertSame(400, $this->put(self::tagsPath('some-node', $workspace, $tag), $token, [])->getStatusCode(), $tag);
            self::assertSame(400, $this->delete(self::tagsPath('some-node', $workspace, $tag), $token)->getStatusCode(), $tag);
        }

        // idempotent like asset tags: PUT on the tag, no POST with a body
        $paths = self::json($this->get('/api/openapi.json', null))['paths'];
        self::assertArrayNotHasKey('/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/tags', $paths);
        self::assertSame(['put', 'delete'], array_keys($paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/tags/{tag}']));
        self::assertSame('tagNode', $paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/tags/{tag}']['put']['operationId']);
        self::assertArrayNotHasKey('requestBody', $paths['/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes/{nodeAggregateId}/tags/{tag}']['put']);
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
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);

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
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->put(self::nodeTypePath('some-node', ['dimensionSpacePoint' => null]), $token, $body)->getStatusCode());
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
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->post(self::movePath('some-node', ['dimensionSpacePoint' => null]), $token, ['parentNodeAggregateId' => 'other-node'])->getStatusCode());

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
        $body = ['references' => ['relatedPages' => [['nodeAggregateId' => 'other-node']], 'teasers' => []]];

        $response = $this->patch(self::referencesPath('some-node', ['workspaceName' => 'user-editor']), $token, $body);
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->patch(self::referencesPath('some-node', ['dimensionSpacePoint' => null]), $token, $body)->getStatusCode());
        // the body's schema rejects anything but a map of references: a list, the bare map without references
        self::assertSame(400, $this->patch(self::referencesPath('some-node', ['workspaceName' => 'user-editor']), $token, ['references' => [['nodeAggregateId' => 'other-node']]])->getStatusCode());
        self::assertSame(400, $this->patch(self::referencesPath('some-node', ['workspaceName' => 'user-editor']), $token, ['relatedPages' => []])->getStatusCode());
        // and the form of each reference, before the content repository is looked up
        foreach (
            [
            'not a list' => ['relatedPages' => ['nodeAggregateId' => 'other-node']],
            'no id' => ['relatedPages' => [['properties' => []]]],
            'an invalid id' => ['relatedPages' => [['nodeAggregateId' => 'Not An Id']]],
            'another field' => ['relatedPages' => [['nodeAggregateId' => 'other-node', 'node' => []]]],
            ] as $case => $references
        ) {
            $response = $this->patch(self::referencesPath('some-node', ['workspaceName' => 'user-editor']), $token, ['references' => $references]);
            self::assertSame(400, $response->getStatusCode(), $case . ': ' . $response->getBody());
        }
    }

    #[Test]
    public function updatingReferencesRequiresTheScopeAndThePrivilege(): void
    {
        $path = self::referencesPath('some-node', ['workspaceName' => 'user-editor']);
        $body = ['references' => ['relatedPages' => []]];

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
        self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);

        // without a point, the one without dimensions: as far as the content repository lookup
        self::assertSame(404, $this->post(self::variantsPath('some-node', ['dimensionSpacePoint' => null]), $token, ['dimensionSpacePoint' => '{"language":"de"}'])->getStatusCode());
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

        foreach ([[], ['workspaceName' => 'user-editor']] as $query) {
            $response = $this->get(self::variantsPath('some-node', $query), $token);
            self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());
            self::assertSame('A content repository with id "unknown" is not configured', self::json($response)['detail']);
        }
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
            false,
        );
        $query = '?dimensionSpacePoint=%7B%22language%22%3A%22de%22%7D';

        $created = NodeCreatedResponse::node($node)->headers()['Location'];
        self::assertSame('nodes/new-node' . $query, $created);
        self::assertSame('/api/cr/default/workspaces/user-editor/nodes/new-node' . $query, (string)UriResolver::resolve(new Uri('/api/cr/default/workspaces/user-editor/nodes'), new Uri($created)));

        $variant = NodeCreatedResponse::variant($node)->headers()['Location'];
        self::assertSame('../new-node' . $query, $variant);
        self::assertSame('/api/cr/default/workspaces/user-editor/nodes/new-node' . $query, (string)UriResolver::resolve(new Uri('/api/cr/default/workspaces/user-editor/nodes/new-node/variants'), new Uri($variant)));

        $copy = NodeCreatedResponse::copy($node)->headers()['Location'];
        self::assertSame('/api/cr/default/workspaces/user-editor/nodes/new-node' . $query, (string)UriResolver::resolve(new Uri('/api/cr/default/workspaces/user-editor/nodes/original-node/copy'), new Uri($copy)));
    }

    #[Test]
    public function getSiteGivesTheSiteNode(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();

        // without a point, the one without dimensions, which a content repository with dimensions doesn't have: the
        // node isn't found in it (until the content repository rejects the point itself)
        $response = $this->get(self::path($siteNodeId, ['workspaceName' => 'live']), $this->token('admin-machine', 'nodes.read'));
        self::assertSame(404, $response->getStatusCode(), (string)$response->getBody());

        // the entry point for getNode
        $response = $this->get(self::path($siteNodeId, self::IN_LIVE), $this->token('admin-machine', 'nodes.read'));
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['Neos.Demo:Document.Homepage', 'live', '{"language":"en_US"}'], [self::json($response)['nodeType'], self::json($response)['workspaceName'], self::json($response)['dimensionSpacePoint']]);

        // only getSite reads the content repository
        $token = $this->token('admin-machine', 'sites.read');
        self::assertSame([null], array_column(self::json($this->get('/api/sites', $token))['data'], 'nodeAggregateId'));
        $response = $this->patch('/api/sites/nodes-test', $this->token('admin-machine', 'sites.update'), ['name' => 'Renamed']);
        self::assertNull(self::json($response)['nodeAggregateId']);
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
        self::assertSame('nodes/' . $id . '?dimensionSpacePoint=%7B%22language%22%3A%22en_US%22%7D', $response->getHeaderLine('Location'));

        // references are set afterwards, with updateNodeReferences
        $response = $this->post(self::path('', $inLive), $token, ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $siteNodeId, 'references' => ['unknownReference' => []]]);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());

        // undeclared properties and values that don't fit their type are the content repository's to reject, internal ones the API's
        foreach (
            [
            'Property "title" cannot be set to a value of type "int"' => ['title' => 5],
            'Property "unknownProperty" cannot be set because node type' => ['unknownProperty' => 'Some'],
            // Neos declares it, only the API knows it hides nothing
            'The property _hidden is internal to Neos' => ['_hidden' => true],
            ] as $detail => $properties
        ) {
            $response = $this->patch(self::path($id . '/properties', $inLive), $token, ['properties' => $properties]);
            self::assertSame(422, $response->getStatusCode(), (string)json_encode($properties) . ': ' . $response->getBody());
            self::assertStringStartsWith($detail, self::json($response)['detail']);
        }
        $response = $this->post(self::path('', $inLive), $token, ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $siteNodeId, 'nodeAggregateId' => 'not-created', 'properties' => ['title' => 5]]);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringStartsWith('Property "title" cannot be set to a value of type "int"', self::json($response)['detail']);
        self::assertSame(404, $this->get(self::path('not-created', $inLive), $token)->getStatusCode());

        $response = $this->get(self::path($siteNodeId . '/children', $inLive), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertContains($id, array_column(self::json($response)['data'], 'nodeAggregateId'));

        // a malformed point is the body's syntax, rejected while the body is read; one the content repository doesn't have a 422
        $response = $this->post(self::path($id . '/variants', $inLive), $token, ['dimensionSpacePoint' => '{not json}']);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
        $response = $this->post(self::path($id . '/variants', $inLive), $token, ['dimensionSpacePoint' => '{"language":"fr"}']);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString('dimensionSpacePoint of the body', self::json($response)['detail']);
        $response = $this->post(self::path($id . '/variants', $inLive), $token, ['dimensionSpacePoint' => '{"language":"de"}']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('../' . $id . '?dimensionSpacePoint=%7B%22language%22%3A%22de%22%7D', $response->getHeaderLine('Location'));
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

        // removed is up to deleteNode and the trash
        foreach ([$this->put(self::path($id . '/tags/removed', $inLive), $token, []), $this->delete(self::path($id . '/tags/removed', $inLive), $token)] as $response) {
            self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        }
    }

    #[Test]
    public function setsReferencesAsTheContentRepositoryChecksThem(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update');
        $response = $this->post(self::path('', self::IN_LIVE), $token, ['nodeType' => 'Neos.Demo:Document.Page', 'parentNodeAggregateId' => $siteNodeId, 'nodeAggregateId' => 'redirect-page', 'properties' => ['title' => 'Thanks'], 'tetheredDescendantNodeAggregateIds' => ['main' => 'form-main']]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $response = $this->post(self::path('', self::IN_LIVE), $token, ['nodeType' => 'Neos.Demo:Content.ContactForm', 'parentNodeAggregateId' => 'form-main', 'nodeAggregateId' => 'contact-form']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $path = self::path('contact-form/references', self::IN_LIVE);

        // SetNodeReferences checks them, nothing is set
        foreach (
            [
            'unknown reference' => ['unknownReference' => [['nodeAggregateId' => 'redirect-page']]],
            'unknown target' => ['redirect' => [['nodeAggregateId' => 'unknown-page']]],
            'more than maxItems' => ['redirect' => [['nodeAggregateId' => 'redirect-page'], ['nodeAggregateId' => $siteNodeId]]],
            // the ancestors end with the root node
            'a root node' => ['redirect' => [['nodeAggregateId' => array_reverse(self::json($this->get(self::path($siteNodeId . '/ancestors', self::IN_LIVE), $token))['data'])[0]['nodeAggregateId']]]],
            ] as $case => $references
        ) {
            $response = $this->patch($path, $token, ['references' => $references]);
            self::assertSame(422, $response->getStatusCode(), $case . ': ' . $response->getBody());
        }
        self::assertSame([], self::json($this->get($path, $token))['data']);

        $response = $this->patch($path, $token, ['references' => ['redirect' => [['nodeAggregateId' => 'redirect-page']]]]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $references = self::json($this->get($path, $token))['data'];
        self::assertSame([['redirect', 'redirect-page']], array_map(static fn (array $reference) => [$reference['name'], $reference['node']['nodeAggregateId']], $references));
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
    public function readsTheOriginReferencesAndBackReferencesOfNodes(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update');
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');

        // the origin of what is shown: en_GB falls back to en_US
        $node = self::json($this->get(self::path($child, ['workspaceName' => 'live', 'dimensionSpacePoint' => '{"language":"en_GB"}']), $token));
        self::assertSame(['{"language":"en_GB"}', '{"language":"en_US"}', true], [$node['dimensionSpacePoint'], $node['originDimensionSpacePoint'], $node['isShineThrough']]);
        self::assertSame('{"language":"en_US"}', self::json($this->get(self::path($child, self::IN_LIVE), $token))['originDimensionSpacePoint']);

        // the references and back references with the nodes at their other end
        $response = $this->patch(self::path($siteNodeId . '/references', self::IN_LIVE), $token, ['references' => ['metaNavigationItems' => [['nodeAggregateId' => $child], ['nodeAggregateId' => $parent]]]]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($siteNodeId, self::json($response)['nodeAggregateId']);
        $response = $this->get(self::path($siteNodeId . '/references', self::IN_LIVE), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $references = self::json($response);
        self::assertSame([['metaNavigationItems', $child, 'Child'], ['metaNavigationItems', $parent, 'Parent']], array_map(static fn (array $reference) => [$reference['name'], $reference['node']['nodeAggregateId'], $reference['node']['label']], $references['data']));
        self::assertSame([[], []], array_column($references['data'], 'properties'));
        self::assertSame(2, $references['meta']['total']);
        self::assertSame([$parent], array_map(static fn (array $reference) => $reference['node']['nodeAggregateId'], self::json($this->get(self::path($siteNodeId . '/references', self::IN_LIVE + ['filterByName' => 'metaNavigationItems', 'offset' => '1']), $token))['data']));
        self::assertSame([], self::json($this->get(self::path($siteNodeId . '/references', self::IN_LIVE + ['filterByName' => 'unknownReference']), $token))['data']);
        $backReferences = self::json($this->get(self::path($child . '/backreferences', self::IN_LIVE), $token))['data'];
        self::assertSame([['metaNavigationItems', $siteNodeId]], array_map(static fn (array $reference) => [$reference['name'], $reference['node']['nodeAggregateId']], $backReferences));
        self::assertSame([], self::json($this->get(self::path($child . '/backreferences', self::IN_LIVE + ['filterByNodeType' => 'Neos.Neos:Content']), $token))['data']);
    }

    #[Test]
    public function listsDescendantsAndAncestors(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create');
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');

        // nearest first, the root last
        $ancestors = self::json($this->get(self::path($child . '/ancestors', self::IN_LIVE), $token));
        self::assertSame([$parent, $siteNodeId], array_slice(array_column($ancestors['data'], 'nodeAggregateId'), 0, 2));
        self::assertSame('Neos.Neos:Sites', $ancestors['data'][2]['nodeType']);
        self::assertSame(3, $ancestors['meta']['total']);
        self::assertNull($ancestors['links']);
        self::assertSame([$siteNodeId], array_column(self::json($this->get(self::path($child . '/ancestors', self::IN_LIVE + ['filterByNodeType' => 'Neos.Neos:Site']), $token))['data'], 'nodeAggregateId'));

        $descendants = self::json($this->get(self::path($parent . '/descendants', self::IN_LIVE + ['filterByNodeType' => 'Neos.Neos:Document']), $token));
        self::assertSame([$child], array_column($descendants['data'], 'nodeAggregateId'));
        // without a filter, the whole workspace: the sites' nodes as well
        self::assertContains($siteNodeId, array_column(self::json($this->get(self::path('', self::IN_LIVE + ['filterByNodeType' => 'Neos.Neos:Site']), $token))['data'], 'nodeAggregateId'));

        self::assertSame(404, $this->get(self::path('unknown-node/ancestors', self::IN_LIVE), $token)->getStatusCode());
    }

    #[Test]
    public function listsNoNodesOfAWorkspaceTheAccountMayNotRead(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $response = $this->post('/api/cr/default/workspaces', $this->token('admin-machine', 'workspaces.create'), ['title' => 'Private', 'visibility' => 'private', 'workspaceName' => 'admin-private']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $token = $this->token('editor-machine', 'nodes.read');

        // the same 404 as for a workspace that doesn't exist, so workspaces can't be probed
        $unreadable = $this->get(self::path('', ['workspaceName' => 'admin-private', 'dimensionSpacePoint' => '{"language":"en_US"}']), $token);
        $unknown = $this->get(self::path('', ['workspaceName' => 'not-there', 'dimensionSpacePoint' => '{"language":"en_US"}']), $token);
        self::assertSame(404, $unreadable->getStatusCode(), (string)$unreadable->getBody());
        self::assertSame('There is no workspace admin-private in the content repository default', self::json($unreadable)['detail']);
        self::assertSame(404, $unknown->getStatusCode(), (string)$unknown->getBody());
        self::assertSame('There is no workspace not-there in the content repository default', self::json($unknown)['detail']);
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

        // each once, in no particular order, unknown and deleted ones left out, all on one page without links
        $response = $this->get(self::path('', self::IN_LIVE + ['nodeAggregateIds' => implode(',', [$second, 'unknown-node', $first, $deleted, $second, $main])]), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $listing = self::json($response);
        $labels = array_column($listing['data'], 'label', 'nodeAggregateId');
        self::assertEqualsCanonicalizing([$second, $first, $main], array_keys($labels));
        self::assertSame(['First', 'Second'], [$labels[$first], $labels[$second]]);
        self::assertSame(3, $listing['meta']['total']);
        self::assertNull($listing['links']);

        // the filters, sort and page don't apply
        $ids = implode(',', [$second, $first, $main]);
        $listing = self::json($this->get(self::path('', self::IN_LIVE + ['nodeAggregateIds' => $ids, 'filterByNodeType' => 'Neos.Neos:Document', 'search' => 'nothing-has-this', 'sort' => 'properties.title', 'limit' => '1', 'offset' => '1']), $token));
        self::assertEqualsCanonicalizing([$second, $first, $main], array_column($listing['data'], 'nodeAggregateId'));
        self::assertSame(3, $listing['meta']['total']);

        // deleted ones with includeRemoved
        self::assertSame([$deleted], array_column(self::json($this->get(self::path('', self::IN_LIVE + ['nodeAggregateIds' => $deleted, 'includeRemoved' => 'true']), $token))['data'], 'nodeAggregateId'));
    }

    #[Test]
    public function documentsTheReferencesWithTheirNodes(): void
    {
        $schemas = self::json($this->get('/api/openapi.json', null))['components']['schemas'];
        self::assertSame(['name', 'properties', 'node'], array_keys($schemas['NodeReference']['properties']));
        self::assertSame(['name', 'properties', 'node'], $schemas['NodeReference']['required']);
        self::assertSame('#/components/schemas/Node', $schemas['NodeReference']['properties']['node']['$ref']);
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
        $response = $this->get(self::path($parent, self::IN_LIVE + ['includeRemoved' => 'true']), $token);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $node = self::json($response);
        self::assertSame(['removed'], $node['tags']);
        // what is below and above it as well
        self::assertContains($child, array_column(self::json($this->get(self::path($parent . '/children', self::IN_LIVE + ['includeRemoved' => 'true']), $token))['data'], 'nodeAggregateId'));
        self::assertSame([$parent, $siteNodeId], array_slice(array_column(self::json($this->get(self::path($child . '/ancestors', self::IN_LIVE + ['includeRemoved' => 'true']), $token))['data'], 'nodeAggregateId'), 0, 2));
        $child = self::json($this->get(self::path($child, self::IN_LIVE + ['includeRemoved' => '1']), $token));
        self::assertSame([[], ['removed']], [$child['tags'], $child['inheritedTags']]);

        $below = ['filterByNodeType' => 'Neos.Demo:Document.Page,!Neos.Demo:Document.NotFoundPage'];
        self::assertSame([], self::json($this->get(self::path($siteNodeId . '/children', self::IN_LIVE + $below), $token))['data']);
        self::assertSame([$parent], array_column(self::json($this->get(self::path($siteNodeId . '/children', self::IN_LIVE + $below + ['includeRemoved' => 'true']), $token))['data'], 'nodeAggregateId'));
    }

    #[Test]
    public function createsVariantsWithWhatTheyNeedInThePoint(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create');
        $inGerman = ['workspaceName' => 'live', 'dimensionSpacePoint' => '{"language":"de"}'];
        $toGerman = ['dimensionSpacePoint' => '{"language":"de"}'];
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');
        $text = fn (string $page) => self::json($this->post(self::path('', self::IN_LIVE), $token, ['nodeType' => 'Neos.Demo:Content.Text', 'parentNodeAggregateId' => $this->mainCollection($token, $page)]))['nodeAggregateId'];
        $parentText = $text($parent);
        $childText = $text($child);

        // the child with its parent, which isn't in the point yet, without their content
        $response = $this->post(self::path($child . '/variants', self::IN_LIVE), $token, $toGerman);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(200, $this->get(self::path($parent, $inGerman), $token)->getStatusCode());
        self::assertSame(404, $this->get(self::path($parentText, $inGerman), $token)->getStatusCode());
        self::assertSame(409, $this->post(self::path($child . '/variants', self::IN_LIVE), $token, $toGerman)->getStatusCode());

        // a tethered node with its page, which has a variant already
        $response = $this->post(self::path($this->mainCollection($token, $child) . '/variants', self::IN_LIVE), $token, $toGerman);
        self::assertSame(409, $response->getStatusCode(), (string)$response->getBody());
        self::assertStringContainsString($child, self::json($response)['detail']);

        // content, also of a page that has a variant already
        $response = $this->post(self::path($childText . '/variants', self::IN_LIVE), $token, $toGerman + ['copyContent' => true]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        $sibling = $this->createPage($token, $siteNodeId, 'Sibling');
        $siblingText = $text($sibling);
        $subpage = $this->createPage($token, $sibling, 'Subpage');
        $subpageText = $text($subpage);
        $response = $this->post(self::path($sibling . '/variants', self::IN_LIVE), $token, $toGerman + ['copyContent' => true]);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(200, $this->get(self::path($siblingText, $inGerman), $token)->getStatusCode());
        // not the documents below it, nor their content
        self::assertSame(404, $this->get(self::path($subpage, $inGerman), $token)->getStatusCode());
        self::assertSame(404, $this->get(self::path($subpageText, $inGerman), $token)->getStatusCode());
    }

    #[Test]
    public function restoresDeletedNodesWithTheirDeletedAncestors(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.delete');
        $parent = $this->createPage($token, $siteNodeId, 'Parent');
        $child = $this->createPage($token, $parent, 'Child');
        $restorePath = fn (string $nodeAggregateId) => self::path($nodeAggregateId . '/restore', self::IN_LIVE);

        // not deleted, or only inside a deleted node
        self::assertSame(409, $this->post($restorePath($child), $token, [])->getStatusCode());
        self::assertSame(204, $this->delete(self::path($parent, self::IN_LIVE), $token)->getStatusCode());
        self::assertSame(409, $this->post($restorePath($child), $token, [])->getStatusCode());
        self::assertSame(404, $this->get(self::path($child, self::IN_LIVE), $token)->getStatusCode());

        // deleted itself and inside a deleted node: the parent comes back with it
        $response = $this->post(self::path($parent . '/restore', self::IN_LIVE), $token, []);
        self::assertSame(204, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(204, $this->delete(self::path($child, self::IN_LIVE), $token)->getStatusCode());
        self::assertSame(204, $this->delete(self::path($parent, self::IN_LIVE), $token)->getStatusCode());
        $response = $this->post($restorePath($child), $token, []);
        self::assertSame(204, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([], self::json($this->get(self::path($child, self::IN_LIVE), $token))['tags']);
        self::assertSame([], self::json($this->get(self::path($parent, self::IN_LIVE), $token))['tags']);
        self::assertSame(409, $this->post($restorePath($parent), $token, [])->getStatusCode());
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
            $below = $query['below'] ?? $siteNodeId;
            unset($query['below']);
            $response = $this->get(self::path($below . '/descendants', self::IN_LIVE + $query + ['filterByNodeType' => 'Neos.Demo:Document.Page']), $token);
            self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
            $listing = self::json($response);
            return [array_column($listing['data'], 'nodeAggregateId'), $listing['meta']['total']];
        };
        $title = ['filterByProperty' => 'title *=~ \'track\''];

        // by level, then position: the second child of one page after the first child of another; hidden ones for whom
        // may see them, deleted ones only with includeRemoved
        self::assertSame([[$trackA, $hidden, $trackB, $child, $spot, $deep], 6], $list($title));
        self::assertSame([[$trackA, $hidden, $deleted, $trackB, $child, $spot, $deep], 7], $list($title + ['includeRemoved' => 'true']));
        self::assertSame([[$spot, $deep], 6], $list($title + ['offset' => '4', 'limit' => '2']));
        self::assertSame([[], 6], $list($title + ['offset' => '6']));
        self::assertSame([[$trackA, $trackB, $deep], 3], $list(['filterByProperty' => 'title *= \'Track\'']));
        self::assertSame([[$spot, $deep], 2], $list($title + ['below' => $trackA]));
        self::assertSame([[], 0], $list($title + ['below' => $deep]));
        // sorted, then by level and position
        self::assertSame([[$trackB, $trackA, $spot, $hidden, $deep, $child], 6], $list($title + ['sort' => '-properties.title']));
        self::assertSame([[$trackA, $hidden, $trackB, $child, $spot, $deep], 6], $list($title + ['sort' => 'properties.notThere']));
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
        self::assertSame('../' . $copy['nodeAggregateId'] . '?dimensionSpacePoint=%7B%22language%22%3A%22en_US%22%7D', $response->getHeaderLine('Location'));
        // the uriPathSegment of the original is taken by it
        self::assertSame(['Parent', 'parent-1'], [$copy['properties']['title'], $copy['properties']['uriPathSegment']]);
        $children = self::json($this->get(self::path($copy['nodeAggregateId'] . '/children', self::IN_LIVE), $token))['data'];
        $copiedChild = array_values(array_filter($children, static fn (array $node) => $node['nodeType'] === 'Neos.Demo:Document.Page'));
        self::assertSame(['Child'], array_column($copiedChild, 'label'));
        self::assertNotSame($child, $copiedChild[0]['nodeAggregateId']);
        // before the sibling
        $order = array_column(self::json($this->get(self::path($siteNodeId . '/children', self::IN_LIVE + ['filterByNodeType' => 'Neos.Demo:Document.Page,!Neos.Demo:Document.NotFoundPage']), $token))['data'], 'nodeAggregateId');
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
        // a malformed point is the body's syntax, rejected while the body is read
        $response = $this->post(self::path($parent . '/copy', self::IN_LIVE), $token, ['parentNodeAggregateId' => $siteNodeId, 'targetDimensionSpacePoint' => '{not json}']);
        self::assertSame(400, $response->getStatusCode(), (string)$response->getBody());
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

    #[Test]
    public function movesNodesBeforeASiblingOrBelowAParent(): void
    {
        $this->requireLiveWorkspaceAndAdministrator();
        $siteNodeId = $this->siteNodeId();
        $token = $this->token('admin-machine', 'nodes.read nodes.create nodes.update');
        [$a, $b, $c] = [$this->createPage($token, $siteNodeId, 'A'), $this->createPage($token, $siteNodeId, 'B'), $this->createPage($token, $siteNodeId, 'C')];
        $pagesBelow = fn (string $parent) => array_values(array_intersect(array_column(self::json($this->get(self::path($parent . '/children', self::IN_LIVE), $token))['data'], 'nodeAggregateId'), [$a, $b, $c]));

        // before a sibling, below its parent
        $response = $this->post(self::path($c . '/move', self::IN_LIVE), $token, ['succeedingSiblingNodeAggregateId' => $a]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($c, self::json($response)['nodeAggregateId']);
        self::assertSame([$c, $a, $b], $pagesBelow($siteNodeId));

        // below a parent, as its last child
        $response = $this->post(self::path($b . '/move', self::IN_LIVE), $token, ['parentNodeAggregateId' => $a]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([$c, $a], $pagesBelow($siteNodeId));
        self::assertSame([$b], $pagesBelow($a));

        // back below the site, before c
        $response = $this->post(self::path($b . '/move', self::IN_LIVE), $token, ['parentNodeAggregateId' => $siteNodeId, 'succeedingSiblingNodeAggregateId' => $c]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([$b, $c, $a], $pagesBelow($siteNodeId));

        // a sibling that isn't a child of the parent, a node inside itself
        $response = $this->post(self::path($c . '/move', self::IN_LIVE), $token, ['parentNodeAggregateId' => $a, 'succeedingSiblingNodeAggregateId' => $b]);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        $response = $this->post(self::path($a . '/move', self::IN_LIVE), $token, ['parentNodeAggregateId' => $this->mainCollection($token, $a)]);
        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([$b, $c, $a], $pagesBelow($siteNodeId));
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
        $children = self::json($this->get(self::path($pageNodeAggregateId . '/children', self::IN_LIVE), $token))['data'];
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
        $response = $this->get('/api/sites/nodes-test', $this->token('admin-machine', 'sites.read'));
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $siteNodeId = self::json($response)['nodeAggregateId'];
        self::assertIsString($siteNodeId);
        return $siteNodeId;
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function path(string $below, array $query): string
    {
        return self::nodesPath('default', $query) . ($below !== '' ? '/' . $below : '') . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function listPath(array $query): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function nodePath(string $nodeAggregateId, array $query = []): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . self::query(self::withoutWorkspace($query));
    }

    /**
     * A listing of what is related to the node: children, descendants, ancestors, references, backreferences, variants
     *
     * @param array<string, mixed> $query
     */
    private static function relatedPath(string $nodeAggregateId, string $relation, array $query = []): string
    {
        $query += ['dimensionSpacePoint' => $relation !== 'variants' ? '{}' : null];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/' . $relation . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function propertiesPath(string $nodeAggregateId, array $query = []): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/properties' . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function tagsPath(string $nodeAggregateId, array $query, ?string $tag = null): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/tags' . ($tag !== null ? '/' . rawurlencode($tag) : '') . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function restorePath(string $nodeAggregateId, array $query): string
    {
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/restore' . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function uriPathSegmentPath(string $nodeAggregateId, array $query): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/uripathsegment' . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function nodeTypePath(string $nodeAggregateId, array $query): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/nodetype' . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function movePath(string $nodeAggregateId, array $query): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/move' . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function referencesPath(string $nodeAggregateId, array $query): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/references' . self::query(self::withoutWorkspace($query));
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function variantsPath(string $nodeAggregateId, array $query): string
    {
        $query += ['dimensionSpacePoint' => '{}'];
        return self::nodesPath('unknown', $query) . '/' . rawurlencode($nodeAggregateId) . '/variants' . self::query(self::withoutWorkspace($query));
    }

    /**
     * The nodes of the workspace of the query (workspaceName, live if it has none), which is a path segment
     *
     * @param array<string, mixed> $query
     */
    private static function nodesPath(string $contentRepositoryId, array $query): string
    {
        return '/api/cr/' . $contentRepositoryId . '/workspaces/' . rawurlencode((string)($query['workspaceName'] ?? 'live')) . '/nodes';
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private static function withoutWorkspace(array $query): array
    {
        unset($query['workspaceName']);
        return $query;
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function query(array $query): string
    {
        // null leaves a parameter out
        $query = array_filter($query, static fn (mixed $value) => $value !== null);
        return $query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '';
    }
}
