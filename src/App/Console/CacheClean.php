<?php

declare(strict_types=1);

namespace App\Console;

use JardisAdapter\Cache\Adapter\CacheDatabase;
use JardisAdapter\Cache\Cache;
use JardisSupport\Contract\Kernel\DomainKernelInterface;

/**
 * `bin/console cache:clean` — deletes the expired entries of the database layer of the
 * kernel's cache. Nothing in `jardisadapter/cache` schedules this: `get()`/`has()` only
 * remove the entry they hit, so a table with a TTL keeps growing until something calls
 * `CacheDatabase::cleanExpired()`. This command is that caller (run it from cron or the
 * scheduler, e.g. `make console ARGS=cache:clean`).
 *
 * Wiring only: the kernel's cache is a `Cache` with layers, every layer of type
 * `CacheDatabase` is asked to `cleanExpired()`; the SQL is the package's.
 * Other layers (memory, apcu, redis) expire by themselves and are not touched.
 *
 * Exit codes: 0 when every database layer cleaned; 1 when a layer reports `false` (the
 * table is missing or the statement failed); 2 for a setup error (no cache, no database layer).
 */
final class CacheClean
{
    /**
     * @param resource $out receives one line per database layer
     * @param resource $err receives every failure message
     */
    public function __construct(private $out = STDOUT, private $err = STDERR)
    {
    }

    public function __invoke(DomainKernelInterface $kernel): int
    {
        $cache = $kernel->cache();
        if (!$cache instanceof Cache) {
            return $this->fail(
                'no cache: set CACHE_LAYERS with a db layer and install jardisadapter/cache',
                2,
            );
        }

        $layers = array_values(array_filter(
            $cache->getLayers(),
            static fn (object $layer): bool => $layer instanceof CacheDatabase,
        ));
        if ($layers === []) {
            return $this->fail('no database layer: the cache has no db layer, nothing to clean', 2);
        }

        $failed = 0;
        foreach ($layers as $index => $layer) {
            if ($layer->cleanExpired()) {
                fwrite($this->out, sprintf("cache: database layer %d cleaned\n", $index + 1));
                continue;
            }

            $failed++;
            fwrite($this->err, sprintf(
                "cache:clean: database layer %d failed (table missing or statement refused)\n",
                $index + 1,
            ));
        }

        return $failed === 0 ? 0 : 1;
    }

    private function fail(string $message, int $code): int
    {
        fwrite($this->err, 'cache:clean: ' . $message . "\n");

        return $code;
    }
}
