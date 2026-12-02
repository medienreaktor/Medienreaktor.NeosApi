<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites\Response;

use Neos\Api\Endpoint\Sites\Schema\Site;
use Neos\Api\Endpoint\Sites\Schema\SiteList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * All sites, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class SitesListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public SiteList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<Site> $sites
     */
    public static function from(iterable $sites): self
    {
        $data = SiteList::from($sites);
        return new self($data, new ListingMeta(count($data->sites)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
