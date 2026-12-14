<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Response;

use Neos\Api\Endpoint\Assets\Schema\AssetList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingLinks;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model\AssetSource\AssetProxy\AssetProxyInterface;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A page of assets, as JSON:API's top level: the assets in data, the total in meta, the other pages in links
 */
final readonly class AssetListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public AssetList $data,
        public ListingMeta $meta,
        public ListingLinks $links,
    ) {
    }

    /**
     * @param iterable<AssetProxyInterface> $proxies the assets of this page
     * @param int $total how many assets there are on all pages
     */
    public static function from(iterable $proxies, int $total, ListingLinks $links): self
    {
        return new self(AssetList::from($proxies), new ListingMeta($total), $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
