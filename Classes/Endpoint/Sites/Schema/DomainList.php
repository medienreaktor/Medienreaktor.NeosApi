<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites\Schema;

use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Neos\Domain\Model;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * The domains of a site
 *
 * @implements \IteratorAggregate<Domain>
 */
final readonly class DomainList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<Domain>
     */
    public array $domains;

    public function __construct(Domain ...$domains)
    {
        $this->domains = array_values($domains);
    }

    /**
     * @param iterable<Model\Domain> $domains
     */
    public static function from(iterable $domains, PersistenceManagerInterface $persistenceManager): self
    {
        $items = [];
        foreach ($domains as $domain) {
            $items[] = Domain::from($domain, $persistenceManager);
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
        yield from $this->domains;
    }
}
