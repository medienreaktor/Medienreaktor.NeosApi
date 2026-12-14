<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Response;

use Neos\Api\Endpoint\Assets\Schema\Asset;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Media\Domain\Model\AssetSource\AssetProxy\AssetProxyInterface;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with an asset
 *
 * Wraps the Asset schema, which other bodies nest as well (the listings, AssetCreatedResponse)
 */
final readonly class AssetResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private Asset $asset,
    ) {
    }

    public static function from(AssetProxyInterface $proxy): self
    {
        return new self(Asset::from($proxy));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(Asset::class);
    }

    public function body(): Asset
    {
        return $this->asset;
    }
}
