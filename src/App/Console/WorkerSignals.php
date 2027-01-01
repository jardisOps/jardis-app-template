<?php

declare(strict_types=1);

namespace App\Console;

use Closure;

/**
 * When a long-running command has to end: on SIGTERM or SIGINT, or — with a check given —
 * as soon as the check says the process is out of date. PHP is process 1 in the worker
 * container and the kernel drops a signal process 1 has no handler for, so without this
 * a waiting command would hang until docker kills it.
 */
final class WorkerSignals
{
    private const TICK_SECONDS = 1;

    private bool $stopped = false;

    private bool $outdated = false;

    /**
     * @param (Closure(): bool)|null $isOutdated asked once per second; null = never outdated
     */
    public function __construct(private readonly ?Closure $isOutdated = null)
    {
    }

    /**
     * Installs the handlers. Call it again when a consumer has put its own in their place.
     *
     * @param Closure(): void $stop ends what the command is doing right now
     */
    public function listen(Closure $stop): void
    {
        pcntl_async_signals(true);
        $end = function () use ($stop): void {
            $this->stopped = true;
            $stop();
        };
        pcntl_signal(SIGTERM, $end);
        pcntl_signal(SIGINT, $end);

        $isOutdated = $this->isOutdated;
        if ($isOutdated === null) {
            return;
        }
        // Stops again on every tick while outdated: a consumer that was just starting misses the first call.
        pcntl_signal(SIGALRM, function () use ($stop, $isOutdated): void {
            pcntl_alarm(self::TICK_SECONDS);
            $this->outdated = $this->outdated || $isOutdated();
            if ($this->outdated) {
                $stop();
            }
        });
        pcntl_alarm(self::TICK_SECONDS);
    }

    /** Waits a moment; a signal ends the wait at once. */
    public function pause(): void
    {
        sleep(self::TICK_SECONDS);
    }

    public function ended(): bool
    {
        return $this->stopped || $this->outdated;
    }

    public function outdated(): bool
    {
        return $this->outdated && !$this->stopped;
    }

    public function release(): void
    {
        pcntl_alarm(0);
        foreach ([SIGALRM, SIGTERM, SIGINT] as $signal) {
            pcntl_signal($signal, SIG_DFL);
        }
    }
}
