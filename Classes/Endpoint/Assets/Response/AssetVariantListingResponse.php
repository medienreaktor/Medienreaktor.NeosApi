<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Response;

use Neos\Api\Endpoint\Assets\Schema\AssetList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model\AssetSource\AssetProxy\AssetProxyInterface;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The variants of an image, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class AssetVariantListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public AssetList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<AssetProxyInterface> $proxies
     */
    public static function from(iterable $proxies): self
    {
        $data = AssetList::from($proxies);
        return new self($data, new ListingMeta(count($data->assets)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
