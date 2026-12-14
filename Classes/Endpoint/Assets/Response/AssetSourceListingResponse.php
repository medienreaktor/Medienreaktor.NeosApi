<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Response;

use Neos\Api\Endpoint\Assets\Schema\AssetSourceList;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\ListingMeta;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Media\Domain\Model\AssetSource\AssetSourceInterface;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * All asset sources, as JSON:API's top level: the items in data, the total in meta. Not paged, so no links
 */
final readonly class AssetSourceListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public AssetSourceList $data,
        public ListingMeta $meta,
    ) {
    }

    /**
     * @param iterable<AssetSourceInterface> $assetSources
     */
    public static function from(iterable $assetSources): self
    {
        $data = AssetSourceList::from($assetSources);
        return new self($data, new ListingMeta(count($data->assetSources)));
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
