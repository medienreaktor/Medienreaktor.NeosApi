<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Response;

use Neos\Api\Endpoint\Assets\Schema\AssetUsage;
use Neos\Api\Endpoint\Assets\Schema\AssetUsageList;
use Neos\Api\Endpoint\Assets\Schema\AssetUsageListingMeta;
use Neos\Api\Endpoint\Nodes\Schema\Node;
use Neos\Api\Infrastructure\ContentRepository\ContentSubgraphs;
use Neos\Api\Infrastructure\ContentRepository\NodeSerializer;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindClosestNodeFilter;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model\Dto\UsageReference;
use Neos\Neos\AssetUsage\Dto\AssetUsageReference;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The usages of an asset, as JSON:API's top level: the readable ones in data, how many there are in meta. Not paged,
 * so no links
 */
final readonly class AssetUsageListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public AssetUsageList $data,
        public AssetUsageListingMeta $meta,
    ) {
    }

    /**
     * Each usage's node in its workspace and dimension space point, with its document; the ones the account may not
     * read are only counted
     *
     * @param iterable<UsageReference> $references
     */
    public static function from(iterable $references, ContentSubgraphs $contentSubgraphs, NodeSerializer $nodeSerializer): self
    {
        $usages = [];
        $inaccessible = 0;
        foreach ($references as $reference) {
            if (!$reference instanceof AssetUsageReference) {
                $inaccessible++;
                continue;
            }
            $subgraph = $contentSubgraphs->find(
                $reference->getContentRepositoryId(),
                $reference->getWorkspaceName(),
                $reference->getOriginDimensionSpacePoint()->toDimensionSpacePoint(),
                excludeDisabled: false,
            );
            $node = $subgraph?->findNodeById($reference->getNodeAggregateId());
            if ($subgraph === null || $node === null) {
                $inaccessible++;
                continue;
            }
            $documentNode = $subgraph->findClosestNode($node->aggregateId, FindClosestNodeFilter::create(nodeTypes: NodeTypeNameFactory::NAME_DOCUMENT));
            $usages[] = new AssetUsage(
                Node::from($node, $nodeSerializer, false),
                $documentNode !== null ? Node::from($documentNode, $nodeSerializer, false) : null,
            );
        }
        return new self(new AssetUsageList(...$usages), new AssetUsageListingMeta(count($usages), $inaccessible));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
