<?php

declare(strict_types=1);

namespace Tests\Unit\App\Console;

use App\Console\CacheClean;
use JardisAdapter\Cache\Adapter\CacheDatabase;
use JardisAdapter\Cache\Adapter\CacheMemory;
use JardisAdapter\Cache\Cache;
use JardisSupport\Contract\Kernel\DomainKernelInterface;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

/**
 * The command only calls the package: `CacheDatabase::cleanExpired()` on every database layer of the
 * kernel's `Cache`. Held here against a real `Cache` (memory + database layer) on SQLite with the table
 * of the package's own SQL file: what is expired is gone, what is valid stays, and the exit codes.
 */
final class CacheCleanTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        $this->out = fopen('php://memory', 'w+') ?: throw new \RuntimeException('no stream');
        $this->err = fopen('php://memory', 'w+') ?: throw new \RuntimeException('no stream');
    }

    /**
     * @param resource $stream
     */
    private function text($stream): string
    {
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    private function kernel(?CacheInterface $cache): DomainKernelInterface
    {
        $kernel = $this->createStub(DomainKernelInterface::class);
        $kernel->method('cache')->willReturn($cache);

        return $kernel;
    }

    private function pdo(bool $withTable = true): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($withTable) {
            $sql = dirname(__DIR__, 4) . '/vendor/jardisadapter/cache/resources/sql/sqlite.sql';
            self::assertFileExists($sql, 'run `make install` first');
            $pdo->exec((string) file_get_contents($sql));
        }

        return $pdo;
    }

    private function rows(PDO $pdo, string $where = '1 = 1'): int
    {
        $statement = $pdo->query('SELECT COUNT(*) FROM cache WHERE ' . $where);
        self::assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }

    private function clean(?CacheInterface $cache): int
    {
        return (new CacheClean($this->out, $this->err))($this->kernel($cache));
    }

    public function testItDeletesTheExpiredRowAndKeepsTheValidOneAndExitsZero(): void
    {
        $pdo = $this->pdo();
        $layer = new CacheDatabase($pdo, namespace: 'app');
        $cache = new Cache([new CacheMemory('app'), $layer]);
        self::assertTrue($cache->set('old', 'a', 60));
        self::assertTrue($cache->set('fresh', 'b', 3600));
        self::assertTrue($cache->set('forever', 'c'));
        $pdo->exec('UPDATE cache SET expires_at = 1 WHERE expires_at = (SELECT MIN(expires_at) FROM cache)');
        self::assertSame(3, $this->rows($pdo));

        $exit = $this->clean($cache);

        self::assertSame(0, $exit, $this->text($this->err));
        self::assertSame(2, $this->rows($pdo));
        self::assertSame(0, $this->rows($pdo, 'expires_at = 1'));
        self::assertSame(1, $this->rows($pdo, 'expires_at IS NULL'));
        self::assertSame("cache: database layer 1 cleaned\n", $this->text($this->out));
        self::assertSame('', $this->text($this->err));
    }

    public function testAMissingTableIsExitOne(): void
    {
        $cache = new Cache([new CacheMemory('app'), new CacheDatabase($this->pdo(false), namespace: 'app')]);

        $exit = $this->clean($cache);

        self::assertSame(1, $exit);
        self::assertStringContainsString('database layer 1 failed', $this->text($this->err));
        self::assertSame('', $this->text($this->out));
    }

    public function testWithoutACacheItIsASetupError(): void
    {
        self::assertSame(2, $this->clean(null));
        self::assertStringContainsString('no cache', $this->text($this->err));
    }

    public function testWithoutADatabaseLayerItIsASetupError(): void
    {
        self::assertSame(2, $this->clean(new Cache([new CacheMemory('app')])));
        self::assertStringContainsString('no database layer', $this->text($this->err));
        self::assertSame('', $this->text($this->out));
    }
}
