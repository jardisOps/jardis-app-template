<?php

declare(strict_types=1);

namespace App\Console;

/**
 * Tells a long-running process that it is out of date: a file it has loaded, or a file
 * given by name (the env file, `bootstrap.php`), changed, appeared or vanished since this
 * object first saw it. Only loaded files count: a class that is not loaded yet comes from
 * the disk anyway, and a few hundred `stat` calls are cheap where a walk over `src/` is not.
 */
final class WatchLoadedFiles
{
    /** @var array<string, int|false> modification time per file, `false` = not there */
    private array $seen = [];

    /**
     * @param list<string> $named files that count although PHP does not (or not yet) include them
     */
    public function __construct(private readonly array $named = [])
    {
        $this->__invoke();
    }

    public function __invoke(): bool
    {
        clearstatcache();
        $changed = false;

        foreach ([...$this->named, ...get_included_files()] as $file) {
            $time = is_file($file) ? filemtime($file) : false;
            $this->seen[$file] ??= $time;
            $changed = $changed || $this->seen[$file] !== $time;
        }

        return $changed;
    }
}
