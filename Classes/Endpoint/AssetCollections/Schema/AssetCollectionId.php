<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetCollections\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\StringFormat;
use Neos\Media\Domain\Model;
use Neos\Schematic\Schematic;
use Neos\Utility\ObjectAccess;

final readonly class AssetCollectionId implements ProvidesSchema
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
     * The collection's persistence identifier, read as Flow's PersistenceManager::getIdentifierByObject() does
     */
    public static function fromAssetCollection(Model\AssetCollection $assetCollection): self
    {
        $identifier = ObjectAccess::getProperty($assetCollection, 'Persistence_Object_Identifier', true);
        if (!is_string($identifier)) {
            throw new \RuntimeException('The asset collection has no persistence identifier', 1797235201);
        }
        return self::fromString($identifier);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= StringSchema::create(
            description: 'The ID of an asset collection',
            examples: ['8c2b4c4e-5d0f-4a1e-9a43-6b0e6c1f2d3a'],
            format: StringFormat::uuid,
        );
    }
}
