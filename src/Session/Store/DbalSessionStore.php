<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session\Store;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;

/**
 * Keeps sessions in a database table through Doctrine DBAL.
 *
 * Expiry times are Unix timestamps from the injected clock, not the
 * database's, so every application server must keep accurate time.
 */
final class DbalSessionStore implements PrunableSessionStoreInterface
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private string $table = 'sessions',
    ) {
    }

    public function read(string $key): ?string
    {
        $payload = $this->connection->fetchOne(
            sprintf('SELECT payload FROM %s WHERE id = ? AND expires > ?', $this->table),
            [$key, $this->now()],
            [ParameterType::STRING, ParameterType::INTEGER],
        );

        return is_string($payload) ? $payload : null;
    }

    public function write(string $key, string $payload, int $ttl): void
    {
        $row = ['payload' => $payload, 'expires' => $this->now() + $ttl];
        if ($this->update($key, $row) > 0) {
            return;
        }

        try {
            $this->connection->insert($this->table, ['id' => $key] + $row);
        } catch (UniqueConstraintViolationException) {
            // Another request created the row first, or the row was unchanged.
            $this->update($key, $row);
        }
    }

    public function touch(string $key, int $ttl): void
    {
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET expires = ? WHERE id = ? AND expires > ?', $this->table),
            [$this->now() + $ttl, $key, $this->now()],
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    public function delete(string $key): void
    {
        $this->connection->delete($this->table, ['id' => $key]);
    }

    public function prune(): int
    {
        return (int) $this->connection->executeStatement(
            sprintf('DELETE FROM %s WHERE expires <= ?', $this->table),
            [$this->now()],
            [ParameterType::INTEGER],
        );
    }

    /**
     * Add the session table to a schema, for use with migrations.
     */
    public function configureSchema(Schema $schema): void
    {
        if ($schema->hasTable($this->table)) {
            return;
        }

        $table = $schema->createTable($this->table);
        $table->addColumn('id', Types::STRING, ['length' => 64, 'notnull' => true]);
        $table->addColumn('payload', Types::TEXT, ['notnull' => true]);
        $table->addColumn('expires', Types::BIGINT, ['notnull' => true]);
        $table->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create());
        $table->addIndex(['expires'], $this->table . '_expires_idx');
    }

    /**
     * Create the session table if it does not exist.
     */
    public function createTable(): void
    {
        $manager = $this->connection->createSchemaManager();
        if ($manager->tableExists($this->table)) {
            return;
        }

        $schema = new Schema();
        $this->configureSchema($schema);
        $manager->createTable($schema->getTable($this->table));
    }

    private function update(string $key, array $row): int
    {
        return (int) $this->connection->update($this->table, $row, ['id' => $key]);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
