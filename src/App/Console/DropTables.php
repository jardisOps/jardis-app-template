<?php

declare(strict_types=1);

namespace App\Console;

use Closure;
use JardisSupport\Migration\Data\Dialect;
use PDO;
use RuntimeException;

/**
 * Drops every table and view of the connection's own database (SQLite: the main database, MySQL/MariaDB:
 * the current database, PostgreSQL: the current schema). Used by db:reset and, with a check, by db:migrate.
 *
 * The check runs before the first DROP and stops everything by throwing. From before the check until the
 * tables are gone no other connection can write into them: SQLite holds the write lock of the database,
 * PostgreSQL an ACCESS EXCLUSIVE lock on every table in the transaction of the drops, MySQL/MariaDB
 * LOCK TABLES … WRITE. Limit in PostgreSQL and MySQL/MariaDB: a table created after the list was read is
 * not locked, and not dropped either.
 *
 * Foreign keys: SQLite `PRAGMA foreign_keys` and MySQL `FOREIGN_KEY_CHECKS` are switched off around the
 * drops and set back to their previous value. PostgreSQL drops without `CASCADE` (dependents first, all
 * tables in one statement), so an object of another schema that depends on one of ours makes the drop fail.
 * A failing drop is undone in SQLite and PostgreSQL; MySQL/MariaDB commits every DROP at once and keeps
 * the earlier ones.
 */
final class DropTables
{
    public function __construct(private readonly PDO $pdo, private readonly Dialect $dialect)
    {
    }

    /**
     * @param Closure(array<string, string>): void|null $check receives the quoted name of each table by its name
     * @return list<string> kind of every dropped object
     */
    public function __invoke(?Closure $check = null): array
    {
        return match ($this->dialect) {
            Dialect::Sqlite => $this->dropSqlite($check),
            Dialect::MySql => $this->dropMysql($check),
            Dialect::Postgres => $this->dropPgsql($check),
        };
    }

    /**
     * @param Closure(array<string, string>): void|null $check
     * @return list<string>
     */
    private function dropSqlite(?Closure $check): array
    {
        $wasOn = (int) ($this->rows('PRAGMA foreign_keys')[0][0] ?? 0) === 1;
        // Has no effect inside a transaction, so it stands around it.
        $this->pdo->exec('PRAGMA foreign_keys = OFF');

        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
            try {
                // type DESC: views ('view') before tables ('table'); sqlite_* are internal.
                $objects = $this->objects("SELECT upper(type), name FROM sqlite_master"
                    . " WHERE type IN ('table', 'view') AND substr(name, 1, 7) <> 'sqlite_' ORDER BY type DESC", '"');
                if ($check !== null) {
                    $check($this->tables($objects));
                }
                $this->drop($objects);
                $this->pdo->exec('COMMIT');
            } catch (\Throwable $e) {
                try {
                    $this->pdo->exec('ROLLBACK');
                } catch (\PDOException) {
                    // SQLite has rolled back already; its error must not cover the first one.
                }

                throw $e;
            }
        } finally {
            $this->pdo->exec('PRAGMA foreign_keys = ' . ($wasOn ? 'ON' : 'OFF'));
        }

