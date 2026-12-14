<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags\Response;

use Neos\Api\Endpoint\AssetTags\Schema\AssetTag;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with an asset tag and its child tags
 *
 * Wraps the AssetTag schema, which other bodies nest as well (the listing, AssetTagCreatedResponse)
 */
final readonly class AssetTagResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private AssetTag $assetTag,
    ) {
    }

    public static function from(Model\Tag $tag, AssetRepository $assetRepository): self
    {
        return new self(AssetTag::from($tag, $assetRepository));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(AssetTag::class);
    }

    public function body(): AssetTag
    {
        return $this->assetTag;
    }
}
