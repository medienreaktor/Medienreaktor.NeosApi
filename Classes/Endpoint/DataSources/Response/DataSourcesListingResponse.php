<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\DataSources\Response;

use Neos\Api\Endpoint\DataSources\Schema\DataSourceList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * All data sources, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class DataSourcesListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    public function __construct(
        public DataSourceList $data,
        public ListingMeta $meta,
    ) {
    }

    public static function from(DataSourceList $data): self
    {
        return new self($data, new ListingMeta(count($data->dataSources)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
