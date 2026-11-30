<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Me;

use Neos\Api\Endpoint\Me\RequestBody\PasswordChange;
use Neos\Api\Endpoint\Me\RequestBody\ProfileUpdate;
use Neos\Api\Infrastructure\Http\JsonBody;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiCaller;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Security\PrivilegeScopes;
use Neos\Api\Shared\Response\NotFound;
use Neos\Api\Shared\Response\UnprocessableContent;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security;
use Neos\Flow\Security\Authentication\Token\UsernamePassword;
use Neos\Flow\Security\Authentication\TokenAndProviderFactoryInterface;
use Neos\Flow\Security\Cryptography\HashService;
use Neos\Neos\Domain\Service\UserService;
use Neos\OpenApi\Attributes\AuthContext;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The account of the access token
 */
final readonly class Me
{
    /**
     * @var array<string, string> the interface languages of Neos, locale identifier => label
     */
    private array $availableLanguages;

    /**
     * the interface language of a user that chose none
     */
    private string $defaultLanguage;

    /**
     * Flow refuses configuration injection on private properties, so the settings are no promoted properties
     *
     * @param array<string, string> $availableLanguages
     */
    public function __construct(
        private UserService $userService,
        private HashService $hashService,
        private TokenAndProviderFactoryInterface $tokenAndProviderFactory,
        private PrivilegeScopes $privilegeScopes,
        #[Flow\InjectConfiguration(path: 'userInterface.availableLanguages', package: 'Neos.Neos')]
        array $availableLanguages,
        #[Flow\InjectConfiguration(path: 'userInterface.defaultLanguage', package: 'Neos.Neos')]
        string $defaultLanguage,
    ) {
        $this->availableLanguages = $availableLanguages;
        $this->defaultLanguage = $defaultLanguage;
    }

    #[Operation(
        path: '/me',
        method: 'GET',
        summary: 'Get the current account',
        description: 'The account the access token acts as with its roles, the Neos user it belongs to, the client and scopes of the token, and the scopes whose privileges the account holds (privileges), whatever scopes the token has.',
        operationId: 'getMe',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_READ],
        ],
    )]
    public function get(#[AuthContext] ApiCaller $caller): Schema\AuthenticatedToken
    {
        return Schema\AuthenticatedToken::from($caller, $this->privilegeScopes->grantedTo($caller->account));
    }

    #[Operation(
        path: '/me/profile',
        method: 'GET',
        summary: 'Get your profile',
        description: 'The name, email address, interface language and preferences of the Neos user the access token acts as. 404 for an account without a Neos user.',
        operationId: 'getProfile',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_READ],
        ],
    )]
    public function getProfile(#[AuthContext] ApiCaller $caller): Schema\Profile|NotFound
    {
        if ($caller->user === null) {
            return NotFound::because(sprintf('The account %s belongs to no Neos user', $caller->account->getAccountIdentifier()));
        }
        return Schema\Profile::from($caller->user, $this->defaultLanguage);
    }

    #[Operation(
        path: '/me/profile',
        method: 'PATCH',
        summary: 'Change your profile',
        description: 'Changes the given fields and preferences and leaves the others as they are. interfaceLanguage null resets it to Neos.Neos.userInterface.defaultLanguage.',
        operationId: 'updateProfile',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_UPDATE],
        ],
    )]
    public function updateProfile(
        #[AuthContext] ApiCaller $caller,
        #[RequestBody(description: 'The fields and preferences to change')] ProfileUpdate $patch,
        ServerRequestInterface $request,
    ): Schema\Profile|NotFound|UnprocessableContent {
        $user = $caller->user;
        if ($user === null) {
            return NotFound::because(sprintf('The account %s belongs to no Neos user', $caller->account->getAccountIdentifier()));
        }
        if ($patch->interfaceLanguage !== null && !array_key_exists($patch->interfaceLanguage, $this->availableLanguages)) {
            return UnprocessableContent::because(sprintf('There is no interface language %s, available are %s', $patch->interfaceLanguage, implode(', ', array_keys($this->availableLanguages))));
        }
        if ($patch->preferences !== null && array_key_exists(Schema\Profile::INTERFACE_LANGUAGE_PREFERENCE, $patch->preferences)) {
            return UnprocessableContent::because(sprintf('%s is no preference, set interfaceLanguage instead', Schema\Profile::INTERFACE_LANGUAGE_PREFERENCE));
        }
        $patch->applyTo($user);
        // ProfileUpdate can't tell an interfaceLanguage null from one left out
        if ($patch->interfaceLanguage === null && JsonBody::has($request, 'interfaceLanguage')) {
            // no preference: Neos uses its default language
            $preferences = $user->getPreferences()->getPreferences();
            unset($preferences[Schema\Profile::INTERFACE_LANGUAGE_PREFERENCE]);
            $user->getPreferences()->setPreferences($preferences);
        }
        $this->userService->updateUser($user);
        return Schema\Profile::from($user, $this->defaultLanguage);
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
    ): NotFound|UnprocessableContent|null {
        $user = $caller->user;
        if ($user === null) {
            return NotFound::because(sprintf('The account %s belongs to no Neos user', $caller->account->getAccountIdentifier()));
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
            return UnprocessableContent::because('The current password is wrong');
        }
        // Neos.OAuth revokes the tokens of the user's accounts, but the one of this request
        $this->userService->setUserPassword($user, $change->newPassword->value);
        return null;
    }
}
