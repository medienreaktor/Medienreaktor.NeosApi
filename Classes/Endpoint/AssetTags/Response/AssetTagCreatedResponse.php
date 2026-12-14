<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\AssetTags\Response;

use Neos\Api\Endpoint\AssetTags\Schema\AssetTag;
use Neos\Api\Shared\Response\CreatedTrait;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponseWithHeaders;

/**
 * A 201 with the new asset tag and where to find it
 */
final readonly class AssetTagCreatedResponse implements ApiResponseWithHeaders
{
    use CreatedTrait;

    private function __construct(
        private AssetTag $assetTag,
    ) {
    }

    public static function from(Model\Tag $tag, AssetRepository $assetRepository): self
    {
        return new self(AssetTag::from($tag, $assetRepository));
    }

    public static function description(): string
    {
        return 'The asset tag was created';
    }

    public static function locationDescription(): string
    {
        return 'The URI of the new asset tag, relative to the request URI';
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(AssetTag::class);
    }

    public function body(): AssetTag
    {
        return $this->assetTag;
    }

    public function headers(): array
    {
        // resolved against POST …/assettags, this is …/assettags/{id}, whatever the API's URI prefix is
        return ['Location' => 'assettags/' . $this->assetTag->id->value];
    }
}