        return array_column($objects, 0);
    }

    /**
     * @param Closure(array<string, string>): void|null $check
     * @return list<string>
     */
    private function dropMysql(?Closure $check): array
    {
        if (($this->rows('SELECT DATABASE(), 1')[0][0] ?? null) === null) {
            throw new RuntimeException('no database selected');
        }

        $previous = (int) ($this->rows('SELECT @@FOREIGN_KEY_CHECKS, 1')[0][0] ?? 1);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        try {
            $objects = $this->objects("SELECT IF(TABLE_TYPE = 'VIEW', 'VIEW', 'TABLE'), TABLE_NAME"
                . ' FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_TYPE DESC', '`');
            $tables = $this->tables($objects);
            if ($check === null || $tables === []) {
                $this->drop($objects);

                return array_column($objects, 0);
            }

            $this->pdo->exec('LOCK TABLES ' . implode(' WRITE, ', $tables) . ' WRITE');
            try {
                $check($tables);
                $this->pdo->exec('DROP TABLE ' . implode(', ', $tables));
            } finally {
                $this->pdo->exec('UNLOCK TABLES');
            }
            // A view is not locked above, and a locked session may not drop it.
            $this->drop(array_values(array_filter($objects, static fn (array $o): bool => $o[0] !== 'TABLE')));

            return array_column($objects, 0);
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = ' . $previous);
        }
    }

    /**
     * One transaction, no CASCADE: views, materialized views and foreign tables go first
     * (newest first, so a dependent precedes what it reads), then every table in a single
     * statement, which lets tables that reference each other go together. Extension members
     * and partitions of a dropped parent are left to the database.
     *
     * @param Closure(array<string, string>): void|null $check
     * @return list<string>
     */
    private function dropPgsql(?Closure $check): array
    {
        $schema = $this->rows('SELECT current_schema(), 1')[0][0] ?? null;
        if ($schema === null) {
            throw new RuntimeException('no schema selected');
        }

        $objects = $this->objects("SELECT CASE c.relkind WHEN 'v' THEN 'VIEW' WHEN 'm' THEN 'MATERIALIZED VIEW'"
            . " WHEN 'f' THEN 'FOREIGN TABLE' ELSE 'TABLE' END, c.relname"
            . ' FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace'
            . " WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p', 'v', 'm', 'f')"
            . ' AND NOT c.relispartition'
            . " AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.classid = 'pg_class'::regclass"
            . " AND d.objid = c.oid AND d.deptype = 'e')"
            . " ORDER BY (c.relkind IN ('r', 'p')), c.oid DESC", '"', (string) $schema);
        $tables = $this->tables($objects);

        $this->pdo->beginTransaction();
        try {
            if ($check !== null) {
                if ($tables !== []) {
                    $this->pdo->exec('LOCK TABLE ' . implode(', ', $tables) . ' IN ACCESS EXCLUSIVE MODE');
                }
                $check($tables);
            }
            $this->drop(array_values(array_filter($objects, static fn (array $o): bool => $o[0] !== 'TABLE')));
            if ($tables !== []) {
                $this->pdo->exec('DROP TABLE IF EXISTS ' . implode(', ', $tables));
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        return array_column($objects, 0);
    }

    /** @param list<array{string, string, string}> $objects */
    private function drop(array $objects): void
    {
        foreach ($objects as [$kind, , $identifier]) {
            $this->pdo->exec(sprintf('DROP %s IF EXISTS %s', $kind, $identifier));
        }
    }

    /**
     * @param list<array{string, string, string}> $objects
     * @return array<string, string> quoted name by name
     */
    private function tables(array $objects): array
    {
        return array_column(
            array_filter($objects, static fn (array $object): bool => $object[0] === 'TABLE'),
            2,
            1,
        );
    }

    /**
     * @param string $sql selects kind and name of each object, dependents first
     * @return list<array{string, string, string}> kind, name and quoted name
     */
    private function objects(string $sql, string $quote, ?string $schema = null): array
    {
        $quoted = static fn (string $name): string => $quote . str_replace($quote, $quote . $quote, $name) . $quote;
        $prefix = $schema === null ? '' : $quoted($schema) . '.';

        return array_map(
            static fn (array $row): array => [(string) $row[0], (string) $row[1], $prefix . $quoted((string) $row[1])],
            $this->rows($sql),
        );
    }

    /** @return list<list<string|int|null>> */
    private function rows(string $sql): array
    {
        $statement = $this->pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('query failed: ' . $sql);
        }

        /** @var list<list<string|int|null>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_NUM);

        return $rows;
    }
}
