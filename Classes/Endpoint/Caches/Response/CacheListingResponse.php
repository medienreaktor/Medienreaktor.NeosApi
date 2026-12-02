<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Caches\Response;

use Neos\Api\Endpoint\Caches\Schema\CacheList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * All caches, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class CacheListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public CacheList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param array<string,array<string,mixed>> $configurations the caches' configurations by ID, each merged with the Default one
     */
    public static function from(array $configurations): self
    {
        $data = CacheList::from($configurations);
        return new self($data, new ListingMeta(count($data->caches)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
