<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\StringFormat;
use Neos\Media\Domain\Model;
use Neos\Schematic\Schematic;
use Neos\Utility\ObjectAccess;

final readonly class AssetTagId implements ProvidesSchema
{
    private function __construct(
        public string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return Schematic::instantiate(self::class, $value)->valueOrThrow();
    }

    /**
     * The tag's persistence identifier, read as Flow's PersistenceManager::getIdentifierByObject() does
     */
    public static function fromTag(Model\Tag $tag): self
    {
        $identifier = ObjectAccess::getProperty($tag, 'Persistence_Object_Identifier', true);
        if (!is_string($identifier)) {
            throw new \RuntimeException('The asset tag has no persistence identifier', 1797235200);
        }
        return self::fromString($identifier);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'The ID of an asset tag',
            examples: ['8c2b4c4e-5d0f-4a1e-9a43-6b0e6c1f2d3a'],
            format: StringFormat::uuid,
        );
    }
}
