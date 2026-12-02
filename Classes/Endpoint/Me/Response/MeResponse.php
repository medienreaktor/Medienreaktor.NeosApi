<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me\Response;

use Neos\Api\Endpoint\Me\Schema\AccessTokenGrant;
use Neos\Api\Endpoint\Me\Schema\ScopeList;
use Neos\Api\Endpoint\Users\Schema\Account;
use Neos\Api\Security\ApiCaller;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The account an access token acts as and what the token grants
 */
final readonly class MeResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    /**
     * @param ScopeList $privileges the scopes whose privileges the account holds by its roles, sorted: what a token of the account could do with them, whatever scopes this one has, e.g. to show what the user may do
     */
    public function __construct(
        public Account $account,
        public AccessTokenGrant $token,
        public ScopeList $privileges,
    ) {
    }

    /**
     * @param list<string> $privileges the scopes whose privileges the account's roles grant, resolved by the endpoint
     */
    public static function from(ApiCaller $caller, array $privileges): self
    {
        return new self(
            Account::from($caller->account),
            AccessTokenGrant::from($caller),
            ScopeList::fromStrings(...$privileges),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
