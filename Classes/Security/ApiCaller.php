<?php

declare(strict_types=1);

namespace Neos\Api\Security;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Account;
use Neos\Neos\Domain\Model\User;
use Neos\OAuth\Security\AuthenticatedGrant;

/**
 * Who calls an operation: the #[AuthContext] argument of every secured operation
 *
 * The account's roles decide what the caller may do, the scopes can only narrow that down. Plain values, the API's
 * schema types for them are built where they are returned (Me\Schema\CurrentAccount::from()). The user is the
 * account's Neos user, null for an account without one
 */
#[Flow\Proxy(false)]
final readonly class ApiCaller
{
    /**
     * @param list<string> $scopes
     * @param string|null $accessTokenIdentifier the identifier of the token's record in Neos.OAuth
     */
    private function __construct(
        public Account $account,
        public ?User $user,
        public string $clientIdentifier,
        public array $scopes,
        public ?string $accessTokenIdentifier,
    ) {
    }

    /**
     * @internal Neos.Api's auth context provider builds the caller; an operation receives it as its #[AuthContext]
     */
    public static function fromGrant(AuthenticatedGrant $grant, ?User $user): self
    {
        return new self($grant->account, $user, $grant->clientIdentifier, $grant->scopes, $grant->accessTokenIdentifier);
    }

    /**
     * Whether the user is the caller's own
     */
    public function isUser(User $user): bool
    {
        return $this->user !== null && $this->user->getId()->equals($user->getId());
    }
}
