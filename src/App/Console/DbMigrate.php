<?php

declare(strict_types=1);

namespace App\Console;

use FilesystemIterator;
use JardisSupport\Contract\DbConnection\ConnectionPoolInterface;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\Migration;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Runs every migration of the project exactly once in the database the kernel resolved from ENV.
 *
 * `bin/console db:migrate` hands the project to `jardissupport/migration`: first the SQL of the
 * installed Jardis packages, then `.jardis/.migrations/<dialect>/`. Finding and checking the files,
 * the refusal of a draft in production, the version table and the lock are the package's job; its
 * messages are printed as they are. The rows stay, a second run does nothing. The one refusal this
 * command answers itself is a changed draft in a database without rows, see App\Console\RebuildDraft.
 *
 * The package treats a project without `.jardis/.migrations` as one without tables. checkProject()
 * stops where that cannot be true, before the database is touched.
 */
final class DbMigrate
{
    /**
     * @param resource $out receives progress and the result line
     * @param resource $err receives every failure message
     */
    public function __construct(private $out = STDOUT, private $err = STDERR)
    {
    }

    /** @param bool $production refuses a schema that is still a draft */
    public function __invoke(string $projectRoot, ConnectionPoolInterface|PDO|null $connection, bool $production): int
    {
        if ($connection === null) {
            return $this->fail('no database configured (DB_DRIVER/DB_HOST)');
        }

        try {
            $pdo = $connection instanceof ConnectionPoolInterface ? $connection->getWriter()->pdo() : $connection;
        } catch (\Throwable $e) {
            return $this->fail(sprintf('database connection failed: %s', $e->getMessage()));
        }

        $report = function (string $line): void {
            fwrite($this->out, $line . "\n");
        };

        try {
            $this->checkProject($projectRoot);
            $migration = new Migration($projectRoot, $pdo, $production, $report);
            try {
                $result = $migration->run();
            } catch (MigrationRefused $refusal) {
                if ($production) {
                    throw $refusal;
                }
                $draft = (new RebuildDraft($projectRoot, $pdo))($refusal);
                $result = $migration->run();
                $report(sprintf(
                    '%s: the draft has changed, all tables were empty and have been created again.',
                    $draft,
                ));
            }
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }

        fwrite($this->out, sprintf(
            "applied %d, skipped %d, adopted %d\n",
            count($result->applied),
            count($result->skipped),
            count($result->adopted),
        ));

        return 0;
    }

    /**
     * Stops when the migrations of the application are missing although it has tables, or may have some.
     * db:reset asks this before the first DROP.
     *
     * @throws RuntimeException with the way out, or when a directory below `.jardis` cannot be read
     */
    public function checkProject(string $projectRoot): void
    {
        $jardis = $projectRoot . '/.jardis';
        if (!is_dir($jardis)) {
            // src/App/bootstrap.php is written by the first build; the template has neither.
            if (is_file($projectRoot . '/src/App/bootstrap.php')) {
                throw new RuntimeException(
                    '.jardis is missing, the migrations of this application cannot be found.'
                    . ' Ship .jardis/.migrations with the application (image or server).',
                );
            }

            return;
        }

        if (is_dir($jardis . '/.migrations')) {
            return;
        }

        $schema = $this->firstSchemaWithTables($jardis);
        if ($schema !== null) {
            throw new RuntimeException(sprintf(
                '%s has tables, but .jardis/.migrations is missing. Build the project with the Jardis Builder,'
                . ' which writes it, and ship it with the application.',
                substr($schema, strlen($projectRoot) + 1),
            ));
        }
    }

    /** The Builder also writes Schema.<dialect>.sql for a bounded context without tables; that one does not count. */
    private function firstSchemaWithTables(string $directory): ?string
    {
        /** @var iterable<SplFileInfo> $entries */
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($entries as $entry) {
            if (
                preg_match('/^Schema\.[a-z]+\.sql$/', $entry->getFilename()) === 1
                && str_contains((string) file_get_contents($entry->getPathname()), 'CREATE TABLE')
            ) {
                return $entry->getPathname();
            }
        }

        return null;
    }

    private function fail(string $message): int
    {
        fwrite($this->err, sprintf("db:migrate: %s\n", $message));

        return 1;
    }
}
