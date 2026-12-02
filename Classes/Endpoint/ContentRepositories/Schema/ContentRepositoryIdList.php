<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\ContentRepositories\Schema;

use Neos\ContentRepository\Core\SharedModel;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The IDs of content repositories
 *
 * @implements \IteratorAggregate<ContentRepositoryId>
 */
final readonly class ContentRepositoryIdList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<ContentRepositoryId>
     */
    public array $contentRepositoryIds;

    public function __construct(ContentRepositoryId ...$contentRepositoryIds)
    {
        $this->contentRepositoryIds = array_values($contentRepositoryIds);
    }

    public static function from(SharedModel\ContentRepository\ContentRepositoryIds $ids): self
    {
        $contentRepositoryIds = [];
        foreach ($ids as $id) {
            $contentRepositoryIds[] = ContentRepositoryId::from($id);
        }
        return new self(...$contentRepositoryIds);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->contentRepositoryIds;
    }
}
