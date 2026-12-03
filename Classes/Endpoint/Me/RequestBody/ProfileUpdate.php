<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me\RequestBody;

use Neos\Api\Endpoint\Users\Schema\EmailAddress;
use Neos\Api\Endpoint\Users\Schema\PersonNamePart;
use Neos\JsonSchema\Nullable;
use Neos\JsonSchema\ObjectSchema;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\JsonSchema\Support\ObjectProperties;
use Neos\Neos\Domain\Model;

/**
 * Changes to the profile: what is left out or null stays as it is, a preference null is removed
 *
 * The schema is written out, preferences is a map, which schematic can't discover from an array
 */
final readonly class ProfileUpdate implements ProvidesSchema
{
    /**
     * @param array<string, mixed>|null $preferences
     */
    public function __construct(
        public ?PersonNamePart $firstName = null,
        public ?PersonNamePart $lastName = null,
        public ?EmailAddress $email = null,
        public ?array $preferences = null,
    ) {
    }

    public function applyTo(Model\User $user): void
    {
        if ($this->firstName !== null) {
            $user->getName()->setFirstName($this->firstName->value);
        }
        if ($this->lastName !== null) {
            $user->getName()->setLastName($this->lastName->value);
        }
        $this->email?->makePrimaryOf($user);
        if ($this->preferences !== null) {
            $preferences = $user->getPreferences()->getPreferences();
            foreach ($this->preferences as $name => $value) {
                if ($value === null) {
                    unset($preferences[$name]);
                } else {
                    $preferences[$name] = $value;
                }
            }
            $user->getPreferences()->setPreferences($preferences);
        }
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= ObjectSchema::create(
            description: 'Changes to the profile: what is left out or null stays as it is',
            properties: ObjectProperties::create(
                firstName: Nullable::wrap(PersonNamePart::schema()),
                lastName: Nullable::wrap(PersonNamePart::schema()),
                email: Nullable::wrap(EmailAddress::schema()),
                preferences: Nullable::wrap(ObjectSchema::create(
                    description: 'The preferences to set by name, null removes one, the ones left out stay as they are. interfaceLanguage null resets the Neos backend to the default language',
                    examples: [['interfaceLanguage' => 'de', 'studio.uiMode' => 'dark', 'studio.sidebar' => null]],
                    additionalProperties: true,
                )),
            ),
            additionalProperties: false,
        );
    }
}
