<?php

declare(strict_types=1);

namespace Neos\Api\Tests\Functional\Fixtures;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Configuration\ConfigurationManager;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\Persistence\Doctrine\PersistenceManager;

/**
 * Flow's persistence manager for functional tests against MariaDB, without rebuilding the database for every test
 *
 * Flow updates the schema and generates Doctrine's proxies before every test (compile()) and drops every table after
 * it (tearDown()): DDL for all tables of Flow, Neos and the content repository, twice per test. This one compiles
 * once per process and empties the tables after each test instead, which leaves the same empty database. It also
 * empties them after the first compile, so the rows a killed run left behind don't break the next one.
 *
 * Configured for Testing/Ddev only (Configuration/Testing/Ddev/Objects.yaml), SQLite in memory
 * is fast as it is. A singleton as Flow's: the scope isn't inherited
 */
#[Flow\Scope('singleton')]
final class ReusedSchemaPersistenceManager extends PersistenceManager
{
    private static bool $compiled = false;

    /**
     * Flow injects the settings of the class's package, Neos.Api: the parent needs Neos.Flow's
     *
     * @param array<string,array<mixed>> $settings
     */
    public function injectSettings(array $settings): void
    {
        parent::injectSettings(['persistence' => Bootstrap::$staticObjectManager->get(ConfigurationManager::class)->getConfiguration(
            ConfigurationManager::CONFIGURATION_TYPE_SETTINGS,
            'Neos.Flow.persistence',
        )]);
    }

    public function compile(): bool
    {
        if (self::$compiled) {
            return true;
        }
        self::$compiled = parent::compile();
        if (self::$compiled) {
            $this->emptyTables();
        }
        return self::$compiled;
    }

    public function tearDown(): void
    {
        $this->entityManager->clear();
        $this->emptyTables();
    }

    /**
     * Deletes all rows. Tables with an auto increment that was used are truncated, so it starts at 1 again as in a new
     * table (the content repository's event sequence numbers)
     */
    private function emptyTables(): void
    {
        $connection = $this->entityManager->getConnection();
        $truncate = $connection->fetchFirstColumn(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\' AND AUTO_INCREMENT > 1',
        );
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($connection->createSchemaManager()->listTableNames() as $table) {
                $connection->executeStatement(
                    (in_array($table, $truncate, true) ? 'TRUNCATE TABLE ' : 'DELETE FROM ') . $connection->quoteIdentifier($table),
                );
            }
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
