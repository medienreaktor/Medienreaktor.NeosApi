<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Options\Schema;

use Neos\Flow\Security\Policy\Role;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of roles that can be assigned to an account
 *
 * @implements \IteratorAggregate<AccountRole>
 */
final readonly class AccountRoleList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<AccountRole>
     */
    public array $roles;

    public function __construct(AccountRole ...$roles)
    {
        $this->roles = array_values($roles);
    }

    /**
     * The roles sorted by label, then identifier
     *
     * @param iterable<Role> $roles
     */
    public static function from(iterable $roles): self
    {
        $roles = [...$roles];
        usort($roles, static fn (Role $a, Role $b) => strcasecmp($a->getLabel(), $b->getLabel()) ?: strcmp($a->getIdentifier(), $b->getIdentifier()));
        $accountRoles = [];
        foreach ($roles as $role) {
            $accountRoles[] = AccountRole::from($role);
        }
        return new self(...$accountRoles);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->roles;
    }
}
