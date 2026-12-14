<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Response;

use Neos\Api\Endpoint\Workspaces\Schema\Change;
use Neos\Api\Endpoint\Workspaces\Schema\ChangeList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A page of changes, as JSON:API's top level: the changes in data, the total in meta, the other pages in links
 */
final readonly class ChangeListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public ChangeList $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    /**
     * @param iterable<Change> $changes the changes of this page
     * @param int $total how many changes there are on all pages
     */
    public static function from(iterable $changes, int $total, ListingLinks $links): self
    {
        return new self(ChangeList::from($changes), new ListingMeta($total), $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
