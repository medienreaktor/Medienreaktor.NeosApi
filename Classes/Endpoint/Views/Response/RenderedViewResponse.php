<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Views\Response;

use Neos\Api\Endpoint\Views\Schema\ViewData;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with the data of a view
 *
 * Not a plain return type: the data is free-form, so there is no class to instantiate, the decoded JSON passes the
 * ViewData schema as it is
 */
final readonly class RenderedViewResponse implements ApiResponse
{
    use SuccessfulTrait;

    /**
     * @param array<string, mixed>|\stdClass $data an empty object as \stdClass, so it is encoded as {}
     */
    public function __construct(
        private array|\stdClass $data,
    ) {
    }

    public static function description(): string
    {
        return 'The view was rendered';
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(ViewData::class);
    }

    /**
     * @return array<string, mixed>|\stdClass
     */
    public function body(): array|\stdClass
    {
        return $this->data;
    }
}
