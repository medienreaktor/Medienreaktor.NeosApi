<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Endpoint;

use Neos\Api\Endpoint\Workspaces\Domain\WorkspaceResolver;
use Neos\Api\Security\ApiCaller;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\AccountFactory;
use Neos\Flow\Security\AccountRepository;
use Neos\Neos\Domain\Service\UserService;
use Neos\OAuth\Security\AuthenticatedGrant;
use PHPUnit\Framework\Attributes\Test;

/**
 * The 2.0.x interface other packages call: the account's user, and the Account in place of the ApiCaller
 * (deprecated, until 3.0)
 */
class WorkspaceResolverTest extends ContentRepositoryTestCase
{
    #[Test]
    public function findsTheUserOfAnAccountAndNoneForAnAccountWithoutOne(): void
    {
        $userService = $this->objectManager->get(UserService::class);
        $editor = $userService->createUser('editor', 'password', 'Edda', 'Editor', ['Neos.Neos:Editor']);
        $machine = $this->objectManager->get(AccountFactory::class)->createAccountWithPassword('machine', 'password', ['Neos.Neos:Editor'], 'Neos.Neos:Backend');
        $this->objectManager->get(AccountRepository::class)->add($machine);
        $this->persistenceManager->persistAll();
        $resolver = $this->objectManager->get(WorkspaceResolver::class);

        self::assertSame($editor->getId()->value, $resolver->userOf($this->account('editor'))?->getId()->value);
        self::assertNull($resolver->userOf($machine));
    }

    #[Test]
    public function grantsTheAccountWhatItGrantsItsCaller(): void
    {
        $this->requireLiveWorkspace();
        $userService = $this->objectManager->get(UserService::class);
        $editor = $userService->createUser('editor', 'password', 'Edda', 'Editor', ['Neos.Neos:Editor']);
        $this->addMachineClient('editor-machine', 'editor');
        $this->persistenceManager->persistAll();
        // the owner's permissions on a personal workspace depend on the user, not just on the roles
        $response = $this->post('/api/cr/default/workspaces', $this->token('editor-machine', 'workspaces.create'), ['classification' => 'personal', 'name' => 'mine']);
        self::assertSame(201, $response->getStatusCode(), (string)$response->getBody());

        $resolver = $this->objectManager->get(WorkspaceResolver::class);
        $account = $this->account('editor');
        $caller = ApiCaller::fromGrant(new AuthenticatedGrant($account, 'editor-machine', []), $editor);
        $contentRepositoryId = ContentRepositoryId::fromString('default');

        foreach (['mine', 'live'] as $workspaceName) {
            self::assertEquals(
                $resolver->permissionsOf($contentRepositoryId, WorkspaceName::fromString($workspaceName), $caller),
                $resolver->permissionsOf($contentRepositoryId, WorkspaceName::fromString($workspaceName), $account),
                $workspaceName,
            );
        }
        self::assertTrue($resolver->permissionsOf($contentRepositoryId, WorkspaceName::fromString('mine'), $account)->manage);
    }

    private function account(string $username): Account
    {
        $account = $this->objectManager->get(AccountRepository::class)->findActiveByAccountIdentifierAndAuthenticationProviderName($username, 'Neos.Neos:Backend');
        self::assertInstanceOf(Account::class, $account);
        return $account;
    }
}
