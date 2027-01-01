<?php

declare(strict_types=1);

namespace App\Console;

use JardisSupport\Contract\DbConnection\ConnectionPoolInterface;
use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\MigrationFiles;
use PDO;

/**
 * Empties the database the kernel resolved from ENV and sets it up again from the migrations.
 *
 * `bin/console db:reset` drops every table and view of the connection's own database
 * (SQLite: the main database, MySQL/MariaDB: the current database, PostgreSQL: the
 * current schema — extension members and partitions of a dropped parent are left to
 * the database), then runs `db:migrate` (App\Console\DbMigrate, reused, not copied).
 * ALL DATA IS LOST; there is no confirmation — the caller decides. In production it refuses.
 *
 * Before the first DROP the driver, the project (DbMigrate::checkProject) and every migration
 * file are checked: found, readable, in the right format. Whether the SQL runs shows only
 * in the emptied database.
 *
 * How each database drops, and what a failing drop leaves behind: App\Console\DropTables.
 * No driver other than sqlite, mysql and pgsql is touched.
 */
final class DbReset
{
    /**
     * @param resource $out receives progress and the result line
     * @param resource $err receives every failure message
     */
    public function __construct(private $out = STDOUT, private $err = STDERR)
    {
    }

    public function __invoke(string $projectRoot, ConnectionPoolInterface|PDO|null $connection, bool $production): int
    {
        if ($production) {
            return $this->fail('refused in production (APP_ENV=prod), it deletes all data');
        }

        if ($connection === null) {
            return $this->fail('no database configured (DB_DRIVER/DB_HOST)');
        }

        try {
            $pdo = $connection instanceof ConnectionPoolInterface ? $connection->getWriter()->pdo() : $connection;
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable $e) {
            return $this->fail(sprintf('database connection failed: %s', $e->getMessage()));
        }

        $dialect = Dialect::tryFrom($driver);
        if ($dialect === null) {
            return $this->fail(sprintf('driver "%s" is not supported (sqlite, mysql, pgsql)', $driver));
        }

        $migrate = new DbMigrate($this->out, $this->err);
        try {
            $migrate->checkProject($projectRoot);
            $files = new MigrationFiles($projectRoot, $dialect);
            $migrations = $files->all();
            array_map($files->statements(...), $migrations);
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
        if ($migrations === []) {
            return $this->fail(sprintf('no schema found for driver "%s", nothing was dropped', $driver));
        }

        try {
            $objects = (new DropTables($pdo, $dialect))();
        } catch (\Throwable $e) {
            return $this->fail(sprintf('dropping failed: %s', $e->getMessage()));
        }

        $views = count(array_filter($objects, static fn (string $kind): bool => $kind !== 'TABLE'));
        fwrite($this->out, sprintf(
            "dropped %d table(s), %d view(s)\n",
            count($objects) - $views,
            $views,
        ));

        $result = $migrate($projectRoot, $pdo, $production);
        if ($result !== 0) {
            $this->fail('the database was emptied, the migration did not complete');
        }

        return $result;
    }

    private function fail(string $message): int
    {
        fwrite($this->err, sprintf("db:reset: %s\n", $message));

        return 1;
    }
}
