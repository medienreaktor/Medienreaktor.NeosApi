<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\DataSources\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of data sources
 *
 * @implements \IteratorAggregate<DataSource>
 */
final readonly class DataSourceList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<DataSource>
     */
    public array $dataSources;

    public function __construct(DataSource ...$dataSources)
    {
        $this->dataSources = array_values($dataSources);
    }

    /**
     * The data sources sorted by ID
     *
     * @param iterable<string> $ids
     */
    public static function from(iterable $ids): self
    {
        $ids = [...$ids];
        sort($ids);
        $dataSources = [];
        foreach ($ids as $id) {
            $dataSources[] = new DataSource(DataSourceId::fromString($id));
        }
        return new self(...$dataSources);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->dataSources;
    }
}
