<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\ContentRepositories\Schema;

use Neos\Api\Shared\Schema\ListingMeta;
use Neos\ContentRepository\Core\SharedModel;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The IDs of all content repositories, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class ContentRepositoryListing implements ProvidesSchema
{
    public function __construct(
        public ContentRepositoryIdList $data,
        public ListingMeta $meta,
    ) {
    }

    public static function from(SharedModel\ContentRepository\ContentRepositoryIds $ids): self
    {
        return new self(ContentRepositoryIdList::from($ids), new ListingMeta($ids->count()));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
