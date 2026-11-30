<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\SavedSearch;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;

/**
 * The default store: one table, created by the install command.
 *
 * An application that already keeps saved searches somewhere implements the
 * interface against what it has and never sees this class.
 */
final class DbalSavedSearchStore implements SavedSearchStoreInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = 'mas_saved_search',
    ) {
    }

    public function save(SavedSearch $search): void
    {
        $this->connection->delete($this->table, ['token' => $search->token]);

        $this->connection->insert($this->table, [
            'token' => $search->token,
            'schema_id' => $search->schemaId,
            'scope' => $search->scope,
            'title' => $search->title,
            'search_type' => $search->type,
            // Readable on purpose: someone reading the row should be able to
            // tell what the profile does without running it.
            'criteria' => json_encode($search->criteria, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'owner_id' => $search->ownerId,
            'position' => $search->position,
            'created_at' => ($search->createdAt ?? new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function find(string $schemaId, string $token): ?SavedSearch
    {
        $row = $this->connection->fetchAssociative(
            sprintf('SELECT * FROM %s WHERE schema_id = ? AND token = ?', $this->table),
            [$schemaId, $token]
        );

        return $row === false ? null : $this->hydrate($row);
    }

    public function listFor(string $schemaId, string $scope, string $type, ?string $viewer): array
    {
        /*
         * Everyone's shared rows, plus this viewer's own. An application with
         * no user concept stores every row without an owner and therefore sees
         * all of them, which is the honest behaviour for a shared screen.
         */
        $rows = $this->connection->fetchAllAssociative(
            sprintf(
                'SELECT * FROM %s WHERE schema_id = ? AND scope = ? AND search_type = ?'
                . ' AND (owner_id IS NULL OR owner_id = ?) ORDER BY position, title',
                $this->table
            ),
            [$schemaId, $scope, $type, $viewer]
        );

        return array_map(fn (array $row): SavedSearch => $this->hydrate($row), $rows);
    }

    public function delete(string $schemaId, string $token, ?string $viewer): bool
    {
        $existing = $this->find($schemaId, $token);

        if ($existing === null || !$existing->belongsTo($viewer)) {
            return false;
        }

        return $this->connection->delete($this->table, ['schema_id' => $schemaId, 'token' => $token]) > 0;
    }

    /**
     * Idempotent, and safe to run against a database that already has it.
     *
     * The DBAL schema manager answers "is it there" and the platform writes
     * the DDL, so this works on MySQL, PostgreSQL and SQLite without three
     * hand-written CREATE statements drifting apart.
     *
     * @return bool false when the table was already there and nothing ran
     */
    public function install(): bool
    {
        if ($this->connection->createSchemaManager()->tablesExist([$this->table])) {
            return false;
        }

        $schema = new Schema();
        $table = $schema->createTable($this->table);

        $table->addColumn('token', 'string', ['length' => 64]);
        /*
         * The schema id is the schema class's fully qualified name - that is
         * what the registry keys on. 64 characters is a namespace and a half;
         * a longer one would have been truncated on MySQL and the saved search
         * would simply never be found again.
         */
        $table->addColumn('schema_id', 'string', ['length' => 191]);
        $table->addColumn('scope', 'string', ['length' => 191]);
        $table->addColumn('title', 'string', ['length' => 191]);
        $table->addColumn('search_type', 'string', ['length' => 16]);
        $table->addColumn('criteria', 'text');
        $table->addColumn('owner_id', 'string', ['length' => 64, 'notnull' => false]);
        $table->addColumn('position', 'integer', ['default' => 5000]);
        $table->addColumn('created_at', 'datetime_immutable');

        $table->setPrimaryKey(['token']);
        $table->addIndex(['schema_id', 'scope', 'search_type'], $this->table . '_lookup');

        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): SavedSearch
    {
        return new SavedSearch(
            token: (string)$row['token'],
            schemaId: (string)$row['schema_id'],
            scope: (string)$row['scope'],
            title: (string)$row['title'],
            criteria: (array)json_decode((string)$row['criteria'], true, 512, JSON_THROW_ON_ERROR),
            type: (string)$row['search_type'],
            ownerId: $row['owner_id'] === null ? null : (string)$row['owner_id'],
            position: (int)$row['position'],
            createdAt: new \DateTimeImmutable((string)$row['created_at']),
        );
    }

    public function table(): string
    {
        return $this->table;
    }
}
