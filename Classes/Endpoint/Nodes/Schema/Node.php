<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Schema;

use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\Nodes\Utility\NodePropertyValueConverter;
use Neos\Api\Endpoint\NodeTypes\Schema\NodeTypeName;
use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceName;
use Neos\ContentRepository\Core\Projection\ContentGraph;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Neos\Domain\NodeLabel\NodeLabelGeneratorInterface;
use Neos\Neos\Domain\SubtreeTagging\NeosSubtreeTag;
use Neos\JsonSchema\ArraySchema;
use Neos\JsonSchema\BooleanSchema;
use Neos\JsonSchema\Nullable;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\ObjectProperties;

/**
 * A node with its properties. What is related to it (children, descendants, ancestors, references, back references,
 * variants) are operations of their own
 *
 * The schema is written out: properties is a map, which schematic can't discover from an array
 */
final readonly class Node implements ProvidesSchema
{
    /**
     * @param list<string> $tags
     * @param list<string> $inheritedTags
     * @param array<string, mixed> $properties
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
    ) {
    }

    /**
     * The node as it was read. The services come from the object manager, a static from() has no injection
     */
    public static function from(ContentGraph\Node $node): self
    {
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
            NodePropertyValueConverter::toRead($node->properties, Bootstrap::$staticObjectManager->get(ResourceManager::class)),
        );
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
            ),
            additionalProperties: false,
            required: ['contentRepositoryId', 'workspaceName', 'dimensionSpacePoint', 'originDimensionSpacePoint', 'nodeAggregateId', 'name', 'nodeType', 'label', 'classification', 'isHidden', 'isHiddenByAncestor', 'isShineThrough', 'tags', 'inheritedTags', 'timestamps', 'properties'],
        );
    }
}
