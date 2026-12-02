<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me\Schema;

use Neos\Api\Security\ApiCaller;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * What the access token of a request is limited to: its client and the scopes it was issued with. A scope only
 * counts if the account's roles grant its privilege too
 */
final readonly class AccessTokenGrant implements ProvidesSchema
{
    public function __construct(
        public ClientIdentifier $client,
        public ScopeList $scopes,
    ) {
    }

    public static function from(ApiCaller $caller): self
    {
        return new self(
            ClientIdentifier::fromString($caller->clientIdentifier),
            ScopeList::fromStrings(...$caller->scopes),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
