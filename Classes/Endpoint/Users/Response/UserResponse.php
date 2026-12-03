<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Users\Response;

use Neos\Api\Endpoint\Users\Schema\User;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Neos\Domain\Model;
use Neos\OpenApi\Binding\TypeReference;
use Neos\OpenApi\Response\ApiResponse;

/**
 * A 200 with a user
 *
 * Wraps the User schema, which other bodies nest as well (the listing, UserCreatedResponse)
 */
final readonly class UserResponse implements ApiResponse
{
    use SuccessfulTrait;

    private function __construct(
        private User $user,
    ) {
    }

    public static function from(Model\User $user): self
    {
        return new self(User::from($user));
    }

    public static function bodyType(): TypeReference
    {
        return TypeReference::of(User::class);
    }

    public function body(): User
    {
        return $this->user;
    }
}
