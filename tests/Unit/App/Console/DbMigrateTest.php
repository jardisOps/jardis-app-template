<?php

declare(strict_types=1);

namespace Tests\Unit\App\Console;

use App\Console\DbMigrate;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `db:migrate` on SQLite in a temp project. How the files are found, checked and run is tested in
 * `jardissupport/migration`; here: the pre-check, the messages, the exit code and the wiring of `bin/console`.
 */
final class DbMigrateTest extends TestCase
{
    private const DIRECTORY = '.jardis/.migrations/sqlite/';
    private const SCHEMA = self::DIRECTORY . '0001_schema.sql';
    private const PHONE = self::DIRECTORY . '0002_phone.sql';
    private const DRAFT = "-- jardis-migration: 1\n-- state: draft\n-- table: contact (id)\n\n"
        . "CREATE TABLE contact (id INTEGER);\n";
    private const ADD_PHONE = "-- jardis-migration: 1\n\nALTER TABLE contact ADD COLUMN phone TEXT;\n";
    private const BC_SCHEMA = '.jardis/D/S/B/Schema.sqlite.sql';
    private const BOOTSTRAP = 'src/App/bootstrap.php';

    private string $root;

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/dbmigrate-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->out = $this->memoryStream();
        $this->err = $this->memoryStream();
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove($path . '/' . $entry);
                }
            }
            rmdir($path);

            return;
        }

        unlink($path);
    }

    /** @return resource */
    private function memoryStream()
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);

        return $stream;
    }

    private function write(string $relative, string $content): void
    {
        $target = $this->root . '/' . $relative;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0777, true);
        }
        file_put_contents($target, $content);
    }

    private function pdo(string $dsn = 'sqlite::memory:'): PDO
    {
        return new PDO($dsn, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function migrate(?PDO $pdo, bool $production = false): int
    {
        return (new DbMigrate($this->out, $this->err))($this->root, $pdo, $production);
    }

    /** @return list<array<string, mixed>> */
    private function contacts(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT * FROM contact');
        self::assertNotFalse($statement);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /** @param resource $stream */
    private function read($stream): string
    {
        return (string) stream_get_contents($stream, null, 0);
    }

    public function testEveryFileRunsOnceAndTheRowsStay(): void
    {
        $this->write('vendor/jardisx/demo/resources/sql/sqlite.sql', 'CREATE TABLE pkg (id INTEGER);');
        $this->write(self::SCHEMA, self::DRAFT);
        $pdo = $this->pdo();
        self::assertSame(0, $this->migrate($pdo));
        $pdo->exec('INSERT INTO contact VALUES (7)');

        $this->write(self::PHONE, self::ADD_PHONE);
        self::assertSame(0, $this->migrate($pdo));
        self::assertSame([['id' => 7, 'phone' => null]], $this->contacts($pdo));

        self::assertSame(0, $this->migrate($pdo));
        self::assertSame([['id' => 7, 'phone' => null]], $this->contacts($pdo));
        self::assertSame(
            "vendor/jardisx/demo/resources/sql/sqlite.sql: applied.\n"
            . self::SCHEMA . ": applied.\n"
            . "applied 2, skipped 0, adopted 0\n"
            . self::PHONE . ": applied.\n"
            . "applied 1, skipped 2, adopted 0\n"
            . "applied 0, skipped 3, adopted 0\n",
            $this->read($this->out),
        );
        self::assertSame('', $this->read($this->err));
    }

    /** @return array<string, array{array<string, string>, string|null, 2?: bool}> files, message (null: exit 0) */
    public static function projects(): array
    {
        $create = 'CREATE TABLE IF NOT EXISTS a (id INTEGER);';

        return [
            'template without a model' => [[], null],
            'draft' => [[self::SCHEMA => self::DRAFT], null],
            'draft in production' => [[self::SCHEMA => self::DRAFT], 'still a draft', true],
            'BC schema without migrations' => [
                [self::BOOTSTRAP => '', self::BC_SCHEMA => $create],
                '.jardis/.migrations is missing',
            ],
            'BC schema next to migrations' => [[self::BC_SCHEMA => $create, self::SCHEMA => self::DRAFT], null],
            'BC schema without a table' => [[self::BC_SCHEMA => "-- Dialect: SQLite\n-- Database: app\n"], null],
            'built application without .jardis' => [[self::BOOTSTRAP => ''], '.jardis is missing'],
            'built application without a schema' => [
                [self::BOOTSTRAP => '', '.jardis/template.json' => '{}'],
                null,
            ],
            'failing statement' => [
                [self::SCHEMA => self::DRAFT, self::PHONE => "-- jardis-migration: 1\n\nALTER TABLE nope ADD COLUMN x INT;\n"],
                self::PHONE,
            ],
        ];
    }

    /** @param array<string, string> $files */
    #[DataProvider('projects')]
    public function testRunsOrStopsWithAMessage(array $files, ?string $message, bool $production = false): void
    {
        foreach ($files as $path => $content) {
            $this->write($path, $content);
        }

        self::assertSame($message === null ? 0 : 1, $this->migrate($this->pdo(), $production));

        $errors = $this->read($this->err);
        if ($message === null) {
            self::assertSame('', $errors);

            return;
        }
        self::assertStringStartsWith('db:migrate: ', $errors);
        self::assertStringContainsString($message, $errors);
    }

    public function testNoConnectionAndUnknownDriverFail(): void
    {
        self::assertSame(1, $this->migrate(null));
        $pdo = new class ('sqlite::memory:') extends PDO {
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'oci' : parent::getAttribute($attribute);
            }
        };
        self::assertSame(1, $this->migrate($pdo));

        self::assertStringContainsString('db:migrate: no database configured', $this->read($this->err));
        self::assertStringContainsString('db:migrate: No migrations for the PDO driver "oci"', $this->read($this->err));
    }

    public function testUnreadableDirectoryIsReportedNotThrown(): void
    {
        $this->write('.jardis/D/Locked/x.txt', 'x');
        chmod($this->root . '/.jardis/D/Locked', 0000);

        try {
            if (is_readable($this->root . '/.jardis/D/Locked')) {
                self::markTestSkipped('directory permissions are not enforced for this user');
            }
            self::assertSame(1, $this->migrate($this->pdo()));
            self::assertStringContainsString('Locked', $this->read($this->err));
        } finally {
            chmod($this->root . '/.jardis/D/Locked', 0755);
        }
    }

    /** @return array<string, array{string, string, array<string, string>, string|null}> */
    public static function consoleRuns(): array
    {
        $prod = ['APP_ENV' => 'prod'];

        return [
            'db:migrate, process environment only' => ['db:migrate', '', $prod, 'still a draft'],
            'db:import, process environment only' => ['db:import', '', $prod, 'still a draft'],
            'db:reset, process environment only' => ['db:reset', '', $prod, 'refused in production'],
            '.env only' => ['db:migrate', "APP_ENV=prod\n", [], 'still a draft'],
            'process environment before .env' => ['db:migrate', "APP_ENV=prod\n", ['APP_ENV' => 'dev'], null],
            'no APP_ENV at all' => ['db:migrate', '', [], null],
        ];
    }

    /** @param array<string, string> $environment */
    #[DataProvider('consoleRuns')]
    public function testConsoleTakesProductionFromTheEnvironment(
        string $command,
        string $dotEnv,
        array $environment,
        ?string $message,
    ): void {
        $project = dirname(__DIR__, 4);
        $this->write('bin/console', (string) file_get_contents($project . '/bin/console'));
        symlink($project . '/vendor', $this->root . '/vendor');
        $this->write('.env', "DB_DRIVER=sqlite\nDB_PATH=" . $this->root . "/app.sqlite\n" . $dotEnv);
        $this->write(self::SCHEMA, self::DRAFT);

        $process = proc_open(
            [PHP_BINARY, $this->root . '/bin/console', $command],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->root,
            $environment + ['PATH' => (string) getenv('PATH'), 'XDEBUG_MODE' => 'off'],
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $exit = proc_close($process);

        self::assertSame($message === null ? 0 : 1, $exit, $output . $errors);
        if ($message !== null) {
            self::assertStringContainsString($message, $errors);
            self::assertSame('', $output);

            return;
        }
        self::assertStringContainsString(self::SCHEMA . ': applied.', $output);
    }
}
