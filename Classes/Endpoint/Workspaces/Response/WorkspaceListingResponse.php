<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Response;

use Neos\Api\Endpoint\Workspaces\Schema\Workspace;
use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The workspaces of a content repository the account may read, as JSON:API's top level: the items in data, the total
 * in meta. Not paged, so no links
 */
final readonly class WorkspaceListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public WorkspaceList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<Workspace> $workspaces in their order
     */
    public static function from(iterable $workspaces): self
    {
        $list = WorkspaceList::from($workspaces);
        return new self($list, new ListingMeta(count($list->workspaces)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
