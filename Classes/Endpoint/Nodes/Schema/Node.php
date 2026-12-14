<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeName;
use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceName;
use Neos\Api\Shared\Parameter\IncludePaths;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Neos\Domain\NodeLabel\NodeLabelGeneratorInterface;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Neos\Utility\ObjectAccess;
use Neos\JsonSchema\ArraySchema;
use Neos\JsonSchema\BooleanSchema;
use Neos\JsonSchema\Nullable;
use Neos\JsonSchema\NullSchema;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\Schematic\Serialization\Serializer;

/**
 * A node with its properties and, if included, its references, children, variants, ancestors and whether it has
 * children
 *
 * The schema is written out: properties and references are maps, which schematic can't discover from an array, and
 * children and variants contain Node itself, see NodeList
 */
final readonly class Node implements ProvidesSchema
{
    /**
     * @param list<string> $tags
     * @param list<string> $inheritedTags
     * @param array<string, mixed> $properties
     * @param array<string, list<array{nodeAggregateId: string, properties: array<string, mixed>|\stdClass, node?: array<string, mixed>|null}>>|\stdClass|null $references
     * @param NodeList|null $children typed iterable, not NodeList, see there
     * @param NodeList|null $variants as $children
     * @param NodeList|null $ancestors as $children
     * @param bool|null $hasChildren whether the node has child nodes (of the requested node types), null unless included
     */
    public function __construct(
        public ContentRepositoryId $contentRepositoryId,
        public WorkspaceName $workspaceName,
        public DimensionSpacePoint $dimensionSpacePoint,
        public DimensionSpacePoint $originDimensionSpacePoint,
        public NodeAggregateId $nodeAggregateId,
        public ?NodeName $name,
        public NodeTypeName $nodeType,
        public string $label,
        public NodeClassification $classification,
        public bool $isHidden,
        public bool $isHiddenByAncestor,
        public bool $isShineThrough,
        public array $tags,
        public array $inheritedTags,
        public NodeTimestamps $timestamps,
        public array $properties,
        public array|\stdClass|null $references,
        public ?iterable $children,
        public ?iterable $variants,
        public ?iterable $ancestors,
        public ?bool $hasChildren,
    ) {
    }

    /**
     * The node with what the include paths include, as getNode describes them, read in the node's own subgraph: with
     * the visibility it was read with. The services come from the object manager, a static from() has no injection
     *
     * @param ContentGraph\Filter\NodeType\NodeTypeCriteria|null $hasChildrenOf the child nodes hasChildren and
     *     children.hasChildren count, all if null
     */
    public static function from(ContentGraph\Node $node, ?IncludePaths $include = null, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        $include ??= IncludePaths::none();
        $contentRepositoryRegistry = Bootstrap::$staticObjectManager->get(ContentRepositoryRegistry::class);
        $subgraph = $contentRepositoryRegistry->subgraphForNode($node);
        $references = null;
        if ($include->includes('references')) {
            // the references the node type declares, an empty list if there are none, objects where they are empty, so they encode as {}, not []
            $references = array_fill_keys(array_keys($contentRepositoryRegistry->get($node->contentRepositoryId)->getNodeTypeManager()->getNodeType($node->nodeTypeName)?->getReferences() ?? []), []);
            // in the node's subgraph, so only the referenced nodes it may read
            foreach ($subgraph->findReferences($node->aggregateId, ContentGraph\Filter\FindReferencesFilter::create()) as $reference) {
                $properties = $reference->properties !== null ? self::serializedProperties($reference->properties) : [];
                $references[$reference->name->value][] = [
                    'nodeAggregateId' => $reference->node->aggregateId->value,
                    'properties' => $properties === [] ? new \stdClass() : $properties,
                ] + ($include->includes('references.node') ? ['node' => Serializer::serialize(self::from($reference->node), self::schema())] : []);
            }
            $references = $references === [] ? new \stdClass() : $references;
        }
        $variants = null;
        if ($include->includes('variants')) {
            // the node in the other origin points its aggregate occupies, in the order of the content dimensions (the
            // aggregate's points have none), each read with the visibility the node was read with
            $contentRepository = $contentRepositoryRegistry->get($node->contentRepositoryId);
            $contentGraph = $contentRepository->getContentGraph($node->workspaceName);
            $nodeAggregate = $contentGraph->findNodeAggregateById($node->aggregateId);
            $found = [];
            foreach ($contentRepository->getVariationGraph()->getDimensionSpacePoints() as $point) {
                $origin = OriginDimensionSpacePoint::fromDimensionSpacePoint($point);
                $variant = !$origin->equals($node->originDimensionSpacePoint) && $nodeAggregate?->occupiesDimensionSpacePoint($origin) === true
                    ? $contentGraph->getSubgraph($point, $node->visibilityConstraints)->findNodeById($node->aggregateId)
                    : null;
                if ($variant !== null) {
                    $found[] = $variant;
                }
            }
            $variants = NodeList::from($found, $include->below('variants'));
        }
        $ancestors = null;
        if ($include->includes('ancestors')) {
            // nearest first, without the root
            $ancestors = NodeList::from(array_filter(
                iterator_to_array($subgraph->findAncestorNodes($node->aggregateId, ContentGraph\Filter\FindAncestorNodesFilter::create()), false),
                static fn (ContentGraph\Node $ancestor) => !$ancestor->classification->isRoot(),
            ));
        }
        $tags = $node->tags->withoutInherited()->toStringArray();
        sort($tags);
        $inheritedTags = $node->tags->onlyInherited()->toStringArray();
        sort($inheritedTags);
        return new self(
            ContentRepositoryId::fromString($node->contentRepositoryId->value),
            WorkspaceName::fromString($node->workspaceName->value),
            DimensionSpacePoint::from($node->dimensionSpacePoint),
            DimensionSpacePoint::from($node->originDimensionSpacePoint),
            NodeAggregateId::fromString($node->aggregateId->value),
            $node->name !== null ? NodeName::fromString($node->name->value) : null,
            NodeTypeName::fromString($node->nodeTypeName->value),
            // as plain text: the label generator may return markup, e.g. of a text property
            trim(html_entity_decode(strip_tags(Bootstrap::$staticObjectManager->get(NodeLabelGeneratorInterface::class)->getLabel($node)), ENT_QUOTES | ENT_HTML5)),
            NodeClassification::from($node->classification->value),
            $node->tags->withoutInherited()->contain(NeosSubtreeTag::disabled()),
            $node->tags->onlyInherited()->contain(NeosSubtreeTag::disabled()),
            !$node->dimensionSpacePoint->equals($node->originDimensionSpacePoint),
            array_values($tags),
            array_values($inheritedTags),
            NodeTimestamps::from($node),
            self::serializedProperties($node->properties),
            $references,
            $include->includes('children')
                ? NodeList::from($subgraph->findChildNodes($node->aggregateId, ContentGraph\Filter\FindChildNodesFilter::create()), $include->below('children'), $hasChildrenOf)
                : null,
            $variants,
            $ancestors,
            $include->includes('hasChildren')
                ? $subgraph->countChildNodes($node->aggregateId, ContentGraph\Filter\CountChildNodesFilter::create(nodeTypes: $hasChildrenOf)) > 0
                : null,
        );
    }

    /**
     * The properties in their serialized form, as the content repository stores them, so they are JSON-safe: e.g. a
     * date as ISO 8601 string. Assets, also in a list, are {"id": "…", "url": "…"} instead, null if the asset is gone
     *
     * @return array<string, mixed>
     */
    public static function serializedProperties(ContentGraph\PropertyCollection $properties): array
    {
        $values = [];
        foreach ($properties->serialized()->getPlainValues() as $name => $value) {
            $deserialized = is_array($value) ? $properties[$name] : null;
            $values[$name] = match (true) {
                // only arrays can be serialized assets, the others need no deserializing
                !is_array($value) => $value,
                $deserialized instanceof AssetInterface => self::asset($deserialized),
                is_array($deserialized) && $deserialized !== [] && array_is_list($deserialized) && array_filter($deserialized, static fn (mixed $item) => !$item instanceof AssetInterface) === [] => array_map(self::asset(...), $deserialized),
                // a single asset that is gone deserializes to null
                $deserialized === null && self::isSerializedAsset($value) => null,
                default => $value,
            };
        }
        return $values;
    }

    /**
     * A plain property value as the content repository stores it, e.g. in an event's payload, as serializedProperties()
     * gives it: assets, also in a list, by their identifier as {"id": "…", "url": "…"}, null if the asset is gone (left
     * out of a list)
     */
    public static function serializedPropertyValue(mixed $value): mixed
    {
        if (!is_array($value) || $value === []) {
            return $value;
        }
        if (self::isSerializedAsset($value)) {
            return self::serializedAsset($value);
        }
        if (array_is_list($value) && array_filter($value, static fn (mixed $item) => !self::isSerializedAsset($item)) === []) {
            return array_values(array_filter(array_map(self::serializedAsset(...), $value)));
        }
        return $value;
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= self::objectSchema(
            'A node in a workspace and dimension space point',
            Nullable::wrap(ObjectSchema::create(
                description: 'Only if included (e.g. include=references or children.references), else null: the references the node type declares, by name, each with the referenced nodes in their order (an empty list if there are none) as {"nodeAggregateId": "…", "properties": {…}}, the properties of the reference serialized as the node\'s. With include=references.node each one has the referenced node as well, {"nodeAggregateId": "…", "properties": {…}, "node": {…}}, as getNode returns it without include. Only the referenced nodes the account may read are listed',
                examples: [['relatedPages' => [['nodeAggregateId' => 'a3474e1d-dd60-4a84-82b1-18d2f21891a3', 'properties' => new \stdClass()]]]],
                additionalProperties: ArraySchema::create(
                    description: 'The referenced nodes of one reference, in their order',
                    items: self::referenceSchema(),
                ),
            )),
            // the very schema of NodeList, a copy with another description would be no branch the serializer knows
            Nullable::wrap(NodeList::schema()),
            Nullable::wrap(BooleanSchema::create(description: 'Only if included (include=hasChildren or children.hasChildren), else null: whether the node has child nodes, of the node types of hasChildrenOfNodeType if given, e.g. for the toggle of a tree')),
        );
    }

    /**
     * The schema of a node, with what may be included: Node's, or the one of a referenced node, which has nothing included
     */
    private static function objectSchema(string $description, Schema $references, Schema $nodeList, Schema $hasChildren): ObjectSchema
    {
        return ObjectSchema::create(
            description: $description,
            properties: ObjectProperties::create(
                contentRepositoryId: ContentRepositoryId::schema(),
                workspaceName: WorkspaceName::schema(),
                // the point the node was read in, see isShineThrough
                dimensionSpacePoint: DimensionSpacePoint::schema(),
                // the point whose content it shows, the same as dimensionSpacePoint unless isShineThrough
                originDimensionSpacePoint: DimensionSpacePoint::schema(),
                nodeAggregateId: NodeAggregateId::schema(),
                name: Nullable::wrap(NodeName::schema()),
                nodeType: NodeTypeName::schema(),
                label: StringSchema::create(description: 'The label as plain text, as the Neos backend shows it'),
                classification: NodeClassification::schema(),
                isHidden: BooleanSchema::create(description: 'Whether the node itself is hidden'),
                isHiddenByAncestor: BooleanSchema::create(description: 'Whether the node is inside a hidden node, which hides it as well'),
                isShineThrough: BooleanSchema::create(description: 'Whether the node is shown with the content of another dimension space point (a fallback), e.g. en_UK showing en_US'),
                tags: ArraySchema::create(
                    description: 'The tags set on the node itself, sorted, e.g. disabled if it is hidden (isHidden)',
                    items: SubtreeTag::schema(),
                ),
                inheritedTags: ArraySchema::create(
                    description: 'The tags the node has from its ancestors, sorted, e.g. disabled if it is inside a hidden node (isHiddenByAncestor)',
                    items: SubtreeTag::schema(),
                ),
                timestamps: NodeTimestamps::schema(),
                properties: ObjectSchema::create(
                    description: 'The properties in their serialized form, as the content repository stores them, e.g. a date as ISO 8601 string. Assets, also in a list, are {"id": "…", "url": "…"} instead, null if the asset is gone',
                    examples: [['title' => 'Home', 'image' => ['id' => 'a3474e1d-dd60-4a84-82b1-18d2f21891a3', 'url' => 'https://example.com/_Resources/Persistent/…/image.jpg']]],
                    additionalProperties: true,
                ),
                references: $references,
                children: $nodeList,
                variants: $nodeList,
                ancestors: $nodeList,
                hasChildren: $hasChildren,
            ),
            additionalProperties: false,
            required: ['contentRepositoryId', 'workspaceName', 'dimensionSpacePoint', 'originDimensionSpacePoint', 'nodeAggregateId', 'name', 'nodeType', 'label', 'classification', 'isHidden', 'isHiddenByAncestor', 'isShineThrough', 'tags', 'inheritedTags', 'timestamps', 'properties', 'references', 'children', 'variants', 'ancestors', 'hasChildren'],
        );
    }

    /**
     * A reference in references, written out: the serializer gets references as an array (see from())
     * and validates it against this to tell it from null, which it can't with a $ref, so the referenced node is a copy
     * of Node with nothing included (its includes are null) instead of a $ref to Node as in NodeList
     */
    private static function referenceSchema(): Schema
    {
        return ObjectSchema::create(
            description: 'A referenced node of a reference',
            properties: ObjectProperties::create(
                nodeAggregateId: NodeAggregateId::schema(),
                properties: ObjectSchema::create(
                    description: 'The properties of the reference, serialized as the node\'s',
                    additionalProperties: true,
                ),
                node: Nullable::wrap(self::objectSchema(
                    'Only with include=references.node, else null: the referenced node as getNode returns it without include',
                    NullSchema::create(),
                    NullSchema::create(),
                    NullSchema::create(),
                )),
            ),
            additionalProperties: false,
            required: ['nodeAggregateId', 'properties'],
        );
    }

    /**
     * Whether the value is an asset as the content repository's property converter serializes persisted objects
     */
    private static function isSerializedAsset(mixed $value): bool
    {
        return is_array($value)
            && is_string($value['__flow_object_type'] ?? null)
            && is_string($value['__identifier'] ?? null)
            && is_a($value['__flow_object_type'], AssetInterface::class, true);
    }

    /**
     * @param array<mixed> $serialized
     * @return array{id: string, url: string|null}|null
     */
    private static function serializedAsset(array $serialized): ?array
    {
        $type = $serialized['__flow_object_type'];
        if (!is_string($type) || !class_exists($type) || !is_string($serialized['__identifier'] ?? null)) {
            return null;
        }
        $asset = Bootstrap::$staticObjectManager->get(PersistenceManagerInterface::class)->getObjectByIdentifier($serialized['__identifier'], $type);
        return $asset instanceof AssetInterface ? self::asset($asset) : null;
    }

    /**
     * @return array{id: string, url: string|null}
     */
    private static function asset(AssetInterface $asset): array
    {
        $url = Bootstrap::$staticObjectManager->get(ResourceManager::class)->getPublicPersistentResourceUri($asset->getResource());
        $id = ObjectAccess::getProperty($asset, 'Persistence_Object_Identifier', true);
        return [
            'id' => is_string($id) ? $id : '',
            'url' => is_string($url) ? $url : null,
        ];
    }
}
