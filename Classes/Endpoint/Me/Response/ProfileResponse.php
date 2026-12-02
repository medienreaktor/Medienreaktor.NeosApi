<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me\Response;

use Neos\Api\Endpoint\Users\Schema\EmailAddress;
use Neos\Api\Endpoint\Users\Schema\UserId;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\JsonSchema\Nullable;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\StringSchema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\Neos\Domain\Model;
use Neos\OpenApi\Response\ApiResponse;

/**
 * The Neos user of an account and what it may change about itself
 *
 * The schema is written out, preferences is a map, which schematic can't discover from an array
 */
final readonly class ProfileResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    /**
     * @param array<string, mixed> $preferences
     */
    public function __construct(
        public UserId $userId,
        public string $firstName,
        public string $lastName,
        public ?EmailAddress $email,
        public array $preferences,
    ) {
    }

    public static function from(Model\User $user): self
    {
        return new self(
            UserId::from($user),
            $user->getName()->getFirstName(),
            $user->getName()->getLastName(),
            EmailAddress::primaryOf($user),
            $user->getPreferences()->getPreferences(),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'The Neos user of an account and what it may change about itself',
            properties: ObjectProperties::create(
                userId: UserId::schema(),
                firstName: StringSchema::create(),
                lastName: StringSchema::create(),
                email: Nullable::wrap(EmailAddress::schema()),
                preferences: ObjectSchema::create(
                    description: 'The preferences by name: Neos\' own, e.g. interfaceLanguage, the locale of the Neos backend (one of GET /options/profile, the default one if absent), and free-form ones of clients, e.g. studio.uiMode. Prefix the names of a client with it to avoid clashes',
                    examples: [['interfaceLanguage' => 'de', 'studio.uiMode' => 'dark']],
                    additionalProperties: true,
                ),
            ),
            additionalProperties: false,
            required: ['userId', 'firstName', 'lastName', 'email', 'preferences'],
        );
    }
}
