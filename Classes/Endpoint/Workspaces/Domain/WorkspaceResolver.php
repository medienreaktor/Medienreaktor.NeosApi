<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Domain;

use Neos\Api\Endpoint\ContentRepositories\Schema\ContentRepositoryId;
use Neos\Api\Endpoint\Workspaces\Schema\WorkspaceName;
use Neos\Api\Infrastructure\ContentRepository\ContentRepositoryFinder;
use Neos\Api\Security\AccountPrivileges;
use Neos\Api\Security\ApiCaller;
use Neos\Api\Shared\Response\NotFound;
use Neos\ContentRepository\Core\Feature\Security\Exception\AccessDenied;
use Neos\ContentRepository\Core\SharedModel;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Account;
use Neos\Neos\Domain\Model;
use Neos\Neos\Security\Authorization\ContentRepositoryAuthorizationService;
use Neos\Party\Domain\Service\PartyService;

/**
 * The content repository and workspace of a request → the workspace as the token's account may read it, or the 404
 *
 * Also what the token's account may do in a workspace: always its own roles and Neos user, as for its privileges, not
 * Flow's security context
 *
 * Pass the ApiCaller, which carries the account's Neos user. Passing the Account still works as in 2.0.7, looking the
 * user up for each call; it is deprecated and goes away in 3.0.
 */
#[Flow\Scope('singleton')]
final readonly class WorkspaceResolver
{
    public function __construct(
        private ContentRepositoryFinder $contentRepositoryFinder,
        private ContentRepositoryAuthorizationService $contentRepositoryAuthorizationService,
        private AccountPrivileges $accountPrivileges,
        private PartyService $partyService,
    ) {
    }

    /**
     * The same 404 for a workspace the account may not read as for an unknown one, so workspaces can't be probed
     *
     * @param ApiCaller|Account $caller the Account is deprecated since 2.0.9, pass the ApiCaller
     */
    public function resolve(ContentRepositoryId $contentRepositoryId, WorkspaceName $workspaceName, ApiCaller|Account $caller): ReadableWorkspace|NotFound
    {
        $contentRepository = $this->contentRepositoryFinder->find($contentRepositoryId->toContentRepositoryId());
        if ($contentRepository === null) {
            return NotFound::contentRepository($contentRepositoryId->value);
        }
        $notFound = NotFound::because(sprintf('There is no workspace %s in the content repository %s', $workspaceName->value, $contentRepositoryId->value));
        $workspace = $contentRepository->findWorkspaceByName($workspaceName->toWorkspaceName());
        if ($workspace === null) {
            return $notFound;
        }
        $permissions = $this->permissionsOf($contentRepository->id, $workspace->workspaceName, $caller);
        if (!$permissions->read) {
            return $notFound;
        }
        try {
            $contentGraph = $contentRepository->getContentGraph($workspace->workspaceName);
        } catch (AccessDenied) {
            return $notFound;
        }
        $account = $caller instanceof ApiCaller ? $caller->account : $caller;
        return new ReadableWorkspace($contentRepository, $workspace, $permissions, $contentGraph, $this->accountPrivileges->rolesOf($account), $this->contentRepositoryAuthorizationService);
    }

    /**
     * What the token's account may do in the workspace, by its workspace roles or as the owner (whether the
     * workspace exists or not)
     *
     * @param ApiCaller|Account $caller the Account is deprecated since 2.0.9, pass the ApiCaller
     */
    public function permissionsOf(SharedModel\ContentRepository\ContentRepositoryId $contentRepositoryId, SharedModel\Workspace\WorkspaceName $workspaceName, ApiCaller|Account $caller): Model\WorkspacePermissions
    {
        [$account, $user] = $caller instanceof ApiCaller
            ? [$caller->account, $caller->user]
            : [$caller, $this->userOf($caller)];
        return $this->contentRepositoryAuthorizationService->getWorkspacePermissions(
            $contentRepositoryId,
            $workspaceName,
            $this->accountPrivileges->rolesOf($account),
            $user?->getId(),
        );
    }

    /**
     * The account's Neos user, null for an account without one (PartyService caches it for the request)
     *
     * @deprecated since 2.0.9, removed in 3.0: the ApiCaller carries the user ({@see ApiCaller::$user})
     */
    public function userOf(Account $account): Model\User|null
    {
        $user = $this->partyService->getAssignedPartyOfAccount($account);
        return $user instanceof Model\User ? $user : null;
    }
}
