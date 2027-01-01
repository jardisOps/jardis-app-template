<?php

declare(strict_types=1);

namespace App\Console;

use JardisSupport\Migration\Data\Dialect;
use JardisSupport\Migration\Data\MigrationFile;
use JardisSupport\Migration\Data\SchemaState;
use JardisSupport\Migration\Exception\MigrationRefused;
use JardisSupport\Migration\MigrationFiles;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Drops the tables of a changed draft schema when no row is lost, so that db:migrate can create them again.
 *
 * Every build rewrites `0001_schema.sql` while it says `-- state: draft`, and `jardissupport/migration`
 * refuses a file that changed after it ran. This class answers that one refusal: the refused file is the
 * draft, its checksum differs from the one in the version table, and no table of the database has a row,
 * including tables the new draft no longer knows. In every other case the refusal stands.
 * Production is the caller's check. Check and drop run under one lock, see App\Console\DropTables.
 */
final class RebuildDraft
{
    private const VERSION_TABLE = 'jardis_migration';

    /** Rows that may go: the new run writes the version table again, and a cache refills itself. */
    private const EXPENDABLE = [self::VERSION_TABLE, 'cache'];

    private const NAMED_TABLES = 5;

    public function __construct(private readonly string $projectRoot, private readonly PDO $pdo)
    {
    }

    /**
     * @return string label of the draft
     * @throws MigrationRefused the given refusal, when it has another reason
     * @throws RuntimeException when tables have rows; nothing was dropped
     */
    public function __invoke(MigrationRefused $refusal): string
    {
        $dialect = Dialect::from((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $files = new MigrationFiles($this->projectRoot, $dialect);
        $migrations = $files->all();
        $draft = $this->refusedDraft($migrations, $refusal);
        // As in db:reset: whatever can be read is read before the first DROP.
        array_map($files->statements(...), $migrations);

        try {
            (new DropTables($this->pdo, $dialect))(function (array $tables) use ($draft, $refusal): void {
                $this->check($tables, $draft, $refusal);
            });
        } catch (PDOException $e) {
            throw new RuntimeException(sprintf(
                '%s Dropping the empty tables failed: %s',
                $refusal->getMessage(),
                $e->getMessage(),
            ), 0, $e);
        }

        return $draft->file->label;
    }

    /**
     * Runs under the lock of DropTables. Asks for the checksum again, because another process may have created
     * the tables in the meantime.
     *
     * @param array<string, string> $tables quoted name by name
     */
    private function check(array $tables, MigrationFile $draft, MigrationRefused $refusal): void
    {
        if (!isset($tables[self::VERSION_TABLE]) || !$this->hasChanged($draft, $tables[self::VERSION_TABLE])) {
            throw $refusal;
        }

        $filled = $this->tablesWithRows($tables);
        if ($filled === []) {
            return;
        }

        $more = count($filled) - self::NAMED_TABLES;
        throw new RuntimeException(sprintf(
            '%s Tables with rows: %s%s.',
            $refusal->getMessage(),
            implode(', ', array_slice($filled, 0, self::NAMED_TABLES)),
            $more > 0 ? sprintf(' and %d more', $more) : '',
        ));
    }

    /**
     * The package names the refused file at the start of its message; the reason is not read from the text.
     *
     * @param list<MigrationFile> $migrations
     */
    private function refusedDraft(array $migrations, MigrationRefused $refusal): MigrationFile
    {
        foreach ($migrations as $migration) {
            if (
                $migration->header?->state === SchemaState::Draft
                && str_starts_with($refusal->getMessage(), $migration->file->label . ': ')
            ) {
                return $migration;
            }
        }

        throw $refusal;
    }

    private function hasChanged(MigrationFile $draft, string $versionTable): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT checksum FROM ' . $versionTable . ' WHERE source = ? AND file_name = ?',
        );
        $statement->execute([$draft->file->source, $draft->file->fileName]);
        $checksums = $statement->fetchAll(PDO::FETCH_COLUMN);

        return $checksums !== [] && $checksums[0] !== $draft->checksum;
    }

    /**
     * @param array<string, string> $tables quoted name by name
     * @return list<string>
     */
    private function tablesWithRows(array $tables): array
    {
        $filled = [];
        foreach (array_diff_key($tables, array_flip(self::EXPENDABLE)) as $name => $identifier) {
            $statement = $this->pdo->query('SELECT 1 FROM ' . $identifier . ' LIMIT 1');
            if ($statement === false || $statement->fetchAll() !== []) {
                $filled[] = (string) $name;
            }
        }

        return $filled;
    }
}
