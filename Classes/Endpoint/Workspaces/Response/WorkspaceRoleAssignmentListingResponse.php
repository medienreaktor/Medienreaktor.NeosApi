<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Response;

use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceRoleAssignmentList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Neos\Domain\Model;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The role assignments of a workspace, as JSON:API's top level: the items in data, the total in meta. Not paged, so
 * no links
 */
final readonly class WorkspaceRoleAssignmentListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public WorkspaceRoleAssignmentList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<Model\WorkspaceRoleAssignment> $assignments Neos', sorted by WorkspaceRoleAssignmentList::from()
     */
    public static function from(iterable $assignments): self
    {
        $list = WorkspaceRoleAssignmentList::from($assignments);
        return new self($list, new ListingMeta(count($list->assignments)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
