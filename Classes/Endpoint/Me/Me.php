<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me;

use Neos\Api\Endpoint\Me\RequestBody\PasswordChange;
use Neos\Api\Endpoint\Me\RequestBody\ProfileUpdate;
use Neos\Api\Endpoint\Me\Response\MeResponse;
use Neos\Api\Endpoint\Me\Response\ProfileResponse;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiCaller;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Security\PrivilegeScopes;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\Flow\Security;
use Neos\Flow\Security\Authentication\Token\UsernamePassword;
use Neos\Flow\Security\Authentication\TokenAndProviderFactoryInterface;
use Neos\Flow\Security\Cryptography\HashService;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Service\UserService;
use Neos\OpenApi\Attributes\AuthContext;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;
use Neos\Party\Domain\Service\PartyService;

/**
 * The account of the access token
 */
final readonly class Me
{
    public function __construct(
        private PartyService $partyService,
        private UserService $userService,
        private HashService $hashService,
        private TokenAndProviderFactoryInterface $tokenAndProviderFactory,
        private PrivilegeScopes $privilegeScopes,
    ) {
    }

    #[Operation(
        path: '/me',
        method: 'GET',
        summary: 'Get the current account',
        description: 'The account the access token acts as with its roles, the client and scopes of the token, and the scopes whose privileges the account holds (privileges), whatever scopes the token has.',
        operationId: 'getMe',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_READ],
        ],
    )]
    public function get(#[AuthContext] ApiCaller $caller): MeResponse
    {
        return MeResponse::from($caller, $this->privilegeScopes->grantedTo($caller->account));
    }

    #[Operation(
        path: '/me/profile',
        method: 'GET',
        summary: 'Get your profile',
        description: 'The ID, name, email address and preferences (the interface language among them) of the Neos user the access token acts as. 404 for an account without a Neos user.',
        operationId: 'getProfile',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_READ],
        ],
    )]
    public function getProfile(#[AuthContext] ApiCaller $caller): ProfileResponse|NotFoundResponse
    {
        $user = $this->partyService->getAssignedPartyOfAccount($caller->account);
        if (!$user instanceof User) {
            return NotFoundResponse::because(sprintf('The account %s belongs to no Neos user', $caller->account->getAccountIdentifier()));
        }
        return ProfileResponse::from($user);
    }

    #[Operation(
        path: '/me/profile',
        method: 'PATCH',
        summary: 'Change your profile',
        description: 'Changes the given fields and preferences and leaves the others as they are. The interface language is the preference interfaceLanguage, one of the languages of GET /options/profile.',
        operationId: 'updateProfile',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_UPDATE],
        ],
    )]
    public function updateProfile(
        #[AuthContext] ApiCaller $caller,
        #[RequestBody(description: 'The fields and preferences to change')] ProfileUpdate $patch,
    ): ProfileResponse|NotFoundResponse {
        $user = $this->partyService->getAssignedPartyOfAccount($caller->account);
        if (!$user instanceof User) {
            return NotFoundResponse::because(sprintf('The account %s belongs to no Neos user', $caller->account->getAccountIdentifier()));
        }
        $patch->applyTo($user);
        $this->userService->updateUser($user);
        return ProfileResponse::from($user);
    }

    #[Operation(
        path: '/me/password',
        method: 'PUT',
        summary: 'Change your password',
        description: 'Sets the password of the Neos user the access token acts as, for all of its accounts that log in with one, ends its sessions and revokes the OAuth tokens of its accounts (access and refresh tokens, authorization codes) but the access token of this request. 404 for an account without a Neos user.',
        operationId: 'changePassword',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_PASSWORD],
        ],
    )]
    public function changePassword(
        #[AuthContext] ApiCaller $caller,
        #[RequestBody(description: 'The current password and the new one')] PasswordChange $change,
    ): NotFoundResponse|UnprocessableContentResponse|null {
        $user = $this->partyService->getAssignedPartyOfAccount($caller->account);
        if (!$user instanceof User) {
            return NotFoundResponse::because(sprintf('The account %s belongs to no Neos user', $caller->account->getAccountIdentifier()));
        }
        // the accounts setUserPassword() changes, those of providers with a username and password token, must include
        // an active one that logs in with the current password, as Flow's PersistedUsernamePasswordProvider checks it
        $passwordProviderNames = [];
        foreach ($this->tokenAndProviderFactory->getTokens() as $token) {
            if ($token instanceof UsernamePassword) {
                $passwordProviderNames[$token->getAuthenticationProviderName()] = true;
            }
        }
        $isCurrentPassword = false;
        foreach ($user->getAccounts() as $account) {
            /** @var Security\Account $account */
            $credentialsSource = $account->getCredentialsSource();
            if (
                isset($passwordProviderNames[$account->getAuthenticationProviderName()])
                && $account->isActive()
                && is_string($credentialsSource)
                && $credentialsSource !== ''
                && $this->hashService->validatePassword($change->currentPassword, $credentialsSource)
            ) {
                $isCurrentPassword = true;
                break;
            }
        }
        if (!$isCurrentPassword) {
            return UnprocessableContentResponse::because('The current password is wrong');
        }
        // Neos.OAuth revokes the tokens of the user's accounts, but the one of this request
        $this->userService->setUserPassword($user, $change->newPassword->value);
        return null;
    }
}
