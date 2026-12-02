<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Users\Schema;

use Neos\Flow\Security;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The accounts of a Neos user
 *
 * @implements \IteratorAggregate<Account>
 */
final readonly class AccountList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<Account>
     */
    public array $accounts;

    public function __construct(Account ...$accounts)
    {
        $this->accounts = array_values($accounts);
    }

    /**
     * @param iterable<Security\Account> $accounts
     */
    public static function from(iterable $accounts): self
    {
        $items = [];
        foreach ($accounts as $account) {
            $items[] = Account::from($account);
        }
        return new self(...$items);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->accounts;
    }
}
