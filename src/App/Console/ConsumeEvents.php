<?php

declare(strict_types=1);

namespace App\Console;

use App\FindEventRouter;
use Closure;
use JardisAdapter\Messaging\Handler\CallbackHandler;
use JardisSupport\Contract\Kernel\DomainKernelInterface;
use JardisSupport\Contract\Kernel\DomainResponseInterface;
use JardisSupport\Contract\Messaging\Exception\ConsumerException;
use JardisSupport\Contract\Messaging\MessagingServiceInterface;
use JardisSupport\Response\Data\DomainEventEnvelope;
use JardisSupport\Response\Exception\NoDomainEventEnvelopeException;
use JardisSupport\Response\Handler\Event\PublishDomainEvents;
use JardisSupport\Response\Handler\Event\ReadDomainEventEnvelope;
use RuntimeException;

/**
 * `bin/console events:consume` — the event worker: picks the domain events of the
 * domain's topic off the queue and hands each one to the generated event router.
 *
 * Wiring only, every step is a package: the loop (`messaging()->consume()`, stop on
 * SIGTERM/SIGINT, failure counter of the database transport) is `jardisadapter/messaging`;
 * the envelope is read by `ReadDomainEventEnvelope` and its events are handed back by
 * `PublishDomainEvents` (both `jardissupport/response`); which handler an event name
 * reaches is the generated `{Domain}EventRouter`, found by {@see FindEventRouter}.
 *
 * The callback does exactly three things per message: read the envelope, call the
 * router, hand the events of the router's answer to the queue under the same topic
 * (tenant from the envelope). Its return value is `isSuccess()` of the answer. A
 * message that is no envelope and any exception of the router are not caught here.
 * What a failed attempt (`false` or exception) does is the transport's behaviour:
 * - database: counted (`attempts`, `last_error`), the loop goes on, after
 *   `MESSAGING_DB_MAX_ATTEMPTS` the row is no longer fetched; an exception counts too.
 * - rabbitmq: `false` requeues (nack) and ends the loop (exit 0, the restart gets the
 *   message again, no limit); an exception requeues and ends the loop with exit 1.
 * - redis: `false` ends the loop (exit 0); no ack, no consumer group, the position is
 *   in memory only, so the restart reads the stream again from the start; an exception
 *   ends the loop with exit 1.
 * There is no session: the tenant comes from the envelope and the domain checks no right.
 *
 * A project that is not ready is no error: without a domain event, or while the event
 * table is missing, the command says so once and waits. It asks for the table again
 * every second; a domain event comes with new code.
 *
 * New code: with a {@see WatchLoadedFiles} the command ends after the current message
 * once a loaded file or the env file changed, and the container restarts it.
 * `bin/console` gives one unless APP_ENV=prod.
 *
 * Exit codes: 0 after a stop signal or a changed file, or (rabbitmq, redis) after
 * `false` from the callback; 1 when the loop itself fails (e.g. database down;
 * rabbitmq/redis: an exception of the router) — the container restarts; 2 for a setup
 * error (no kernel, no messaging, more than one event router).
 */
final class ConsumeEvents
{
    private readonly WorkerSignals $signals;

    /**
     * @param resource $out receives the start, wait and stop line
     * @param resource $err receives every failure message
     */
    public function __construct(private $out = STDOUT, private $err = STDERR, ?WatchLoadedFiles $watch = null)
    {
        $this->signals = new WorkerSignals($watch === null ? null : $watch(...));
    }

    /**
     * @param array<string, mixed> $bootstrapped the array returned by src/App/bootstrap.php
     */
    public function __invoke(array $bootstrapped): int
    {
        $kernel = $bootstrapped['kernel'] ?? null;
        if (!$kernel instanceof DomainKernelInterface) {
            return $this->fail('the bootstrap does not provide a kernel', 2);
        }

        try {
            $source = (new FindEventRouter())($bootstrapped);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 2);
        }
        $messaging = $kernel->messaging();
        if ($messaging === null) {
            return $this->fail(
                'no messaging: set MESSAGING_TRANSPORT (database, redis, rabbitmq) and install jardisadapter/messaging',
                2,
            );
        }

        try {
            return $source === null ? $this->waitForADomainEvent() : $this->consume($source, $messaging, $kernel);
        } finally {
            $this->signals->release();
        }
    }

    private function waitForADomainEvent(): int
    {
        $this->signals->listen(static function (): void {
        });
        $this->say('no domain event yet, waiting until the domain is built and declares one');
        while (!$this->signals->ended()) {
            $this->signals->pause();
        }

        return $this->ended();
    }

    /**
     * @param array{topic: string, router: Closure(DomainEventEnvelope): DomainResponseInterface} $source
     */
    private function consume(array $source, MessagingServiceInterface $messaging, DomainKernelInterface $kernel): int
    {
        $topic = $source['topic'];
        $router = $source['router'];
        $read = new ReadDomainEventEnvelope();
        $publish = new PublishDomainEvents($kernel->logger());

        $handler = new CallbackHandler(
            static function (string|array $message) use ($router, $read, $publish, $messaging, $topic): bool {
                if (!is_array($message)) {
                    throw new NoDomainEventEnvelopeException('the message is not a JSON object');
                }

                $envelope = $read($message);
                $answer = $router($envelope);
                $publish($answer, $messaging, $topic, $envelope->tenant());

                return $answer->isSuccess();
            },
        );

        $this->say(sprintf("consuming topic '%s'", $topic));

        $waiting = false;
        do {
            $this->signals->listen(static fn () => $messaging->getConsumer()->stop());
            try {
                $messaging->consume($topic, $handler);
                break;
            } catch (\Throwable $e) {
                if (!$this->isMissingTable($e)) {
                    return $this->fail(sprintf('%s: %s', $e::class, $e->getMessage()), 1);
                }
            }
            if (!$waiting) {
                $this->say('the event table is missing, waiting until `make db-migrate` has created it');
                $waiting = true;
            }
            // Again: the consumer has put handlers in their place that stop only itself.
            $this->signals->listen(static function (): void {
            });
            $this->signals->pause();
        } while (!$this->signals->ended());

        return $this->ended();
    }

    /** The consumer keeps only the text of the database error: PostgreSQL, MySQL/MariaDB, SQLite. */
    private function isMissingTable(\Throwable $e): bool
    {
        return $e instanceof ConsumerException
            && preg_match('/SQLSTATE\[(42P01|42S02)\]|no such table/', $e->getMessage()) === 1;
    }

    private function ended(): int
    {
        $this->say($this->signals->outdated() ? 'code or settings changed, ending for a restart' : 'stopped');

        return 0;
    }

    private function say(string $message): void
    {
        fwrite($this->out, 'events: ' . $message . "\n");
    }

    private function fail(string $message, int $code): int
    {
        fwrite($this->err, 'events:consume: ' . $message . "\n");

        return $code;
    }
}
