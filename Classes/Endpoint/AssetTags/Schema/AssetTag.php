<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags\Schema;

use Neos\Flow\Core\Bootstrap;
use Neos\JsonSchema\IntegerSchema;
use Neos\JsonSchema\Nullable;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;

/**
 * A tag of the media library with its child tags, tags form a tree
 *
 * children contains AssetTag itself, see AssetTagList: so the schema is written out
 */
final readonly class AssetTag implements ProvidesSchema
{
    /**
     * @param AssetTagId|null $parentId the parent tag, null for a tag at the root
     * @param int $assetCount how many assets have the tag, counted as Neos does: also the ones the account can't see
     * @param AssetTagList $children typed iterable, not AssetTagList, see there
     */
    public function __construct(
        public AssetTagId $id,
        public string $label,
        public ?AssetTagId $parentId,
        public int $assetCount,
        public iterable $children,
    ) {
    }

    /**
     * The tag with its descendants, as far as the account may see them
     *
     * The asset count needs the AssetRepository: a static named constructor can't have it injected, so it is fetched
     * from Flow's object manager, as Flow does where its injection can't reach
     */
    public static function from(Model\Tag $tag): self
    {
        $parent = $tag->getParent();
        return new self(
            AssetTagId::fromTag($tag),
            $tag->getLabel(),
            $parent !== null ? AssetTagId::fromTag($parent) : null,
            Bootstrap::$staticObjectManager->get(AssetRepository::class)->countByTag($tag),
            AssetTagList::from($tag->getChildren()),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'A tag of the media library with its child tags',
            properties: ObjectProperties::create(
                id: AssetTagId::schema(),
                label: AssetTagLabel::schema(),
                parentId: Nullable::wrap(AssetTagId::schema()),
                assetCount: IntegerSchema::create(description: 'How many assets have the tag, counted as Neos does: also the ones the account can\'t see', minimum: 0),
                // the very schema of AssetTagList, see NodeList
                children: AssetTagList::schema(),
            ),
            additionalProperties: false,
            required: ['id', 'label', 'parentId', 'assetCount', 'children'],
        );
    }
}
