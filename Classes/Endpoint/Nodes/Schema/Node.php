<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeName;
use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceName;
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
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\ObjectProperties;

/**
 * A node with its properties and whether it has children. What is related to it (children, descendants, ancestors,
 * references, back references, variants) are operations of their own
 *
 * The schema is written out: properties is a map, which schematic can't discover from an array
 */
final readonly class Node implements ProvidesSchema
{
    /**
     * @param list<string> $tags
     * @param list<string> $inheritedTags
     * @param array<string, mixed> $properties
     * @param bool $hasChildren whether the node has child nodes (of the requested node types)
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
        public bool $hasChildren,
    ) {
    }

    /**
     * The node, read in its own subgraph: with the visibility it was read with. The services come from the object
     * manager, a static from() has no injection
     *
     * @param ContentGraph\Filter\NodeType\NodeTypeCriteria|null $hasChildrenOf the child nodes hasChildren counts, all if null
     */
    public static function from(ContentGraph\Node $node, ?ContentGraph\Filter\NodeType\NodeTypeCriteria $hasChildrenOf = null): self
    {
        $subgraph = Bootstrap::$staticObjectManager->get(ContentRepositoryRegistry::class)->subgraphForNode($node);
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
            $subgraph->countChildNodes($node->aggregateId, ContentGraph\Filter\CountChildNodesFilter::create(nodeTypes: $hasChildrenOf)) > 0,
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
        return $schema ??= ObjectSchema::create(
            description: 'A node in a workspace and dimension space point',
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
                hasChildren: BooleanSchema::create(description: 'Whether the node has child nodes, of the node types of hasChildrenOfNodeType if given, e.g. for the toggle of a tree'),
            ),
            additionalProperties: false,
            required: ['contentRepositoryId', 'workspaceName', 'dimensionSpacePoint', 'originDimensionSpacePoint', 'nodeAggregateId', 'name', 'nodeType', 'label', 'classification', 'isHidden', 'isHiddenByAncestor', 'isShineThrough', 'tags', 'inheritedTags', 'timestamps', 'properties', 'hasChildren'],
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
