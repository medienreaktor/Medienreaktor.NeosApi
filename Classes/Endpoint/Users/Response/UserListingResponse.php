<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Users\Response;

use Neos\Api\Endpoint\Users\Schema\UserList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Neos\Domain\Model;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A page of users, as JSON:API's top level: the users in data, the total in meta, the other pages in links
 */
final readonly class UserListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public UserList $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    /**
     * @param iterable<Model\User> $users the users of this page
     * @param int $total how many users there are on all pages
     */
    public static function from(iterable $users, int $total, ListingLinks $links): self
    {
        return new self(UserList::from($users), new ListingMeta($total), $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
